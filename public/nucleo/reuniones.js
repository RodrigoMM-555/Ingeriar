// E-62 a E-67 y E-72: pantallas de Reuniones. Las piezas (cabecera, lista de puntos, detalle y
// formularios) las usa también el móvil (movil/reuniones.js), que las coloca en sus pantallas.
// Los botones solo salen si se puede; el servidor lo vuelve a comprobar.
class IngeriarReuniones {
    // Claves de las entradas del menú, en su orden (las mismas que en superapi.php).
    static PANTALLAS = ["reunion", "puntos", "actas"];
    // Código del bloque del menú que manda el servidor a quien puede verlo.
    static GRUPO_MENU = "_reuniones";

    // alCambiar: qué hacer después de guardar o borrar (por defecto, volver a pintar la vista).
    constructor({utilidades, datos, contenedor, alCambiar = null}) {
        this.utilidades = utilidades;
        this.datos = datos;
        this.contenedor = contenedor;
        this.alCambiar = alCambiar || (() => this.cargar("reunion"));
        // Punto recién creado, al que se va al pintarlo.
        this.idPunto = null;
        // Hacia dónde se desliza la pantalla la próxima vez que se pinte (0 = no se desliza).
        this.direccion = 0;
        this.tareas = new IngeriarTareasReunion(this);
        this.adjuntos = new IngeriarAdjuntosReunion(this);
        this.encuestas = new IngeriarEncuestasReunion(this);
        this.actas = new IngeriarActasReunion(this);
        this.apartados = new IngeriarApartadosReunion(this);
        // El punto elegido en el índice sigue señalado hasta que la persona hace otra cosa.
        this.elegido = null;
        ["wheel", "touchmove", "pointerdown", "keydown"].forEach((tipo) => document.addEventListener(tipo, () => {
            this.elegido = null;
        }, {capture: true, passive: true}));
        // E-97: descarga la reunión para el calendario de cada uno (lo pone codigo.js).
        this.alLlevarCalendario = null;
        // Cómo se abre una reunión desde los archivos (lo cambia el móvil).
        this.abrirReunion = (id) => {
            this.datos.idReunion = id;
            document.querySelector('#entidades a[data-clave="reunion"]')?.click();
        };
    }

    puedeGestionar() {
        return this.utilidades.tienePermiso("reuniones.gestionar");
    }

    cargar(pantalla) {
        if (pantalla === "reunion") {
            return this.datos.cargarReunion().then(() => this.render());
        }
        return this.actas.pintar(this.preparar(pantalla), pantalla);
    }

    // Vacía la vista y pone el título. Devuelve la sección.
    preparar(pantalla) {
        const seccion = document.querySelector(this.contenedor);
        seccion.className = "vista vista-reuniones";
        seccion.replaceChildren(this.crear("h2", "", idioma.texto("menu." + pantalla)));
        return seccion;
    }

    // E-75: a la izquierda, el índice de los puntos; a la derecha, todos seguidos.
    render() {
        this.pintarReunion(this.columnas?.isConnected ? this.columnas.parentElement : this.preparar("reunion"));
        const columnas = this.columnas;
        this.datos.vigilar(() => columnas.isConnected && columnas === this.columnas, () => this.render());
    }

    // Pinta la reunión dentro de raiz. Si ya está, cambia solo lo necesario: puede haber alguien
    // escribiendo. La usan el ordenador y el móvil.
    pintarReunion(raiz) {
        if (this.columnas?.parentElement !== raiz) {
            this.cabecera = this.crear("div", "");
            this.columnas = this.crear("div", "columnas-reunion");
            this.indice = this.crear("details", "indice-puntos");
            // En pantallas estrechas empieza plegado: los puntos van justo debajo.
            this.indice.open = !this.estrecha();
            this.tituloIndice = this.crear("summary", "");
            this.lista = this.crear("div", "lista-indice");
            this.lista.setAttribute("role", "navigation");
            this.lista.setAttribute("aria-label", idioma.texto("reuniones.indice"));
            this.indice.append(this.tituloIndice, this.lista);
            this.puntos = this.crear("div", "puntos-reunion");
            this.columnas.append(this.indice, this.puntos);
            raiz.append(this.cabecera, this.columnas);
            this.ponerCrear(raiz);
            this.observarPuntos();
        }
        this.pintarPasando(raiz, () => {
            const cabecera = this.crearCabecera();
            this.cabecera.replaceWith(cabecera);
            this.cabecera = cabecera;
            this.pintarPuntos();
        });
        const nuevo = this.puntos.querySelector(`[data-id="${this.idPunto}"]`);
        this.idPunto = null;
        if (nuevo) {
            this.irAPunto(nuevo.dataset.clave);
        }
    }

    // «Crear reunión» no es de la reunión que se está viendo: va arriba, en la línea del título (en el
    // móvil, que lo tiene en su cabecera, en una línea propia).
    ponerCrear(raiz) {
        if (!this.puedeGestionar()) {
            return;
        }
        const barra = this.crear("div", "barra-reunion");
        const titulo = raiz.querySelector(":scope > h2");
        raiz.prepend(barra);
        barra.append(...(titulo ? [titulo] : []),
            this.boton(idioma.texto("reuniones.crear_reunion"), "boton-cancelar", () => this.crearReunion()));
    }

    estrecha() {
        return window.matchMedia("(max-width:900px)").matches;
    }

    // ---------- Índice y puntos (E-75) ----------

    // Lo que se enseña, en orden: [{clave, nombre, puntos}]. Un punto movido puede estar en la reunión y
    // también en espera: por eso cada ficha tiene su clave.
    grupos() {
        const {reunion, puntos, espera, tareas} = this.datos;
        // E-81: las tareas por revisar son lo primero.
        const deTareas = (clave, texto, suyos) => suyos.length ? [{clave, nombre: idioma.texto(texto),
            puntos: suyos.map((punto) => ({clave: `${reunion ? reunion.id : "espera"}-${punto.id}`, punto}))}] : [];
        const enEspera = {clave: "espera", nombre: idioma.texto("reuniones.en_espera"),
            puntos: espera.map((punto) => ({clave: "espera-" + punto.id, punto}))};
        return [
            ...deTareas("tareas", "reuniones.tareas_por_revisar", tareas.filter((punto) => !this.tareas.yaHecha(punto))),
            ...deTareas("hechas", "reuniones.ya_hechas", tareas.filter((punto) => this.tareas.yaHecha(punto))),
            ...IngeriarDatosReuniones.agrupar(puntos).map((grupo, indice) => ({
                clave: `apartado-${reunion.id}-${indice}`,
                nombre: grupo.nombre || idioma.texto("reuniones.sin_apartado"),
                puntos: grupo.puntos.map((punto) => ({clave: `${reunion.id}-${punto.id}`, punto}))
            })),
            ...(espera.length ? [enEspera] : [])
        ];
    }

