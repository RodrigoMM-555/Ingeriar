// Vista de asistencia de un evento (E-22, parte 1): para monitores y administración. Se
// llega desde el botón «Asistencia» de un evento del calendario. Muestra el plazo para
// responder, la gráfica de asistencia del dashboard y una tabla con un educando por fila.
// Al pulsar una sección en la gráfica, la tabla se filtra a esa sección; la exportación
// (imprimir, HTML, CSV, JSON) se lleva lo que se ve.
// Parte 2: la columna Circular dice si falta, está por revisar, es correcta o hay que
// corregirla; los iconos de debajo la abren, la descargan y la revisan (como la
// documentación, E-14), y el botón de ZIP descarga las circulares. E-21: la columna Ausencia
// hace lo mismo con la autorización de ausencia (y deja entregarla en nombre de la familia).
class IngeriarAsistenciaEvento {
    constructor({utilidades, dashboard, calendario, documentos, exportacion, contenedor = "main > section", alVolver = null, datos = null}) {
        this.utilidades = utilidades;
        // E-48: capa de datos de la asistencia (IngeriarDatosAsistencia).
        this.datos = datos || new IngeriarDatosAsistencia({utilidades});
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
        return this.datos.cargar(eventoCalendario.id).then((datos) => this.render(datos, eventoCalendario));
    }

