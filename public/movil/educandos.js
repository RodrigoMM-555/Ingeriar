// E-48: pantallas de Educandos en la interfaz móvil: lista con buscador y botones de sección,
// y ficha de cada educando con avisos, permisos, tutores (Llamar y Correo) y documentación de
// inscripción. El tutor ve «Mis educandos»: el servidor solo le envía los suyos. Pide y
// calcula con la capa de datos (IngeriarDatosEducandos e IngeriarDatosDocumentos).
class IngeriarMovilEducandos {
    constructor({movil, utilidades, datosEducandos, datosDocumentos, documentos, abrirDocumentacionCompleta, formularioEducandos, altaFicha = null}) {
        this.movil = movil;
        this.utilidades = utilidades;
        this.datos = datosEducandos;
        this.datosDocumentos = datosDocumentos;
        // E-101: las miniaturas son las de la ventana de documentación (IngeriarDocumentos).
        this.documentos = documentos;
        // Abre la ventana de documentación de escritorio (pantalla completa en el móvil): la
        // revisión con permisos (E-20) y las circulares de las actividades.
        this.abrirDocumentacionCompleta = abrirDocumentacionCompleta;
        // E-58: {crear(), editar(educando)}: abre el formulario de educandos de siempre (codigo.js).
        this.formularioEducandos = formularioEducandos;
        // E-85: {puede(), abrir()}: alta con la ficha de inscripción (codigo.js).
        this.altaFicha = altaFicha;
        // Educandos que había al pulsar «Nuevo educando», para reconocer el que se crea.
        this.idsAntesDeCrear = null;
        this.seccion = null;
        this.texto = "";
        // El desplegable de bajas empieza cerrado y se recuerda al volver de una ficha.
        this.bajasAbiertas = false;
    }

    nombreCompleto(educando) {
        return educando.nombre + " " + educando.apellidos;
    }

    // E-58: solo decide si se ven los botones; el servidor comprueba el permiso al guardar.
    puedeGestionar() {
        return this.utilidades.puedeEnTabla("educandos", "escritura");
    }

    // ---------- Lista ----------

    pintarLista(zona) {
        if (this.puedeGestionar()) {
            const botones = this.movil.crear("div", "botones-nuevo-educando-movil");
            const anadir = (texto, abrir) => botones.appendChild(this.movil.boton(texto, "boton-crear", () => {
                this.idsAntesDeCrear = new Set(this.datos.educandos.map((educando) => String(educando.id)));
                abrir();
            }));
            if (this.altaFicha?.puede()) {
                anadir(idioma.texto("alta_ficha.boton"), () => this.altaFicha.abrir());
            }
            anadir(idioma.texto("formulario.nuevo_educandos"), () => this.formularioEducandos.crear());
            zona.appendChild(botones);
        }
        const cuerpo = this.movil.crear("div", "cuerpo-educandos-movil");
        zona.appendChild(cuerpo);
        this.movil.esqueleto(cuerpo);
        this.datos.cargar()
            .then((educandos) => {
                cuerpo.replaceChildren();
                this.mostrarCreado(educandos);
                this.pintarFiltros(cuerpo, IngeriarDatosEducandos.ordenar(educandos));
            })
            .catch((error) => {
                cuerpo.replaceChildren();
                this.movil.mensaje(cuerpo, error.message, "aviso-error");
            });
    }

    // Tras crear un educando se quitan el buscador y la sección, para que no quede escondido.
    mostrarCreado(educandos) {
        const antes = this.idsAntesDeCrear;
        this.idsAntesDeCrear = null;
        if (antes && educandos.some((educando) => !antes.has(String(educando.id)))) {
            this.seccion = null;
            this.texto = "";
        }
    }

