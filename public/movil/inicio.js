// E-48: pantalla de Inicio de la interfaz móvil. Junta los próximos eventos con lo que el
// dashboard de escritorio enseña a cada uno, con los datos de la misma petición (ruta
// «dashboard», IngeriarDatosInicio): pendientes del tutor, próximas actividades,
// cumpleaños, asistencia de los próximos eventos y facturas de tesorería. El servidor decide
// qué bloques recibe cada usuario según sus permisos.
class IngeriarMovilInicio {
    constructor({movil, utilidades, datosInicio, datosEventos, tareas}) {
        this.movil = movil;
        this.utilidades = utilidades;
        this.datosInicio = datosInicio;
        this.datosEventos = datosEventos;
        // E-66: {cargar, crear}: las tareas de las reuniones de quien entra (codigo.js).
        this.tareas = tareas;
    }

    pintar(zona) {
        const nombre = this.movil.usuario?.nombre || "";
        zona.appendChild(this.movil.crear("p", "saludo-movil", idioma.texto("movil.saludo", {nombre})));
        // Cada bloque tiene su hueco desde el principio: así el orden no depende de qué
        // petición llega antes. E-57: cada hueco es un panel; vacío no se ve.
        const bloques = {};
        ["tareas", "pendientes", "resumen", "asistencias", "tesoreria", "proximos"].forEach((clave) => {
            bloques[clave] = this.movil.crear("div", "bloque-movil panel-inicio-movil");
            zona.appendChild(bloques[clave]);
        });
        // E-50: esqueleto de las tarjetas mientras llegan los datos
        const cargando = this.utilidades.crearEsqueleto("tarjetas");
        bloques.resumen.appendChild(cargando);

        // Las tareas, a la vez que lo demás: si llegaran después, lo de debajo se movería.
        Promise.all([this.datosInicio.cargar(), this.tareas.cargar()])
            .then(([datos, tareas]) => {
                cargando.remove();
                if (tareas.length) {
                    bloques.tareas.append(this.tituloPanel(idioma.texto("reuniones.mis_tareas"), "puntos"), this.tareas.crear(tareas));
                }
                if (datos.tutor) {
                    this.pintarPendientes(bloques.pendientes, datos.tutor.pendientes || []);
                }
                this.pintarResumen(bloques.resumen, datos.resumen || {});
                if (datos.asistencias_eventos) {
                    this.pintarAsistencias(bloques.asistencias, datos.asistencias_eventos);
                }
                if (datos.tesoreria) {
                    this.pintarTesoreria(bloques.tesoreria, datos.tesoreria);
                }
            })
            .catch((error) => {
                cargando.remove();
                this.movil.mensaje(bloques.resumen, error.message, "aviso-error");
            });
        this.datosEventos.cargar()
            .then(() => this.pintarProximos(bloques.proximos, this.datosEventos.proximos().slice(0, 5)))
            .catch((error) => this.movil.mensaje(bloques.proximos, error.message, "aviso-error"));
    }

    // E-57: título de un panel, con el icono de su área y una línea debajo.
    tituloPanel(texto, icono) {
        const titulo = this.movil.titulo(texto);
        titulo.classList.add("titulo-panel-inicio");
        titulo.prepend(iconos.crear(icono));
        return titulo;
    }

    abrirEvento(id) {
        if (this.movil.agenda) {
            this.movil.agenda.abrirEvento(id);
        } else {
            this.movil.mostrarPestana("agenda");
        }
    }

    // Pendientes del tutor: una fila por educando y evento, con lo que falta; abre Responder.
    pintarPendientes(zona, pendientes) {
        zona.appendChild(this.tituloPanel(idioma.texto("movil.pendientes"), "registro"));
        if (!pendientes.length) {
            this.movil.mensaje(zona, idioma.texto("dashboard.sin_pendientes"));
            return;
        }
        const motivos = {
            confirmar: "dashboard.confirmar_asistencia",
            documentacion: "dashboard.falta_circular",
            corregir: "dashboard.circular_corregir",
            corregir_ausencia: "dashboard.ausencia_corregir",
            corregir_ficha: "dashboard.ficha_corregir"
        };
        pendientes.forEach((pendiente) => {
            zona.appendChild(this.movil.fila(
                pendiente.nombre || pendiente.educando,
                [pendiente.evento || pendiente.documento, idioma.texto(motivos[pendiente.motivo] || "dashboard.confirmar_asistencia")].join(" · "),
                // E-93: una ficha por corregir abre la del educando.
                () => pendiente.evento_id
                    ? this.movil.agenda && this.movil.agenda.abrirResponder(pendiente.evento_id)
                    : this.movil.educandos && this.movil.educandos.abrirFicha(pendiente.educando_id),
                "fila-pendiente-movil"
            ));
        });
    }