    pintarPuntos() {
        const {reunion, puntos, espera, tareas} = this.datos;
        const grupos = this.grupos();
        this.datos.seguirTextos(reunion && !this.datos.abierta() ? [...tareas, ...puntos] : []);
        this.tituloIndice.textContent = idioma.texto("reuniones.indice_puntos", {n: tareas.length + puntos.length + espera.length});
        this.lista.replaceChildren(...this.crearLeyenda(), ...grupos.flatMap((grupo) => [
            this.crear("h4", "nombre-apartado", grupo.nombre),
            ...grupo.puntos.map(({clave, punto}) => this.crearFilaIndice(clave, punto))
        ]));
        const viejas = new Map([...this.puntos.children].map((pieza) => [pieza.dataset.clave, pieza]));
        const piezas = [];
        const poner = (clave, pieza) => {
            pieza.dataset.clave = clave;
            piezas.push(pieza);
        };
        const leyenda = this.crearLeyendaBotones();
        if (leyenda) {
            poner("leyenda", leyenda);
        }
        if (!puntos.length && !tareas.length) {
            poner("vacio", this.crear("p", "sin-datos", idioma.texto(
                reunion?.contenido_borrado ? "reuniones.contenido_borrado" : reunion ? "reuniones.sin_puntos" : "reuniones.sin_espera")));
            if (!reunion && espera.length) {
                piezas.pop();
            }
        }
        grupos.forEach((grupo) => {
            poner(grupo.clave, this.crear("h3", "titulo-lista-puntos", grupo.nombre));
            grupo.puntos.forEach(({clave, punto}) => {
                const ficha = viejas.get(clave) || this.crear("article", "ficha-punto vista-superficie");
                ficha.dataset.id = punto.id;
                poner(clave, ficha);
                this.actualizarDetalle(ficha, punto);
            });
        });
        this.colocar(piezas);
        this.datos.pintoresRespuesta.forEach((pintar, clave) =>
            piezas.some((pieza) => pieza.dataset.clave === clave) || this.datos.pintoresRespuesta.delete(clave));
        this.marcarActual(this.actual);
    }

    // Deja en la zona esas piezas y en ese orden. La que tiene el foco no se mueve: mover un elemento se
    // lo quita, y puede haber alguien escribiendo.
    colocar(piezas) {
        const zona = this.puntos;
        [...zona.children].forEach((pieza) => piezas.includes(pieza) || pieza.remove());
        let sitio = zona.firstElementChild;
        piezas.forEach((pieza) => {
            while (sitio && sitio !== pieza && pieza.contains(document.activeElement)) {
                const siguiente = sitio.nextElementSibling;
                zona.appendChild(sitio);
                sitio = siguiente;
            }
            if (sitio === pieza) {
                sitio = pieza.nextElementSibling;
            } else {
                zona.insertBefore(pieza, sitio);
            }
        });
        this.observador.disconnect();
        this.visibles.clear();
        zona.querySelectorAll(":scope > .ficha-punto").forEach((ficha) => this.observador.observe(ficha));
    }

    // Solo el título y quién lo ha puesto.
    crearFilaIndice(clave, punto) {
        const fila = this.crear("button", "fila-indice" + this.claseEstado(punto));
        fila.type = "button";
        fila.dataset.destino = clave;
        fila.append(this.crear("strong", "", punto.titulo), this.crear("span", "pie-punto",
            punto.tarea ? this.tareas.para(punto.tarea) : punto.autor));
        if (punto.pedagogico) {
            // El color solo no basta: también se puede oír.
            fila.appendChild(this.crear("span", "solo-lectores", idioma.texto("reuniones.pedagogico")));
        }
        fila.onclick = () => this.irAPunto(clave);
        return fila;
    }

    // Qué significa cada color. Solo para quien ve los pedagógicos: a los demás no se les dice que los hay.
    crearLeyenda() {
        if (!this.utilidades.tienePermiso("reuniones.ver_pedagogicos")) {
            return [];
        }
        const leyenda = this.crear("p", "leyenda-puntos");
        leyenda.append(this.crear("span", "", idioma.texto("reuniones.para_todos")),
            this.crear("span", "punto-pedagogico", idioma.texto("reuniones.pedagogico")));
        return [leyenda];
    }

    // Qué hace cada icono de los puntos, solo los que le salen a esta persona.
    crearLeyendaBotones() {
        const {reunion, puntos, espera, tareas, yo} = this.datos;
        const todos = [...tareas, ...puntos, ...espera];
        const enReunion = puntos.length + tareas.length;
        const encargado = Boolean(yo.encargado && reunion);
        const usos = [
            encargado && puntos.length && ["correcto", "tachar"],
            yo.puede_tareas && enReunion && ["tarea", "nueva_tarea"],
            encargado && enReunion && ["encuesta", "nueva_encuesta"],
            encargado && puntos.length && ["mover", "mover"],
            todos.some((punto) => punto.puede_adjuntar) && ["adjuntar", "adjuntar"],
            todos.some((punto) => punto.puede_editar) && ["editar", "editar_punto"],
            todos.some((punto) => punto.puede_borrar) && ["borrar", "borrar_punto"]
        ].filter(Boolean);
        if (!usos.length) {
            return null;
        }
        const leyenda = this.crear("p", "leyenda-iconos leyenda-botones");
        usos.forEach(([icono, texto]) => {
            const uso = this.crear("span", "");
            uso.append(iconos.crear(icono), idioma.texto("reuniones." + texto));
            leyenda.appendChild(uso);
        });
        return leyenda;
    }

    claseEstado(punto) {
        return (punto.pedagogico ? " punto-pedagogico" : "") + (punto.tachado ? " punto-tachado" : "") + (punto.movido ? " punto-movido" : "");
    }

    irAPunto(clave) {
        const ficha = this.puntos.querySelector(`[data-clave="${clave}"]`);
        if (!ficha) {
            return;
        }
        if (this.estrecha()) {
            this.indice.open = false;
        }
        const quieto = window.matchMedia("(prefers-reduced-motion:reduce)").matches;
        ficha.scrollIntoView({block: "start", behavior: quieto ? "auto" : "smooth"});
        ficha.tabIndex = -1;
        ficha.focus({preventScroll: true});
        this.elegido = clave;
        this.marcarActual(clave);
    }

    // Señala en el índice el punto que se está leyendo: el primero que asoma por arriba. Uno elegido puede no
    // llegar arriba, si está cerca del final: mientras nadie mueva la pantalla, manda él.
    observarPuntos() {
        this.observador?.disconnect();
        this.visibles = new Set();
        this.observador = new IntersectionObserver((entradas) => {
            entradas.forEach(({target, isIntersecting}) =>
                this.visibles[isIntersecting ? "add" : "delete"](target));
            const fichas = [...this.puntos.querySelectorAll(":scope > .ficha-punto")];
            // Arriba del todo puede no asomar ninguna: entonces es la primera.
            const primera = fichas.find((ficha) => this.visibles.has(ficha))
                || fichas.slice(0, 1).find((ficha) => ficha.getBoundingClientRect().top > window.innerHeight * .35);
            if (primera && !this.elegido) {
                this.marcarActual(primera.dataset.clave);
            }
        }, {rootMargin: "-15% 0px -65% 0px"});
    }

    marcarActual(clave) {
        this.actual = clave;
        this.lista.querySelectorAll(".fila-indice").forEach((fila) => {
            if (fila.dataset.destino === clave) {
                fila.setAttribute("aria-current", "true");
            } else {
                fila.removeAttribute("aria-current");
            }
        });
    }

    // ---------- Piezas ----------

