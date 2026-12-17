// Exportación de las vistas. Las tablas y el dashboard se exportan leyendo las tablas de la
// página (exportar). El calendario, las facturas, el inventario y las listas de material
// (E-26) no son tablas: cada vista prepara un «informe» con sus datos y lo exporta con
// IngeriarExportacion.exportarInforme. Un informe es:
//   {titulo, subtitulo, archivo,
//    secciones: [{titulo, vacio, tablas: [{titulo, columnas, filas, clases}]}],
//    datos: [{titulo, columnas, filas}]}
// «secciones» es lo que se imprime y va al HTML; «datos», lo que va al CSV y al JSON (si no
// está, se usan las tablas de las secciones). «clases» da una clase a cada columna del
// documento («numero» alinea a la derecha y «casilla» es la columna de marcar). Un informe
// puede traer además «html» y «estilos»: contenido ya preparado que va antes de las secciones
// (el calendario exporta así su rejilla).
// Las tablas iguales (mismas columnas) de un mismo documento se exportan con los mismos
// anchos de columna (normalizarTablas), para que se lean más cómodas.
class IngeriarExportacion {
    constructor({contenedor = "section"}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
    }

    exportar(formato) {
        switch (formato) {
            case "imprimir":
                this.imprimir();
                break;
            case "html":
                this.exportarHtml();
                break;
            case "json":
                this.exportarJson();
                break;
            case "csv":
                this.exportarCsv();
                break;
            default:
                throw new Error(idioma.texto("exportacion.elige_formato"));
        }
    }

    conectarControles(selector, boton) {
        boton.addEventListener("click", () => {
            try {
                this.exportar(selector.value);
            } catch (error) {
                alert(error.message);
            }
        });
    }

    // Las tablas se igualan solo mientras se imprime; después se quitan las filas de medida.
    imprimir() {
        IngeriarExportacion.normalizarTablas(this.contenedor);
        window.addEventListener("afterprint", () => this.contenedor.querySelectorAll(".fila-medida")
            .forEach((fila) => fila.remove()), {once: true});
        window.print();
    }

    exportarHtml() {
        const contenido = this.crearContenidoExportable();
        IngeriarExportacion.normalizarTablas(contenido);
        const documento = `<!doctype html>
            <html lang="${idioma.codigo}">
            <head>
                <meta charset="utf-8">
                <title>${idioma.texto("exportacion.titulo_informe")}</title>
                <style>${this.obtenerEstilos()}
                    main{
                        margin: 20px;
                        flex-direction: column;
                    }
                </style>
            </head>
            <body>
                <main class="informe-exportado">
                    ${contenido.innerHTML}
                </main>
            </body>
            </html>`;

        IngeriarExportacion.descargar(
            documento,
            "ingeriar-informe.html",
            "text/html;charset=utf-8"
        );
    }

    exportarJson() {
        const datos = {
            generado: new Date().toISOString(),
            tablas: this.obtenerTablas()
        };

        IngeriarExportacion.descargar(
            JSON.stringify(datos, null, 4),
            "ingeriar-datos.json",
            "application/json;charset=utf-8"
        );
    }

    exportarCsv() {
        const tablas = this.obtenerTablas();

        if (!tablas.length) {
            throw new Error(idioma.texto("exportacion.sin_tablas"));
        }

        const lineas = [];
        tablas.forEach((tabla, indice) => {
            if (indice > 0) {
                lineas.push("");
            }
            lineas.push(IngeriarExportacion.escaparCsv(tabla.titulo));
            lineas.push(tabla.columnas.map((columna) =>
                IngeriarExportacion.escaparCsv(columna)
            ).join(","));
            tabla.registros.forEach((registro) => {
                lineas.push(tabla.columnas.map((columna) =>
                    IngeriarExportacion.escaparCsv(registro[columna])
                ).join(","));
            });
        });

        IngeriarExportacion.descargar(
            "\ufeff" + lineas.join("\r\n"),
            "ingeriar-datos.csv",
            "text/csv;charset=utf-8"
        );
    }