    pintarFiltros(zona, educandos) {
        if (!educandos.length) {
            this.movil.mensaje(zona, idioma.texto("movil.sin_educandos"));
            return;
        }
        const lista = this.movil.crear("div", "lista-movil");
        const sinCoincidencias = this.movil.crear("p", "sin-datos", idioma.texto("tabla.sin_coincidencias"));
        const cuenta = this.movil.crear("p", "detalle-fila-movil cuenta-movil");
        cuenta.setAttribute("aria-live", "polite");
        // Como en la web: los dados de baja van aparte, en un desplegable cerrado al final.
        // El buscador y las secciones filtran las dos partes.
        const bajas = this.movil.crear("details", "bajas-movil");
        bajas.open = this.bajasAbiertas;
        bajas.addEventListener("toggle", () => {
            this.bajasAbiertas = bajas.open;
        });
        const resumenBajas = document.createElement("summary");
        const listaBajas = this.movil.crear("div", "lista-movil");
        bajas.append(resumenBajas, listaBajas);
        const filtrar = () => {
            const visibles = IngeriarDatosEducandos.filtrar(educandos, {seccion: this.seccion, texto: this.texto});
            const activos = visibles.filter((educando) => !educando.fecha_baja);
            const deBaja = visibles.filter((educando) => educando.fecha_baja);
            lista.replaceChildren(...activos.map((educando) => this.filaEducando(educando)));
            listaBajas.replaceChildren(...deBaja.map((educando) => this.filaEducando(educando)));
            resumenBajas.textContent = idioma.texto("tabla.educandos_baja_contador", {n: deBaja.length});
            bajas.hidden = deBaja.length === 0;
            // Si lo buscado solo está entre las bajas, se abre para que no parezca que no hay nada.
            if (!activos.length && deBaja.length) {
                bajas.open = true;
            }
            sinCoincidencias.hidden = visibles.length > 0;
            cuenta.textContent = idioma.texto("movil.educandos_visibles", {n: activos.length});
        };
        // Pocos educandos (un tutor): sin buscador ni secciones.
        if (educandos.length > 5) {
            const secciones = IngeriarDatosEducandos.secciones(educandos);
            if (!secciones.includes(this.seccion)) {
                this.seccion = null;
            }
            if (secciones.length > 1) {
                zona.appendChild(this.movil.opcionesSecciones(secciones, this.seccion, (codigo) => {
                    this.seccion = codigo;
                    filtrar();
                }));
            }
            const buscador = document.createElement("input");
            buscador.type = "search";
            buscador.className = "buscador-movil";
            buscador.value = this.texto;
            buscador.placeholder = idioma.texto("movil.buscar_educando");
            buscador.setAttribute("aria-label", idioma.texto("movil.buscar_educando"));
            buscador.addEventListener("input", () => {
                this.texto = buscador.value;
                filtrar();
            });
            zona.append(buscador, cuenta);
        }
        zona.append(lista, sinCoincidencias, bajas);
        filtrar();
    }

    // Fila con una franja y una etiqueta del color de su sección, para ver de un vistazo de
    // qué sección es cada uno; detrás, la edad (y si está de baja).
    filaEducando(educando) {
        const fila = this.movil.fila(this.nombreCompleto(educando), null, () => this.abrirFicha(educando.id),
            "fila-educando-movil" + (educando.fecha_baja ? " fila-baja-movil" : ""));
        fila.style.setProperty("--color-seccion", this.movil.colorSeccion(educando.seccion));
        const detalle = this.movil.crear("span", "detalle-fila-movil detalle-educando-movil");
        detalle.appendChild(this.movil.etiquetaSeccion(educando.seccion));
        const resto = [
            educando.edad !== null && educando.edad !== undefined ? idioma.texto("movil.edad", {n: educando.edad}) : null,
            educando.fecha_baja ? idioma.texto("movil.de_baja") : null
        ].filter(Boolean).join(" · ");
        if (resto) {
            detalle.appendChild(this.movil.crear("span", null, resto));
        }
        fila.querySelector(".textos-fila-movil").appendChild(detalle);
        return fila;
    }

