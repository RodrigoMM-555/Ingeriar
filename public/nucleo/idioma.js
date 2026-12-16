// Textos de la aplicación en varios idiomas (E-36).
//
// Cada idioma es un fichero JSON en public/idiomas/ (es.json, va.json, en.json) con las mismas
// claves, agrupadas por vista: {"comun": {"guardar": "Guardar"}} se pide con texto("comun.guardar").
// Añadir un idioma es añadir un fichero, sin tocar el código.
//
// - Variables: «Faltan {n} documentos» con texto("clave", {n: 3}).
// - Singular y plural: el valor es un objeto {"uno": "...", "otros": "..."}. Se elige con
//   Intl.PluralRules, que viene con el navegador y sabe la regla de cada idioma.
// - Si a un idioma le falta una clave, se usa el castellano; si tampoco está, se devuelve la
//   clave tal cual, para que se vea en pantalla qué falta.
// - Fechas, números e importes con Intl, según el campo «idioma.local» del fichero (es-ES…).
// - El HTML fijo se traduce con atributos: data-texto (contenido), data-texto-title,
//   data-texto-aria-label, data-texto-placeholder y data-texto-alt.
class IngeriarIdioma {
    constructor() {
        this.codigo = "es";
        this.textos = {};
        this.textosBase = {};
    }

    // Carga el castellano (base de respaldo) y, si es otro, el idioma pedido. Después pone
    // <html lang> y traduce el HTML fijo de la página.
    cargar(codigo = "es") {
        return this.leerFichero("es")
            .then((base) => {
                this.textosBase = base;
                return codigo === "es"
                    ? base
                    : this.leerFichero(codigo).catch(() => {
                        codigo = "es";
                        return base;
                    });
            })
            .then((textos) => {
                this.codigo = codigo;
                this.textos = textos;
                document.documentElement.lang = codigo;
                this.aplicar(document);
            });
    }

    // «no-cache»: el navegador pregunta al servidor si el fichero ha cambiado, así no se queda
    // con textos viejos después de una actualización.
    leerFichero(codigo) {
        return fetch("idiomas/" + encodeURIComponent(codigo) + ".json", {cache: "no-cache"})
            .then((respuesta) => {
                if (!respuesta.ok) {
                    throw new Error(codigo + ".json");
                }
                return respuesta.json();
            });
    }

    // Busca «grupo.subgrupo.clave» dentro del objeto de textos.
    buscar(textos, clave) {
        return clave.split(".").reduce(
            (valor, parte) => (valor !== null && typeof valor === "object" ? valor[parte] : undefined),
            textos
        );
    }

    texto(clave, variables = {}) {
        let valor = this.buscar(this.textos, clave) ?? this.buscar(this.textosBase, clave);
        if (valor !== null && typeof valor === "object" && "otros" in valor) {
            const regla = new Intl.PluralRules(this.local()).select(Number(variables.n));
            valor = regla === "one" && "uno" in valor ? valor.uno : valor.otros;
        }
        if (typeof valor !== "string") {
            return clave;
        }
        return valor.replace(/\{(\w+)\}/g, (marca, nombre) =>
            nombre in variables ? String(variables[nombre]) : marca);
    }

    // Para nombres que vienen de la base de datos (tablas, columnas): si hay traducción se usa;
    // si no (por ejemplo, una tabla creada desde el instalador), se usa «respaldo».
    textoOpcional(clave, respaldo) {
        const valor = this.buscar(this.textos, clave) ?? this.buscar(this.textosBase, clave);
        return valor === undefined ? respaldo : this.texto(clave);
    }

    // Código regional para Intl (es-ES, ca-ES-valencia, en-GB…), sacado del propio fichero.
    local() {
        return this.texto("idioma.local");
    }

    fecha(valor, opciones = {}) {
        return this.convertirFecha(valor).toLocaleDateString(this.local(), opciones);
    }

    fechaHora(valor, opciones = {}) {
        return this.convertirFecha(valor).toLocaleString(this.local(), opciones);
    }

    numero(valor, opciones = {}) {
        return new Intl.NumberFormat(this.local(), opciones).format(Number(valor));
    }

    importe(valor) {
        return this.numero(valor, {style: "currency", currency: "EUR"});
    }

    // Acepta Date o las fechas de MySQL («2026-12-16» y «2026-12-16 18:30:00»). Una fecha
    // sin hora se lee a las 00:00 de la hora local: sola, el navegador la tomaría en UTC y
    // en algunas zonas horarias mostraría el día anterior.
    convertirFecha(valor) {
        if (valor instanceof Date) {
            return valor;
        }
        const texto = String(valor);
        return new Date(texto.length === 10 ? texto + "T00:00:00" : texto.replace(" ", "T"));
    }

    aplicar(raiz) {
        raiz.querySelectorAll("[data-texto]").forEach((elemento) => {
            elemento.textContent = this.texto(elemento.dataset.texto);
        });
        ["title", "aria-label", "placeholder", "alt"].forEach((atributo) => {
            raiz.querySelectorAll("[data-texto-" + atributo + "]").forEach((elemento) => {
                elemento.setAttribute(atributo, this.texto(elemento.getAttribute("data-texto-" + atributo)));
            });
        });
    }
}

const idioma = new IngeriarIdioma();
