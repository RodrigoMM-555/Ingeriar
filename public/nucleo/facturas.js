// Facturas en tablero (E-05): columnas Pendientes, Revisadas y Pagadas.
// El servidor (api/facturas.php) decide qué facturas se ven y qué se puede hacer;
// aquí solo se muestran los botones permitidos.
class IngeriarFacturas {
    constructor({utilidades, contenedor}) {
        this.utilidades = utilidades;
        this.contenedor = contenedor;
        this.datos = {permisos: {}, facturas: [], responsables: []};
        // Los textos de cada estado salen del fichero de idioma (E-36): facturas.columna_*,
        // facturas.estado_* y facturas.marcar_*.
        this.columnas = ["pendiente", "revisada", "pagada"].map((estado) => ({estado}));
    }

    cargar() {
        return this.utilidades.obtenerJson("api/facturas.php?accion=listar")
            .then((datos) => {
                this.datos = datos;
                this.render();
            });
    }

    render() {
        this.utilidades.vaciarColaMiniaturas();
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-facturas";
        seccion.replaceChildren();

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-galeria";
        const titulo = document.createElement("h2");
        const textoTitulo = idioma.texto(this.datos.permisos.ver_todas ? "menu.facturas" : "facturas.mis_facturas");
        titulo.textContent = this.datos.ronda_actual
            ? idioma.texto("facturas.con_ronda", {titulo: textoTitulo, ronda: this.datos.ronda_actual})
            : textoTitulo;
        // E-26: exportar el listado (sin las imágenes). E-96: a la altura del título; crear una
        // factura, si puede, va debajo.
        cabecera.append(titulo, IngeriarExportacion.crearControles(
            (formato) => IngeriarExportacion.exportarInforme(formato, this.informeFacturas(textoTitulo))));
        seccion.appendChild(cabecera);
        if (this.datos.permisos.subir || this.datos.permisos.gestionar_todas) {
            const nueva = document.createElement("button");
            nueva.type = "button";
            nueva.className = "boton boton-crear";
            nueva.textContent = idioma.texto("facturas.nueva");
            nueva.onclick = () => this.mostrarFormulario(null);
            const acciones = document.createElement("div");
            acciones.className = "acciones-facturas";
            acciones.appendChild(nueva);
            seccion.appendChild(acciones);
        }

        // E-33: el tablero muestra la ronda actual (por la fecha de compra). Las facturas de
        // rondas anteriores, en cualquier estado, van debajo en un desplegable plegado.
        const rondaActual = this.datos.ronda_actual || "";
        const actuales = this.datos.facturas.filter((factura) => !factura.ronda || factura.ronda >= rondaActual);
        const anteriores = this.datos.facturas.filter((factura) => factura.ronda && factura.ronda < rondaActual);
        seccion.appendChild(this.crearTablero(actuales, rondaActual));
        // Un desplegable por ronda anterior, de la más reciente a la más antigua.
        const porRonda = new Map();
        anteriores.forEach((factura) => {
            if (!porRonda.has(factura.ronda)) {
                porRonda.set(factura.ronda, []);
            }
            porRonda.get(factura.ronda).push(factura);
        });
        [...porRonda.keys()].sort().reverse().forEach((ronda) => {
            const facturas = porRonda.get(ronda);
            const plegable = document.createElement("details");
            plegable.className = "tabla-plegable plegable-facturas";
            const resumen = document.createElement("summary");
            resumen.textContent = idioma.texto("facturas.ronda_anterior", {
                ronda,
                facturas: this.textoFacturas(facturas.length)
            });
            plegable.append(resumen, this.crearTablero(facturas, ronda));
            seccion.appendChild(plegable);
        });
    }