    // Próximo sábado, próxima acampada (cuánto falta), próximo evento de otro tipo y
    // cumpleaños de la semana (el tutor no los recibe), en tarjetas de dos en dos.
    pintarResumen(zona, resumen) {
        zona.appendChild(this.tituloPanel(idioma.texto("dashboard.proximas_actividades"), "reloj"));
        const rejilla = this.movil.crear("div", "resumen-inicio-movil");
        const fecha = (dato) => this.movil.fechaEvento(dato);
        const faltan = (dato) => {
            if (idioma.convertirFecha(dato.fecha_inicio) <= new Date()) {
                return idioma.texto("dashboard.ya_comenzado");
            }
            const dias = idioma.diasHasta(dato.fecha_inicio);
            return dias === 0 ? idioma.texto("dashboard.es_hoy") : idioma.texto("movil.faltan_dias", {n: dias});
        };
        [
            ["dashboard.proximo_sabado", resumen.proximo_sabado, "dashboard.sin_sabados", fecha],
            ["dashboard.proxima_acampada", resumen.proxima_acampada, "dashboard.sin_acampadas", faltan],
            ["dashboard.proximo_evento", resumen.proximo_otro, "dashboard.sin_otros_eventos", fecha]
        ].forEach(([titulo, dato, vacio, detalle]) => {
            rejilla.appendChild(this.tarjeta(
                idioma.texto(titulo),
                dato ? dato.nombre : idioma.texto(vacio),
                dato ? detalle(dato) : "",
                dato ? () => this.abrirEvento(dato.id) : null
            ));
        });
        if (Array.isArray(resumen.cumpleanos)) {
            const cumpleanos = resumen.cumpleanos;
            rejilla.appendChild(this.tarjeta(
                idioma.texto("movil.cumpleanos"),
                String(cumpleanos.length),
                cumpleanos.map((cumple) => idioma.texto("dashboard.cumpleanos_persona", {
                    nombre: cumple.nombre,
                    edad: cumple.edad,
                    fecha: idioma.fecha(cumple.fecha, {day: "numeric", month: "short"})
                })).join(" · ") || idioma.texto("dashboard.sin_cumpleanos"),
                null
            ));
        }
        zona.appendChild(rejilla);
    }

    // Tarjeta del resumen: etiqueta, valor y detalle. Con «alPulsar» es un botón.
    tarjeta(etiqueta, valor, detalle, alPulsar) {
        const tarjeta = this.movil.crear(alPulsar ? "button" : "div", "tarjeta-inicio-movil vista-superficie");
        if (alPulsar) {
            tarjeta.type = "button";
            tarjeta.addEventListener("click", alPulsar);
        }
        tarjeta.append(
            this.movil.crear("span", "etiqueta-tarjeta-movil", etiqueta),
            this.movil.crear("strong", "valor-tarjeta-movil", valor)
        );
        if (detalle) {
            tarjeta.appendChild(this.movil.crear("span", "detalle-fila-movil", detalle));
        }
        return tarjeta;
    }