    obtenerTablas() {
        return Array.from(this.contenedor.querySelectorAll("table"))
            // Una tabla plegada (p. ej. educandos de baja) no se exporta.
            .filter((tabla) => !tabla.closest("details:not([open])"))
            .map((tabla) => {
                const cabeceras = Array.from(
                    tabla.querySelectorAll("thead th")
                );
                // E-36: las columnas que no se exportan (los botones) llevan la clase
                // «no-exportar»; antes se buscaba el texto «Acciones», que cambia con el idioma.
                const indices = cabeceras
                    .map((cabecera, indice) => ({
                        nombre: cabecera.textContent
                            .replace("↕", "")
                            .trim(),
                        indice,
                        exportar: !cabecera.classList.contains("no-exportar")
                    }))
                    .filter((columna) => columna.exportar);
                // La fila desplegable de un usuario (E-24) no es un registro.
                const registros = Array.from(
                    tabla.querySelectorAll("tbody tr:not(.fila-detalle)")
                )
                    .filter((fila) =>
                        getComputedStyle(fila).display !== "none"
                    )
                    .map((fila) => {
                        const celdas = fila.querySelectorAll("td");
                        return Object.fromEntries(indices.map((columna) => [
                            columna.nombre,
                            celdas[columna.indice]?.textContent.trim() || ""
                        ]));
                    });

                return {
                    titulo: this.obtenerTituloTabla(tabla),
                    columnas: indices.map((columna) => columna.nombre),
                    registros
                };
            });
    }

    obtenerTituloTabla(tabla) {
        // E-27: las tablas de educandos ya no tienen caption; su nombre va en aria-label.
        return tabla.caption?.textContent || tabla.getAttribute("aria-label") ||
            this.contenedor.querySelector("h2")?.textContent || idioma.texto("exportacion.tabla");
    }

    crearContenidoExportable() {
        const copia = this.contenedor.cloneNode(true);
        copia.querySelectorAll(
            ".controles-exportacion, .filtros-tabla, .acciones, " +
            ".boton-crear, .boton-editar, .boton-borrar, .no-exportar"
        ).forEach((elemento) => elemento.remove());
        // Lo plegado no se exporta.
        copia.querySelectorAll("details:not([open])")
            .forEach((plegable) => plegable.remove());
        // Las filas desplegables cerradas (E-24) tampoco.
        copia.querySelectorAll("tr.fila-detalle[hidden]").forEach((fila) => fila.remove());
        copia.querySelectorAll("tbody tr").forEach((fila) => {
            // La copia no está en el documento: getComputedStyle no sirve aquí,
            // el filtro marca las filas ocultas con estilo en línea.
            if (fila.style.display === "none") {
                fila.remove();
            }
        });
        return copia;
    }

    obtenerEstilos() {
        return Array.from(document.styleSheets).flatMap((hoja) => {
            try {
                return Array.from(hoja.cssRules).map((regla) => regla.cssText);
            } catch (error) {
                return [];
            }
        }).join("\n");
    }

    // Da los mismos anchos de columna a las tablas que tienen las mismas columnas (por
    // ejemplo, una por ubicación o por ronda). El navegador calcula el ancho de cada columna con
    // su texto más largo y su palabra más larga; si cada tabla lleva, en dos filas invisibles,
    // las celdas con el texto y la palabra más largos de todo el grupo, todas acaban con los
    // mismos anchos sin partir palabras. Una tabla sola no se toca.
    static normalizarTablas(raiz) {
        const firma = (tabla) => Array.from(tabla.querySelectorAll("thead th"))
            .filter((cabecera) => !cabecera.matches(".no-exportar, .columna-acciones"))
            .map((cabecera) => cabecera.textContent.replace("↕", "").trim()).join("|");
        // Filas con una celda por columna: las desplegables y las ocultas por el filtro no cuentan.
        const filas = (tabla) => Array.from(tabla.querySelectorAll("tbody tr"))
            .filter((fila) => fila.style.display !== "none" &&
                Array.from(fila.cells).every((celda) => celda.colSpan === 1));
        const grupos = {};
        raiz.querySelectorAll("table").forEach((tabla) => {
            if (tabla.closest("details:not([open])") || !tabla.querySelector("thead th") || !filas(tabla).length) {
                return;
            }
            (grupos[firma(tabla)] ??= []).push(tabla);
        });
        Object.values(grupos).filter((tablas) => tablas.length > 1).forEach((tablas) => {
            const columnas = filas(tablas[0])[0].cells.length;
            const textoLargo = [];
            const palabraLarga = [];
            tablas.forEach((tabla) => filas(tabla).forEach((fila) => {
                Array.from(fila.cells).slice(0, columnas).forEach((celda, posicion) => {
                    const texto = celda.textContent.trim();
                    const palabra = Math.max(0, ...texto.split(/\s+/).map((parte) => parte.length));
                    if (!textoLargo[posicion] || texto.length > textoLargo[posicion].largo) {
                        textoLargo[posicion] = {celda, largo: texto.length};
                    }
                    if (!palabraLarga[posicion] || palabra > palabraLarga[posicion].largo) {
                        palabraLarga[posicion] = {celda, largo: palabra};
                    }
                });
            }));
            tablas.forEach((tabla) => [textoLargo, palabraLarga].forEach((elegidas) => {
                const fila = document.createElement("tr");
                fila.className = "fila-medida";
                fila.setAttribute("aria-hidden", "true");
                fila.style.visibility = "collapse";
                elegidas.forEach(({celda}) => fila.appendChild(celda.cloneNode(true)));
                (tabla.tBodies[0] || tabla).appendChild(fila);
            }));
        });
    }

