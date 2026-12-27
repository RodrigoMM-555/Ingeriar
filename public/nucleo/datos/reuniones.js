// E-62: capa de datos de las reuniones (sin HTML). La comparten el escritorio y el móvil. El
// servidor (api/reuniones.php) comprueba el interruptor y el permiso en cada petición, y no
// envía nada de los puntos pedagógicos a quien no puede verlos.
class IngeriarDatosReuniones {
    // activas(): si el usuario tiene el apartado de reuniones (codigo.js).
    constructor({utilidades, activas}) {
        this.utilidades = utilidades;
        this.activas = activas;
        // Reunión que se está viendo (null = la próxima).
        this.idReunion = null;
        this.vaciar();
    }

    vaciar() {
        this.reunion = null;
        this.otras = [];
        this.asistencia = [];
        this.puntos = [];
        this.espera = [];
        this.apartados = [];
        this.comisiones = [];
    }

    // Archivos: «puntos» o «actas».
    cargarArchivo(pantalla) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=" + pantalla);
    }

    // E-63: la reunión que se está viendo con sus puntos, los que están en espera y los apartados.
    cargarReunion() {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=reunion" +
            (this.idReunion ? "&id=" + encodeURIComponent(this.idReunion) : ""))
            .then((datos) => Object.assign(this, datos))
            .catch((error) => {
                // Si la han anulado, la próxima vez se vuelve a la reunión que toque.
                this.idReunion = null;
                throw error;
            });
    }

    enviar(accion, datos) {
        return this.utilidades.enviarJson("api/reuniones.php?accion=" + accion, datos);
    }

    punto(id) {
        return [...this.puntos, ...this.espera].find((punto) => String(punto.id) === String(id)) || null;
    }

    abierta() {
        return this.reunion?.estado === "abierta";
    }

    // Reuniones en las que se puede poner un punto, por fecha.
    abiertas() {
        return [...(this.abierta() ? [this.reunion] : []), ...this.otras]
            .sort((a, b) => a.fecha.localeCompare(b.fecha));
    }

    predeterminados() {
        return this.apartados.filter((apartado) => apartado.reunion === null);
    }

    // Puntos seguidos del mismo apartado, en grupos: [{nombre, puntos}]. Ya llegan ordenados; el
    // nombre es null si no tienen apartado.
    static agrupar(puntos) {
        const grupos = [];
        puntos.forEach((punto) => {
            const ultimo = grupos[grupos.length - 1];
            if (ultimo && ultimo.nombre === punto.apartado_nombre) {
                ultimo.puntos.push(punto);
            } else {
                grupos.push({nombre: punto.apartado_nombre, puntos: [punto]});
            }
        });
        return grupos;
    }

    // Reuniones con la forma de un evento, para pintarlas en el calendario y en la agenda. No son
    // eventos: las familias no las reciben. Si fallan, el calendario sale sin ellas.
    paraCalendario() {
        if (!this.activas()) {
            return Promise.resolve([]);
        }
        return this.utilidades.obtenerJson("api/reuniones.php?accion=calendario")
            .then(({reuniones}) => reuniones.map((reunion) => ({
                id: "reunion-" + reunion.id,
                reunion: reunion.id,
                nombre: idioma.texto("menu.reunion"),
                tipo: "reunion",
                fecha_inicio: reunion.fecha,
                // Sin hora de fin: dura hasta que acaba el día.
                fecha_fin: reunion.fecha.substring(0, 10) + " 23:59:59",
                lugar: reunion.lugar
            })))
            .catch(() => []);
    }
}
