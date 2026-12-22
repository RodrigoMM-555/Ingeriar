// Pantalla de cambio de contraseña (E-52). Se llega aquí al entrar con una contraseña
// provisional (la puso la administración): el servidor no deja hacer nada más hasta cambiarla.
// También se puede abrir a mano: entonces se ofrece «Volver» en lugar de «Salir».
const errorContrasena = document.querySelector("#error-contrasena");
const cambio = new IngeriarCambioContrasena({utilidades, prefijo: "pantalla-contrasena"});

function mostrarErrorContrasena(fallo) {
    errorContrasena.textContent = fallo.message;
    errorContrasena.hidden = false;
}

function cargarPantalla() {
    return utilidades.obtenerJson("api/cuenta.php?accion=estado").then((estado) => {
        document.querySelector("#explicacion-contrasena").textContent = [
            estado.provisional ? idioma.texto("contrasena.explicacion_provisional") : "",
            idioma.texto("contrasena.explicacion")
        ].filter(Boolean).join(" ");
        cambio.crearCampos(document.querySelector("#campos-contrasena"), estado.longitud_minima);
        document.querySelector("#salir-contrasena").hidden = !estado.provisional;
        document.querySelector("#volver-contrasena").hidden = estado.provisional;
    });
}

document.querySelector("#formulario-contrasena").addEventListener("submit", (evento) => {
    evento.preventDefault();
    errorContrasena.hidden = true;
    // Después, si falta aceptar la política de privacidad, index.html lleva a ella.
    cambio.enviar().then(() => {
        window.location.href = "index.html";
    }).catch(mostrarErrorContrasena);
});

document.querySelector("#salir-contrasena").addEventListener("click", () => {
    fetch("api/logout.php").then(() => {
        window.location.href = "login.html";
    });
});

idioma.cargar().catch(() => {}).then(cargarPantalla).catch(() => {
    // Sin sesión no hay nada que cambiar: a la pantalla de acceso.
    if (!utilidades.saliendo) {
        window.location.href = "login.html";
    }
});
