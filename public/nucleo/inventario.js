// Inventario de material y listas de material (E-04, plano visual en E-15).
// Pestaña «Inventario»: ubicaciones en árbol libre y materiales con su cantidad en cada una.
// Se abre como tabla y se puede pasar a plano (cada ubicación es una caja con sus fichas
// de material y sus sububicaciones dentro). En el plano se arrastran fichas entre cajas para
// mover material y cajas dentro de otras para reorganizar las ubicaciones.
// Pestaña «Listas de material»: a la izquierda el mismo plano; a la derecha se indica
// cuánto se necesita de cada cosa y la aplicación reparte entre las ubicaciones (primero
// las elegidas arrastrando, después donde más hay) y calcula qué hay que comprar. La lista
// no descuenta del inventario: genera un documento con qué coger, de dónde y qué comprar.
class IngeriarInventario {
    // E-51: los datos y los cálculos (árbol, reparto de las listas) están en la capa de datos
    // (IngeriarDatosInventario), compartida con el móvil. «alCambiar», si se da, sustituye a
    // render(): el móvil reutiliza los formularios de esta clase y repinta su propia pantalla.
    constructor({utilidades, contenedor, datos, alCambiar = null}) {
        this.utilidades = utilidades;
        this.contenedor = contenedor;
        this.datos = datos;
        this.alCambiar = alCambiar;
        this.pestana = "inventario";
        // Vista con la que se abre el inventario: "tabla" o "plano" (decisión del usuario, 2026-12-10).
        this.vistaInventario = "tabla";
        // Lo que se está arrastrando: {tipo: "material" | "ubicacion", ...}.
        this.arrastre = null;
        this.filtroUbicacion = null;
        this.busqueda = "";
        this.lista = null;
        this.cambiosSinGuardar = false;
        if (!alCambiar) {
            window.addEventListener("resize", () => this.ajustarAnchos());
        }
    }

    get inventario() {
        return this.datos.inventario;
    }

    get listas() {
        return this.datos.listas;
    }

    cargar() {
        return this.datos.cargar().then(() => this.render());
    }

    // Envía una acción; la capa de datos se queda con lo que devuelve el servidor.
    enviar(accion, datos) {
        return this.datos.enviar(accion, datos);
    }

    // ---------- Utilidades del árbol (capa de datos) ----------

    ubicacion(id) {
        return this.datos.ubicacion(id);
    }

    hijas(padre) {
        return this.datos.hijas(padre);
    }

    ruta(id) {
        return this.datos.ruta(id);
    }

    descendientes(id) {
        return this.datos.descendientes(id);
    }

    ubicacionesOrdenadas(padre = null) {
        return this.datos.ubicacionesOrdenadas(padre);
    }

    material(id) {
        return this.datos.material(id);
    }

    total(material) {
        return this.datos.total(material);
    }

    materialesEn(ubicacionId) {
        return this.datos.materialesEn(ubicacionId);
    }

    // ---------- Arrastrar y soltar (E-15) ----------

    // Lo arrastrado se guarda en this.arrastre; dataTransfer solo hace falta para que
    // Firefox empiece a arrastrar.
    hacerArrastrable(elemento, datos) {
        elemento.draggable = true;
        elemento.addEventListener("dragstart", (evento) => {
            evento.stopPropagation();
            this.arrastre = datos;
            evento.dataTransfer.effectAllowed = "move";
            evento.dataTransfer.setData("text/plain", JSON.stringify(datos));
            elemento.classList.add("arrastrando");
        });
        elemento.addEventListener("dragend", () => {
            this.arrastre = null;
            elemento.classList.remove("arrastrando");
            this.limpiarDestinos();
        });
    }

    // Convierte un elemento en destino. «acepta» decide si lo arrastrado puede caer aquí;
    // con cajas anidadas, la más interior que acepta se queda con el evento.
    zonaSoltar(elemento, acepta, alSoltar) {
        elemento.addEventListener("dragover", (evento) => {
            if (!this.arrastre || !acepta(this.arrastre)) {
                return;
            }
            evento.preventDefault();
            evento.stopPropagation();
            this.limpiarDestinos(elemento);
            elemento.classList.add("columna-destino");
        });
        elemento.addEventListener("dragleave", (evento) => {
            if (!elemento.contains(evento.relatedTarget)) {
                elemento.classList.remove("columna-destino");
            }
        });
        elemento.addEventListener("drop", (evento) => {
            if (!this.arrastre || !acepta(this.arrastre)) {
                return;
            }
            evento.preventDefault();
            evento.stopPropagation();
            const arrastre = this.arrastre;
            this.arrastre = null;
            this.limpiarDestinos();
            alSoltar(arrastre);
        });
    }

    limpiarDestinos(excepto = null) {
        document.querySelectorAll(".columna-destino").forEach((elemento) => {
            if (elemento !== excepto) {
                elemento.classList.remove("columna-destino");
            }
        });
    }

    // ---------- Plano del inventario (E-15) ----------

    // «Tabla» y «Plano»: van en la fila de las pestañas (E-98).
    crearSelectorVista() {
        const selector = document.createElement("div");
        selector.className = "selector-vista-inventario";
        [["tabla", idioma.texto("inventario.vista_tabla")], ["plano", idioma.texto("inventario.vista_plano")]].forEach(([valor, texto]) => {
            const boton = this.boton(texto, this.vistaInventario === valor ? "boton-editar" : "boton-cancelar", () => {
                this.vistaInventario = valor;
                this.render();
            });
            boton.setAttribute("aria-pressed", String(this.vistaInventario === valor));
            selector.appendChild(boton);
        });
        return selector;
    }

    renderPestanaInventario() {
        const contenedor = document.createElement("div");
        contenedor.className = "pestana-inventario";
        contenedor.appendChild(this.vistaInventario === "plano" ? this.renderPlanoInventario() : this.renderInventario());
        return contenedor;
    }

    // E-26: informe del inventario con lo que se ve. En la vista de tabla se respetan el
    // filtro de ubicación (con lo que tiene dentro) y la búsqueda; en el plano se ve todo.
    // Una tabla por ubicación y, al final, el total de cada material.
    informeInventario() {
        const enTabla = this.vistaInventario !== "plano";
        const filtro = enTabla ? this.filtroUbicacion : null;
        const ubicaciones = filtro
            ? [{id: filtro, ruta: this.ruta(filtro)}, ...this.ubicacionesOrdenadas(filtro)]
            : this.ubicacionesOrdenadas();
        const texto = enTabla ? this.busqueda.trim().toLowerCase() : "";
        const materiales = this.inventario.materiales
            .filter((material) => !texto || material.nombre.toLowerCase().includes(texto));
        const visibles = new Set(materiales.map((material) => material.id));
        const columnaMaterial = idioma.texto("inventario.columna_material");
        const columnaCantidad = idioma.texto("inventario.cantidad");
        const columnaUnidad = idioma.texto("inventario.columna_unidad");
        const columnaNotas = idioma.texto("inventario.columna_notas");

        const porUbicacion = [];
        const filasPlanas = [];
        const totales = new Map(materiales.map((material) => [material.id, 0]));
        ubicaciones.forEach(({id, ruta}) => {
            const filas = this.materialesEn(id)
                .filter(({material}) => visibles.has(material.id))
                .map(({material, cantidad}) => {
                    totales.set(material.id, totales.get(material.id) + cantidad);
                    filasPlanas.push([ruta, material.nombre, String(cantidad), material.unidad, material.notas || ""]);
                    return [material.nombre, String(cantidad), material.unidad, material.notas || ""];
                });
            if (filas.length) {
                porUbicacion.push({titulo: ruta, columnas: [columnaMaterial, columnaCantidad, columnaUnidad, columnaNotas],
                    filas, clases: ["", "numero", "", ""]});
            }
        });
        // Con una ubicación filtrada, solo cuenta el material que está en ella; sin filtro
        // también sale el que no tiene existencias (total 0).
        const filasTotales = materiales
            .filter((material) => !filtro || totales.get(material.id) > 0)
            .sort((a, b) => a.nombre.localeCompare(b.nombre, idioma.local()))
            .map((material) => [material.nombre, String(totales.get(material.id)), material.unidad]);
        const tablaTotales = {columnas: [columnaMaterial, idioma.texto("inventario.columna_total"), columnaUnidad],
            filas: filasTotales, clases: ["", "numero", ""]};

        const titulo = filtro
            ? idioma.texto("inventario.material_en", {ruta: this.ruta(filtro)})
            : idioma.texto("inventario.titulo_informe");
        return {
            titulo,
            subtitulo: idioma.texto(texto ? "inventario.generado_busqueda" : "exportacion.generado",
                {fecha: idioma.fecha(new Date()), busqueda: this.busqueda.trim()}),
            archivo: IngeriarExportacion.conFecha("ingeriar-inventario"),
            secciones: [
                {titulo: idioma.texto("inventario.por_ubicacion"), vacio: idioma.texto("inventario.nada"), tablas: porUbicacion},
                {titulo: idioma.texto("inventario.totales"), vacio: idioma.texto("inventario.nada"),
                    tablas: filasTotales.length ? [tablaTotales] : []}
            ],
            datos: [
                {titulo: idioma.texto("inventario.por_ubicacion"),
                    columnas: [idioma.texto("inventario.columna_ubicacion"), columnaMaterial, columnaCantidad, columnaUnidad, columnaNotas],
                    filas: filasPlanas},
                {titulo: idioma.texto("inventario.totales"), columnas: tablaTotales.columnas, filas: filasTotales}
            ]
        };
    }

