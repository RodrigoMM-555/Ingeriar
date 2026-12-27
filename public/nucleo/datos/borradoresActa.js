// E-71: lo escrito en un acta que todavía no ha llegado al servidor, guardado en el dispositivo
// (IndexedDB). Así no se pierde aunque se cierre la aplicación sin conexión. No tiene HTML.
//
// - Uno por usuario, reunión, punto y campo. Se quita en cuanto el servidor lo tiene.
// - Cada uno lleva también el texto del servidor del que partía y su revisión: con eso
//   IngeriarTextoCompartido une lo de los demás al volver, o avisa si no puede.
// - Solo se leen y se envían con la sesión de quien lo escribió. Se borran al salir de la sesión.
class IngeriarBorradoresActa {
    constructor() {
        this.usuario = null;
        this.base = null;
        // Los de este usuario: clave del texto → borrador.
        this.lista = new Map();
        this.leidos = null;
        this.alCambiar = () => {};
    }

    abrir() {
        this.base ??= new Promise((resolver, rechazar) => {
            const peticion = indexedDB.open("ingeriar-actas", 1);
            peticion.onupgradeneeded = () => peticion.result.createObjectStore("borradores", {keyPath: "id"});
            peticion.onsuccess = () => resolver(peticion.result);
            peticion.onerror = () => rechazar(peticion.error);
        });
        return this.base;
    }

    operar(modo, operacion) {
        return this.abrir().then((base) => new Promise((resolver, rechazar) => {
            const transaccion = base.transaction("borradores", modo);
            const peticion = operacion(transaccion.objectStore("borradores"));
            transaccion.oncomplete = () => resolver(peticion?.result);
            transaccion.onerror = transaccion.onabort = () => rechazar(transaccion.error);
        }));
    }

    // Los lee una vez. Sin IndexedDB (o en una ventana privada que no la deja) no hay ninguno.
    cargar(usuario) {
        if (this.usuario !== usuario) {
            this.usuario = usuario;
            this.leidos = this.operar("readonly", (almacen) => almacen.getAll())
                .then((todos) => todos.filter((uno) => uno.usuario === usuario).forEach((uno) => this.lista.set(uno.clave, uno)))
                .catch(() => {})
                .then(() => this.alCambiar());
        }
        return this.leidos;
    }

    id(clave) {
        return this.usuario + ":" + clave;
    }

    // datos: {reunion, fecha, punto, titulo, campo, texto, guardado, revision, enviado}.
    guardar(clave, datos) {
        const nuevo = !this.lista.has(clave);
        const borrador = {...datos, id: this.id(clave), clave, usuario: this.usuario};
        this.lista.set(clave, borrador);
        if (nuevo) {
            this.alCambiar();
        }
        return this.operar("readwrite", (almacen) => almacen.put(borrador)).then(() => true, () => false);
    }

    quitar(clave) {
        if (!this.lista.delete(clave)) {
            return Promise.resolve();
        }
        this.alCambiar();
        return this.operar("readwrite", (almacen) => almacen.delete(this.id(clave))).catch(() => {});
    }

    // Al salir de la sesión.
    vaciar() {
        return (this.leidos || Promise.resolve()).then(() => Promise.all([...this.lista.keys()].map((clave) => this.quitar(clave))));
    }
}
