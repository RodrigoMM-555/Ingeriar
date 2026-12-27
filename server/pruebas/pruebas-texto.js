// E-72: pruebas de la unión de cambios en el navegador, con el código de verdad y un servidor
// simulado. Uso: node server/pruebas/pruebas-texto.js
// Varias pantallas escriben, borran, se cortan y vuelven al azar; al final todas tienen que tener
// el mismo texto que el servidor, y no puede faltar ni repetirse nada de lo insertado.
const fs = require("fs");
const vm = require("vm");
const carpeta = __dirname + "/../../public/nucleo/datos/";
global.idioma = {texto: (clave) => clave};
vm.runInThisContext(["operacionesTexto", "textoCompartido"].map((nombre) => fs.readFileSync(carpeta + nombre + ".js", "utf8")).join("\n")
    + "\nglobalThis.Op = IngeriarOperacionesTexto; globalThis.Texto = IngeriarTextoCompartido;");
let semilla = Number(process.argv[2]) || 72;
const azar = (n) => {
    semilla = (semilla * 1103515245 + 12345) % 2147483648;
    return Math.floor(semilla / 2147483648 * n);
};
const comprobar = (cierto, mensaje) => {
    if (!cierto) {
        console.log("FALLO  " + mensaje);
        process.exit(1);
    }
};

// 1. Operaciones sueltas.
const operacion = (texto) => {
    const op = [];
    for (let i = 0; i < texto.length;) {
        const n = Math.min(1 + azar(4), texto.length - i);
        if (azar(3) === 0) {
            Op.anadir(op, "xyz".slice(azar(3)));
        }
        Op.anadir(op, azar(3) ? n : -n);
        i += n;
    }
    if (azar(3) === 0) {
        Op.anadir(op, "fin");
    }
    return op;
};
for (let i = 0; i < 40000; i++) {
    const texto = "aab\n😀cc".repeat(3).slice(0, azar(20));
    const [a, b] = [operacion(texto), operacion(texto)];
    const [a2, b2] = Op.transformar(a, b);
    comprobar(Op.aplicar(Op.aplicar(texto, a), b2) === Op.aplicar(Op.aplicar(texto, b), a2), "transformar");
    const medio = Op.aplicar(texto, a);
    const c = operacion(medio);
    comprobar(Op.aplicar(texto, Op.componer(a, c)) === Op.aplicar(medio, c), "componer");
    comprobar(Op.aplicar(texto, Op.comparar(texto, medio)) === medio, "comparar");
    comprobar(Op.aplicar(texto, Op.diferencia(texto, medio, azar(medio.length + 1))) === medio, "diferencia");
}
console.log("OK     operaciones: transformar, componer y diferencia");

// 2. Pantallas y servidor. Los mensajes llegan en orden, pero con retrasos distintos.
for (let ronda = 0; ronda < 400; ronda++) {
    // En las rondas impares el servidor además se reinicia: solo se puede exigir que acaben igual.
    const reinicios = ronda % 2 === 1;
    const servidor = {texto: "inicio", rev: 0, vida: 1, historia: []};
    const pantallas = [0, 1, 2].map((id) => {
        const p = {id: id + 1, ida: [], vuelta: [], conectada: false};
        p.texto = new Texto({texto: "inicio", revision: 1, enviar: () => new Promise(() => {}), alCortar: () => {},
            transmitir: (mensaje) => p.conectada && Boolean(p.ida.push(JSON.parse(JSON.stringify(mensaje))))});
        return p;
    });
    const conectar = (p) => {
        p.conectada = true;
        p.texto.abrir();
    };
    const atender = (p) => {
        const mensaje = p.ida.shift();
        if (mensaje?.t === "abrir") {
            p.vuelta.push({t: "texto", texto: servidor.texto, rev: servidor.rev, vida: servidor.vida, revision: 1, guardado: true,
                cursores: [], pasados: mensaje.vida === servidor.vida
                    ? servidor.historia.slice(mensaje.rev).map(([op, autor]) => [op, autor === p.id]) : undefined});
            p.dentro = true;
        }
        if (mensaje?.t !== "op") {
            return;
        }
        let {op} = mensaje;
        servidor.historia.slice(mensaje.rev).forEach(([otra]) => {
            [op] = Op.transformar(op, otra);
        });
        servidor.texto = Op.aplicar(servidor.texto, op);
        servidor.historia.push([op, p.id]);
        servidor.rev++;
        pantallas.filter((otra) => otra.dentro && otra !== p).forEach((otra) =>
            otra.vuelta.push({t: "op", op, rev: servidor.rev, de: p.id, nombre: "x", cursor: null}));
        if (p.conectada) {
            p.vuelta.push({t: "ok", rev: servidor.rev, n: mensaje.n});
        }
    };
    const cortar = (p) => {
        p.conectada = false;
        p.dentro = false;
        p.ida = [];
        p.vuelta = [];
        p.texto.cortar();
    };
    pantallas.forEach(conectar);
    const puestas = [];
    for (let paso = 0; paso < 150; paso++) {
        const p = pantallas[azar(3)];
        const suerte = azar(20);
        if (suerte < 7) {
            // Cada inserción es una marca única, para saber si falta o se repite.
            const donde = azar(p.texto.texto.length + 1);
            const marca = String.fromCharCode(0x4e00 + puestas.length);
            puestas.push(marca);
            p.texto.escribir(p.texto.texto.slice(0, donde) + marca + p.texto.texto.slice(donde), [donde + 1, donde + 1]);
        } else if (suerte < 12) {
            atender(p);
        } else if (suerte < 18) {
            const mensaje = p.vuelta.shift();
            if (mensaje) {
                p.texto.recibir(mensaje);
            }
        } else if (suerte === 18 && p.conectada) {
            // Corte: se pierde lo que iba de camino en los dos sentidos.
            cortar(p);
        } else if (suerte === 19 && reinicios && azar(4) === 0) {
            pantallas.filter((otra) => otra.conectada).forEach(cortar);
            Object.assign(servidor, {rev: 0, vida: servidor.vida + 1, historia: []});
        } else if (!p.conectada) {
            conectar(p);
        }
    }
    pantallas.filter((p) => !p.conectada).forEach(conectar);
    while (pantallas.some((p) => p.ida.length || p.vuelta.length)) {
        pantallas.forEach((p) => {
            atender(p);
            while (p.vuelta.length) {
                p.texto.recibir(p.vuelta.shift());
            }
        });
    }
    const textos = pantallas.map((p) => p.texto.texto);
    comprobar(textos.every((texto) => texto === servidor.texto), `ronda ${ronda}: ${JSON.stringify([servidor.texto, ...textos])}`);
    puestas.filter(() => !reinicios).forEach((marca) => comprobar(servidor.texto.split(marca).length === 2, `ronda ${ronda}: ${marca} falta o se repite`));
    comprobar(pantallas.every((p) => !p.texto.pendiente()), "queda algo sin enviar");
}
console.log("OK     400 reuniones simuladas con 3 pantallas, retrasos y cortes: todas acaban igual y, sin reinicios del servidor, no falta ni se repite nada");
process.exit(0);
