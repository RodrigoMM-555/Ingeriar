// Cambio de la contraseña propia (E-52). Lo usan la pantalla obligatoria (contrasena.html,
// con la contraseña provisional) y «Mis preferencias» de Configuración.
//
// Solo pinta los campos y envía el cambio: el servidor (api/cuenta.php) vuelve a comprobarlo
// todo y toma el usuario de la sesión.
class IngeriarCambioContrasena {
    constructor({utilidades, prefijo = "cambio-contrasena"}) {
        this.utilidades = utilidades;
        // Prefijo de los id, para que las etiquetas apunten a su campo.
        this.prefijo = prefijo;
        this.campos = {};
    }

    // Añade al contenedor los tres campos y, debajo, la ayuda con la longitud mínima. La ayuda
    // va fuera de los campos para que los tres queden alineados en la misma fila.
    crearCampos(contenedor, longitudMinima) {
        const ayuda = document.createElement("p");
        ayuda.className = "ayuda-contrasena";
        ayuda.id = this.prefijo + "-ayuda";
        ayuda.textContent = idioma.texto("contrasena.ayuda", {n: longitudMinima});
        [
            ["actual", "contrasena.actual", "current-password"],
            ["nueva", "contrasena.nueva", "new-password"],
            ["repetida", "contrasena.repetir", "new-password"]
        ].forEach(([clave, texto, autocompletar]) => {
            const grupo = document.createElement("div");
            grupo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.textContent = idioma.texto(texto);
            const entrada = document.createElement("input");
            entrada.type = "password";
            entrada.id = this.prefijo + "-" + clave;
            entrada.name = clave;
            entrada.required = true;
            entrada.autocomplete = autocompletar;
            if (clave === "actual") {
                // El navegador rellena solo la contraseña guardada en este campo y eso lanza
                // «input» y «change»: no cuenta como cambio sin guardar en Configuración.
                grupo.dataset.sinCambios = "";
            } else {
                entrada.minLength = longitudMinima;
                entrada.setAttribute("aria-describedby", ayuda.id);
            }
            etiqueta.htmlFor = entrada.id;
            grupo.append(etiqueta, verContrasena.poner(entrada));
            this.campos[clave] = entrada;
            contenedor.appendChild(grupo);
        });
        contenedor.appendChild(ayuda);
    }

    // Envía el cambio. Las dos nuevas se comparan también aquí para avisar sin esperar al servidor.
    enviar() {
        verContrasena.ocultarTodas();
        const datos = Object.fromEntries(
            Object.entries(this.campos).map(([clave, entrada]) => [clave, entrada.value])
        );
        if (datos.nueva !== datos.repetida) {
            return Promise.reject(new Error(idioma.texto("contrasena.no_coinciden")));
        }
        return this.utilidades.enviarJson("api/cuenta.php?accion=cambiar_contrasena", datos)
            .then((respuesta) => {
                Object.values(this.campos).forEach((entrada) => {
                    entrada.value = "";
                });
                return respuesta;
            });
    }
}