    crear(etiqueta, clase, texto) {
        const elemento = document.createElement(etiqueta);
        elemento.className = clase;
        if (texto !== undefined && texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

    boton(texto, clase, accion) {
        const boton = this.crear("button", "boton " + clase, texto);
        boton.type = "button";
        boton.onclick = accion;
        return boton;
    }

    // Redondo y gris, como los de Documentación: solo el icono; el nombre se lee y sale al pasar por encima.
    botonIcono(icono, nombre, accion) {
        const boton = iconos.ponerEn(this.crear("button", "boton-icono icono-" + icono), icono);
        boton.type = "button";
        boton.onclick = accion;
        boton.setAttribute("aria-label", nombre);
        boton.title = nombre;
        return boton;
    }

    fechaReunion(reunion) {
        return idioma.fechaHora(reunion.fecha, {
            weekday: "long", day: "numeric", month: "long", hour: "2-digit", minute: "2-digit"
        });
    }

    fechaCorta(reunion) {
        return idioma.fechaHora(reunion.fecha, {day: "numeric", month: "short", hour: "2-digit", minute: "2-digit"});
    }

    // La ficha de la reunión y las acciones. Todo tiene un sitio fijo, haya o no algo que enseñar
    // (E-74): al pasar de una reunión a otra nada salta, y solo crece si hay mucha información.
    crearCabecera() {
        const {reunion} = this.datos;
        const cabecera = this.crear("div", "cabecera-reunion");
        const ficha = this.crear("div", "ficha-reunion vista-superficie");
        const datos = this.crear("div", "datos-reunion" + (reunion ? "" : " datos-sin-reunion"));
        const pie = this.crear("div", "botones-reunion pie-reunion");
        if (reunion) {
            datos.appendChild(this.datos.abierta() ? this.crearAsistencia(reunion) : this.crearPapeles(reunion));
            if (this.puedeGestionar() && this.datos.abierta()) {
                pie.append(
                    this.boton(idioma.texto("reuniones.empezar"), "boton-crear", () => this.empezar(reunion)),
                    this.boton(idioma.texto("comun.editar"), "boton-editar", () => this.formularioReunion(reunion)),
                    this.boton(idioma.texto("reuniones.anular"), "boton-borrar", () => this.anular(reunion))
                );
            }
            if (this.datos.yo.encargado) {
                pie.append(
                    this.boton(idioma.texto("reuniones.asistencia"), "boton-cancelar", () => this.ventanaAsistencia(reunion)),
                    this.boton(idioma.texto("reuniones.terminar"), "boton-borrar", () => this.ventanaTerminar(reunion))
                );
            }
            pie.append(...this.actas.botonesReunion(reunion));
            if (this.datos.yo.puede_borrar) {
                pie.appendChild(this.boton(idioma.texto("reuniones.borrar_reunion"), "boton-borrar",
                    () => this.borrarReunion(reunion, () => this.alCambiar())));
            }
        } else {
            datos.appendChild(this.crear("p", "texto-sin-reunion", idioma.texto("reuniones.sin_reunion_ayuda")));
        }
        // Con la reunión empezada, sus apartados ya no cambian.
        if (this.puedeGestionar() && this.datos.abierta()) {
            pie.appendChild(this.boton(idioma.texto("reuniones.apartados"), "boton-cancelar", () => this.apartados.ventana()));
        }
        // E-97: solo las que están por venir.
        if (reunion && this.datos.abierta() && this.alLlevarCalendario) {
            pie.appendChild(this.boton(idioma.texto("reuniones.a_mi_calendario"), "boton-cancelar", () => this.alLlevarCalendario(reunion)));
        }
        // El último y para todos: así siempre está en el mismo sitio.
        pie.appendChild(this.boton(idioma.texto("reuniones.nuevo_punto"), "boton-crear", () => this.formularioPunto(null)));
        datos.appendChild(pie);
        ficha.append(this.crearNavegacion(), datos);
        // Sale con cualquier reunión delante: así, al pasar de una a otra, nada se mueve.
        if (this.datos.por_revisar.length) {
            cabecera.appendChild(this.actas.crearAviso(this.datos.por_revisar));
        }
        cabecera.appendChild(ficha);
        this.utilidades.alPasarDedo(ficha, (direccion) => this.pasar(direccion));
        return cabecera;
    }

    // Como en el calendario: una flecha a cada lado y, en medio, qué reunión se está viendo.
    crearNavegacion() {
        const {reunion, proxima} = this.datos;
        const navegacion = this.crear("div", "navegacion-reunion");
        const titulo = this.crear("div", "titulo-reunion");
        const situacion = this.crear("div", "situacion-reunion");
        if (reunion) {
            const esProxima = reunion.id === proxima;
            const estado = this.datos.abierta() ? (esProxima ? "proxima" : "mas_adelante") : "estado_" + reunion.estado;
            const etiqueta = this.crear("span", "estado-reunion", idioma.texto("reuniones." + estado));
            etiqueta.dataset.estado = this.datos.enCurso() ? "en_curso" : estado;
            situacion.appendChild(etiqueta);
            if (!esProxima) {
                situacion.appendChild(this.boton(
                    idioma.texto(this.datos.otras.some((otra) => otra.estado === "en_curso") ? "reuniones.ir_en_curso" : "reuniones.ir_proxima"),
                    "enlace-reunion",
                    () => this.verReunion(null, this.datos.abierta() ? -1 : 1)));
            }
        }
        titulo.append(
            this.crear("strong", "fecha-reunion", reunion ? this.fechaReunion(reunion) : idioma.texto("reuniones.vacio_reunion")),
            this.crear("span", "lugar-reunion", reunion ? reunion.lugar || idioma.texto("reuniones.sin_lugar") : ""),
            situacion
        );
        const flecha = (direccion, icono, vecina, texto) => {
            const boton = iconos.ponerEn(this.boton("", "boton-navegacion-calendario", () => this.pasar(direccion)), icono);
            boton.dataset.direccion = direccion;
            boton.disabled = !vecina;
            const nombre = idioma.texto(texto) + (vecina?.fecha ? ": " + this.fechaCorta(vecina) : "");
            boton.setAttribute("aria-label", nombre);
            boton.title = nombre;
            return boton;
        };
        navegacion.append(
            flecha(-1, "anterior", this.datos.anterior, "reuniones.anterior"),
            titulo,
            flecha(1, "siguiente", this.datos.siguiente, "reuniones.siguiente")
        );
        return navegacion;
    }

    // A la reunión anterior (-1) o a la siguiente (1), si hay.
    pasar(direccion) {
        const vecina = direccion < 0 ? this.datos.anterior : this.datos.siguiente;
        if (vecina) {
            this.verReunion(vecina.id, direccion);
        }
    }

    // null = la que toque: la que está en curso o la próxima.
    verReunion(id, direccion = 0) {
        this.datos.idReunion = id;
        this.idPunto = null;
        this.direccion = direccion;
        this.datos.conPrecarga = true;
        this.alCambiar();
    }

    // Pinta la pantalla, deslizándola si se viene de otra reunión.
    pintarPasando(raiz, pintar) {
        const {direccion} = this;
        this.direccion = 0;
        if (!direccion) {
            pintar();
            return;
        }
        this.utilidades.deslizar(direccion, () =>
            [...raiz.querySelectorAll(".titulo-reunion, .datos-reunion, .columnas-reunion")], pintar);
        // La flecha se ha vuelto a crear: se le devuelve el foco para seguir con el teclado.
        raiz.querySelector(`.navegacion-reunion [data-direccion="${direccion}"]`)?.focus({preventScroll: true});
    }

    // Opciones de las que se elige una, juntas en una sola pieza para que no parezcan botones de hacer
    // algo. opciones: [[valor, texto, clase], …].
    crearSelector(pregunta, opciones, actual, alElegir) {
        const fila = this.crear("div", "fila-selector");
        const grupo = this.crear("div", "selector-reunion");
        grupo.setAttribute("role", "group");
        grupo.setAttribute("aria-label", pregunta);
        opciones.forEach(([valor, texto, clase = ""]) => {
            const boton = this.crear("button", "opcion-selector " + clase, texto);
            boton.type = "button";
            boton.setAttribute("aria-pressed", String(valor === actual));
            boton.onclick = () => alElegir(valor, boton);
            grupo.appendChild(boton);
        });
        fila.append(this.crear("span", "", pregunta), grupo);
        return fila;
    }

    // Un recuadro con nombres. Sin nadie también sale, para que no cambie el tamaño.
    lineaNombres(texto, nombres) {
        const linea = this.crear("p", "lista-nombres lista-" + texto.replace("_", "-"));
        linea.append(this.crear("strong", "", idioma.texto("reuniones." + texto, {n: nombres.length})), " ",
            this.crear("span", nombres.length ? "" : "sin-nadie", nombres.join(", ") || idioma.texto("reuniones.nadie")));
        return linea;
    }

    // Con un espacio delante de cada una, para que se lean separadas.
    etiquetas(punto) {
        return [
            punto.pedagogico && ["etiqueta-pedagogico", "pedagogico"],
            punto.tachado && !punto.tarea && ["etiqueta-punto", "tratado"],
            punto.movido && ["etiqueta-punto", "movido"],
            punto.improvisado && ["etiqueta-punto", "improvisado"]
        ].filter(Boolean).flatMap(([clase, texto]) => [" ", this.crear("span", clase, idioma.texto("reuniones." + texto))]);
    }

    // [[nombre, función que la crea], …], en su orden. Una parte puede no tener nada que enseñar (null).
    partesDetalle(punto) {
        const partes = {datos: () => this.crearDatosPunto(punto)};
        if (punto.tarea && this.tareas.plegada(punto)) {
            return Object.entries(partes);
        }
        partes.adjuntos = () => this.adjuntos.crearDePunto(punto);
        // Solo tienen acta los puntos de una reunión que ya ha empezado.
        if (punto.reunion !== null && punto.reunion === this.datos.reunion?.id && !this.datos.abierta()) {
            partes.acta = () => this.crearTextoActa(punto, "acta");
            partes.conclusion = () => this.crearTextoActa(punto, "conclusion");
        }
        partes.encuestas = () => this.encuestas.crearDePunto(punto);
        partes.tareas = () => this.tareas.crearDePunto(punto);
        partes.respuestas = (clave) => this.crearRespuestas(punto, clave);
        return Object.entries(partes);
    }

    // Pinta las partes de una ficha o las pone al día, si algo ha cambiado. La parte en la que se está escribiendo no se
    // toca, ni se crea otra: un texto del acta solo avisa de sus cambios al último cuadro creado.
    actualizarDetalle(ficha, punto) {
        ficha.className = "ficha-punto vista-superficie" + this.claseEstado(punto);
        const {reunion, yo} = this.datos;
        const firma = JSON.stringify([punto, yo, reunion?.id, reunion?.estado,
            ["acta", "conclusion"].map((campo) => this.datos.hayTextoPendiente(punto, campo)), punto.tarea && this.tareas.plegada(punto)]);
        if (ficha.firma === firma) {
            return;
        }
        ficha.firma = firma;
        const enUso = (parte) => parte.contains(document.activeElement) && document.activeElement.matches("textarea")
            || Boolean(parte.sinGuardar?.());
        const viejas = new Map([...ficha.children].map((parte) => [parte.dataset.parte, parte]));
        let siguiente = ficha.firstElementChild;
        this.partesDetalle(punto).forEach(([nombre, crear]) => {
            const vieja = viejas.get(nombre);
            viejas.delete(nombre);
            if (vieja && enUso(vieja)) {
                siguiente = vieja.nextElementSibling;
                // Queda por poner al día.
                ficha.firma = null;
                return;
            }
            const nueva = crear(ficha.dataset.clave);
            if (nueva) {
                nueva.dataset.parte = nombre;
                ficha.insertBefore(nueva, vieja || siguiente);
            }
            if (vieja) {
                siguiente = vieja.nextElementSibling;
                vieja.remove();
            }
        });
        viejas.forEach((vieja) => enUso(vieja) || vieja.remove());
    }

    crearDatosPunto(punto) {
        const ficha = this.crear("div", "datos-punto");
        const cabecera = this.crear("div", "cabecera-punto");
        const textos = this.crear("div", "textos-punto");
        // El apartado ya está en el título de su grupo, menos en los que esperan.
        const pie = this.crear("p", "pie-punto", punto.reunion === null && punto.apartado_nombre
            ? idioma.texto("reuniones.punto_de", {autor: punto.autor, apartado: punto.apartado_nombre}) : punto.autor);
        pie.append(...this.etiquetas(punto));
        textos.append(this.crear("h4", "titulo-punto", punto.titulo), pie);
        if (punto.tarea) {
            this.tareas.ponerDatos(textos, punto);
        }
        cabecera.appendChild(textos);
        ficha.appendChild(cabecera);
        if (punto.tarea && this.tareas.plegada(punto)) {
            textos.appendChild(this.tareas.botonDesplegar(punto));
            return ficha;
        }
        // Solo si se ha movido alguna vez: por qué reuniones ha pasado.
        if (!punto.tarea && punto.recorrido.some((paso) => paso.movido)) {
            ficha.appendChild(this.crear("p", "pie-punto", idioma.texto("reuniones.recorrido",
                {fechas: punto.recorrido.map((paso) => this.fechaCorta(paso)).join(" → ")})));
        }
        if (punto.explicacion) {
            ficha.appendChild(this.crear("p", "explicacion-punto", punto.explicacion));
        }
        const botones = this.crear("div", "botones-reunion");
        const encargado = this.datos.yo.encargado && punto.reunion !== null && punto.reunion === this.datos.reunion.id;
        const cambiar = (accion, datos) => (evento) => {
            evento.currentTarget.disabled = true;
            this.enviarYSeguir(accion, {id: punto.id, reunion: punto.reunion, ...datos});
        };
        if (encargado && !punto.movido && !punto.tarea) {
            const tratado = this.botonIcono("correcto", idioma.texto(punto.tachado ? "reuniones.destachar" : "reuniones.tachar"),
                cambiar("tachar_punto", {tachado: !punto.tachado}));
            tratado.classList.toggle("marcado", punto.tachado);
            botones.appendChild(tratado);
        }
        if (this.datos.yo.puede_tareas && punto.reunion === this.datos.reunion?.id) {
            botones.appendChild(this.botonIcono("tarea", idioma.texto("reuniones.nueva_tarea"),
                () => this.tareas.abrirFormulario(punto, null)));
        }
        if (encargado && !punto.movido) {
            botones.appendChild(this.botonIcono("encuesta", idioma.texto("reuniones.nueva_encuesta"),
                () => this.encuestas.abrirFormulario(punto)));
        }
        if (encargado && !punto.tachado && !punto.tarea) {
            botones.appendChild(this.botonIcono(punto.movido ? "devolver" : "mover",
                idioma.texto(punto.movido ? "reuniones.devolver" : "reuniones.mover"),
                cambiar("mover_punto", {mover: !punto.movido})));
        }
        if (punto.puede_adjuntar) {
            botones.appendChild(this.botonIcono("adjuntar", idioma.texto("reuniones.adjuntar"),
                () => this.adjuntos.abrirFormulario(punto)));
        }
        if (punto.puede_editar) {
            botones.appendChild(this.botonIcono("editar", idioma.texto("reuniones.editar_a", {nombre: punto.titulo}),
                () => this.formularioPunto(punto)));
        }
        if (punto.puede_borrar) {
            botones.appendChild(this.botonIcono("borrar", idioma.texto("reuniones.borrar_a", {nombre: punto.titulo}),
                () => this.borrarPunto(punto)));
        }
        if (botones.childElementCount) {
            cabecera.appendChild(botones);
        }
        return ficha;
    }

    // ---------- Reunión en curso (E-65) ----------

    // Guarda y, haya ido bien o mal, vuelve a cargar: si falla suele ser porque algo ha cambiado.
    enviarYSeguir(accion, datos) {
        return this.datos.enviar(accion, datos)
            .catch((error) => alert(error.message))
            .then(() => this.alCambiar());
    }

    // Quién la lleva, quién toma el acta y quién ha venido; y, en curso, el papel propio.
    crearPapeles(reunion) {
        const {asistencia, yo, relevadoPor} = this.datos;
        const bloque = this.crear("div", "asistencia-reunion");
        let selector = null;
        if (this.datos.enCurso()) {
            if (relevadoPor) {
                const aviso = this.crear("p", "aviso-reunion", idioma.texto("reuniones.relevado", {nombre: relevadoPor}));
                aviso.setAttribute("role", "status");
                bloque.appendChild(aviso);
            }
            // «mirando» se quitó en E-73, pero puede quedar guardado: es como no haber entrado.
            const actual = yo.encargado ? "encargado" : (yo.papel === "mirando" ? null : yo.papel);
            const papeles = ["encargado", "acta", "participante"].filter((papel) =>
                (papel !== "encargado" || this.puedeGestionar()) && (papel !== "acta" || yo.puede_acta));
            selector = this.crearSelector(
                idioma.texto(actual ? "reuniones.estas_como" : "reuniones.como_entras"),
                papeles.map((papel) => [papel, idioma.texto("reuniones.papel_" + papel)]),
                actual, (papel) => papel !== actual && this.entrar(reunion, papel));
        }
        const nombres = (filtro) => asistencia.filter(filtro).map((persona) => persona.nombre);
        const lineas = this.crear("div", "nombres-reunion");
        lineas.append(
            this.lineaNombres("lleva", reunion.encargado ? [reunion.encargado] : []),
            this.lineaNombres("toman_acta", nombres((persona) => persona.papel === "acta")),
            this.lineaNombres("asisten", nombres((persona) => persona.asistio))
        );
        bloque.append(lineas, ...(selector ? [selector] : []));
        return bloque;
    }

    empezar(reunion) {
        if (confirm(idioma.texto("reuniones.confirmar_empezar", {fecha: this.fechaReunion(reunion)}))) {
            this.enviarYSeguir("iniciar_reunion", {id: reunion.id});
        }
    }

    // Con otro encargado se pregunta antes de relevarlo.
    entrar(reunion, papel) {
        const relevar = papel === "encargado" && Boolean(reunion.encargado);
        if (relevar && !confirm(idioma.texto("reuniones.confirmar_relevo", {nombre: reunion.encargado}))) {
            return;
        }
        // Lo que se estuviera escribiendo se guarda antes de cambiar: después puede no haber permiso.
        this.datos.guardarTextos().then(() => {
            this.datos.relevadoPor = null;
            return this.enviarYSeguir("entrar", {id: reunion.id, papel, relevar});
        });
    }

    // Acta o conclusión de un punto: un cuadro que se guarda solo o, sin permiso, el texto. En los dos
    // casos se ve letra a letra lo que escriben los demás (E-72).
    crearTextoActa(punto, campo) {
        const texto = this.datos.textoDe(punto, campo);
        const pendiente = this.datos.hayTextoPendiente(punto, campo);
        if (!this.datos.yo.escribe_acta && !pendiente) {
            const lectura = this.crear("div", "texto-acta");
            const parrafo = this.crear("p", "explicacion-punto");
            const escribiendo = this.crear("p", "pie-punto escribiendo-acta");
            texto.alCambiar = () => {
                parrafo.textContent = texto.texto;
                this.pintarEscribiendo(escribiendo, texto);
                lectura.hidden = !texto.texto && escribiendo.hidden;
            };
            texto.alCambiar();
            lectura.append(this.crear("h5", "nombre-apartado", idioma.texto("reuniones." + campo)), parrafo, escribiendo);
            return lectura;
        }
        const bloque = this.crear("div", "texto-acta");
        const etiqueta = this.crear("label", "nombre-apartado", idioma.texto("reuniones." + campo));
        const cuadro = this.entrada("textarea", {rows: 1, maxLength: 10000,
            value: texto.texto, id: `reuniones-${campo}-${punto.id}`});
        cuadro.dataset.campo = campo;
        const ajustar = this.crecer(cuadro);
        etiqueta.htmlFor = cuadro.id;
        const estado = this.crear("p", "pie-punto");
        estado.setAttribute("role", "status");
        const conflicto = this.crear("div", "conflicto-acta");
        const escribiendo = this.crear("p", "pie-punto escribiendo-acta");
        const cursores = new IngeriarCursores(cuadro);
        const seleccion = () => [cuadro.selectionStart, cuadro.selectionEnd];
        cuadro.oninput = () => {
            ajustar();
            texto.escribir(cuadro.value, seleccion());
        };
        cuadro.addEventListener("compositionstart", () => texto.retener());
        cuadro.addEventListener("compositionupdate", () => texto.retener());
        cuadro.addEventListener("compositionend", () => setTimeout(() => texto.soltarRetenidos()));
        cuadro.onblur = () => {
            texto.soltarRetenidos();
            texto.moverCursor(null);
            texto.guardar();
        };
        ["keyup", "pointerup", "focus"].forEach((tipo) =>
            cuadro.addEventListener(tipo, () => setTimeout(() => document.activeElement === cuadro && texto.moverCursor(seleccion()))));
        const pintar = () => {
            if (cuadro.value !== texto.texto) {
                // El cursor propio se queda junto a la misma letra, aunque escriban antes de él.
                const operacion = IngeriarOperacionesTexto.diferencia(cuadro.value, texto.texto);
                const [inicio, fin] = seleccion().map((posicion) => IngeriarOperacionesTexto.mover(posicion, operacion));
                const {scrollTop, selectionDirection} = cuadro;
                cuadro.value = texto.texto;
                cuadro.setSelectionRange(inicio, fin, selectionDirection);
                cuadro.scrollTop = scrollTop;
                ajustar();
            }
            cursores.pintar(texto.texto, texto.otros);
            this.pintarEscribiendo(escribiendo, texto);
            // Un cuadro vacío y sin nada que guardar no dice nada: con todos a la vista, estorbaría.
            estado.textContent = texto.error
                || (texto.texto || texto.pendiente() ? idioma.texto("reuniones." + texto.estado()) : "");
            estado.classList.toggle("error-acta", Boolean(texto.error));
            conflicto.hidden = !texto.conflicto;
            estado.hidden = Boolean(texto.conflicto);
            if (texto.conflicto && conflicto.dataset.revision !== String(texto.conflicto.revision)) {
                conflicto.dataset.revision = texto.conflicto.revision;
                const suyo = texto.conflicto.texto;
                const botones = this.crear("div", "botones-reunion");
                botones.append(
                    this.boton(idioma.texto("reuniones.juntar"), "boton-crear",
                        () => texto.resolver([suyo, texto.texto].filter(Boolean).join("\n\n"))),
                    this.boton(idioma.texto("reuniones.dejar_mio"), "boton-cancelar", () => texto.resolver(texto.texto)),
                    this.boton(idioma.texto("reuniones.dejar_suyo"), "boton-cancelar", () => texto.resolver(suyo))
                );
                conflicto.replaceChildren(
                    this.crear("strong", "", idioma.texto("reuniones.conflicto")),
                    this.crear("p", "explicacion-punto respuesta-punto", suyo || idioma.texto("reuniones.texto_vacio")),
                    botones
                );
            }
        };
        texto.alCambiar = pintar;
        pintar();
        bloque.sinGuardar = () => texto.pendiente() || Boolean(texto.conflicto);
        const rotulo = this.crear("div", "rotulo-acta");
        rotulo.append(etiqueta, escribiendo, estado);
        bloque.append(rotulo, cursores.marco, conflicto);
        return bloque;
    }

    // E-71: lo escrito sin conexión que sigue en el dispositivo.
    ventanaBorradores() {
        const {borradores} = this.datos;
        const ventana = this.abrirVentana(idioma.texto("reuniones.borradores"), "div");
        ventana.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.borradores_ayuda")));
        borradores.lista.forEach((borrador) => {
            const ficha = this.crear("article", "borrador-acta");
            const botones = this.crear("div", "botones-reunion");
            botones.append(
                this.boton(idioma.texto("reuniones.abrir_reunion"), "boton-crear", () => {
                    this.cerrarVentana();
                    this.alAbrirReunion(borrador.reunion);
                }),
                this.boton(idioma.texto("reuniones.descartar"), "boton-borrar", () => {
                    if (confirm(idioma.texto("reuniones.confirmar_descartar"))) {
                        this.datos.descartarBorrador(borrador.clave);
                        ficha.remove();
                        if (!borradores.lista.size) {
                            this.cerrarVentana();
                        }
                    }
                })
            );
            ficha.append(this.crear("strong", "", borrador.titulo), this.crear("p", "pie-punto",
                this.fechaCorta(borrador) + " · " + idioma.texto("reuniones.borrador_" + borrador.campo)),
                this.crear("p", "explicacion-punto", borrador.texto), botones);
            ventana.appendChild(ficha);
        });
    }

    // Un cuadro de una línea que crece con lo que se escribe. Lo hace el navegador (field-sizing, en
    // estilo.css); en los que no saben, se calculan las líneas. Devuelve cómo ponerlo al día.
    crecer(cuadro) {
        cuadro.classList.add("cuadro-crece");
        const ajustar = () => {
            if (!CSS.supports("field-sizing", "content")) {
                const letras = Math.max(20, Math.floor((cuadro.clientWidth || 600) / 8));
                cuadro.rows = Math.min(14, cuadro.value.split("\n")
                    .reduce((lineas, linea) => lineas + Math.max(1, Math.ceil(linea.length / letras)), 0));
            }
        };
        ajustar();
        return ajustar;
    }

    // «Ana está escribiendo…», mientras lo hace.
    pintarEscribiendo(linea, texto) {
        const nombres = [...new Set(texto.escribiendo())];
        linea.hidden = !nombres.length;
        linea.textContent = nombres.length
            ? idioma.texto("reuniones.escribiendo", {n: nombres.length, nombres: nombres.join(", ")}) : "";
    }

    // El encargado corrige quién ha venido, también quien no ha usado la aplicación.
    ventanaAsistencia(reunion) {
        this.utilidades.obtenerJson("api/reuniones.php?accion=personas&id=" + reunion.id).then(({personas}) => {
            const ventana = this.abrirVentana(idioma.texto("reuniones.asistencia"), "div");
            const lista = this.crear("ul", "lista-apartados");
            personas.forEach((persona) => {
                const casilla = this.entrada("checkbox", {checked: persona.asistio});
                casilla.onchange = () => {
                    casilla.disabled = true;
                    this.datos.enviar("corregir_asistencia", {id: reunion.id, usuario: persona.id, asistio: casilla.checked})
                        // E-94: la lista de detrás se pone al día ya, se cierre la ventana como se cierre.
                        .then(() => {
                            this.alCambiar().catch(() => {});
                        }, (error) => {
                            casilla.checked = !casilla.checked;
                            alert(error.message);
                        })
                        .finally(() => {
                            casilla.disabled = false;
                        });
                };
                const etiqueta = this.crear("label", "fila-asistencia");
                etiqueta.append(casilla, this.crear("span", "", persona.nombre));
                const fila = this.crear("li", "");
                fila.appendChild(etiqueta);
                lista.appendChild(fila);
            });
            const acciones = this.crear("div", "acciones-formulario");
            acciones.appendChild(this.boton(idioma.texto("comun.cerrar"), "boton-cancelar", () => this.cerrarVentana()));
            ventana.append(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.asistencia_ayuda")), lista, acciones);
        }).catch((error) => alert(error.message));
    }

    // Avisa de los puntos sin tachar y propone moverlos.
    ventanaTerminar(reunion) {
        const ventana = this.abrirVentana(idioma.texto("reuniones.terminar"), "div");
        const pendientes = this.datos.sinTachar();
        const acciones = this.crear("div", "acciones-formulario");
        const terminar = (texto, clase, mover) => acciones.appendChild(this.boton(idioma.texto(texto), clase, (evento) => {
            evento.currentTarget.disabled = true;
            // Primero, lo que quede del acta por guardar.
            this.datos.guardarTextos().then(() => {
                if (this.datos.textosPendientes().length) {
                    throw new Error(idioma.texto("reuniones.acta_sin_guardar"));
                }
                return this.datos.enviar("terminar_reunion", {id: reunion.id, mover});
            }).catch((error) => alert(error.message)).then(() => {
                this.cerrarVentana();
                return this.alCambiar();
            });
        }));
        // De las que ya están hechas o se ha escrito algo se ocupa el servidor.
        const sinRevisar = this.datos.tareas.filter((punto) => !punto.tarea.revision && !punto.tarea.hecha_por).length;
        if (sinRevisar) {
            ventana.appendChild(this.crear("p", "", idioma.texto("reuniones.quedan_tareas", {n: sinRevisar})));
        }
        if (pendientes.length) {
            ventana.appendChild(this.crear("p", "", idioma.texto("reuniones.quedan_puntos", {n: pendientes.length})));
            const lista = this.crear("ul", "");
            pendientes.forEach((punto) => lista.appendChild(this.crear("li", "", punto.titulo)));
            ventana.appendChild(lista);
            terminar("reuniones.terminar_moviendo", "boton-crear", true);
            terminar("reuniones.terminar_sin_mover", "boton-cancelar", false);
        } else {
            ventana.appendChild(this.crear("p", "", idioma.texto("reuniones.confirmar_terminar")));
            terminar("reuniones.terminar", "boton-crear", true);
        }
        acciones.appendChild(this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", () => this.cerrarVentana()));
        ventana.appendChild(acciones);
    }

    // E-64: «¿Irás?» y quién ha avisado. Pulsar otra vez lo elegido lo quita.
    crearAsistencia(reunion) {
        const {asistencia} = this.datos;
        const bloque = this.crear("div", "asistencia-reunion");
        const propia = asistencia.find((aviso) => aviso.propio)?.ira;
        const selector = this.crearSelector(idioma.texto("reuniones.iras"), [
            [true, idioma.texto("reuniones.voy"), "opcion-si"],
            [false, idioma.texto("reuniones.no_voy"), "opcion-no"]
        ], propia, (ira, boton) => {
            boton.disabled = true;
            // Volver a pulsar lo elegido lo quita.
            this.datos.enviar("avisar_asistencia", {id: reunion.id, ira: propia === ira ? null : ira})
                .then(() => this.alCambiar())
                .catch((error) => {
                    boton.disabled = false;
                    alert(error.message);
                });
        });
        const nombres = (ira) => asistencia.filter((aviso) => aviso.ira === ira).map((aviso) => aviso.nombre);
        const lineas = this.crear("div", "nombres-reunion");
        lineas.append(this.lineaNombres("van", nombres(true)), this.lineaNombres("no_van", nombres(false)));
        bloque.append(lineas, selector);
        return bloque;
    }

    // E-64: las respuestas de los demás y la propia, que se cambia hasta que empieza la reunión.
    crearRespuestas(punto, clave) {
        const bloque = this.crear("div", "respuestas-punto");
        const ajenas = punto.respuestas.filter((respuesta) => !punto.puede_responder || !respuesta.propia);
        this.datos.pintoresRespuesta.delete(clave);
        if (!ajenas.length && !punto.puede_responder) {
            return null;
        }
        if (ajenas.length) {
            bloque.appendChild(this.crear("h5", "nombre-apartado", idioma.texto("reuniones.respuestas")));
        }
        ajenas.forEach((respuesta) => {
            const fila = this.crear("div", "respuesta-punto");
            fila.append(this.crear("strong", "", respuesta.nombre), this.crear("p", "explicacion-punto", respuesta.texto));
            bloque.appendChild(fila);
        });
        // E-72: quién está respondiendo ahora.
        const respondiendo = this.crear("p", "pie-punto escribiendo-acta");
        const pintar = () => {
            const nombres = [...new Set(this.datos.responden.get(punto.id)?.values() || [])];
            respondiendo.hidden = !nombres.length;
            respondiendo.textContent = nombres.length
                ? idioma.texto("reuniones.respondiendo", {n: nombres.length, nombres: nombres.join(", ")}) : "";
        };
        this.datos.pintoresRespuesta.set(clave, pintar);
        pintar();
        bloque.appendChild(respondiendo);
        if (punto.puede_responder) {
            const formulario = this.crear("form", "formulario-respuesta");
            const propia = punto.respuestas.find((respuesta) => respuesta.propia)?.texto || "";
            const etiqueta = this.crear("label", "nombre-apartado", idioma.texto("reuniones.tu_respuesta"));
            const texto = this.entrada("textarea", {rows: 1, maxLength: 2000, value: propia, id: "respuesta-" + clave});
            const ajustar = this.crecer(texto);
            etiqueta.htmlFor = texto.id;
            const guardar = this.botonIcono("correcto", idioma.texto("reuniones.guardar_respuesta"), null);
            guardar.type = "submit";
            const botones = this.crear("div", "botones-reunion");
            const enviar = (valor) => {
                guardar.disabled = true;
                this.datos.enviar("responder_punto", {id: punto.id, texto: valor})
                    .then(() => {
                        this.datos.estoyRespondiendo(punto.id, false);
                        document.activeElement?.blur();
                        return this.alCambiar();
                    })
                    .catch((error) => {
                        guardar.disabled = false;
                        alert(error.message);
                    });
            };
            botones.appendChild(guardar);
            if (propia) {
                botones.appendChild(this.botonIcono("borrar", idioma.texto("reuniones.quitar_respuesta"), () => enviar("")));
            }
            // Sin cambios no hay nada que guardar.
            const actualizar = () => {
                guardar.disabled = texto.value.trim() === propia;
                guardar.classList.toggle("marcado", !guardar.disabled);
            };
            // Si otra persona cambia algo mientras se escribe, esta parte no se repinta.
            bloque.sinGuardar = () => !guardar.disabled;
            texto.oninput = () => {
                ajustar();
                actualizar();
                this.datos.estoyRespondiendo(punto.id, !guardar.disabled);
            };
            actualizar();
            formulario.append(etiqueta, texto, botones);
            formulario.onsubmit = (evento) => {
                evento.preventDefault();
                enviar(texto.value);
            };
            bloque.appendChild(formulario);
        }
        return bloque;
    }

    // ---------- Acciones ----------

    confirmarYEnviar(pregunta, accion, datos, despues) {
        if (!confirm(pregunta)) {
            return;
        }
        this.datos.enviar(accion, datos).then(despues).catch((error) => alert(error.message));
    }

    anular(reunion) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_anular", {fecha: this.fechaReunion(reunion)}),
            "anular_reunion", {id: reunion.id}, () => {
                this.datos.idReunion = null;
                return this.alCambiar();
            });
    }

    // E-75: una terminada, con todo lo suyo. También desde los archivos de Puntos y Actas.
    borrarReunion(reunion, despues) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_reunion", {fecha: this.fechaReunion(reunion)}),
            "borrar_reunion", {id: reunion.id}, () => {
                if (this.datos.idReunion === reunion.id) {
                    this.datos.idReunion = null;
                }
                return despues();
            });
    }

