// Aplicación instalable (E-19). Registra el service worker (public/sw.js), ofrece instalar la
// aplicación desde el menú del usuario y avisa cuando no hay conexión o lo que se ve es una
// copia guardada. Todo se activa solo si el navegador lo admite (detección de capacidades): en
// uno sin service worker la aplicación funciona igual, pero solo con conexión.
class IngeriarPwa {
    constructor() {
        this.peticionInstalar = null;
        this.botonInstalar = null;
        this.copiaMasAntigua = null;
        this.aviso = null;
        this.pendientes = 0;
        // E-71: textos del acta sin enviar, y cómo verlos.
        this.contarTextosActa = () => 0;
        this.verTextosActa = null;
        window.addEventListener("beforeinstallprompt", (evento) => {
            // Chrome y Edge ofrecen instalar: se guarda el evento y se muestra la opción del menú.
            evento.preventDefault();
            this.peticionInstalar = evento;
            this.actualizarBotonInstalar();
        });
        window.addEventListener("appinstalled", () => {
            this.peticionInstalar = null;
            this.actualizarBotonInstalar();
        });
        // «recuperada»: ha vuelto la red después de perderla con la página abierta.
        this.recuperada = false;
        window.addEventListener("offline", () => {
            this.recuperada = false;
            this.pintarAviso();
        });
        window.addEventListener("online", () => {
            this.recuperada = true;
            this.pintarAviso();
        });
        // Si la página se abre ya sin conexión no llega ningún evento «offline».
        if (!navigator.onLine) {
            document.addEventListener("DOMContentLoaded", () => this.pintarAviso());
        }
    }

    get admiteServiceWorker() {
        return "serviceWorker" in navigator;
    }

    // ¿Se está usando ya como aplicación instalada (sin barra del navegador)?
    get instalada() {
        return window.matchMedia("(display-mode: standalone)").matches || navigator.standalone === true;
    }

    // iPhone y iPad no lanzan beforeinstallprompt: se instala a mano desde «Compartir».
    // Los iPad recientes se presentan como Mac, pero tienen pantalla táctil.
    get esIos() {
        return /iPhone|iPad|iPod/.test(navigator.userAgent) ||
            (navigator.platform === "MacIntel" && navigator.maxTouchPoints > 1);
    }

    registrar() {
        if (!this.admiteServiceWorker) {
            return Promise.resolve(null);
        }
        return navigator.serviceWorker.register("sw.js").then((registro) => {
            // Lo que la página ya ha cargado (scripts, estilos) se guarda para abrirla sin conexión.
            window.addEventListener("load", () => this.guardarCargados(registro));
            if (document.readyState === "complete") {
                this.guardarCargados(registro);
            }
            return registro;
        }).catch(() => null);
    }

    guardarCargados(registro) {
        const trabajador = navigator.serviceWorker.controller || registro.active || registro.waiting || registro.installing;
        if (!trabajador) {
            return;
        }
        const urls = [location.href].concat(performance.getEntriesByType("resource")
            .filter((recurso) => ["script", "link", "css", "img"].includes(recurso.initiatorType))
            .map((recurso) => recurso.name));
        trabajador.postMessage({tipo: "guardar", urls});
    }

    // Borra los datos guardados para consultar sin conexión. Se llama en la pantalla de acceso:
    // allí se llega al salir de la sesión o cuando caduca, y otra persona puede entrar después.
    borrarDatos() {
        if (!("caches" in window)) {
            return Promise.resolve();
        }
        return caches.delete("ingeriar-datos").catch(() => false);
    }

    // Opción «Instalar la aplicación» en el menú del usuario. Solo se ve si se puede instalar:
    // cuando el navegador lo ha ofrecido o, en iPhone y iPad, si aún no está instalada.
    crearBotonInstalar(selectorMenu) {
        const menu = document.querySelector(selectorMenu);
        if (!menu || !this.admiteServiceWorker) {
            return;
        }
        const boton = document.createElement("button");
        boton.type = "button";
        boton.className = "opcion-instalar";
        boton.textContent = idioma.texto("pwa.instalar");
        boton.onclick = () => this.instalar();
        const salir = menu.querySelector("#cerrar-sesion");
        menu.insertBefore(boton, salir);
        this.botonInstalar = boton;
        this.actualizarBotonInstalar();
    }

    actualizarBotonInstalar() {
        if (this.botonInstalar) {
            this.botonInstalar.hidden = this.instalada || !(this.peticionInstalar || this.esIos);
        }
    }

    instalar() {
        if (!this.peticionInstalar) {
            alert(idioma.texto("pwa.instalar_ios"));
            return;
        }
        this.peticionInstalar.prompt();
        this.peticionInstalar.userChoice.finally(() => {
            this.peticionInstalar = null;
            this.actualizarBotonInstalar();
        });
    }

