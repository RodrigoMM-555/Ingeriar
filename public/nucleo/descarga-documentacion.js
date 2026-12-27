// E-88: ventana para descargar en un ZIP la documentación de los educandos de un evento (circular,
// ficha de inscripción y ficha sanitaria) y llevarla a la actividad. Usa la ventana de los
// formularios. El servidor comprueba el permiso, prepara el ZIP y lo deja en el registro.
class IngeriarDescargaDocumentacion {
    static DOCUMENTOS = ["circular", "inscripcion", "sanitaria"];

    constructor({utilidades, formulario, datos}) {
        this.utilidades = utilidades;
        this.formulario = formulario;
        this.datos = datos;
    }

    // secciones: [[código, nombre], …]; seccion: la propuesta (null = todas); alTerminar recibe el resumen.
    abrir(evento, {secciones, seccion, alTerminar}) {
        this.formulario.ultimoElementoActivo = document.activeElement;
        const paso = document.createElement("form");
        paso.className = "formulario vista-superficie vista-formulario descarga-documentacion";

        const documentos = this.grupo(idioma.texto("zip_documentacion.incluir"));
        IngeriarDescargaDocumentacion.DOCUMENTOS.forEach((clave) => {
            const casilla = this.casilla("documentos", clave, idioma.texto("zip_documentacion." + clave), true);
            if (clave === "circular" && !evento.circular) {
                casilla.querySelector("input").checked = false;
                casilla.querySelector("input").disabled = true;
                casilla.append(" (" + idioma.texto("asistencia.sin_circular") + ")");
            }
            documentos.appendChild(casilla);
        });

        const quien = this.grupo(idioma.texto("zip_documentacion.de_quien"));
        const selector = document.createElement("select");
        selector.name = "seccion";
        selector.setAttribute("aria-label", idioma.texto("asistencia.seccion"));
        if (secciones.length > 1) {
            selector.append(new Option(idioma.texto("zip_documentacion.todas_secciones"), ""));
        }
        secciones.forEach(([codigo, nombre]) => selector.append(new Option(nombre, codigo)));
        selector.value = seccion ?? (secciones.length > 1 ? "" : secciones[0][0]);
        quien.append(selector, this.casilla("todos", "1", idioma.texto("zip_documentacion.todos"), false));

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
        paso.append(documentos, quien, campo, aviso, acciones);

        const elegidos = () => Array.from(paso.querySelectorAll("[name=documentos]:checked")).map((casilla) => casilla.value);
        documentos.addEventListener("change", () => {
            descargar.disabled = elegidos().length === 0;
        });
        paso.onsubmit = (suceso) => {
            suceso.preventDefault();
            descargar.disabled = true;
            descargar.textContent = idioma.texto("asistencia.preparando_zip");
            this.datos.descargarZip(evento.id, {
                seccion: selector.value,
                documentos: elegidos(),
                todos: paso.elements.todos.checked,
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