    borrarPunto(punto) {
        this.confirmarYEnviar(idioma.texto("reuniones.confirmar_borrar_punto", {titulo: punto.titulo}),
            "borrar_punto", {id: punto.id}, () => this.alCambiar());
    }

    // ---------- Formularios ----------

    // Ventana común de la aplicación. Devuelve el contenido, para rellenarlo.
    abrirVentana(titulo, etiqueta = "form") {
        const contenedor = document.querySelector("#contenedor-formulario");
        const cuerpo = this.crear(etiqueta, "formulario vista-superficie vista-formulario formulario-reuniones");
        contenedor.replaceChildren(this.utilidades.crearCabeceraModal(titulo), cuerpo);
        document.querySelector("#modal-formulario").hidden = false;
        document.body.classList.add("modal-abierto");
        return cuerpo;
    }

    cerrarVentana() {
        document.querySelector("#modal-formulario").hidden = true;
        document.querySelector("#contenedor-formulario").replaceChildren();
        document.body.classList.remove("modal-abierto");
    }

    // Añade un campo con su etiqueta y devuelve el control.
    campo(formulario, texto, control, valor, ancho = false) {
        const grupo = this.crear("div", "campo" + (ancho ? " campo-ancho" : ""));
        const etiqueta = this.crear("label", "", texto);
        control.id = "reuniones-campo-" + formulario.querySelectorAll(".campo").length;
        etiqueta.htmlFor = control.id;
        if (control.type === "checkbox") {
            control.checked = Boolean(valor);
        } else {
            control.value = valor ?? "";
        }
        grupo.append(etiqueta, control);
        formulario.appendChild(grupo);
        return control;
    }

