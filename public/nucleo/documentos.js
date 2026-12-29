// Documentación de inscripción (E-14).
// - En la ficha de cada educando: plantillas en blanco, estado de cada documento,
//   entrega (tutor o monitor) y revisión (monitor).
// - En Configuración: gestión de los documentos base y sus plantillas.
// El servidor (api/documentos.php) comprueba siempre los permisos.
class IngeriarDocumentos {
    constructor({utilidades, datos = null, datosAsistencia = null}) {
        this.utilidades = utilidades;
        // E-48: capa de datos de la documentación (IngeriarDatosDocumentos).
        this.datos = datos || new IngeriarDatosDocumentos({utilidades});
        // Revisión de las circulares y las autorizaciones de ausencia.
        this.datosAsistencia = datosAsistencia;
    }

    // Bloque para el modal de documentación de un educando.
    // Fichas de un educando. «alResumir» recibe el texto del resumen (para la pestaña).
    // «alCambiarPermisos» avisa de que se han guardado permisos (E-20), para recargar la tabla.
    crearBloqueInscripcion(educando, alResumir = null, alCambiarPermisos = null) {
        const bloque = document.createElement("section");
        bloque.className = "bloque-inscripcion";
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.appendChild(contenido);

        const cargar = () => this.datos.deEducando(educando.id).then((datos) => {
            const obligatorios = datos.documentos.filter((documento) => documento.obligatorio);
            const entregados = obligatorios.filter((documento) => documento.entrega).length;
            if (alResumir) {
                alResumir(entregados + "/" + obligatorios.length);
            }
            contenido.replaceChildren(
                this.crearResumenInscripcion(datos, entregados, obligatorios.length),
                this.crearLeyendaIconos(datos),
                this.crearTablaInscripcion(educando, datos, cargar, alCambiarPermisos)
            );
        }).catch((error) => {
            contenido.textContent = error.message;
        });
        cargar();
        return bloque;
    }

    crearResumenInscripcion(datos, entregados, obligatorios) {
        const contar = (estado) => datos.documentos.filter((documento) => documento.entrega?.estado === estado).length;
        const partes = [idioma.texto("documentos.resumen_entregadas", {entregados, obligatorios})];
        if (contar("pendiente")) {
            partes.push(idioma.texto("documentos.resumen_por_revisar", {n: contar("pendiente")}));
        }
        if (contar("corregir")) {
            partes.push(idioma.texto("documentos.resumen_a_corregir", {n: contar("corregir")}));
        }
        return this.parrafo(partes.join(" · "), "resumen-inscripcion");
    }

    // Leyenda con los iconos que puede usar este usuario.
    crearLeyendaIconos(datos) {
        const leyenda = document.createElement("div");
        leyenda.className = "leyenda-iconos";
        this.accionesVisibles(datos).forEach((accion) => {
            const elemento = document.createElement("span");
            elemento.append(this.icono(accion.icono), " " + accion.texto);
            leyenda.appendChild(elemento);
        });
        return leyenda;
    }

    // Columnas de iconos de esta ventana: las mismas en todas las filas para que queden alineadas.
    accionesVisibles(datos) {
        return [
            {clave: "plantilla", icono: "descargar"},
            {clave: "ver", icono: "ver"},
            ...(datos.puede_subir ? [{clave: "subir", icono: "subir"}] : []),
            ...(datos.puede_revisar ? [
                {clave: "correcto", icono: "correcto"},
                {clave: "corregir", icono: "corregir"}
            ] : [])
        ].map((accion) => ({...accion, texto: idioma.texto("documentos.leyenda_" + accion.clave)}));
    }

