// E-72: unión de cambios de texto hechos a la vez, con transformación de operaciones. Es la misma
// lógica que server/directo/texto.py, donde está explicada: una operación recorre el texto entero
// con números positivos (se deja igual), textos (se insertan) y números negativos (se borran).
class IngeriarOperacionesTexto {
    // Lo insertado va siempre antes de lo borrado.
    static anadir(operacion, parte) {
        if (!parte) {
            return;
        }
        const fin = operacion.length - 1;
        const ultima = operacion[fin];
        if (typeof parte === "string") {
            if (typeof ultima === "string") {
                operacion[fin] += parte;
            } else if (ultima < 0) {
                if (typeof operacion[fin - 1] === "string") {
                    operacion[fin - 1] += parte;
                } else {
                    operacion.splice(fin, 0, parte);
                }
            } else {
                operacion.push(parte);
            }
        } else if (typeof ultima === "number" && ultima > 0 === parte > 0) {
            operacion[fin] += parte;
        } else {
            operacion.push(parte);
        }
    }

    static aplicar(texto, operacion) {
        let resultado = "";
        let posicion = 0;
        operacion.forEach((parte) => {
            if (typeof parte === "string") {
                resultado += parte;
                return;
            }
            if (parte > 0) {
                resultado += texto.slice(posicion, posicion + parte);
            }
            posicion += Math.abs(parte);
        });
        if (posicion !== texto.length) {
            throw new Error("La operación no es de este texto");
        }
        return resultado;
    }

    // [a', b']. Si las dos insertan en el mismo sitio, lo de a va delante: a es siempre lo de este
    // navegador y b, lo que llega del servidor.
    static transformar(a, b) {
        const {anadir} = IngeriarOperacionesTexto;
        const a2 = [];
        const b2 = [];
        let i = 0;
        let j = 0;
        let x = a[i++];
        let y = b[j++];
        while (x !== undefined || y !== undefined) {
            if (typeof x === "string") {
                anadir(a2, x);
                anadir(b2, x.length);
                x = a[i++];
                continue;
            }
            if (typeof y === "string") {
                anadir(a2, y.length);
                anadir(b2, y);
                y = b[j++];
                continue;
            }
            if (x === undefined || y === undefined) {
                throw new Error("Las operaciones no son del mismo texto");
            }
            const cuantos = Math.min(Math.abs(x), Math.abs(y));
            if (x > 0 && y > 0) {
                anadir(a2, cuantos);
                anadir(b2, cuantos);
            } else if (x < 0 && y > 0) {
                anadir(a2, -cuantos);
            } else if (x > 0 && y < 0) {
                anadir(b2, -cuantos);
            }
            x = (x > 0 ? x - cuantos : x + cuantos) || a[i++];
            y = (y > 0 ? y - cuantos : y + cuantos) || b[j++];
        }
        return [a2, b2];
    }

    // Una sola operación que hace lo mismo que a y después b.
    static componer(a, b) {
        const {anadir} = IngeriarOperacionesTexto;
        const junta = [];
        let i = 0;
        let j = 0;
        let x = a[i++];
        let y = b[j++];
        while (x !== undefined || y !== undefined) {
            if (x < 0) {
                anadir(junta, x);
                x = a[i++];
                continue;
            }
            if (typeof y === "string") {
                anadir(junta, y);
                y = b[j++];
                continue;
            }
            if (x === undefined || y === undefined) {
                throw new Error("Las operaciones no van seguidas");
            }
            const largo = typeof x === "string" ? x.length : x;
            const cuantos = Math.min(largo, Math.abs(y));
            if (typeof x === "string") {
                // Lo insertado por a: b lo deja o lo borra.
                if (y > 0) {
                    anadir(junta, x.slice(0, cuantos));
                }
                x = x.slice(cuantos) || a[i++];
            } else {
                anadir(junta, y > 0 ? cuantos : -cuantos);
                x = x - cuantos || a[i++];
            }
            y = (y > 0 ? y - cuantos : y + cuantos) || b[j++];
        }
        return junta;
    }

