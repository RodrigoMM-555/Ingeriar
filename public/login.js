// Antes de que nadie escriba: meter el campo en su marco le quitaría el foco.
verContrasena.poner(document.querySelector("#contrasena"));

// E-19: al llegar aquí (salida, sesión caducada) se borran los datos guardados sin conexión.
pwa.borrarDatos();

// E-36: textos de la pantalla de acceso. El aviso de sesión caducada espera a los textos.
idioma.cargar().catch(() => {}).then(() => {
    // Vuelta desde la aplicación tras cerrar la sesión por inactividad (E-18) o porque la
    // contraseña ha cambiado en otra sesión (E-52).
    const parametros = new URLSearchParams(window.location.search);
    const motivo = parametros.has("caducada") ? "login.sesion_caducada"
        : parametros.has("contrasena") ? "login.contrasena_cambiada" : null;
    if (motivo) {
        const aviso = document.querySelector("#error-login");
        aviso.textContent = idioma.texto(motivo);
        aviso.hidden = false;
    }
});

// E-41: el enlace al álbum de fotos solo sale si el álbum está abierto.
fetch("api/album.php?accion=estado")
    .then((respuesta) => respuesta.json())
    .then((estado) => {
        document.querySelector("#enlace-album").hidden = !estado.abierto;
    })
    .catch(() => {});

document.querySelector("#formulario-login").addEventListener("submit", (evento) => {
    evento.preventDefault();
    const formulario = new FormData(evento.currentTarget);
    const error = document.querySelector("#error-login");
    error.hidden = true;

    fetch("api/login.php", {
        method: "POST",
        // E-36: el error de acceso, en el idioma de la pantalla.
        headers: {"Content-Type": "application/json", "X-Ingeriar-Idioma": idioma.codigo},
        body: JSON.stringify({
            email: formulario.get("email"),
            contrasena: formulario.get("contrasena")
        })
    }).then((respuesta) => respuesta.text().then((texto) => {
        let datos;
        try {
            datos = JSON.parse(texto);
        } catch {
            throw new Error(
                texto.trim() || idioma.texto("login.respuesta_no_valida")
            );
        }
        if (!respuesta.ok || datos.error) {
            throw new Error(datos.error || idioma.texto("login.error"));
        }
        // E-52: con una contraseña provisional, primero hay que cambiarla.
        window.location.href = datos.contrasena_provisional ? "contrasena.html" : "index.html";
    })).catch((fallo) => {
        error.textContent = fallo.message;
        error.hidden = false;
    });
});
