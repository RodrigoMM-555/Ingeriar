# Aplicación instalable (PWA) · E-19

Ingeriar se puede instalar en el móvil como una aplicación (PWA, aplicación web progresiva): icono en la pantalla de
inicio, ventana propia sin barra del navegador, consulta sin conexión, respuestas de asistencia sin cobertura, cámara,
vibración, compartir, mapa y notificaciones. Todo con APIs estándar del navegador, sin frameworks ni librerías.
Este documento recoge la evaluación de tecnologías del RA1 de Programación multimedia y dispositivos móviles y cómo se
ha hecho y probado (RA2).

## 1. PWA, aplicación nativa o híbrida

| | PWA (la elegida) | Nativa (Kotlin/Swift) | Híbrida (Capacitor, Cordova, React Native, Flutter) |
|---|---|---|---|
| Código | El mismo cliente web (HTML, CSS y JS) | Uno por plataforma (Android e iOS) | Uno común con un puente al sistema; a menudo con framework |
| Distribución | Una URL; se instala desde el navegador | Google Play y App Store (cuentas de pago, revisión) | Igual que la nativa |
| Actualizaciones | Al instante: el *service worker* trae la versión nueva | Cada versión pasa por la tienda | Por la tienda (el contenido web, a veces sin ella) |
| Acceso al dispositivo | Cámara (selector de archivos), vibración (Android), compartir, notificaciones, modo sin conexión, ubicación | Todo | Casi todo, con complementos |
| Sin conexión | *Service worker* + Cache API + IndexedDB | Base de datos local | Las dos opciones |
| Notificaciones con la aplicación cerrada | Push web (E-53); en iOS solo instalada, desde iOS 16.4 | Sí | Sí |
| Límites en iOS | Sin evento de instalación (se instala desde «Compartir»), sin vibración, almacenamiento que Safari puede borrar si no se usa | Ninguno | Ninguno |
| Encaje con el proyecto | Total: reutiliza la interfaz móvil de E-25 y E-48 y el servidor PHP | Habría que rehacer la interfaz y mantener dos aplicaciones | Añade un framework y un proceso de compilación nuevos |

Por qué una PWA:
- Las familias usan sobre todo el móvil y no hace falta nada que solo dé una aplicación nativa: responder la asistencia,
  entregar la circular con una foto y recibir avisos.
- El temario y el proyecto ya son web. La PWA reutiliza el mismo cliente (la interfaz móvil de E-48 está en
  `public/movil/`), así que no hay una segunda aplicación que mantener.
- Sin tiendas: un grupo scout no tiene por qué pagar ni esperar revisiones para publicar un cambio.
- Lo que se pierde (vibración y evento de instalación en iPhone, avisos con la aplicación cerrada en iPhone sin
  instalar) no impide nada: se detecta y se ofrece otra forma (ver §3).

## 2. Piezas

| Pieza | Archivo | Qué hace |
|---|---|---|
| Manifiesto | `server/api/pwa.php?accion=manifiesto` | Nombre y color del grupo (de Configuración), `display: standalone`, iconos. Lo genera PHP porque el nombre y los colores cambian. |
| Iconos | `server/dominio/IconoAplicacion.php` | PNG de 180, 192 y 512 px con la pañoleta del grupo (sus colores), dibujados en PHP puro (sin `gd`), con suavizado. Se guardan en `storage/configuracion/iconos/` con una huella de los colores. Caben en la zona segura de los iconos adaptables de Android (`purpose: any maskable`). |
| *Service worker* | `public/sw.js` | Guarda el armazón y algunos datos para abrir la aplicación sin conexión; abre la aplicación al pulsar una notificación. |
| Registro y aviso | `public/nucleo/pwa.js` | Registra el *service worker*; opción «Instalar la aplicación» en el menú del usuario; aviso de conexión; vibrar, compartir y mapa. |
| Cola sin conexión | `public/nucleo/cola-respuestas.js` | Respuestas de asistencia hechas sin conexión, en IndexedDB, que se envían al volver. |
| Avisos | `server/dominio/Avisos.php`, `public/nucleo/avisos.js` | Siete tipos de aviso calculados en el servidor; lista en la aplicación y notificaciones del dispositivo. |

### 2.1 Qué se guarda y cómo (`sw.js`)

- **Páginas** (`index.html`, `login.html`…): primero la red y, sin red, la copia. Se guardan al instalar el *service
  worker*.
- **Scripts, estilos e imágenes con `?v=`**: desde la copia. Su URL cambia cuando cambia el archivo (es la versión que ya se
  usaba para que el navegador no se quedara con una vieja), así que la copia nunca está desfasada.
- **Resto de archivos** (textos de idioma, iconos): primero la red y, sin red, la copia.
- **API**: solo una lista cerrada de lecturas: usuario actual, configuración, módulos, entidades, catálogos, panel,
  tablas de eventos y educandos, asistencia del tutor y de un evento, inventario y avisos. Se guardan con la hora
  (cabecera `X-Ingeriar-Copia`); sin red, la aplicación las muestra con el aviso «Sin conexión. Se muestran los datos
  guardados el …». Nada más de la API se guarda: ni documentos, ni fotos, ni facturas, ni escrituras.
- Los datos guardados se borran al volver a la pantalla de acceso (al salir o al caducar la sesión): la política de
  privacidad lo explica en «Cookies y datos guardados en el dispositivo».
- Al publicar una versión con cambios en `sw.js`, se sube su `VERSION`: el navegador instala el nuevo y borra las
  copias del armazón anterior.

### 2.2 Respuestas sin conexión

- Sin conexión, «Asiste / No asiste» se guarda en IndexedDB y la pantalla ya lo muestra. El aviso de conexión cuenta las
  que faltan por enviar.