    renderPlanoInventario() {
        const panel = document.createElement("section");
        panel.className = "panel-inventario vista-superficie";
        const herramientas = document.createElement("div");
        herramientas.className = "filtros-tabla";
        const buscador = this.buscadorPlano();
        // Los dos botones juntos, pegados a la derecha de la barra.
        const botones = document.createElement("div");
        botones.className = "botones-plano";
        botones.append(
            this.boton(idioma.texto("inventario.anadir_ubicacion"), "boton-crear", () => this.formularioUbicacion(null, null)),
            this.boton(idioma.texto("inventario.anadir_material"), "boton-crear", () => this.formularioMaterial(null))
        );
        herramientas.append(buscador, botones);
        const plano = this.crearPlano("inventario");
        buscador.oninput = () => {
            this.busqueda = buscador.value;
            this.marcarBusqueda(plano);
        };
        panel.append(
            herramientas,
            this.parrafo(idioma.texto("inventario.ayuda_plano"), "ayuda-inventario"),
            plano
        );
        return panel;
    }

    buscadorPlano() {
        const buscador = document.createElement("input");
        buscador.type = "search";
        buscador.className = "buscador-tabla";
        buscador.placeholder = idioma.texto("inventario.buscar_material");
        buscador.value = this.busqueda;
        buscador.setAttribute("aria-label", idioma.texto("inventario.buscar_material_aria"));
        return buscador;
    }

    // Resalta las fichas que coinciden con la búsqueda y atenúa las demás.
    marcarBusqueda(plano) {
        const texto = this.busqueda.trim().toLowerCase();
        plano.querySelectorAll(".ficha-material").forEach((ficha) => {
            const coincide = texto !== "" && ficha.dataset.nombre.includes(texto);
            ficha.classList.toggle("coincide", coincide);
            ficha.classList.toggle("atenuada", texto !== "" && !coincide);
        });
    }

    // modo «inventario»: mover material y ubicaciones. modo «lista»: coger material para la lista.
    crearPlano(modo) {
        const plano = document.createElement("div");
        plano.className = "plano-inventario";
        if (modo === "inventario") {
            // El fondo del plano: soltar una caja aquí la convierte en ubicación principal.
            this.zonaSoltar(plano,
                (arrastre) => arrastre.tipo === "ubicacion" && this.ubicacion(arrastre.id)?.padre !== null,
                (arrastre) => this.moverUbicacion(arrastre.id, null));
        }
        this.hijas(null).forEach((ubicacion) => plano.appendChild(this.crearCaja(ubicacion, modo, 0)));
        if (modo === "inventario") {
            const sinExistencias = this.inventario.materiales
                .filter((material) => this.total(material) === 0)
                .sort((a, b) => a.nombre.localeCompare(b.nombre, idioma.local()));
            if (sinExistencias.length > 0) {
                const caja = document.createElement("section");
                caja.className = "caja-ubicacion caja-sin-existencias";
                const titulo = document.createElement("strong");
                titulo.textContent = idioma.texto("inventario.sin_existencias");
                const fichas = document.createElement("div");
                fichas.className = "fichas-caja";
                sinExistencias.forEach((material) => fichas.appendChild(this.crearFicha(material, null, 0, modo)));
                caja.append(titulo, fichas);
                plano.appendChild(caja);
            }
        }
        if (this.inventario.ubicaciones.length === 0) {
            plano.appendChild(this.parrafo(idioma.texto("inventario.empieza"), "sin-datos"));
        }
        this.marcarBusqueda(plano);
        return plano;
    }

    crearCaja(ubicacion, modo, nivel) {
        const caja = document.createElement("section");
        caja.className = "caja-ubicacion nivel-" + (nivel % 2 === 0 ? "par" : "impar");
        caja.setAttribute("aria-label", this.ruta(ubicacion.id));

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-caja";
        const nombre = document.createElement("strong");
        nombre.textContent = ubicacion.nombre;
        cabecera.appendChild(nombre);
        if (modo === "inventario") {
            // El título es el asa para arrastrar la caja.
            cabecera.classList.add("asa-caja");
            cabecera.title = idioma.texto("inventario.arrastra_caja", {nombre: ubicacion.nombre});
            this.hacerArrastrable(cabecera, {tipo: "ubicacion", id: ubicacion.id});
            const acciones = document.createElement("span");
            acciones.className = "acciones-ubicacion";
            acciones.append(
                this.botonIcono("anadir", "boton-mini", () => this.formularioUbicacion(null, ubicacion.id), idioma.texto("inventario.anadir_dentro", {nombre: ubicacion.nombre})),
                this.botonIcono("editar", "boton-mini", () => this.formularioUbicacion(ubicacion, ubicacion.padre), idioma.texto("inventario.renombrar_mover", {nombre: ubicacion.nombre})),
                this.botonIcono("cerrar", "boton-mini boton-mini-borrar", () => this.borrarUbicacion(ubicacion), idioma.texto("inventario.borrar_nombre", {nombre: ubicacion.nombre}))
            );
            cabecera.appendChild(acciones);
            // Soltar sobre la caja de origen (o dentro de la caja que se arrastra) no hace
            // nada: se corta aquí para que no lo recoja la caja de fuera.
            const esOrigen = () => this.arrastre && (
                (this.arrastre.tipo === "material" && this.arrastre.ubicacion === ubicacion.id) ||
                (this.arrastre.tipo === "ubicacion" && this.descendientes(this.arrastre.id).includes(ubicacion.id)));
            ["dragover", "drop"].forEach((tipo) => caja.addEventListener(tipo, (evento) => {
                if (esOrigen()) {
                    evento.stopPropagation();
                    this.limpiarDestinos();
                }
            }));
            this.zonaSoltar(caja,
                (arrastre) => this.aceptaEnCaja(arrastre, ubicacion.id),
                (arrastre) => arrastre.tipo === "material"
                    ? this.moverMaterial(arrastre.material, arrastre.ubicacion, ubicacion.id)
                    : this.moverUbicacion(arrastre.id, ubicacion.id));
        }
        caja.appendChild(cabecera);

        const fichas = document.createElement("div");
        fichas.className = "fichas-caja";
        this.materialesEn(ubicacion.id).forEach(({material, cantidad}) => {
            const disponible = modo === "lista" ? cantidad - this.yaCogido(material.id, ubicacion.id) : cantidad;
            fichas.appendChild(this.crearFicha(material, ubicacion.id, disponible, modo));
        });
        const hijas = this.hijas(ubicacion.id);
        // Con varias sububicaciones la caja se ensancha (ver ajustarAnchos).
        caja.dataset.columnas = String(Math.max(1, hijas.length));
        if (fichas.children.length === 0 && hijas.length === 0) {
            fichas.appendChild(this.parrafo(idioma.texto("inventario.vacia"), "caja-vacia"));
        }
        caja.appendChild(fichas);
        if (hijas.length > 0) {
            const contenedorHijas = document.createElement("div");
            contenedorHijas.className = "hijas-caja";
            hijas.forEach((hija) => contenedorHijas.appendChild(this.crearCaja(hija, modo, nivel + 1)));
            caja.appendChild(contenedorHijas);
        }
        return caja;
    }

