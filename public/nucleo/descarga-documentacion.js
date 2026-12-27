// Ventana para descargar documentación de los educandos en un ZIP: la de un evento (E-88: circular,
// ficha de inscripción y ficha sanitaria, para llevarla a la actividad) y, desde la sección
// Documentación (E-89), las fichas de una sección o la carpeta de un educando. Usa la ventana de
// los formularios. El servidor comprueba el permiso, prepara el ZIP y lo deja en el registro.
class IngeriarDescargaDocumentacion {
    constructor({utilidades, formulario, datos}) {
        this.utilidades = utilidades;
        this.formulario = formulario;
        // Capa de datos de los documentos (IngeriarDatosDocumentos).
        this.datos = datos;
    }

    // secciones: [[código, nombre], …]; seccion: la propuesta (null = todas).
    abrirEvento(evento, {secciones, seccion, alTerminar}) {
        this.abrir({
            consulta: "zip&evento=" + encodeURIComponent(evento.id),
            documentos: ["circular", "inscripcion", "sanitaria"].map((clave) => ({
                clave,
                nombre: idioma.texto("zip_documentacion." + clave),
                marcado: true,
                motivo: clave === "circular" && !evento.circular ? idioma.texto("asistencia.sin_circular") : null
            })),
            secciones,
            seccion,
            conTodos: true,
            alTerminar
        });
    }

    // documentos: [{clave, nombre, marcado, motivo}], con «motivo» si no se puede elegir. Sin
    // documentos ni secciones (la carpeta de un educando) solo se pregunta la contraseña.
    abrir({consulta, documentos = [], secciones = [], seccion = null, conTodos = false, alTerminar}) {
        this.formulario.ultimoElementoActivo = document.activeElement;
        const paso = document.createElement("form");
        paso.className = "formulario vista-superficie vista-formulario descarga-documentacion";
        const elegidos = () => Array.from(paso.querySelectorAll("[name=documentos]:checked")).map((casilla) => casilla.value);

        if (documentos.length) {
            const grupo = this.grupo(idioma.texto("zip_documentacion.incluir"));
            documentos.forEach((documento) => {
                const casilla = this.casilla("documentos", documento.clave, documento.nombre, documento.marcado && !documento.motivo);
                if (documento.motivo) {
                    casilla.querySelector("input").disabled = true;
                    casilla.append(" (" + documento.motivo + ")");
                }
                grupo.appendChild(casilla);
            });
            grupo.addEventListener("change", () => {
                descargar.disabled = elegidos().length === 0;
            });
            paso.appendChild(grupo);
        }

        const selector = document.createElement("select");
        if (secciones.length) {
            const quien = this.grupo(idioma.texto("zip_documentacion.de_quien"));
            selector.name = "seccion";
            selector.setAttribute("aria-label", idioma.texto("asistencia.seccion"));
            if (secciones.length > 1) {
                selector.append(new Option(idioma.texto("zip_documentacion.todas_secciones"), ""));
            }
            secciones.forEach(([codigo, nombre]) => selector.append(new Option(nombre, codigo)));
            selector.value = seccion ?? (secciones.length > 1 ? "" : secciones[0][0]);
            quien.appendChild(selector);
            if (conTodos) {
                quien.appendChild(this.casilla("todos", "1", idioma.texto("zip_documentacion.todos"), false));
            }
            paso.appendChild(quien);
        }

        const campo = document.createElement("div");
        campo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.htmlFor = "zip-contrasena";
        etiqueta.textContent = idioma.texto("zip_documentacion.contrasena");
        // A la vista: se elige para este archivo y hay que poder apuntarla sin equivocarse.
        const contrasena = document.createElement("input");
        contrasena.id = "zip-contrasena";
        contrasena.type = "text";
        contrasena.autocomplete = "off";
        contrasena.spellcheck = false;
        contrasena.minLength = 8;
        contrasena.maxLength = 100;
        const ayuda = document.createElement("small");
        ayuda.id = "zip-contrasena-ayuda";
        ayuda.textContent = idioma.texto("zip_documentacion.contrasena_ayuda");
        contrasena.setAttribute("aria-describedby", ayuda.id);
        campo.append(etiqueta, contrasena, ayuda);

        const aviso = document.createElement("p");
        aviso.textContent = idioma.texto("zip_documentacion.cuidado");
        const descargar = this.boton(idioma.texto("zip_documentacion.descargar"), "boton-crear", "submit");
        const cancelar = this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", "button");
        cancelar.onclick = () => this.formulario.cerrar();
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        acciones.append(descargar, cancelar);
        paso.append(campo, aviso, acciones);

        descargar.disabled = documentos.length > 0 && elegidos().length === 0;
        paso.onsubmit = (suceso) => {
            suceso.preventDefault();
            descargar.disabled = true;
            descargar.textContent = idioma.texto("asistencia.preparando_zip");
            this.datos.descargarZip(consulta, {
                seccion: selector.value,
                documentos: elegidos().join(","),
                todos: paso.elements.todos?.checked ? "1" : "",
                contrasena: contrasena.value
            }).then((zip) => {
                this.guardar(zip);
                alTerminar(idioma.texto("zip_documentacion.hecho", {n: zip.educandos}) + " " + (zip.faltan
                    ? idioma.texto("zip_documentacion.hecho_faltan", {n: zip.faltan})
                    : idioma.texto("zip_documentacion.no_falta")));
                this.formulario.cerrar();
            }).catch((error) => alert(error.message)).finally(() => {
                descargar.disabled = false;
                descargar.textContent = idioma.texto("zip_documentacion.descargar");
            });
        };

        this.formulario.modal.classList.remove("modal-asistencia");
        this.formulario.contenedor.replaceChildren(
            this.utilidades.crearCabeceraModal(idioma.texto("zip_documentacion.titulo")), paso);
        this.formulario.contenedor.scrollTop = 0;
        this.formulario.modal.hidden = false;
        document.body.classList.add("modal-abierto");
        descargar.focus();
    }

    guardar({contenido, nombre}) {
        const enlace = document.createElement("a");
        enlace.href = URL.createObjectURL(contenido);
        enlace.download = nombre;
        document.body.appendChild(enlace);
        enlace.click();
        enlace.remove();
        // Se libera después: si se libera en el acto, algún navegador cancela la descarga.
        setTimeout(() => URL.revokeObjectURL(enlace.href), 60000);
    }

    grupo(titulo) {
        const grupo = document.createElement("fieldset");
        grupo.className = "grupo-alta-ficha";
        const leyenda = document.createElement("legend");
        leyenda.textContent = titulo;
        grupo.appendChild(leyenda);
        return grupo;
    }

    casilla(nombre, valor, texto, marcada) {
        const etiqueta = document.createElement("label");
        etiqueta.className = "casilla-alta-ficha";
        const casilla = document.createElement("input");
        casilla.type = "checkbox";
        casilla.name = nombre;
        casilla.value = valor;
        casilla.checked = marcada;
        etiqueta.append(casilla, texto);
        return etiqueta;
    }

    boton(texto, clase, tipo) {
        const boton = document.createElement("button");
        boton.type = tipo;
        boton.className = "boton " + clase;
        boton.textContent = texto;
        return boton;
    }
}
