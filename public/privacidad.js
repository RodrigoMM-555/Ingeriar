// Página de la política de privacidad (E-37). Se puede leer sin iniciar sesión. Si quien ha
// entrado no ha aceptado la versión actual, muestra la casilla y los botones para aceptarla o salir.
const errorPolitica = document.querySelector("#error-politica");

function mostrarErrorPolitica(fallo) {
    errorPolitica.textContent = fallo.message;
    errorPolitica.hidden = false;
}

function cargarPolitica() {
    return utilidades.obtenerJson("api/privacidad.php?accion=ver").then((datos) => {
        const politica = datos.politica;
        const aviso = document.querySelector("#aviso-politica");
        const formulario = document.querySelector("#aceptar-politica");
        const volver = document.querySelector("#volver-politica");
        if (politica) {
            document.querySelector("#version-politica").textContent = idioma.texto("privacidad.version", {
                version: politica.version,
                fecha: idioma.fecha(politica.fecha, {dateStyle: "long"})
            });
            utilidades.pintarPolitica(document.querySelector("#texto-politica"), politica.contenido);
            formulario.dataset.version = politica.version;
        }
        aviso.hidden = Boolean(politica) && !datos.pendiente;
        aviso.textContent = idioma.texto(politica ? "privacidad.pedir_aceptar" : "privacidad.sin_publicar");
        formulario.hidden = !datos.pendiente;
        document.querySelector("#casilla-politica").checked = false;
        volver.href = datos.sesion ? "index.html" : "login.html";
        volver.hidden = datos.pendiente;
    });
}

document.querySelector("#aceptar-politica").addEventListener("submit", (evento) => {
    evento.preventDefault();
    errorPolitica.hidden = true;
    utilidades.enviarJson("api/privacidad.php?accion=aceptar", {
        version: Number(evento.currentTarget.dataset.version)
    }).then(() => {
        window.location.href = "index.html";
    }).catch((fallo) => {
        // Puede haberse publicado otra versión mientras la leía: se muestra la nueva.
        mostrarErrorPolitica(fallo);
        cargarPolitica().catch(() => {});
    });
});

document.querySelector("#salir-politica").addEventListener("click", () => {
    fetch("api/logout.php").then(() => {
        window.location.href = "login.html";
    });
});

idioma.cargar().catch(() => {}).then(cargarPolitica).catch(mostrarErrorPolitica);
