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
//
// E-35: nada se descarga ni se imprime sin ver antes su vista previa. Cada formato genera una
// sola vez su «salida» y la ventana la enseña y, al confirmar, exporta esa misma salida:
//   {imprimir, contenido, nombre, mime, documento | tablas | texto}
// «contenido» es lo que se descarga; según el formato, se enseña el documento (imprimir y
// HTML), las tablas (CSV e .ics) o el texto (JSON).
class IngeriarExportacion {
    // En papel los márgenes los pone la página (@page); en la vista previa se imitan.
    static MARGEN_VISTA_PREVIA = "@media screen{body{padding:15mm 12mm}}";

    // En el HTML exportado la página crece hacia abajo, como al imprimir. Sin esto, cada
    // <section> (los bloques del dashboard) se lleva el «flex:1» y el desplazamiento de la
    // vista principal: se reparten el alto de la ventana y hay que desplazarse dentro.
    static FLUJO_HTML = "html,body{height:auto}main{margin:20px;flex-direction:column}" +
        "main section{flex:none;overflow:visible}" +
        // E-94: en pantalla la tabla se desplaza dentro de su caja; en un archivo suelto tiene que caber.
        "main th,main td{padding:7px 6px}main th{white-space:normal}";

    constructor({contenedor = "section"}) {
        this.contenedor = typeof contenedor === "string"
            ? document.querySelector(contenedor)
            : contenedor;
    }

    exportar(formato) {
        IngeriarExportacion.mostrarVistaPrevia(this.generar(formato));
    }

    // La salida de la vista en un formato, sin descargar ni imprimir nada.
    generar(formato) {
        switch (formato) {
            case "imprimir": {
                const documento = this.documentoVista(true);
                return {imprimir: true, documento, contenido: documento};
            }
            case "html":
                return IngeriarExportacion.salidaHtml(this.documentoVista(false), this.nombreArchivo());
            case "json":
                return IngeriarExportacion.salidaJson({
                    generado: new Date().toISOString(),
                    tablas: this.obtenerTablas()
                }, this.nombreArchivo());
            case "csv": {
                const tablas = this.obtenerTablas();
                if (!tablas.length) {
                    throw new Error(idioma.texto("exportacion.sin_tablas"));
                }
                return IngeriarExportacion.salidaCsv(tablas.map((tabla) => ({
                    titulo: tabla.titulo,
                    columnas: tabla.columnas,
                    filas: tabla.registros.map((registro) => tabla.columnas.map((columna) => registro[columna]))
                })), this.nombreArchivo());
            }
            default:
                throw new Error(idioma.texto("exportacion.elige_formato"));
        }
    }

    // E-94: el título de la vista, que da nombre al archivo y al documento (y al PDF que se guarde).
    tituloVista() {
        return this.contenedor.querySelector("h2")?.textContent.trim() || idioma.texto("exportacion.titulo_informe");
    }

    nombreArchivo() {
        return IngeriarExportacion.conFecha("ingeriar-" + IngeriarExportacion.paraArchivo(this.tituloVista()));
    }

    // «Asistencia: Excursión a la granja» → «asistencia-excursion-a-la-granja».
    static paraArchivo(texto) {
        return texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase()
            .replace(/[^a-z0-9]+/g, "-").slice(0, 60).replace(/^-+|-+$/g, "") || "informe";
    }