    // E-26: listado de las facturas que ve el usuario (el servidor ya las filtra por sus
    // permisos), sin las imágenes. Una sección por ronda, de la actual a la más antigua,
    // con el total de cada estado.
    informeFacturas(titulo) {
        const columnas = ["fecha", "numero", "cif", "concepto", "categoria", "responsable", "estado", "importe"]
            .map((columna) => idioma.texto("facturas.columna_informe_" + columna));
        const importe = (valor) => idioma.numero(valor, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const fila = (factura) => [
            this.formatearFecha(factura.fecha_compra),
            factura.numero_fact ?? "",
            factura.CIF_prov || "",
            factura.concepto || "",
            this.nombreCategoria(factura.categoria),
            factura.responsable_nombre || "",
            idioma.texto("facturas.estado_" + factura.estado),
            importe(factura.precio)
        ];
        const ordenadas = [...this.datos.facturas].sort((a, b) =>
            String(b.ronda || "").localeCompare(String(a.ronda || "")) ||
            String(a.fecha_compra || "").localeCompare(String(b.fecha_compra || "")));
        const rondas = [...new Set(ordenadas.map((factura) => factura.ronda || ""))];
        const secciones = rondas.map((ronda) => {
            const facturas = ordenadas.filter((factura) => (factura.ronda || "") === ronda);
            const resumen = this.columnas.map(({estado}) => {
                const deEstado = facturas.filter((factura) => factura.estado === estado);
                return [idioma.texto("facturas.columna_" + estado), String(deEstado.length),
                    importe(deEstado.reduce((suma, factura) => suma + Number(factura.precio), 0))];
            });
            resumen.push([idioma.texto("facturas.total"), String(facturas.length),
                importe(facturas.reduce((suma, factura) => suma + Number(factura.precio), 0))]);
            return {
                titulo: ronda ? idioma.texto("facturas.ronda", {ronda}) : idioma.texto("facturas.sin_ronda"),
                tablas: [
                    {titulo: "", columnas, filas: facturas.map(fila), clases: ["", "", "", "", "", "", "", "numero"]},
                    {titulo: idioma.texto("facturas.resumen"), columnas: [idioma.texto("facturas.columna_informe_estado"),
                        idioma.texto("facturas.columna_informe_cuantas"), idioma.texto("facturas.columna_informe_importe")],
                    filas: resumen, clases: ["", "numero", "numero"]}
                ]
            };
        });
        return {
            titulo,
            subtitulo: idioma.texto("exportacion.generado", {fecha: idioma.fecha(new Date())}),
            archivo: IngeriarExportacion.conFecha("ingeriar-facturas"),
            secciones: secciones.length ? secciones : [{vacio: idioma.texto("facturas.ninguna"), tablas: []}],
            datos: [{
                titulo,
                columnas: [idioma.texto("facturas.columna_informe_ronda"), ...columnas],
                filas: ordenadas.map((factura) => [factura.ronda || "", ...fila(factura)])
            }]
        };
    }

    textoFacturas(numero) {
        return idioma.texto("facturas.facturas", {n: numero});
    }

    // «ronda»: la de las facturas del tablero, para el nombre accesible de cada columna.
    crearTablero(facturas, ronda) {
        const tablero = document.createElement("div");
        tablero.className = "tablero-facturas";
        this.columnas.forEach((columna) => tablero.appendChild(this.crearColumna(columna, facturas, ronda)));
        return tablero;
    }

    crearColumna(columna, todas, ronda) {
        const facturas = todas.filter((factura) => factura.estado === columna.estado);
        const elemento = document.createElement("section");
        elemento.className = "columna-facturas columna-" + columna.estado;
        const nombreColumna = idioma.texto("facturas.columna_" + columna.estado);
        elemento.setAttribute("aria-label", ronda
            ? idioma.texto("facturas.con_ronda", {titulo: nombreColumna, ronda})
            : nombreColumna);
        // E-50: nombre de la columna en mayúsculas, el número de facturas en una pastilla y el
        // importe total debajo.
        const titulo = document.createElement("h3");
        titulo.className = "titulo-columna-facturas";
        const total = facturas.reduce((suma, factura) => suma + Number(factura.precio), 0);
        const nombre = document.createElement("span");
        nombre.textContent = nombreColumna;
        const cuenta = document.createElement("span");
        cuenta.className = "cuenta-columna";
        cuenta.textContent = facturas.length;
        const importe = document.createElement("span");
        importe.className = "importe-columna";
        importe.textContent = this.formatearImporte(total);
        titulo.append(nombre, cuenta, importe);
        elemento.appendChild(titulo);

        // Arrastrar entre columnas: solo con permiso para cambiar estados.
        // Siempre hay botones equivalentes para usarlo con teclado.
        if (this.datos.permisos.cambiar_estado) {
            elemento.addEventListener("dragover", (evento) => {
                evento.preventDefault();
                elemento.classList.add("columna-destino");
            });
            elemento.addEventListener("dragleave", () => elemento.classList.remove("columna-destino"));
            elemento.addEventListener("drop", (evento) => {
                evento.preventDefault();
                elemento.classList.remove("columna-destino");
                const id = Number(evento.dataTransfer.getData("text/plain"));
                const factura = this.datos.facturas.find((elemento) => elemento.id === id);
                if (factura && factura.estado !== columna.estado) {
                    this.cambiarEstado(factura, columna.estado);
                }
            });
        }

        if (facturas.length === 0) {
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = idioma.texto("facturas.ninguna");
            elemento.appendChild(vacio);
        }
        if (!this.datos.permisos.ver_todas) {
            facturas.forEach((factura) => elemento.appendChild(this.crearTarjeta(factura)));
            return elemento;
        }
        // Quien ve las facturas de todos (tesorería): agrupadas por responsable, en orden
        // alfabético. Cada grupo es un desplegable (plegado al cargar) con su nombre, el número
        // de facturas que tiene en esa columna y el importe.
        // E-32: las facturas de usuarios borrados no tienen responsable_id; se agrupan por el
        // nombre que conservan.
        const grupos = new Map();
        facturas.forEach((factura) => {
            const clave = factura.responsable_id ?? "borrado:" + factura.responsable_nombre;
            if (!grupos.has(clave)) {
                grupos.set(clave, []);
            }
            grupos.get(clave).push(factura);
        });
        [...grupos.values()]
            .sort((a, b) => a[0].responsable_nombre.localeCompare(b[0].responsable_nombre, idioma.local()))
            .forEach((grupo) => {
                const plegable = document.createElement("details");
                plegable.className = "grupo-responsable";
                const separador = document.createElement("summary");
                separador.className = "separador-responsable";
                const nombre = document.createElement("span");
                nombre.textContent = grupo[0].responsable_nombre;
                const resumen = document.createElement("small");
                const importe = grupo.reduce((suma, factura) => suma + Number(factura.precio), 0);
                resumen.textContent = this.textoFacturas(grupo.length) + " · " + this.formatearImporte(importe);
                separador.append(nombre, resumen);
                plegable.appendChild(separador);
                grupo.forEach((factura) => plegable.appendChild(this.crearTarjeta(factura)));
                elemento.appendChild(plegable);
            });
        return elemento;
    }

    crearTarjeta(factura) {
        const tarjeta = document.createElement("article");
        tarjeta.className = "tarjeta-factura vista-superficie";

        const abrir = document.createElement("button");
        abrir.type = "button";
        abrir.className = "abrir-factura";
        abrir.setAttribute("aria-label", idioma.texto("facturas.ver_factura", {concepto: factura.concepto}));
        const miniatura = document.createElement("span");
        miniatura.className = "miniatura-factura";
        miniatura.textContent = idioma.texto(factura.tiene_imagen ? "comun.cargando" : "facturas.sin_imagen");
        const datos = document.createElement("span");
        datos.className = "datos-factura";
        const concepto = document.createElement("strong");
        concepto.textContent = factura.concepto;
        const importe = document.createElement("span");
        importe.className = "importe-factura";
        importe.textContent = this.formatearImporte(factura.precio);
        const detalle = document.createElement("small");
        detalle.textContent = this.formatearFecha(factura.fecha_compra) + " · " +
            this.nombreCategoria(factura.categoria);
        // El responsable ya aparece en el separador de su grupo.
        datos.append(concepto, importe, detalle);
        abrir.append(miniatura, datos);
        abrir.onclick = () => this.mostrarDetalle(factura);
        tarjeta.appendChild(abrir);
        if (factura.tiene_imagen) {
            this.utilidades.encolarMiniatura(this.urlImagen(factura.id), miniatura, factura.concepto);
        }

        if (this.datos.permisos.cambiar_estado) {
            tarjeta.draggable = true;
            tarjeta.addEventListener("dragstart", (evento) => {
                evento.dataTransfer.setData("text/plain", String(factura.id));
            });
            tarjeta.appendChild(this.crearBotonesEstado(factura));
        }
        return tarjeta;
    }

    crearBotonesEstado(factura) {
        const acciones = document.createElement("div");
        acciones.className = "acciones-estado";
        const indice = this.columnas.findIndex((columna) => columna.estado === factura.estado);
        const anterior = this.columnas[indice - 1];
        const siguiente = this.columnas[indice + 1];
        // Antes el texto salía de quitar la «s» final al título de la columna; ahora cada
        // estado tiene su nombre en singular en el fichero de idioma.
        if (anterior) {
            acciones.appendChild(this.crearBotonEstado("← " + idioma.texto("facturas.estado_" + anterior.estado),
                factura, anterior.estado));
        }
        if (siguiente) {
            acciones.appendChild(this.crearBotonEstado(idioma.texto("facturas.estado_" + siguiente.estado) + " →",
                factura, siguiente.estado));
        }
        return acciones;
    }

    crearBotonEstado(texto, factura, estado) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton boton-estado";
        boton.textContent = texto;
        boton.setAttribute("aria-label", idioma.texto("facturas.marcar_" + estado, {concepto: factura.concepto}));
        boton.onclick = () => this.cambiarEstado(factura, estado);
        return boton;
    }

