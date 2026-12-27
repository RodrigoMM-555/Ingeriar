// E-69: archivos y enlaces de un punto. Usa las piezas de nucleo/reuniones.js, así que sirve igual para
// el ordenador y para el móvil.
class IngeriarAdjuntosReunion {
    constructor(piezas) {
        this.piezas = piezas;
        this.datos = piezas.datos;
    }

    crearDePunto(punto) {
        if (!punto.adjuntos?.length) {
            return null;
        }
        const {piezas} = this;
        const bloque = piezas.crear("div", "respuestas-punto");
        bloque.appendChild(piezas.crear("h5", "nombre-apartado", idioma.texto("reuniones.adjuntos")));
        punto.adjuntos.forEach((adjunto) => {
            const fila = piezas.crear("div", "fila-tarea");
            const textos = piezas.crear("div", "textos-tarea");
            const enlace = piezas.crear("a", "", adjunto.nombre);
            enlace.href = adjunto.enlace || "api/reuniones.php?accion=adjunto&id=" + adjunto.id;
            enlace.target = "_blank";
            enlace.rel = "noopener noreferrer";
            // De un enlace se dice a qué página va, aunque tenga otro nombre.
            const sitio = adjunto.enlace && URL.canParse?.(adjunto.enlace) ? new URL(adjunto.enlace).hostname : null;
            textos.append(enlace, piezas.crear("span", "pie-punto", [sitio, adjunto.autor].filter(Boolean).join(" · ")));
            fila.appendChild(textos);
            if (punto.puede_adjuntar) {
                fila.appendChild(piezas.botonIcono("borrar", idioma.texto("reuniones.quitar_a", {nombre: adjunto.nombre}), () =>
                    piezas.confirmarYEnviar(idioma.texto("reuniones.confirmar_quitar_adjunto", {nombre: adjunto.nombre}),
                        "borrar_adjunto", {id: adjunto.id}, () => piezas.alCambiar())));
            }
            bloque.appendChild(fila);
        });
        return bloque;
    }

    abrirFormulario(punto) {
        const {piezas} = this;
        const formulario = piezas.abrirVentana(idioma.texto("reuniones.adjuntar"));
        const archivo = piezas.campo(formulario, idioma.texto("reuniones.archivo_formatos"),
            piezas.entrada("file", {accept: "application/pdf,image/jpeg,image/png,image/webp"}), "", true);
        if (IngeriarFoto.disponible) {
            archivo.after(this.crearCamara(archivo));
        }
        const enlace = piezas.campo(formulario, idioma.texto("reuniones.o_enlace"),
            piezas.entrada("url", {maxLength: 1000, placeholder: "https://"}), "", true);
        const nombre = piezas.campo(formulario, idioma.texto("reuniones.nombre_adjunto"),
            piezas.entrada("text", {maxLength: 200}), "", true);
        // Uno u otro: el que se rellena deja el otro sin poder tocarse.
        const alternar = () => {
            enlace.disabled = archivo.files.length > 0;
            archivo.disabled = enlace.value.trim() !== "";
        };
        archivo.onchange = alternar;
        enlace.oninput = alternar;
        piezas.alGuardar(formulario, () => {
            if (archivo.files[0]) {
                const datos = new FormData();
                datos.append("punto", punto.id);
                datos.append("nombre", nombre.value);
                datos.append("archivo", archivo.files[0]);
                return piezas.utilidades.enviarFormulario("api/reuniones.php?accion=subir_adjunto", datos);
            }
            return enlace.value.trim()
                ? this.datos.enviar("guardar_enlace", {punto: punto.id, nombre: nombre.value, enlace: enlace.value})
                : Promise.reject(new Error(idioma.texto("reuniones.falta_adjunto")));
        }, () => {
            piezas.cerrarVentana();
            return piezas.alCambiar();
        });
        archivo.focus();
    }

    // E-61: la foto se pone en el mismo campo, así se ve su nombre y se envía igual.
    crearCamara(archivo) {
        const camara = this.piezas.crear("label", "boton boton-cancelar boton-archivo boton-foto-factura");
        const entrada = IngeriarFoto.crearEntrada();
        entrada.onchange = () => {
            if (!entrada.files[0]) {
                return;
            }
            camara.classList.add("cargando");
            IngeriarFoto.preparar(entrada.files[0]).then((foto) => {
                const lista = new DataTransfer();
                lista.items.add(foto);
                archivo.disabled = false;
                archivo.files = lista.files;
                archivo.onchange();
            }).finally(() => {
                camara.classList.remove("cargando");
                entrada.value = "";
            });
        };
        camara.append(idioma.texto("comun.hacer_foto"), entrada);
        return camara;
    }
}
