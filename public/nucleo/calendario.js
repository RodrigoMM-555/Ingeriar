class IngeriarCalendario {
    constructor({contenedor = "section", utilidades, formulario, documentos}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
        this.utilidades = utilidades;
        this.formulario = formulario;
        // E-21: iconos y celdas de los documentos del evento, los mismos que ve el monitor.
        this.documentos = documentos;
        this.usuario = null;
        this.eventos = [];
        this.tabla = "eventos";
        this.fechaActual = new Date();
        // E-39: día marcado en el calendario (YYYY-MM-DD) o null si no hay ninguno.
        this.fechaSeleccionada = null;
        // E-22: abre la vista de asistencia de un evento (lo pone codigo.js).
        this.alVerAsistencia = null;
        // E-46: periodo que se exporta: "mes" (el que se ve) o "trimestre".
        this.periodoExportacion = "mes";
    }

    establecerUsuario(usuario) {
        this.usuario = usuario;
    }

    // Vista de tutor: responde la asistencia de sus educandos en lugar de gestionar eventos.
    esTutor() {
        return Boolean(this.usuario?.permisos?.includes("asistencia.responder_propios"));
    }

    cargar(tabla = "eventos") {
        this.tabla = tabla;
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=tabla&tabla=" +
            encodeURIComponent(tabla)
        ).then((datos) => {
            this.eventos = datos.registros || [];
            this.render();
        });
    }

    formatearFecha(fecha) {
        return [
            fecha.getFullYear(),
            String(fecha.getMonth() + 1).padStart(2, "0"),
            String(fecha.getDate()).padStart(2, "0")
        ].join("-");
    }

    // E-23: reparte los eventos del mes en carriles (filas dentro de cada semana). Se hace una
    // vez para todo el mes, así un evento va a la misma altura en todas sus semanas. Primero los
    // que empiezan antes y, si empiezan el mismo día, los más largos; cada uno ocupa el carril
    // libre más bajo en todos sus días. Los días son números del mes (1 … diasMes).
    calcularCarriles(diasMes, fechaMes = this.fechaActual) {
        const año = fechaMes.getFullYear();
        const mes = fechaMes.getMonth();
        const primerDiaMes = this.formatearFecha(new Date(año, mes, 1));
        const ultimoDiaMes = this.formatearFecha(new Date(año, mes, diasMes));
        const diaDelMes = (fecha) => Number(fecha.substring(8, 10));
        const tramos = this.obtenerEventosMes(fechaMes).map((evento) => {
            const fechaInicio = evento.fecha_inicio.substring(0, 10);
            const fechaFin = evento.fecha_fin.substring(0, 10);
            return {
                evento,
                inicio: fechaInicio < primerDiaMes ? 1 : diaDelMes(fechaInicio),
                fin: fechaFin > ultimoDiaMes ? diasMes : diaDelMes(fechaFin),
                empiezaAntes: fechaInicio < primerDiaMes,
                acabaDespues: fechaFin > ultimoDiaMes
            };
        }).map((tramo) => ({...tramo, fin: Math.max(tramo.fin, tramo.inicio)}))
            .sort((a, b) => a.inicio - b.inicio || (b.fin - b.inicio) - (a.fin - a.inicio));

        const ocupados = [];
        tramos.forEach((tramo) => {
            let carril = 0;
            const libre = (numero) => {
                for (let dia = tramo.inicio; dia <= tramo.fin; dia++) {
                    if (ocupados[numero]?.has(dia)) {
                        return false;
                    }
                }
                return true;
            };
            while (!libre(carril)) {
                carril++;
            }
            ocupados[carril] ??= new Set();
            for (let dia = tramo.inicio; dia <= tramo.fin; dia++) {
                ocupados[carril].add(dia);
            }
            tramo.carril = carril;
        });
        return tramos;
    }

    // E-39: eventos que pasan por un día (también los de varios días).
    obtenerEventosDia(fecha) {
        return this.obtenerEventosMes().filter((evento) =>
            evento.fecha_inicio.substring(0, 10) <= fecha && evento.fecha_fin.substring(0, 10) >= fecha);
    }

    // E-39: pulsar un día lo marca; pulsar el mismo otra vez quita la marca.
    seleccionarFecha(fecha, conTeclado = false) {
        this.fechaSeleccionada = this.fechaSeleccionada === fecha ? null : fecha;
        this.render();
        // Al volver a dibujar se pierde el foco: se devuelve al día para seguir con el teclado.
        if (conTeclado) {
            this.contenedor.querySelector('.cal-dia[data-fecha="' + fecha + '"]')?.focus();
        } else if (this.fechaSeleccionada && window.matchMedia("(max-width:600px)").matches) {
            // E-25: en el móvil el panel con los eventos del día está debajo del calendario.
            this.contenedor.querySelector(".detalle-calendario")?.scrollIntoView({behavior: "smooth", block: "start"});
        }
    }

    obtenerEventosMes(fechaMes = this.fechaActual) {
        const año = fechaMes.getFullYear();
        const mes = fechaMes.getMonth();
        return this.obtenerEventosEntre(new Date(año, mes, 1), new Date(año, mes + 1, 0));
    }

    // E-46: eventos que pasan por algún día entre dos fechas (incluidas), cada uno una vez.
    obtenerEventosEntre(desde, hasta) {
        const inicio = this.formatearFecha(desde);
        const fin = this.formatearFecha(hasta);
        return this.eventos.filter((evento) => {
            const fechaInicio = evento.fecha_inicio?.substring(0, 10);
            const fechaFin = evento.fecha_fin?.substring(0, 10);
            return fechaInicio && fechaFin && fechaInicio <= fin && fechaFin >= inicio;
        }).sort((a, b) => a.fecha_inicio.localeCompare(b.fecha_inicio));
    }

    // Clase del color del tipo (los colores vienen del catálogo, E-18).
    claseTipoEvento(evento) {
        return this.utilidades.claseTipoEvento(evento.tipo);
    }

    nombreTipoEvento(tipo) {
        const etiquetas = document.documentElement.dataset
            .nombresTiposEvento;
        if (!etiquetas) {
            return tipo;
        }

        try {
            return JSON.parse(etiquetas)[tipo] || tipo;
        } catch (error) {
            return tipo;
        }
    }

    nombreSeccion(codigo) {
        try {
            const secciones = JSON.parse(
                document.documentElement.dataset.secciones || "[]"
            );
            return secciones.find((seccion) => seccion.codigo === codigo)
                ?.nombre || codigo;
        } catch (error) {
            return codigo;
        }
    }

    render() {
        this.contenedor.className = "vista vista-calendario";
        this.contenedor.replaceChildren();

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-calendario";
        const anterior = this.crearBoton(idioma.texto("calendario.mes_anterior"), "‹");
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.fecha(this.fechaActual, {
            month: "long",
            year: "numeric"
        });
        const siguiente = this.crearBoton(idioma.texto("calendario.mes_siguiente"), "›");
        cabecera.append(anterior, titulo, siguiente);

        const grid = this.crearRejillaMes(this.fechaActual);

        // E-26: exportar los eventos del mes que se ve (también como .ics). E-46: o los del
        // trimestre del curso al que pertenece ese mes; el periodo elegido se recuerda al
        // cambiar de mes.
        const barra = document.createElement("div");
        barra.className = "barra-exportacion";
        const periodo = document.createElement("select");
        periodo.className = "selector-periodo";
        periodo.setAttribute("aria-label", idioma.texto("calendario.periodo"));
        [["mes", "calendario.periodo_mes"], ["trimestre", "calendario.periodo_trimestre"]]
            .forEach(([valor, clave]) => {
                const opcion = document.createElement("option");
                opcion.value = valor;
                opcion.textContent = idioma.texto(clave);
                periodo.appendChild(opcion);
            });
        periodo.value = this.periodoExportacion;
        periodo.addEventListener("change", () => {
            this.periodoExportacion = periodo.value;
        });
        const controles = IngeriarExportacion.crearControles(
            (formato) => this.exportar(formato, periodo.value),
            [["ics", idioma.texto("calendario.formato_ics")]]);
        controles.prepend(periodo);
        barra.appendChild(controles);

        const principal = document.createElement("div");
        principal.className = "calendario-principal";
        principal.append(barra, cabecera, grid);

        const calendario = document.createElement("div");
        calendario.className = "contenedor-calendario";
        calendario.appendChild(principal);
        this.contenedor.appendChild(calendario);
        this.renderizarSeleccion();

        anterior.addEventListener("click", () => {
            this.fechaActual.setDate(1);
            this.fechaActual.setMonth(this.fechaActual.getMonth() - 1);
            this.fechaSeleccionada = null;
            this.render();
        });
        siguiente.addEventListener("click", () => {
            this.fechaActual.setDate(1);
            this.fechaActual.setMonth(this.fechaActual.getMonth() + 1);
            this.fechaSeleccionada = null;
            this.render();
        });
    }

    // Rejilla de un mes: la de la pantalla y, en E-46, la de cada mes del trimestre exportado.
    crearRejillaMes(fechaMes) {
        const año = fechaMes.getFullYear();
        const mes = fechaMes.getMonth();
        const primerDia = (new Date(año, mes, 1).getDay() + 6) % 7;
        const diasMes = new Date(año, mes + 1, 0).getDate();
        const hoy = this.formatearFecha(new Date());

        const grid = document.createElement("div");
        grid.className = "calendario-grid";
        ["lun", "mar", "mie", "jue", "vie", "sab", "dom"]
            .map((dia) => idioma.texto("calendario.dias." + dia))
            .forEach((dia) => {
                const elemento = document.createElement("div");
                elemento.className = "cal-dia-semana";
                elemento.textContent = dia;
                grid.appendChild(elemento);
            });

        // E-23: una fila por semana. Cada fila es una rejilla de 7 columnas: las casillas de
        // los días van al fondo (ocupan todo el alto) y cada evento es una sola barra por semana
        // que va de su primer a su último día dentro de esa semana.
        const carriles = this.calcularCarriles(diasMes, fechaMes);
        const semanas = Math.ceil((primerDia + diasMes) / 7);
        for (let semana = 0; semana < semanas; semana++) {
            const primero = semana * 7 - primerDia + 1;
            const ultimo = primero + 6;
            const fila = document.createElement("div");
            fila.className = "cal-semana";

            for (let columna = 0; columna < 7; columna++) {
                const dia = primero + columna;
                const celda = document.createElement("div");
                celda.style.gridColumn = String(columna + 1);
                if (dia < 1 || dia > diasMes) {
                    celda.className = "cal-dia-vacio";
                    fila.appendChild(celda);
                    continue;
                }
                const fecha = this.formatearFecha(new Date(año, mes, dia));
                celda.className = "cal-dia";
                celda.dataset.fecha = fecha;
                if (fecha === hoy) {
                    celda.classList.add("cal-hoy");
                }
                // E-39: el día se puede marcar con el ratón o con el teclado (Intro o espacio).
                const seleccionado = fecha === this.fechaSeleccionada;
                if (seleccionado) {
                    celda.classList.add("cal-seleccionado");
                }
                celda.tabIndex = 0;
                celda.setAttribute("role", "button");
                celda.setAttribute("aria-pressed", String(seleccionado));
                celda.setAttribute("aria-label", idioma.fecha(new Date(año, mes, dia), {
                    weekday: "long",
                    day: "numeric",
                    month: "long"
                }));
                celda.addEventListener("click", () => this.seleccionarFecha(fecha));
                celda.addEventListener("keydown", (e) => {
                    if (e.target === celda && (e.key === "Enter" || e.key === " ")) {
                        e.preventDefault();
                        this.seleccionarFecha(fecha, true);
                    }
                });
                const numero = document.createElement("span");
                numero.className = "cal-numero";
                numero.textContent = String(dia);
                celda.appendChild(numero);
                fila.appendChild(celda);
            }

            // Tramos de esta semana. Cada evento usa su carril del mes en todas las filas.
            let carrilesSemana = 0;
            carriles.forEach(({evento, inicio, fin, carril, empiezaAntes, acabaDespues}) => {
                if (fin < primero || inicio > ultimo) {
                    return;
                }
                const desde = Math.max(inicio, primero);
                const hasta = Math.min(fin, ultimo);
                carrilesSemana = Math.max(carrilesSemana, carril + 1);
                const elemento = document.createElement("button");
                elemento.type = "button";
                elemento.className = "cal-evento " + this.claseTipoEvento(evento);
                // Esquina recta en el lado por el que el evento sigue (otra semana u otro mes).
                if (desde > inicio || empiezaAntes) {
                    elemento.classList.add("cal-evento-continua-antes");
                }
                if (hasta < fin || acabaDespues) {
                    elemento.classList.add("cal-evento-continua-despues");
                }
                elemento.style.gridColumn = (desde - primero + 1) + " / span " + (hasta - desde + 1);
                elemento.style.gridRow = String(carril + 2);
                elemento.textContent = evento.nombre || idioma.texto("calendario.evento");
                elemento.title = this.esTutor()
                    ? idioma.texto("calendario.indicar_asistencia")
                    : idioma.texto(this.puedeVerAsistencia() ? "calendario.ver_asistencia_de" : "calendario.editar_evento", {
                        nombre: evento.nombre || idioma.texto("calendario.evento_sin_nombre")
                    });
                elemento.addEventListener("click", (e) => {
                    e.stopPropagation();
                    // Tutor: responder. Monitor y administración: vista de asistencia (E-22);
                    // editar y borrar quedan en el panel lateral.
                    if (this.esTutor()) {
                        this.mostrarAsistencias(evento);
                    } else if (this.puedeVerAsistencia()) {
                        this.alVerAsistencia(evento);
                    } else {
                        this.editarEvento(evento);
                    }
                });
                fila.appendChild(elemento);
            });
            // Fila del número del día, un carril por cada uno que se use y el resto del alto.
            fila.style.gridTemplateRows = "var(--alto-numero) repeat(" + carrilesSemana
                + ", var(--alto-carril)) 1fr";
            grid.appendChild(fila);
        }
        return grid;
    }

    crearBoton(etiqueta, texto) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-navegacion-calendario";
        boton.setAttribute("aria-label", etiqueta);
        boton.textContent = texto;
        return boton;
    }

    renderizarSeleccion() {
        const panel = document.createElement("div");
        panel.className = "detalle-calendario vista-superficie";
        // E-39: con un día marcado, el panel muestra solo sus eventos; sin él, los del mes.
        const dia = this.fechaSeleccionada;
        const titulo = document.createElement("h3");
        titulo.textContent = dia
            ? idioma.fecha(new Date(dia + "T00:00:00"), {weekday: "long", day: "numeric", month: "long"})
            : idioma.fecha(this.fechaActual, {month: "long", year: "numeric"});
        panel.appendChild(titulo);

        if (!this.esTutor()) {
            const nuevo = document.createElement("button");
            nuevo.type = "button";
            nuevo.className = "boton boton-crear";
            nuevo.textContent = idioma.texto("calendario.nuevo_evento");
            nuevo.addEventListener("click", () => this.crearEvento());
            panel.appendChild(nuevo);
        }

        const eventos = dia ? this.obtenerEventosDia(dia) : this.obtenerEventosMes();
        if (dia && eventos.length === 0) {
            const vacio = document.createElement("p");
            vacio.className = "detalle-calendario-vacio";
            vacio.textContent = idioma.texto("calendario.sin_eventos_dia");
            panel.appendChild(vacio);
        }
        eventos.forEach((evento) => {
            const fila = document.createElement("div");
            fila.className = "detalle-evento " + this.claseTipoEvento(evento);
            const nombre = document.createElement("span");
            nombre.textContent = evento.nombre || idioma.texto("calendario.evento");
            const accion = document.createElement("button");
            accion.type = "button";
            accion.className = "boton " + (this.esTutor()
                ? "boton-crear" : "boton-editar");
            accion.textContent = idioma.texto(this.esTutor() ? "calendario.anadir_asistencia" : "comun.editar");
            accion.addEventListener("click", () => this.esTutor()
                ? this.mostrarAsistencias(evento)
                : this.editarEvento(evento));
            // E-39: borrar el evento está dentro de su formulario de edición.
            fila.append(nombre);
            // E-25: en el móvil las barras de la rejilla no se pulsan; quien ve todas las
            // asistencias llega a la del evento con este botón (estilo.css solo lo enseña ahí).
            if (!this.esTutor() && this.puedeVerAsistencia()) {
                const asistencia = document.createElement("button");
                asistencia.type = "button";
                asistencia.className = "boton boton-crear boton-asistencia-panel";
                asistencia.textContent = idioma.texto("calendario.asistencia_panel");
                asistencia.setAttribute("aria-label", idioma.texto("calendario.ver_asistencia_de", {
                    nombre: evento.nombre || idioma.texto("calendario.evento_sin_nombre")
                }));
                asistencia.addEventListener("click", () => this.alVerAsistencia(evento));
                fila.appendChild(asistencia);
            }
            fila.append(accion);
            panel.appendChild(fila);
        });

        this.contenedor
            .querySelector(".contenedor-calendario")
            .appendChild(panel);
    }

    // E-22: quien ve todas las asistencias abre la vista de asistencia al pulsar un evento.
    puedeVerAsistencia() {
        return Boolean(this.alVerAsistencia) && this.utilidades.tienePermiso("asistencia.ver_todas");
    }

    eventoPasado(evento) {
        return evento.fecha_fin && new Date(evento.fecha_fin.replace(" ", "T")) < new Date();
    }

    prepararFormulario() {
        tablaActual = this.tabla;
        vistaActual = "calendario";
    }

    crearEvento() {
        this.prepararFormulario();
        // E-39: con un día marcado, el evento nuevo empieza ese día.
        this.formulario.mostrar(null, "id", {fecha: this.fechaSeleccionada});
    }

    editarEvento(evento) {
        this.prepararFormulario();
        this.formulario.mostrar(evento, "id");
    }

    // Datos del evento (responsable, fechas, lugar, tipo y secciones convocadas). Lo usan la
    // ventana de asistencia del tutor y la vista de asistencia de los monitores (E-22).
    crearInformacionEvento(evento) {
        const informacion = document.createElement("div");
        informacion.className = "informacion-evento vista-superficie";
        const datosEvento = [
            // Los nombres de los datos son los de los campos del formulario (E-36).
            ["responsable_nombre", evento.responsable_nombre],
            ["fecha_inicio", this.formatearFechaEvento(evento.fecha_inicio)],
            ["fecha_fin", this.formatearFechaEvento(evento.fecha_fin)],
            ["lugar", evento.lugar],
            ["municipio", evento.municipio],
            ["provincia", evento.provincia],
            ["comunidad", evento.comunidad],
            ["tipo", this.nombreTipoEvento(evento.tipo)]
        ].map(([campo, valor]) => [this.utilidades.nombreCampo(campo), valor]);
        datosEvento.push([idioma.texto("formulario.secciones_convocadas"), evento.convocatorias?.length
            ? evento.convocatorias.map((seccion) =>
                this.nombreSeccion(seccion)
            ).join(", ")
            : idioma.texto("formulario.todas")]);
        datosEvento.forEach(([etiqueta, valor]) => {
            const dato = document.createElement("div");
            dato.className = "dato-evento";
            const nombre = document.createElement("span");
            nombre.className = "dato-evento-etiqueta";
            nombre.textContent = etiqueta;
            const contenido = document.createElement("strong");
            contenido.textContent = valor || idioma.texto("comun.sin_indicar");
            dato.append(nombre, contenido);
            informacion.appendChild(dato);
        });
        return informacion;
    }

    mostrarAsistencias(evento) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=asistencia_tutor&evento=" + evento.id
        ).then((asistencias) => {
            this.formulario.modal.hidden = false;
            document.body.classList.add("modal-abierto");
            this.formulario.contenedor.replaceChildren();

            this.formulario.contenedor.appendChild(
                this.utilidades.crearCabeceraModal(idioma.texto("asistencia.titulo", {nombre: evento.nombre}))
            );

            this.formulario.modal.classList.add("modal-asistencia");

            this.formulario.contenedor.appendChild(this.crearInformacionEvento(evento));

            const contenedorTabla = document.createElement("div");
            contenedorTabla.className = "contenedor-tabla-asistencias";
            const tabla = document.createElement("table");
            tabla.className = "tabla-asistencias";
            // E-21: una columna por documento del evento, como en la vista del monitor.
            const conAusencia = Boolean(asistencias[0]?.ausencia_disponible);
            const cabecera = tabla.createTHead().insertRow();
            ["educando", "seccion", "estado", "asistencia",
                ...(evento.circular ? ["circular"] : []),
                ...(conAusencia ? ["ausencia"] : [])].forEach((columna) => {
                const th = document.createElement("th");
                th.textContent = idioma.texto("asistencia." + columna);
                cabecera.appendChild(th);
            });
            const cuerpo = document.createElement("tbody");
            tabla.appendChild(cuerpo);
            contenedorTabla.appendChild(tabla);
            this.formulario.contenedor.appendChild(contenedorTabla);
            // E-18: se puede responder dentro del plazo del evento (lo calcula el servidor).
            const plazo = asistencias[0];
            const eventoPasado = plazo ? !plazo.respuestas_abiertas : this.eventoPasado(evento);
            const formatear = (valor) => this.formatearFechaEvento(valor);
            // Motivo que se muestra en el icono de subir cuando ya no se puede entregar.
            let motivoCerrado = null;
            if (eventoPasado) {
                const aviso = document.createElement("p");
                aviso.textContent = plazo && plazo.respuestas_desde && new Date(plazo.respuestas_desde.replace(" ", "T")) > new Date()
                    ? idioma.texto("asistencia.se_abren", {fecha: formatear(plazo.respuestas_desde)})
                    : plazo
                        ? idioma.texto("asistencia.plazo_terminado", {fecha: formatear(plazo.respuestas_hasta)})
                        : idioma.texto("asistencia.evento_terminado");
                aviso.className = "aviso-asistencia";
                motivoCerrado = aviso.textContent;
                this.formulario.contenedor.insertBefore(aviso, contenedorTabla);
            } else if (plazo && plazo.respuestas_hasta) {
                const aviso = document.createElement("p");
                aviso.textContent = idioma.texto("asistencia.responder_hasta", {fecha: formatear(plazo.respuestas_hasta)});
                aviso.className = "aviso-asistencia aviso-plazo";
                this.formulario.contenedor.insertBefore(aviso, contenedorTabla);
            }

            asistencias.forEach((asistencia) => {
                const fila = document.createElement("tr");
                if (asistencia.seccion) {
                    fila.className = "fila-seccion-" + asistencia.seccion;
                }
                const nombre = document.createElement("td");
                nombre.textContent = asistencia.nombre + " " + asistencia.apellidos;
                const seccion = document.createElement("td");
                seccion.className = "celda-seccion";
                // El servidor envía el código de la sección; se muestra su nombre del catálogo.
                seccion.textContent = asistencia.seccion
                    ? this.nombreSeccion(asistencia.seccion)
                    : idioma.texto("asistencia.sin_determinar");
                const estado = document.createElement("td");
                const estadoTexto = document.createElement("span");
                estadoTexto.className = "estado-asistencia";
                estadoTexto.textContent = idioma.texto(asistencia.estado === "pendiente"
                    ? "asistencia.pendiente"
                    : asistencia.estado === "si" ? "asistencia.confirmada" : "asistencia.no_asiste");
                estado.appendChild(estadoTexto);

                const respuesta = document.createElement("td");
                ["si", "no"].forEach((valor) => {
                    const etiqueta = document.createElement("label");
                    etiqueta.className = "opcion-asistencia";
                    const radio = document.createElement("input");
                    radio.type = "radio";
                    radio.name = "asistencia-" + asistencia.educando_id;
                    radio.value = valor;
                    radio.checked = asistencia.estado === valor;
                    radio.disabled = eventoPasado;
                    radio.addEventListener("change", () => {
                        asistencia.estado = valor;
                        if (valor === "no") {
                            // El servidor quita la circular entregada al decir que no asiste.
                            asistencia.archivo_entrega = null;
                        }
                        estadoTexto.textContent = idioma.texto(valor === "si"
                            ? "asistencia.confirmada" : "asistencia.no_asiste");
                        this.utilidades.enviarJson(
                            "api/superapi.php?ruta=asistencia_tutor",
                            {
                                evento: evento.id,
                                educando: asistencia.educando_id,
                                estado: valor
                            }
                        ).catch((error) => {
                            estadoTexto.textContent = error.message;
                        });
                        actualizarEntrega();
                    });
                    etiqueta.append(radio, " " + idioma.texto(valor === "si" ? "comun.si" : "comun.no"));
                    respuesta.appendChild(etiqueta);
                });

                const celdaCircular = evento.circular ? document.createElement("td") : null;
                const celdaAusencia = conAusencia ? document.createElement("td") : null;
                const actualizarEntrega = () => {
                    if (celdaCircular) {
                        this.pintarDocumentoTutor(celdaCircular, "circular", evento, asistencia, motivoCerrado, actualizarEntrega);
                    }
                    if (celdaAusencia) {
                        this.pintarDocumentoTutor(celdaAusencia, "ausencia", evento, asistencia, motivoCerrado, actualizarEntrega);
                    }
                };
                actualizarEntrega();
                fila.append(nombre, seccion, estado, respuesta, ...[celdaCircular, celdaAusencia].filter(Boolean));
                cuerpo.appendChild(fila);
            });
        });
    }

    // E-21: circular de participación o autorización de ausencia en la ventana del tutor, con
    // la misma celda que ve el monitor (IngeriarDocumentos.pintarDocumentoEvento): estado y,
    // debajo, ver la entregada, descargar la plantilla en blanco y subir o sustituir.
    // Solo si el educando asiste; fuera de plazo, el icono de subir sale desactivado.
    pintarDocumentoTutor(celda, tipo, evento, asistencia, motivoCerrado, repintar) {
        if (asistencia.estado !== "si") {
            this.documentos.pintarDocumentoEvento(celda, {});
            return;
        }
        const esCircular = tipo === "circular";
        const estado = esCircular
            ? (asistencia.archivo_entrega ? asistencia.estado_circular || "pendiente" : "falta")
            : asistencia.estado_ausencia;
        const entregada = esCircular ? Boolean(asistencia.archivo_entrega) : Boolean(asistencia.estado_ausencia);
        const consulta = "&evento=" + evento.id + "&educando=" + asistencia.educando_id;
        // E-28: la circular y la autorización de ausencia salen rellenas con los datos del
        // evento, del educando y del tutor.
        const plantilla = this.documentos.enlaceIcono("descargar",
            idioma.texto("asistencia.descargar_rellena_" + tipo),
            "api/archivo.php?tipo=" + (esCircular ? "circular" : "plantilla_ausencia") + consulta);
        plantilla.target = "_blank";
        let ver = null;
        if (entregada) {
            ver = this.documentos.enlaceIcono("ver", idioma.texto("asistencia.ver_entregada_" + tipo),
                "api/archivo.php?tipo=" + (esCircular ? "entrega" : "ausencia") + consulta);
            ver.target = "_blank";
            ver.rel = "noopener";
        }
        const subir = this.documentos.crearBotonSubirArchivo(
            idioma.texto("asistencia." + (entregada ? "sustituir_" : "entregar_") + tipo, {nombre: asistencia.nombre}),
            (archivo) => {
                const datos = new FormData();
                datos.append("archivo", archivo);
                return this.utilidades.enviarArchivo(
                    "api/archivo.php?tipo=" + (esCircular ? "entrega" : "ausencia") + consulta, datos
                ).then(() => {
                    // Lo nuevo vuelve a estar pendiente de revisar (E-22).
                    if (esCircular) {
                        asistencia.archivo_entrega = true;
                        asistencia.estado_circular = "pendiente";
                        asistencia.observaciones_circular = null;
                    } else {
                        asistencia.estado_ausencia = "pendiente";
                        asistencia.observaciones_ausencia = null;
                    }
                    repintar();
                });
            },
            motivoCerrado
        );
        this.documentos.pintarDocumentoEvento(celda, {
            estado,
            observaciones: esCircular ? asistencia.observaciones_circular : asistencia.observaciones_ausencia,
            // Mismo orden que en la vista del monitor (ver, descargar, subir), para que cada
            // icono quede en la misma posición en las dos.
            iconos: [ver, plantilla, subir]
        });
    }

    // ---------- E-26: exportación del mes (E-46: o del trimestre del curso) ----------

    // E-46: trimestre del curso al que pertenece un mes. El curso empieza en septiembre:
    // 1.º septiembre-diciembre, 2.º enero-marzo, 3.º abril-junio y verano julio-agosto.
    trimestreCurso(fecha) {
        const año = fecha.getFullYear();
        const mes = fecha.getMonth();
        const [clave, primerMes, numeroMeses] = mes >= 8 ? ["1", 8, 4]
            : mes <= 2 ? ["2", 0, 3]
                : mes <= 5 ? ["3", 3, 3]
                    : ["verano", 6, 2];
        const inicioCurso = mes >= 8 ? año : año - 1;
        return {
            clave,
            meses: Array.from({length: numeroMeses}, (_, indice) => new Date(año, primerMes + indice, 1)),
            curso: inicioCurso + "-" + String(inicioCurso + 1).slice(-2)
        };
    }

    // Lo que se exporta según el periodo: los meses (el que se ve o los del trimestre), el
    // título, el nombre del archivo y el aviso si no hay eventos.
    periodoExportado(periodo) {
        const nombreMes = (fecha) => idioma.fecha(fecha, {month: "long", year: "numeric"});
        if (periodo !== "trimestre") {
            const fecha = new Date(this.fechaActual.getFullYear(), this.fechaActual.getMonth(), 1);
            return {
                meses: [fecha],
                titulo: idioma.texto("calendario.titulo_informe", {mes: nombreMes(fecha)}),
                archivo: "ingeriar-calendario-" + fecha.getFullYear() + "-" +
                    String(fecha.getMonth() + 1).padStart(2, "0"),
                sinEventos: idioma.texto("calendario.sin_eventos_mes")
            };
        }
        const trimestre = this.trimestreCurso(this.fechaActual);
        const meses = trimestre.meses;
        return {
            meses,
            titulo: idioma.texto("calendario.titulo_trimestre", {
                trimestre: idioma.texto("calendario.trimestre_" + trimestre.clave),
                curso: trimestre.curso
            }),
            detalle: idioma.texto("calendario.meses_trimestre", {
                desde: nombreMes(meses[0]),
                hasta: nombreMes(meses[meses.length - 1])
            }),
            archivo: "ingeriar-calendario-" + trimestre.curso + "-" +
                (trimestre.clave === "verano" ? "verano" : "trimestre-" + trimestre.clave),
            sinEventos: idioma.texto("calendario.sin_eventos_trimestre")
        };
    }

    exportar(formato, periodo = "mes") {
        const datos = this.periodoExportado(periodo);
        const ultimoMes = datos.meses[datos.meses.length - 1];
        const eventos = this.obtenerEventosEntre(datos.meses[0],
            new Date(ultimoMes.getFullYear(), ultimoMes.getMonth() + 1, 0));
        if (formato === "ics") {
            if (!eventos.length) {
                throw new Error(datos.sinEventos);
            }
            // E-35: la vista previa enseña los mismos eventos en una tabla.
            IngeriarExportacion.mostrarVistaPrevia({
                contenido: this.crearIcs(eventos),
                nombre: datos.archivo + ".ics",
                mime: "text/calendar;charset=utf-8",
                tablas: [{
                    titulo: datos.titulo,
                    columnas: ["evento", "inicio", "fin", "lugar"]
                        .map((columna) => idioma.texto("calendario.columna_" + columna)),
                    filas: eventos.map((evento) => [
                        evento.nombre || idioma.texto("calendario.evento_sin_nombre"),
                        this.formatearFechaEvento(evento.fecha_inicio),
                        this.formatearFechaEvento(evento.fecha_fin),
                        this.lugarEvento(evento)
                    ])
                }]
            });
            return;
        }
        // CSV y JSON llevan los eventos en una tabla; imprimir y HTML, el calendario tal como se
        // ve. Con varios meses, cada uno con su nombre encima (y en su página, al imprimir).
        const columnas = ["evento", "tipo", "inicio", "fin", "lugar", "secciones", "responsable"]
            .map((columna) => idioma.texto("calendario.columna_" + columna));
        const filas = eventos.map((evento) => [
            evento.nombre || idioma.texto("calendario.evento_sin_nombre"),
            this.nombreTipoEvento(evento.tipo),
            this.formatearFechaEvento(evento.fecha_inicio),
            this.formatearFechaEvento(evento.fecha_fin),
            this.lugarEvento(evento),
            this.seccionesEvento(evento),
            evento.responsable_nombre || ""
        ]);
        const varios = datos.meses.length > 1;
        const html = datos.meses.map((fecha) => (varios
            ? "<h2 class=\"mes-calendario\">" + IngeriarExportacion.escaparHtml(
                idioma.fecha(fecha, {month: "long", year: "numeric"})) + "</h2>"
            : "") + this.rejillaExportable(fecha)).join("");
        IngeriarExportacion.exportarInforme(formato, {
            titulo: datos.titulo,
            subtitulo: [datos.detalle, idioma.texto("exportacion.generado", {fecha: idioma.fecha(new Date())})]
                .filter(Boolean).join(" · "),
            archivo: datos.archivo,
            html,
            estilos: this.estilosExportables(),
            secciones: [],
            datos: [{titulo: datos.titulo, columnas, filas}]
        });
    }

    // Copia de la rejilla de un mes sin lo que solo sirve en la aplicación: el foco, los
    // botones, el día marcado y hoy. Cada evento se lleva el color de su tipo ya calculado,
    // así el documento no depende de estilo.css. E-46: la rejilla se dibuja aparte (también
    // para meses que no están en pantalla) y se pone un momento, invisible, en la vista para
    // poder leer sus colores.
    rejillaExportable(fechaMes) {
        const original = this.crearRejillaMes(fechaMes);
        original.style.cssText = "position:absolute;visibility:hidden;width:900px";
        (this.contenedor.querySelector(".calendario-principal") || this.contenedor).appendChild(original);
        try {
            const copia = original.cloneNode(true);
            copia.removeAttribute("style");
            const eventosOriginales = original.querySelectorAll(".cal-evento");
            copia.querySelectorAll(".cal-evento").forEach((boton, posicion) => {
                const evento = document.createElement("div");
                evento.className = boton.className;
                evento.setAttribute("style", boton.getAttribute("style") || "");
                evento.style.background = getComputedStyle(eventosOriginales[posicion]).backgroundColor;
                evento.textContent = boton.textContent;
                boton.replaceWith(evento);
            });
            copia.querySelectorAll("*").forEach((elemento) => {
                ["tabindex", "role", "aria-pressed", "aria-label", "title", "data-fecha"]
                    .forEach((atributo) => elemento.removeAttribute(atributo));
                elemento.classList.remove("cal-seleccionado", "cal-hoy");
            });
            return copia.outerHTML;
        } finally {
            original.remove();
        }
    }

    // Las reglas del calendario de estilo.css que necesita el documento exportado, con
    // colores fijos (fondo blanco) para que se lea igual con cualquier tema.
    estilosExportables() {
        const radio = getComputedStyle(document.documentElement).getPropertyValue("--radio").trim() || "10px";
        return "@page{size:landscape}" +
            "*{-webkit-print-color-adjust:exact;print-color-adjust:exact}" +
            ".calendario-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:5px;margin-top:16px}" +
            ".cal-dia-semana{padding:6px;color:#555;font-size:13px;font-weight:600;text-align:center}" +
            ".cal-semana{--alto-numero:30px;--alto-carril:22px;display:grid;grid-column:1/-1;" +
            "grid-template-columns:repeat(7,minmax(0,1fr));column-gap:5px;row-gap:3px;min-height:110px;" +
            "break-inside:avoid}" +
            ".cal-dia,.cal-dia-vacio{grid-row:1/-1;padding:8px;border:1px solid #bbb;border-radius:" + radio +
            ";background:#fff}" +
            ".cal-numero{display:block;font-weight:600}" +
            ".cal-evento{position:relative;z-index:1;min-width:0;margin:0 4px;padding:0 6px;overflow:hidden;" +
            "border-radius:4px;color:#fff;font-size:12px;line-height:var(--alto-carril);" +
            "text-overflow:ellipsis;white-space:nowrap}" +
            ".cal-evento-continua-antes{margin-left:0;border-top-left-radius:0;border-bottom-left-radius:0}" +
            ".cal-evento-continua-despues{margin-right:0;border-top-right-radius:0;border-bottom-right-radius:0}" +
            // E-46: los meses de un trimestre, cada uno con su nombre y en su página al imprimir.
            ".mes-calendario{margin:28px 0 0;font-size:18px}.mes-calendario::first-letter{text-transform:uppercase}" +
            "@media print{body{margin:0}.cal-semana{min-height:80px}" +
            ".mes-calendario{break-before:page;margin-top:0}.mes-calendario:first-of-type{break-before:auto}}";
    }

    lugarEvento(evento) {
        return [evento.lugar, evento.municipio, evento.provincia].filter((parte) => parte).join(", ");
    }

    seccionesEvento(evento) {
        return (evento.convocatorias || []).map((seccion) => this.nombreSeccion(seccion)).join(", ");
    }

    // Archivo iCalendar (RFC 5545) para importar los eventos en el calendario del móvil o
    // en Google Calendar. Las horas van sin zona horaria: se leen como hora local.
    crearIcs(eventos) {
        const fecha = (valor) => String(valor).replace(/[-:]/g, "").replace(" ", "T").substring(0, 15);
        const escapar = (texto) => String(texto ?? "").replaceAll("\\", "\\\\").replaceAll(";", "\\;")
            .replaceAll(",", "\\,").replace(/\r?\n/g, "\\n");
        // Las líneas no pueden pasar de 75 bytes: se parten y la continuación empieza por un espacio.
        const plegar = (linea) => {
            const codificador = new TextEncoder();
            const partes = [];
            let actual = "";
            for (const caracter of linea) {
                if (codificador.encode(actual + caracter).length > 73) {
                    partes.push(actual);
                    actual = " ";
                }
                actual += caracter;
            }
            partes.push(actual);
            return partes.join("\r\n");
        };
        const marca = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d+/, "");
        const lineas = [
            "BEGIN:VCALENDAR",
            "VERSION:2.0",
            "PRODID:-//Ingeriar//Calendario//ES",
            "CALSCALE:GREGORIAN",
            "METHOD:PUBLISH",
            "X-WR-CALNAME:" + escapar(idioma.texto("calendario.nombre_ics"))
        ];
        eventos.forEach((evento) => {
            const descripcion = [
                idioma.texto("calendario.columna_tipo") + ": " + this.nombreTipoEvento(evento.tipo),
                this.seccionesEvento(evento) && idioma.texto("calendario.columna_secciones") + ": " + this.seccionesEvento(evento),
                evento.responsable_nombre && idioma.texto("calendario.columna_responsable") + ": " + evento.responsable_nombre
            ].filter((linea) => linea).join("\n");
            lineas.push(
                "BEGIN:VEVENT",
                "UID:evento-" + evento.id + "@ingeriar",
                "DTSTAMP:" + marca,
                "DTSTART:" + fecha(evento.fecha_inicio),
                "DTEND:" + fecha(evento.fecha_fin),
                "SUMMARY:" + escapar(evento.nombre || idioma.texto("calendario.evento_sin_nombre")),
                ...(this.lugarEvento(evento) ? ["LOCATION:" + escapar(this.lugarEvento(evento))] : []),
                "DESCRIPTION:" + escapar(descripcion),
                "END:VEVENT"
            );
        });
        lineas.push("END:VCALENDAR");
        return lineas.map(plegar).join("\r\n") + "\r\n";
    }

    formatearFechaEvento(valor) {
        if (!valor) {
            return idioma.texto("comun.sin_indicar");
        }
        const fecha = idioma.convertirFecha(valor);
        return Number.isNaN(fecha.getTime())
            ? String(valor)
            : idioma.fechaHora(fecha, {
                dateStyle: "medium",
                timeStyle: "short"
            });
    }
}