    cambiarEstado(factura, estado) {
        const datos = new FormData();
        datos.append("id", factura.id);
        datos.append("estado", estado);
        return this.utilidades.enviarFormulario("api/facturas.php?accion=estado", datos)
            .then(() => this.cargar())
            .catch((error) => alert(error.message));
    }

    mostrarDetalle(factura) {
        const {modal, contenedor} = this.abrirModal(idioma.texto("facturas.factura_numero", {numero: factura.numero_fact}));
        const detalle = document.createElement("div");
        detalle.className = "detalle-factura";
        if (factura.tiene_imagen) {
            const enlace = document.createElement("a");
            enlace.href = this.urlImagen(factura.id);
            enlace.target = "_blank";
            enlace.rel = "noopener";
            const imagen = document.createElement("img");
            imagen.src = this.urlImagen(factura.id);
            imagen.alt = idioma.texto("facturas.imagen_de", {concepto: factura.concepto});
            enlace.appendChild(imagen);
            detalle.appendChild(enlace);
        }
        const lista = document.createElement("dl");
        [
            [this.utilidades.nombreCampo("concepto"), factura.concepto],
            [idioma.texto("facturas.importe"), this.formatearImporte(factura.precio)],
            [this.utilidades.nombreCampo("estado"),
                idioma.textoOpcional("facturas.estado_" + factura.estado, factura.estado)],
            [this.utilidades.nombreCampo("numero_fact"), factura.numero_fact],
            [this.utilidades.nombreCampo("CIF_prov"), factura.CIF_prov],
            [this.utilidades.nombreCampo("fecha_emision"), this.formatearFecha(factura.fecha_emision)],
            [this.utilidades.nombreCampo("fecha_compra"), this.formatearFecha(factura.fecha_compra)],
            [this.utilidades.nombreCampo("categoria"), this.nombreCategoria(factura.categoria)],
            [this.utilidades.nombreCampo("responsable_nombre"), factura.responsable_nombre],
            [idioma.texto("facturas.ultimo_cambio"), factura.estado_cambiado_en
                ? idioma.texto("facturas.cambio_por", {
                    nombre: factura.estado_cambiado_por_nombre,
                    fecha: factura.estado_cambiado_en
                })
                : "—"]
        ].forEach(([termino, valor]) => {
            const dt = document.createElement("dt");
            dt.textContent = termino;
            const dd = document.createElement("dd");
            dd.textContent = valor ?? "";
            lista.append(dt, dd);
        });
        detalle.appendChild(lista);
        contenedor.appendChild(detalle);

        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        if (factura.tiene_imagen) {
            const descargar = document.createElement("a");
            descargar.className = "boton boton-descargar";
            descargar.href = this.urlImagen(factura.id) + "&descargar=1";
            descargar.textContent = idioma.texto("facturas.descargar_imagen");
            acciones.appendChild(descargar);
        }
        if (factura.editable) {
            const editar = document.createElement("button");
            editar.type = "button";
            editar.className = "boton boton-editar";
            editar.textContent = idioma.texto("comun.editar");
            editar.onclick = () => this.mostrarFormulario(factura);
            const borrar = document.createElement("button");
            borrar.type = "button";
            borrar.className = "boton boton-borrar";
            borrar.textContent = idioma.texto("comun.borrar");
            borrar.onclick = () => this.borrar(factura);
            acciones.append(editar, borrar);
        } else if (factura.estado === "pagada") {
            const aviso = document.createElement("p");
            aviso.className = "aviso-factura";
            aviso.textContent = idioma.texto("facturas.pagada_no_editable");
            acciones.appendChild(aviso);
        }
        contenedor.appendChild(acciones);
        modal.querySelector(".modal-cerrar").focus();
    }