    // Asistencia de los próximos eventos (monitores): cifras y una barra por sección con el
    // color de la sección. Al pulsar se abre la Asistencia del evento.
    pintarAsistencias(zona, eventos) {
        zona.appendChild(this.tituloPanel(idioma.texto("dashboard.asistencias_proximos"), "educandos"));
        if (!eventos.length) {
            this.movil.mensaje(zona, idioma.texto("dashboard.sin_eventos_proximos"));
            return;
        }
        eventos.forEach((datos) => {
            const cifras = IngeriarDatosInicio.cifrasAsistencia(datos);
            const conCircular = Boolean(datos.evento.circular);
            const tarjeta = this.movil.crear("button", "tarjeta-movil tarjeta-asistencia-inicio vista-superficie");
            tarjeta.type = "button";
            const cabecera = this.movil.crear("span", "cabecera-tarjeta-movil");
            const textos = this.movil.crear("span", "textos-fila-movil");
            textos.append(
                this.movil.crear("strong", null, datos.evento.nombre),
                this.movil.crear("span", "detalle-fila-movil", this.movil.fechaEvento(datos.evento))
            );
            const flecha = this.movil.crear("span", "flecha-fila-movil");
            flecha.appendChild(iconos.crear("siguiente"));
            flecha.setAttribute("aria-hidden", "true");
            cabecera.append(textos, flecha);
            const resumen = this.movil.crear("span", "detalle-fila-movil cifras-asistencia-inicio", [
                idioma.texto("movil.asisten_de", {si: cifras.si, total: cifras.convocados}),
                idioma.texto("movil.no_asisten_n", {n: cifras.no}),
                idioma.texto("movil.sin_responder_n", {n: cifras.pendiente}),
                conCircular ? idioma.texto("movil.sin_circular_n", {n: cifras.sinCircular}) : null
            ].filter(Boolean).join(" · "));
            const barras = this.movil.crear("span", "barras-asistencia-inicio");
            cifras.secciones.forEach((seccion) => {
                const fila = this.movil.crear("span", "barra-seccion-inicio");
                fila.style.setProperty("--color-seccion", this.movil.colorSeccion(seccion.codigo));
                const relleno = this.movil.crear("span", "relleno-barra-inicio");
                relleno.style.width = (seccion.convocados ? Math.round(100 * seccion.si / seccion.convocados) : 0) + "%";
                const pista = this.movil.crear("span", "pista-barra-inicio");
                pista.appendChild(relleno);
                fila.append(
                    this.movil.crear("span", "nombre-barra-inicio", this.movil.nombreSeccion(seccion.codigo)),
                    pista,
                    this.movil.crear("span", "cifra-barra-inicio", seccion.si + "/" + seccion.convocados)
                );
                barras.appendChild(fila);
            });
            tarjeta.append(cabecera, resumen, barras);
            tarjeta.setAttribute("aria-label", idioma.texto("calendario.ver_asistencia_de", {nombre: datos.evento.nombre}) +
                ". " + resumen.textContent);
            tarjeta.addEventListener("click", () => this.movil.agenda
                ? this.movil.agenda.abrirAsistencia(datos.evento.id)
                : this.movil.mostrarPestana("agenda"));
            zona.appendChild(tarjeta);
        });
    }

    // Tesorería: facturas por revisar y por pagar, con su importe; abre la vista de Facturas.
    pintarTesoreria(zona, tesoreria) {
        zona.appendChild(this.tituloPanel(idioma.texto("menu.facturas"), "facturas"));
        const rejilla = this.movil.crear("div", "resumen-inicio-movil");
        const enlace = this.movil.enlaceVista("facturas");
        [
            ["dashboard.pendientes_revisar", tesoreria.por_revisar || []],
            ["dashboard.pendientes_pagar", tesoreria.por_pagar || []]
        ].forEach(([texto, facturas]) => {
            const total = facturas.reduce((suma, factura) => suma + Number(factura.precio), 0);
            rejilla.appendChild(this.tarjeta(idioma.texto(texto), String(facturas.length), idioma.importe(total),
                enlace ? () => this.movil.abrirVista(enlace) : null));
        });
        zona.appendChild(rejilla);
    }

    pintarProximos(zona, eventos) {
        zona.appendChild(this.tituloPanel(idioma.texto("movil.proximos_eventos"), "calendario"));
        if (!eventos.length) {
            this.movil.mensaje(zona, idioma.texto("movil.sin_proximos"));
        }
        eventos.forEach((evento) => zona.appendChild(this.movil.fila(
            evento.nombre || idioma.texto("calendario.evento"),
            this.movil.fechaEvento(evento),
            () => this.abrirEvento(evento.id),
            "fila-evento-movil " + this.utilidades.claseTipoEvento(evento.tipo)
        )));
    }
}
