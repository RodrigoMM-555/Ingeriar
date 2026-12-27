// E-48: capa de datos de los eventos. Pide a la API, filtra y calcula; no crea HTML.
// La usan el escritorio (IngeriarCalendario, el dashboard y la galería) y el móvil (agenda,
// evento y respuesta del tutor). Los permisos los comprueba siempre el servidor: aquí solo
// llegan los eventos y las asistencias que el usuario puede ver.
class IngeriarDatosEventos {
    // reuniones (E-63): devuelve la promesa de las reuniones con forma de evento, para el calendario.
    constructor({utilidades, cola = null, reuniones = null}) {
        this.utilidades = utilidades;
        // E-19: respuestas hechas sin conexión (IngeriarColaRespuestas), si el navegador lo admite.
        this.cola = cola && cola.disponible ? cola : null;
        // Últimos eventos cargados (todos los que el usuario puede ver).
        this.eventos = [];
        // E-63: aparte de los eventos, porque no lo son (ni asistencia, ni circular, ni galería).
        this.pedirReuniones = reuniones;
        this.reuniones = [];
    }

    cargar() {
        return Promise.all([
            this.utilidades.obtenerJson("api/superapi.php?ruta=tabla&tabla=eventos"),
            this.pedirReuniones ? this.pedirReuniones() : []
        ]).then(([datos, reuniones]) => {
            this.eventos = datos.registros || [];
            this.reuniones = reuniones;
            return this.eventos;
        });
    }

    // Lo que se pinta en el calendario y en la agenda: los eventos y las reuniones.
    todos() {
        return [...this.eventos, ...this.reuniones];
    }

    buscarReunion(id) {
        return this.reuniones.find((reunion) => reunion.id === id) || null;
    }

    buscar(id) {
        return this.eventos.find((evento) => String(evento.id) === String(id)) || null;
    }

    // Fecha local en formato AAAA-MM-DD (la de las fechas de los eventos).
    static formatearFecha(fecha) {
        return [
            fecha.getFullYear(),
            String(fecha.getMonth() + 1).padStart(2, "0"),
            String(fecha.getDate()).padStart(2, "0")
        ].join("-");
    }

    // Eventos que pasan por algún día entre dos fechas (incluidas), cada uno una vez y
    // ordenados por inicio (E-46).
    entre(desde, hasta) {
        const inicio = IngeriarDatosEventos.formatearFecha(desde);
        const fin = IngeriarDatosEventos.formatearFecha(hasta);
        return this.todos().filter((evento) => {
            const fechaInicio = evento.fecha_inicio?.substring(0, 10);
            const fechaFin = evento.fecha_fin?.substring(0, 10);
            return fechaInicio && fechaFin && fechaInicio <= fin && fechaFin >= inicio;
        }).sort((a, b) => a.fecha_inicio.localeCompare(b.fecha_inicio));
    }

    delMes(fechaMes) {
        const año = fechaMes.getFullYear();
        const mes = fechaMes.getMonth();
        return this.entre(new Date(año, mes, 1), new Date(año, mes + 1, 0));
    }

    // Eventos que pasan por un día (AAAA-MM-DD), también los de varios días (E-39).
    delDia(fecha) {
        return this.todos().filter((evento) =>
            evento.fecha_inicio.substring(0, 10) <= fecha && evento.fecha_fin.substring(0, 10) >= fecha)
            .sort((a, b) => a.fecha_inicio.localeCompare(b.fecha_inicio));
    }

    // E-48: los que todavía no han terminado, por inicio (agenda del móvil).
    proximos(ahora = new Date()) {
        return this.todos()
            .filter((evento) => evento.fecha_fin && new Date(evento.fecha_fin.replace(" ", "T")) >= ahora)
            .sort((a, b) => a.fecha_inicio.localeCompare(b.fecha_inicio));
    }

    // E-48: agrupa por día ([{fecha, eventos}]). Un evento que ya ha empezado va en el día de
    // hoy, que es cuando sigue ocurriendo.
    static agruparPorDia(eventos, ahora = new Date()) {
        const hoy = IngeriarDatosEventos.formatearFecha(ahora);
        const grupos = [];
        eventos.forEach((evento) => {
            const inicio = evento.fecha_inicio.substring(0, 10);
            const fecha = inicio < hoy ? hoy : inicio;
            let grupo = grupos.find((existente) => existente.fecha === fecha);
            if (!grupo) {
                grupo = {fecha, eventos: []};
                grupos.push(grupo);
            }
            grupo.eventos.push(evento);
        });
        return grupos.sort((a, b) => a.fecha.localeCompare(b.fecha));
    }