    crearTablaInscripcion(educando, datos, recargar, alCambiarPermisos = null) {
        if (datos.documentos.length === 0) {
            return this.parrafo(idioma.texto("documentos.sin_documentos"), "sin-datos");
        }
        const acciones = this.accionesVisibles(datos);
        const lista = document.createElement("div");
        lista.className = "lista-inscripcion";
        // E-61: «Hacer foto» añade una columna a la de subir.
        const conFoto = IngeriarFoto.disponible && acciones.some((accion) => accion.clave === "subir");
        lista.style.setProperty("--iconos-inscripcion", String(acciones.length + (conFoto ? 1 : 0)));
        datos.documentos.forEach((documento) => {
            const fila = document.createElement("article");
            fila.className = "fila-inscripcion vista-superficie";

            const nombre = document.createElement("div");
            nombre.className = "nombre-inscripcion";
            const titulo = document.createElement("strong");
            titulo.textContent = documento.nombre;
            nombre.appendChild(titulo);
            if (!documento.obligatorio) {
                nombre.appendChild(this.parrafo(idioma.texto("documentos.opcional"), "detalle-inscripcion"));
            }

            // Cada columna de iconos tiene siempre su hueco, aunque la acción no aplique.
            const iconos = document.createElement("div");
            iconos.className = "iconos-inscripcion";
            const entrega = documento.entrega;
            // E-20: si el documento recoge permisos, «correcto» abre debajo un panel para
            // anotar lo que ha marcado la familia.
            const panel = datos.puede_revisar && entrega && documento.permisos?.length
                ? this.crearPanelPermisos(documento, () => {
                    recargar();
                    if (alCambiarPermisos) {
                        alCambiarPermisos();
                    }
                })
                : null;
            acciones.forEach((accion) => {
                let elemento = null;
                if (accion.clave === "plantilla" && documento.tiene_plantilla) {
                    elemento = this.enlaceIcono("descargar", idioma.texto("documentos.descargar_blanco", {nombre: documento.nombre}),
                        "api/documentos.php?accion=plantilla&codigo=" + encodeURIComponent(documento.codigo));
                } else if (accion.clave === "ver" && entrega) {
                    elemento = this.enlaceIcono("ver", idioma.texto("documentos.ver_entregado", {nombre: documento.nombre}),
                        "api/documentos.php?accion=ver&id=" + entrega.id);
                    elemento.target = "_blank";
                    elemento.rel = "noopener";
                } else if (accion.clave === "subir") {
                    elemento = this.crearBotonSubir(educando, documento, recargar);
                } else if (accion.clave === "correcto" && entrega) {
                    elemento = this.crearBotonRevisar(documento, "revisado", recargar, panel);
                } else if (accion.clave === "corregir" && entrega) {
                    elemento = this.crearBotonRevisar(documento, "corregir", recargar);
                }
                if (elemento === null) {
                    elemento = document.createElement("span");
                    elemento.className = "hueco-icono";
                }
                iconos.appendChild(elemento);
            });
            fila.append(this.miniaturaFicha(documento), nombre, this.crearEstado(entrega), iconos);
            lista.appendChild(fila);
            if (panel) {
                lista.appendChild(panel);
            }
        });
        return lista;
    }

    // E-101: miniatura de un documento, que lo abre. Sin vista previa (ficha sanitaria, Word…), un
    // icono; sin entregar (url nula), un hueco, para que las filas queden alineadas.
    crearMiniatura(nombre, url, vista = null) {
        const miniatura = document.createElement(url ? "a" : "span");
        miniatura.className = "miniatura-documento";
        if (!url) {
            return miniatura;
        }
        miniatura.href = url;
        miniatura.target = "_blank";
        miniatura.rel = "noopener";
        miniatura.title = idioma.texto("documentos.ver_entregado", {nombre});
        miniatura.setAttribute("aria-label", miniatura.title);
        // El icono está siempre debajo: se ve mientras carga la imagen y si no se puede cargar.
        miniatura.appendChild(this.icono("documentacion"));
        if (vista) {
            const imagen = document.createElement("span");
            imagen.setAttribute("aria-hidden", "true");
            miniatura.appendChild(imagen);
            this.utilidades.encolarMiniatura(vista, imagen, "", "");
        }
        return miniatura;
    }

    miniaturaFicha(documento) {
        const url = documento.entrega && "api/documentos.php?accion=ver&id=" + documento.entrega.id;
        return this.crearMiniatura(documento.nombre, url, documento.entrega?.vista ? url + "&vista=1" : null);
    }