    static escaparCsv(valor) {
        const texto = String(valor ?? "");
        return /[",\r\n]/.test(texto)
            ? `"${texto.replaceAll('"', '""')}"`
            : texto;
    }

    static descargar(contenido, nombre, tipo) {
        const enlace = document.createElement("a");
        const url = URL.createObjectURL(
            new Blob([contenido], {type: tipo})
        );
        enlace.href = url;
        enlace.download = nombre;
        enlace.click();
        URL.revokeObjectURL(url);
    }

    // ---------- E-26: informes hechos con datos ----------

    // Selector de formato y botón, como los de las tablas. «formatos» añade otros al final
    // (por ejemplo, el .ics del calendario): [[valor, texto], ...].
    static crearControles(alExportar, formatos = []) {
        const controles = document.createElement("div");
        controles.className = "controles-exportacion";
        const selector = document.createElement("select");
        selector.className = "selector-exportacion";
        selector.setAttribute("aria-label", idioma.texto("tabla.formato_exportacion"));
        [
            ["", idioma.texto("tabla.exportar_como")],
            ["imprimir", idioma.texto("exportacion.imprimir_pdf")],
            ["html", "HTML"],
            ["csv", "CSV"],
            ["json", "JSON"],
            ...formatos
        ].forEach(([valor, texto]) => {
            const opcion = document.createElement("option");
            opcion.value = valor;
            opcion.textContent = texto;
            selector.appendChild(opcion);
        });
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-exportar";
        boton.textContent = idioma.texto("tabla.exportar");
        boton.addEventListener("click", () => {
            if (!selector.value) {
                alert(idioma.texto("exportacion.elige_formato"));
                return;
            }
            try {
                alExportar(selector.value);
            } catch (error) {
                alert(error.message);
            }
        });
        controles.append(selector, boton);
        return controles;
    }

    static exportarInforme(formato, informe) {
        const archivo = informe.archivo || "ingeriar-informe";
        switch (formato) {
            case "imprimir":
                IngeriarExportacion.imprimirDocumento(IngeriarExportacion.documentoInforme(informe));
                break;
            case "html":
                IngeriarExportacion.descargar(IngeriarExportacion.documentoInforme(informe),
                    archivo + ".html", "text/html;charset=utf-8");
                break;
            case "csv":
                IngeriarExportacion.descargar(IngeriarExportacion.csvInforme(informe),
                    archivo + ".csv", "text/csv;charset=utf-8");
                break;
            case "json":
                IngeriarExportacion.descargar(JSON.stringify({
                    generado: new Date().toISOString(),
                    titulo: informe.titulo,
                    tablas: IngeriarExportacion.tablasDatos(informe).map((tabla) => ({
                        titulo: tabla.titulo,
                        columnas: tabla.columnas,
                        registros: tabla.filas.map((fila) => Object.fromEntries(
                            tabla.columnas.map((columna, indice) => [columna, fila[indice] ?? ""])
                        ))
                    }))
                }, null, 4), archivo + ".json", "application/json;charset=utf-8");
                break;
            default:
                throw new Error(idioma.texto("exportacion.elige_formato"));
        }
    }

    // Las tablas que van al CSV y al JSON.
    static tablasDatos(informe) {
        return informe.datos || informe.secciones.flatMap((seccion) => seccion.tablas
            .map((tabla) => ({...tabla, titulo: tabla.titulo || seccion.titulo})));
    }

    static csvInforme(informe) {
        const lineas = [];
        IngeriarExportacion.tablasDatos(informe).forEach((tabla, indice) => {
            if (indice > 0) {
                lineas.push("");
            }
            lineas.push(IngeriarExportacion.escaparCsv(tabla.titulo));
            lineas.push(tabla.columnas.map((columna) => IngeriarExportacion.escaparCsv(columna)).join(","));
            tabla.filas.forEach((fila) => lineas.push(
                tabla.columnas.map((columna, posicion) => IngeriarExportacion.escaparCsv(fila[posicion])).join(",")
            ));
        });
        // BOM: así las hojas de cálculo leen bien las tildes.
        return "\ufeff" + lineas.join("\r\n");
    }

    static escaparHtml(valor) {
        return String(valor ?? "").replaceAll("&", "&amp;").replaceAll("<", "&lt;")
            .replaceAll(">", "&gt;").replaceAll('"', "&quot;");
    }

    // Documento para imprimir o guardar: el formato de las listas de material.
    static documentoInforme(informe) {
        const e = IngeriarExportacion.escaparHtml;
        const tabla = ({titulo, columnas, filas, clases = []}) => {
            const atributo = (posicion) => clases[posicion] ? ' class="' + e(clases[posicion]) + '"' : "";
            return (titulo ? "<h3>" + e(titulo) + "</h3>" : "") +
                "<table><thead><tr>" +
                columnas.map((columna, posicion) => "<th" + atributo(posicion) + ">" + e(columna) + "</th>").join("") +
                "</tr></thead><tbody>" +
                filas.map((fila) => "<tr>" + fila.map((valor, posicion) =>
                    "<td" + atributo(posicion) + ">" + e(valor) + "</td>").join("") + "</tr>").join("") +
                "</tbody></table>";
        };
        const secciones = informe.secciones.map((seccion) =>
            (seccion.titulo ? "<h2>" + e(seccion.titulo) + "</h2>" : "") +
            (seccion.tablas.length ? seccion.tablas.map(tabla).join("") : "<p>" + e(seccion.vacio || "") + "</p>")
        ).join("");
        const documento = "<!doctype html><html lang=\"" + e(idioma.codigo) + "\"><head><meta charset=\"utf-8\">" +
            "<title>" + e(informe.titulo) + "</title><style>" +
            "body{font-family:sans-serif;margin:24px;color:#222}" +
            "h1{margin:0 0 4px}h2{margin:24px 0 8px;font-size:18px}h3{margin:16px 0 6px;font-size:15px}" +
            "table{border-collapse:collapse;width:100%;margin-bottom:8px}" +
            "th,td{border:1px solid #bbb;padding:6px 8px;text-align:left}" +
            ".numero{text-align:right;width:90px}.casilla{width:30px}" +
            "tr{break-inside:avoid}" + (informe.estilos || "") +
            "</style></head><body><h1>" + e(informe.titulo) + "</h1>" +
            (informe.subtitulo ? "<p>" + e(informe.subtitulo) + "</p>" : "") +
            (informe.html || "") + secciones + "</body></html>";
        // Mismos anchos en las tablas iguales: se arma el documento, se igualan y se vuelve a texto.
        const arbol = new DOMParser().parseFromString(documento, "text/html");
        IngeriarExportacion.normalizarTablas(arbol);
        return "<!doctype html>" + arbol.documentElement.outerHTML;
    }

    // Imprime el documento sin abrir otra pestaña: se carga en un marco oculto y se imprime
    // desde ahí. En el diálogo de impresión se puede elegir «Guardar como PDF».
    static imprimirDocumento(html) {
        document.querySelector(".marco-impresion")?.remove();
        const marco = document.createElement("iframe");
        marco.className = "marco-impresion";
        marco.setAttribute("aria-hidden", "true");
        marco.tabIndex = -1;
        marco.addEventListener("load", () => {
            const ventana = marco.contentWindow;
            ventana.addEventListener("afterprint", () => marco.remove());
            ventana.focus();
            ventana.print();
        }, {once: true});
        marco.srcdoc = html;
        document.body.appendChild(marco);
    }
}
