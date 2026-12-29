// E-62: capa de datos de las reuniones (sin HTML). La comparten el escritorio y el móvil. El
// servidor (api/reuniones.php) comprueba el interruptor y el permiso en cada petición, y no
// envía nada de los puntos pedagógicos a quien no puede verlos.
class IngeriarDatosReuniones {
    // activas(): si el usuario tiene el apartado de reuniones (codigo.js).
    // usuario(): el identificador de quien usa la aplicación.
    constructor({utilidades, activas, usuario}) {
        this.utilidades = utilidades;
        this.activas = activas;
        // Reunión que se está viendo (null = la próxima).
        this.idReunion = null;
        // E-65: textos del acta abiertos, por reunión, punto y campo.
        this.textos = new Map();
        this.vigilancia = null;
        // E-72: en directo. alCambio pone al día la pantalla que se está viendo.
        this.alCambio = null;
        this.recarga = null;
        // Quién está respondiendo: punto → identificador → nombre.
        this.responden = new Map();
        // Quién lo pinta en cada punto que se ve: clave de la ficha → función.
        this.pintoresRespuesta = new Map();
        this.directo = new IngeriarDirecto({
            utilidades,
            alRecibir: (mensaje) => this.recibir(mensaje),
            alCambiarEstado: (conectado) => this.alCambiarDirecto(conectado)
        });
        // E-71: lo del acta que falta por enviar, en el dispositivo.
        this.usuario = usuario;
        this.borradores = new IngeriarBorradoresActa();
        // E-79: reuniones ya pedidas («» = la que toque) → lo que respondió el servidor.
        this.precargadas = new Map();
        // La próxima carga puede usar una de ellas: es la que abre la pantalla, no la que la pone al día.
        this.conPrecarga = false;
        this.vaciar();
        // El móvil puede cerrar la aplicación sin avisar al dejarla en segundo plano.
        ["pagehide", "visibilitychange"].forEach((tipo) => (tipo === "pagehide" ? window : document).addEventListener(tipo, () =>
            document.visibilityState === "hidden" && this.textos.forEach((texto) => texto.esperaBorrador && texto.apuntarYa())));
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
        // E-74: las de antes y después por fecha ({id, fecha…} o null) y cuál es la que toca.
        this.anterior = null;
        this.siguiente = null;
        this.proxima = null;
        // E-67: la última acta archivada de la que se ve, y las reuniones con el acta por revisar.
        this.acta = null;
        this.por_revisar = [];
        this.asistencia = [];
        this.yo = {};
        // Quién ha relevado como encargado a quien usa la pantalla.
        this.relevadoPor = null;
        this.puntos = [];
        // E-66: las que se revisan en la reunión que se ve. Las de cada punto van con él.
        this.tareas = [];
        this.espera = [];
        this.apartados = [];
        this.comisiones = [];
    }

    // Archivos: «puntos» o «actas».
    cargarArchivo(pantalla, buscar = "") {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=" + pantalla + "&buscar=" + encodeURIComponent(buscar));
    }

    // E-63: la reunión que se está viendo con sus puntos, los que están en espera y los apartados.
    cargarReunion() {
        const id = this.idReunion;
        const precargada = this.conPrecarga && this.precargada(id);
        this.conPrecarga = false;
        return this.borradores.cargar(this.usuario()).then(() => (precargada ? JSON.parse(precargada) : this.pedirReunion(id)))
            .then((datos) => {
                if (precargada) {
                    this.comprobarPrecargada(id, precargada, datos.reunion?.id);
                } else {
                    this.recordar(id, datos);
                }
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
                [...this.tareas, ...this.puntos].forEach((punto) => ["acta", "conclusion"].forEach((campo) =>
                    this.textos.get(this.claveTexto(punto, campo))?.sincronizar(punto[campo] || "", punto[campo + "_revision"])));
                // Lo que quedó sin enviar otra vez sigue desde aquí.
                [...this.tareas, ...this.puntos].forEach((punto) => ["acta", "conclusion"].forEach((campo) =>
                    this.borradores.lista.has(this.claveTexto(punto, campo)) && this.textoDe(punto, campo)));
            })
            .catch((error) => {
                // Si la han anulado, la próxima vez se vuelve a la reunión que toque.
                this.idReunion = null;
                throw error;
            });
    }

