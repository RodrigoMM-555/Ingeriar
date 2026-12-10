class IngeriarCalendario {
    constructor({contenedor = "section", utilidades, formulario}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
        this.utilidades = utilidades;
        this.formulario = formulario;
        this.usuario = null;
        this.eventos = [];
        this.tabla = "eventos";
        this.fechaActual = new Date();
        // E-22: abre la vista de asistencia de un evento (lo pone codigo.js).
        this.alVerAsistencia = null;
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
    calcularCarriles(diasMes) {
        const año = this.fechaActual.getFullYear();
        const mes = this.fechaActual.getMonth();
        const primerDiaMes = this.formatearFecha(new Date(año, mes, 1));
        const ultimoDiaMes = this.formatearFecha(new Date(año, mes, diasMes));
        const diaDelMes = (fecha) => Number(fecha.substring(8, 10));
        const tramos = this.obtenerEventosMes().map((evento) => {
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

    obtenerEventosMes() {
        const año = this.fechaActual.getFullYear();
        const mes = this.fechaActual.getMonth();
        const inicio = this.formatearFecha(new Date(año, mes, 1));
        const fin = this.formatearFecha(new Date(año, mes + 1, 0));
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
        const año = this.fechaActual.getFullYear();
        const mes = this.fechaActual.getMonth();
        const primerDia = (new Date(año, mes, 1).getDay() + 6) % 7;
        const diasMes = new Date(año, mes + 1, 0).getDate();
        const hoy = this.formatearFecha(new Date());

        this.contenedor.className = "vista vista-calendario";
        this.contenedor.replaceChildren();

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-calendario";
        const anterior = this.crearBoton("Mes anterior", "‹");
        const titulo = document.createElement("h2");
        titulo.textContent = this.fechaActual.toLocaleDateString("es-ES", {
            month: "long",
            year: "numeric"
        });
        const siguiente = this.crearBoton("Mes siguiente", "›");
        cabecera.append(anterior, titulo, siguiente);

        const grid = document.createElement("div");
        grid.className = "calendario-grid";
        ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"]
            .forEach((dia) => {
                const elemento = document.createElement("div");
                elemento.className = "cal-dia-semana";
                elemento.textContent = dia;
                grid.appendChild(elemento);
            });

        // E-23: una fila por semana. Cada fila es una rejilla de 7 columnas: las casillas de
        // los días van al fondo (ocupan todo el alto) y cada evento es una sola barra por semana
        // que va de su primer a su último día dentro de esa semana.
        const carriles = this.calcularCarriles(diasMes);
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
                elemento.textContent = evento.nombre || "Evento";
                elemento.title = this.esTutor()
                    ? "Indicar asistencia"
                    : (this.puedeVerAsistencia()
                        ? "Ver la asistencia de " + (evento.nombre || "evento")
                        : "Editar " + (evento.nombre || "evento"));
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

        const principal = document.createElement("div");
        principal.className = "calendario-principal";
        principal.append(cabecera, grid);

        const calendario = document.createElement("div");
        calendario.className = "contenedor-calendario";
        calendario.appendChild(principal);
        this.contenedor.appendChild(calendario);
        this.renderizarSeleccion();

        anterior.addEventListener("click", () => {
            this.fechaActual.setDate(1);
            this.fechaActual.setMonth(this.fechaActual.getMonth() - 1);
            this.render();
        });
        siguiente.addEventListener("click", () => {
            this.fechaActual.setDate(1);
            this.fechaActual.setMonth(this.fechaActual.getMonth() + 1);
            this.render();
        });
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
        const titulo = document.createElement("h3");
        titulo.textContent = this.fechaActual.toLocaleDateString("es-ES", {
            month: "long",
            year: "numeric"
        });
        panel.appendChild(titulo);

        if (!this.esTutor()) {
            const nuevo = document.createElement("button");
            nuevo.type = "button";
            nuevo.className = "boton boton-crear";
            nuevo.textContent = "Nuevo evento";
            nuevo.addEventListener("click", () => this.crearEvento());
            panel.appendChild(nuevo);
        }

        this.obtenerEventosMes().forEach((evento) => {
            const fila = document.createElement("div");
            fila.className = "detalle-evento " + this.claseTipoEvento(evento);
            const nombre = document.createElement("span");
            nombre.textContent = evento.nombre || "Evento";
            const accion = document.createElement("button");
            accion.type = "button";
            accion.className = "boton " + (this.esTutor()
                ? "boton-crear" : "boton-editar");
            accion.textContent = this.esTutor() ? "+ Asistencia" : "Editar";
            accion.addEventListener("click", () => this.esTutor()
                ? this.mostrarAsistencias(evento)
                : this.editarEvento(evento));
            fila.append(nombre, accion);
            if (!this.esTutor()) {
                const borrar = document.createElement("button");
                borrar.type = "button";
                borrar.className = "boton boton-borrar";
                borrar.textContent = "Borrar";
                borrar.addEventListener("click", () => this.borrarEvento(evento));
                fila.appendChild(borrar);
            }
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
        this.formulario.mostrar(null, "id");
    }

    editarEvento(evento) {
        this.prepararFormulario();
        this.formulario.mostrar(evento, "id");
    }

    borrarEvento(evento) {
        if (!confirm("¿Seguro que quieres borrar este evento?")) {
            return;
        }

        const datos = new FormData();
        datos.append("tabla", this.tabla);
        datos.append("id", evento.id);
        datos.append("primaryKey", "id");

        return this.utilidades.enviarFormulario(
            "api/superapi.php?ruta=borrar",
            datos
        ).then(() => this.cargar(this.tabla));
    }

    // Datos del evento (responsable, fechas, lugar, tipo y secciones convocadas). Lo usan la
    // ventana de asistencia del tutor y la vista de asistencia de los monitores (E-22).
    crearInformacionEvento(evento) {
        const informacion = document.createElement("div");
        informacion.className = "informacion-evento vista-superficie";
        const datosEvento = [
            ["Responsable", evento.responsable_nombre],
            ["Fecha de inicio", this.formatearFechaEvento(evento.fecha_inicio)],
            ["Fecha de fin", this.formatearFechaEvento(evento.fecha_fin)],
            ["Lugar", evento.lugar],
            ["Municipio", evento.municipio],
            ["Provincia", evento.provincia],
            ["Comunidad", evento.comunidad],
            ["Tipo", this.nombreTipoEvento(evento.tipo)],
            ["Secciones convocadas", evento.convocatorias?.length
                ? evento.convocatorias.map((seccion) =>
                    this.nombreSeccion(seccion)
                ).join(", ")
                : "Todas"]
        ];
        datosEvento.forEach(([etiqueta, valor]) => {
            const dato = document.createElement("div");
            dato.className = "dato-evento";
            const nombre = document.createElement("span");
            nombre.className = "dato-evento-etiqueta";
            nombre.textContent = etiqueta;
            const contenido = document.createElement("strong");
            contenido.textContent = valor || "Sin indicar";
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
                this.utilidades.crearCabeceraModal("Asistencia: " + evento.nombre)
            );

            this.formulario.modal.classList.add("modal-asistencia");

            this.formulario.contenedor.appendChild(this.crearInformacionEvento(evento));

            const contenedorTabla = document.createElement("div");
            contenedorTabla.className = "contenedor-tabla-asistencias";
            const tabla = document.createElement("table");
            tabla.className = "tabla-asistencias";
            const cabecera = document.createElement("thead");
            cabecera.innerHTML = `
                <tr>
                    <th>Educando</th>
                    <th>Sección</th>
                    <th>Estado</th>
                    <th>Asistencia</th>
                    <th>Circular / entrega</th>
                </tr>`;
            tabla.appendChild(cabecera);
            const cuerpo = document.createElement("tbody");
            tabla.appendChild(cuerpo);
            contenedorTabla.appendChild(tabla);
            this.formulario.contenedor.appendChild(contenedorTabla);
            // E-18: se puede responder dentro del plazo del evento (lo calcula el servidor).
            const plazo = asistencias[0];
            const eventoPasado = plazo ? !plazo.respuestas_abiertas : this.eventoPasado(evento);
            const formatear = (valor) => this.formatearFechaEvento(valor);
            if (eventoPasado) {
                const aviso = document.createElement("p");
                aviso.textContent = plazo && plazo.respuestas_desde && new Date(plazo.respuestas_desde.replace(" ", "T")) > new Date()
                    ? "Las respuestas se abren el " + formatear(plazo.respuestas_desde) + "."
                    : plazo
                        ? "El plazo para responder terminó el " + formatear(plazo.respuestas_hasta) + "; solo puedes consultar la información."
                        : "Este evento ya ha terminado; solo puedes consultar la información.";
                aviso.className = "aviso-asistencia";
                this.formulario.contenedor.insertBefore(aviso, contenedorTabla);
            } else if (plazo && plazo.respuestas_hasta) {
                const aviso = document.createElement("p");
                aviso.textContent = "Puedes responder hasta el " + formatear(plazo.respuestas_hasta) + ".";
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
                seccion.textContent = asistencia.seccion || "Sin determinar";
                const estado = document.createElement("td");
                const estadoTexto = document.createElement("span");
                estadoTexto.className = "estado-asistencia";
                estadoTexto.textContent = asistencia.estado === "pendiente"
                    ? "Pendiente"
                    : asistencia.estado === "si" ? "Confirmada" : "No asiste";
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
                        estadoTexto.textContent = valor === "si"
                            ? "Confirmada" : "No asiste";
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
                    etiqueta.append(radio, valor === "si" ? " Sí" : " No");
                    respuesta.appendChild(etiqueta);
                });

                const entrega = document.createElement("td");
                const actualizarEntrega = () => {
                    entrega.replaceChildren();
                    // E-21: la autorización de ausencia es opcional y también se ofrece en
                    // los eventos sin circular, siempre que el educando asista.
                    const conAusencia = Boolean(asistencia.ausencia_disponible);
                    if (asistencia.estado !== "si" || (!evento.circular && !conAusencia)) {
                        entrega.textContent = evento.circular || conAusencia
                            ? "No requiere entrega" : "Sin circular";
                        return;
                    }
                    if (evento.circular) {
                        this.pintarEntregaCircular(entrega, evento, asistencia, eventoPasado, actualizarEntrega);
                    }
                    if (conAusencia) {
                        entrega.appendChild(
                            this.crearEntregaAusencia(evento, asistencia, eventoPasado, actualizarEntrega)
                        );
                    }
                };
                actualizarEntrega();
                fila.append(nombre, seccion, estado, respuesta, entrega);
                cuerpo.appendChild(fila);
            });
        });
    }

    // La circular de participación en la ventana del tutor: plantilla, subida, enlace a la
    // entregada y resultado de la revisión del monitor (E-22).
    pintarEntregaCircular(entrega, evento, asistencia, eventoPasado, actualizarEntrega) {
        const descarga = document.createElement("a");
        descarga.href = "api/archivo.php?tipo=circular&evento=" + evento.id;
        descarga.textContent = "Descargar circular";
        descarga.target = "_blank";
        entrega.appendChild(descarga);
        const subida = document.createElement("input");
        subida.type = "file";
        subida.accept = ".pdf,.jpg,.jpeg,.png,.docx";
        subida.disabled = eventoPasado;
        subida.addEventListener("change", () => {
            if (!subida.files[0]) {
                return;
            }
            const datos = new FormData();
            datos.append("archivo", subida.files[0]);
            fetch(
                "api/archivo.php?tipo=entrega&evento=" +
                evento.id + "&educando=" + asistencia.educando_id,
                {method: "POST", body: datos}
            ).then((respuesta) => {
                if (!respuesta.ok) {
                    return respuesta.text().then((mensaje) => {
                        throw new Error(mensaje);
                    });
                }

                asistencia.archivo_entrega = true;
                // E-22: una circular nueva vuelve a estar pendiente de revisar.
                asistencia.estado_circular = "pendiente";
                asistencia.observaciones_circular = null;
                actualizarEntrega();
            }).catch((error) => {
                entrega.append(" " + error.message);
            });
        });
        entrega.append(subida);
        if (asistencia.archivo_entrega) {
            const archivo = document.createElement("a");
            archivo.href = "api/archivo.php?tipo=entrega&evento=" +
                evento.id + "&educando=" + asistencia.educando_id;
            archivo.textContent = " Ver entrega";
            archivo.target = "_blank";
            entrega.appendChild(archivo);
            // E-22 (parte 2): resultado de la revisión del monitor.
            const revision = document.createElement("p");
            revision.className = "revision-circular revision-circular-" + asistencia.estado_circular;
            revision.textContent = {
                revisado: "Circular correcta",
                corregir: "A corregir: " + (asistencia.observaciones_circular || ""),
            }[asistencia.estado_circular] || "Pendiente de revisar";
            entrega.appendChild(revision);
        }
    }

    // E-21: autorización para ausentarse de la actividad (opcional). Plantilla en blanco,
    // subida dentro del plazo, enlace a la entregada y resultado de la revisión.
    crearEntregaAusencia(evento, asistencia, eventoPasado, actualizarEntrega) {
        const bloque = document.createElement("div");
        bloque.className = "entrega-ausencia";
        const titulo = document.createElement("strong");
        titulo.textContent = "Autorización de ausencia (opcional)";
        const plantilla = document.createElement("a");
        plantilla.href = "api/documentos.php?accion=plantilla&codigo=autorizacion_ausencia";
        plantilla.textContent = "Descargar en blanco";
        plantilla.target = "_blank";
        const subida = document.createElement("input");
        subida.type = "file";
        subida.accept = ".pdf,.jpg,.jpeg,.png,.docx";
        subida.disabled = eventoPasado;
        subida.setAttribute("aria-label", "Entregar la autorización de ausencia de " + asistencia.nombre);
        subida.addEventListener("change", () => {
            if (!subida.files[0]) {
                return;
            }
            const datos = new FormData();
            datos.append("archivo", subida.files[0]);
            this.utilidades.enviarArchivo("api/archivo.php?tipo=ausencia&evento=" + evento.id +
                "&educando=" + asistencia.educando_id, datos)
                .then(() => {
                    // Una autorización nueva vuelve a estar pendiente de revisar.
                    asistencia.estado_ausencia = "pendiente";
                    asistencia.observaciones_ausencia = null;
                    actualizarEntrega();
                })
                .catch((error) => {
                    bloque.append(" " + error.message);
                });
        });
        bloque.append(titulo, plantilla, subida);
        if (asistencia.estado_ausencia) {
            const archivo = document.createElement("a");
            archivo.href = "api/archivo.php?tipo=ausencia&evento=" +
                evento.id + "&educando=" + asistencia.educando_id;
            archivo.textContent = "Ver autorización";
            archivo.target = "_blank";
            const revision = document.createElement("p");
            revision.className = "revision-circular revision-circular-" + asistencia.estado_ausencia;
            revision.textContent = {
                revisado: "Autorización correcta",
                corregir: "A corregir: " + (asistencia.observaciones_ausencia || ""),
            }[asistencia.estado_ausencia] || "Pendiente de revisar";
            bloque.append(archivo, revision);
        }
        return bloque;
    }

    formatearFechaEvento(valor) {
        if (!valor) {
            return "Sin indicar";
        }
        const fecha = new Date(String(valor).replace(" ", "T"));
        return Number.isNaN(fecha.getTime())
            ? String(valor)
            : fecha.toLocaleString("es-ES", {
                dateStyle: "medium",
                timeStyle: "short"
            });
    }
}
