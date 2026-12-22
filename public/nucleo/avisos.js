// Avisos del usuario (E-19): los calcula el servidor (server/dominio/Avisos.php) según sus
// permisos y lo que ha elegido en «Mis preferencias». Aquí:
// - «Avisos» en el menú del usuario, con cuántos hay (también en el botón del menú), y la
//   pantalla con la lista; cada aviso lleva a donde se resuelve.
// - Notificaciones del dispositivo, si el usuario las activa en este dispositivo y el navegador
//   las admite. Si el servidor envía avisos push (E-53), el dispositivo se suscribe y le llegan
//   también con la aplicación cerrada; si no, son locales: se comprueban al abrir la aplicación,
//   al volver a ella y cada cuarto de hora mientras está abierta.
// - El apartado «Avisos» de «Mis preferencias».
class IngeriarAvisos {
    constructor({utilidades, alAbrir}) {
        this.utilidades = utilidades;
        // alAbrir(aviso): lleva a la pantalla que lo resuelve (lo decide codigo.js).
        this.alAbrir = alAbrir;
        this.lista = [];
        this.usuario = null;
        this.opcion = null;
        this.alCambiar = null;
    }

    static MINUTOS_COMPROBAR = 15;

    get admiteNotificaciones() {
        return "Notification" in window && "serviceWorker" in navigator;
    }

    // Clave de localStorage de este usuario: los ids ya notificados y si las ha activado.
    clave(nombre) {
        return "ingeriar-avisos-" + nombre + "-" + this.usuario;
    }

    get notificacionesActivas() {
        return this.admiteNotificaciones && Notification.permission === "granted" &&
            localStorage.getItem(this.clave("notificaciones")) === "1";
    }

    // E-53: este dispositivo está suscrito a los avisos push con este usuario.
    get pushActivo() {
        return localStorage.getItem(this.clave("push")) === "1";
    }