    // Lo que cambia de un texto a otro, en un solo trozo. cursor: dónde ha quedado el cursor en el
    // nuevo; al repetir una letra, es lo único que dice cuál se ha escrito.
    static diferencia(antes, despues, cursor = 0) {
        const {anadir} = IngeriarOperacionesTexto;
        const comun = Math.min(antes.length, despues.length);
        const maximoFin = Math.min(comun, despues.length - cursor);
        let fin = 0;
        while (fin < maximoFin && antes[antes.length - 1 - fin] === despues[despues.length - 1 - fin]) {
            fin++;
        }
        let inicio = 0;
        while (inicio < comun - fin && antes[inicio] === despues[inicio]) {
            inicio++;
        }
        const operacion = [];
        anadir(operacion, inicio);
        anadir(operacion, despues.slice(inicio, despues.length - fin));
        anadir(operacion, inicio + fin - antes.length);
        anadir(operacion, fin);
        return operacion;
    }

    // Como diferencia(), pero palabra a palabra: para dos textos que se han separado bastante. Así se
    // conserva lo que tienen igual en medio de los cambios.
    static comparar(antes, despues) {
        const {anadir, diferencia} = IngeriarOperacionesTexto;
        const trozos = (texto) => texto.match(/[\p{L}\p{N}_]+|[^]/gu) || [];
        const a = trozos(antes);
        const b = trozos(despues);
        let inicio = 0;
        while (inicio < Math.min(a.length, b.length) && a[inicio] === b[inicio]) {
            inicio++;
        }
        let fin = 0;
        while (fin < Math.min(a.length, b.length) - inicio && a[a.length - 1 - fin] === b[b.length - 1 - fin]) {
            fin++;
        }
        const filas = a.length - fin - inicio;
        const columnas = b.length - fin - inicio;
        if (filas * columnas > 4000000) {
            return diferencia(antes, despues);
        }
        // Subsecuencia común más larga: tabla[i][j] = cuántos trozos iguales quedan desde ahí.
        const ancho = columnas + 1;
        const tabla = new Uint16Array((filas + 1) * ancho);
        for (let i = filas - 1; i >= 0; i--) {
            for (let j = columnas - 1; j >= 0; j--) {
                tabla[i * ancho + j] = a[inicio + i] === b[inicio + j]
                    ? tabla[(i + 1) * ancho + j + 1] + 1
                    : Math.max(tabla[(i + 1) * ancho + j], tabla[i * ancho + j + 1]);
            }
        }
        const operacion = [];
        const largo = (lista) => lista.reduce((suma, trozo) => suma + trozo.length, 0);
        anadir(operacion, largo(a.slice(0, inicio)));
        let i = 0;
        let j = 0;
        while (i < filas || j < columnas) {
            if (i < filas && j < columnas && a[inicio + i] === b[inicio + j]) {
                anadir(operacion, a[inicio + i].length);
                i++;
                j++;
            } else if (j < columnas && (i === filas || tabla[i * ancho + j + 1] >= tabla[(i + 1) * ancho + j])) {
                anadir(operacion, b[inicio + j++]);
            } else {
                anadir(operacion, -a[inicio + i++].length);
            }
        }
        anadir(operacion, largo(a.slice(a.length - fin)));
        return operacion;
    }

    // Dónde queda un cursor después de una operación de otra persona.
    static mover(posicion, operacion) {
        let recorrido = 0;
        let nueva = posicion;
        for (const parte of operacion) {
            if (recorrido > posicion || (recorrido === posicion && typeof parte === "string")) {
                break;
            }
            if (typeof parte === "string") {
                nueva += parte.length;
            } else if (parte > 0) {
                recorrido += parte;
            } else {
                nueva -= Math.min(-parte, posicion - recorrido);
                recorrido -= parte;
            }
        }
        return nueva;
    }
}