    // E-101: documentos de las actividades de un educando, una lista por ronda. Igual en Documentación
    // y en la ventana de Educandos. «recargar» vuelve a pintar tras revisar.
    crearListasActividades(actividades, educando, revisable, recargar) {
        if (!actividades.length) {
            return [this.crearLista(idioma.texto("tabla.actividades", {n: 0}), [], "tabla.sin_actividades")];
        }
        const rondas = new Map();
        actividades.forEach((documento) => {
            rondas.set(documento.ronda, [...(rondas.get(documento.ronda) || []), documento]);
        });
        return Array.from(rondas, ([ronda, suyas]) => this.crearLista(
            idioma.texto("documentacion.actividades_ronda", {ronda, n: suyas.length}),
            suyas.map((documento) => this.archivoActividad(documento, educando, revisable, recargar))
        ));
    }

    archivoActividad(documento, educando, revisable, recargar) {
        const ausencia = documento.tipo === "ausencia";
        const estado = document.createElement("div");
        estado.className = "estado-inscripcion";
        const etiqueta = document.createElement("span");
        etiqueta.className = "etiqueta-estado estado-" + documento.estado;
        etiqueta.textContent = idioma.textoOpcional("documentos.estado_" + documento.estado, documento.estado);
        estado.append(etiqueta, this.parrafo(idioma.texto(ausencia ? "asistencia.ausencia" : "asistencia.circular") + " · " +
            idioma.fecha(documento.fecha_inicio.substring(0, 10)), "detalle-inscripcion"));
        if (documento.estado === "corregir" && documento.observaciones) {
            estado.appendChild(this.parrafo(documento.observaciones, "detalle-inscripcion"));
        }
        // La circular solo se abre y se revisa si el educando asiste (igual que en el servidor).
        const disponible = ausencia || documento.asiste;
        const crearBoton = (nuevo) => this.crearBotonRevision(nuevo, {
            nombre: documento.evento,
            estadoActual: documento.estado,
            observacionesActuales: documento.observaciones,
            enviar: (elegido, observaciones) => this.datosAsistencia.revisar(ausencia ? "revisar_ausencia" : "revisar_circular",
                documento.evento_id, educando.id, elegido, observaciones).then(recargar)
        });
        const tipo = ausencia ? "ausencia" : "entrega";
        const direccion = (cual) => "api/archivo.php?tipo=" + cual + "&evento=" + documento.evento_id + "&educando=" + educando.id;
        const url = disponible ? direccion(tipo) : null;
        return {
            nombre: documento.evento,
            miniatura: this.crearMiniatura(documento.evento, url,
                documento.vista ? direccion(ausencia ? "preview_ausencia" : "preview") : null),
            estado,
            url,
            descarga: "",
            revision: revisable && disponible ? [crearBoton("revisado"), crearBoton("corregir")] : [],
            panel: null
        };
    }

    crearLista(titulo, archivos, vacia) {
        // <div>: «section» lleva el relleno de las vistas.
        const bloque = document.createElement("div");
        bloque.className = "lista-documentacion";
        const encabezado = document.createElement("h3");
        encabezado.textContent = titulo;
        bloque.appendChild(encabezado);
        if (!archivos.length) {
            bloque.appendChild(this.parrafo(idioma.texto(vacia), "sin-datos"));
        }
        archivos.forEach((archivo) => {
            const fila = document.createElement("article");
            fila.className = "fila-documentacion vista-superficie";
            const nombre = document.createElement("strong");
            nombre.textContent = archivo.nombre;
            const iconosFila = document.createElement("div");
            iconosFila.className = "iconos-inscripcion";
            if (archivo.url) {
                const ver = this.enlaceIcono("ver", idioma.texto("asistencia.ver_documento", {documento: archivo.nombre}), archivo.url);
                ver.target = "_blank";
                ver.rel = "noopener";
                const descargar = this.enlaceIcono("descargar",
                    idioma.texto("asistencia.descargar_documento", {documento: archivo.nombre}), archivo.url + archivo.descarga);
                descargar.download = "";
                iconosFila.append(ver, descargar, ...archivo.revision);
            }
            fila.append(archivo.miniatura, nombre, archivo.estado, iconosFila);
            bloque.appendChild(fila);
            if (archivo.panel) {
                bloque.appendChild(archivo.panel);
            }
        });
        return bloque;
    }

