"""Pruebas del servidor de reuniones en directo (E-72). Uso: python3 server/pruebas/pruebas-directo.py

Arranca el servidor de verdad con una clave de prueba y un PHP simulado. No toca la base de datos.
"""

import asyncio
import base64
import json
import os
import sys
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "directo"))


class Php(BaseHTTPRequestHandler):
    """Contesta como reuniones-directo.php. El punto 2 es pedagógico."""
    textos = {}
    guardados = []

    def do_POST(self):
        datos = servidor.abrir_firmado("php", self.rfile.read(int(self.headers["Content-Length"])).decode())
        codigo, respuesta = 200, {}
        texto = Php.textos.setdefault((datos["punto"], datos.get("campo", "acta")), ["", 0])
        if datos["accion"] == "punto":
            acta = Php.textos.setdefault((datos["punto"], "acta"), ["", 0])
            respuesta = {"pedagogico": datos["punto"] == 2, "acta": acta[0], "acta_revision": acta[1],
                         "conclusion": "", "conclusion_revision": 0}
            if datos["punto"] == 2 and not datos["ver"]:
                codigo, respuesta = 404, {"error": "x"}
        elif datos["revision"] != texto[1]:
            codigo, respuesta = 409, {"error": "x", "actual": {"texto": texto[0], "revision": texto[1]}}
        else:
            texto[:] = [datos["texto"], texto[1] + 1]
            Php.guardados.append(datos["texto"])
            respuesta = {"revision": texto[1]}
        cuerpo = json.dumps(respuesta).encode()
        self.send_response(codigo)
        self.send_header("Content-Length", str(len(cuerpo)))
        self.end_headers()
        self.wfile.write(cuerpo)

    def log_message(self, *_):
        pass


php = ThreadingHTTPServer(("127.0.0.1", 0), Php)
threading.Thread(target=php.serve_forever, daemon=True).start()
os.environ.update(INGERIAR_DIRECTO_CLAVE="clave-de-prueba", INGERIAR_DIRECTO_HOST="127.0.0.1",
                  INGERIAR_DIRECTO_PHP=f"http://127.0.0.1:{php.server_port}",
                  INGERIAR_DIRECTO_PUERTO="18965", INGERIAR_DIRECTO_PUERTO_AVISOS="18966")
import servidor  # noqa: E402
import texto as ot  # noqa: E402
from websockets.asyncio.client import connect  # noqa: E402
from websockets.exceptions import ConnectionClosed  # noqa: E402

servidor.ESPERA_GUARDAR = 0.2


def firmar(uso, datos, hora=0):
    cuerpo = base64.b64encode(json.dumps({**datos, "hora": int(time.time()) + hora}).encode())
    return (cuerpo + b"." + servidor.firma(uso, cuerpo).encode()).decode()


def situacion(version=1, comun=1, escriben=(1, 2), estado="en_curso"):
    return {"reunion": 7, "version": version, "version_comun": comun, "escriben": list(escriben), "estado": estado}


class Navegador:
    def __init__(self, usuario, ver=True):
        self.usuario, self.ver = usuario, ver
        self.pase = {"usuario": usuario, "nombre": f"Persona {usuario}", "ver": ver}

    async def entrar(self, uso="pase", hora=0, **mas):
        self.socket = await connect("ws://127.0.0.1:18965")
        await self.enviar(t="hola", pase=firmar(uso, {**self.pase, **situacion(**mas)}, hora), cliente="a")
        return self

    async def enviar(self, **mensaje):
        await self.socket.send(json.dumps(mensaje))

    async def recibir(self, tipo):
        while True:
            mensaje = json.loads(await asyncio.wait_for(self.socket.recv(), 3))
            if mensaje["t"] == tipo:
                return mensaje

    async def nada(self, segundos=0.4):
        """Lo que llegue en ese tiempo, que debería ser nada."""
        llegado = []
        try:
            while True:
                llegado.append(json.loads(await asyncio.wait_for(self.socket.recv(), segundos)))
        except asyncio.TimeoutError:
            return llegado

    async def abrir(self, punto=1, campo="acta", **mas):
        await self.enviar(t="abrir", punto=punto, campo=campo, **mas)
        return await self.recibir("texto")

    async def op(self, operacion, rev, n, punto=1, cursor=None):
        await self.enviar(t="op", punto=punto, campo="acta", op=operacion, rev=rev, n=n, cursor=cursor)

    async def expulsado(self):
        try:
            while True:
                await asyncio.wait_for(self.socket.recv(), 3)
        except ConnectionClosed as cierre:
            return cierre.rcvd.code
        except asyncio.TimeoutError:
            return None


