// Vista de asistencia de un evento (E-22, parte 1): para monitores y administración. Se
// llega desde el botón «Asistencia» de un evento del calendario. Muestra el plazo para
// responder, la gráfica de asistencia del dashboard y una tabla con un educando por fila.
// Al pulsar una sección en la gráfica, la tabla se filtra a esa sección; la exportación
// (imprimir, HTML, CSV, JSON) se lleva lo que se ve.
// Parte 2: la columna Circular dice si falta, está por revisar, es correcta o hay que
// corregirla; los iconos de cada fila la abren, la descargan y la revisan (como la
// documentación, E-14), y el detalle de cada sección descarga todas sus circulares en un ZIP.
class IngeriarAsistenciaEvento {
    constructor({utilidades, dashboard, calendario, documentos, exportacion, contenedor = "main > section", alVolver = null}) {
        this.utilidades = utilidades;
        this.dashboard = dashboard;
        this.calendario = calendario;
        this.documentos = documentos;
        this.exportacion = exportacion;
        this.contenedor = contenedor;
        this.alVolver = alVolver;
    }

    // eventoCalendario: el evento tal como lo tiene el calendario (con responsable, municipio,
    // tipo y convocatorias), para mostrar sus datos igual que en la ventana del tutor.
    mostrar(eventoCalendario) {
        return this.utilidades.obtenerJson(
            "api/superapi.php?ruta=asistencia_evento&evento=" + encodeURIComponent(eventoCalendario.id)
        ).then((datos) => this.render(datos, eventoCalendario));
    }

    render(datos, eventoCalendario) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-asistencia-evento";
        seccion.replaceChildren();
        const evento = datos.evento;
        this.permisos = datos.permisos || {};
        // E-21: columna de la autorización de ausencia, si el grupo la usa.
        this.conAusencia = Boolean(datos.ausencia_disponible);

        // Cabecera como la de las demás vistas (.cabecera-tabla): volver y título a la
        // izquierda, exportación a la derecha y la misma separación con lo que va debajo.
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-tabla cabecera-asistencia-evento";
        const volver = document.createElement("button");
        volver.type = "button";
        volver.className = "boton boton-cancelar no-exportar";
        volver.textContent = "← Volver al calendario";
        volver.onclick = () => this.alVolver && this.alVolver();
        const titulo = document.createElement("h2");
        titulo.textContent = "Asistencia: " + evento.nombre;
        const izquierda = document.createElement("div");
        izquierda.className = "titulo-asistencia-evento";
        izquierda.append(volver, titulo);
        // Descarga de circulares: sigue a la gráfica, como la tabla (todas o la sección abierta).
        // Se ve siempre que se tenga el permiso; si no se puede usar, desactivada y con el motivo.
        const descarga = this.permisos.ver_circulares
            ? this.crearDescargaZip(evento, datos.secciones)
            : null;
        const derecha = document.createElement("div");
        derecha.className = "acciones-asistencia-evento";
        if (descarga) {
            derecha.appendChild(descarga.zona);
        }
        derecha.appendChild(this.crearControlesExportacion());
        cabecera.append(izquierda, derecha);
        seccion.appendChild(cabecera);
        // Mismos datos del evento que ve el tutor al responder, y el plazo debajo.
        seccion.append(
            this.calendario.crearInformacionEvento(eventoCalendario),
            this.crearAvisoPlazo(evento, datos.plazo)
        );

        if (!datos.educandos.length) {
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = "No hay educandos convocados a este evento.";
            seccion.appendChild(vacio);
            return;
        }

        const {tabla, nombres} = this.crearTabla(evento, datos.educandos);
        // Mismo buscador y orden que las tablas generales (IngeriarTablaComun). El filtro de
        // sección de la gráfica se suma al del buscador.
        const textos = {nombre: "Nombre", apellidos: "Apellidos", seccion: "Sección",
            asistencia: "Asistencia", circular: "Circular", ausencia: "Ausencia"};
        const {controles, selector, buscador} = IngeriarTablaComun.crearControlesFiltro(
            nombres.map((clave) => [clave, textos[clave]])
        );
        const filtros = document.createElement("div");
        filtros.className = "filtros-tabla";
        filtros.appendChild(controles);
        const sinCoincidencias = document.createElement("p");
        sinCoincidencias.className = "sin-datos";
        sinCoincidencias.textContent = "No hay coincidencias para la búsqueda.";
        sinCoincidencias.hidden = true;
        let seccionElegida = null;
        const filtrar = () => {
            const visibles = IngeriarTablaComun.filtrarFilas(
                [{cuerpo: tabla.tBodies[0], nombres}], selector.value, buscador.value,
                seccionElegida === null ? null : (fila) => fila.dataset.seccion === seccionElegida
            );
            sinCoincidencias.hidden = visibles;
        };
        buscador.addEventListener("input", filtrar);
        selector.addEventListener("change", filtrar);

