// Álbum de fotos con contraseña (E-41, parte 2). Se llega desde la pantalla de acceso.
//   - Con una cuenta iniciada no hace falta la contraseña: se va a la aplicación.
//   - Con el álbum cerrado solo se avisa.
//   - Si no, se pide la contraseña y aceptar el aviso; dentro, la galería de escritorio en solo
//     lectura (el servidor no da «puede_editar» a una visita y no le deja hacer nada más).
// Si la visita se cierra (inactividad, contraseña nueva o álbum cerrado), utilidades vuelve a
// esta página con ?caducada=1.
const entradaAlbum = document.querySelector("#entrada-album");
const errorAlbum = document.querySelector("#error-album");

function mostrarErrorAlbum(fallo) {
    errorAlbum.textContent = fallo.message;
    errorAlbum.hidden = false;
}

// Formulario de entrada; con el álbum cerrado, solo el aviso.
function mostrarEntrada(abierto, contacto) {
    const aviso = document.querySelector("#aviso-album");
    const caducada = new URLSearchParams(window.location.search).has("caducada");
    aviso.textContent = !abierto ? idioma.texto("album.cerrado") : caducada ? idioma.texto("album.caducada") : "";
    aviso.hidden = aviso.textContent === "";
    document.querySelector("#campos-album").hidden = !abierto;
    // Cada línea del aviso es un párrafo (con textContent, nunca HTML).
    document.querySelector("#texto-aviso-album").replaceChildren(...[
        ...idioma.texto("album.aviso").split("\n"),
        ...(contacto ? [idioma.texto("album.contacto", {contacto})] : [])
    ].map((linea) => {
        const parrafo = document.createElement("p");
        parrafo.textContent = linea;
        return parrafo;
    }));
    entradaAlbum.hidden = false;
    if (abierto) {
        document.querySelector("#contrasena-album").focus();
    }
}

function mostrarGaleria() {
    entradaAlbum.hidden = true;
    document.querySelector("#cabecera-album").hidden = false;
    document.querySelector("#zona-album").hidden = false;
    // Sin los datos de eventos: la visita no ve el calendario.
    return new IngeriarGaleria({utilidades, contenedor: "#galeria-album"}).cargar();
}

document.querySelector("#formulario-album").addEventListener("submit", (evento) => {
    evento.preventDefault();
    errorAlbum.hidden = true;
    const contrasena = document.querySelector("#contrasena-album");
    utilidades.enviarJson("api/album.php?accion=entrar", {
        contrasena: contrasena.value,
        acepto: document.querySelector("#casilla-album").checked
    }).then((respuesta) => {
        if (respuesta.cuenta) {
            window.location.href = "index.html";
            return null;
        }
        // Sin «?caducada» en la dirección, por si se recarga la página.
        window.history.replaceState(null, "", "album.html");
        return mostrarGaleria();
    }).catch((fallo) => {
        contrasena.value = "";
        mostrarErrorAlbum(fallo);
    });
});

document.querySelector("#salir-album").addEventListener("click", () => {
    utilidades.enviarJson("api/album.php?accion=salir", {})
        .catch(() => {})
        .then(() => {
            window.location.href = "login.html";
        });
});

verContrasena.poner(document.querySelector("#contrasena-album"));
idioma.cargar().catch(() => {})
    .then(() => utilidades.obtenerJson("api/album.php?accion=estado"))
    .then((estado) => {
        if (estado.cuenta) {
            window.location.href = "index.html";
            return null;
        }
        return estado.dentro ? mostrarGaleria() : mostrarEntrada(estado.abierto, estado.contacto);
    })
    .catch((fallo) => {
        entradaAlbum.hidden = false;
        mostrarErrorAlbum(fallo);
    });