    crearEstado(entrega) {
        const estado = document.createElement("div");
        estado.className = "estado-inscripcion";
        const etiqueta = document.createElement("span");
        const clave = entrega ? entrega.estado : "falta";
        etiqueta.className = "etiqueta-estado estado-" + clave;
        etiqueta.textContent = entrega
            ? idioma.textoOpcional("documentos.estado_" + entrega.estado, entrega.estado)
            : idioma.texto("documentos.sin_entregar");
        estado.appendChild(etiqueta);
        if (entrega) {
            const detalles = {
                pendiente: idioma.texto("documentos.entregado_el", {fecha: this.formatearFecha(entrega.fecha_subida)}),
                revisado: idioma.texto("documentos.revisado_por", {
                    revisor: entrega.revisado_por || idioma.texto("documentos.un_monitor"),
                    fecha: this.formatearFecha(entrega.revisado_en)
                }),
                corregir: entrega.observaciones || ""
            };
            estado.appendChild(this.parrafo(detalles[entrega.estado] || "", "detalle-inscripcion"));
        }
        return estado;
    }

    // Iconos dibujados en SVG (iguales en todos los navegadores, sin archivos externos).
    icono(nombre) {
        const trazos = {
            descargar: ["M12 4v11", "M7 10l5 5 5-5", "M5 20h14"],
            ver: ["M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z", "M12 9.2a2.8 2.8 0 1 0 0 5.6 2.8 2.8 0 1 0 0-5.6z"],
            subir: ["M12 20V9", "M7 14l5-5 5 5", "M5 4h14"],
            camara: ["M4 8h3l2-3h6l2 3h3v11H4z", "M12 10a3.2 3.2 0 1 0 0 6.4 3.2 3.2 0 1 0 0-6.4z"],
            correcto: ["M5 12.5l4.5 4.5L19 7.5"],
            corregir: ["M4 20h4L19 9l-4-4L4 16v4z", "M13.5 6.5l4 4"],
            documentacion: ["M6 3h8l4 4v14H6z", "M14 3v4h4", "M9 12h6", "M9 16h6"]
        };
        const espacio = "http://www.w3.org/2000/svg";
        const svg = document.createElementNS(espacio, "svg");
        svg.setAttribute("viewBox", "0 0 24 24");
        svg.setAttribute("aria-hidden", "true");
        svg.classList.add("icono");
        (trazos[nombre] || []).forEach((trazo) => {
            const camino = document.createElementNS(espacio, "path");
            camino.setAttribute("d", trazo);
            svg.appendChild(camino);
        });
        return svg;
    }

    enlaceIcono(icono, texto, url) {
        const enlace = document.createElement("a");
        enlace.className = "boton-icono icono-" + icono;
        enlace.href = url;
        enlace.title = texto;
        enlace.setAttribute("aria-label", texto);
        enlace.appendChild(this.icono(icono));
        return enlace;
    }

    parrafo(texto, clase) {
        const parrafo = document.createElement("p");
        parrafo.className = clase;
        parrafo.textContent = texto;
        return parrafo;
    }

    // Botón de subida: abre el selector de archivos y entrega en cuanto se elige uno.
    crearBotonSubir(educando, documento, recargar) {
        return this.crearBotonSubirArchivo(
            idioma.texto(documento.entrega ? "documentos.sustituir" : "documentos.subir", {nombre: documento.nombre}),
            (archivo) => {
                return this.datos.subir(educando.id, documento.codigo, archivo).then(recargar);
            }
        );
    }

