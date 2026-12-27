// E-48: interfaz móvil propia. Es otra capa de presentación sobre la misma capa de datos
// (public/nucleo/datos/) que usa el escritorio: no pide nada nuevo al servidor.
//
// - Arranca sola si la pantalla mide 700 px o menos; en «Más» se puede pedir la de escritorio
//   y, desde el escritorio, volver a la móvil. La elección se guarda en el navegador.
// - Barra inferior con cinco pestañas (Inicio, Agenda, Educandos, Galería y Más) y barra
//   superior con el título y «Atrás».
// - Cada pantalla abierta es una entrada del historial del navegador (history.pushState):
//   el botón Atrás del teléfono vuelve a la pantalla anterior.
// - Todo se dibuja dentro de «main > section», el mismo contenedor que el escritorio, así las
//   vistas que aún no tienen pantalla propia se abren dentro del armazón con la adaptación
//   del E-25.
class IngeriarMovil {
    static CLAVE_INTERFAZ = "ingeriar.interfaz";

    // ¿Se usa la interfaz móvil? Manda lo que el usuario haya elegido; si no ha elegido, el ancho.
    static elegida() {
        let guardada = null;
        try {
            guardada = localStorage.getItem(IngeriarMovil.CLAVE_INTERFAZ);
        } catch (error) {
            guardada = null;
        }
        if (guardada === "movil" || guardada === "escritorio") {
            return guardada === "movil";
        }
        return window.matchMedia("(max-width:700px)").matches;
    }

    // Guarda la elección («movil» o «escritorio») y recarga la página con esa interfaz.
    static cambiar(interfaz) {
        try {
            localStorage.setItem(IngeriarMovil.CLAVE_INTERFAZ, interfaz);
        } catch (error) {
            // Sin almacenamiento (modo privado estricto) la elección dura hasta recargar.
        }
        window.location.reload();
    }

    constructor({utilidades, contenedor = "main > section"}) {
        this.utilidades = utilidades;
        this.selectorContenedor = contenedor;
        this.usuario = null;
        // Pantallas abiertas: cada entrada del historial guarda el número de la suya.
        this.pantallas = new Map();
        this.ultimoNumero = 0;
        this.actual = null;
        // Pantallas de cada pestaña (public/movil/*.js); las pone codigo.js. Sin ellas, la
        // pestaña abre la vista de escritorio dentro del armazón.
        this.inicio = null;
        this.agenda = null;
        this.educandos = null;
        this.galeria = null;
        // E-51: vistas de «Más» con pantalla móvil propia, por la clave de su enlace:
        // {inventario: (zona) => …}. Las demás se abren con la adaptación del E-25.
        this.vistasPropias = {};
        this.capa = null;
        // Si devuelve false no se cambia de pantalla (Configuración con cambios sin guardar).
        this.puedeSalir = null;
    }

    get contenedor() {
        return document.querySelector(this.selectorContenedor);
    }

    // Monta el armazón y abre Inicio. Se llama cuando el menú de escritorio ya está creado,
    // porque «Más» y las pestañas reutilizan sus enlaces (ya filtrados por permisos).
    iniciar(usuario) {
        this.usuario = usuario;
        document.body.classList.add("modo-movil");
        this.crearBarraSuperior();
        this.crearPestanas();
        window.addEventListener("popstate", (evento) => this.alVolverHistorial(evento));
        this.mostrarPestana("inicio", {reemplazar: true});
        this.vigilarVentana();
    }

    // E-51: una ventana abierta (formularios, mover, documentación, la vista previa de
    // imprimir…) es un paso más del historial, así Atrás solo la cierra. Si se cierra sola
    // (Guardar, Cancelar, ✕, Escape), se quita ese paso; la vuelta llega a la misma pantalla y
    // no se repinta (alVolverHistorial).
    vigilarVentana() {
        this.ventanaEnHistorial = false;
        new MutationObserver(() => {
            const abierta = this.hayVentana();
            if (abierta && !this.ventanaEnHistorial) {
                this.ventanaEnHistorial = true;
                window.history.pushState({movil: this.actual, ventana: true}, "");
            } else if (!abierta && this.ventanaEnHistorial) {
                this.ventanaEnHistorial = false;
                window.history.back();
            }
        }).observe(document.body, {attributes: true, attributeFilter: ["hidden", "open"], subtree: true, childList: true});
    }