    render(datos, eventoCalendario) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-asistencia-evento";
        seccion.replaceChildren();
        const evento = datos.evento;
        this.eventoCalendario = eventoCalendario;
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
        volver.textContent = idioma.texto("asistencia.volver");
        volver.onclick = () => this.alVolver && this.alVolver();
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("asistencia.titulo", {nombre: evento.nombre});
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
        // E-54: los controles solo si puede exportar.
        if (this.utilidades.tienePermiso("informes.exportar")) {
            derecha.appendChild(this.crearControlesExportacion());
        }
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
            vacio.textContent = idioma.texto("asistencia.sin_convocados");
            seccion.appendChild(vacio);
            return;
        }

        const {tabla, nombres} = this.crearTabla(evento, datos.educandos);
        // Mismo buscador y orden que las tablas generales (IngeriarTablaComun). El filtro de
        // sección de la gráfica se suma al del buscador.
        const {controles, selector, buscador} = IngeriarTablaComun.crearControlesFiltro(
            nombres.map((clave) => [clave, idioma.texto("asistencia." + clave)])
        );
        const filtros = document.createElement("div");
        filtros.className = "filtros-tabla";
        filtros.appendChild(controles);
        const sinCoincidencias = document.createElement("p");
        sinCoincidencias.className = "sin-datos";
        sinCoincidencias.textContent = idioma.texto("tabla.sin_coincidencias");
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
        formato.setAttribute("aria-label", idioma.texto("tabla.formato_exportacion"));
        [
            ["", idioma.texto("tabla.exportar_como")],
            ["imprimir", idioma.texto("tabla.imprimir")],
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
        boton.textContent = idioma.texto("tabla.exportar");
        this.exportacion.conectarControles(formato, boton);
        controles.append(formato, boton);
        return controles;
    }

    // Plazo para responder (y entregar la circular), con el estilo del aviso que ve el tutor.
    crearAvisoPlazo(evento, plazo) {
        const formatear = (valor) => this.calendario.formatearFechaEvento(valor);
        const aviso = document.createElement("p");
        aviso.className = "aviso-asistencia aviso-plazo-evento";
        // Frases completas, con y sin circular, para que se puedan traducir enteras (E-36).
        const conCircular = evento.circular ? "_circular" : "";
        const fechas = {desde: formatear(plazo.desde), hasta: formatear(plazo.hasta)};
        if (plazo.desde && new Date(plazo.desde.replace(" ", "T")) > new Date()) {
            aviso.textContent = idioma.texto("asistencia.familias_podran" + conCircular, fechas);
        } else if (plazo.abierto) {
            aviso.textContent = idioma.texto("asistencia.familias_pueden" + conCircular, fechas);
        } else {
            aviso.textContent = idioma.texto("asistencia.plazo_termino" + conCircular, fechas);
        }
        return aviso;
    }

    crearTabla(evento, educandos) {
        const tabla = document.createElement("table");
        tabla.className = "tabla-asistencia-evento vista-superficie";
        // Nombre de la tabla para el lector de pantalla y para el título al exportar.
        tabla.setAttribute("aria-label", idioma.texto("asistencia.titulo", {nombre: evento.nombre}));
        const nombres = ["nombre", "apellidos", "seccion", "asistencia"];
        if (evento.circular) {
            nombres.push("circular");
        }
        // E-21: autorización de ausencia. Cada documento lleva sus iconos en su propia celda,
        // debajo del estado (no se exportan ni se imprimen): ya no hay columna «Acciones».
        if (this.conAusencia) {
            nombres.push("ausencia");
        }
        const cabecera = tabla.createTHead().insertRow();
        nombres.forEach((columna) => {
            const th = document.createElement("th");
            th.scope = "col";
            th.textContent = idioma.texto("asistencia." + columna);
            cabecera.appendChild(th);
        });
        const cuerpo = tabla.createTBody();
        const textoAsistencia = {
            si: idioma.texto("comun.si"),
            no: idioma.texto("comun.no"),
            pendiente: idioma.texto("asistencia.sin_responder")
        };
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
                    this.nombreSeccion(educando.seccion),
                    textoAsistencia[educando.asistencia] || educando.asistencia
                ];
                valores.forEach((valor, indice) => {
                    const celda = fila.insertCell();
                    celda.textContent = valor;
                    if (indice === 2) {
                        IngeriarTablaComun.pastillaSeccion(celda, valor);
                        // Al ordenar, las secciones van en el orden del catálogo.
                        celda.dataset.orden = IngeriarTablaComun.ordenSeccion(educando.seccion);
                    }
                    if (indice === 3) {
                        celda.className = "estado-asistencia-" + educando.asistencia;
                        // E-87: corregirla en nombre de la familia.
                        if (this.permisos.corregir) {
                            const nombre = idioma.texto("asistencia.corregir_de", {
                                nombre: educando.nombre + " " + educando.apellidos
                            });
                            const corregir = document.createElement("button");
                            corregir.type = "button";
                            corregir.className = "boton-icono no-exportar corregir-asistencia-fila";
                            corregir.title = nombre;
                            corregir.setAttribute("aria-label", nombre);
                            iconos.ponerEn(corregir, "editar");
                            corregir.onclick = () => this.correccion.abrir(evento, educando,
                                () => this.mostrar(this.eventoCalendario));
                            celda.append(" ", corregir);
                        }
                    }
                });
                if (evento.circular) {
                    const celda = fila.insertCell();
                    const pintar = () => this.pintarCircular(celda, evento, educando, pintar);
                    pintar();
                }
                if (this.conAusencia) {
                    const celda = fila.insertCell();
                    const pintar = () => this.pintarAusencia(celda, evento, educando, pintar);
                    pintar();
                }
            });
        IngeriarTablaComun.hacerOrdenable(tabla);
        return {tabla, nombres};
    }

    // Circular de participación: estado y, debajo, ver, descargar, correcta y corregir. Solo
    // se pide a quien asiste; al resto, «—». Tiene los mismos huecos que «Ausencia», para que
    // las dos se vean igual. Las dos las entrega solo la familia (E-32).
    pintarCircular(celda, evento, educando, repintar) {
        const entregada = ["pendiente", "revisado", "corregir"].includes(educando.circular);
        this.documentos.pintarDocumentoEvento(celda, {
            estado: educando.circular,
            observaciones: educando.observaciones_circular,
            iconos: educando.circular ? this.iconosDocumento({
                nombre: idioma.texto("asistencia.circular_de", {nombre: educando.nombre + " " + educando.apellidos}),
                url: "api/archivo.php?tipo=entrega&evento=" + encodeURIComponent(evento.id) +
                    "&educando=" + encodeURIComponent(educando.id),
                entregada,
                estadoActual: educando.circular,
                observacionesActuales: educando.observaciones_circular,
                revisar: (estado, observaciones) => this.enviarRevision("revisar_circular", evento, educando, estado, observaciones)
                    .then(() => {
                        // Se actualiza solo la fila: la tabla conserva el filtro y el orden.
                        educando.circular = estado;
                        educando.observaciones_circular = estado === "corregir" ? observaciones.trim() : null;
                        repintar();
                    })
            }) : []
        });
    }

    // E-21: autorización de ausencia (opcional, solo si asiste). Los mismos iconos que la
    // circular. E-32: el monitor ya no la entrega en nombre de la familia.
    pintarAusencia(celda, evento, educando, repintar) {
        const asiste = educando.asistencia === "si";
        const nombreCompleto = educando.nombre + " " + educando.apellidos;
        const nombre = idioma.texto("asistencia.ausencia_de", {nombre: nombreCompleto});
        this.documentos.pintarDocumentoEvento(celda, {
            estado: educando.ausencia,
            observaciones: educando.observaciones_ausencia,
            iconos: asiste ? this.iconosDocumento({
                nombre,
                url: "api/archivo.php?tipo=ausencia&evento=" + encodeURIComponent(evento.id) +
                    "&educando=" + encodeURIComponent(educando.id),
                entregada: Boolean(educando.ausencia),
                estadoActual: educando.ausencia,
                observacionesActuales: educando.observaciones_ausencia,
                revisar: (estado, observaciones) => this.enviarRevision("revisar_ausencia", evento, educando, estado, observaciones)
                    .then(() => {
                        educando.ausencia = estado;
                        educando.observaciones_ausencia = estado === "corregir" ? observaciones.trim() : null;
                        repintar();
                    })
            }) : []
        });
    }

    // Los cuatro huecos de iconos de un documento del evento, en este orden: ver, descargar,
    // correcta y corregir. Los que no se pueden usar (o no tocan) quedan vacíos.
    iconosDocumento({nombre, url, entregada, estadoActual, observacionesActuales, revisar}) {
        const iconos = [];
        if (this.permisos.ver_circulares) {
            if (entregada) {
                const ver = this.documentos.enlaceIcono("ver", idioma.texto("asistencia.ver_documento", {documento: nombre}), url);
                ver.target = "_blank";
                ver.rel = "noopener";
                const descargar = this.documentos.enlaceIcono("descargar", idioma.texto("asistencia.descargar_documento", {documento: nombre}), url);
                descargar.download = "";
                iconos.push(ver, descargar);
            } else {
                iconos.push(null, null);
            }
        }
        if (this.permisos.revisar_circulares) {
            ["revisado", "corregir"].forEach((estado) => {
                iconos.push(entregada ? this.documentos.crearBotonRevision(estado, {
                    nombre, estadoActual, observacionesActuales, enviar: revisar
                }) : null);
            });
        }
        return iconos;
    }

    enviarRevision(accion, evento, educando, estado, observaciones) {
        return this.datos.revisar(accion, evento.id, educando.id, estado, observaciones);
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
        const elegir = (nuevo) => {
            codigo = nuevo === null && codigos.length === 1 ? codigos[0] : nuevo;
            const entregadas = codigo === null
                ? codigos.reduce((total, seccion) => total + (secciones[seccion].asiste_entregada || 0), 0)
                : (secciones[codigo]?.asiste_entregada || 0);
            boton.textContent = codigo === null
                ? idioma.texto("asistencia.descargar_todas_zip")
                : idioma.texto("asistencia.descargar_seccion_zip", {seccion: this.nombreSeccion(codigo)});
            // Sin circular, «asiste_entregada» cuenta a todos los que asisten: no vale como recuento.
            const motivo = !evento.circular
                ? idioma.texto("asistencia.sin_circular")
                : (!entregadas ? idioma.texto("asistencia.nadie_entrego") : "");
            boton.disabled = motivo !== "";
            boton.title = motivo;
            aviso.textContent = motivo;
        };
        boton.onclick = () => {
            boton.disabled = true;
            aviso.textContent = idioma.texto("asistencia.preparando_zip");
            fetch(IngeriarDatosAsistencia.urlZip(evento.id, codigo))
                .then((respuesta) => {
                    if (!respuesta.ok) {
                        return respuesta.text().then((mensaje) => {
                            throw new Error(mensaje || idioma.texto("asistencia.error_zip"));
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
                        aviso.textContent = idioma.texto("asistencia.zip_circulares", {n: entregadas}) +
                            (faltan ? idioma.texto("asistencia.zip_faltan", {n: faltan}) : ".");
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
        tabla.setAttribute("aria-label", idioma.texto("asistencia.titulo", {nombre: evento.nombre}) + (codigo === null
            ? ""
            : " · " + this.nombreSeccion(codigo)));
    }

    // Nombre de una sección; «sin_seccion» agrupa a quien no tiene sección a la fecha del evento.
    nombreSeccion(codigo) {
        return codigo === "sin_seccion"
            ? idioma.texto("asistencia.sin_seccion")
            : this.dashboard.nombreSeccion(codigo);
    }
}