    // ---------- Ficha ----------

    abrirFicha(id) {
        const educando = this.datos.buscar(id);
        this.movil.abrir({
            titulo: () => (this.datos.buscar(id) || educando)?.nombre || idioma.texto("movil.educandos"),
            // Se vuelve a pedir al pintar: al volver con Atrás se ve lo último.
            pintar: (zona) => this.datos.cargar()
                .then(() => {
                    const actual = this.datos.buscar(id);
                    if (!actual) {
                        this.movil.mensaje(zona, idioma.texto("movil.educando_no_encontrado"), "aviso-error");
                        return;
                    }
                    // Si se acaba de cambiar el nombre, también en la barra superior.
                    this.movil.actualizarTitulo();
                    this.pintarFicha(zona, actual);
                })
                .catch((error) => this.movil.mensaje(zona, error.message, "aviso-error"))
        });
    }

    pintarFicha(zona, educando) {
        const cabecera = this.movil.crear("div", "cabecera-ficha-movil");
        cabecera.style.setProperty("--color-seccion", this.movil.colorSeccion(educando.seccion));
        cabecera.append(
            this.movil.crear("h2", "nombre-evento-movil", this.nombreCompleto(educando)),
            this.movil.etiquetaSeccion(educando.seccion),
            this.movil.crear("p", "detalle-fila-movil", [
                educando.naz ? idioma.fecha(educando.naz) + (educando.edad !== null && educando.edad !== undefined
                    ? " (" + idioma.texto("movil.edad", {n: educando.edad}) + ")" : "") : null
            ].filter(Boolean).join(" · "))
        );
        zona.appendChild(cabecera);

        // E-58: el formulario incluye «Dar de baja» (E-39).
        if (this.puedeGestionar()) {
            const acciones = this.movil.crear("div", "acciones-evento-movil");
            const editar = this.movil.boton(idioma.texto("comun.editar"), "boton-editar",
                () => this.formularioEducandos.editar(educando));
            editar.setAttribute("aria-label", idioma.texto("formulario.editar_educandos"));
            acciones.appendChild(editar);
            zona.appendChild(acciones);
        }

        // Avisos: los que se saben ya y, cuando llegan los documentos, lo que falta.
        const avisos = this.movil.crear("div", "avisos-movil");
        avisos.setAttribute("aria-live", "polite");
        const pintarAvisos = (documentos) => {
            const lista = this.datos.avisos(educando, documentos);
            avisos.replaceChildren(...lista.map((aviso) => this.movil.crear("p", "aviso-movil",
                idioma.texto(aviso.clave, aviso.variables.fecha
                    ? {...aviso.variables, fecha: idioma.fecha(aviso.variables.fecha)} : aviso.variables))));
        };
        pintarAvisos(null);
        zona.appendChild(avisos);

        // Permisos (E-20)
        const permisos = this.datos.permisos(educando);
        if (permisos.length) {
            zona.appendChild(this.movil.titulo(idioma.texto("movil.permisos")));
            const lista = this.movil.crear("dl", "permisos-movil vista-superficie");
            permisos.forEach((permiso) => {
                const clave = permiso.valor === true ? "si" : permiso.valor === false ? "no" : "sin-datos";
                const valor = this.movil.crear("dd", "permiso-" + clave, idioma.texto({
                    si: "comun.si", no: "comun.no", "sin-datos": "tabla.permiso_sin_datos"
                }[clave]));
                lista.append(this.movil.crear("dt", null, permiso.nombre), valor);
            });
            zona.appendChild(lista);
        }

        // Tutores: solo llegan a quien ve a todos los educandos y la lista de usuarios.
        if (Array.isArray(educando.relacionados)) {
            zona.appendChild(this.movil.titulo(idioma.texto("movil.tutores")));
            if (!educando.relacionados.length) {
                this.movil.mensaje(zona, idioma.texto("tabla.ningun_usuario"));
            }
            educando.relacionados.forEach((tutor) => zona.appendChild(this.crearTutor(tutor)));
        }

        // Documentación de inscripción
        zona.appendChild(this.movil.titulo(idioma.texto("movil.documentacion")));
        const documentacion = this.movil.crear("div", "lista-movil");
        zona.appendChild(documentacion);
        const cargar = () => this.datosDocumentos.deEducando(educando.id)
            .then((datos) => {
                pintarAvisos(datos.documentos);
                this.pintarDocumentos(documentacion, educando, datos, cargar);
            })
            .catch((error) => {
                documentacion.replaceChildren();
                this.movil.mensaje(documentacion, error.message, "aviso-error");
            });
        this.movil.mensaje(documentacion, idioma.texto("movil.cargando"));
        cargar();

        if (this.abrirDocumentacionCompleta) {
            zona.appendChild(this.movil.boton(idioma.texto("movil.documentacion_completa"), "boton-cancelar boton-ancho-movil",
                () => this.abrirDocumentacionCompleta(educando, cargar)));
        }
    }