    // Icono de subir con su selector de archivo. enviar(archivo) devuelve una promesa; si
    // falla, se avisa y el icono vuelve a su estado. Lo usan las fichas y, desde E-21, los
    // documentos de los eventos. Con «desactivado» (el motivo) no se puede usar.
    // E-61: en móviles y tabletas lleva al lado el icono de hacer una foto.
    crearBotonSubirArchivo(texto, enviar, desactivado = null) {
        const grupo = document.createElement("span");
        grupo.className = "grupo-subir";
        const crear = (icono, archivo, rotulo, preparar) => {
            const etiqueta = document.createElement("label");
            etiqueta.className = "boton-icono icono-subir boton-archivo" + (desactivado ? " desactivado" : "");
            etiqueta.title = desactivado || rotulo;
            etiqueta.appendChild(this.icono(icono));
            archivo.disabled = Boolean(desactivado);
            archivo.setAttribute("aria-label", desactivado
                ? idioma.texto("documentos.subir_desactivado", {texto: rotulo, motivo: desactivado})
                : rotulo);
            archivo.onchange = () => {
                if (!archivo.files[0]) {
                    return;
                }
                // Los dos iconos quedan bloqueados mientras se envía.
                const iconos = grupo.querySelectorAll(".boton-archivo");
                iconos.forEach((otro) => otro.classList.add("cargando"));
                preparar(archivo.files[0]).then(enviar).catch((error) => {
                    alert(error.message);
                    iconos.forEach((otro) => otro.classList.remove("cargando"));
                    archivo.value = "";
                });
            };
            etiqueta.appendChild(archivo);
            grupo.appendChild(etiqueta);
        };
        const archivo = document.createElement("input");
        archivo.type = "file";
        // E-19: con los tipos de imagen (no solo las extensiones), el móvil ofrece también la
        // cámara en el selector. Sin «capture», que abriría solo la cámara y no dejaría elegir un PDF.
        archivo.accept = "image/jpeg,image/png,.pdf,.jpg,.jpeg,.png,.docx";
        crear("subir", archivo, texto, (elegido) => Promise.resolve(elegido));
        if (IngeriarFoto.disponible && !desactivado) {
            crear("camara", IngeriarFoto.crearEntrada(), idioma.texto("comun.hacer_foto_de", {texto}),
                (foto) => IngeriarFoto.preparar(foto));
        }
        return grupo;
    }

    // E-21: celda de un documento de un evento (circular de participación o autorización de
    // ausencia), igual en la vista de asistencia del monitor y en la ventana del tutor: el
    // estado (se exporta), lo que hay que corregir y una fila de iconos que no se exporta.
    // En «iconos», null deja un hueco: así los iconos quedan alineados en todas las filas.
    // Sin iconos (por ejemplo, si el educando no asiste) solo se ve el estado.
    pintarDocumentoEvento(celda, {estado = null, observaciones = null, iconos = []}) {
        celda.replaceChildren();
        celda.className = "celda-documento-evento";
        const texto = document.createElement("span");
        texto.className = "estado-documento-evento" + (estado ? " circular-" + estado : "");
        texto.textContent = estado ? idioma.textoOpcional("documentos.evento_" + estado, "—") : "—";
        celda.appendChild(texto);
        if (estado === "corregir" && observaciones) {
            const detalle = document.createElement("small");
            detalle.className = "observaciones-circular";
            detalle.textContent = observaciones;
            // El espacio separa estado y observaciones al exportar (en pantalla, dos líneas).
            celda.append(" ", detalle);
        }
        if (iconos.length) {
            const fila = document.createElement("span");
            fila.className = "iconos-documento-evento no-exportar";
            iconos.forEach((icono) => {
                if (icono) {
                    fila.appendChild(icono);
                } else {
                    const hueco = document.createElement("span");
                    hueco.className = "hueco-icono";
                    fila.appendChild(hueco);
                }
            });
            celda.appendChild(fila);
        }
    }

    // Revisión de una ficha de inscripción. Con «panel» (E-20), «correcto» lo abre en lugar de
    // enviar directamente: hay que indicar antes los permisos.
    crearBotonRevisar(documento, estado, recargar, panel = null) {
        return this.crearBotonRevision(estado, {
            nombre: documento.nombre,
            estadoActual: documento.entrega.estado,
            observacionesActuales: documento.entrega.observaciones,
            alPulsar: panel ? () => {
                panel.hidden = !panel.hidden;
                if (!panel.hidden) {
                    panel.querySelector("input")?.focus();
                }
            } : null,
            enviar: (estadoNuevo, observaciones) => {
                const datos = new FormData();
                datos.append("id", documento.entrega.id);
                datos.append("estado", estadoNuevo);
                datos.append("observaciones", observaciones);
                return this.datos.revisar(datos).then(recargar);
            }
        });
    }

