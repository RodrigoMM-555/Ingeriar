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

    constructor({utilidades, datosEventos, datosInicio, contenedor = "main > section"}) {
        this.utilidades = utilidades;
        this.datosEventos = datosEventos;
        this.datosInicio = datosInicio;
        this.selectorContenedor = contenedor;
        this.usuario = null;
        // Pantallas abiertas: cada entrada del historial guarda el número de la suya.
        this.pantallas = new Map();
        this.ultimoNumero = 0;
        this.actual = null;
        // Pantallas de cada pestaña (public/movil/*.js); las pone codigo.js. Sin ellas, la
        // pestaña abre la vista de escritorio dentro del armazón.
        this.agenda = null;
        this.educandos = null;
        this.galeria = null;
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

    crearBarraSuperior() {
        const barra = document.createElement("div");
        barra.className = "barra-movil";
        const atras = document.createElement("button");
        atras.type = "button";
        atras.className = "boton-atras-movil";
        atras.textContent = "‹";
        atras.setAttribute("aria-label", idioma.texto("movil.atras"));
        atras.title = idioma.texto("movil.atras");
        atras.addEventListener("click", () => window.history.back());
        const titulo = document.createElement("h1");
        titulo.className = "titulo-movil";
        // Nombre del grupo, a la derecha, como en la cabecera de escritorio.
        const grupo = document.createElement("span");
        grupo.className = "grupo-movil";
        grupo.textContent = document.querySelector("#nombre")?.textContent || "";
        barra.append(atras, titulo, grupo);
        document.body.prepend(barra);
        this.barra = {atras, titulo};
    }

    crearPestanas() {
        const familia = this.esFamilia();
        const vista = (clave) => () => this.enlaceVista(clave)?.click();
        this.pestanas = [
            {clave: "inicio", texto: "movil.inicio", icono: "⌂", pintar: (zona) => this.pintarInicio(zona)},
            {
                clave: "agenda",
                texto: "movil.agenda",
                icono: "▦",
                enlace: "calendario",
                pintar: this.agenda ? (zona) => this.agenda.pintarAgenda(zona) : vista("calendario")
            },
            {
                clave: "educandos",
                texto: familia ? "movil.mis_educandos" : "movil.educandos",
                icono: "☺",
                enlace: "educandos",
                pintar: this.educandos ? (zona) => this.educandos.pintarLista(zona) : vista("educandos")
            },
            {
                clave: "galeria",
                texto: "movil.galeria",
                icono: "▣",
                enlace: "galeria",
                pintar: this.galeria ? (zona) => this.galeria.pintarAlbumes(zona) : vista("galeria")
            },
            {clave: "mas", texto: "movil.mas", icono: "☰", pintar: (zona) => this.pintarMas(zona)}
        ].filter((pestana) => !pestana.enlace || this.enlaceVista(pestana.enlace));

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
            icono.textContent = pestana.icono;
            const texto = document.createElement("span");
            texto.textContent = idioma.texto(pestana.texto);
            boton.append(icono, texto);
            boton.addEventListener("click", () => this.mostrarPestana(pestana.clave));
            barra.appendChild(boton);
            pestana.boton = boton;
        });
        // Va después de main: el contenido se desplaza dentro de la sección, entre las dos barras.
        document.querySelector("main").after(barra);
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
        if (this.capa) {
            const cerrar = this.capa;
            this.capa = null;
            cerrar();
            if (numero === this.actual) {
                return;
            }
        }
        // Adelante hasta una capa ya cerrada: no hay nada que abrir.
        if (evento.state.capa) {
            return;
        }
        // Una ventana abierta (formulario, asistencia del tutor) se cierra antes de cambiar.
        const modal = document.querySelector("#modal-formulario");
        if (modal && !modal.hidden) {
            modal.querySelector(".modal-cerrar")?.click();
        }
        this.pintar(numero);
    }

    // Vuelve a dibujar la pantalla actual (p. ej., Inicio tras resolver un pendiente).
    repintar() {
        if (this.actual) {
            this.pintar(this.actual);
        }
    }

    pintar(numero) {
        const pantalla = this.pantallas.get(numero);
        this.actual = numero;
        this.barra.titulo.textContent = pantalla.titulo;
        this.barra.atras.hidden = pantalla.raiz;
        this.pestanas.forEach((pestana) => {
            const activa = pestana.clave === pantalla.pestana;
            pestana.boton.classList.toggle("activa", activa);
            if (activa) {
                pestana.boton.setAttribute("aria-current", "page");
            } else {
                pestana.boton.removeAttribute("aria-current");
            }
        });
        // Las miniaturas pendientes de la pantalla anterior ya no hacen falta.
        this.utilidades.vaciarColaMiniaturas();
        const zona = this.contenedor;
        zona.className = "vista vista-movil";
        zona.replaceChildren();
        zona.scrollTop = 0;
        pantalla.pintar(zona);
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
        const flecha = this.crear("span", "flecha-fila-movil", "›");
        flecha.setAttribute("aria-hidden", "true");
        boton.append(textos, flecha);
        boton.addEventListener("click", alPulsar);
        return boton;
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
    // [valor, texto]; al pulsar se marca con aria-pressed y se avisa con el valor.
    opciones(opciones, elegida, alElegir, clase = "") {
        const grupo = this.crear("div", ("opciones-movil " + clase).trim());
        const botones = opciones.map(([valor, texto]) => {
            const boton = this.crear("button", "opcion-movil", texto);
            boton.type = "button";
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

    // ---------- Inicio ----------

    pintarInicio(zona) {
        const nombre = this.usuario?.nombre || "";
        zona.appendChild(this.crear("p", "saludo-movil", idioma.texto("movil.saludo", {nombre})));
        const pendientes = this.crear("div", "bloque-movil");
        const proximos = this.crear("div", "bloque-movil");
        zona.append(pendientes, proximos);
        const cargando = this.crear("p", "sin-datos", idioma.texto("movil.cargando"));
        proximos.appendChild(cargando);

        if (this.esFamilia()) {
            this.datosInicio.cargar()
                .then((datos) => this.pintarPendientes(pendientes, datos.tutor?.pendientes || []))
                .catch((error) => this.mensaje(pendientes, error.message, "aviso-error"));
        }
        this.datosEventos.cargar()
            .then(() => {
                cargando.remove();
                proximos.appendChild(this.titulo(idioma.texto("movil.proximos_eventos")));
                const eventos = this.datosEventos.proximos().slice(0, 5);
                if (!eventos.length) {
                    this.mensaje(proximos, idioma.texto("movil.sin_proximos"));
                }
                eventos.forEach((evento) => {
                    const fila = this.fila(
                        evento.nombre || idioma.texto("calendario.evento"),
                        this.fechaEvento(evento),
                        () => this.agenda ? this.agenda.abrirEvento(evento.id) : this.mostrarPestana("agenda"),
                        "fila-evento-movil " + this.utilidades.claseTipoEvento(evento.tipo)
                    );
                    proximos.appendChild(fila);
                });
            })
            .catch((error) => {
                cargando.remove();
                this.mensaje(proximos, error.message, "aviso-error");
            });

        // El panel de escritorio sigue disponible (gráficas, cumpleaños, facturas).
        const panel = this.enlaceVista("dashboard");
        if (panel) {
            const ver = this.crear("button", "boton boton-cancelar boton-ancho-movil", idioma.texto("movil.ver_panel"));
            ver.type = "button";
            ver.addEventListener("click", () => this.abrirVista(panel));
            zona.appendChild(ver);
        }
    }

    // Pendientes del tutor: una fila por educando y evento, con lo que falta.
    pintarPendientes(zona, pendientes) {
        zona.appendChild(this.titulo(idioma.texto("movil.pendientes")));
        if (!pendientes.length) {
            this.mensaje(zona, idioma.texto("dashboard.sin_pendientes"));
            return;
        }
        const motivos = {
            confirmar: "dashboard.confirmar_asistencia",
            documentacion: "dashboard.falta_circular",
            corregir: "dashboard.circular_corregir"
        };
        pendientes.forEach((pendiente) => {
            const detalle = [
                pendiente.evento,
                idioma.texto(motivos[pendiente.motivo] || "dashboard.confirmar_asistencia")
            ].join(" · ");
            zona.appendChild(this.fila(
                pendiente.nombre || pendiente.educando,
                detalle,
                () => this.agenda && this.agenda.abrirResponder(pendiente.evento_id),
                "fila-pendiente-movil"
            ));
        });
    }

    // ---------- Más ----------

    pintarMas(zona) {
        // Quién ha entrado
        const perfil = this.crear("div", "perfil-movil vista-superficie");
        const avatar = this.crear("span", "avatar-usuario", (this.usuario?.nombre || "?").charAt(0).toUpperCase());
        avatar.setAttribute("aria-hidden", "true");
        const datos = this.crear("span", "datos-perfil-movil");
        datos.append(
            this.crear("strong", null, [this.usuario?.nombre, this.usuario?.apellidos].filter(Boolean).join(" ")),
            this.crear("span", "detalle-fila-movil", this.utilidades.nombreCargos(this.usuario || {}))
        );
        perfil.append(avatar, datos);
        zona.appendChild(perfil);

        // Las demás vistas del escritorio (ya filtradas por permisos al crear el menú). El
        // panel (dashboard) no se repite: se abre desde Inicio.
        const enPestanas = this.pestanas.map((pestana) => pestana.enlace).filter(Boolean).concat("dashboard");
        const otras = Array.from(document.querySelectorAll("#entidades > a"))
            .filter((enlace) => !enPestanas.includes(enlace.dataset.clave));
        if (otras.length) {
            zona.appendChild(this.titulo(idioma.texto("movil.otras_vistas")));
            const lista = this.crear("div", "lista-movil");
            otras.forEach((enlace) => lista.appendChild(this.fila(enlace.textContent, null, () => this.abrirVista(enlace))));
            zona.appendChild(lista);
        }

        // Cuenta: Configuración (si hay permiso), política, versión de escritorio y salir
        zona.appendChild(this.titulo(idioma.texto("movil.cuenta")));
        const cuenta = this.crear("div", "lista-movil");
        const configuracion = document.querySelector("#menu-usuario .opcion-configuracion");
        if (configuracion) {
            cuenta.appendChild(this.fila(configuracion.textContent, null, () => this.abrir({
                titulo: configuracion.textContent,
                pintar: () => configuracion.click()
            })));
        }
        cuenta.appendChild(this.fila(idioma.texto("privacidad.enlace"), null, () => {
            window.location.href = "privacidad.html";
        }));
        cuenta.appendChild(this.fila(idioma.texto("movil.version_escritorio"), idioma.texto("movil.version_escritorio_detalle"),
            () => IngeriarMovil.cambiar("escritorio")));
        zona.appendChild(cuenta);

        const salir = this.crear("button", "boton boton-borrar boton-ancho-movil", idioma.texto("cabecera.salir"));
        salir.type = "button";
        salir.addEventListener("click", () => document.querySelector("#cerrar-sesion").click());
        zona.appendChild(salir);
    }
}
