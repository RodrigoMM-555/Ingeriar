// Respuestas de asistencia hechas sin conexión (E-19). Se guardan en IndexedDB, la base de datos
// del navegador, y se envían al volver la conexión o al abrir otra vez la aplicación.
//
// - Una por usuario, evento y educando: si se cambia de idea sin conexión, vale la última.
// - Solo se envían con la sesión de quien las hizo; el servidor vuelve a comprobar el permiso,
//   la relación con el educando y el plazo, igual que si se enviaran en el momento.
// - Si el servidor las rechaza (por ejemplo, el plazo se cerró mientras tanto), se avisa y se
//   quitan de la cola. Si sigue sin haber conexión o el servidor falla, se quedan para el
//   siguiente intento.
// - Guardan solo números (usuario, evento, educando), la respuesta y la hora.
class IngeriarColaRespuestas {
    constructor({utilidades, url}) {
        this.utilidades = utilidades;
        this.url = url;
        this.base = null;
        this.enviando = false;
        this.alCambiar = null;
    }

    get disponible() {
        return "indexedDB" in window;
    }

    abrir() {
        if (!this.base) {
            this.base = new Promise((resolver, rechazar) => {
                const peticion = indexedDB.open("ingeriar", 1);
                peticion.onupgradeneeded = () => {
                    peticion.result.createObjectStore("respuestas", {keyPath: "clave"});
                };
                peticion.onsuccess = () => resolver(peticion.result);
                peticion.onerror = () => rechazar(peticion.error);
            });
        }
        return this.base;
    }

    // Ejecuta una operación sobre el almacén «respuestas» y espera a que termine la transacción.
    operar(modo, operacion) {
        return this.abrir().then((base) => new Promise((resolver, rechazar) => {
            const transaccion = base.transaction("respuestas", modo);
            const peticion = operacion(transaccion.objectStore("respuestas"));
            transaccion.oncomplete = () => resolver(peticion ? peticion.result : undefined);
            transaccion.onerror = () => rechazar(transaccion.error);
        }));
    }

    guardar(usuario, evento, educando, estado) {
        return this.operar("readwrite", (almacen) => almacen.put({
            clave: [usuario, evento, educando].join(":"),
            usuario, evento, educando, estado,
            fecha: new Date().toISOString()
        })).then(() => this.avisarCambio(usuario));
    }

    pendientes(usuario) {
        if (!this.disponible) {
            return Promise.resolve([]);
        }
        return this.operar("readonly", (almacen) => almacen.getAll())
            .then((todas) => todas.filter((respuesta) => respuesta.usuario === usuario))
            .catch(() => []);
    }

    quitar(clave) {
        return this.operar("readwrite", (almacen) => almacen.delete(clave));
    }

    avisarCambio(usuario) {
        return this.pendientes(usuario).then((lista) => {
            if (this.alCambiar) {
                this.alCambiar(lista.length);
            }
            return lista;
        });
    }

    // Envía las pendientes de este usuario, de una en una. Devuelve los mensajes de las que el
    // servidor ha rechazado.
    enviar(usuario) {
        if (this.enviando || !this.disponible) {
            return Promise.resolve([]);
        }
        this.enviando = true;
        const rechazadas = [];
        return this.pendientes(usuario).then((lista) => lista.reduce((cadena, respuesta) => cadena
            .then((seguir) => !seguir ? false : this.utilidades.enviarJson(this.url, {
                evento: respuesta.evento,
                educando: respuesta.educando,
                estado: respuesta.estado
            }).then(() => this.quitar(respuesta.clave)).then(() => true).catch((error) => {
                // Sin conexión, con la sesión caducada o con un fallo del servidor (5xx), se deja
                // todo para el siguiente intento. Solo un rechazo (4xx) la quita de la cola.
                if (error.sinConexion || this.utilidades.saliendo || !(error.estado >= 400 && error.estado < 500)) {
                    return false;
                }
                rechazadas.push(error.message);
                return this.quitar(respuesta.clave).then(() => true);
            })), Promise.resolve(true)))
            .then(() => this.avisarCambio(usuario))
            .then(() => rechazadas)
            .finally(() => {
                this.enviando = false;
            });
    }
}