    static conFecha(nombre) {
        const hoy = new Date();
        return [nombre, hoy.getFullYear(), ...[hoy.getMonth() + 1, hoy.getDate()]
            .map((parte) => String(parte).padStart(2, "0"))].join("-");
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

    // Documento con el contenido de la vista y los estilos de la aplicación. Para imprimir se
    // aplican siempre las reglas «@media print» de estilo.css, así la vista previa es igual que
    // el papel, y se conserva la <section> de la vista, de la que dependen algunos estilos.
    documentoVista(paraImprimir) {
        const e = IngeriarExportacion.escaparHtml;
        const contenido = this.crearContenidoExportable();
        IngeriarExportacion.normalizarTablas(contenido);
        // El color del grupo está en el atributo style de <html>.
        const raiz = `<html lang="${e(idioma.codigo)}" style="${e(document.documentElement.style.cssText)}">`;
        return `<!doctype html>
            ${raiz}
            <head>
                <meta charset="utf-8">
                <title>${e(this.tituloVista())}</title>
                <style>${this.obtenerEstilos(paraImprimir)}
                    ${paraImprimir ? IngeriarExportacion.MARGEN_VISTA_PREVIA : IngeriarExportacion.FLUJO_HTML}
                </style>
            </head>
            <body>
                <main class="informe-exportado">
                    ${paraImprimir
                        ? `<section class="${e(this.contenedor.className)}">${contenido.innerHTML}</section>`
                        : contenido.innerHTML}
                </main>
            </body>
            </html>`;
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
                        aparte: cabecera.dataset.columnaAparte,
                        exportar: !cabecera.classList.contains("no-exportar")
                    }))
                    .filter((columna) => columna.exportar)
                    // E-94: un dato que en la tabla va debajo de otro ([data-aparte]) sale en su propia columna.
                    .flatMap((columna) => columna.aparte
                        ? [columna, {nombre: columna.aparte, indice: columna.indice, soloAparte: true}] : [columna]);
                // La fila desplegable de un usuario (E-24) no es un registro.
                const registros = Array.from(
                    tabla.querySelectorAll("tbody tr:not(.fila-detalle)")
                )
                    .filter((fila) =>
                        getComputedStyle(fila).display !== "none"
                    )
                    .map((fila) => {
                        // El nombre de la fila puede ser un <th scope="row"> (gráficas de asistencia).
                        const celdas = fila.querySelectorAll("th, td");
                        return Object.fromEntries(indices.map((columna) => [
                            columna.nombre,
                            IngeriarExportacion.textoCelda(celdas[columna.indice], columna)
                        ]));
                    });

                return {
                    titulo: this.obtenerTituloTabla(tabla),
                    columnas: indices.map((columna) => columna.nombre),
                    registros
                };
            });
    }

    static textoCelda(celda, {aparte, soloAparte}) {
        const suelto = aparte || soloAparte ? celda?.querySelector("[data-aparte]")?.textContent.trim() || "" : "";
        if (soloAparte) {
            return suelto;
        }
        const texto = celda?.textContent.trim() || "";
        return suelto && texto.endsWith(suelto) ? texto.slice(0, -suelto.length).trim() : texto;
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
            ".boton, .boton-icono, .flecha-orden, .ayuda-grafica, .no-exportar"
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

    obtenerEstilos(paraImprimir) {
        return Array.from(document.styleSheets).flatMap((hoja) => {
            try {
                return Array.from(hoja.cssRules).map((regla) => regla.cssText);
            } catch (error) {
                return [];
            }
        }).map((regla) => paraImprimir ? IngeriarExportacion.aplicarImpresion(regla) : regla).join("\n");
    }

    // Las reglas de impresión pasan a valer también en pantalla (en la vista previa).
    static aplicarImpresion(estilos) {
        return estilos.replaceAll("@media print", "@media all");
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

    // E-94: una hoja de cálculo ejecuta como fórmula lo que empieza por =, +, - o @, y hay textos que escriben las
    // familias. Con un apóstrofo delante se queda en texto. Los números y los teléfonos no se tocan.
    static escaparCsv(valor) {
        const original = String(valor ?? "");
        const formula = /^\s*[=+\-@]/.test(original) && !/^[+-]?[\d\s.,]+[€%]?$/.test(original);
        const texto = formula ? "'" + original : original;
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

    // E-54: ¿puede el usuario exportar? Los tutores no tienen el permiso (E-96: menos el calendario,
    // que lo exporta cualquiera). Solo decide si se
    // muestran los controles: la exportación se hace en el navegador con los datos que ya ve.
    static puedeExportar() {
        return typeof usuarioActual !== "undefined" &&
            Boolean(usuarioActual?.permisos?.includes("informes.exportar"));
    }

    // Selector de formato y botón, como los de las tablas. «formatos» añade otros al final
    // (por ejemplo, el .ics del calendario): [[valor, texto], ...].
    // E-54: sin el permiso devuelve un fragmento vacío, que no añade nada donde se coloque.
    // E-96: «paraTodos» los pone sin mirar el permiso (el calendario).
    static crearControles(alExportar, formatos = [], paraTodos = false) {
        if (!paraTodos && !IngeriarExportacion.puedeExportar()) {
            return document.createDocumentFragment();
        }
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
        IngeriarExportacion.mostrarVistaPrevia(IngeriarExportacion.generarInforme(formato, informe));
    }

    static generarInforme(formato, informe) {
        const archivo = informe.archivo
            || IngeriarExportacion.conFecha("ingeriar-" + IngeriarExportacion.paraArchivo(informe.titulo));
        switch (formato) {
            case "imprimir": {
                const documento = IngeriarExportacion.documentoInforme({
                    ...informe,
                    estilos: IngeriarExportacion.aplicarImpresion(informe.estilos || "") +
                        "body{margin:0}" + IngeriarExportacion.MARGEN_VISTA_PREVIA
                });
                return {imprimir: true, documento, contenido: documento};
            }
            case "html":
                return IngeriarExportacion.salidaHtml(IngeriarExportacion.documentoInforme(informe), archivo);
            case "csv":
                return IngeriarExportacion.salidaCsv(IngeriarExportacion.tablasDatos(informe), archivo);
            case "json":
                return IngeriarExportacion.salidaJson({
                    generado: new Date().toISOString(),
                    titulo: informe.titulo,
                    tablas: IngeriarExportacion.tablasDatos(informe).map((tabla) => ({
                        titulo: tabla.titulo,
                        columnas: tabla.columnas,
                        registros: tabla.filas.map((fila) => Object.fromEntries(
                            tabla.columnas.map((columna, indice) => [columna, fila[indice] ?? ""])
                        ))
                    }))
                }, archivo);
            default:
                throw new Error(idioma.texto("exportacion.elige_formato"));
        }
    }

    // Las listas de material se imprimen directamente, sin vista previa: tienen su propio botón
    // y una sola forma de exportarse (decisión del usuario, E-35).
    static imprimirInforme(informe) {
        IngeriarExportacion.imprimirDocumento(IngeriarExportacion.documentoInforme(informe));
    }

    // ---------- E-35: salidas y vista previa ----------

    static salidaHtml(documento, archivo) {
        return {documento, contenido: documento, nombre: archivo + ".html", mime: "text/html;charset=utf-8"};
    }

    static salidaJson(datos, archivo) {
        const texto = JSON.stringify(datos, null, 4);
        return {texto, contenido: texto, nombre: archivo + ".json", mime: "application/json;charset=utf-8"};
    }

    static salidaCsv(tablas, archivo) {
        return {
            tablas,
            contenido: IngeriarExportacion.csvTablas(tablas),
            nombre: archivo + ".csv",
            mime: "text/csv;charset=utf-8"
        };
    }

    // Ventana con la vista previa. <dialog> ya mantiene el foco dentro, se cierra con Escape y
    // al cerrarse devuelve el foco al botón «Exportar» de la vista.
    static mostrarVistaPrevia(salida) {
        const ventana = document.createElement("dialog");
        ventana.className = "ventana-vista-previa";
        ventana.setAttribute("aria-labelledby", "titulo-vista-previa");
        const titulo = document.createElement("h2");
        titulo.id = "titulo-vista-previa";
        titulo.textContent = idioma.texto("exportacion.vista_previa");
        const nombre = document.createElement("p");
        nombre.className = "nombre-vista-previa";
        nombre.textContent = salida.imprimir
            ? idioma.texto("exportacion.imprimir_pdf")
            : salida.nombre;
        const contenido = document.createElement("div");
        contenido.className = "contenido-vista-previa";
        const cancelar = document.createElement("button");
        cancelar.type = "button";
        cancelar.className = "boton boton-cancelar";
        cancelar.textContent = idioma.texto("comun.cancelar");
        cancelar.onclick = () => ventana.close();
        const confirmar = document.createElement("button");
        confirmar.type = "button";
        confirmar.className = "boton boton-crear";
        confirmar.textContent = idioma.texto(salida.imprimir ? "tabla.imprimir" : "tabla.exportar");
        const pie = document.createElement("div");
        pie.className = "acciones-caja";
        pie.append(cancelar, confirmar);

        if (salida.documento) {
            const marco = document.createElement("iframe");
            marco.className = "marco-vista-previa";
            marco.title = idioma.texto("exportacion.vista_previa");
            // Marco aislado: no ejecuta código; solo se permite leerlo e imprimirlo desde aquí.
            marco.setAttribute("sandbox", "allow-same-origin allow-modals");
            // Hasta que el documento está cargado no se puede imprimir.
            confirmar.disabled = salida.imprimir === true;
            marco.addEventListener("load", () => {
                confirmar.disabled = false;
                confirmar.focus();
                // Las teclas pulsadas dentro del marco no llegan a la ventana.
                marco.contentDocument.addEventListener("keydown", (evento) => {
                    if (evento.key === "Escape") {
                        ventana.close();
                    }
                });
            }, {once: true});
            marco.srcdoc = salida.documento;
            contenido.appendChild(marco);
            confirmar.onclick = () => {
                if (!salida.imprimir) {
                    IngeriarExportacion.confirmarDescarga(ventana, salida);
                    return;
                }
                // Se imprime el mismo documento que se está viendo.
                marco.contentWindow.addEventListener("afterprint", () => ventana.close(), {once: true});
                marco.contentWindow.focus();
                marco.contentWindow.print();
            };
        } else {
            contenido.classList.add("contenido-desplazable");
            contenido.tabIndex = 0;
            contenido.setAttribute("role", "region");
            contenido.setAttribute("aria-label", idioma.texto("exportacion.vista_previa"));
            if (salida.tablas) {
                salida.tablas.forEach((tabla) => contenido.append(...IngeriarExportacion.pintarTabla(tabla)));
            } else {
                const texto = document.createElement("pre");
                texto.textContent = salida.texto;
                contenido.appendChild(texto);
            }
            confirmar.onclick = () => IngeriarExportacion.confirmarDescarga(ventana, salida);
        }

        ventana.append(titulo, nombre, contenido, pie);
        // Pulsar fuera de la ventana la cierra, como en las demás.
        ventana.addEventListener("mousedown", (evento) => {
            const caja = ventana.getBoundingClientRect();
            if (evento.target === ventana && (evento.clientX < caja.left || evento.clientX > caja.right
                || evento.clientY < caja.top || evento.clientY > caja.bottom)) {
                ventana.close();
            }
        });
        ventana.addEventListener("close", () => ventana.remove());
        document.body.appendChild(ventana);
        ventana.showModal();
        confirmar.focus();
    }

    static confirmarDescarga(ventana, salida) {
        IngeriarExportacion.descargar(salida.contenido, salida.nombre, salida.mime);
        ventana.close();
    }

    // Una tabla de la vista previa del CSV o del .ics, con su título.
    static pintarTabla({titulo, columnas, filas}) {
        const encabezado = document.createElement("h3");
        encabezado.textContent = titulo;
        const tabla = document.createElement("table");
        const crearFila = (valores, etiqueta) => {
            const fila = document.createElement("tr");
            valores.forEach((valor) => {
                const celda = document.createElement(etiqueta);
                celda.textContent = valor ?? "";
                fila.appendChild(celda);
            });
            return fila;
        };
        tabla.createTHead().appendChild(crearFila(columnas, "th"));
        const cuerpo = tabla.createTBody();
        filas.forEach((fila) => cuerpo.appendChild(
            crearFila(columnas.map((columna, posicion) => fila[posicion]), "td")
        ));
        return [encabezado, tabla];
    }

    // Las tablas que van al CSV y al JSON.
    static tablasDatos(informe) {
        return informe.datos || informe.secciones.flatMap((seccion) => seccion.tablas
            .map((tabla) => ({...tabla, titulo: tabla.titulo || seccion.titulo})));
    }

    static csvTablas(tablas) {
        const lineas = [];
        tablas.forEach((tabla, indice) => {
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
