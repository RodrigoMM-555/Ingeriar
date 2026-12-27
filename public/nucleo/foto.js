// E-61: botón «Hacer foto» junto a los de subir un archivo (facturas, circulares, autorizaciones
// de ausencia y fichas de inscripción; la galería no lo lleva). Solo sale en móviles y tabletas:
// en un ordenador «capture» no abre ninguna cámara, solo el selector de archivos de siempre.
class IngeriarFoto {
    static get disponible() {
        return window.matchMedia("(pointer:coarse)").matches;
    }

    // Campo de archivo que abre la cámara trasera. Con «image/jpeg» el iPhone entrega un JPEG en
    // lugar de su formato propio (HEIC), que el servidor no admite.
    static crearEntrada() {
        const entrada = document.createElement("input");
        entrada.type = "file";
        entrada.accept = "image/jpeg";
        entrada.setAttribute("capture", "environment");
        return entrada;
    }

    // Tamaño máximo de archivo de la configuración (lo pone configuracion.js), en bytes.
    static get maximo() {
        return Number(document.documentElement.dataset.tamanoMaximoMb || 10) * 1024 * 1024;
    }

    // Devuelve la foto lista para enviar. Si cabe en el máximo no se toca; si no, se reduce en el
    // propio móvil hasta que quepa. Si no se puede, va la original y el servidor avisa.
    static async preparar(foto) {
        if (foto.size <= IngeriarFoto.maximo) {
            return foto;
        }
        try {
            const imagen = await createImageBitmap(foto);
            const lienzo = document.createElement("canvas");
            for (const lado of [3000, 2200, 1600, 1100]) {
                const escala = Math.min(1, lado / Math.max(imagen.width, imagen.height));
                lienzo.width = Math.round(imagen.width * escala);
                lienzo.height = Math.round(imagen.height * escala);
                lienzo.getContext("2d").drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
                const reducida = await new Promise((resolver) => lienzo.toBlob(resolver, "image/jpeg", 0.85));
                if (reducida && reducida.size <= IngeriarFoto.maximo) {
                    imagen.close();
                    return new File([reducida], "foto.jpg", {type: "image/jpeg"});
                }
            }
            imagen.close();
        } catch (error) {
            // Navegador sin createImageBitmap o imagen que no se puede leer: va la original.
        }
        return foto;
    }
}