    // La ventana de formularios (#modal-formulario) o un <dialog> abiertos.
    hayVentana() {
        const modal = document.querySelector("#modal-formulario");
        return Boolean((modal && !modal.hidden) || document.querySelector("dialog[open]"));
    }

    cerrarVentanas() {
        document.querySelectorAll("dialog[open]").forEach((ventana) => ventana.close());
        const modal = document.querySelector("#modal-formulario");
        if (modal && !modal.hidden) {
            modal.querySelector(".modal-cerrar")?.click();
        }
    }

    // Enlace del menú de escritorio de una vista («calendario», «educandos»…), si el usuario la tiene.
    enlaceVista(clave) {
        return document.querySelector(`#entidades a[data-clave="${clave}"]`);
    }

    // El tutor (y el futuro comité, E-42) responde por sus educandos; el monitor ve todas
    // las asistencias. Se decide por permisos, no por el nombre del cargo.
    esFamilia() {
        return this.utilidades.tienePermiso("asistencia.responder_propios") &&
            !this.utilidades.tienePermiso("asistencia.ver_todas");
    }

    // ---------- Armazón ----------

    // Barra superior: a la izquierda «Atrás» (o el logo del grupo en las pantallas de las
    // pestañas), en el centro el título con el nombre del grupo debajo y a la derecha la cuenta.
    crearBarraSuperior() {
        const barra = document.createElement("div");
        barra.className = "barra-movil";
        const izquierda = this.crear("span", "izquierda-barra-movil");
        const atras = document.createElement("button");
        atras.type = "button";
        atras.className = "boton-atras-movil";
        iconos.ponerEn(atras, "anterior");
        atras.setAttribute("aria-label", idioma.texto("movil.atras"));
        atras.title = idioma.texto("movil.atras");
        atras.addEventListener("click", () => window.history.back());
        const logoEscritorio = document.querySelector("#logo-grupo");
        const logo = document.createElement("img");
        logo.className = "logo-movil";
        logo.alt = "";
        logo.hidden = true;
        if (logoEscritorio && !logoEscritorio.hidden && logoEscritorio.getAttribute("src")) {
            logo.src = logoEscritorio.getAttribute("src");
        }
        izquierda.append(atras, logo);
        const textos = this.crear("span", "textos-barra-movil");
        const titulo = this.crear("h1", "titulo-movil");
        const grupo = this.crear("span", "grupo-movil", document.querySelector("#nombre")?.textContent || "");
        textos.append(titulo, grupo);
        barra.append(izquierda, textos, this.prepararCuenta());
        document.body.prepend(barra);
        this.barra = {atras, titulo, logo};
    }

    // La cuenta va arriba a la derecha, como en la web: se reutiliza el bloque de sesión de la
    // cabecera de escritorio (su botón y su menú, con el mismo comportamiento de codigo.js:
    // Escape, clic fuera, tabulador). En el móvil el botón muestra la inicial del usuario, el
    // menú empieza con su nombre y cargos, y se añade «Versión de escritorio». Configuración
    // se abre como una pantalla más del armazón (con su título y «Atrás»).
    prepararCuenta() {
        const sesion = document.querySelector(".sesion-actual");
        const boton = sesion.querySelector("#boton-menu-usuario");
        const menu = sesion.querySelector("#menu-usuario");
        boton.textContent = (this.usuario?.nombre || "?").charAt(0).toUpperCase();
        boton.classList.add("boton-cuenta-movil");

        const perfil = this.crear("div", "perfil-menu-movil");
        perfil.append(
            this.crear("strong", null, [this.usuario?.nombre, this.usuario?.apellidos].filter(Boolean).join(" ")),
            this.crear("span", "detalle-fila-movil", this.utilidades.nombreCargos(this.usuario || {}))
        );
        menu.prepend(perfil);

        const configuracion = menu.querySelector(".opcion-configuracion");
        if (configuracion) {
            const abrir = this.crear("button", "opcion-configuracion-movil", configuracion.textContent);
            abrir.type = "button";
            abrir.addEventListener("click", () => this.abrir({
                titulo: configuracion.textContent,
                pintar: () => configuracion.click()
            }));
            configuracion.after(abrir);
        }
        const escritorio = this.crear("button", "opcion-version-escritorio", idioma.texto("movil.version_escritorio"));
        escritorio.type = "button";
        escritorio.addEventListener("click", () => IngeriarMovil.cambiar("escritorio"));
        menu.querySelector("#cerrar-sesion").before(escritorio);
        return sesion;
    }

