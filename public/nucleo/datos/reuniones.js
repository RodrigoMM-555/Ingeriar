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
        // E-65: textos del acta abiertos, por reunión, punto y campo.
        this.textos = new Map();
        this.vigilancia = null;
        this.vaciar();
        // Cerrar o recargar la página con algo sin guardar pide confirmación.
        window.addEventListener("beforeunload", (evento) => {
            if (this.textosPendientes().length) {
                this.guardarTextos();
                evento.preventDefault();
            }
        });
    }

    vaciar() {
        this.reunion = null;
        this.otras = [];
        this.asistencia = [];
        this.yo = {};
        // Quién ha relevado como encargado a quien usa la pantalla.
        this.relevadoPor = null;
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
            .then((datos) => {
                const antes = this.reunion;
                const eraEncargado = this.yo.encargado && antes?.id === datos.reunion?.id;
                Object.assign(this, datos);
                if (this.yo.encargado || !this.enCurso()) {
                    this.relevadoPor = null;
                } else if (eraEncargado && this.reunion.encargado) {
                    this.relevadoPor = this.reunion.encargado;
                }
                // Al terminar se sigue viendo la misma, no la próxima.
                if (this.enCurso()) {
                    this.idReunion = this.reunion.id;
                }
                this.puntos.forEach((punto) => ["acta", "conclusion"].forEach((campo) =>
                    this.textos.get(this.claveTexto(punto, campo))?.sincronizar(punto[campo] || "", punto[campo + "_revision"])));
            })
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

    enCurso() {
        return this.reunion?.estado === "en_curso";
    }

    // Reuniones en las que se puede poner un punto, por fecha: las abiertas y la que está en curso,
    // si se participa en ella.
    abiertas() {
        return [...(this.abierta() || this.yo.participa ? [this.reunion] : []),
            ...this.otras.filter((otra) => otra.estado === "abierta")]
            .sort((a, b) => a.fecha.localeCompare(b.fecha));
    }

    // Puntos que se quedarían sin tratar si la reunión terminase ahora.
    sinTachar() {
        return this.puntos.filter((punto) => !punto.tachado && !punto.movido);
    }

    // ---------- E-65: en directo ----------

    // Pregunta cada poco si la reunión ha cambiado y, si es así, la carga y llama a alCambio. Sigue
    // mientras viva() sea cierto. Solo hay una vigilancia: empezar otra para la anterior.
    vigilar(viva, alCambio) {
        clearTimeout(this.vigilancia);
        if (!this.reunion || !["abierta", "en_curso"].includes(this.reunion.estado)) {
            return;
        }
        const {id, version} = this.reunion;
        this.vigilancia = setTimeout(() => {
            if (!viva()) {
                return;
            }
            const seguir = () => viva() && this.vigilar(viva, alCambio);
            // Con la pestaña o la aplicación en segundo plano no hace falta.
            if (document.hidden) {
                seguir();
                return;
            }
            this.utilidades.obtenerJson("api/reuniones.php?accion=cambios&id=" + id).then((cambios) => {
                // Si al guardar algo propio ya se ha cargado otra versión, no se repite.
                if (cambios.version !== version && this.reunion?.version === version && viva()) {
                    return this.cargarReunion().then(() => viva() && alCambio());
                }
                return null;
            }).catch((error) => {
                // Si la han anulado, se pasa a la que toque. Sin conexión, se sigue probando.
                if (error.estado === 404 && viva()) {
                    this.idReunion = null;
                    return this.cargarReunion().then(() => viva() && alCambio());
                }
                return null;
            }).catch(() => {}).then(seguir);
        }, this.enCurso() ? 3000 : 15000);
    }

    // ---------- E-65: textos del acta ----------

    claveTexto(punto, campo) {
        return [punto.reunion, punto.id, campo].join("-");
    }

    // campo: «acta» o «conclusion».
    textoDe(punto, campo) {
        const clave = this.claveTexto(punto, campo);
        if (!this.textos.has(clave)) {
            this.textos.set(clave, new IngeriarTextoCompartido({
                texto: punto[campo] || "",
                revision: punto[campo + "_revision"],
                enviar: (texto, revision) => this.enviar("guardar_texto_punto",
                    {id: punto.id, reunion: punto.reunion, campo, texto, revision})
            }));
        }
        return this.textos.get(clave);
    }

    // Si hay algo escrito que no se ha podido guardar, aunque ya no se pueda escribir.
    hayTextoPendiente(punto, campo) {
        return Boolean(this.textos.get(this.claveTexto(punto, campo))?.pendiente());
    }

    textosPendientes() {
        return [...this.textos.values()].filter((texto) => texto.pendiente());
    }

    guardarTextos() {
        return Promise.all(this.textosPendientes().map((texto) => texto.guardar()));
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