    crearTutor(tutor) {
        const tarjeta = this.movil.crear("article", "tarjeta-movil vista-superficie");
        const datos = this.movil.crear("span", "textos-fila-movil");
        datos.append(
            this.movil.crear("strong", null, tutor.nombre),
            this.movil.crear("span", "detalle-fila-movil", [
                tutor.relacion ? idioma.textoOpcional("relaciones." + tutor.relacion, tutor.relacion) : null,
                tutor.telefono,
                tutor.email
            ].filter(Boolean).join(" · "))
        );
        tarjeta.appendChild(datos);
        const botones = this.movil.crear("div", "botones-documento-movil");
        const enlace = (texto, url, aria) => {
            const a = this.movil.crear("a", "boton boton-crear", texto);
            a.href = url;
            a.setAttribute("aria-label", aria);
            return a;
        };
        if (tutor.telefono) {
            botones.appendChild(enlace(idioma.texto("movil.llamar"), "tel:" + String(tutor.telefono).replace(/[^\d+]/g, ""),
                idioma.texto("movil.llamar_a", {nombre: tutor.nombre})));
        }
        if (tutor.email) {
            botones.appendChild(enlace(idioma.texto("movil.correo"), "mailto:" + tutor.email,
                idioma.texto("movil.correo_a", {nombre: tutor.nombre})));
        }
        if (botones.childElementCount) {
            tarjeta.appendChild(botones);
        }
        return tarjeta;
    }