    // Botón «correcto» o «pedir corrección», común a las fichas de inscripción y a las
    // circulares de los eventos (E-22); lo usará también la autorización de ausencia (E-21).
    // enviar(estado, observaciones) devuelve una promesa. alPulsar sustituye al envío directo
    // (E-20: abrir el panel de permisos). El icono del estado actual queda marcado.
    crearBotonRevision(estado, {nombre, estadoActual, observacionesActuales = "", enviar, alPulsar = null}) {
        const icono = estado === "revisado" ? "correcto" : "corregir";
        const texto = idioma.texto(estado === "revisado" ? "documentos.marcar_correcto" : "documentos.pedir_correccion", {nombre});
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton-icono icono-" + icono + (estadoActual === estado ? " marcado" : "");
        boton.title = texto;
        boton.setAttribute("aria-label", texto);
        boton.appendChild(this.icono(icono));
        boton.onclick = () => {
            if (alPulsar) {
                alPulsar();
                return;
            }
            let observaciones = "";
            if (estado === "corregir") {
                observaciones = prompt(idioma.texto("documentos.que_corregir", {nombre}), observacionesActuales || "") || "";
                if (observaciones.trim() === "") {
                    return;
                }
            }
            enviar(estado, observaciones).catch((error) => alert(error.message));
        };
        return boton;
    }

    // E-20: panel que se despliega debajo de un documento al marcarlo como correcto. Quien
    // revisa indica, permiso por permiso, lo que ha marcado la familia: un documento bien
    // rellenado puede decir que no. Sin valor previo no hay nada marcado y hay que elegir.
    crearPanelPermisos(documento, alGuardar) {
        const panel = document.createElement("form");
        panel.className = "panel-permisos vista-superficie";
        panel.hidden = true;
        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-panel-permisos";
        const ver = this.enlaceIcono("ver", idioma.texto("documentos.ver_entregado", {nombre: documento.nombre}),
            "api/documentos.php?accion=ver&id=" + documento.entrega.id);
        ver.target = "_blank";
        ver.rel = "noopener";
        cabecera.append(
            this.parrafo(idioma.texto("documentos.permisos_ayuda", {nombre: documento.nombre}), "detalle-inscripcion"),
            ver
        );
        panel.appendChild(cabecera);
        documento.permisos.forEach((permiso) => {
            const fila = document.createElement("fieldset");
            fila.className = "fila-permiso";
            const leyenda = document.createElement("legend");
            leyenda.textContent = permiso.nombre;
            fila.appendChild(leyenda);
            [["si", idioma.texto("comun.si"), true], ["no", idioma.texto("comun.no"), false]].forEach(([valor, texto, concedido]) => {
                const etiqueta = document.createElement("label");
                etiqueta.className = "opcion-permiso";
                const radio = document.createElement("input");
                radio.type = "radio";
                radio.name = "permiso-" + documento.codigo + "-" + permiso.codigo;
                radio.value = valor;
                radio.required = true;
                radio.checked = permiso.concedido === concedido;
                etiqueta.append(radio, " " + texto);
                fila.appendChild(etiqueta);
            });
            panel.appendChild(fila);
        });
        const botones = document.createElement("div");
        botones.className = "botones-panel-permisos";
        const guardar = document.createElement("button");
        guardar.type = "submit";
        guardar.className = "boton boton-crear";
        guardar.textContent = idioma.texto("documentos.guardar_correcto");
        const cancelar = document.createElement("button");
        cancelar.type = "button";
        cancelar.className = "boton boton-cancelar";
        cancelar.textContent = idioma.texto("comun.cancelar");
        cancelar.onclick = () => {
            panel.reset();
            panel.hidden = true;
        };
        botones.append(guardar, cancelar);
        panel.appendChild(botones);
        // Los radios son obligatorios: el navegador no deja enviar sin elegir en cada permiso.
        panel.onsubmit = (evento) => {
            evento.preventDefault();
            const datos = new FormData();
            datos.append("id", documento.entrega.id);
            datos.append("estado", "revisado");
            datos.append("observaciones", "");
            documento.permisos.forEach((permiso) => {
                const marcado = panel.querySelector(
                    "input[name=\"permiso-" + documento.codigo + "-" + permiso.codigo + "\"]:checked"
                );
                datos.append("permisos[" + permiso.codigo + "]", marcado.value);
            });
            guardar.disabled = true;
            this.datos.revisar(datos)
                .then(alGuardar)
                .catch((error) => {
                    guardar.disabled = false;
                    alert(error.message);
                });
        };
        return panel;
    }