        // Misma gráfica que el dashboard; al elegir una sección se filtra la tabla.
        const grafica = this.dashboard.crearGraficaAsistencia(datos, (codigo) => {
            seccionElegida = codigo;
            this.nombrarTabla(tabla, evento, codigo);
            filtrar();
            if (descarga) {
                descarga.elegir(codigo);
            }
        });
        const zonaTabla = document.createElement("div");
        zonaTabla.className = "zona-tabla-asistencia";
        zonaTabla.append(filtros, tabla, sinCoincidencias);
        const cuerpo = document.createElement("div");
        cuerpo.className = "cuerpo-asistencia-evento";
        cuerpo.append(grafica, zonaTabla);
        seccion.appendChild(cuerpo);
    }

    // Selector de formato y botón, como en el dashboard y las tablas.
    crearControlesExportacion() {
        const controles = document.createElement("div");
        controles.className = "controles-exportacion";
        const formato = document.createElement("select");
        formato.className = "selector-exportacion";
        formato.setAttribute("aria-label", "Formato de exportación");
        [
            ["", "Exportar como..."],
            ["imprimir", "Imprimir"],
            ["html", "HTML"],
            ["csv", "CSV"],
            ["json", "JSON"]
        ].forEach(([valor, texto]) => {
            const opcion = document.createElement("option");
            opcion.value = valor;
            opcion.textContent = texto;
            formato.appendChild(opcion);
        });
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        boton.textContent = "Exportar";
        this.exportacion.conectarControles(formato, boton);
        controles.append(formato, boton);
        return controles;
    }

    // Plazo para responder (y entregar la circular), con el estilo del aviso que ve el tutor.
    crearAvisoPlazo(evento, plazo) {
        const formatear = (valor) => this.calendario.formatearFechaEvento(valor);
        const aviso = document.createElement("p");
        aviso.className = "aviso-asistencia aviso-plazo-evento";
        const accion = evento.circular ? "responder y entregar la circular" : "responder";
        if (plazo.desde && new Date(plazo.desde.replace(" ", "T")) > new Date()) {
            aviso.textContent = "Las familias podrán " + accion + " desde el " + formatear(plazo.desde) +
                " hasta el " + formatear(plazo.hasta) + ".";
        } else if (plazo.abierto) {
            aviso.textContent = "Las familias pueden " + accion + " hasta el " + formatear(plazo.hasta) + ".";
        } else {
            aviso.textContent = "El plazo para " + accion + " terminó el " + formatear(plazo.hasta) + ".";
        }
        return aviso;
    }

    crearTabla(evento, educandos) {
        const tabla = document.createElement("table");
        tabla.className = "tabla-asistencia-evento vista-superficie";
        // Nombre de la tabla para el lector de pantalla y para el título al exportar.
        tabla.setAttribute("aria-label", "Asistencia: " + evento.nombre);
        const columnas = ["Nombre", "Apellidos", "Sección", "Asistencia"];
        const nombres = ["nombre", "apellidos", "seccion", "asistencia"];
        if (evento.circular) {
            columnas.push("Circular");
            nombres.push("circular");
        }
        // E-21: va antes de «Acciones» para que el orden de las celdas coincida con el de
        // las columnas del buscador; sus iconos van en su propia celda.
        if (this.conAusencia) {
            columnas.push("Ausencia");
            nombres.push("ausencia");
        }
        // Iconos para abrir, descargar y revisar cada circular: no se exportan ni se imprimen.
        const conAcciones = evento.circular && (this.permisos.ver_circulares || this.permisos.revisar_circulares);
        const cabecera = tabla.createTHead().insertRow();
        columnas.forEach((texto) => {
            const th = document.createElement("th");
            th.scope = "col";
            th.textContent = texto;
            cabecera.appendChild(th);
        });
        if (conAcciones) {
            const th = document.createElement("th");
            th.scope = "col";
            th.className = "columna-acciones no-exportar";
            th.textContent = "Acciones";
            cabecera.appendChild(th);
        }
        const cuerpo = tabla.createTBody();
        const textoAsistencia = {si: "Sí", no: "No", pendiente: "Sin responder"};
        // Por sección (orden del catálogo) y, dentro, por apellidos (ya vienen así).
        const orden = this.dashboard.ordenarSecciones([...new Set(educandos.map((fila) => fila.seccion))]);
        [...educandos]
            .sort((a, b) => orden.indexOf(a.seccion) - orden.indexOf(b.seccion))
            .forEach((educando) => {
                const fila = cuerpo.insertRow();
                fila.dataset.seccion = educando.seccion;
                fila.className = "fila-seccion-" + educando.seccion;
                const valores = [
                    educando.nombre,
                    educando.apellidos,
                    educando.seccion === "sin_seccion" ? "Sin sección" : this.dashboard.nombreSeccion(educando.seccion),
                    textoAsistencia[educando.asistencia] || educando.asistencia
                ];
                valores.forEach((valor, indice) => {
                    const celda = fila.insertCell();
                    celda.textContent = valor;
                    if (indice === 2) {
                        // Al ordenar, las secciones van en el orden del catálogo.
                        celda.dataset.orden = IngeriarTablaComun.ordenSeccion(educando.seccion);
                    }
                    if (indice === 3) {
                        celda.className = "estado-asistencia-" + educando.asistencia;
                    }
                });
                const celdaCircular = evento.circular ? fila.insertCell() : null;
                if (this.conAusencia) {
                    const celdaAusencia = fila.insertCell();
                    const pintarAusencia = () => this.pintarAusencia(celdaAusencia, evento, educando, pintarAusencia);
                    pintarAusencia();
                }
                if (celdaCircular) {
                    const celdaAcciones = conAcciones ? fila.insertCell() : null;
                    const pintar = () => {
                        this.pintarCircular(celdaCircular, educando);
                        if (celdaAcciones) {
                            this.pintarAcciones(celdaAcciones, evento, educando, pintar);
                        }
                    };
                    pintar();
                }
            });
        IngeriarTablaComun.hacerOrdenable(tabla);
        return {tabla, nombres};
    }

    // Estado de la circular. Solo se pide a quien asiste; al resto, «—».
    pintarCircular(celda, educando) {
        const textos = {falta: "Falta", pendiente: "Por revisar", revisado: "Correcta", corregir: "A corregir"};
        celda.replaceChildren(textos[educando.circular] || "—");
        celda.className = educando.circular ? "circular-" + educando.circular : "";
        if (educando.circular === "corregir" && educando.observaciones_circular) {
            const observaciones = document.createElement("small");
            observaciones.className = "observaciones-circular";
            observaciones.textContent = educando.observaciones_circular;
            // El espacio separa estado y observaciones al exportar (en pantalla van en dos líneas).
            celda.append(" ", observaciones);
        }
    }

    // Abrir, descargar, marcar como correcta o pedir corrección. El icono del estado actual
    // queda marcado, como en la documentación.
    pintarAcciones(celda, evento, educando, repintar) {
        celda.replaceChildren();
        celda.className = "acciones-circular no-exportar";
        if (!["pendiente", "revisado", "corregir"].includes(educando.circular)) {
            return;
        }
        const nombre = educando.nombre + " " + educando.apellidos;
        const url = "api/archivo.php?tipo=entrega&evento=" + encodeURIComponent(evento.id) +
            "&educando=" + encodeURIComponent(educando.id);
        if (this.permisos.ver_circulares) {
            const ver = this.documentos.enlaceIcono("ver", "Ver la circular de " + nombre, url);
            ver.target = "_blank";
            ver.rel = "noopener";
            const descargar = this.documentos.enlaceIcono("descargar", "Descargar la circular de " + nombre, url);
            descargar.download = "";
            celda.append(ver, descargar);
        }
        if (this.permisos.revisar_circulares) {
            // Mismos botones que la revisión de las fichas de inscripción (IngeriarDocumentos).
            ["revisado", "corregir"].forEach((estado) => {
                celda.appendChild(this.documentos.crearBotonRevision(estado, {
                    nombre: "circular de " + nombre,
                    estadoActual: educando.circular,
                    observacionesActuales: educando.observaciones_circular,
                    enviar: (estadoNuevo, observaciones) => {
                        const datos = new FormData();
                        datos.append("evento", evento.id);
                        datos.append("educando", educando.id);
                        datos.append("estado", estadoNuevo);
                        datos.append("observaciones", observaciones);
                        return this.utilidades.enviarFormulario("api/documentos.php?accion=revisar_circular", datos)
                            .then(() => {
                                // Se actualiza solo la fila: la tabla conserva el filtro y el orden.
                                educando.circular = estadoNuevo;
                                educando.observaciones_circular = estadoNuevo === "corregir" ? observaciones.trim() : null;
                                repintar();
                            });
                    }
                }));
            });
        }
    }

    // E-21: autorización de ausencia (opcional). Estado (se exporta) e iconos para verla,
    // descargarla, entregarla en nombre de la familia y revisarla (no se exportan). Todas las
    // filas tienen los mismos huecos de icono, para que queden alineados.
    pintarAusencia(celda, evento, educando, repintar) {
        celda.replaceChildren();
        celda.className = "celda-ausencia";
        const textos = {pendiente: "Por revisar", revisado: "Correcta", corregir: "A corregir"};
        const estado = document.createElement("span");
        estado.className = educando.ausencia ? "circular-" + educando.ausencia : "";
        estado.textContent = textos[educando.ausencia] || "—";
        celda.appendChild(estado);
        if (educando.ausencia === "corregir" && educando.observaciones_ausencia) {
            const observaciones = document.createElement("small");
            observaciones.className = "observaciones-circular";
            observaciones.textContent = educando.observaciones_ausencia;
            celda.append(" ", observaciones);
        }
        const iconos = document.createElement("span");
        iconos.className = "iconos-ausencia no-exportar";
        const asiste = educando.asistencia === "si";
        const entregada = asiste && Boolean(educando.ausencia);
        const nombre = educando.nombre + " " + educando.apellidos;
        const hueco = () => {
            const vacio = document.createElement("span");
            vacio.className = "hueco-icono";
            return vacio;
        };
        const url = "api/archivo.php?tipo=ausencia&evento=" + encodeURIComponent(evento.id) +
            "&educando=" + encodeURIComponent(educando.id);
        if (this.permisos.ver_circulares) {
            if (entregada) {
                const ver = this.documentos.enlaceIcono("ver", "Ver la autorización de ausencia de " + nombre, url);
                ver.target = "_blank";
                ver.rel = "noopener";
                const descargar = this.documentos.enlaceIcono("descargar", "Descargar la autorización de ausencia de " + nombre, url);
                descargar.download = "";
                iconos.append(ver, descargar);
            } else {
                iconos.append(hueco(), hueco());
            }
        }
        if (this.permisos.subir_ausencias) {
            iconos.appendChild(asiste
                ? this.documentos.crearBotonSubirArchivo(
                    (entregada ? "Sustituir" : "Entregar") + " la autorización de ausencia de " + nombre,
                    (archivo) => this.documentos.subirAusencia(evento.id, educando.id, archivo).then(() => {
                        educando.ausencia = "pendiente";
                        educando.observaciones_ausencia = null;
                        repintar();
                    })
                )
                : hueco());
        }
        if (this.permisos.revisar_circulares) {
            ["revisado", "corregir"].forEach((estadoRevision) => {
                iconos.appendChild(entregada ? this.documentos.crearBotonRevision(estadoRevision, {
                    nombre: "autorización de ausencia de " + nombre,
                    estadoActual: educando.ausencia,
                    observacionesActuales: educando.observaciones_ausencia,
                    enviar: (estadoNuevo, observaciones) => {
                        const datos = new FormData();
                        datos.append("evento", evento.id);
                        datos.append("educando", educando.id);
                        datos.append("estado", estadoNuevo);
                        datos.append("observaciones", observaciones);
                        return this.utilidades.enviarFormulario("api/documentos.php?accion=revisar_ausencia", datos)
                            .then(() => {
                                educando.ausencia = estadoNuevo;
                                educando.observaciones_ausencia = estadoNuevo === "corregir" ? observaciones.trim() : null;
                                repintar();
                            });
                    }
                }) : hueco());
            });
        }
        if (iconos.children.length) {
            celda.appendChild(iconos);
        }
    }

    // Botón de descarga de circulares en ZIP. Sigue a la gráfica, igual que la tabla: con la
    // vista general descarga todas (una carpeta por sección) y con una sección abierta, solo
    // la suya. Si el evento convoca a una sola sección, es la de esa sección desde el
    // principio. Al terminar dice cuántas iban y cuántas faltan.
    crearDescargaZip(evento, secciones) {
        const codigos = Object.keys(secciones || {});
        let codigo = codigos.length === 1 ? codigos[0] : null;
        const zona = document.createElement("div");
        zona.className = "descarga-circulares no-exportar";
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        const aviso = document.createElement("span");
        aviso.className = "aviso-descarga";
        aviso.setAttribute("role", "status");
        const nombre = (seccion) => seccion === "sin_seccion" ? "Sin sección" : this.dashboard.nombreSeccion(seccion);
        const elegir = (nuevo) => {
            codigo = nuevo === null && codigos.length === 1 ? codigos[0] : nuevo;
            const entregadas = codigo === null
                ? codigos.reduce((total, seccion) => total + (secciones[seccion].asiste_entregada || 0), 0)
                : (secciones[codigo]?.asiste_entregada || 0);
            boton.textContent = codigo === null
                ? "Descargar todas las circulares (ZIP)"
                : "Descargar circulares de " + nombre(codigo) + " (ZIP)";
            // Sin circular, «asiste_entregada» cuenta a todos los que asisten: no vale como recuento.
            const motivo = !evento.circular
                ? "Este evento no lleva circular"
                : (!entregadas ? "Nadie ha entregado todavía la circular" : "");
            boton.disabled = motivo !== "";
            boton.title = motivo;
            aviso.textContent = motivo;
        };
        boton.onclick = () => {
            boton.disabled = true;
            aviso.textContent = "Preparando el ZIP…";
            fetch("api/archivo.php?tipo=zip&evento=" + encodeURIComponent(evento.id) +
                (codigo === null ? "" : "&seccion=" + encodeURIComponent(codigo)))
                .then((respuesta) => {
                    if (!respuesta.ok) {
                        return respuesta.text().then((mensaje) => {
                            throw new Error(mensaje || "No se pudo descargar el ZIP");
                        });
                    }
                    const entregadas = Number(respuesta.headers.get("X-Circulares-Entregadas") || 0);
                    const faltan = Number(respuesta.headers.get("X-Circulares-Faltan") || 0);
                    const archivo = (respuesta.headers.get("Content-Disposition") || "")
                        .match(/filename="([^"]+)"/);
                    return respuesta.blob().then((contenido) => {
                        const enlace = document.createElement("a");
                        enlace.href = URL.createObjectURL(contenido);
                        enlace.download = archivo ? archivo[1] : "circulares.zip";
                        document.body.appendChild(enlace);
                        enlace.click();
                        enlace.remove();
                        // Se libera después: si se libera en el acto, algún navegador cancela la descarga.
                        setTimeout(() => URL.revokeObjectURL(enlace.href), 60000);
                        aviso.textContent = entregadas + (entregadas === 1 ? " circular" : " circulares") +
                            " en el ZIP" + (faltan ? "; faltan " + faltan + " por entregar." : ".");
                    });
                })
                .catch((error) => {
                    aviso.textContent = error.message;
                })
                .finally(() => {
                    elegirSinBorrarAviso();
                });
        };
        // Tras descargar se vuelve a calcular el estado del botón sin quitar el aviso.
        const elegirSinBorrarAviso = () => {
            const texto = aviso.textContent;
            elegir(codigo);
            aviso.textContent = texto;
        };
        elegir(codigo);
        zona.append(aviso, boton);
        return {zona, elegir};
    }

    // El nombre de la tabla (lector de pantalla y título al exportar) indica la sección elegida.
    nombrarTabla(tabla, evento, codigo) {
        tabla.setAttribute("aria-label", "Asistencia: " + evento.nombre + (codigo === null
            ? ""
            : " · " + (codigo === "sin_seccion" ? "Sin sección" : this.dashboard.nombreSeccion(codigo))));
    }
}