    static eventoPasado(evento) {
        return Boolean(evento.fecha_fin) && new Date(evento.fecha_fin.replace(" ", "T")) < new Date();
    }

    // ---------- Respuestas del tutor (asistencia.responder_propios) ----------

    // Sus educandos convocados al evento, con su respuesta y sus documentos. E-19: encima, las
    // respuestas hechas sin conexión que aún no se han enviado.
    asistenciaTutor(idEvento) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=asistencia_tutor&evento=" + encodeURIComponent(idEvento))
            .then((asistencias) => !this.cola || !usuarioActual ? asistencias
                : this.cola.pendientes(usuarioActual.id).then((pendientes) => {
                    pendientes.filter((pendiente) => String(pendiente.evento) === String(idEvento))
                        .forEach((pendiente) => {
                            const asistencia = asistencias.find((fila) =>
                                String(fila.educando_id) === String(pendiente.educando));
                            if (asistencia) {
                                asistencia.estado = pendiente.estado;
                            }
                        });
                    return asistencias;
                }));
    }

    // E-19: sin conexión, la respuesta se guarda en la cola y se envía al volver; la promesa se
    // cumple igual, con {encolada: true}.
    responder(idEvento, idEducando, estado) {
        return this.utilidades.enviarJson("api/superapi.php?ruta=asistencia_tutor", {
            evento: idEvento,
            educando: idEducando,
            estado
        }).catch((error) => {
            if (!error.sinConexion || !this.cola || !usuarioActual) {
                throw error;
            }
            return this.cola.guardar(usuarioActual.id, Number(idEvento), Number(idEducando), estado)
                .then(() => ({encolada: true}));
        });
    }

    // Plazo para responder: lo calcula el servidor (E-18) y llega con cada asistencia. Devuelve
    // si se puede responder y qué aviso toca: clave de asistencia.* y la fecha que lleva.
    static plazo(asistencias, evento) {
        const plazo = asistencias[0];
        const cerrado = plazo ? !plazo.respuestas_abiertas : IngeriarDatosEventos.eventoPasado(evento);
        if (cerrado) {
            if (plazo && plazo.respuestas_desde && new Date(plazo.respuestas_desde.replace(" ", "T")) > new Date()) {
                return {abierto: false, aviso: "se_abren", fecha: plazo.respuestas_desde};
            }
            return plazo
                ? {abierto: false, aviso: "plazo_terminado", fecha: plazo.respuestas_hasta}
                : {abierto: false, aviso: "evento_terminado", fecha: null};
        }
        return plazo && plazo.respuestas_hasta
            ? {abierto: true, aviso: "responder_hasta", fecha: plazo.respuestas_hasta}
            : {abierto: true, aviso: null, fecha: null};
    }

    // Circular («circular») o autorización de ausencia («ausencia») de un educando: estado,
    // si está entregada y las direcciones para descargarla rellena, verla y entregarla (E-21, E-28).
    static documentoTutor(tipo, evento, asistencia) {
        const esCircular = tipo === "circular";
        const consulta = "&evento=" + encodeURIComponent(evento.id) +
            "&educando=" + encodeURIComponent(asistencia.educando_id);
        return {
            estado: esCircular
                ? (asistencia.archivo_entrega ? asistencia.estado_circular || "pendiente" : "falta")
                : asistencia.estado_ausencia,
            entregada: esCircular ? Boolean(asistencia.archivo_entrega) : Boolean(asistencia.estado_ausencia),
            urlPlantilla: "api/archivo.php?tipo=" + (esCircular ? "circular" : "plantilla_ausencia") + consulta,
            urlEntregada: "api/archivo.php?tipo=" + (esCircular ? "entrega" : "ausencia") + consulta
        };
    }

    // Entrega (o sustituye) la circular o la autorización. Lo nuevo vuelve a quedar pendiente
    // de revisar (E-22): se actualiza la asistencia recibida para no tener que recargar.
    entregarDocumento(tipo, evento, asistencia, archivo) {
        const datos = new FormData();
        datos.append("archivo", archivo);
        return this.utilidades.enviarArchivo(
            IngeriarDatosEventos.documentoTutor(tipo, evento, asistencia).urlEntregada, datos
        ).then(() => {
            if (tipo === "circular") {
                asistencia.archivo_entrega = true;
                asistencia.estado_circular = "pendiente";
                asistencia.observaciones_circular = null;
            } else {
                asistencia.estado_ausencia = "pendiente";
                asistencia.observaciones_ausencia = null;
            }
        });
    }
}