    aceptaEnCaja(arrastre, ubicacionId) {
        if (arrastre.tipo === "material") {
            return arrastre.ubicacion !== ubicacionId;
        }
        if (arrastre.tipo === "ubicacion") {
            // Ni en sí misma, ni dentro de una suya, ni donde ya está.
            return !this.descendientes(arrastre.id).includes(ubicacionId) &&
                this.ubicacion(arrastre.id)?.padre !== ubicacionId;
        }
        return false;
    }

    // Ficha de un material en una ubicación (ubicacionId null: sin existencias).
    crearFicha(material, ubicacionId, cantidad, modo) {
        const ficha = document.createElement("div");
        ficha.className = "ficha-material";
        ficha.dataset.nombre = material.nombre.toLowerCase();
        if (material.notas) {
            ficha.title = material.notas;
        }
        const nombre = document.createElement("button");
        nombre.type = "button";
        nombre.className = "nombre-ficha";
        nombre.textContent = material.nombre;
        const numero = document.createElement("span");
        numero.className = "cantidad-ficha";
        numero.textContent = cantidad + (material.unidad && material.unidad !== "uds" ? " " + material.unidad : "");
        ficha.append(nombre, numero);

        if (modo === "inventario") {
            nombre.setAttribute("aria-label", idioma.texto("inventario.editar_nombre", {nombre: material.nombre}));
            nombre.onclick = () => this.formularioMaterial(material);
            if (ubicacionId) {
                this.hacerArrastrable(ficha, {tipo: "material", material: material.id, ubicacion: ubicacionId});
                ficha.appendChild(this.boton("⇄", "boton-ficha", () => this.moverConSelector(material, ubicacionId),
                    idioma.texto("inventario.mover_a_otra", {nombre: material.nombre, ruta: this.ruta(ubicacionId)})));
            }
        } else {
            nombre.tabIndex = -1;
            if (cantidad > 0) {
                this.hacerArrastrable(ficha, {tipo: "material", material: material.id, ubicacion: ubicacionId});
                ficha.appendChild(this.boton("→", "boton-ficha", () => this.mover(material.id, ubicacionId),
                    idioma.texto("inventario.llevar", {nombre: material.nombre, ruta: this.ruta(ubicacionId)})));
            } else {
                ficha.classList.add("agotada");
                ficha.title = idioma.texto("inventario.agotada");
            }
        }
        return ficha;
    }

    // Arrastrar una ficha a otra caja: pregunta cuántas y lo hace en el servidor.
    moverMaterial(materialId, origen, destino) {
        const material = this.material(materialId);
        const hay = material?.existencias.find((existencia) => existencia.ubicacion === origen)?.cantidad || 0;
        if (!material || hay === 0) {
            return;
        }
        this.pedirCantidad(idioma.texto("inventario.mover_material"),
            idioma.texto("inventario.mover_de_a", {
                nombre: material.nombre,
                origen: this.ruta(origen),
                destino: this.ruta(destino),
                hay
            }),
            hay)
            .then((respuesta) => respuesta && this.enviarMovimiento(material, origen, destino, respuesta.cantidad));
    }

    // Botón «⇄» (sin ratón): se elige el destino y la cantidad en el mismo cuadro.
    moverConSelector(material, origen) {
        const hay = material.existencias.find((existencia) => existencia.ubicacion === origen)?.cantidad || 0;
        const destinos = this.ubicacionesOrdenadas()
            .filter((opcion) => opcion.id !== origen)
            .map((opcion) => ({valor: opcion.id, texto: opcion.ruta}));
        if (destinos.length === 0) {
            alert(idioma.texto("inventario.sin_destino"));
            return;
        }
        this.pedirCantidad(idioma.texto("inventario.mover_material"),
            idioma.texto("inventario.mover_desde", {nombre: material.nombre, origen: this.ruta(origen), hay}),
            hay, destinos)
            .then((respuesta) => respuesta && this.enviarMovimiento(material, origen, respuesta.destino, respuesta.cantidad));
    }

    enviarMovimiento(material, origen, destino, cantidad) {
        return this.enviar("mover_material", {material: material.id, origen, destino, cantidad})
            .then(() => this.render())
            .catch((error) => alert(error.message));
    }

    moverUbicacion(id, nuevoPadre) {
        const ubicacion = this.ubicacion(id);
        if (!ubicacion || ubicacion.padre === nuevoPadre) {
            return;
        }
        this.enviar("guardar_ubicacion", {id, nombre: ubicacion.nombre, padre: nuevoPadre || ""})
            .then(() => this.render())
            .catch((error) => alert(error.message));
    }

    // Cuadro para elegir cuántas unidades (y, si se pasan destinos, a dónde). Devuelve una
    // promesa con {cantidad, destino} o null si se cancela.
    // Sin máximo (null) no hay deslizador. «inicial»: valor propuesto (por defecto, el máximo).
    pedirCantidad(titulo, texto, maximo, destinos = null, inicial = maximo) {
        return new Promise((resolver) => {
            const {formulario, cerrar} = this.abrirModal(titulo);
            formulario.appendChild(this.parrafo(texto, "ayuda-inventario"));
            const selector = destinos ? this.campoSelector(formulario, idioma.texto("inventario.a_donde"), destinos, destinos[0].valor) : null;
            const grupo = document.createElement("div");
            grupo.className = "campo campo-cantidad-mover";
            const etiqueta = document.createElement("label");
            const textoEtiqueta = document.createElement("span");
            textoEtiqueta.className = "texto-etiqueta";
            textoEtiqueta.textContent = maximo === null ? idioma.texto("inventario.cantidad") : idioma.texto("inventario.cantidad_rango", {maximo});
            etiqueta.appendChild(textoEtiqueta);
            const numero = document.createElement("input");
            numero.type = "number";
            numero.min = 1;
            numero.step = 1;
            numero.value = inicial;
            numero.required = true;
            etiqueta.appendChild(numero);
            grupo.appendChild(etiqueta);
            if (maximo !== null) {
                numero.max = maximo;
                const deslizador = document.createElement("input");
                deslizador.type = "range";
                deslizador.min = 1;
                deslizador.max = maximo;
                deslizador.value = inicial;
                deslizador.setAttribute("aria-hidden", "true");
                deslizador.tabIndex = -1;
                deslizador.oninput = () => {
                    numero.value = deslizador.value;
                };
                numero.oninput = () => {
                    deslizador.value = numero.value;
                };
                grupo.appendChild(deslizador);
            }
            formulario.appendChild(grupo);
            const terminar = (valor) => {
                cerrar();
                resolver(valor);
            };
            this.accionesFormulario(formulario, () => terminar(null), () => {
                const cantidad = Math.min(maximo ?? Infinity, Math.max(1, parseInt(numero.value, 10) || 0));
                terminar({cantidad, destino: selector?.value});
                return Promise.resolve();
            }, idioma.texto("inventario.aceptar"));
            numero.focus();
            numero.select();
        });
    }

    // ---------- Vista general ----------