    mostrarFormulario(factura) {
        const {contenedor} = this.abrirModal(idioma.texto(factura ? "facturas.editar" : "facturas.nueva_titulo"));
        const formulario = document.createElement("form");
        formulario.className = "formulario vista-superficie vista-formulario";
        const campo = (nombre, texto, tipo, valor, opciones = {}) => {
            const grupo = document.createElement("div");
            grupo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.textContent = texto;
            etiqueta.htmlFor = "factura-" + nombre;
            const control = document.createElement(tipo === "textarea" ? "textarea" : "input");
            if (tipo !== "textarea") {
                control.type = tipo;
            }
            control.id = "factura-" + nombre;
            control.name = nombre;
            control.required = opciones.required ?? true;
            if (valor !== undefined && valor !== null) {
                control.value = valor;
            }
            Object.assign(control, opciones.atributos || {});
            grupo.append(etiqueta, control);
            formulario.appendChild(grupo);
            return control;
        };
        // Los nombres de los campos son los de «campos» en el fichero de idioma (E-36).
        const nombre = (campoTabla) => this.utilidades.nombreCampo(campoTabla);
        campo("numero_fact", nombre("numero_fact"), "number", factura?.numero_fact, {atributos: {min: 1}});
        campo("CIF_prov", nombre("CIF_prov"), "text", factura?.CIF_prov, {atributos: {maxLength: 20}});
        campo("fecha_emision", nombre("fecha_emision"), "date", factura?.fecha_emision?.substring(0, 10));
        campo("fecha_compra", nombre("fecha_compra"), "date", factura?.fecha_compra?.substring(0, 10));
        campo("concepto", nombre("concepto"), "textarea", factura?.concepto, {atributos: {maxLength: 1000}});
        campo("precio", idioma.texto("facturas.importe_euros"), "number", factura?.precio, {atributos: {min: 0, step: "0.01"}});

        const grupoCategoria = document.createElement("div");
        grupoCategoria.className = "campo";
        const etiquetaCategoria = document.createElement("label");
        etiquetaCategoria.textContent = nombre("categoria");
        etiquetaCategoria.htmlFor = "factura-categoria";
        const categoria = document.createElement("select");
        categoria.id = "factura-categoria";
        categoria.name = "categoria";
        categoria.required = true;
        this.categorias().filter((opcion) => opcion.activo !== false && opcion.activo !== 0)
            .forEach((opcion) => {
                const elemento = document.createElement("option");
                elemento.value = opcion.codigo;
                elemento.textContent = opcion.nombre;
                categoria.appendChild(elemento);
            });
        if (factura) {
            categoria.value = factura.categoria;
        }
        grupoCategoria.append(etiquetaCategoria, categoria);
        formulario.appendChild(grupoCategoria);

        if (this.datos.permisos.gestionar_todas && this.datos.responsables.length > 0) {
            const grupo = document.createElement("div");
            grupo.className = "campo";
            const etiqueta = document.createElement("label");
            etiqueta.textContent = nombre("responsable_nombre");
            etiqueta.htmlFor = "factura-responsable";
            const selector = document.createElement("select");
            selector.id = "factura-responsable";
            selector.name = "responsable_id";
            // E-32: una factura de un usuario borrado sigue a su nombre y no se puede cambiar: el
            // desplegable solo lo muestra y va desactivado (no se envía).
            const opciones = factura?.responsable_borrado
                ? [{id: "", nombre: factura.responsable_nombre}]
                : this.datos.responsables;
            selector.disabled = Boolean(factura?.responsable_borrado);
            opciones.forEach((responsable) => {
                const opcion = document.createElement("option");
                opcion.value = responsable.id;
                opcion.textContent = responsable.nombre;
                selector.appendChild(opcion);
            });
            selector.value = factura?.responsable_borrado
                ? ""
                : String(factura?.responsable_id ?? usuarioActual?.id ?? "");
            // Quien no puede tener facturas (tesorería sin ser monitor) empieza por el primero.
            if (selector.selectedIndex === -1) {
                selector.selectedIndex = 0;
            }
            grupo.append(etiqueta, selector);
            formulario.appendChild(grupo);
        }

        const imagen = campo(
            "imagen",
            idioma.texto(factura ? "facturas.cambiar_imagen" : "facturas.imagen_formatos"),
            "file",
            undefined,
            {required: !factura, atributos: {accept: "image/jpeg,image/png,image/webp"}}
        );
        imagen.removeAttribute("value");
        // E-61: la foto de la cámara se pone en el mismo campo, así se ve su nombre y se envía igual.
        if (IngeriarFoto.disponible) {
            const camara = document.createElement("label");
            camara.className = "boton boton-cancelar boton-archivo boton-foto-factura";
            const entrada = IngeriarFoto.crearEntrada();
            entrada.setAttribute("aria-label", idioma.texto("facturas.foto_factura"));
            entrada.addEventListener("change", () => {
                if (!entrada.files[0]) {
                    return;
                }
                camara.classList.add("cargando");
                IngeriarFoto.preparar(entrada.files[0]).then((foto) => {
                    const lista = new DataTransfer();
                    lista.items.add(foto);
                    imagen.files = lista.files;
                }).finally(() => {
                    camara.classList.remove("cargando");
                    entrada.value = "";
                });
            });
            camara.append(idioma.texto("comun.hacer_foto"), entrada);
            imagen.after(camara);
        }

        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        const guardar = document.createElement("button");
        guardar.type = "submit";
        guardar.className = "boton boton-crear";
        guardar.textContent = idioma.texto("comun.guardar");
        const cancelar = document.createElement("button");
        cancelar.type = "button";
        cancelar.className = "boton boton-cancelar";
        cancelar.textContent = idioma.texto("comun.cancelar");
        cancelar.onclick = () => this.cerrarModal();
        acciones.append(guardar, cancelar);
        formulario.appendChild(acciones);

        formulario.onsubmit = (envio) => {
            envio.preventDefault();
            const datos = new FormData(formulario);
            if (factura) {
                datos.append("id", factura.id);
            }
            this.utilidades.quitarErrorFormulario(formulario);
            guardar.disabled = true;
            this.utilidades.enviarFormulario(
                "api/facturas.php?accion=" + (factura ? "editar" : "crear"),
                datos
            ).then(() => {
                this.cerrarModal();
                return Promise.resolve(this.cargar()).catch((error) => alert(error.message));
            }, (error) => {
                guardar.disabled = false;
                this.utilidades.mostrarErrorFormulario(formulario, error);
            });
        };
        this.utilidades.avisoObligatorios(formulario);
        contenedor.appendChild(formulario);
        formulario.querySelector("input").focus();
    }