    entrada(tipo, atributos = {}) {
        const control = document.createElement(tipo === "textarea" ? "textarea" : "input");
        if (tipo !== "textarea") {
            control.type = tipo;
        }
        return Object.assign(control, atributos);
    }

    // opciones: [[valor, texto], …]
    selector(opciones) {
        const control = document.createElement("select");
        control.append(...opciones.map(([valor, texto]) => new Option(texto, valor)));
        return control;
    }

    // Botones y envío. Mientras se guarda no se puede pulsar otra vez.
    alGuardar(formulario, enviar, despues, cancelar = () => this.cerrarVentana()) {
        const guardar = this.crear("button", "boton boton-crear", idioma.texto("comun.guardar"));
        guardar.type = "submit";
        const acciones = this.crear("div", "acciones-formulario");
        acciones.append(guardar, this.boton(idioma.texto("comun.cancelar"), "boton-cancelar", cancelar));
        formulario.appendChild(acciones);
        this.utilidades.avisoObligatorios(formulario);
        formulario.onsubmit = (evento) => {
            evento.preventDefault();
            guardar.disabled = true;
            enviar().then(despues).catch((error) => {
                guardar.disabled = false;
                alert(error.message);
            });
        };
    }

    // E-73: una reunión nueva empieza con el día, la hora y el lugar habituales. Desde el calendario,
    // dia es el que esté marcado y alCrear, qué hacer después de guardar.
    crearReunion({dia = null, alCrear = null} = {}) {
        return this.datos.propuesta(dia)
            .then((propuesta) => this.formularioReunion(null, {propuesta, alCrear}))
            .catch((error) => alert(error.message));
    }