    render() {
        if (this.alCambiar) {
            this.alCambiar();
            return;
        }
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-inventario";
        seccion.replaceChildren();

        const cabecera = document.createElement("div");
        cabecera.className = "cabecera-galeria";
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("menu.inventario");
        const pestanas = document.createElement("div");
        pestanas.className = "pestanas-inventario";
        pestanas.setAttribute("role", "tablist");
        [["inventario", idioma.texto("inventario.material_ubicaciones")], ["listas", idioma.texto("inventario.listas_material")]].forEach(([valor, texto]) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "boton " + (this.pestana === valor ? "boton-crear" : "boton-cancelar");
            boton.setAttribute("role", "tab");
            boton.setAttribute("aria-selected", String(this.pestana === valor));
            boton.textContent = texto;
            boton.onclick = () => {
                if (this.cambiosSinGuardar && !confirm(idioma.texto("inventario.salir_lista"))) {
                    return;
                }
                this.cambiosSinGuardar = false;
                this.pestana = valor;
                this.lista = null;
                this.render();
            };
            pestanas.appendChild(boton);
        });
        cabecera.appendChild(titulo);
        // E-26: exportar lo que se ve del inventario. E-96: a la altura del título, y las pestañas
        // debajo. En las listas no sale: cada una tiene su botón de imprimir.
        if (this.pestana === "inventario") {
            cabecera.appendChild(IngeriarExportacion.crearControles(
                (formato) => IngeriarExportacion.exportarInforme(formato, this.informeInventario())));
        }
        // E-98: a la izquierda, la vista; a la derecha, las pestañas, que no se mueven al cambiar.
        const barra = document.createElement("div");
        barra.className = "barra-inventario";
        if (this.pestana === "inventario") {
            barra.appendChild(this.crearSelectorVista());
        }
        barra.appendChild(pestanas);
        seccion.append(cabecera, barra);

