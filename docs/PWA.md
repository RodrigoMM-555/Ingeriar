# Aplicación instalable (PWA) · E-19 y E-53

Ingeriar se puede instalar en el móvil como una aplicación (PWA, aplicación web progresiva): icono en la pantalla de
inicio, ventana propia sin barra del navegador, consulta sin conexión, respuestas de asistencia sin cobertura, cámara,
vibración, compartir, mapa y notificaciones, también con la aplicación cerrada. En el cliente, todo con APIs estándar
del navegador, sin frameworks ni librerías. En el servidor, el envío de los avisos push usa una librería (§2.4).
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
| Avisos push | `server/dominio/AvisosPush.php`, `server/push/enviar-avisos.php`, evento `push` de `sw.js` | Suscripciones de los dispositivos y envío de los avisos nuevos cada 15 minutos, con la aplicación cerrada (E-53). |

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

### 2.2.1 Reuniones sin conexión (E-71)

- Se guarda una sola reunión para consultarla: la que está en curso o la próxima. También las fechas del calendario y las tareas propias.
- Lo que se escribe en un acta y no ha llegado al servidor se guarda en IndexedDB (`borradoresActa.js`), con el texto del que
  partía y su revisión. Se quita en cuanto el servidor lo tiene.
- Se envía al abrir la aplicación, al volver la red y al volver a la aplicación, sin tener que abrir la reunión.
- Si otra persona ha escrito a la vez: en directo se unen los dos textos; sin directo, se queda en el dispositivo y se elige al abrir la reunión.
- Si se perdió la respuesta de un envío que sí llegó, se reconoce y no se repite.
- Los borradores se conservan si caduca la sesión y se borran al salir de ella, después de avisar.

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
| `reunion_nueva` | Reuniones (`reuniones.participar`) | Hay una convocada y no ha dicho si irá. Si cambia la fecha, se vuelve a avisar. |
| `reunion_proxima` | Reuniones | Empieza en menos de 24 horas, si no ha dicho que no va. |
| `tarea_nueva` | Reuniones | Tiene una tarea pendiente, suya o de su cargo. |
| `tarea_vence` | Reuniones | Una tarea suya vence en menos de 48 horas o ya ha vencido. |
| `acta_disponible` | Reuniones | Se ha archivado un acta en los últimos 14 días. |

- Los de reuniones (E-71) solo salen con «Reuniones» activado. No dicen de qué trata la tarea ni el punto, y los de un punto
  pedagógico no se calculan para quien no puede verlo.

- Se calculan en el momento a partir de los datos: no hay tabla de avisos. Solo se guardan las preferencias
  (`usuarios_avisos`: los tipos que el usuario ha desactivado en «Mis preferencias»).
- Cada aviso tiene un id estable (`plazo_abierto:25`). El cliente lo usa para no notificar dos veces lo mismo.
- Los textos nombran el evento o el documento, nunca al educando: se pueden ver en la pantalla bloqueada.
- **Notificaciones locales (E-19).** Si el usuario las activa en «Mis preferencias» (permiso del navegador, por
  dispositivo), la aplicación comprueba los avisos al abrirse, al volver a ella y cada 15 minutos. Los nuevos salen con
  `registration.showNotification()`.
- **Avisos push (E-53).** Con la aplicación cerrada los envía el servidor (§2.4). Si el servidor los tiene preparados,
  sustituyen a las notificaciones locales en ese dispositivo, para que no salgan dos veces.

### 2.4 Avisos push (E-53)

Cómo llega un aviso al móvil con la aplicación cerrada:

1. **Suscripción.** Al activar las notificaciones en «Mis preferencias», `avisos.js` pide al servidor su clave pública
   VAPID (`cuenta.php?accion=push_estado`) y llama a `registration.pushManager.subscribe()` con
   `userVisibleOnly: true`. El navegador da un *endpoint* (una URL de su servicio de push: Google en Chrome y Android,
   Mozilla en Firefox, Apple en Safari) y dos claves (`p256dh`, `auth`). Se guardan en `suscripciones_push`
   (`push_suscribir`). Los avisos que el usuario ya tiene se dan por enviados, para que no le lleguen de golpe.
2. **Envío.** Un cron (`server/push/enviar-avisos.php`, cada 15 minutos) recorre los usuarios suscritos y calcula sus
   avisos con el mismo `Avisos.php` (con sus permisos y sus preferencias). Los que no estén en `avisos_enviados` se
   cifran para cada dispositivo y se mandan a su *endpoint*.
3. **Recepción.** El navegador despierta al *service worker* aunque la aplicación esté cerrada. El evento `push` de
   `sw.js` muestra la notificación (`tag` = id del aviso, para no repetirla). Al pulsarla, el `notificationclick` de
   E-19 abre la aplicación.

Decisiones:
- **Librería.** El cifrado del contenido (RFC 8291, `aes128gcm`) y la firma de VAPID (RFC 8292, JWT con ES256) se
  podían hacer con `openssl` a mano, pero son fáciles de hacer mal y difíciles de comprobar. El usuario eligió
  `minishlink/web-push`, instalada con Composer (que se ve en Programación multimedia y dispositivos móviles y en
  Desarrollo de interfaces). `composer.json` y `composer.lock` están en el repositorio y `vendor/` no.
- **Sin la librería o sin claves, todo sigue funcionando.** `AvisosPush::motivoNoDisponible()` lo dice; `push_estado`
  responde `disponible: false` y el cliente se queda con las notificaciones locales de E-19.
- **Solo servicios de push conocidos.** El servidor manda peticiones a la URL que le da el navegador. Para que nadie la
  use para hacer que el servidor llame a otras direcciones (SSRF), solo se aceptan *endpoints* `https` de
  `fcm.googleapis.com`, `updates.push.services.mozilla.com`, `*.push.apple.com` y `*.notify.windows.com`.
- **Un dispositivo, una cuenta.** La suscripción se identifica por la huella SHA-256 de su *endpoint*. Si en el mismo
  móvil entra otra persona, la suscripción pasa a su cuenta. Al cerrar sesión, el dispositivo se da de baja
  (`push_anular` y `unsubscribe()`), para que no lleguen avisos de una cuenta que ya no está abierta.
- **Caducadas y errores.** Si el servicio de push dice que la suscripción ya no existe (404/410), se borra. Si falla por
  otra cosa, el aviso no se marca como enviado y se reintenta en la vuelta siguiente.
- **Privacidad.** El contenido va cifrado de extremo a extremo: el servicio de push no lo puede leer. Los textos ya
  nombran el evento y no al educando. `avisos_enviados` se vacía de filas de más de 90 días.
- **Clave cambiada.** Si el servidor cambia sus claves VAPID, `avisos.js` lo detecta al comparar la clave de la
  suscripción con la del servidor, y se vuelve a suscribir.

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
| Avisos push | `"PushManager" in window` y `push_estado` del servidor | Notificaciones locales de E-19: solo con la aplicación abierta o en segundo plano. |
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
- **Avisos push**: también con HTTPS o `localhost`, la librería y las claves (`docs/DEPENDENCIAS.md` §2.10). El móvil
  necesita conexión a internet para recibirlos (pasan por el servicio de push), aunque el servidor sea `localhost`.
  Para mandar uno de prueba sin esperar a un aviso real: `php server/push/enviar-avisos.php --probar=<correo>`.
- Pruebas automáticas: AVI-01 a AVI-08 y PSH-01 a PSH-06 en `server/pruebas/pruebas.php`. Pruebas manuales: MAN-123 a
  MAN-134 en `docs/PLAN-PRUEBAS.md`.
