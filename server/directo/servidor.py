"""Reuniones en directo (E-72): servidor de WebSockets.

Reparte al momento lo que pasa en una reunión: que ha cambiado algo, quién está respondiendo y,
letra a letra, lo que se escribe en el acta. Dos personas pueden escribir a la vez en el mismo
texto: sus cambios se unen con texto.py.

No tiene permisos propios ni toca la base de datos. Quién entra, qué ve y qué se guarda lo decide
siempre PHP (server/reuniones/Directo.php):
  - el navegador entra con un pase firmado por PHP, que caduca;
  - los textos se leen y se guardan pidiéndoselo a PHP;
  - PHP avisa por un puerto interno de cada cambio de una reunión.
Todo va firmado con la misma clave (HMAC-SHA256). Si este servidor se para, la aplicación sigue
funcionando: las pantallas vuelven a preguntar cada 3 segundos.

Variables: INGERIAR_DIRECTO_CLAVE (sin ella no hace nada), INGERIAR_DIRECTO_PHP (dirección de la
aplicación), INGERIAR_DIRECTO_HOST, INGERIAR_DIRECTO_PUERTO e INGERIAR_DIRECTO_PUERTO_AVISOS.
"""

import asyncio
import base64
import hashlib
import hmac
import itertools
import json
import os
import signal
import time
import urllib.error
import urllib.request

from websockets.asyncio.server import broadcast, serve
from websockets.exceptions import ConnectionClosed

import texto as ot

CLAVE = os.environ.get("INGERIAR_DIRECTO_CLAVE", "").encode()
PHP = os.environ.get("INGERIAR_DIRECTO_PHP", "http://ingeriar").rstrip("/")
HOST = os.environ.get("INGERIAR_DIRECTO_HOST", "0.0.0.0")
PUERTO = int(os.environ.get("INGERIAR_DIRECTO_PUERTO", "8765"))
PUERTO_AVISOS = int(os.environ.get("INGERIAR_DIRECTO_PUERTO_AVISOS", "8766"))

CAMPOS = ("acta", "conclusion")
MAXIMO_TEXTO = 10000        # como en ServicioReuniones
MAXIMO_MENSAJE = 128 * 1024
MAXIMO_CONEXIONES = 200
MAXIMO_POR_PERSONA = 10
MENSAJES_POR_SEGUNDO = 40   # de media; se admiten rachas de cinco segundos
MAXIMO_HISTORIA = 1000      # cambios que se recuerdan de cada texto
ESPERA_GUARDAR = 1.5
REINTENTO_GUARDAR = 5
DURACION_CONEXION = 600     # segundos con un mismo pase; el navegador lo renueva antes
CADUCIDAD_FIRMA = 60