    crearPestanas() {
        const familia = this.esFamilia();
        const vista = (clave) => () => this.enlaceVista(clave)?.click();
        this.pestanas = [
            {clave: "inicio", texto: "movil.inicio", icono: "inicio", pintar: (zona) => this.inicio?.pintar(zona)},
            {
                clave: "agenda",
                texto: "movil.agenda",
                icono: "calendario",
                enlace: "calendario",
                pintar: this.agenda ? (zona) => this.agenda.pintarAgenda(zona) : vista("calendario")
            },
            // E-80: monitores y comité entran en las reuniones desde aquí; su galería está en «Más».
            {
                clave: "reunion",
                texto: "menu.reunion",
                icono: "reunion",
                enlace: "reunion",
                alPulsar: () => this.reuniones.irALaQueToca(),
                pintar: (zona) => this.reuniones.pintarReunion(zona)
            },
            {
                clave: "educandos",
                texto: familia ? "movil.mis_educandos" : "movil.educandos",
                icono: "educandos",
                enlace: "educandos",
                pintar: this.educandos ? (zona) => this.educandos.pintarLista(zona) : vista("educandos")
            },
            {
                clave: "galeria",
                texto: "movil.galeria",
                icono: "galeria",
                enlace: "galeria",
                pintar: this.galeria ? (zona) => this.galeria.pintarAlbumes(zona) : vista("galeria")
            },
            {clave: "mas", texto: "movil.mas", icono: "mas", pintar: (zona) => this.pintarMas(zona)}
        ].filter((pestana) => !pestana.enlace || this.enlaceVista(pestana.enlace))
            .filter((pestana) => pestana.clave !== "galeria" || !this.enlaceVista("reunion"));
        // «Más» solo tiene las vistas que dependen del cargo; sin ninguna (el tutor), no sale.
        if (!this.otrasVistas().length) {
            this.pestanas = this.pestanas.filter((pestana) => pestana.clave !== "mas");
        }

        const barra = document.createElement("nav");
        barra.className = "pestanas-movil";
        barra.setAttribute("aria-label", idioma.texto("movil.navegacion"));
        barra.style.setProperty("--pestanas", String(this.pestanas.length));
        this.pestanas.forEach((pestana) => {
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "pestana-movil";
            boton.dataset.pestana = pestana.clave;
            const icono = document.createElement("span");
            icono.className = "icono-pestana";
            icono.setAttribute("aria-hidden", "true");
            icono.appendChild(iconos.crear(pestana.icono));
            const texto = document.createElement("span");
            texto.textContent = idioma.texto(pestana.texto);
            boton.append(icono, texto);
            boton.addEventListener("click", () => {
                pestana.alPulsar?.();
                this.mostrarPestana(pestana.clave);
            });
            barra.appendChild(boton);
            pestana.boton = boton;
        });
        // Va después de main: el contenido se desplaza dentro de la sección, entre las dos barras.
        document.querySelector("main").after(barra);
        this.barraPestanas = barra;
    }

    // Al encender o apagar las reuniones en Configuración cambian las pestañas.
    rehacerPestanas() {
        if (this.barraPestanas && this.pestanas.some(({clave}) => clave === "reunion") !== Boolean(this.enlaceVista("reunion"))) {
            this.barraPestanas.remove();
            this.crearPestanas();
            this.marcarPestana(this.pantallaActual().pestana);
        }
    }

    marcarPestana(clave) {
        this.pestanas.forEach((pestana) => {
            const activa = pestana.clave === clave;
            pestana.boton.classList.toggle("activa", activa);
            if (activa) {
                pestana.boton.setAttribute("aria-current", "page");
            } else {
                pestana.boton.removeAttribute("aria-current");
            }
        });
    }

    // ---------- Pantallas e historial ----------