    borrar(factura) {
        if (!confirm(idioma.texto("facturas.confirmar_borrar", {concepto: factura.concepto}))) {
            return;
        }
        const datos = new FormData();
        datos.append("id", factura.id);
        this.utilidades.enviarFormulario("api/facturas.php?accion=borrar", datos)
            .then(() => {
                this.cerrarModal();
                return this.cargar();
            })
            .catch((error) => alert(error.message));
    }

    abrirModal(texto) {
        const modal = document.querySelector("#modal-formulario");
        const contenedor = document.querySelector("#contenedor-formulario");
        contenedor.replaceChildren(this.utilidades.crearCabeceraModal(texto));
        modal.hidden = false;
        document.body.classList.add("modal-abierto");
        return {modal, contenedor};
    }

    cerrarModal() {
        document.querySelector("#modal-formulario").hidden = true;
        document.querySelector("#contenedor-formulario").replaceChildren();
        document.body.classList.remove("modal-abierto");
    }

    urlImagen(id) {
        return "api/facturas.php?accion=imagen&id=" + encodeURIComponent(id);
    }

    categorias() {
        try {
            return JSON.parse(document.documentElement.dataset.categoriasFactura || "[]");
        } catch (error) {
            return [];
        }
    }

    nombreCategoria(codigo) {
        return this.categorias().find((categoria) => categoria.codigo === codigo)?.nombre || codigo;
    }

    formatearImporte(valor) {
        return idioma.importe(valor);
    }

    // «12/03/2026» en castellano; el formato sigue al idioma (E-36).
    formatearFecha(fecha) {
        return fecha
            ? idioma.fecha(String(fecha).substring(0, 10), {day: "2-digit", month: "2-digit", year: "numeric"})
            : "";
    }
}
