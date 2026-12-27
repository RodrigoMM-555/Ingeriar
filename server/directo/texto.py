"""Unión de cambios de texto hechos a la vez (E-72), con transformación de operaciones.

Una operación describe un cambio recorriendo el texto entero de principio a fin:
    número positivo   se dejan igual tantos caracteres
    texto             se inserta
    número negativo   se borran tantos caracteres
Por ejemplo, [5, "hola", -2, 10] sobre un texto de 17 caracteres.

Si dos personas cambian a la vez el mismo texto, transformar(a, b) adapta cada operación a la
otra: aplicar a y luego b' deja lo mismo que aplicar b y luego a'. Es lo que hace que todas las
pantallas acaben con el mismo texto. La misma lógica, en JavaScript, está en
public/nucleo/datos/operacionesTexto.js.

JavaScript cuenta en unidades UTF-16 (un emoji son dos), y Python, en caracteres. Para que las
posiciones coincidan, aquí el texto se guarda separado en unidades: ver unidades() y texto().
"""


import difflib
import re


def unidades(texto):
    datos = texto.encode("utf-16-le", "surrogatepass")
    return "".join(chr(datos[i] | datos[i + 1] << 8) for i in range(0, len(datos), 2))


def texto(unidades):
    # Una mitad de emoji suelta no es texto válido: se cambia por el carácter de sustitución.
    return unidades.encode("utf-16-le", "surrogatepass").decode("utf-16-le", "replace")


def anadir(operacion, parte):
    """Añade una parte juntándola con la anterior si son iguales. Lo insertado va siempre antes
    de lo borrado, para que la misma operación se escriba de una sola forma."""
    if not parte:
        return
    ultima = operacion[-1] if operacion else None
    if isinstance(parte, str):
        if isinstance(ultima, str):
            operacion[-1] += parte
        elif isinstance(ultima, int) and ultima < 0:
            if len(operacion) > 1 and isinstance(operacion[-2], str):
                operacion[-2] += parte
            else:
                operacion.insert(-1, parte)
        else:
            operacion.append(parte)
    elif isinstance(ultima, int) and (ultima > 0) == (parte > 0):
        operacion[-1] += parte
    else:
        operacion.append(parte)


def leer(partes):
    """Operación recibida de un navegador, o ValueError si no lo es."""
    if not isinstance(partes, list) or len(partes) > 20000:
        raise ValueError("operación no válida")
    operacion = []
    for parte in partes:
        if isinstance(parte, str):
            anadir(operacion, unidades(parte))
        elif isinstance(parte, int) and not isinstance(parte, bool):
            anadir(operacion, parte)
        else:
            raise ValueError("operación no válida")
    return operacion


def aplicar(texto, operacion):
    resultado, posicion = [], 0
    for parte in operacion:
        if isinstance(parte, str):
            resultado.append(parte)
            continue
        fin = posicion + abs(parte)
        if fin > len(texto):
            raise ValueError("la operación no es de este texto")
        if parte > 0:
            resultado.append(texto[posicion:fin])
        posicion = fin
    if posicion != len(texto):
        raise ValueError("la operación no es de este texto")
    return "".join(resultado)


def transformar(a, b):
    """Devuelve (a', b'). Si las dos insertan en el mismo sitio, lo de a va delante."""
    a2, b2 = [], []
    partes_a, partes_b = iter(a), iter(b)
    x, y = next(partes_a, None), next(partes_b, None)
    while x is not None or y is not None:
        if isinstance(x, str):
            anadir(a2, x)
            anadir(b2, len(x))
            x = next(partes_a, None)
            continue
        if isinstance(y, str):
            anadir(a2, len(y))
            anadir(b2, y)
            y = next(partes_b, None)
            continue
        if x is None or y is None:
            raise ValueError("las operaciones no son del mismo texto")
        cuantos = min(abs(x), abs(y))
        if x > 0 and y > 0:
            anadir(a2, cuantos)
            anadir(b2, cuantos)
        elif x < 0 < y:
            anadir(a2, -cuantos)
        elif y < 0 < x:
            anadir(b2, -cuantos)
        # Si las dos borran lo mismo, ya está borrado.
        x = x - cuantos if x > 0 else x + cuantos
        y = y - cuantos if y > 0 else y + cuantos
        x = x or next(partes_a, None)
        y = y or next(partes_b, None)
    return a2, b2


def diferencia(antes, despues):
    """Operación que convierte un texto en otro, comparando palabra a palabra."""
    a, b = (re.findall(r"\w+|\W", texto) for texto in (antes, despues))
    operacion = []
    for tipo, a1, a2, b1, b2 in difflib.SequenceMatcher(None, a, b, autojunk=False).get_opcodes():
        largo = sum(map(len, a[a1:a2]))
        if tipo == "equal":
            anadir(operacion, largo)
        else:
            anadir(operacion, "".join(b[b1:b2]))
            anadir(operacion, -largo)
    return operacion


def mover(posicion, operacion):
    """Dónde queda un cursor después de una operación de otra persona."""
    recorrido, nueva = 0, posicion
    for parte in operacion:
        if recorrido > posicion or (recorrido == posicion and not isinstance(parte, int)):
            break
        if isinstance(parte, str):
            nueva += len(parte)
        elif parte > 0:
            recorrido += parte
        else:
            nueva -= min(-parte, posicion - recorrido)
            recorrido -= parte
    return nueva