    // ---------- E-79: la anterior y la siguiente, pedidas antes de pasar a ellas ----------

    pedirReunion(id) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=reunion" + (id ? "&id=" + encodeURIComponent(id) : ""));
    }

    // Una en curso cambia a cada momento, y su acta se escribe a la vez: esa se pide siempre.
    recordar(id, datos) {
        if (datos.reunion?.estado !== "en_curso") {
            this.precargadas.set(String(id || ""), JSON.stringify(datos));
        } else {
            this.precargadas.delete(String(id || ""));
        }
    }

    precargada(id) {
        const texto = this.precargadas.get(String(id || ""));
        const abierta = texto && JSON.parse(texto).reunion?.id;
        // Con algo del acta abierto en esta pantalla, manda lo del servidor.
        return texto && ![...this.textos].some(([clave, uno]) => clave.startsWith(abierta + "-") && uno.pendiente()) ? texto : null;
    }

    precargarVecinas() {
        if (this.enCurso()) {
            return;
        }
        [this.anterior, this.siguiente].filter((vecina) => vecina && !this.precargadas.has(String(vecina.id))).forEach(({id}) => {
            const {cambios} = this.utilidades;
            this.pedirReunion(id).then((datos) => cambios === this.utilidades.cambios && this.recordar(id, datos)).catch(() => {});
        });
    }

    // Se ha enseñado lo precargado: cuando acaba de deslizarse se mira si ha cambiado.
    comprobarPrecargada(id, texto, vista) {
        setTimeout(() => {
            if (this.reunion?.id !== vista) {
                return;
            }
            this.pedirReunion(id).then((datos) => {
                this.recordar(id, datos);
                if (this.reunion?.id === vista && JSON.stringify(datos) !== texto) {
                    this.recargar(0);
                }
            }).catch((error) => {
                this.precargadas.delete(String(id || ""));
                if (error.estado && this.reunion?.id === vista) {
                    this.recargar(0);
                }
            });
        }, IngeriarUtilidades.DESLIZAR + 40);
    }

    propuesta(dia) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=propuesta" + (dia ? "&dia=" + encodeURIComponent(dia) : ""));
    }

    historialTarea(id) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=historial_tarea&id=" + encodeURIComponent(id));
    }

    destinatarios(punto) {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=destinatarios&punto=" + encodeURIComponent(punto));
    }

    // Las pendientes de quien usa la aplicación, para su inicio. Si fallan, el inicio sale sin ellas.
    misTareas() {
        return !this.activas() ? Promise.resolve([])
            : this.utilidades.obtenerJson("api/reuniones.php?accion=mis_tareas").then(({tareas}) => tareas).catch(() => []);
    }

    enviar(accion, datos) {
        const olvidar = () => this.precargadas.clear();
        olvidar();
        return this.utilidades.enviarJson("api/reuniones.php?accion=" + accion, datos).finally(olvidar);
    }

    punto(id) {
        return [...this.tareas, ...this.puntos, ...this.espera].find((punto) => String(punto.id) === String(id)) || null;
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

    // Mantiene al día la reunión que se ve: en directo (E-72) y, además, preguntando cada poco si ha
    // cambiado. Si es así, la carga y llama a alCambio. Sigue mientras viva() sea cierto. Solo hay una
    // vigilancia: empezar otra para la anterior.
    vigilar(viva, alCambio) {
        clearTimeout(this.vigilancia);
        this.alCambio = () => viva() && alCambio();
        this.precargarVecinas();
        if (!this.reunion || !["abierta", "en_curso"].includes(this.reunion.estado)) {
            this.directo.cerrar();
            return;
        }
        const {id} = this.reunion;
        this.directo.conectar(id);
        this.vigilancia = setTimeout(() => {
            if (!viva()) {
                this.directo.cerrar();
                return;
            }
            const {version} = this.reunion;
            const seguir = () => viva() && this.vigilar(viva, alCambio);
            // Con la pestaña o la aplicación en segundo plano no hace falta.
            if (document.hidden) {
                seguir();
                return;
            }
            this.utilidades.obtenerJson("api/reuniones.php?accion=cambios&id=" + id).then((cambios) => {
                // Si al guardar algo propio ya se ha cargado otra versión, no se repite.
                if (cambios.version !== version && this.reunion?.version === version && viva()) {
                    // En directo no debería pasar: se ha perdido un aviso, y puede faltarle también a él.
                    this.directo.renovar();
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
        }, this.directo.conectado ? 30000 : (this.enCurso() ? 3000 : 15000));
    }

    // ---------- E-72: en directo ----------

    alCambiarDirecto(conectado) {
        this.responden.clear();
        this.alResponder();
        if (conectado) {
            this.abiertos?.forEach((texto) => texto.abrir());
        } else {
            this.textos.forEach((texto) => texto.cortar());
        }
        // Lo que haya pasado sin conexión, y a partir de ahora el ritmo que toque.
        if (this.reunion && this.alCambio) {
            this.recargar(0);
        }
    }

    recibir(mensaje) {
        if (mensaje.t === "version") {
            const {reunion} = this;
            if (!reunion || mensaje.version <= reunion.version && mensaje.version !== 0) {
                return;
            }
            // Una letra más en el acta no obliga a cargarlo todo: ya llega por su lado.
            if (mensaje.solo_texto && mensaje.version === reunion.version + 1) {
                reunion.version = mensaje.version;
            } else {
                this.recargar();
            }
        } else if (mensaje.t === "dentro") {
            mensaje.responden.forEach((quien) => this.anotarRespuesta({...quien, si: true}));
            if (this.reunion && mensaje.version !== this.reunion.version) {
                this.recargar(0);
            }
        } else if (mensaje.t === "responde") {
            this.anotarRespuesta(mensaje);
        } else if (this.reunion) {
            this.textos.get([this.reunion.id, mensaje.punto, mensaje.campo].join("-"))?.recibir(mensaje);
        }
    }

    // Con un poco de azar, para que no pregunten todas las pantallas en el mismo instante.
    recargar(espera = 50 + Math.random() * 250) {
        clearTimeout(this.recarga);
        this.recarga = setTimeout(() => this.cargarReunion().catch((error) => {
            // La han anulado: a la que toque.
            if (error.estado === 404) {
                return this.cargarReunion();
            }
            throw error;
        }).then(() => this.alCambio?.()).catch(() => {}), espera);
    }

    anotarRespuesta({punto, de, nombre, si}) {
        const quienes = this.responden.get(punto) || new Map();
        if (si) {
            quienes.set(de, nombre);
        } else {
            quienes.delete(de);
        }
        this.responden.set(punto, quienes);
        this.alResponder();
    }

    alResponder() {
        this.pintoresRespuesta.forEach((pintar) => pintar());
    }

    // Que los demás vean que se está respondiendo. Se quita solo si se deja de escribir.
    estoyRespondiendo(punto, si) {
        clearTimeout(this.finRespuesta);
        if (si) {
            this.finRespuesta = setTimeout(() => this.estoyRespondiendo(punto, false), 10000);
        }
        if (this.respondiendo !== (si ? punto : null)) {
            // Al pasar a responder otro punto, el de antes se suelta.
            if (si && this.respondiendo) {
                this.directo.enviar({t: "responde", punto: this.respondiendo, si: false});
            }
            this.respondiendo = si ? punto : null;
            this.directo.enviar({t: "responde", punto, si});
        }
    }

    // ---------- E-65: textos del acta ----------

    claveTexto(punto, campo) {
        return [punto.reunion, punto.id, campo].join("-");
    }

    // campo: «acta» o «conclusion».
    textoDe(punto, campo) {
        const clave = this.claveTexto(punto, campo);
        if (!this.textos.has(clave)) {
            const fecha = this.reunion.fecha;
            const borrador = this.borradores.lista.get(clave);
            this.textos.set(clave, new IngeriarTextoCompartido({
                texto: punto[campo] || "",
                revision: punto[campo + "_revision"],
                enviar: (texto, revision) => this.enviar("guardar_texto_punto",
                    {id: punto.id, reunion: punto.reunion, campo, texto, revision}),
                transmitir: (mensaje) => this.directo.enviar({...mensaje, punto: punto.id, campo}),
                alCortar: () => this.directo.reiniciar(),
                apuntar: (nuevo) => (nuevo
                    ? this.borradores.guardar(clave, {...nuevo, reunion: punto.reunion, fecha, punto: punto.id, titulo: punto.titulo, campo})
                    : this.borradores.quitar(clave))
            }));
            if (borrador) {
                this.textos.get(clave).recuperar(borrador);
                this.borradores.alCambiar();
            }
        }
        return this.textos.get(clave);
    }

    // Los textos de los puntos que se están viendo: son los que se siguen en directo.
    seguirTextos(puntos) {
        const textos = puntos.flatMap((punto) => ["acta", "conclusion"].map((campo) => this.textoDe(punto, campo)));
        this.abiertos?.filter((texto) => !textos.includes(texto) && texto.enDirecto).forEach((texto) =>
            texto.guardar().then(() => {
                // Si se ha vuelto a abrir mientras tanto, se queda.
                if (!this.abiertos.includes(texto) && !texto.pendiente()) {
                    texto.transmitir({t: "cerrar"});
                    texto.cortar();
                }
            }));
        this.abiertos = textos;
        if (this.enCurso()) {
            textos.forEach((texto) => texto.abrir());
        }
    }

    // Si hay algo escrito que no se ha podido guardar, aunque ya no se pueda escribir.
    hayTextoPendiente(punto, campo) {
        return Boolean(this.textos.get(this.claveTexto(punto, campo))?.pendiente());
    }

    textosPendientes() {
        return [...this.textos.values()].filter((texto) => texto.pendiente());
    }

    // E-71: envía lo que quedó de otra vez, sin tener que abrir la reunión. Lo que ya está abierto se
    // envía solo. Si alguien ha escrito a la vez o ya no se puede, se queda: se decide al abrirla.
    enviarBorradores() {
        this.enviandoBorradores ??= this.borradores.cargar(this.usuario()).then(async () => {
            for (const {clave, punto, reunion, campo, texto, revision, enviado} of [...this.borradores.lista.values()]) {
                if (!this.textos.has(clave)) {
                    const guardar = (sobre) => this.enviar("guardar_texto_punto", {id: punto, reunion, campo, texto, revision: sobre});
                    // Si lo que hay es lo que se mandó antes sin que llegara la respuesta, se sigue desde ahí.
                    await guardar(revision).catch((error) => {
                        if (error.actual && enviado && error.actual.texto === enviado.trim()) {
                            return guardar(error.actual.revision);
                        }
                        throw error;
                    }).then(() => !this.textos.has(clave) && this.borradores.quitar(clave)).catch(() => {});
                }
            }
        }).finally(() => {
            this.enviandoBorradores = null;
        });
        return this.enviandoBorradores;
    }

    // Los que hay que avisar de que siguen aquí. Con conexión, los de la reunión que se está viendo no:
    // su cuadro ya dice cómo van.
    borradoresSueltos() {
        return [...this.borradores.lista.keys()].filter((clave) => !navigator.onLine || !this.textos.has(clave)).length;
    }

    descartarBorrador(clave) {
        const texto = this.textos.get(clave);
        clearTimeout(texto?.temporizador);
        clearTimeout(texto?.esperaBorrador);
        this.textos.delete(clave);
        return this.borradores.quitar(clave);
    }

    // Al salir de la sesión, ya avisado: nada de lo escrito se queda en el dispositivo.
    olvidarTextos() {
        this.textos.forEach((texto) => {
            texto.apuntar = () => {};
            clearTimeout(texto.temporizador);
        });
        this.textos.clear();
        return this.borradores.vaciar();
    }

    guardarTextos() {
        return Promise.all(this.textosPendientes().map((texto) => texto.guardar()));
    }

    // E-75: los que salen siempre, para Configuración.
    apartadosBase() {
        return this.utilidades.obtenerJson("api/reuniones.php?accion=apartados_base");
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
            .then(({reuniones}) => reuniones.map(IngeriarDatosReuniones.comoEvento))
            .catch(() => []);
    }

    // Una reunión con la forma de un evento del calendario.
    static comoEvento(reunion) {
        return {
            id: "reunion-" + reunion.id,
            reunion: reunion.id,
            nombre: idioma.texto("reuniones.de_kraal"),
            tipo: "reunion",
            fecha_inicio: reunion.fecha,
            // Sin hora de fin: dura hasta que acaba el día.
            fecha_fin: reunion.fecha.substring(0, 10) + " 23:59:59",
            lugar: reunion.lugar
        };
    }
}