    // Abre la pantalla raíz de una pestaña. Cada cambio de pestaña es una entrada nueva del
    // historial, así Atrás también vuelve a la pestaña anterior.
    mostrarPestana(clave, {reemplazar = false} = {}) {
        const pestana = this.pestanas.find((candidata) => candidata.clave === clave);
        if (!pestana) {
            return;
        }
        this.registrar({
            titulo: idioma.texto(pestana.texto),
            pestana: clave,
            raiz: true,
            pintar: pestana.pintar
        }, reemplazar);
    }

    // Abre una pantalla hija dentro de la pestaña actual: {titulo, pintar(zona)}.
    abrir(pantalla) {
        const madre = this.pantallas.get(this.actual);
        this.registrar({...pantalla, pestana: madre ? madre.pestana : "inicio", raiz: false}, false);
    }

    // Abre dentro del armazón una vista de escritorio (con la adaptación del E-25).
    abrirVista(enlace) {
        this.abrir({titulo: enlace.textContent, pintar: () => enlace.click()});
    }

    registrar(pantalla, reemplazar) {
        if (!reemplazar && this.puedeSalir && !this.puedeSalir()) {
            return;
        }
        // Con una capa abierta (un grupo de Configuración), la pantalla nueva ocupa su sitio en el historial.
        if (this.capa) {
            this.capa = null;
            reemplazar = true;
        }
        this.ultimoNumero++;
        this.pantallas.set(this.ultimoNumero, pantalla);
        const estado = {movil: this.ultimoNumero};
        if (reemplazar) {
            window.history.replaceState(estado, "");
        } else {
            window.history.pushState(estado, "");
        }
        this.pintar(this.ultimoNumero);
    }

    // Capa a pantalla completa sobre la pantalla actual (el visor de fotos): es una entrada
    // más del historial, así Atrás la cierra sin repintar lo de debajo. «cerrar» la quita del
    // documento; para cerrarla desde un botón se llama a cerrarCapa().
    abrirCapa(cerrar) {
        this.capa = cerrar;
        window.history.pushState({movil: this.actual, capa: true}, "");
    }

    cerrarCapa() {
        if (this.capa) {
            window.history.back();
        }
    }

    alVolverHistorial(evento) {
        const numero = evento.state && evento.state.movil;
        if (!numero || !this.pantallas.has(numero)) {
            return;
        }
        // Atrás con una ventana abierta: solo se cierra.
        if (this.ventanaEnHistorial) {
            this.ventanaEnHistorial = false;
            this.cerrarVentanas();
            // E-85: si ha preguntado antes de cerrarse y se ha dicho que no, sigue abierta y
            // recupera su paso del historial.
            if (this.hayVentana()) {
                this.ventanaEnHistorial = true;
                window.history.pushState({movil: this.actual, ventana: true}, "");
                return;
            }
            if (numero === this.actual) {
                return;
            }
        }
        // Si se llega a la entrada de la propia capa (al cerrar una ventana abierta encima), sigue abierta.
        if (this.capa && !evento.state.capa) {
            const cerrar = this.capa;
            this.capa = null;
            cerrar();
            if (numero === this.actual) {
                return;
            }
        }
        // Adelante hasta una capa o una ventana ya cerradas, o la vuelta tras cerrar una
        // ventana: se sigue en la misma pantalla, sin repintar.
        if (evento.state.capa || evento.state.ventana || numero === this.actual) {
            return;
        }
        // Por si quedara una ventana abierta, se cierra antes de cambiar de pantalla.
        this.cerrarVentanas();
        this.pintar(numero);
    }

    pantallaActual() {
        return this.pantallas.get(this.actual);
    }

    // Vuelve a dibujar la pantalla actual (p. ej., Inicio tras resolver un pendiente).
    repintar() {
        if (this.actual) {
            this.pintar(this.actual);
        }
    }

    actualizarTitulo() {
        const {titulo} = this.pantallaActual();
        this.barra.titulo.textContent = typeof titulo === "function" ? titulo() : titulo;
    }