    formularioReunion(reunion, {propuesta = null, alCrear = null} = {}) {
        const formulario = this.abrirVentana(idioma.texto(reunion ? "reuniones.editar_reunion" : "reuniones.crear_reunion"));
        const fecha = this.campo(formulario, idioma.texto("reuniones.fecha_hora"),
            this.entrada("datetime-local", {required: true}), reunion ? reunion.fecha.substring(0, 16).replace(" ", "T") : propuesta.fecha);
        const lugar = this.campo(formulario, idioma.texto("reuniones.lugar"), this.entrada("text", {maxLength: 150}), reunion ? reunion.lugar : propuesta.lugar);
        if (propuesta?.hay_espera) {
            formulario.appendChild(this.crear("p", "ayuda-reuniones", idioma.texto("reuniones.entran_en_espera")));
        }
        this.alGuardar(formulario, () => this.datos.enviar("guardar_reunion", {
            id: reunion?.id, fecha: fecha.value, lugar: lugar.value
        }), ({id}) => {
            this.cerrarVentana();
            if (alCrear) {
                return alCrear();
            }
            this.datos.idReunion = id;
            return this.alCambiar();
        });
        fecha.focus();
    }

    formularioPunto(punto) {
        const formulario = this.abrirVentana(idioma.texto(punto ? "reuniones.editar_punto" : "reuniones.nuevo_punto"));
        const titulo = this.campo(formulario, idioma.texto("reuniones.titulo_punto"),
            this.entrada("text", {required: true, maxLength: 150}), punto?.titulo, true);
        const explicacion = this.campo(formulario, idioma.texto("reuniones.explicacion"),
            this.entrada("textarea", {rows: 5, maxLength: 5000}), punto?.explicacion, true);
        const apartado = this.campo(formulario, idioma.texto("reuniones.apartado"), this.selector([]));
        // Los de esta reunión solo valen en ella, y los quitados de ella, en las demás. El que ya tiene se queda.
        const ponerApartados = (idReunion, elegido) => {
            const aqui = Boolean(this.datos.reunion) && String(idReunion) === String(this.datos.reunion.id);
            const validos = this.datos.apartados.filter((opcion) => (aqui ? !opcion.quitado : opcion.reunion === null)
                || aqui && opcion.id === punto?.apartado);
            apartado.replaceChildren(new Option(idioma.texto("reuniones.sin_apartado"), ""),
                ...validos.map((opcion) => new Option(opcion.nombre, opcion.id)));
            apartado.value = validos.some((opcion) => String(opcion.id) === String(elegido)) ? elegido : "";
        };
        // Con alguna reunión creada se elige en cuál entra; si no, se queda en espera.
        const abiertas = this.datos.abiertas();
        // En la reunión en curso los puntos no se sacan desde aquí: se mueven.
        const enCurso = Boolean(punto) && this.datos.enCurso() && punto.reunion === this.datos.reunion.id;
        const destino = abiertas.length && !enCurso ? this.campo(formulario, idioma.texto("reuniones.para"), this.selector([
            ...abiertas.map((reunion) => [reunion.id, this.fechaCorta(reunion)]),
            ["", idioma.texto("reuniones.dejar_en_espera")]
        ]), punto ? punto.reunion : (abiertas.find((reunion) => reunion.id === this.datos.reunion?.id) || abiertas[0]).id) : null;
        ponerApartados(destino ? destino.value : punto?.reunion, punto?.apartado);
        if (destino) {
            destino.onchange = () => ponerApartados(destino.value, apartado.value);
        }
        const pedagogico = this.utilidades.tienePermiso("reuniones.ver_pedagogicos")
            ? this.campo(formulario, idioma.texto("reuniones.es_pedagogico"), this.entrada("checkbox"), punto?.pedagogico, true)
            : null;
        // Si otra persona lo ha cambiado a la vez, se enseña lo suyo encima. Guardar otra vez deja lo propio.
        let revision = punto?.revision;
        const alConflicto = (error) => {
            if (error.actual) {
                revision = error.actual.revision;
                formulario.querySelector(".conflicto-acta")?.remove();
                const aviso = this.crear("div", "conflicto-acta");
                aviso.append(this.crear("strong", "", idioma.texto("reuniones.conflicto_punto")),
                    this.crear("p", "explicacion-punto respuesta-punto",
                        [error.actual.titulo, error.actual.explicacion].filter(Boolean).join("\n")));
                formulario.prepend(aviso);
            }
            throw error;
        };
        this.alGuardar(formulario, () => this.datos.enviar("guardar_punto", {
            id: punto?.id,
            revision,
            titulo: titulo.value,
            explicacion: explicacion.value,
            apartado: apartado.value,
            reunion: enCurso ? punto.reunion : destino?.value,
            pedagogico: Boolean(pedagogico?.checked)
        }).catch(alConflicto), ({id}) => {
            this.idPunto = punto ? null : id;
            this.cerrarVentana();
            return this.alCambiar();
        });
        titulo.focus();
    }
}
