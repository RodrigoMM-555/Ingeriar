// Service worker de la aplicación instalable (E-19). Está en la raíz de public/ para poder
// atender a todas las páginas. Cuatro tipos de petición:
//
// - Páginas (index.html, login.html…): primero la red; sin conexión, la copia guardada.
// - Scripts, estilos e imágenes con «?v=»: no cambian nunca (al cambiar el archivo cambia la
//   versión), así que se sirven de la copia y solo se piden si no están.
// - Resto de archivos propios (textos de idioma, iconos): primero la red y, sin ella, la copia.
// - API: solo algunas lecturas (ver DATOS_GUARDADOS) se guardan para consultarlas sin conexión,
//   y la copia lleva la cabecera X-Ingeriar-Copia con la hora en que se guardó. Nada más de la
//   API se guarda: ni documentos, ni fotos, ni escrituras.
//
// Privacidad: los datos guardados son solo los que el usuario ya puede ver, y se borran al
// volver a la pantalla de acceso (login.js), que es por donde se pasa al salir de la sesión o
// cuando caduca.

const VERSION = "20261227t";
const CACHE_ARMAZON = "ingeriar-armazon-" + VERSION;
const CACHE_DATOS = "ingeriar-datos";
const PAGINAS = ["index.html", "login.html", "contrasena.html", "privacidad.html"];

// Lecturas de la API que se pueden consultar sin conexión: archivo → valores de ?ruta= o ?accion=.
// En «tabla» solo las de eventos y educandos (la Agenda y «Mis educandos»).
const DATOS_GUARDADOS = {
    "superapi.php": ["usuario_actual", "configuracion", "modulos", "entidades", "catalogos",
        "dashboard", "tabla", "asistencia_tutor", "asistencia_evento", "avisos"],
    "inventario.php": ["datos"],
    // E-71: de las reuniones, solo la próxima (o la que está en curso); ver guardarReunion.
    "reuniones.php": ["reunion", "calendario", "mis_tareas"]
};
const TABLAS_GUARDADAS = ["eventos", "educandos"];

self.addEventListener("install", (evento) => {
    evento.waitUntil(caches.open(CACHE_ARMAZON)
        .then((cache) => cache.addAll(PAGINAS.map((pagina) => new Request(pagina, {cache: "reload"}))))
        .then(() => self.skipWaiting()));
});

// Al activar una versión nueva se borran las copias del armazón anterior.
self.addEventListener("activate", (evento) => {
    evento.waitUntil(caches.keys()
        .then((nombres) => Promise.all(nombres
            .filter((nombre) => nombre.startsWith("ingeriar-armazon-") && nombre !== CACHE_ARMAZON)
            .map((nombre) => caches.delete(nombre))))
        .then(() => self.clients.claim()));
});

// Mensajes de las páginas (public/nucleo/pwa.js):
// - {tipo: "guardar", urls}: archivos que la página ya ha cargado, para tenerlos sin conexión.
// - {tipo: "borrar-datos"}: se ha salido de la sesión.
self.addEventListener("message", (evento) => {
    const mensaje = evento.data || {};
    if (mensaje.tipo === "guardar" && Array.isArray(mensaje.urls)) {
        evento.waitUntil(caches.open(CACHE_ARMAZON).then((cache) => Promise.all(mensaje.urls
            .map((url) => new URL(url, self.location.href))
            .filter((url) => url.origin === self.location.origin && !url.pathname.includes("/api/"))
            .map((url) => cache.match(url).then((guardada) => guardada || cache.add(url).catch(() => null))))));
    }
    if (mensaje.tipo === "borrar-datos") {
        evento.waitUntil(caches.delete(CACHE_DATOS));
    }
});

// E-53: aviso push enviado por el servidor (server/push/enviar-avisos.php), con la aplicación
// cerrada. Llega cifrado para este dispositivo y el navegador ya lo ha descifrado:
// {id, titulo, texto, url}. Mismo tag que la notificación local: no salen dos veces.
self.addEventListener("push", (evento) => {
    let aviso = {};
    try {
        aviso = evento.data ? evento.data.json() : {};
    } catch {
        aviso = {};
    }
    if (!aviso.titulo) {
        return;
    }
    evento.waitUntil(self.registration.showNotification(aviso.titulo, {
        body: aviso.texto || "",
        tag: aviso.id || undefined,
        icon: "api/pwa.php?accion=icono&tam=192",
        data: {url: aviso.url || "index.html"}
    }));
});

