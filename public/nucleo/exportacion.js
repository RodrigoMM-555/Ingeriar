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

    imprimir() {
        window.print();
    }

    exportarHtml() {
        const contenido = this.crearContenidoExportable();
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

        this.descargar(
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

        this.descargar(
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
            lineas.push(this.escaparCsv(tabla.titulo));
            lineas.push(tabla.columnas.map((columna) =>
                this.escaparCsv(columna)
            ).join(","));
            tabla.registros.forEach((registro) => {
                lineas.push(tabla.columnas.map((columna) =>
                    this.escaparCsv(registro[columna])
                ).join(","));
            });
        });

        this.descargar(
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

    escaparCsv(valor) {
        const texto = String(valor ?? "");
        return /[",\r\n]/.test(texto)
            ? `"${texto.replaceAll('"', '""')}"`
            : texto;
    }

    descargar(contenido, nombre, tipo) {
        const enlace = document.createElement("a");
        const url = URL.createObjectURL(
            new Blob([contenido], {type: tipo})
        );
        enlace.href = url;
        enlace.download = nombre;
        enlace.click();
        URL.revokeObjectURL(url);
    }
}