salas = {}
conexiones = set()
numeros = itertools.count(1)
vidas = itertools.count(time.time_ns() // 1_000_000)


def registro(mensaje):
    print(time.strftime("%H:%M:%S"), mensaje, flush=True)


# ---------------------------------------------------------------- firmas y PHP

def firma(uso, datos):
    """«uso» separa los tres tipos de mensaje: una firma de uno no vale para otro."""
    return hmac.new(CLAVE, uso.encode() + b"\n" + datos, hashlib.sha256).hexdigest()


def abrir_firmado(uso, sobre):
    """Contenido de «datos.firma» (datos en base64), o ValueError si no es de PHP o ha caducado."""
    if not isinstance(sobre, str) or sobre.count(".") != 1:
        raise ValueError("sin firma")
    datos, recibida = sobre.split(".")
    if not hmac.compare_digest(firma(uso, datos.encode()).encode(), recibida.encode()):
        raise ValueError("firma no válida")
    contenido = json.loads(base64.b64decode(datos))
    if abs(time.time() - contenido["hora"]) > CADUCIDAD_FIRMA:
        raise ValueError("caducado")
    return contenido


class ErrorPhp(Exception):
    def __init__(self, codigo, datos=None):
        super().__init__(f"PHP {codigo}")
        self.codigo = codigo
        self.datos = datos or {}


def _pedir_php(accion, datos):
    cuerpo = base64.b64encode(json.dumps({**datos, "accion": accion, "hora": int(time.time())}).encode())
    peticion = urllib.request.Request(
        PHP + "/api/reuniones-directo.php",
        data=cuerpo + b"." + firma("php", cuerpo).encode(),
        headers={"Content-Type": "text/plain"},
    )
    try:
        with urllib.request.urlopen(peticion, timeout=8) as respuesta:
            return json.load(respuesta)
    except urllib.error.HTTPError as error:
        try:
            detalle = json.load(error)
        except ValueError:
            detalle = {}
        raise ErrorPhp(error.code, detalle) from error
    except (OSError, ValueError) as error:
        raise ErrorPhp(0) from error


async def pedir_php(accion, **datos):
    # urllib espera la respuesta parado: en otro hilo no detiene a los demás.
    return await asyncio.to_thread(_pedir_php, accion, datos)


# ---------------------------------------------------------------- estado

class Conexion:
    def __init__(self, socket, pase):
        self.socket = socket
        self.id = next(numeros)
        self.cliente = ""
        self.responde = set()
        self.renovar(pase)

    def renovar(self, pase):
        self.usuario = pase["usuario"]
        self.nombre = pase["nombre"]
        self.ver = pase["ver"] is True
        self.hasta = time.monotonic() + DURACION_CONEXION

    def enviar(self, **mensaje):
        # broadcast() no espera: un navegador lento no detiene a nadie, y se mantiene el orden.
        broadcast([self.socket], json.dumps(mensaje))


class Documento:
    """Un acta o una conclusión que alguien tiene abierta."""

    def __init__(self, punto, campo, contenido, revision):
        self.punto = punto
        self.campo = campo
        self.texto = ot.unidades(contenido.replace("\r\n", "\n"))
        self.guardado = self.texto      # lo que hay en la base de datos…
        self.revision = revision        # …y su revisión allí
        self.vida = next(vidas)         # distinta cada vez que se abre: «rev» solo vale en la misma
        self.rev = 0                    # cambios desde que se abrió
        self.historia = []              # los últimos y de quién, para adaptar los que lleguen tarde
        self.abierto = {}               # conexión: su cursor [inicio, fin] o None
        self.cerrojo = asyncio.Lock()
        self.tarea = None

    def clave(self):
        return {"punto": self.punto, "campo": self.campo}

    def cambiar(self, operacion, autor=None, cursor=None):
        """Aplica un cambio ya adaptado y lo reparte a los demás."""
        nuevo = ot.aplicar(self.texto, operacion)
        self.texto = nuevo
        self.rev += 1
        self.historia.append((operacion, autor and autor.cliente))
        del self.historia[:-MAXIMO_HISTORIA]
        for conexion, sitio in self.abierto.items():
            if sitio and conexion is not autor:
                self.abierto[conexion] = [ot.mover(posicion, operacion) for posicion in sitio]
        if autor:
            self.abierto[autor] = cursor
        broadcast([c.socket for c in self.abierto if c is not autor], json.dumps({
            "t": "op", **self.clave(), "op": operacion, "rev": self.rev,
            "de": autor and autor.id, "nombre": autor and autor.nombre, "cursor": cursor,
        }))

    def unir(self, contenido, revision):
        """Alguien ha guardado este texto sin pasar por aquí (sin conexión en directo): se une."""
        externo = ot.unidades(contenido.replace("\r\n", "\n"))
        _, operacion = ot.transformar(ot.diferencia(self.guardado, self.texto), ot.diferencia(self.guardado, externo))
        self.guardado = externo
        self.revision = revision
        if any(isinstance(parte, str) or parte < 0 for parte in operacion):
            self.cambiar(operacion)


class Sala:
    """Una reunión con alguien conectado."""

    def __init__(self, id):
        self.id = id
        self.version = self.version_comun = 0
        self.estado = ""
        self.escriben = set()
        self.conexiones = set()
        self.documentos = {}
        self.pedagogicos = {}       # punto: si lo es, según PHP
        self.reinicios = {}         # punto: cuántas veces ha cambiado quién puede verlo

    def actualizar(self, datos):
        if datos["estado"] == "borrada":
            self.estado = "borrada"
        elif datos["version"] >= self.version:
            self.version = datos["version"]
            self.version_comun = datos["version_comun"]
            self.estado = datos["estado"]
            self.escriben = set(datos["escriben"])

    def puede_escribir(self, conexion):
        return self.estado == "en_curso" and conexion.usuario in self.escriben

    def repartir(self, mensaje, solo_pedagogico=False, excepto=None):
        broadcast([c.socket for c in self.conexiones
                   if c is not excepto and (c.ver or not solo_pedagogico)], json.dumps(mensaje))


# ---------------------------------------------------------------- textos

async def guardar(sala, documento):
    """Pide a PHP que guarde. Devuelve si ha quedado todo guardado."""
    async with documento.cerrojo:
        for _ in range(5):
            if documento.texto == documento.guardado:
                return True
            contenido, rev = documento.texto, documento.rev
            try:
                respuesta = await pedir_php("guardar", punto=documento.punto, reunion=sala.id, campo=documento.campo,
                                            texto=ot.texto(contenido), revision=documento.revision)
            except ErrorPhp as error:
                actual = error.datos.get("actual")
                if error.codigo == 409 and actual:
                    documento.unir(actual["texto"], actual["revision"])
                    continue
                registro(f"no se ha guardado el punto {documento.punto}: {error}")
                broadcast([c.socket for c in documento.abierto], json.dumps({"t": "sin_guardar", **documento.clave()}))
                if 400 <= error.codigo < 500:
                    # La reunión ha terminado o ya no existe: insistir no sirve.
                    documento.guardado = documento.texto
                    return True
                return False
            documento.guardado = contenido
            documento.revision = respuesta["revision"]
            broadcast([c.socket for c in documento.abierto], json.dumps(
                {"t": "guardado", **documento.clave(), "rev": rev, "revision": documento.revision}))
    return documento.texto == documento.guardado


def programar_guardado(sala, documento):
    async def esperar():
        espera = ESPERA_GUARDAR
        while True:
            await asyncio.sleep(espera)
            if await guardar(sala, documento) and documento.texto == documento.guardado:
                break
            espera = REINTENTO_GUARDAR
        documento.tarea = None
        limpiar(sala)

    if documento.tarea is None:
        documento.tarea = asyncio.create_task(esperar())


def limpiar(sala):
    """Olvida lo que nadie tiene abierto, si ya está guardado."""
    for clave, documento in list(sala.documentos.items()):
        if not documento.abierto and documento.tarea is None and documento.texto == documento.guardado:
            del sala.documentos[clave]
    if not sala.conexiones and not sala.documentos and salas.get(sala.id) is sala:
        del salas[sala.id]


async def abrir(sala, conexion, punto, campo, mensaje):
    """PHP dice si esta persona puede ver el punto; uno pedagógico, sin permiso, no existe."""
    reinicios = sala.reinicios.get(punto)
    try:
        datos = await pedir_php("punto", punto=punto, reunion=sala.id, ver=conexion.ver)
    except ErrorPhp:
        conexion.enviar(t="sin_texto", punto=punto, campo=campo)
        return
    if conexion not in conexiones:
        return
    if reinicios != sala.reinicios.get(punto):
        return await abrir(sala, conexion, punto, campo, mensaje)
    documento = sala.documentos.get((punto, campo))
    if documento is None:
        documento = Documento(punto, campo, datos[campo], datos[campo + "_revision"])
        sala.documentos[punto, campo] = documento
    elif datos[campo + "_revision"] > documento.revision and not documento.cerrojo.locked():
        documento.unir(datos[campo], datos[campo + "_revision"])
    documento.abierto[conexion] = None
    # Si vuelve de un corte, los cambios que se ha perdido, y cuáles eran suyos.
    rev = mensaje.get("rev")
    if mensaje.get("vida") == documento.vida and isinstance(rev, int) and 0 <= documento.rev - rev <= len(documento.historia):
        perdidos = documento.historia[len(documento.historia) - (documento.rev - rev):]
        enviar_texto(documento, conexion, pasados=[[operacion, autor == conexion.cliente] for operacion, autor in perdidos])
    else:
        enviar_texto(documento, conexion)


def enviar_texto(documento, conexion, **mas):
    conexion.enviar(
        t="texto", **documento.clave(), texto=documento.texto, rev=documento.rev, revision=documento.revision,
        guardado=documento.texto == documento.guardado, vida=documento.vida,
        cursores=[{"de": c.id, "nombre": c.nombre, "cursor": cursor}
                  for c, cursor in documento.abierto.items() if cursor and c is not conexion], **mas)


def leer_cursor(valor, largo):
    if (isinstance(valor, list) and len(valor) == 2
            and all(isinstance(p, int) and not isinstance(p, bool) and 0 <= p <= largo for p in valor)):
        return valor
    return None


def cambio_recibido(sala, conexion, documento, mensaje):
    if not sala.puede_escribir(conexion):
        conexion.enviar(t="negado", **documento.clave())
        return
    rev, numero = mensaje.get("rev"), mensaje.get("n")
    if not isinstance(rev, int) or not isinstance(numero, int):
        raise ValueError("cambio sin revisión")
    pasados = documento.rev - rev
    # De antes de lo que se recuerda: se manda el texto entero y el navegador une lo suyo.
    if not 0 <= pasados <= len(documento.historia):
        enviar_texto(documento, conexion)
        return
    operacion = ot.leer(mensaje.get("op"))
    cursor = mensaje.get("cursor")
    recientes = documento.historia[-pasados:] if pasados else []
    for otra, _ in recientes:
        operacion, adaptada = ot.transformar(operacion, otra)
        if isinstance(cursor, list) and all(isinstance(p, int) for p in cursor):
            cursor = [ot.mover(p, adaptada) for p in cursor]
    largo = len(documento.texto) + sum(len(p) if isinstance(p, str) else min(p, 0) for p in operacion)
    if largo > MAXIMO_TEXTO and largo > len(documento.texto):
        enviar_texto(documento, conexion, lleno=True)
        return
    documento.cambiar(operacion, conexion, leer_cursor(cursor, largo))
    conexion.enviar(t="ok", **documento.clave(), rev=documento.rev, n=numero)
    programar_guardado(sala, documento)


def cerrar_texto(sala, conexion, documento):
    if documento.abierto.pop(conexion, None):
        broadcast([c.socket for c in documento.abierto], json.dumps(
            {"t": "cursor", **documento.clave(), "de": conexion.id, "cursor": None}))


# ---------------------------------------------------------------- navegadores

async def responde(sala, conexion, punto, si):
    """«Ana está respondiendo». Lo de un punto pedagógico, solo a quien puede verlo."""
    if punto not in sala.pedagogicos:
        try:
            datos = await pedir_php("punto", punto=punto, reunion=None, ver=conexion.ver)
        except ErrorPhp:
            return
        sala.pedagogicos[punto] = datos["pedagogico"]
    if sala.pedagogicos[punto] and not conexion.ver:
        return
    if si == (punto in conexion.responde):
        return
    (conexion.responde.add if si else conexion.responde.discard)(punto)
    sala.repartir({"t": "responde", "punto": punto, "de": conexion.id, "nombre": conexion.nombre, "si": si},
                  sala.pedagogicos[punto], conexion)


async def tratar(sala, conexion, mensaje):
    tipo = mensaje.get("t")
    if tipo == "pase":
        pase = abrir_firmado("pase", mensaje.get("pase"))
        if pase["usuario"] != conexion.usuario or pase["reunion"] != sala.id or (pase["ver"] is True) != conexion.ver:
            raise ValueError("el pase es de otra persona o ha cambiado lo que puede ver")
        conexion.renovar(pase)
        sala.actualizar(pase)
        return
    punto, campo = mensaje.get("punto"), mensaje.get("campo")
    if not isinstance(punto, int) or isinstance(punto, bool):
        raise ValueError("mensaje sin punto")
    if tipo == "responde":
        await responde(sala, conexion, punto, mensaje.get("si") is True)
        return
    if campo not in CAMPOS:
        raise ValueError("campo no válido")
    if tipo == "abrir":
        await abrir(sala, conexion, punto, campo, mensaje)
        return
    documento = sala.documentos.get((punto, campo))
    # Si se ha cerrado mientras tanto, lo que quede por llegar ya no cuenta.
    if documento is None or conexion not in documento.abierto:
        return
    if tipo == "cerrar":
        cerrar_texto(sala, conexion, documento)
        limpiar(sala)
    elif tipo == "op":
        cambio_recibido(sala, conexion, documento, mensaje)
    elif tipo == "cursor" and sala.puede_escribir(conexion) and mensaje.get("rev") == documento.rev:
        documento.abierto[conexion] = cursor = leer_cursor(mensaje.get("cursor"), len(documento.texto))
        broadcast([c.socket for c in documento.abierto if c is not conexion], json.dumps(
            {"t": "cursor", **documento.clave(), "de": conexion.id, "nombre": conexion.nombre, "cursor": cursor}))


def salir(conexion):
    sala = conexion.sala
    conexiones.discard(conexion)
    sala.conexiones.discard(conexion)
    for documento in sala.documentos.values():
        cerrar_texto(sala, conexion, documento)
    for punto in conexion.responde:
        sala.repartir({"t": "responde", "punto": punto, "de": conexion.id, "nombre": conexion.nombre, "si": False},
                      sala.pedagogicos.get(punto, True))
    limpiar(sala)


async def atender(socket):
    conexion = sala = None
    try:
        hola = json.loads(await asyncio.wait_for(socket.recv(), 10))
        pase = abrir_firmado("pase", hola.get("pase"))
        if (len(conexiones) >= MAXIMO_CONEXIONES
                or sum(c.usuario == pase["usuario"] for c in conexiones) >= MAXIMO_POR_PERSONA):
            await socket.close(1013, "demasiadas conexiones")
            return
        conexion = Conexion(socket, pase)
        # Identifica a la pestaña aunque se corte y vuelva. Con el usuario delante no se puede usar la de otro.
        conexion.cliente = f"{conexion.usuario}-{str(hola.get('cliente'))[:40]}"
        # Si aún queda abierta su conexión anterior, lo que llegue por ella ya no cuenta: el navegador
        # lo va a volver a mandar por esta.
        for otra in [c for c in conexiones if c.cliente == conexion.cliente]:
            salir(otra)
            asyncio.create_task(otra.socket.close(1000))
        sala = conexion.sala = salas.setdefault(pase["reunion"], Sala(pase["reunion"]))
        sala.actualizar(pase)
        conexiones.add(conexion)
        sala.conexiones.add(conexion)
        conexion.enviar(t="dentro", version=sala.version if conexion.ver else sala.version_comun, responden=[
            {"punto": punto, "de": c.id, "nombre": c.nombre} for c in sala.conexiones for punto in c.responde
            if conexion.ver or not sala.pedagogicos.get(punto, True)])
        saldo, antes = MENSAJES_POR_SEGUNDO * 5, time.monotonic()
        async for recibido in socket:
            ahora = time.monotonic()
            saldo = min(MENSAJES_POR_SEGUNDO * 5, saldo + (ahora - antes) * MENSAJES_POR_SEGUNDO) - 1
            antes = ahora
            if saldo < 0:
                raise ValueError("demasiados mensajes")
            mensaje = json.loads(recibido)
            if not isinstance(mensaje, dict):
                raise ValueError("mensaje no válido")
            if ahora > conexion.hasta and mensaje.get("t") != "pase":
                raise ValueError("pase caducado")
            if conexion not in conexiones:
                return
            await tratar(sala, conexion, mensaje)
    except ConnectionClosed:
        pass
    except (ValueError, KeyError, TypeError, AttributeError, asyncio.TimeoutError) as error:
        registro(f"conexión cerrada: {error!r}"[:200])
        await socket.close(1008, "mensaje no válido")
    finally:
        if conexion in conexiones:
            salir(conexion)


async def cerrar_caducadas():
    while True:
        await asyncio.sleep(30)
        for conexion in list(conexiones):
            if time.monotonic() > conexion.hasta:
                await conexion.socket.close(1008, "pase caducado")


# ---------------------------------------------------------------- avisos de PHP

async def vaciar(sala):
    await asyncio.gather(*(guardar(sala, documento) for documento in list(sala.documentos.values())))


async def poner_al_dia(sala, documento):
    """Alguien ha guardado este texto sin conexión en directo."""
    try:
        datos = await pedir_php("punto", punto=documento.punto, reunion=sala.id, ver=True)
    except ErrorPhp:
        return
    async with documento.cerrojo:
        if datos[documento.campo + "_revision"] > documento.revision:
            documento.unir(datos[documento.campo], datos[documento.campo + "_revision"])


async def tratar_aviso(aviso):
    sala = salas.get(aviso["reunion"])
    if sala is None:
        return
    if aviso["tipo"] == "vaciar":
        await vaciar(sala)
        return
    # Ha cambiado quién puede ver un punto: se cierran sus textos y cada uno los vuelve a pedir.
    for punto in aviso["reiniciar"]:
        sala.reinicios[punto] = sala.reinicios.get(punto, 0) + 1
        sala.pedagogicos.pop(punto, None)
        for campo in CAMPOS:
            documento = sala.documentos.get((punto, campo))
            if documento:
                for conexion in list(documento.abierto):
                    del documento.abierto[conexion]
                    conexion.enviar(t="sin_texto", punto=punto, campo=campo)
    comun = aviso["version_comun"] > sala.version_comun
    if aviso["version"] > sala.version or aviso["estado"] == "borrada":
        sala.actualizar(aviso)
        for conexion in sala.conexiones:
            if conexion.ver or comun or aviso["estado"] == "borrada":
                conexion.enviar(t="version", version=aviso["version" if conexion.ver else "version_comun"],
                                solo_texto=aviso["solo_texto"])
    for punto, campo in aviso["textos"]:
        documento = sala.documentos.get((punto, campo))
        if documento:
            await poner_al_dia(sala, documento)
    limpiar(sala)


async def atender_aviso(lector, escritor):
    try:
        linea = await asyncio.wait_for(lector.readline(), 5)
        if not linea:
            return      # la comprobación de Docker solo mira si el puerto contesta
        await tratar_aviso(abrir_firmado("aviso", linea.decode().strip()))
        escritor.write(b"ok\n")
        await escritor.drain()
    except (ValueError, KeyError, TypeError, OSError, asyncio.TimeoutError) as error:
        registro(f"aviso rechazado: {error!r}"[:200])
    finally:
        escritor.close()


async def main():
    parar = asyncio.Event()
    for aviso in (signal.SIGTERM, signal.SIGINT):
        asyncio.get_running_loop().add_signal_handler(aviso, parar.set)
    if not CLAVE:
        registro("sin INGERIAR_DIRECTO_CLAVE: las reuniones funcionan sin directo")
        await parar.wait()
        return
    avisos = await asyncio.start_server(atender_aviso, HOST, PUERTO_AVISOS)
    async with serve(atender, HOST, PUERTO, max_size=MAXIMO_MENSAJE, open_timeout=10, close_timeout=2):
        registro(f"en marcha en el puerto {PUERTO}")
        caducadas = asyncio.create_task(cerrar_caducadas())
        await parar.wait()
        registro("parando: se guarda lo pendiente")
        caducadas.cancel()
        avisos.close()
        await asyncio.gather(*(vaciar(sala) for sala in list(salas.values())))


if __name__ == "__main__":
    asyncio.run(main())