    pintar(numero) {
        const pantalla = this.pantallas.get(numero);
        // E-50: hacia dónde se va, para la animación de entrada: al volver atrás (un número de
        // pantalla menor) entra desde la izquierda; una pestaña nueva, con un fundido; una
        // pantalla hija, desde la derecha. Repintar la misma pantalla no se anima.
        let entrada = null;
        if (this.actual && numero < this.actual) {
            entrada = "entrar-izquierda";
        } else if (numero !== this.actual) {
            entrada = pantalla.raiz ? "entrar-fundido" : "entrar-derecha";
        }
        this.actual = numero;
        // El título puede ser una función: así cambia si se renombra lo que se ve.
        this.actualizarTitulo();
        this.barra.atras.hidden = pantalla.raiz;
        this.marcarPestana(pantalla.pestana);
        // Las miniaturas pendientes de la pantalla anterior ya no hacen falta.
        this.utilidades.vaciarColaMiniaturas();
        // En las pantallas de las pestañas, el logo del grupo ocupa el sitio de «Atrás».
        this.barra.logo.hidden = !pantalla.raiz || !this.barra.logo.getAttribute("src");
        const zona = this.contenedor;
        zona.className = "vista vista-movil";
        if (entrada) {
            // Leer offsetWidth obliga al navegador a aplicar el cambio de clase: así la
            // animación vuelve a empezar aunque la clase sea la misma que la vez anterior.
            void zona.offsetWidth;
            zona.classList.add(entrada);
        }
        zona.scrollTop = 0;
        this.utilidades.abrirPantalla(() => {
            zona.replaceChildren();
            return pantalla.pintar(zona);
        });
    }

    // ---------- Piezas comunes ----------

    crear(etiqueta, clase, texto) {
        const elemento = document.createElement(etiqueta);
        if (clase) {
            elemento.className = clase;
        }
        if (texto !== undefined && texto !== null) {
            elemento.textContent = texto;
        }
        return elemento;
    }

    titulo(texto) {
        return this.crear("h2", "titulo-bloque-movil", texto);
    }

    // Fila pulsable de una lista: título, detalle opcional y flecha.
    fila(titulo, detalle, alPulsar, clase = "") {
        const boton = this.crear("button", ("fila-movil " + clase).trim());
        boton.type = "button";
        const textos = this.crear("span", "textos-fila-movil");
        textos.appendChild(this.crear("strong", null, titulo));
        if (detalle) {
            textos.appendChild(this.crear("span", "detalle-fila-movil", detalle));
        }
        const flecha = this.crear("span", "flecha-fila-movil");
        flecha.appendChild(iconos.crear("siguiente"));
        flecha.setAttribute("aria-hidden", "true");
        boton.append(textos, flecha);
        boton.addEventListener("click", alPulsar);
        return boton;
    }

    // E-50: esqueleto mientras llegan los datos (utilidades.crearEsqueleto).
    esqueleto(zona, forma = "filas") {
        zona.appendChild(this.utilidades.crearEsqueleto(forma));
    }

    mensaje(zona, texto, clase = "sin-datos") {
        zona.appendChild(this.crear("p", clase, texto));
    }

    boton(texto, clase, alPulsar) {
        const boton = this.crear("button", "boton " + clase, texto);
        boton.type = "button";
        if (alPulsar) {
            boton.addEventListener("click", alPulsar);
        }
        return boton;
    }

    // Grupo de botones de los que uno está elegido (Lista/Mes, secciones…). Cada opción es
    // [valor, texto, color opcional]; al pulsar se marca con aria-pressed y se avisa con el valor.
    opciones(opciones, elegida, alElegir, clase = "") {
        const grupo = this.crear("div", ("opciones-movil " + clase).trim());
        const botones = opciones.map(([valor, texto, color]) => {
            const boton = this.crear("button", "opcion-movil" + (color ? " opcion-con-color" : ""), texto);
            boton.type = "button";
            if (color) {
                boton.style.setProperty("--color-seccion", color);
            }
            boton.setAttribute("aria-pressed", String(valor === elegida));
            boton.addEventListener("click", () => {
                botones.forEach((otro) => otro.setAttribute("aria-pressed", String(otro === boton)));
                alElegir(valor);
            });
            grupo.appendChild(boton);
            return boton;
        });
        return grupo;
    }