async def avisar(uso="aviso", **datos):
    lector, escritor = await asyncio.open_connection("127.0.0.1", 18966)
    aviso = {"tipo": "cambio", "solo_texto": False, "reiniciar": [], "textos": [], **situacion(), **datos}
    escritor.write(firmar(uso, aviso).encode() + b"\n")
    respuesta = await lector.readline()
    escritor.close()
    return respuesta


async def dir01():
    casos = [{"uso": "aviso"}, {"uso": "php"}, {"hora": -120}]
    codigos = [await (await Navegador(1).entrar(**caso)).expulsado() for caso in casos]
    suelto = await connect("ws://127.0.0.1:18965")
    await suelto.send('{"t":"abrir","punto":1,"campo":"acta"}')
    ajeno = Navegador(1)
    ajeno.socket = suelto
    return codigos == [1008] * 3 and await ajeno.expulsado() == 1008 and await avisar("pase") == b""


async def dir02():
    a, b = await Navegador(1).entrar(), await Navegador(2).entrar()
    await a.abrir()
    await b.abrir()
    # Los dos escriben a la vez sobre el texto vacío.
    await asyncio.gather(a.op(["Hola "], 0, 1, cursor=[5, 5]), b.op(["😀mundo"], 0, 1, cursor=[7, 7]))
    textos = []
    for quien, propio in ((a, "Hola "), (b, "😀mundo")):
        mensajes = [json.loads(await asyncio.wait_for(quien.socket.recv(), 3)) for _ in range(2)]
        ajeno = next(m for m in mensajes if m["t"] == "op")
        propio = [propio]
        ajena = ot.leer(ajeno["op"])
        # La que llega antes que la confirmación hay que cruzarla con la propia; la otra ya viene hecha.
        if mensajes[0]["t"] == "op":
            propia, _ = ot.transformar(ot.leer(propio), ajena)
            textos.append(ot.texto(ot.aplicar(ot.aplicar("", ajena), propia)))
        else:
            textos.append(ot.texto(ot.aplicar(ot.aplicar("", ot.leer(propio)), ajena)))
    await asyncio.sleep(0.6)
    return textos[0] == textos[1] == Php.textos[1, "acta"][0] and len(textos[0]) == 11 or textos


async def dir03():
    a = await Navegador(1).entrar()
    rev = (await a.abrir())["rev"]
    antes = Php.textos[1, "acta"][0]
    # Otra persona guarda sin directo mientras aquí se escribe.
    await a.op(["Al principio. ", len(ot.unidades(antes))], rev, 1)
    await a.recibir("ok")
    Php.textos[1, "acta"] = [antes + " Al final.", Php.textos[1, "acta"][1] + 1]
    await a.recibir("op")
    await asyncio.sleep(0.6)
    esperado = "Al principio. " + antes + " Al final."
    return Php.textos[1, "acta"][0] == esperado or Php.textos[1, "acta"]


async def dir04():
    monitor, comite = await Navegador(1).entrar(), await Navegador(3, ver=False).entrar()
    await comite.enviar(t="abrir", punto=2, campo="acta")
    sin = await comite.recibir("sin_texto")
    await comite.enviar(t="abrir", punto=99, campo="acta")
    await comite.recibir("texto")
    await monitor.abrir(2)
    await monitor.op(["secreto"], 0, 1, punto=2)
    await monitor.recibir("ok")
    await monitor.enviar(t="responde", punto=2, si=True)
    await avisar(version=2, comun=1, version_comun=1)
    visto = await comite.nada()
    # Tampoco si entra después, con alguien respondiendo a uno.
    otro = await Navegador(4, ver=False).entrar(version=2)
    dentro = await otro.recibir("dentro")
    return "secreto" not in str(sin) and visto == [] and dentro["responden"] == [] and dentro["version"] == 1 or [visto, dentro]


async def dir05():
    a, c = await Navegador(1).entrar(version=3), await Navegador(3, ver=False).entrar(version=3)
    await a.abrir(5)
    await c.abrir(5)
    await c.op(["no"], 0, 1, punto=5)
    await c.recibir("negado")
    # Deja de tomar el acta: desde el aviso ya no se admite nada suyo.
    await avisar(version=4, version_comun=2, escriben=[2])
    await a.op(["tarde"], 0, 1, punto=5)
    await a.recibir("negado")
    return Php.textos[5, "acta"][0] == ""


async def dir06():
    a, c = await Navegador(1).entrar(version=5), await Navegador(3, ver=False).entrar(version=5)
    await a.abrir(6)
    await c.abrir(6)
    # El punto pasa a ser pedagógico: se le cierra a todos y cada uno lo vuelve a pedir.
    await avisar(version=6, version_comun=3, reiniciar=[6])
    await c.recibir("sin_texto")
    await a.recibir("sin_texto")
    await a.abrir(6)
    await a.op(["secreto"], 0, 1, punto=6)
    await a.recibir("ok")
    return "secreto" not in str(await c.nada())