    // Un documento por tarjeta: nombre, estado y los botones que se pueden usar (plantilla en
    // blanco, ver el entregado, entregar o sustituir, y revisar). El servidor comprueba los
    // permisos de cada acción.
    pintarDocumentos(zona, educando, datos, recargar) {
        zona.replaceChildren();
        if (!datos.documentos.length) {
            this.movil.mensaje(zona, idioma.texto("documentos.sin_documentos"));
            return;
        }
        const {obligatorios, entregados} = IngeriarDatosDocumentos.resumen(datos.documentos);
        zona.appendChild(this.movil.crear("p", "detalle-fila-movil",
            idioma.texto("documentos.resumen_entregadas", {entregados, obligatorios})));
        datos.documentos.forEach((documento) => {
            const entrega = documento.entrega;
            const tarjeta = this.movil.crear("article", "tarjeta-movil vista-superficie");
            const cabecera = this.movil.crear("div", "cabecera-documento-movil");
            const textos = this.movil.crear("span", "textos-fila-movil");
            textos.appendChild(this.movil.crear("strong", null, documento.nombre));
            if (!documento.obligatorio) {
                textos.appendChild(this.movil.crear("span", "detalle-fila-movil", idioma.texto("documentos.opcional")));
            }
            const clave = entrega ? entrega.estado : "falta";
            cabecera.append(this.documentos.miniaturaFicha(documento), textos, this.movil.crear("span", "etiqueta-estado estado-" + clave, entrega
                ? idioma.textoOpcional("documentos.estado_" + entrega.estado, entrega.estado)
                : idioma.texto("documentos.sin_entregar")));
            tarjeta.appendChild(cabecera);
            if (entrega?.estado === "corregir" && entrega.observaciones) {
                tarjeta.appendChild(this.movil.crear("p", "observaciones-circular", entrega.observaciones));
            }

            const botones = this.movil.crear("div", "botones-documento-movil");
            if (documento.tiene_plantilla) {
                const plantilla = this.movil.crear("a", "boton boton-cancelar", idioma.texto("movil.plantilla"));
                plantilla.href = "api/documentos.php?accion=plantilla&codigo=" + encodeURIComponent(documento.codigo);
                plantilla.setAttribute("aria-label", idioma.texto("documentos.descargar_blanco", {nombre: documento.nombre}));
                botones.appendChild(plantilla);
            }
            if (entrega) {
                const ver = this.movil.crear("a", "boton boton-cancelar", idioma.texto("movil.ver"));
                ver.href = "api/documentos.php?accion=ver&id=" + encodeURIComponent(entrega.id);
                ver.target = "_blank";
                ver.rel = "noopener";
                ver.setAttribute("aria-label", idioma.texto("documentos.ver_entregado", {nombre: documento.nombre}));
                botones.appendChild(ver);
            }
            if (datos.puede_subir) {
                botones.appendChild(this.movil.agenda.crearSubida(
                    idioma.texto(entrega ? "movil.sustituir" : "movil.entregar"),
                    idioma.texto(entrega ? "documentos.sustituir" : "documentos.subir", {nombre: documento.nombre}),
                    true,
                    (archivo) => this.datosDocumentos.subir(educando.id, documento.codigo, archivo).then(recargar)
                ));
            }
            if (botones.childElementCount) {
                tarjeta.appendChild(botones);
            }
            if (datos.puede_revisar && entrega) {
                tarjeta.appendChild(this.crearRevision(educando, documento, recargar));
            }
            zona.appendChild(tarjeta);
        });
    }

    // Correcta y Corregir. Si el documento recoge permisos (E-20), «Correcta» abre la ventana
    // completa, donde se anota lo que ha marcado la familia.
    crearRevision(educando, documento, recargar) {
        const entrega = documento.entrega;
        const enviar = (estado, observaciones) => {
            const datos = new FormData();
            datos.append("id", entrega.id);
            datos.append("estado", estado);
            datos.append("observaciones", observaciones);
            return this.datosDocumentos.revisar(datos).then(recargar).catch((error) => alert(error.message));
        };
        const botones = this.movil.crear("div", "botones-documento-movil");
        const correcta = this.movil.boton(idioma.texto("movil.correcta"), "boton-crear", () => {
            if (documento.permisos?.length && this.abrirDocumentacionCompleta) {
                this.abrirDocumentacionCompleta(educando, recargar);
                return;
            }
            enviar("revisado", "");
        });
        correcta.setAttribute("aria-label", idioma.texto("documentos.marcar_correcto", {nombre: documento.nombre}));
        correcta.setAttribute("aria-pressed", String(entrega.estado === "revisado"));
        const corregir = this.movil.boton(idioma.texto("movil.corregir"), "boton-editar", () => {
            const texto = prompt(idioma.texto("documentos.que_corregir", {nombre: documento.nombre}), entrega.observaciones || "") || "";
            if (texto.trim() !== "") {
                enviar("corregir", texto);
            }
        });
        corregir.setAttribute("aria-label", idioma.texto("documentos.pedir_correccion", {nombre: documento.nombre}));
        corregir.setAttribute("aria-pressed", String(entrega.estado === "corregir"));
        botones.append(correcta, corregir);
        return botones;
    }
}
