// E-72: los cursores de los demás sobre un cuadro de texto, con su nombre mientras se mueven. Un <textarea> no puede
// enseñar nada dentro: encima se pone una capa con el mismo texto, transparente, y las marcas.
class IngeriarCursores {
    static COLORES = 6;

    constructor(cuadro) {
        this.cuadro = cuadro;
        this.marco = document.createElement("div");
        this.marco.className = "marco-cursores";
        this.capa = document.createElement("div");
        this.capa.className = "capa-cursores";
        this.capa.setAttribute("aria-hidden", "true");
        this.marco.append(cuadro, this.capa);
        cuadro.addEventListener("scroll", () => this.colocar());
        new ResizeObserver(() => this.colocar()).observe(cuadro);
    }

    // La capa mide lo que el cuadro por dentro, sin la barra de desplazamiento.
    colocar() {
        const {cuadro, capa} = this;
        capa.style.width = cuadro.clientWidth + "px";
        capa.style.height = cuadro.clientHeight + "px";
        capa.scrollTop = cuadro.scrollTop;
    }

    // otros: identificador → {nombre, cursor: [inicio, fin], movido: cuándo}.
    pintar(texto, otros) {
        const marcas = [...otros].filter(([, otro]) => otro.cursor)
            .map(([id, {nombre, cursor, movido}]) => ({id, nombre, movido, sitio: Math.min(cursor[1], texto.length)}))
            .sort((a, b) => a.sitio - b.sitio);
        this.capa.hidden = !marcas.length;
        if (!marcas.length) {
            this.capa.replaceChildren();
            return;
        }
        const partes = [];
        let desde = 0;
        marcas.forEach(({id, nombre, movido, sitio}) => {
            const marca = document.createElement("span");
            marca.className = "cursor-ajeno cursor-ajeno-" + id % IngeriarCursores.COLORES;
            // El nombre tapa lo que tiene al lado: solo el de pila, y solo un momento.
            if (Date.now() - movido < 3000) {
                marca.dataset.nombre = nombre.split(" ")[0];
            }
            // En la primera línea no cabe encima: el nombre va debajo.
            marca.classList.toggle("cursor-arriba", !texto.slice(0, sitio).includes("\n"));
            partes.push(texto.slice(desde, sitio), marca);
            desde = sitio;
        });
        // Un carácter invisible al final, para que cuente un último salto de línea.
        this.capa.replaceChildren(...partes, texto.slice(desde) + "\u200b");
        this.colocar();
        this.capa.querySelectorAll(".cursor-ajeno").forEach((marca) =>
            marca.classList.toggle("cursor-derecha", marca.offsetLeft > this.capa.clientWidth - 90));
    }
}