    iniciar(usuario, selectorMenu) {
        this.usuario = usuario.id;
        this.crearOpcion(selectorMenu);
        // Quien activó las notificaciones antes de que el servidor enviara push, se suscribe ya.
        if (this.notificacionesActivas && !this.pushActivo) {
            this.suscribirPush().catch(() => {});
        }
        const comprobar = () => this.cargar().catch(() => {});
        comprobar();
        setInterval(comprobar, IngeriarAvisos.MINUTOS_COMPROBAR * 60 * 1000);
        // Al volver a la aplicación (otra pestaña, el teléfono desbloqueado).
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "visible") {
                comprobar();
            }
        });
    }

    cargar() {
        return this.utilidades.obtenerJson("api/superapi.php?ruta=avisos").then((datos) => {
            this.lista = datos.avisos || [];
            this.pintarContador();
            this.notificarNuevos();
            if (this.alCambiar) {
                this.alCambiar();
            }
            return this.lista;
        });
    }

    // ---------- Menú y pantalla ----------

    crearOpcion(selectorMenu) {
        const menu = document.querySelector(selectorMenu);
        if (!menu) {
            return;
        }
        this.opcion = document.createElement("button");
        this.opcion.type = "button";
        this.opcion.className = "opcion-avisos";
        this.opcion.onclick = () => this.mostrar();
        // Detrás de Configuración, antes de la política de privacidad.
        (menu.querySelector('a[href="privacidad.html"]') || menu.querySelector("#cerrar-sesion")).before(this.opcion);
        this.pintarContador();
    }

    pintarContador() {
        const cuantos = this.lista.length;
        if (this.opcion) {
            this.opcion.replaceChildren(document.createTextNode(idioma.texto("avisos.menu")));
            if (cuantos) {
                const contador = document.createElement("span");
                contador.className = "contador-avisos";
                contador.textContent = String(cuantos);
                this.opcion.appendChild(contador);
            }
        }
        const boton = document.querySelector("#boton-menu-usuario");
        if (boton) {
            boton.classList.toggle("con-avisos", cuantos > 0);
            boton.setAttribute("aria-label", cuantos
                ? idioma.texto("avisos.menu_con_avisos", {n: cuantos})
                : idioma.texto("cabecera.menu"));
        }
    }

    // En el móvil, una pantalla del armazón; en el escritorio, la vista principal.
    mostrar() {
        if (typeof movil !== "undefined" && movil) {
            movil.abrir({titulo: idioma.texto("avisos.titulo"), pintar: (zona) => this.pintarPantalla(zona)});
            return;
        }
        const seccion = document.querySelector("main > section");
        vistaActual = "avisos";
        seccion.className = "vista vista-avisos";
        seccion.replaceChildren();
        const titulo = document.createElement("h2");
        titulo.textContent = idioma.texto("avisos.titulo");
        seccion.appendChild(titulo);
        const zona = document.createElement("div");
        seccion.appendChild(zona);
        this.pintarPantalla(zona);
    }

    pintarPantalla(zona) {
        const pintar = () => {
            zona.replaceChildren();
            this.pintarLista(zona);
        };
        pintar();
        this.alCambiar = () => zona.isConnected ? pintar() : (this.alCambiar = null);
        this.cargar().catch((error) => {
            zona.replaceChildren();
            const mensaje = document.createElement("p");
            mensaje.className = "aviso-error";
            mensaje.textContent = error.message;
            zona.appendChild(mensaje);
        });
    }

    pintarLista(zona) {
        if (!this.lista.length) {
            const vacio = document.createElement("p");
            vacio.className = "sin-datos";
            vacio.textContent = idioma.texto("avisos.ninguno");
            zona.appendChild(vacio);
        }
        const lista = document.createElement("div");
        lista.className = "lista-avisos";
        this.lista.forEach((aviso) => {
            const fila = document.createElement("article");
            fila.className = "aviso-usuario vista-superficie aviso-" + aviso.tipo;
            const textos = document.createElement("div");
            textos.className = "textos-aviso";
            const titulo = document.createElement("strong");
            titulo.textContent = aviso.titulo;
            const texto = document.createElement("span");
            texto.textContent = aviso.texto;
            textos.append(titulo, texto);
            const ir = document.createElement("button");
            ir.type = "button";
            ir.className = "boton boton-crear";
            ir.textContent = idioma.texto("avisos.ir");
            ir.onclick = () => this.alAbrir(aviso);
            fila.append(textos, ir);
            lista.appendChild(fila);
        });
        zona.appendChild(lista);
        const elegir = document.createElement("button");
        elegir.type = "button";
        elegir.className = "boton boton-cancelar elegir-avisos";
        elegir.textContent = idioma.texto("avisos.elegir");
        // En el móvil, Configuración se abre como pantalla del armazón (su propio botón).
        elegir.onclick = () => (document.querySelector(".opcion-configuracion-movil") ||
            document.querySelector(".opcion-configuracion"))?.click();
        zona.appendChild(elegir);
    }

    // ---------- Notificaciones del dispositivo ----------

    // Las nuevas (id no notificado antes en este dispositivo), como notificación del sistema. La
    // primera vez solo se apuntan: al activarlas no se recibe de golpe todo lo pendiente.
    // Con push no se notifican aquí: ya los envía el servidor (con el mismo tag).
    notificarNuevos() {
        if (!this.notificacionesActivas || this.pushActivo) {
            return;
        }
        let notificados;
        try {
            notificados = JSON.parse(localStorage.getItem(this.clave("notificados")));
        } catch {
            notificados = null;
        }
        const actuales = this.lista.map((aviso) => aviso.id);
        if (Array.isArray(notificados)) {
            const nuevos = this.lista.filter((aviso) => !notificados.includes(aviso.id));
            navigator.serviceWorker.ready.then((registro) => nuevos.forEach((aviso) =>
                registro.showNotification(aviso.titulo, {
                    body: aviso.texto,
                    tag: aviso.id,
                    icon: "api/pwa.php?accion=icono&tam=192",
                    data: {url: "index.html"}
                }))).catch(() => {});
        }
        // Solo se recuerdan los que siguen: si uno vuelve más tarde, se vuelve a notificar.
        localStorage.setItem(this.clave("notificados"), JSON.stringify(actuales));
    }

    activarNotificaciones() {
        return Notification.requestPermission().then((permiso) => {
            if (permiso !== "granted") {
                throw new Error(idioma.texto(permiso === "denied"
                    ? "avisos.notificaciones_bloqueadas" : "avisos.notificaciones_sin_permiso"));
            }
            localStorage.setItem(this.clave("notificaciones"), "1");
            localStorage.setItem(this.clave("notificados"), JSON.stringify(this.lista.map((aviso) => aviso.id)));
            // Si el push falla (servidor sin claves, navegador sin PushManager…), quedan las locales.
            return this.suscribirPush().catch(() => false);
        });
    }

    desactivarNotificaciones() {
        return this.anularPush().catch(() => {}).finally(() => {
            localStorage.removeItem(this.clave("notificaciones"));
            localStorage.removeItem(this.clave("notificados"));
        });
    }

    // E-53: suscribe este dispositivo a los avisos push y manda la suscripción al servidor.
    // Devuelve true si queda suscrito; false si el navegador o el servidor no lo permiten.
    suscribirPush() {
        if (!("PushManager" in window)) {
            return Promise.resolve(false);
        }
        return this.utilidades.obtenerJson("api/cuenta.php?accion=push_estado").then((estado) => {
            if (!estado.disponible) {
                return false;
            }
            const clave = IngeriarAvisos.bytesBase64Url(estado.clave_publica);
            return navigator.serviceWorker.ready.then((registro) => {
                const nueva = () => registro.pushManager.subscribe({userVisibleOnly: true, applicationServerKey: clave});
                return registro.pushManager.getSubscription()
                    // Una suscripción con otra clave (se cambiaron las del servidor) no sirve.
                    .then((actual) => actual && !IngeriarAvisos.mismaClave(actual, clave)
                        ? actual.unsubscribe().then(nueva) : actual || nueva());
            }).then((suscripcion) => this.utilidades.enviarJson("api/cuenta.php?accion=push_suscribir", suscripcion.toJSON()))
                .then(() => {
                    localStorage.setItem(this.clave("push"), "1");
                    return true;
                });
        });
    }

    // Quita la suscripción de este dispositivo (en el servidor y en el navegador).
    anularPush() {
        localStorage.removeItem(this.clave("push"));
        if (!("PushManager" in window) || !("serviceWorker" in navigator)) {
            return Promise.resolve();
        }
        return navigator.serviceWorker.ready
            .then((registro) => registro.pushManager.getSubscription())
            .then((suscripcion) => suscripcion && this.utilidades.enviarJson("api/cuenta.php?accion=push_anular",
                {endpoint: suscripcion.endpoint}).catch(() => null).then(() => suscripcion.unsubscribe()));
    }

    // Al salir de la sesión, el dispositivo deja de recibir los avisos de esta cuenta (otra
    // persona puede usarlo después). Las notificaciones locales siguen activadas para ella.
    cerrarSesion() {
        return this.pushActivo ? this.anularPush().catch(() => {}) : Promise.resolve();
    }

    static bytesBase64Url(texto) {
        const base64 = (texto + "=".repeat((4 - texto.length % 4) % 4)).replace(/-/g, "+").replace(/_/g, "/");
        return Uint8Array.from(atob(base64), (caracter) => caracter.charCodeAt(0));
    }

    static mismaClave(suscripcion, clave) {
        const actual = suscripcion.options?.applicationServerKey;
        if (!actual) {
            return true;
        }
        const bytes = new Uint8Array(actual);
        return bytes.length === clave.length && bytes.every((byte, indice) => byte === clave[indice]);
    }

    // ---------- «Mis preferencias» ----------

    crearApartadoPreferencias(configuracion) {
        const caja = configuracion.crearCaja(idioma.texto("avisos.preferencias_titulo"));
        const explicacion = document.createElement("p");
        explicacion.textContent = idioma.texto("avisos.preferencias_explicacion");
        const casillas = document.createElement("div");
        casillas.className = "opciones-avisos";
        casillas.textContent = idioma.texto("comun.cargando");
        caja.append(explicacion, casillas);
        const controles = {};
        this.utilidades.obtenerJson("api/cuenta.php?accion=avisos").then((datos) => {
            casillas.replaceChildren();
            const tipos = Object.entries(datos.preferencias || {});
            if (!tipos.length) {
                casillas.textContent = idioma.texto("avisos.sin_tipos");
                return;
            }
            tipos.forEach(([tipo, activo]) => {
                const opcion = document.createElement("label");
                opcion.className = "opcion-aviso";
                const casilla = document.createElement("input");
                casilla.type = "checkbox";
                casilla.checked = activo;
                controles[tipo] = casilla;
                opcion.append(casilla, document.createTextNode(idioma.texto("avisos.tipos." + tipo)));
                casillas.appendChild(opcion);
            });
            casillas.after(this.utilidades.crearAccionesGuardar(caja, () => this.utilidades.enviarJson(
                "api/cuenta.php?accion=guardar_avisos",
                {preferencias: Object.fromEntries(Object.entries(controles).map(([tipo, casilla]) => [tipo, casilla.checked]))}
            ).then(() => this.cargar())));
        }).catch((error) => {
            casillas.textContent = error.message;
        });
        caja.appendChild(this.crearNotificaciones());
        return caja;
    }

    // Notificaciones de este dispositivo: es una decisión de cada dispositivo (y del navegador),
    // no se guarda en el servidor.
    crearNotificaciones() {
        const bloque = document.createElement("div");
        bloque.className = "notificaciones-avisos";
        bloque.dataset.sinCambios = "1";
        const pintar = () => {
            bloque.replaceChildren();
            const estado = document.createElement("p");
            const disponible = this.admiteNotificaciones;
            const bloqueadas = disponible && Notification.permission === "denied";
            estado.textContent = idioma.texto(!disponible ? "avisos.notificaciones_no_disponibles"
                : bloqueadas ? "avisos.notificaciones_bloqueadas"
                    : !this.notificacionesActivas ? "avisos.notificaciones_inactivas"
                        : this.pushActivo ? "avisos.notificaciones_activas_push" : "avisos.notificaciones_activas");
            bloque.appendChild(estado);
            if (!disponible || bloqueadas) {
                return;
            }
            const boton = document.createElement("button");
            boton.type = "button";
            boton.className = "boton " + (this.notificacionesActivas ? "boton-cancelar" : "boton-crear");
            boton.textContent = idioma.texto(this.notificacionesActivas
                ? "avisos.desactivar_notificaciones" : "avisos.activar_notificaciones");
            boton.onclick = () => {
                boton.disabled = true;
                if (this.notificacionesActivas) {
                    this.desactivarNotificaciones().finally(pintar);
                    return;
                }
                this.activarNotificaciones().catch((error) => alert(error.message)).finally(pintar);
            };
            bloque.appendChild(boton);
        };
        pintar();
        return bloque;
    }
}