- Se envían al abrir la aplicación con el mismo usuario, cuando vuelve la red (evento `online`) y al volver a la
  aplicación con respuestas pendientes (evento `visibilitychange`): si lo que falló fue el servidor y no la red del
  móvil, no llega ningún `online`.
- El servidor vuelve a comprobar todo: permiso, relación con el educando y plazo. Si las rechaza (por ejemplo, porque el
  plazo se cerró mientras tanto), se avisa del motivo y se quitan de la cola. Si el servidor falla o sigue sin haber red,
  se quedan.
- Solo se guarda una por usuario, evento y educando (la última), y solo con números (usuario, evento, educando), la
  respuesta y la hora.

### 2.3 Avisos

| Tipo | Para quién (permiso) | Cuándo |
|---|---|---|
| `plazo_abierto` | Familias (`asistencia.responder_propios`) | El plazo de respuesta está abierto y falta alguna respuesta (eventos de los próximos 30 días). |
| `plazo_cierra` | Familias | Igual, pero el plazo cierra en menos de 24 horas. |
| `falta_circular` | Familias | Evento con circular en los próximos 7 días: asiste y no la ha entregado. |
| `documento_corregir` | Familias | Un monitor ha marcado «a corregir» una circular, una autorización de ausencia o un documento de inscripción. |
| `evento_sin_respuestas` | Responsable del evento (`asistencia.ver_todas`) | El plazo cierra en menos de 48 horas y faltan respuestas. |
| `facturas_revisar` | Tesorería (`facturas.cambiar_estado`) | Hay facturas pendientes. |
| `factura_pagada` | Quien sube facturas (`facturas.subir_propias`) | Una suya se ha pagado en los últimos 14 días. |

- Se calculan en el momento a partir de los datos: no hay tabla de avisos. Solo se guardan las preferencias
  (`usuarios_avisos`: los tipos que el usuario ha desactivado en «Mis preferencias»).
- Cada aviso tiene un id estable (`plazo_abierto:25`). El cliente lo usa para no notificar dos veces lo mismo.
- Los textos nombran el evento o el documento, nunca al educando: se pueden ver en la pantalla bloqueada.
- **Notificaciones locales (E-19).** Si el usuario las activa en «Mis preferencias» (permiso del navegador, por
  dispositivo), la aplicación comprueba los avisos al abrirse, al volver a ella y cada 15 minutos. Los nuevos salen con
  `registration.showNotification()`.
- **Avisos push (E-53).** Para recibirlos con la aplicación cerrada hace falta que los envíe el servidor (Web Push con
  claves VAPID). Es un encargo aparte que reutilizará `Avisos.php`.

## 3. Detección de capacidades

Nada se da por supuesto: cada función se activa solo si el navegador la tiene y, si no, la aplicación sigue
funcionando como una web normal.

| Capacidad | Cómo se detecta | Sin ella |
|---|---|---|
| *Service worker* (sin conexión, instalación) | `"serviceWorker" in navigator` | Solo con conexión; no sale «Instalar la aplicación». |
| Instalación | Evento `beforeinstallprompt` (Chrome, Edge, Samsung Internet) | En iPhone y iPad (`esIos`), instrucciones para «Compartir → Añadir a pantalla de inicio». Ya instalada (`display-mode: standalone`), la opción no sale. |
| IndexedDB | `"indexedDB" in window` | Sin conexión no se puede responder: sale el error «No hay conexión con el servidor». |
| Cámara | No hace falta detectarla: los campos de archivo aceptan tipos de imagen y el móvil ofrece «Cámara» en el selector | En escritorio, el selector de archivos de siempre. |
| Vibración | `"vibrate" in navigator` | Nada (iPhone y escritorio no vibran). |
| Compartir | `typeof navigator.share === "function"` | No sale el botón «Compartir»; queda «Imprimir». |
| Notificaciones | `"Notification" in window` y *service worker*; `Notification.permission` | «Mis preferencias» explica que este navegador no las permite o que están bloqueadas. |
| Conexión | `navigator.onLine` y eventos `online`/`offline`; además, una petición que falla | Aviso arriba: sin conexión, servidor caído o red recuperada. |

Decisión sobre la cámara: no se usa el atributo `capture`. En Android abre directamente la cámara y ya no deja elegir
un PDF ni una foto que ya esté en el teléfono, y la circular a veces llega como PDF. Sin `capture`, el selector ofrece
las dos cosas.

## 4. Requisitos para probarla

- El *service worker* solo funciona con **HTTPS** o en `localhost`. En el servidor real, HTTPS (por ejemplo, con Let's
  Encrypt); ver `docs/DEPENDENCIAS.md`.
- **Probar en un móvil Android desde este equipo sin HTTPS**: activar la depuración USB en el móvil, conectarlo por cable,
  abrir `chrome://inspect/#devices` en el Chrome del ordenador, «Port forwarding» `8080 → localhost:80` y abrir en el
  Chrome del móvil `http://localhost:8080/Ingeriar/public/`. Para el móvil es `localhost`, así que se puede instalar.
  Desde la misma pantalla se ve la consola del móvil (Inspect).
- **iPhone**: Safari necesita HTTPS de verdad. Sin servidor con certificado, solo se puede probar la interfaz, no la
  instalación ni el modo sin conexión.
- **Emulación en el ordenador**: Chrome → Herramientas de desarrollo → Application (manifiesto, *service worker*,
  Cache Storage, IndexedDB) y Network → «Offline».
- Pruebas automáticas: AVI-01 a AVI-08 en `server/pruebas/pruebas.php`. Pruebas manuales: MAN-123 a MAN-131 en
  `docs/PLAN-PRUEBAS.md`.