async def dir07():
    a, b = await Navegador(1).entrar(version=7), await Navegador(2).entrar(version=7)
    primero = await a.abrir(8)
    await b.abrir(8)
    await a.op(["uno "], 0, 1, punto=8)
    await a.recibir("ok")
    await a.socket.close()
    await b.op([4, "dos"], 1, 1, punto=8)
    await b.recibir("ok")
    vuelta = await Navegador(1).entrar(version=7)
    texto = await vuelta.abrir(8, vida=primero["vida"], rev=0)
    # Otra persona no puede hacerse pasar por esa pestaña.
    ajena = await (await Navegador(9).entrar(version=7)).abrir(8, vida=primero["vida"], rev=0)
    # Si esa pestaña vuelve a entrar sin haberse cerrado la conexión anterior, la anterior ya no cuenta.
    nueva = await Navegador(1).entrar(version=7)
    repetido = await nueva.abrir(8)
    vieja = await vuelta.expulsado()
    return (texto["pasados"] == [[["uno "], True], [[4, "dos"], False]] and not ajena["pasados"][0][1]
            and repetido["texto"] == "uno dos" and vieja == 1000) or [texto, repetido, vieja]


async def dir08():
    a = await Navegador(1).entrar(version=8)
    await a.abrir(9)
    await a.op(["a" * 10000], 0, 1, punto=9)
    await a.recibir("ok")
    await a.op([10000, "b"], 1, 2, punto=9)
    lleno = await a.recibir("texto")
    malos = [{"t": "op", "punto": 9, "campo": "acta", "op": [5], "rev": 1, "n": 3}, {"t": "abrir", "punto": 1, "campo": "titulo"},
             {"t": "op", "punto": 9, "campo": "acta", "op": [{}], "rev": 1, "n": 3}, []]
    codigos = []
    for malo in malos:
        otro = await Navegador(2).entrar(version=8)
        await otro.abrir(9)
        await otro.socket.send(json.dumps(malo))
        codigos.append(await otro.expulsado())
    rapido = await Navegador(2).entrar(version=8)
    for _ in range(400):
        await rapido.enviar(t="cursor", punto=9, campo="acta", rev=1, cursor=[0, 0])
    codigos.append(await rapido.expulsado())
    return lleno["lleno"] and codigos == [1008] * 5 or [lleno["lleno"], codigos]


async def dir09():
    a = await Navegador(1).entrar(version=9)
    await a.abrir(10)
    servidor.ESPERA_GUARDAR = 30
    await a.op(["justo antes de terminar"], 0, 1, punto=10)
    await a.recibir("ok")
    antes = Php.textos[10, "acta"][0]
    respuesta = await avisar(tipo="vaciar")
    servidor.ESPERA_GUARDAR = 0.2
    return antes == "" and respuesta == b"ok\n" and Php.textos[10, "acta"][0] == "justo antes de terminar"


PRUEBAS = [
    ("DIR-01", "Sin un pase firmado para eso y reciente no se entra, ni se admite un aviso", dir01),
    ("DIR-02", "Dos personas escriben a la vez en el mismo texto: queda lo de las dos, igual para todos, y se guarda", dir02),
    ("DIR-03", "Si alguien guarda sin directo mientras se escribe, se une", dir03),
    ("DIR-04", "De un punto pedagógico no le llega nada a quien no puede verlo: ni el texto, ni quién responde, ni que algo ha cambiado", dir04),
    ("DIR-05", "Quien no toma el acta no escribe; al dejar de tomarla se le corta al momento", dir05),
    ("DIR-06", "Si un punto pasa a ser pedagógico, se le cierra a quien lo tuviera abierto", dir06),
    ("DIR-07", "Tras un corte se recibe solo lo que falta, y la conexión anterior de la misma pestaña deja de contar", dir07),
    ("DIR-08", "Límites: tamaño del texto, mensajes mal hechos y demasiados mensajes", dir08),
    ("DIR-09", "Antes de terminar la reunión se guarda lo último que se ha escrito", dir09),
]


async def main():
    tarea = asyncio.create_task(servidor.main())
    await asyncio.sleep(0.3)
    bien = 0
    for codigo, nombre, prueba in PRUEBAS:
        try:
            resultado = await asyncio.wait_for(prueba(), 15)
        except Exception as error:
            resultado = repr(error)
        bien += resultado is True
        print(f"  {'OK   ' if resultado is True else 'FALLO'}  {codigo}  {nombre}" + ("" if resultado is True else f"\n         {resultado}"))
    print(f"{bien} de {len(PRUEBAS)} pruebas superadas.")
    tarea.cancel()
    return bien == len(PRUEBAS)

if __name__ == "__main__":
    # os._exit: quedan conexiones abiertas a propósito y no hace falta esperarlas.
    correcto = asyncio.run(main())
    sys.stdout.flush()
    os._exit(0 if correcto else 1)