    // Bloque de Configuración: documentos base y sus plantillas en blanco.
    crearBloquePlantillas() {
        const bloque = document.createElement("div");
        bloque.className = "caja-configuracion vista-superficie";
        const titulo = document.createElement("h3");
        titulo.className = "titulo-configuracion";
        titulo.textContent = idioma.texto("documentos.plantillas_titulo");
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("documentos.plantillas_ayuda");
        const contenido = document.createElement("div");
        contenido.textContent = idioma.texto("comun.cargando");
        bloque.append(titulo, ayuda, contenido);

        const cargar = () => this.utilidades.obtenerJson("api/documentos.php?accion=plantillas&todos=1")
            .then((documentos) => {
                // E-21: dos grupos. Los documentos nuevos son siempre fichas permanentes.
                contenido.replaceChildren();
                const grupo = (texto) => {
                    const subtitulo = document.createElement("h4");
                    subtitulo.className = "subtitulo-plantillas";
                    subtitulo.textContent = texto;
                    contenido.appendChild(subtitulo);
                };
                grupo(idioma.texto("documentos.fichas_permanentes"));
                documentos.filter((documento) => documento.tipo !== "actividad").forEach((documento) => {
                    contenido.appendChild(this.crearFilaPlantilla(documento));
                });
                contenido.appendChild(this.crearFilaPlantilla(null));
                grupo(idioma.texto("documentos.por_actividad"));
                documentos.filter((documento) => documento.tipo === "actividad").forEach((documento) => {
                    contenido.appendChild(this.crearFilaPlantilla(documento));
                });
            })
            .catch((error) => {
                contenido.textContent = error.message;
            });
        cargar();
        // E-18: un solo Guardar para el apartado; envía las filas que han cambiado (y la
        // nueva, si tiene código y nombre), una detrás de otra.
        bloque.appendChild(this.utilidades.crearAccionesGuardar(bloque, () => {
            const filas = Array.from(contenido.querySelectorAll(".fila-plantilla[data-modificada]"))
                .filter((fila) => fila.dataset.nueva !== "1" ||
                    (fila.elements.codigo.value.trim() && fila.elements.nombre.value.trim()));
            return filas.reduce((cadena, fila) => cadena.then(() => this.utilidades.enviarFormulario(
                "api/documentos.php?accion=guardar_plantilla", fila.datosPlantilla()
            )), Promise.resolve()).then(cargar);
        }));
        return bloque;
    }

