// E-87: corregir la asistencia de un educando cuando la familia avisa por otro medio (correo,
// teléfono), también fuera de plazo. Usa la ventana de los formularios, en el ordenador y en el
// móvil: la respuesta y, si el evento la pide y asiste, la circular que ha enviado la familia.
class IngeriarCorreccionAsistencia {
    constructor({utilidades, formulario, datos}) {
        this.utilidades = utilidades;
        this.formulario = formulario;
        this.datos = datos;
    }

    // alTerminar: vuelve a pintar la pantalla desde la que se ha abierto.
    abrir(evento, educando, alTerminar) {
        const nombre = educando.nombre + " " + educando.apellidos;
        this.formulario.ultimoElementoActivo = document.activeElement;
        const paso = document.createElement("form");
        paso.className = "formulario vista-superficie vista-formulario corregir-asistencia";
        const ayuda = document.createElement("p");
        ayuda.textContent = idioma.texto("asistencia.corregir_ayuda", {nombre, evento: evento.nombre});

        const respuestas = document.createElement("fieldset");
        respuestas.className = "fila-permiso";
        const leyenda = document.createElement("legend");
        leyenda.textContent = idioma.texto("asistencia.asistencia");
        respuestas.appendChild(leyenda);
        [["si", "comun.si"], ["no", "comun.no"], ["pendiente", "asistencia.sin_responder"]].forEach(([valor, clave]) => {
            const etiqueta = document.createElement("label");
            etiqueta.className = "opcion-permiso";
            const opcion = document.createElement("input");
            opcion.type = "radio";
            opcion.name = "respuesta";
            opcion.value = valor;
            opcion.checked = educando.asistencia === valor;
            etiqueta.append(opcion, idioma.texto(clave));
            respuestas.appendChild(etiqueta);
        });
        paso.append(ayuda, respuestas);

        let archivo = null;
        if (evento.circular) {
            const campo = document.createElement("div");
            campo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.htmlFor = "corregir-circular";
            etiqueta.textContent = idioma.texto(educando.circular_entregada
                ? "asistencia.corregir_sustituir" : "asistencia.corregir_circular");
            const entrada = document.createElement("input");
            entrada.id = "corregir-circular";
            entrada.type = "file";
            entrada.accept = ".pdf,.docx,image/jpeg,image/png";
            entrada.onchange = () => {
                archivo = entrada.files[0] || null;
                estado.textContent = "";
            };
            // El nombre de la foto hecha con la cámara, que el campo de archivo no enseña.
            const estado = document.createElement("small");
            estado.setAttribute("role", "status");
            campo.append(etiqueta, entrada, estado);
            if (IngeriarFoto.disponible) {
                const camara = IngeriarFoto.crearEntrada();
                camara.hidden = true;
                camara.onchange = () => {
                    if (camara.files[0]) {
                        archivo = camara.files[0];
                        entrada.value = "";
                        estado.textContent = idioma.texto("asistencia.foto_lista");
                    }
                };
                const foto = this.boton(idioma.texto("comun.hacer_foto"), "boton-cancelar");
                foto.onclick = () => camara.click();
                campo.append(foto, camara);
            }
            paso.appendChild(campo);
            // La circular solo es de quien asiste.
            const ajustar = () => {
                campo.hidden = paso.elements.respuesta.value !== "si";
            };
            respuestas.addEventListener("change", ajustar);
            ajustar();
        }

        const guardar = this.boton(idioma.texto("comun.guardar"), "boton-crear", "submit");
        const cancelar = this.boton(idioma.texto("comun.cancelar"), "boton-cancelar");
        cancelar.onclick = () => this.formulario.cerrar();
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        acciones.append(guardar, cancelar);
        paso.appendChild(acciones);

        paso.onsubmit = (suceso) => {
            suceso.preventDefault();
            guardar.disabled = true;
            const respuesta = paso.elements.respuesta.value;
            const circular = respuesta === "si" ? archivo : null;
            Promise.resolve(circular?.type.startsWith("image/") ? IngeriarFoto.preparar(circular) : circular)
                .then((preparada) => this.datos.corregir(evento.id, educando.id, respuesta, preparada))
                .then(() => this.formulario.cerrar())
                .then(() => alTerminar())
                .catch((error) => {
                    guardar.disabled = false;
                    alert(error.message);
                });
        };
        this.formulario.modal.classList.remove("modal-asistencia");
        this.formulario.contenedor.replaceChildren(
            this.utilidades.crearCabeceraModal(idioma.texto("asistencia.corregir_titulo")), paso);
        this.formulario.contenedor.scrollTop = 0;
        this.formulario.modal.hidden = false;
        document.body.classList.add("modal-abierto");
        paso.querySelector("input:checked")?.focus();
    }

    boton(texto, clase, tipo = "button") {
        const boton = document.createElement("button");
        boton.type = tipo;
        boton.className = "boton " + clase;
        boton.textContent = texto;
        return boton;
    }
}
