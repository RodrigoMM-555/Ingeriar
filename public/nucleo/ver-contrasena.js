// E-83: el ojo de los campos de contraseña. Al pulsarlo se ve lo escrito y, al pulsarlo otra vez,
// vuelven los puntos. Siempre empieza oculta y se oculta al enviar.
class IngeriarVerContrasena {
    constructor() {
        document.addEventListener("submit", () => this.ocultarTodas(), true);
    }

    // Mete el campo en un marco con su botón y devuelve el marco. Si ya está en la página, se queda en
    // su sitio.
    poner(entrada) {
        const marco = document.createElement("span");
        marco.className = "campo-contrasena";
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton-ver-contrasena";
        entrada.replaceWith(marco);
        marco.append(entrada, boton);
        // Con el texto a la vista, el navegador no tiene que corregirlo ni ponerle mayúsculas.
        entrada.spellcheck = false;
        entrada.autocapitalize = "off";
        this.cambiar(marco, false);
        // Sin esto, el campo perdería el foco y en el móvil se cerraría el teclado.
        boton.addEventListener("pointerdown", (evento) => evento.preventDefault());
        boton.addEventListener("click", () => this.cambiar(marco, entrada.type === "password"));
        return marco;
    }

    cambiar(marco, ver) {
        const [entrada, boton] = marco.children;
        const {selectionStart, selectionEnd} = entrada;
        entrada.type = ver ? "text" : "password";
        // Al cambiar el tipo, algunos navegadores llevan el cursor al principio.
        if (document.activeElement === entrada) {
            entrada.setSelectionRange(selectionStart, selectionEnd);
        }
        iconos.ponerEn(boton, ver ? "ojo_tachado" : "ojo");
        const clave = ver ? "contrasena.ocultar" : "contrasena.mostrar";
        // En la pantalla de acceso los textos llegan después: los pone idioma.aplicar().
        boton.dataset.textoAriaLabel = clave;
        boton.dataset.textoTitle = clave;
        boton.setAttribute("aria-label", idioma.texto(clave));
        boton.title = idioma.texto(clave);
    }

    ocultarTodas() {
        document.querySelectorAll(".campo-contrasena").forEach((marco) => this.cambiar(marco, false));
    }
}

const verContrasena = new IngeriarVerContrasena();