    // Respuestas hechas sin conexión (IngeriarColaRespuestas): el aviso cuenta las que faltan y
    // se envían ahora, cada vez que vuelve la red y al volver a la aplicación. Si el servidor rechaza alguna, se avisa.
    vigilarCola(cola, usuario) {
        if (!cola.disponible) {
            return;
        }
        cola.alCambiar = (cuantas) => {
            this.pendientes = cuantas;
            this.pintarAviso();
        };
        const enviar = () => cola.enviar(usuario).then((rechazadas) => {
            if (rechazadas.length) {
                alert(idioma.texto("pwa.respuestas_rechazadas", {n: rechazadas.length}) +
                    "\n\n" + rechazadas.join("\n"));
            }
        });
        window.addEventListener("online", enviar);
        // También al volver a la aplicación (desbloquear el teléfono, cambiar de pestaña): si lo
        // que falló fue el servidor y no la red, no llega ningún evento «online».
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "visible" && this.pendientes) {
                enviar();
            }
        });
        enviar();
    }

    // E-71: lo escrito en un acta que sigue en el dispositivo. Se envía ahora, al volver la red y al
    // volver a la aplicación.
    vigilarActas(datos, alVer) {
        this.verTextosActa = alVer;
        datos.borradores.alCambiar = () => {
            this.pintarAviso();
        };
        this.contarTextosActa = () => datos.borradoresSueltos();
        const enviar = () => datos.enviarBorradores();
        window.addEventListener("online", enviar);
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "visible" && datos.borradores.lista.size) {
                enviar();
            }
        });
        enviar();
    }

    // ---------- Funciones del dispositivo (solo si el navegador las tiene) ----------

    // Vibración corta para confirmar una acción en el móvil (no existe en iPhone ni en escritorio).
    vibrar(milisegundos = 30) {
        if ("vibrate" in navigator) {
            navigator.vibrate(milisegundos);
        }
    }

    // Menú «Compartir» del sistema (WhatsApp, correo…): móvil y algunos navegadores de escritorio.
    get puedeCompartir() {
        return typeof navigator.share === "function";
    }

    compartir(titulo, texto) {
        return navigator.share({title: titulo, text: texto}).catch((error) => {
            // Cerrar el menú sin elegir nada no es un error.
            if (error.name !== "AbortError") {
                alert(idioma.texto("pwa.no_compartido"));
            }
        });
    }

    // Enlace que abre el lugar en el mapa (la aplicación de mapas en el móvil). Solo se envía la
    // dirección, y solo si se pulsa.
    static urlMapa(lugar) {
        return "https://www.google.com/maps/search/?api=1&query=" + encodeURIComponent(lugar);
    }

    // Lo llama utilidades.obtenerJson cuando la respuesta viene de la copia guardada.
    marcarCopia(fecha) {
        if (!this.copiaMasAntigua || fecha < this.copiaMasAntigua) {
            this.copiaMasAntigua = fecha;
        }
        this.pintarAviso();
    }

    // Aviso fijo arriba: sin conexión, con la hora de los datos si se ven datos guardados, y las
    // respuestas que faltan por enviar. Con red y datos guardados (el servidor no respondió o la
    // red ha vuelto), un botón para cargar los datos actuales.
    pintarAviso() {
        const sinConexion = !navigator.onLine;
        const textosActa = this.contarTextosActa();
        if (!sinConexion && !this.copiaMasAntigua && !this.pendientes && !textosActa) {
            if (this.aviso) {
                this.aviso.hidden = true;
            }
            return;
        }
        if (!this.aviso) {
            this.aviso = document.createElement("div");
            this.aviso.className = "aviso-conexion";
            this.aviso.setAttribute("role", "status");
            document.body.appendChild(this.aviso);
        }
        const texto = document.createElement("span");
        const fecha = this.copiaMasAntigua
            ? idioma.fechaHora(new Date(this.copiaMasAntigua), {dateStyle: "short", timeStyle: "short"})
            : "";
        if (sinConexion) {
            if (this.copiaMasAntigua) {
                texto.textContent = idioma.texto("pwa.sin_conexion_copia", {fecha});
            } else {
                // Con data-texto, idioma.cargar() lo traduce si los textos llegan después.
                texto.dataset.texto = "pwa.sin_conexion";
                texto.textContent = idioma.texto("pwa.sin_conexion");
            }
        } else if (this.recuperada) {
            texto.textContent = idioma.texto("pwa.conexion_recuperada");
        } else if (this.copiaMasAntigua) {
            texto.textContent = idioma.texto("pwa.servidor_copia", {fecha});
        }
        const hijos = texto.textContent ? [texto] : [];
        if (this.pendientes) {
            const pendientes = document.createElement("span");
            pendientes.textContent = idioma.texto("pwa.respuestas_pendientes", {n: this.pendientes});
            hijos.push(pendientes);
        }
        if (textosActa) {
            const textos = document.createElement("span");
            textos.textContent = idioma.texto("pwa.textos_pendientes", {n: textosActa});
            const ver = document.createElement("button");
            ver.type = "button";
            ver.className = "boton";
            ver.textContent = idioma.texto("pwa.ver_textos");
            ver.onclick = () => this.verTextosActa();
            hijos.push(textos, ver);
        }
        if (!sinConexion && (texto.textContent || this.pendientes)) {
            const actualizar = document.createElement("button");
            actualizar.type = "button";
            actualizar.className = "boton";
            actualizar.textContent = idioma.texto("pwa.actualizar");
            actualizar.onclick = () => location.reload();
            hijos.push(actualizar);
        }
        this.aviso.classList.toggle("sin-conexion", sinConexion);
        this.aviso.replaceChildren(...hijos);
        this.aviso.hidden = false;
    }
}

const pwa = new IngeriarPwa();
pwa.registrar();