        if (this.pestana === "inventario") {
            seccion.appendChild(this.renderPestanaInventario());
        } else if (this.lista) {
            seccion.appendChild(this.renderEditorLista());
        } else {
            seccion.appendChild(this.renderListas());
        }
        this.ajustarAnchos();
    }

    // Una caja con varias sububicaciones ocupa tantas columnas como sububicaciones tiene,
    // sin pasar de las que caben en su rejilla. Las columnas dependen del ancho, así que se
    // calcula con la página ya pintada (de fuera hacia dentro) y al cambiar el tamaño.
    ajustarAnchos() {
        const seccion = document.querySelector(this.contenedor);
        seccion?.querySelectorAll(".plano-inventario, .hijas-caja").forEach((rejilla) => {
            const columnas = getComputedStyle(rejilla).gridTemplateColumns.split(" ").length;
            Array.from(rejilla.children).forEach((caja) => {
                const necesarias = Number(caja.dataset.columnas || 1);
                caja.style.gridColumn = necesarias > 1 ? "span " + Math.min(necesarias, columnas) : "";
            });
        });
    }

    // ---------- Pestaña Inventario ----------

    renderInventario() {
        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-inventario";

        const arbol = document.createElement("section");
        arbol.className = "panel-inventario vista-superficie";
        const tituloArbol = document.createElement("h3");
        tituloArbol.textContent = idioma.texto("inventario.ubicaciones");
        const nuevaRaiz = this.boton(idioma.texto("inventario.anadir_ubicacion"), "boton-crear", () => this.formularioUbicacion(null, null));
        // Quita el filtro de ubicación. Sin filtro se ve todo: queda desactivado y en gris; con
        // filtro, con el color de acción (antes iba al revés y parecía activo cuando no servía).
        const todas = this.boton(idioma.texto("inventario.todo_material"), this.filtroUbicacion ? "boton-editar" : "boton-cancelar", () => {
            this.filtroUbicacion = null;
            this.render();
        });
        todas.disabled = !this.filtroUbicacion;
        todas.title = idioma.texto(this.filtroUbicacion ? "inventario.quitar_filtro" : "inventario.ya_todo");
        arbol.append(tituloArbol, nuevaRaiz, todas, this.crearArbol(null));
        if (this.inventario.ubicaciones.length === 0) {
            arbol.appendChild(this.parrafo(idioma.texto("inventario.empieza"), "sin-datos"));
        }

        rejilla.append(arbol, this.renderMateriales());
        return rejilla;
    }

    crearArbol(padre) {
        const lista = document.createElement("ul");
        lista.className = "arbol-ubicaciones";
        this.hijas(padre).forEach((ubicacion) => {
            const elemento = document.createElement("li");
            const fila = document.createElement("div");
            fila.className = "nodo-ubicacion" + (this.filtroUbicacion === ubicacion.id ? " activo" : "");
            // Pulsar la ubicación seleccionada quita el filtro, como el botón «Todo el material».
            const seleccionada = this.filtroUbicacion === ubicacion.id;
            const nombre = this.boton(ubicacion.nombre, "nombre-ubicacion", () => {
                this.filtroUbicacion = seleccionada ? null : ubicacion.id;
                this.render();
            });
            nombre.title = seleccionada
                ? idioma.texto("inventario.quitar_filtro")
                : idioma.texto("inventario.ver_material_de", {ruta: this.ruta(ubicacion.id)});
            nombre.setAttribute("aria-pressed", String(seleccionada));
            const acciones = document.createElement("span");
            acciones.className = "acciones-ubicacion";
            acciones.append(
                this.botonIcono("anadir", "boton-mini", () => this.formularioUbicacion(null, ubicacion.id), idioma.texto("inventario.anadir_dentro", {nombre: ubicacion.nombre})),
                this.botonIcono("editar", "boton-mini", () => this.formularioUbicacion(ubicacion, ubicacion.padre), idioma.texto("inventario.renombrar_mover", {nombre: ubicacion.nombre})),
                this.botonIcono("cerrar", "boton-mini boton-mini-borrar", () => this.borrarUbicacion(ubicacion), idioma.texto("inventario.borrar_nombre", {nombre: ubicacion.nombre}))
            );
            fila.append(nombre, acciones);
            elemento.appendChild(fila);
            if (this.hijas(ubicacion.id).length > 0) {
                elemento.appendChild(this.crearArbol(ubicacion.id));
            }
            lista.appendChild(elemento);
        });
        return lista;
    }

    renderMateriales() {
        const panel = document.createElement("section");
        panel.className = "panel-inventario vista-superficie";
        const titulo = document.createElement("h3");
        titulo.textContent = this.filtroUbicacion
            ? idioma.texto("inventario.material_en", {ruta: this.ruta(this.filtroUbicacion)})
            : idioma.texto("inventario.todo_material");

        const herramientas = document.createElement("div");
        herramientas.className = "filtros-tabla";
        const buscador = document.createElement("input");
        buscador.type = "search";
        buscador.className = "buscador-tabla";
        buscador.placeholder = idioma.texto("inventario.buscar_material");
        buscador.value = this.busqueda;
        buscador.setAttribute("aria-label", idioma.texto("inventario.buscar_material_aria"));
        const nuevo = this.boton(idioma.texto("inventario.anadir_material"), "boton-crear", () => this.formularioMaterial(null));
        herramientas.append(buscador, nuevo);

        const contenedorTabla = document.createElement("div");
        const pintarTabla = () => contenedorTabla.replaceChildren(this.crearTablaMateriales());
        buscador.oninput = () => {
            this.busqueda = buscador.value;
            pintarTabla();
        };
        pintarTabla();
        panel.append(titulo, herramientas, contenedorTabla);
        return panel;
    }

    materialesFiltrados() {
        return this.datos.buscar(this.busqueda, this.filtroUbicacion);
    }

    crearTablaMateriales() {
        const materiales = this.materialesFiltrados();
        if (materiales.length === 0) {
            return this.parrafo(idioma.texto("inventario.sin_coincidencias"), "sin-datos");
        }
        const tabla = document.createElement("table");
        tabla.className = "tabla-inventario";
        const cabecera = document.createElement("tr");
        [idioma.texto("inventario.columna_material"), idioma.texto("inventario.columna_total"), idioma.texto("inventario.columna_donde"), ""].forEach((texto) => {
            const celda = document.createElement("th");
            celda.textContent = texto;
            cabecera.appendChild(celda);
        });
        tabla.appendChild(cabecera);
        materiales.forEach((material) => {
            const fila = document.createElement("tr");
            const nombre = document.createElement("td");
            nombre.textContent = material.nombre;
            if (material.notas) {
                nombre.appendChild(this.parrafo(material.notas, "nota-material"));
            }
            const total = document.createElement("td");
            total.textContent = this.total(material) + " " + material.unidad;
            const donde = document.createElement("td");
            const lista = document.createElement("ul");
            lista.className = "lista-existencias";
            material.existencias.filter((existencia) => existencia.cantidad > 0).forEach((existencia) => {
                const elemento = document.createElement("li");
                elemento.textContent = this.ruta(existencia.ubicacion) + ": " + existencia.cantidad;
                lista.appendChild(elemento);
            });
            donde.appendChild(lista);
            const acciones = document.createElement("td");
            acciones.className = "acciones";
            acciones.append(
                this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioMaterial(material)),
                this.boton(idioma.texto("comun.borrar"), "boton-borrar", () => {
                    if (confirm(idioma.texto("inventario.confirmar_borrar_material", {nombre: material.nombre}))) {
                        this.enviar("borrar_material", {id: material.id}).then(() => this.render())
                            .catch((error) => alert(error.message));
                    }
                })
            );
            fila.append(nombre, total, donde, acciones);
            tabla.appendChild(fila);
        });
        return tabla;
    }

    formularioUbicacion(ubicacion, padre) {
        const {formulario, cerrar} = this.abrirModal(idioma.texto(ubicacion ? "inventario.editar_ubicacion" : "inventario.nueva_ubicacion"));
        const nombre = this.campoTexto(formulario, idioma.texto("inventario.nombre"), ubicacion?.nombre || "", true);
        const selector = this.campoSelector(formulario, idioma.texto("inventario.dentro_de"), [
            {valor: "", texto: idioma.texto("inventario.ninguna_principal")},
            ...this.ubicacionesOrdenadas()
                .filter((opcion) => !ubicacion || !this.descendientes(ubicacion.id).includes(opcion.id))
                .map((opcion) => ({valor: opcion.id, texto: opcion.ruta}))
        ], padre || "");
        this.accionesFormulario(formulario, cerrar, () => this.enviar("guardar_ubicacion", {
            id: ubicacion?.id,
            nombre: nombre.value,
            padre: selector.value
        }).then(() => {
            cerrar();
            this.render();
        }));
        nombre.focus();
    }

    borrarUbicacion(ubicacion) {
        if (!confirm(idioma.texto("inventario.confirmar_borrar_ubicacion", {ruta: this.ruta(ubicacion.id)}))) {
            return;
        }
        this.enviar("borrar_ubicacion", {id: ubicacion.id})
            .then(() => {
                if (this.filtroUbicacion === ubicacion.id) {
                    this.filtroUbicacion = null;
                }
                this.render();
            })
            .catch((error) => alert(error.message));
    }

    formularioMaterial(material) {
        const {formulario, cerrar} = this.abrirModal(idioma.texto(material ? "inventario.editar_material" : "inventario.nuevo_material"));
        const nombre = this.campoTexto(formulario, idioma.texto("inventario.nombre"), material?.nombre || "", true);
        const unidad = this.campoTexto(formulario, idioma.texto("inventario.columna_unidad"),
            // «uds» es el valor que se guarda por defecto, no un texto que se muestre traducido.
            material?.unidad || "uds", false);
        const notas = this.campoTexto(formulario, idioma.texto("inventario.notas"), material?.notas || "", false);

        const grupo = document.createElement("fieldset");
        grupo.className = "campo campo-existencias";
        const leyenda = document.createElement("legend");
        leyenda.textContent = idioma.texto("inventario.donde_cuanto");
        const filas = document.createElement("div");
        filas.className = "filas-existencias";
        const opciones = this.ubicacionesOrdenadas().map((opcion) => ({valor: opcion.id, texto: opcion.ruta}));
        const anadirFila = (ubicacion = "", cantidad = 0) => {
            const fila = document.createElement("div");
            fila.className = "fila-existencia";
            const selector = document.createElement("select");
            selector.setAttribute("aria-label", idioma.texto("inventario.ubicacion"));
            opciones.forEach((opcion) => {
                const elemento = document.createElement("option");
                elemento.value = opcion.valor;
                elemento.textContent = opcion.texto;
                selector.appendChild(elemento);
            });
            selector.value = ubicacion || opciones[0]?.valor || "";
            const numero = document.createElement("input");
            numero.type = "number";
            numero.min = 0;
            numero.step = 1;
            numero.value = cantidad;
            numero.setAttribute("aria-label", idioma.texto("inventario.cantidad"));
            fila.append(selector, numero, this.botonIcono("cerrar", "boton-mini boton-mini-borrar", () => fila.remove(), idioma.texto("inventario.quitar_ubicacion")));
            filas.appendChild(fila);
        };
        (material?.existencias || []).forEach((existencia) => anadirFila(existencia.ubicacion, existencia.cantidad));
        if (!material && opciones.length > 0) {
            anadirFila(this.filtroUbicacion || "", 1);
        }
        grupo.append(leyenda, filas);
        if (opciones.length > 0) {
            grupo.appendChild(this.boton(idioma.texto("inventario.otra_ubicacion"), "boton-cancelar", () => anadirFila()));
        } else {
            grupo.appendChild(this.parrafo(idioma.texto("inventario.crea_ubicacion"), "sin-datos"));
        }
        formulario.appendChild(grupo);

        this.accionesFormulario(formulario, cerrar, () => this.enviar("guardar_material", {
            id: material?.id,
            nombre: nombre.value,
            unidad: unidad.value,
            notas: notas.value,
            existencias: Array.from(filas.children).map((fila) => ({
                ubicacion: fila.querySelector("select").value,
                cantidad: fila.querySelector("input").value
            }))
        }).then(() => {
            cerrar();
            this.render();
        }));
        nombre.focus();
    }

    // ---------- Pestaña Listas ----------

    renderListas() {
        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-inventario rejilla-listas";
        [[false, idioma.texto("inventario.listas"), idioma.texto("inventario.listas_ayuda")],
            [true, idioma.texto("inventario.plantillas"), idioma.texto("inventario.plantillas_ayuda")]]
            .forEach(([esPlantilla, titulo, ayuda]) => {
                const panel = document.createElement("section");
                panel.className = "panel-inventario vista-superficie";
                const encabezado = document.createElement("h3");
                encabezado.textContent = titulo;
                panel.append(encabezado, this.parrafo(ayuda, "ayuda-inventario"));
                if (!esPlantilla) {
                    panel.appendChild(this.boton(idioma.texto("inventario.nueva_lista"), "boton-crear", () => this.abrirLista({
                        id: null, nombre: "", es_plantilla: false, origen: null, lineas: [], compras: []
                    })));
                }
                const elementos = this.listas.filter((lista) => Boolean(lista.es_plantilla) === esPlantilla)
                    .sort((a, b) => String(b.actualizada).localeCompare(String(a.actualizada)));
                if (elementos.length === 0) {
                    panel.appendChild(this.parrafo(esPlantilla
                        ? idioma.texto("inventario.sin_plantillas")
                        : idioma.texto("inventario.sin_listas"), "sin-datos"));
                }
                elementos.forEach((lista) => panel.appendChild(this.crearTarjetaLista(lista)));
                rejilla.appendChild(panel);
            });
        return rejilla;
    }

    crearTarjetaLista(lista) {
        const tarjeta = document.createElement("article");
        tarjeta.className = "tarjeta-lista";
        const nombre = document.createElement("strong");
        nombre.textContent = lista.nombre;
        const detalle = document.createElement("small");
        const origen = this.listas.find((otra) => otra.id === lista.origen);
        detalle.textContent = [
            idioma.texto("inventario.materiales", {n: lista.lineas.length}),
            // E-51: lo que ya se ha cogido, si se ha empezado a recoger.
            !lista.es_plantilla && this.datos.enRecogida(lista)
                ? idioma.texto("inventario.recogido", this.datos.progreso(this.datos.copiaDeTrabajo(lista))) : null,
            this.formatearFecha(lista.actualizada),
            lista.actualizada_por,
            origen ? idioma.texto("inventario.basada_en", {nombre: origen.nombre}) : null
        ].filter(Boolean).join(" · ");
        const acciones = document.createElement("div");
        acciones.className = "acciones-lista";
        acciones.appendChild(this.boton(idioma.texto("inventario.abrir"), "boton-editar", () => this.abrirLista(structuredClone(lista))));
        if (lista.es_plantilla) {
            acciones.appendChild(this.boton(idioma.texto("inventario.usar_salida"), "boton-crear", () => this.copiar(lista, false)));
        }
        acciones.appendChild(this.boton(idioma.texto("comun.borrar"), "boton-borrar", () => {
            if (confirm(idioma.texto("inventario.confirmar_borrar_lista", {nombre: lista.nombre}))) {
                this.enviar("borrar_lista", {id: lista.id}).then(() => this.render())
                    .catch((error) => alert(error.message));
            }
        }));
        tarjeta.append(nombre, detalle, acciones);
        return tarjeta;
    }

    copiar(lista, esPlantilla) {
        const nombre = prompt(
            idioma.texto(esPlantilla ? "inventario.nombre_plantilla" : "inventario.nombre_lista_ejemplo"),
            esPlantilla ? lista.nombre : lista.nombre + " " + new Date().getFullYear()
        );
        if (!nombre) {
            return Promise.resolve();
        }
        return this.enviar("copiar_lista", {id: lista.id, nombre, es_plantilla: esPlantilla})
            .then((respuesta) => {
                const nueva = this.listas.find((elemento) => elemento.id === respuesta.id);
                this.abrirLista(structuredClone(nueva));
            })
            .catch((error) => alert(error.message));
    }

    abrirLista(lista) {
        // El reparto se recalcula al abrir con lo que hay ahora en el inventario.
        this.lista = this.datos.copiaDeTrabajo(lista);
        this.cambiosSinGuardar = false;
        this.render();
    }

    lineaDe(materialId) {
        return this.datos.lineaDe(this.lista, materialId);
    }

    cogido(linea) {
        return this.datos.cogido(linea);
    }

    aComprar(linea) {
        return this.datos.aComprar(linea);
    }

    // Lo que la lista ya coge de un material en una ubicación.
    yaCogido(materialId, ubicacionId) {
        return Number(this.lineaDe(materialId)?.tomas.find((toma) => toma.ubicacion === ubicacionId)?.cantidad || 0);
    }

    repartir(linea) {
        this.datos.repartir(linea);
    }

    // Arrastrar una ficha a la lista (o «→»): pregunta cuántos se necesitan y esa
    // ubicación pasa a ser la primera de la que se coge.
    mover(materialId, ubicacionId) {
        const material = this.material(materialId);
        if (!material) {
            return;
        }
        const linea = this.lineaDe(materialId);
        const hay = material.existencias.find((existencia) => existencia.ubicacion === ubicacionId)?.cantidad || 0;
        this.pedirCantidad(idioma.texto(linea ? "inventario.cambiar_necesario" : "inventario.anadir_lista"),
            idioma.texto("inventario.cuantos_necesitais", {nombre: material.nombre, ruta: this.ruta(ubicacionId), hay}),
            null, null, linea ? Number(linea.necesarios) || 1 : Math.max(1, hay))
            .then((respuesta) => respuesta && this.necesitar(material, respuesta.cantidad, ubicacionId));
    }

    necesitar(material, cantidad, ubicacionId = null) {
        this.datos.necesitar(this.lista, material, cantidad, ubicacionId);
        this.cambiosSinGuardar = true;
        this.render();
    }

    renderEditorLista() {
        const contenedor = document.createElement("div");
        contenedor.className = "editor-lista";

        const barra = document.createElement("div");
        barra.className = "filtros-tabla barra-lista";
        const nombre = document.createElement("input");
        nombre.type = "text";
        nombre.className = "nombre-lista";
        nombre.placeholder = idioma.texto("inventario.nombre_lista");
        nombre.value = this.lista.nombre;
        nombre.setAttribute("aria-label", idioma.texto("inventario.nombre_lista"));
        nombre.oninput = () => {
            this.lista.nombre = nombre.value;
            this.cambiosSinGuardar = true;
        };
        barra.appendChild(nombre);
        if (this.lista.es_plantilla) {
            barra.appendChild(this.parrafo(idioma.texto("inventario.plantilla"), "etiqueta-plantilla"));
        }
        barra.append(
            this.boton(idioma.texto("comun.guardar"), "boton-crear", () => this.guardarLista()),
            this.boton(idioma.texto(this.lista.es_plantilla ? "inventario.guardar_version" : "inventario.guardar_plantilla"),
                "boton-editar", () => this.guardarLista().then((guardada) => guardada && this.copiar(guardada, true))),
            this.boton(idioma.texto("inventario.documento_imprimir"), "boton-descargar", () => this.imprimir()),
            this.boton(idioma.texto("inventario.volver"), "boton-cancelar", () => {
                if (this.cambiosSinGuardar && !confirm(idioma.texto("inventario.salir_sin_guardar"))) {
                    return;
                }
                this.lista = null;
                this.cambiosSinGuardar = false;
                this.render();
            })
        );
        if (this.lista.es_plantilla && this.lista.id) {
            barra.appendChild(this.boton(idioma.texto("inventario.usar_salida"), "boton-crear", () => this.copiar(this.lista, false)));
        }
        contenedor.appendChild(barra);

        const rejilla = document.createElement("div");
        rejilla.className = "rejilla-inventario rejilla-editor";
        rejilla.append(this.renderDisponible(), this.renderLlevamos());
        contenedor.appendChild(rejilla);
        return contenedor;
    }

    // Panel izquierdo: lo que hay y dónde, como plano. Las fichas muestran lo que queda
    // después de lo que coge la lista.
    renderDisponible() {
        const panel = document.createElement("section");
        panel.className = "panel-inventario vista-superficie";
        const titulo = document.createElement("h3");
        titulo.textContent = idioma.texto("inventario.lo_que_hay");
        const buscador = this.buscadorPlano();
        const plano = this.crearPlano("lista");
        buscador.oninput = () => {
            this.busqueda = buscador.value;
            this.marcarBusqueda(plano);
        };
        panel.append(titulo,
            this.parrafo(idioma.texto("inventario.ayuda_disponible"), "ayuda-inventario"),
            buscador, plano);
        return panel;
    }

    // Panel derecho: lo que necesitamos (se escribe), de dónde se coge y qué hay que
    // comprar (se calculan solos).
    renderLlevamos() {
        const panel = document.createElement("section");
        panel.className = "panel-inventario vista-superficie zona-llevamos";
        this.zonaSoltar(panel, (arrastre) => arrastre.tipo === "material",
            (arrastre) => this.mover(arrastre.material, arrastre.ubicacion));

        const tituloNecesitamos = document.createElement("h3");
        tituloNecesitamos.textContent = idioma.texto("inventario.lo_que_necesitamos");
        panel.append(tituloNecesitamos, this.crearAnadir());
        const tenemos = document.createElement("div");
        const comprar = document.createElement("div");
        tenemos.className = comprar.className = "bloque-calculado";
        // Al cambiar una cantidad solo se repintan los bloques calculados (no se pierde el foco).
        const pintar = () => {
            tenemos.replaceChildren(...this.bloqueTenemos());
            comprar.replaceChildren(...this.bloqueComprar());
        };
        if (this.lista.lineas.length === 0 && this.lista.compras.length === 0) {
            panel.appendChild(this.parrafo(idioma.texto("inventario.lista_vacia"), "sin-datos"));
        }
        this.lista.lineas.forEach((linea, indice) => {
            const material = this.material(linea.material);
            panel.appendChild(this.crearNecesidad(linea.nombre, material ? "" : idioma.texto("inventario.ya_no_esta"),
                linea.necesarios, (valor) => {
                    linea.necesarios = valor;
                    this.repartir(linea);
                    pintar();
                }, () => this.lista.lineas.splice(indice, 1)));
        });
        this.lista.compras.forEach((compra, indice) => {
            panel.appendChild(this.crearNecesidad(compra.nombre, idioma.texto("inventario.no_esta"), compra.cantidad, (valor) => {
                compra.cantidad = valor;
                pintar();
            }, () => this.lista.compras.splice(indice, 1)));
        });

        const tituloTenemos = document.createElement("h3");
        tituloTenemos.textContent = idioma.texto("inventario.tenemos_donde");
        const tituloComprar = document.createElement("h3");
        tituloComprar.textContent = idioma.texto("inventario.hay_que_comprar");
        panel.append(tituloTenemos, tenemos, tituloComprar, comprar);
        pintar();
        return panel;
    }

    // Añadir escribiendo: si el nombre es de un material del inventario se reparte; si no,
    // va directo a comprar.
    crearAnadir() {
        const formulario = document.createElement("form");
        formulario.className = "anadir-lista";
        const nombre = document.createElement("input");
        nombre.type = "text";
        nombre.placeholder = idioma.texto("inventario.material_necesario");
        nombre.setAttribute("aria-label", idioma.texto("inventario.material_necesario_aria"));
        nombre.setAttribute("list", "materiales-inventario");
        const sugerencias = document.createElement("datalist");
        sugerencias.id = "materiales-inventario";
        this.inventario.materiales
            .map((material) => material.nombre)
            .sort((a, b) => a.localeCompare(b, idioma.local()))
            .forEach((texto) => {
                const opcion = document.createElement("option");
                opcion.value = texto;
                sugerencias.appendChild(opcion);
            });
        const cantidad = document.createElement("input");
        cantidad.type = "number";
        cantidad.min = 1;
        cantidad.step = 1;
        cantidad.value = 1;
        cantidad.className = "campo-cantidad";
        cantidad.setAttribute("aria-label", idioma.texto("inventario.cuantos"));
        const anadir = document.createElement("button");
        anadir.type = "submit";
        anadir.className = "boton boton-crear";
        anadir.textContent = idioma.texto("inventario.anadir");
        formulario.append(nombre, sugerencias, cantidad, anadir);
        formulario.onsubmit = (envio) => {
            envio.preventDefault();
            const texto = nombre.value.trim();
            const numero = Math.max(1, parseInt(cantidad.value, 10) || 0);
            if (!texto) {
                nombre.focus();
                return;
            }
            const minusculas = texto.toLowerCase();
            const material = this.inventario.materiales.find((elemento) => elemento.nombre.toLowerCase() === minusculas);
            if (material) {
                // Si ya estaba en la lista, se suma.
                this.necesitar(material, Number(this.lineaDe(material.id)?.necesarios || 0) + numero);
                return;
            }
            const compra = this.lista.compras.find((elemento) => elemento.nombre.toLowerCase() === minusculas);
            if (compra) {
                compra.cantidad = Number(compra.cantidad) + numero;
            } else {
                this.lista.compras.push({nombre: texto, cantidad: numero});
            }
            this.cambiosSinGuardar = true;
            this.render();
        };
        return formulario;
    }

    crearNecesidad(nombre, nota, valor, alCambiar, alQuitar) {
        const fila = document.createElement("div");
        fila.className = "fila-necesidad";
        const texto = document.createElement("span");
        texto.className = "nombre-necesidad";
        texto.textContent = nombre;
        if (nota) {
            const detalle = document.createElement("small");
            detalle.textContent = nota;
            texto.appendChild(detalle);
        }
        const etiqueta = document.createElement("label");
        etiqueta.className = "etiqueta-necesarios";
        etiqueta.append(idioma.texto("inventario.necesarios") + " ", this.campoNumero(valor, idioma.texto("inventario.necesarios_de", {nombre}), alCambiar));
        fila.append(texto, etiqueta, this.botonIcono("cerrar", "boton-mini boton-mini-borrar", () => {
            alQuitar();
            this.cambiosSinGuardar = true;
            this.render();
        }, idioma.texto("inventario.quitar_de_lista", {nombre})));
        return fila;
    }

    // De dónde se coge cada material (calculado).
    bloqueTenemos() {
        const lineas = this.lista.lineas.filter((linea) => linea.tomas.length > 0);
        if (lineas.length === 0) {
            return [this.parrafo(idioma.texto("inventario.nada_inventario"), "sin-datos")];
        }
        return lineas.map((linea) => {
            const bloque = document.createElement("div");
            bloque.className = "linea-lista";
            const cabecera = document.createElement("div");
            cabecera.className = "cabecera-linea";
            const nombre = document.createElement("strong");
            nombre.textContent = idioma.texto("inventario.cogido_de", {
                nombre: linea.nombre,
                cogido: this.cogido(linea),
                necesarios: linea.necesarios
            });
            cabecera.appendChild(nombre);
            if (linea.preferidas.length > 0) {
                cabecera.appendChild(this.boton(idioma.texto("inventario.reparto_automatico"), "boton-mini", () => {
                    linea.preferidas = [];
                    this.repartir(linea);
                    this.cambiosSinGuardar = true;
                    this.render();
                }, idioma.texto("inventario.repartir", {nombre: linea.nombre})));
            }
            const lista = document.createElement("ul");
            lista.className = "lista-tomas";
            linea.tomas.forEach((toma) => {
                const elemento = document.createElement("li");
                const texto = idioma.texto("inventario.coger", {cantidad: toma.cantidad, ruta: this.ruta(toma.ubicacion)});
                const clave = this.datos.claveCoger(linea.material, toma.ubicacion);
                elemento.appendChild(this.marcable() ? this.casillaMarca(texto, clave) : document.createTextNode(texto));
                if (linea.preferidas.includes(toma.ubicacion)) {
                    const elegida = document.createElement("small");
                    elegida.textContent = " · " + idioma.texto("inventario.elegida");
                    elemento.appendChild(elegida);
                }
                lista.appendChild(elemento);
            });
            bloque.append(cabecera, lista);
            return bloque;
        });
    }

    // Lo que falta (más de lo que hay) y lo que no está en el inventario (calculado).
    bloqueComprar() {
        const filas = this.datos.compras(this.lista);
        if (filas.length === 0) {
            return [this.parrafo(idioma.texto("inventario.nada_comprar"), "sin-datos")];
        }
        return filas.map((compra) => {
            const {nombre, cantidad, motivo} = compra;
            const fila = document.createElement("div");
            fila.className = "fila-comprar";
            const texto = document.createElement("span");
            texto.appendChild(this.marcable()
                ? this.casillaMarca(nombre, this.datos.claveComprar(compra))
                : document.createTextNode(nombre));
            const detalle = document.createElement("small");
            detalle.textContent = motivo;
            texto.appendChild(detalle);
            const numero = document.createElement("strong");
            numero.textContent = String(cantidad);
            fila.append(texto, numero);
            return fila;
        });
    }

    // ---------- Marcas de recogida (E-51) ----------

    // Solo una lista de una salida ya guardada se marca (las plantillas no).
    marcable() {
        return Boolean(this.lista?.id) && !this.lista.es_plantilla;
    }

    // Casilla con su texto. Se guarda al momento, sin «Guardar»; con cambios sin guardar en
    // la lista, primero hay que guardarlos. Marcada, dice quién la marcó.
    casillaMarca(texto, clave) {
        const marca = this.datos.marca(this.lista, clave);
        const etiqueta = document.createElement("label");
        etiqueta.className = "casilla-recogida" + (marca ? " marcada" : "");
        const casilla = document.createElement("input");
        casilla.type = "checkbox";
        casilla.checked = Boolean(marca);
        const nombre = document.createElement("span");
        nombre.className = "texto-casilla";
        nombre.textContent = texto;
        etiqueta.append(casilla, nombre);
        if (marca) {
            const quien = document.createElement("small");
            quien.textContent = idioma.texto("inventario.marcado_por", {nombre: marca.por});
            etiqueta.appendChild(quien);
        }
        casilla.onchange = () => {
            if (this.cambiosSinGuardar) {
                casilla.checked = !casilla.checked;
                alert(idioma.texto("inventario.guarda_para_marcar"));
                return;
            }
            casilla.disabled = true;
            this.datos.marcar(this.lista, clave, casilla.checked)
                .then((guardada) => {
                    this.lista = this.datos.copiaDeTrabajo(guardada);
                })
                .catch((error) => alert(error.message))
                .finally(() => this.render());
        };
        return etiqueta;
    }

    guardarLista() {
        if (!this.lista.nombre.trim()) {
            alert(idioma.texto("inventario.pon_nombre"));
            return Promise.resolve(null);
        }
        return this.enviar("guardar_lista", this.lista)
            .then((respuesta) => {
                const guardada = this.listas.find((lista) => lista.id === respuesta.id);
                this.lista = structuredClone(guardada);
                this.cambiosSinGuardar = false;
                this.render();
                return guardada;
            })
            .catch((error) => {
                alert(error.message);
                return null;
            });
    }

    // Documento para imprimir o guardar en PDF: qué coger agrupado por ubicación y qué comprar.
    // E-26: se imprime directamente, sin la pestaña intermedia, con el mismo formato.
    imprimir() {
        IngeriarExportacion.imprimirInforme(this.informeLista());
    }

    // El documento de la lista (E-51: también lo imprime el móvil).
    informeLista() {
        const titulo = this.lista.nombre || idioma.texto("inventario.lista_material");
        const columnas = (primera) => ["✓", primera, idioma.texto("inventario.cantidad")];
        const clases = ["casilla", "", "numero"];

        // Qué coger, agrupado por ubicación para recogerlo de una vez.
        const porUbicacion = {};
        this.lista.lineas.forEach((linea) => linea.tomas.forEach((toma) => {
            if (Number(toma.cantidad) > 0) {
                const marcada = this.datos.marca(this.lista, this.datos.claveCoger(linea.material, toma.ubicacion));
                (porUbicacion[this.ruta(toma.ubicacion)] ??= []).push([marcada ? "☑" : "☐", linea.nombre, String(toma.cantidad)]);
            }
        }));
        const coger = Object.keys(porUbicacion).sort((a, b) => a.localeCompare(b, idioma.local()))
            .map((ruta) => ({titulo: ruta, columnas: columnas(idioma.texto("inventario.columna_material")), filas: porUbicacion[ruta], clases}));

        // E-51: lo ya cogido o comprado sale marcado (☑).
        const casilla = (compra) => this.datos.marca(this.lista, this.datos.claveComprar(compra)) ? "☑" : "☐";
        const compras = [
            ...this.lista.lineas.filter((linea) => this.aComprar(linea) > 0)
                .map((linea) => [casilla({material: linea.material}), linea.nombre, String(this.aComprar(linea))]),
            ...this.lista.compras.filter((compra) => compra.nombre.trim())
                .map((compra) => [casilla(compra), compra.nombre, String(compra.cantidad)])
        ];

        return {
            titulo,
            subtitulo: idioma.texto("inventario.generada", {fecha: idioma.fecha(new Date())}),
            secciones: [
                {titulo: idioma.texto("inventario.hay_que_coger"), vacio: idioma.texto("inventario.nada"), tablas: coger},
                {
                    titulo: idioma.texto("inventario.hay_que_comprar"),
                    vacio: idioma.texto("inventario.nada"),
                    tablas: compras.length ? [{columnas: columnas(idioma.texto("inventario.que")), filas: compras, clases}] : []
                }
            ]
        };
    }

    // ---------- Piezas de interfaz ----------

    // E-50: botón de un solo icono (nucleo/iconos.js); la etiqueta es su nombre accesible.
    botonIcono(icono, clase, accion, etiqueta) {
        return iconos.ponerEn(this.boton("", clase, accion, etiqueta), icono);
    }

    boton(texto, clase, accion, etiqueta) {
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "boton " + clase;
        boton.textContent = texto;
        if (etiqueta) {
            boton.setAttribute("aria-label", etiqueta);
            boton.title = etiqueta;
        }
        boton.onclick = accion;
        return boton;
    }

    parrafo(texto, clase) {
        const parrafo = document.createElement("p");
        parrafo.className = clase;
        parrafo.textContent = texto;
        return parrafo;
    }

    campoNumero(valor, etiqueta, alCambiar) {
        const campo = document.createElement("input");
        campo.type = "number";
        campo.min = 0;
        campo.step = 1;
        campo.className = "campo-cantidad";
        campo.value = valor;
        campo.setAttribute("aria-label", etiqueta);
        campo.oninput = () => {
            alCambiar(Math.max(0, parseInt(campo.value, 10) || 0));
            this.cambiosSinGuardar = true;
        };
        return campo;
    }

    abrirModal(texto) {
        const modal = document.querySelector("#modal-formulario");
        const contenedor = document.querySelector("#contenedor-formulario");
        contenedor.replaceChildren();
        const titulo = this.utilidades.crearCabeceraModal(texto);
        const formulario = document.createElement("form");
        formulario.className = "formulario vista-superficie vista-formulario";
        contenedor.append(titulo, formulario);
        modal.hidden = false;
        document.body.classList.add("modal-abierto");
        const cerrar = () => {
            modal.hidden = true;
            contenedor.replaceChildren();
            document.body.classList.remove("modal-abierto");
        };
        return {formulario, cerrar};
    }

    campoTexto(formulario, texto, valor, obligatorio) {
        const grupo = document.createElement("div");
        grupo.className = "campo";
        const etiqueta = document.createElement("label");
        // E-40: el texto en su propio elemento, para que el asterisco de obligatorio vaya tras él.
        const textoEtiqueta = document.createElement("span");
        textoEtiqueta.className = "texto-etiqueta";
        textoEtiqueta.textContent = texto;
        etiqueta.appendChild(textoEtiqueta);
        const control = document.createElement("input");
        control.type = "text";
        control.value = valor;
        control.required = obligatorio;
        etiqueta.appendChild(control);
        grupo.appendChild(etiqueta);
        formulario.appendChild(grupo);
        return control;
    }

    campoSelector(formulario, texto, opciones, valor) {
        const grupo = document.createElement("div");
        grupo.className = "campo";
        const etiqueta = document.createElement("label");
        etiqueta.textContent = texto;
        const control = document.createElement("select");
        opciones.forEach((opcion) => {
            const elemento = document.createElement("option");
            elemento.value = opcion.valor;
            elemento.textContent = opcion.texto;
            control.appendChild(elemento);
        });
        control.value = valor;
        etiqueta.appendChild(control);
        grupo.appendChild(etiqueta);
        formulario.appendChild(grupo);
        return control;
    }

    accionesFormulario(formulario, cerrar, alGuardar, textoGuardar = idioma.texto("comun.guardar")) {
        const acciones = document.createElement("div");
        acciones.className = "acciones-formulario";
        const guardar = document.createElement("button");
        guardar.type = "submit";
        guardar.className = "boton boton-crear";
        guardar.textContent = textoGuardar;
        acciones.append(guardar, this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", cerrar));
        formulario.appendChild(acciones);
        this.utilidades.avisoObligatorios(formulario);
        formulario.onsubmit = (envio) => {
            envio.preventDefault();
            alGuardar().catch((error) => alert(error.message));
        };
    }

    // «12/03/2026» en castellano; el formato sigue al idioma (E-36).
    formatearFecha(fecha) {
        return fecha
            ? idioma.fecha(String(fecha).substring(0, 10), {day: "2-digit", month: "2-digit", year: "numeric"})
            : "";
    }
}