    crearFilaPlantilla(documento) {
        const formulario = document.createElement("form");
        formulario.className = "fila-plantilla";
        const nuevo = documento === null;
        const campo = (tipo, nombre, valor, etiquetaTexto) => {
            const etiqueta = document.createElement("label");
            const control = document.createElement("input");
            control.type = tipo;
            control.name = nombre;
            if (tipo === "checkbox") {
                control.checked = Boolean(valor);
                etiqueta.append(control, " " + etiquetaTexto);
            } else {
                control.value = valor ?? "";
                control.placeholder = etiquetaTexto;
                control.setAttribute("aria-label", etiquetaTexto);
                etiqueta.appendChild(control);
            }
            return etiqueta;
        };
        // Todas las filas tienen las mismas cinco celdas (nombre, opciones, plantilla actual,
        // archivo nuevo y botón), aunque alguna quede vacía: así las columnas y los botones
        // de guardar quedan alineados entre filas.
        const celda = (clase) => {
            const elemento = document.createElement("div");
            elemento.className = "celda-plantilla " + clase;
            formulario.appendChild(elemento);
            return elemento;
        };
        const celdaNombre = celda("celda-plantilla-nombre");
        if (nuevo) {
            celdaNombre.appendChild(campo("text", "codigo", "", idioma.texto("documentos.codigo_ejemplo")));
        } else {
            const codigo = document.createElement("input");
            codigo.type = "hidden";
            codigo.name = "codigo";
            codigo.value = documento.codigo;
            celdaNombre.appendChild(codigo);
        }
        celdaNombre.appendChild(campo("text", "nombre", documento?.nombre, idioma.texto("documentos.nombre_visible")));
        const celdaOpciones = celda("celda-plantilla-opciones");
        // E-21: la circular de participación se reconoce por su código. Los documentos por
        // actividad no son obligatorios; la autorización de ausencia se puede desactivar.
        if (documento?.codigo === "participacion") {
            const nota = document.createElement("small");
            nota.textContent = idioma.texto("documentos.se_pide_con_circular");
            celdaOpciones.appendChild(nota);
        } else if (documento?.tipo === "actividad") {
            const nota = document.createElement("small");
            nota.textContent = idioma.texto("documentos.opcional_evento");
            celdaOpciones.append(campo("checkbox", "activo", documento.activo, idioma.texto("documentos.activo")), nota);
        } else {
            celdaOpciones.append(
                campo("checkbox", "obligatorio", documento?.obligatorio ?? true, idioma.texto("documentos.obligatorio")),
                campo("checkbox", "activo", documento?.activo ?? true, idioma.texto("documentos.activo"))
            );
        }
        const orden = document.createElement("input");
        orden.type = "hidden";
        orden.name = "orden";
        orden.value = documento?.orden ?? 100;
        formulario.appendChild(orden);

        const celdaActual = celda("celda-plantilla-actual");
        if (documento?.tiene_plantilla) {
            const actual = document.createElement("a");
            actual.className = "boton boton-descargar";
            actual.href = "api/documentos.php?accion=plantilla&codigo=" + encodeURIComponent(documento.codigo);
            actual.textContent = idioma.texto("documentos.plantilla_actual");
            celdaActual.appendChild(actual);
        } else if (!nuevo) {
            const falta = document.createElement("small");
            falta.className = "estado-documento estado-falta";
            falta.textContent = idioma.texto("documentos.sin_plantilla");
            celdaActual.appendChild(falta);
        }
        const archivo = campo("file", "plantilla", null, idioma.texto("documentos.nueva_plantilla"));
        archivo.querySelector("input").accept = ".pdf,.jpg,.jpeg,.png,.docx";
        celda("celda-plantilla-archivo").appendChild(archivo);

        if (nuevo) {
            formulario.dataset.nueva = "1";
        }
        // Se marca la fila al cambiar algo; el Guardar del apartado envía las marcadas.
        const marcar = () => {
            formulario.dataset.modificada = "1";
        };
        formulario.addEventListener("input", marcar);
        formulario.addEventListener("change", marcar);
        formulario.onsubmit = (envio) => envio.preventDefault();
        formulario.datosPlantilla = () => {
            const datos = new FormData(formulario);
            // Las casillas desmarcadas no se envían: se indica su valor explícitamente.
            if (formulario.elements.obligatorio) {
                datos.set("obligatorio", formulario.elements.obligatorio.checked ? "1" : "0");
            }
            if (formulario.elements.activo) {
                datos.set("activo", formulario.elements.activo.checked ? "1" : "0");
            }
            return datos;
        };
        return formulario;
    }

    // «12/03/2026» en castellano; el formato sigue al idioma (E-36).
    formatearFecha(fecha) {
        return fecha
            ? idioma.fecha(String(fecha).substring(0, 10), {day: "2-digit", month: "2-digit", year: "numeric"})
            : "";
    }
}
