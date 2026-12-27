// E-82: tema claro u oscuro. Va en <head>, antes de pintar nada, para que quien usa el oscuro no
// vea un destello blanco al abrir: se empieza con el último usado en este navegador y, al llegar
// la cuenta y la configuración, se pone el que toque (configuracion.js).
class IngeriarTema {
    static CLAVE = "tema";

    constructor() {
        this.valor = "claro";
        this.oscuroEnDispositivo = window.matchMedia("(prefers-color-scheme:dark)");
        // Si cambia mientras se está usando (de noche, por ejemplo), se nota al momento.
        this.oscuroEnDispositivo.addEventListener("change", () => this.pintar());
        try {
            this.valor = localStorage.getItem(IngeriarTema.CLAVE) || this.valor;
        } catch {
            // Sin almacenamiento: se empieza en claro.
        }
        this.pintar();
    }

    // valor: «claro», «oscuro» o «dispositivo» (el que tenga puesto el móvil o el ordenador).
    aplicar(valor) {
        this.valor = valor;
        try {
            localStorage.setItem(IngeriarTema.CLAVE, valor);
        } catch {
            // Sin almacenamiento: no se recuerda en este navegador.
        }
        this.pintar();
    }

    pintar() {
        const oscuro = this.valor === "oscuro" || (this.valor === "dispositivo" && this.oscuroEnDispositivo.matches);
        document.documentElement.dataset.modoOscuro = String(oscuro);
    }
}

const tema = new IngeriarTema();