// Al pulsar una notificación de aviso (nucleo/avisos.js o push): se vuelve a la aplicación si
// ya está abierta o se abre.
self.addEventListener("notificationclick", (evento) => {
    evento.notification.close();
    const destino = new URL(evento.notification.data?.url || "index.html", self.location.href).href;
    evento.waitUntil(self.clients.matchAll({type: "window", includeUncontrolled: true}).then((ventanas) => {
        const abierta = ventanas.find((ventana) => new URL(ventana.url).pathname === new URL(destino).pathname);
        return abierta ? abierta.focus() : self.clients.openWindow(destino);
    }));
});

self.addEventListener("fetch", (evento) => {
    const peticion = evento.request;
    const url = new URL(peticion.url);
    if (peticion.method !== "GET" || url.origin !== self.location.origin) {
        return;
    }
    if (url.pathname.includes("/api/")) {
        if (seGuarda(url)) {
            evento.respondWith(url.pathname.endsWith("/reuniones.php") && url.searchParams.get("accion") === "reunion"
                ? redPrimeroReunion(peticion, url) : redPrimeroDatos(peticion));
        }
        return;
    }
    if (peticion.mode === "navigate") {
        evento.respondWith(redPrimero(peticion, CACHE_ARMAZON).then((respuesta) => respuesta
            // Una página que nunca se guardó: la aplicación, que sin conexión explica qué pasa.
            || caches.match("index.html")));
        return;
    }
    evento.respondWith(url.searchParams.has("v")
        ? copiaPrimero(peticion)
        : redPrimero(peticion, CACHE_ARMAZON).then((respuesta) => respuesta || Response.error()));
});

function seGuarda(url) {
    const archivo = url.pathname.split("/").pop();
    const permitidas = DATOS_GUARDADOS[archivo];
    if (!permitidas) {
        return false;
    }
    const valor = url.searchParams.get("ruta") || url.searchParams.get("accion");
    if (!permitidas.includes(valor)) {
        return false;
    }
    return valor !== "tabla" || TABLAS_GUARDADAS.includes(url.searchParams.get("tabla"));
}

function copiaPrimero(peticion) {
    return caches.open(CACHE_ARMAZON).then((cache) => cache.match(peticion).then((guardada) => guardada
        || fetch(peticion).then((respuesta) => {
            if (respuesta.ok) {
                cache.put(peticion, respuesta.clone());
            }
            return respuesta;
        })));
}

// Devuelve la respuesta de la red (y la guarda) o, si no hay red, la copia; null si no hay ninguna.
function redPrimero(peticion, nombreCache) {
    return fetch(peticion).then((respuesta) => {
        if (respuesta.ok) {
            const copia = respuesta.clone();
            caches.open(nombreCache).then((cache) => cache.put(peticion, copia));
        }
        return respuesta;
    }).catch(() => caches.open(nombreCache).then((cache) => cache.match(peticion)).then((guardada) => guardada || null));
}

// Como redPrimero, pero la copia de los datos lleva la hora en que se guardó. Sin red ni copia
// responde 503 con el aviso «sin_conexion», que la página trata como cualquier otro error.
function redPrimeroDatos(peticion) {
    return fetch(peticion).then((respuesta) => {
        if (respuesta.ok) {
            const copia = respuesta.clone();
            copia.blob().then((cuerpo) => guardarDatos(peticion, cuerpo));
        }
        return respuesta;
    }).catch(() => caches.open(CACHE_DATOS).then((cache) => cache.match(peticion)).then((guardada) => guardada || sinDatos()));
}

function guardarDatos(clave, cuerpo) {
    return caches.open(CACHE_DATOS).then((cache) => cache.put(clave, new Response(cuerpo, {headers: {
        "Content-Type": "application/json",
        "X-Ingeriar-Copia": new Date().toISOString()
    }})));
}

function sinDatos() {
    return new Response(JSON.stringify({sin_conexion: true}), {
        status: 503,
        headers: {"Content-Type": "application/json"}
    });
}

// E-71: solo se guarda una reunión, la que toca: la que está en curso o la próxima. Se pide con «id»
// o sin él, así que siempre se guarda sin él; las demás que se miren no se quedan en el dispositivo.
function redPrimeroReunion(peticion, url) {
    const clave = url.href.replace(/&id=[^&]*/, "");
    const id = url.searchParams.get("id");
    return fetch(peticion).then((respuesta) => {
        if (respuesta.ok) {
            const copia = respuesta.clone();
            copia.text().then((texto) => {
                const {reunion, proxima} = JSON.parse(texto);
                return !id || reunion?.id === proxima ? guardarDatos(clave, texto) : null;
            }).catch(() => {});
        }
        return respuesta;
    }).catch(() => caches.open(CACHE_DATOS).then((cache) => cache.match(clave)).then((guardada) => !guardada ? sinDatos()
        : guardada.clone().json().then(({reunion}) => !id || String(reunion?.id) === id ? guardada : sinDatos())));
}
