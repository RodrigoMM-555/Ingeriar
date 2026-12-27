// E-62: las tres pantallas de Reuniones. De momento solo muestran que están vacías; E-63 y los
// siguientes ponen el contenido. En el móvil se abren desde «Más», dentro de su armazón.
class IngeriarReuniones {
    // Claves de las entradas del menú, en su orden (las mismas que en superapi.php).
    static PANTALLAS = ["reunion", "puntos", "actas"];
    // Código del bloque del menú que manda el servidor a quien puede verlo.
    static GRUPO_MENU = "_reuniones";

    constructor({datos, contenedor}) {
        this.datos = datos;
        this.contenedor = contenedor;
    }

    cargar(pantalla) {
        return this.datos.cargar(pantalla).then(() => {
            const seccion = document.querySelector(this.contenedor);
            seccion.className = "vista vista-reuniones";
            const titulo = document.createElement("h2");
            titulo.textContent = idioma.texto("menu." + pantalla);
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = idioma.texto("reuniones.vacio_" + pantalla);
            seccion.replaceChildren(titulo, vacio);
        });
    }
}