    // Nombre de una sección a partir de su código (el catálogo lo deja configuracion.js en
    // <html data-secciones>).
    nombreSeccion(codigo) {
        if (!codigo || codigo === "sin_seccion") {
            return idioma.texto("asistencia.sin_seccion");
        }
        try {
            const secciones = JSON.parse(document.documentElement.dataset.secciones || "[]");
            return secciones.find((seccion) => seccion.codigo === codigo)?.nombre || codigo;
        } catch (error) {
            return codigo;
        }
    }

    // Etiqueta con el nombre de la sección. E-50: pastilla del color de la sección (antes, fondo
    // suave) con el texto blanco u oscuro, el que se lea mejor (como en el escritorio).
    etiquetaSeccion(codigo) {
        const etiqueta = this.crear("span", "etiqueta-seccion-movil", this.nombreSeccion(codigo));
        const color = this.colorSeccion(codigo);
        etiqueta.style.setProperty("--color-seccion", color);
        if (/^#[0-9a-fA-F]{6}$/.test(color)) {
            etiqueta.style.setProperty("--color-texto-seccion", IngeriarConfiguracion.textoSobre(color));
        }
        return etiqueta;
    }

    // Botones de sección: «Todas» y las que se pasan, cada una con su color.
    opcionesSecciones(secciones, elegida, alElegir) {
        return this.opciones(
            [[null, idioma.texto("movil.todas")],
                ...secciones.map((codigo) => [codigo, this.nombreSeccion(codigo), this.colorSeccion(codigo)])],
            elegida, alElegir, "opciones-secciones-movil"
        );
    }

    // Color de una sección en el catálogo (el que se elige en Configuración); sin él, el del grupo.
    colorSeccion(codigo) {
        try {
            const secciones = JSON.parse(document.documentElement.dataset.secciones || "[]");
            const color = secciones.find((seccion) => seccion.codigo === codigo)?.color;
            if (color) {
                return color;
            }
        } catch (error) {
            // Sin catálogo, el color del grupo.
        }
        return "var(--color_corporativo)";
    }

    // «14 mar 2027, 10:00»
    fechaHora(valor) {
        if (!valor) {
            return idioma.texto("comun.sin_indicar");
        }
        const fecha = idioma.convertirFecha(valor);
        return Number.isNaN(fecha.getTime())
            ? String(valor)
            : idioma.fechaHora(fecha, {dateStyle: "medium", timeStyle: "short"});
    }

    // «sáb. 14 mar · 10:00» (sin la hora si el evento dura todo el día).
    fechaEvento(evento) {
        const inicio = evento.fecha_inicio || "";
        const dia = idioma.fecha(inicio.substring(0, 10), {weekday: "short", day: "numeric", month: "short"});
        const hora = inicio.substring(11, 16);
        return hora && hora !== "00:00" ? dia + " · " + hora : dia;
    }

    // ---------- Más ----------

    // Vistas del menú de escritorio que no tienen pestaña (ya filtradas por permisos al crear
    // el menú). El panel (dashboard) no se repite: su contenido está en Inicio.
    otrasVistas() {
        const conPestana = ["dashboard", ...this.pestanas.map((pestana) => pestana.enlace)];
        return Array.from(document.querySelectorAll("#entidades > a"))
            .filter((enlace) => !conPestana.includes(enlace.dataset.clave));
    }

    // Más: solo las vistas que dependen del cargo (la cuenta está arriba a la derecha).
    // E-29 (parte 2): como en el menú de escritorio, primero las que no tienen comisión y después
    // un bloque por comisión con su título (el menú ya está ordenado así: ordenarMenu).
    pintarMas(zona) {
        let lista = null;
        let comision;
        this.otrasVistas().forEach((enlace) => {
            if (lista === null || enlace.dataset.comision !== comision) {
                comision = enlace.dataset.comision;
                if (comision) {
                    zona.appendChild(this.crear("h2", "titulo-grupo-mas", enlace.dataset.nombreComision));
                }
                lista = this.crear("div", "lista-movil");
                zona.appendChild(lista);
            }
            const propia = this.vistasPropias[enlace.dataset.clave];
            lista.appendChild(this.fila(enlace.textContent, null, propia
                ? () => this.abrir({titulo: enlace.textContent, pintar: propia})
                : () => this.abrirVista(enlace)));
        });
    }
}
