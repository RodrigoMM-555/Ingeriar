# Ingeriar · Documentación técnica

Documento de referencia para quien vaya a trabajar en el código: qué hace la aplicación,
cómo está construida, por qué se tomó cada decisión y dónde está cada cosa. Al final está
el diario de cambios (§21). El detalle de cada encargo está en `docs/ENCARGOS.md` y el de
cada cambio en `docs/REGISTRO-CAMBIOS.md`; las pruebas, en `docs/PLAN-PRUEBAS.md`.

Índice:

1. Qué es Ingeriar
2. Conceptos del dominio
3. Arquitectura
4. Tecnologías y motivos
5. Estructura de carpetas
6. Apache, despliegue y configuración del servidor
7. Flujo de una petición y arranque del cliente
8. Seguridad
9. Cargos y permisos
10. Base de datos
11. Almacenamiento de archivos (`storage/`)
12. Referencia de la API del servidor
13. Capa de dominio y funciones comunes del servidor
14. Cliente: módulos JavaScript
15. Funcionalidades
16. Estilos y criterios de interfaz
17. Instalación y migraciones
18. Copias de seguridad
19. Pruebas y datos de ejemplo
20. Forma de trabajar y temas pendientes
21. Diario de cambios

---

## 1. Qué es Ingeriar

Aplicación web de gestión interna del Grupo Scout Seeonee (proyecto intermodular de DAM,
2.º curso). Sustituye hojas de cálculo y papeles sueltos por una sola herramienta:

- usuarios con cargos (administración, monitores, familias y los cargos de las comisiones) y permisos;
- educandos (los niños y jóvenes), sus familias y su sección por edad;
- calendario de eventos, asistencias y circulares de autorización;
- documentación de inscripción (fichas) con su revisión;
- galería de fotos por ronda, tipo de evento y evento, con una carpeta «Drive» por ronda;
- facturas de los monitores con su flujo de revisión y pago;
- inventario de material y listas de material para las salidas;
- conservación y borrado de datos personales según plazos;
- copias de seguridad, registro de accesos e instalador.

Cada persona ve un **dashboard** distinto según sus permisos.

## 2. Conceptos del dominio

| Concepto | Significado en la aplicación |
|---|---|
| **Ronda** | Curso scout, de septiembre a agosto. Se escribe `26-27`. La calcula `rondaActual($fecha)` (`server/data/secciones.php`). |
| **Sección** | Grupo por edades: colonia (5-6), manada (7-9), tropa (10-12), posta (13-15), rutas (16-19). Es un catálogo editable (`secciones`). |
| **Sección de un educando** | No se guarda: se calcula con su fecha de nacimiento (`naz`) y su edad **al empezar la ronda** de la fecha que interese (`seccionDeEducandoConCatalogo`). Así cambia sola cada septiembre y una foto antigua sigue siendo de la sección de entonces. |
| **Educando** | Niño o joven del grupo (`educandos`). Activo si `fecha_baja` es NULL. |
| **Tutor** | Familiar con cuenta de cargo `tutor`, vinculado a sus educandos en `usuarios_educandos`. |
| **Monitor (scouter)** | Educador del grupo. En el código el cargo se llama `scouter` y se muestra como «Monitor». |
| **Evento** | Actividad del calendario (sábado, acampada, excursión, festival, reunión…). Convoca a unas secciones (`eventos_secciones`); sin filas, convoca a todas. |
| **Circular** | Autorización de participación que las familias entregan para un evento con `circular = 1`. La plantilla en blanco es el documento base de código `participacion` (tipo `actividad` desde E-21). |
| **Ficha (documentación de inscripción)** | Documento permanente del educando (ficha sanitaria, inscripción, autorizaciones…). Catálogo `documentos_base` de tipo `inscripcion`; entregas en `documentos_educando`. |
| **Baja** | Fecha en que el educando deja el grupo. Sus datos se conservan un plazo (5 años por defecto) y luego se borran. |
| **Ronda vencida** | Ronda que terminó hace más que el plazo: se borran sus circulares y asistencias. |

## 3. Arquitectura

```text
Navegador (HTML + CSS + JavaScript sin frameworks)
   │  fetch (JSON o FormData), cookie de sesión PHP
   ▼
Apache ── DocumentRoot: public/
   │  public/api/*.php  → solo hacen require del archivo real
   ▼
server/api/*.php  (PHP 8, sin frameworks)
   │  sesión → exigirUsuario() → permisos → validación
   ├── PDO (consultas preparadas) ──► MySQL / MariaDB (base relacional)
   ├── AlmacenJson (flock) ─────────► storage/inventario/*.json (base documental)
   └── almacenamiento.php / finfo ──► storage/ (archivos privados, nunca servidos directamente)
```

**Cliente en capas (E-48).** Dentro del navegador se separa la lógica de la presentación:

```text
Presentación   escritorio: public/nucleo/*.js     móvil: public/movil/*.js
                     │                                  │
                     └──────────────┬───────────────────┘
Datos del cliente             public/nucleo/datos/*.js  (piden a la API, filtran y calculan; sin HTML)
                                    │  fetch
Servidor                      server/api/*.php  (decide permisos y datos; no cambia)
```

Las dos presentaciones usan las mismas clases de datos (`IngeriarDatosEventos`,
`IngeriarDatosAsistencia`, `IngeriarDatosDocumentos`, `IngeriarDatosGaleria`,
`IngeriarDatosInicio`, `IngeriarDatosEducandos`, `IngeriarDatosInventario`): la regla del plazo
para responder, el estado de una circular, los álbumes de la galería o el reparto de una lista
de material se calculan en un solo sitio.

Principios que se repiten en todo el código:

- **El servidor decide**: los permisos, qué está vencido, de quién es cada cosa. El cliente
  solo oculta botones para que la interfaz sea clara (`utilidades.tienePermiso`).
- **Nada se sirve directamente de `storage/`**: todo archivo pasa por un PHP que comprueba
  sesión, permiso y que la ruta real (`realpath`) está dentro de la carpeta esperada.
- **Sin dependencias externas** (ni npm ni librerías en el cliente): se ve cómo funciona todo
  y solo se usa lo que se estudia en DAM2. Única excepción, decidida por el usuario: los avisos
  push (E-53) usan `minishlink/web-push` con Composer, porque el cifrado y la firma de Web Push
  son fáciles de hacer mal. Es opcional: sin ella la aplicación funciona igual.
- **Datos derivados, no duplicados**: la sección, la ronda o el árbol de la galería se
  calculan; no se guardan copias que puedan desincronizarse.

## 4. Tecnologías y motivos

| Tecnología | Uso | Motivo |
|---|---|---|
| HTML, CSS, JavaScript (ES2022) | Toda la interfaz, en una sola página (`index.html`) con clases por vista | Proyecto educativo: se ve el DOM, los eventos y `fetch` sin capas intermedias; no hay compilación ni dependencias. |
| PHP 8 | API, sesiones, validación, archivos | Encaja con Apache y con el temario. Se usan tipos declarados, `match` y `never`. |
| PDO + MySQL 8 / MariaDB | Datos relacionales | Claves foráneas, transacciones, consultas preparadas (`ATTR_EMULATE_PREPARES = false`). |
| `information_schema` | Formularios y tablas genéricas | Descubre columnas, tipos, ENUM y claves foráneas para generar formularios automáticos. |
| JSON en ficheros + `flock` | Inventario y listas de material | Requisito del proyecto: una parte en base documental. Lectura con bloqueo compartido, escritura con exclusivo y `rename` atómico. |
| SVG | Gráficas del dashboard (`graficas.js`) | Sin librerías; tooltips y colores con el DOM. |
| Web Workers | Miniaturas de galería, facturas y circulares (`documento-preview-worker.js`) | Programación concurrente en el navegador: un grupo fijo de 2 a 4 hilos (según los núcleos) descarga y reduce las imágenes en paralelo sin parar la página. Solo se generan las que están a la vista (`IntersectionObserver`). |
| `pdftoppm` (poppler) | Primera página de un PDF como imagen | Previsualizar circulares y fichas en PDF. |
| `finfo` | Tipo real de cada archivo subido | No fiarse de la extensión ni del tipo que dice el navegador. |
| `mysqldump`, `PharData`, OpenSSL | Copias de seguridad | Zip sin la extensión zip; cifrado AES-256-CBC + HMAC con clave por PBKDF2. |
| Apache + `.htaccess` | Servidor web | Entorno habitual; `.htaccess` deniega `server/`, `storage/` y `copias/`. |
| Service worker, Web Push, VAPID | Aplicación instalable y avisos con la aplicación cerrada (E-19, E-53) | APIs estándar del navegador. El servidor cifra cada aviso para el dispositivo (RFC 8291) y firma la petición (RFC 8292) con `minishlink/web-push` (Composer). Ver `docs/PWA.md`. |

Extensiones PHP necesarias: `pdo_mysql`, `fileinfo`, `curl` (scripts de prueba y avisos
push), `openssl`, `phar`, `iconv`. El código propio no usa `mbstring` ni `gd` (las longitudes
se cuentan con `iconv` y las imágenes se dibujan en PHP puro); `mbstring` y `gmp` solo las
pide la librería de los avisos push. Lista completa: `docs/DEPENDENCIAS.md`.

## 5. Estructura de carpetas

```text
Ingeriar/
├── CLAUDE.md                     Reglas del proyecto (stack, seguridad, forma de trabajar)
├── noteas.md                     Este documento
├── docs/                         ENCARGOS.md, REGISTRO-CAMBIOS.md, PLAN-PRUEBAS.md, DEPENDENCIAS.md, PWA.md
├── composer.json, composer.lock  Librería de los avisos push (E-53); `composer install` crea vendor/ (fuera de git)
├── public/                       ÚNICA carpeta accesible desde Apache (DocumentRoot)
│   ├── .htaccess                 Sin listados; deniega .env, .ini, .log, .sql, .db, .bak
│   ├── index.html                Aplicación (carga todos los scripts con ?v=<versión>)
│   ├── login.html, login.js      Acceso
│   ├── privacidad.html, .js      Política de privacidad (E-37)
│   ├── album.html, album.js      Álbum de fotos con contraseña, sin cuenta (E-41)
│   ├── contrasena.html, .js      Cambio obligatorio de la contraseña provisional (E-52)
│   ├── instalador.html, instalador.js   Instalador en cuatro pasos (E-11)
│   ├── codigo.js                 Arranque: crea los objetos de cada vista y el menú
│   ├── idiomas/                  es.json, va.json, en.json (E-36): un fichero por idioma; los idiomas son los ficheros que hay
│   ├── sw.js                     Service worker de la aplicación instalable y de los avisos push (E-19, E-53)
│   ├── estilo.css                Todos los estilos, por secciones
│   ├── api/*.php                 Puntos de entrada: require de server/api/<mismo>.php
│   ├── servicios/salida.php      Entrada de la exportación JSON
│   ├── nucleo/                   Clases del cliente (ver §14)
│   │   └── datos/                Capa de datos del cliente, sin HTML (E-48)
│   └── movil/                    Interfaz móvil: armazón y pantallas (E-48)
├── server/                       Código del servidor (denegado por .htaccess)
│   ├── api/                      Una API por área (ver §12) + comun.php
│   ├── auth/                     sesion.php, permisos.php, contrasenas.php, registro.php, album.php
│   ├── dominio/                  Modelo, Educando, Evento, Factura, Usuario, AlmacenJson,
│   │                             PoliticaPrivacidad, ContrasenaUsuario (E-52), Avisos e
│   │                             IconoAplicacion (E-19), AvisosPush (E-53)…
│   ├── data/
│   │   ├── database.php          obtenerConexion() con los datos de variables.php
│   │   ├── variables.php         variableEntorno(): entorno, SetEnv o credenciales.php (E-10)
│   │   ├── credenciales.ejemplo.php  plantilla de credenciales.php (local, en .gitignore)
│   │   ├── config.php            Valores de fábrica de la configuración del grupo (JSON; E-55)
│   │   ├── configuracion.php     leerConfiguracion() y guardarConfiguracion() (E-55)
│   │   ├── secciones.php         Ronda, sección por edad, nombre de carpeta del educando
│   │   ├── almacenamiento.php    Rutas de galería y facturas en storage/ (E-17)
│   │   ├── schema.sql            Esquema completo + datos iniciales
│   │   ├── demo.sql              Datos de prueba sencillos (usuarioN, educandoN…)
│   │   ├── modelo.json           Modelo del instalador (generado desde schema.sql)
│   │   ├── semillas/             catalogos.sql, roles-permisos.sql, documentos-base.sql
│   │   └── migraciones/          Scripts para bases antiguas (SQL y PHP)
│   ├── instalacion/ModeloDatos.php   Valida el modelo y genera el SQL del instalador
│   ├── instalacion/Dependencias.php  Extensiones, programas y permisos que necesita (E-30)
│   ├── herramientas/generar-modelo.php, comprobar-servidor.php (E-30), generar-claves-vapid.php (E-53)
│   ├── copias/                   copia.php (cron), restaurar.php, comun-copias.php
│   ├── push/enviar-avisos.php    Cron de los avisos push, cada 15 minutos (E-53)
│   ├── servicios/salida.php      Exportación JSON de todas las tablas (sin contraseñas)
│   └── pruebas/                  Pruebas automáticas y scripts de datos de ejemplo (§19)
├── storage/                      Archivos privados (denegado; contenido fuera de git)
└── copias/                       Copias de seguridad (denegado; fuera de git)
```

## 6. Apache, despliegue y configuración del servidor

**Puesta en marcha en un servidor nuevo**: `docs/DEPENDENCIAS.md` (E-30). Tiene los paquetes de Ubuntu, el usuario de
MySQL, Apache, los permisos, las credenciales, el cron y una lista de comprobación. Lo comprueba todo
`sudo -u www-data php server/herramientas/comprobar-servidor.php`, y el instalador avisa de lo que falte.

**DocumentRoot**: debe ser `public/`. Si por comodidad se publica la carpeta del proyecto
entera (como en la instalación local `http://localhost/Ingeriar/public`), los `.htaccess`
de `server/`, `storage/` y `copias/` (`Require all denied`) impiden el acceso; para eso
Apache necesita `AllowOverride All` en esa carpeta.

**Variables de entorno** (en el VirtualHost, con `mod_env`, o en `server/data/credenciales.php`):

```apache
SetEnv INGERIAR_DB_HOST localhost
SetEnv INGERIAR_DB_PORT 3306
SetEnv INGERIAR_DB_NAME ingeriar
SetEnv INGERIAR_DB_USER ingeriar_app
SetEnv INGERIAR_DB_PASSWORD <clave>
# Opcionales
SetEnv INGERIAR_TOKEN_INSTALACION <token>     # obliga a escribirlo en el instalador
SetEnv INGERIAR_COPIAS_CLAVE <clave>          # cifra las copias de seguridad
SetEnv INGERIAR_COPIAS_DESTINO /ruta/copias   # por defecto copias/ del proyecto
SetEnv INGERIAR_COPIAS_RETENER 10
```

Todas se leen con `variableEntorno()` (`server/data/variables.php`, E-10), por este orden:
la variable de entorno (`getenv()`, la de la terminal o del cron), la de Apache
(`$_SERVER`, `SetEnv`), `server/data/credenciales.php` y, al final, el valor por defecto.
`credenciales.php` es un fichero local que devuelve un array con esas mismas claves; está
en `.gitignore` y su plantilla es `credenciales.ejemplo.php`. Sirve cuando no se puede (o
no se quiere) tocar el VirtualHost, como en la instalación local. La contraseña de MySQL
no tiene valor por defecto: sin ella, `contrasenaBaseDatos()` corta con el mensaje
`errores.base_datos.sin_contrasena`. Nunca se conecta como `root`.

**Contraseña antigua**: hasta E-10, `database.php` y los scripts de copias traían escrita
una contraseña de desarrollo. Sigue en el historial público de git, así que cualquier
servidor que la haya usado debe cambiarla (`ALTER USER 'ingeriar_app'@'localhost'
IDENTIFIED BY '…'`) y poner la nueva en `SetEnv` o en `credenciales.php`.

**Usuario de MySQL**: `ingeriar_app` con permisos solo sobre `ingeriar.*` (y
`ingeriar_instalacion.*` si se usan las pruebas del instalador).

**Permisos de archivos**: el usuario de Apache (`www-data`) debe poder escribir en
`storage/` y sus subcarpetas (`chgrp -R www-data storage && chmod -R g+rwX storage`). Lo
que crea Apache queda con su usuario; los scripts que mueven archivos (migraciones) se
ejecutan con `sudo -u www-data`.

**PHP** (`php.ini`): `upload_max_filesize`, `post_max_size` y `max_file_uploads`
suficientes para subir varias fotos (la aplicación limita a su vez con
`tamano_maximo_archivos_mb`). `session.cookie_httponly` lo fuerza `sesion.php`.

**Despliegue local de desarrollo**: el repositorio se copia a Apache sin `storage/`,
`copias/` ni la configuración del grupo (que son de la instalación):

```bash
rsync -a --exclude='.git' --exclude='/storage/' --exclude='/copias/' \
  --exclude='/server/data/config.php' --exclude='/server/data/credenciales.php' \
  ./ /var/www/html/Ingeriar/
```

La instalación local tiene su propio `server/data/credenciales.php` con la contraseña de
MySQL: no se copia ni se sobrescribe.

E-55: la configuración del grupo se guarda en `storage/configuracion/config.json` (fuera del código, en
`.gitignore` y dentro de las copias). `server/data/config.php` son los valores de fábrica: la aplicación no lo
escribe. Una instalación anterior pasa su `config.php` modificado con
`server/herramientas/migrar-configuracion.php` (`docs/DEPENDENCIAS.md` §4.1). Mientras la instalación local no lo
haya hecho, el rsync sigue excluyendo `config.php`.

**Caché del navegador**: `index.html`, `login.html` e `instalador.html` cargan scripts y
`estilo.css` con `?v=<fecha+letra>`. Al cambiar cualquier JS o CSS hay que subir ese
número en las tres páginas; si no, el navegador puede mezclar archivos nuevos y viejos.

## 7. Flujo de una petición y arranque del cliente

**Inicio de sesión**

1. `login.html` → `login.js` envía `{email, contrasena}` a `api/login.php`.
2. `login.php` busca el usuario con PDO, comprueba con `verificarContrasena` (bcrypt; las
   antiguas en sha256 se reescriben al entrar) y guarda en `$_SESSION` el id y los datos
   básicos. Si el correo no existe calcula un hash igualmente (mismo tiempo de respuesta).
3. Redirige a `index.html`.

**Arranque de `index.html`** (`codigo.js`)

1. Crea un objeto por vista: `IngeriarTabla`, `IngeriarFormulario`, `IngeriarCalendario`,
   `IngeriarDashboard`, `IngeriarGaleria`, `IngeriarFacturas`, `IngeriarInventario`,
   `IngeriarConfiguracion`, `IngeriarDocumentos`, `IngeriarExportacion`.
2. Pide `superapi.php?ruta=usuario_actual` (usuario, cargos y permisos). Sin sesión → login.
3. `configuracion.cargar()` aplica nombre, logo y colores del grupo (variables CSS).
4. `cargarEntidades()` pide `ruta=entidades` (tablas que el usuario puede ver en el menú) y
   añade los enlaces fijos: Dashboard, Calendario, Galería, Facturas e Inventario (estos
   dos, solo con su permiso). Cada enlace lleva una clave (`data-clave`: `dashboard`,
   `calendario`, `galeria`, `inventario`, `facturas` o el nombre de la tabla) y
   `ordenarMenu()` los coloca según `orden_menu` de la configuración o, si no hay, según
   `IngeriarConfiguracion.ORDEN_MENU_PREDETERMINADO` (`public/nucleo/configuracion.js`):
   Dashboard, Calendario, Galería, Educandos, Usuarios, Inventario, Facturas y Registro de
   accesos. Lo que no esté en la lista sale al final. E-29: las entradas con comisión
   (`grupos_menu`, que da el servidor a partir de `comisiones_menu`) salen después, en un
   bloque por comisión con su título (`.titulo-grupo-menu`), y «Más» en el móvil las separa
   igual. E-87: Usuarios y Registro de accesos van en el bloque fijo «Aplicación», el último. El botón ⚙ de Configuración aparece con `configuracion.gestionar`.
5. Se muestra el dashboard o, si toca la versión móvil (`IngeriarMovil.elegida()`: 700 px o
   menos, o lo elegido y guardado en `localStorage`), `movil.iniciar()` monta el armazón móvil
   (oculta la cabecera y los menús de escritorio, cuyos enlaces reutiliza) y abre Inicio.

**Una petición cualquiera**

```text
fetch("api/<area>.php?...")            utilidades.obtenerJson / enviarJson / enviarFormulario
 → public/api/<area>.php                require del archivo real
 → server/api/<area>.php
     obtenerConexion()                  PDO
     exigirUsuario($db)                 401 sin sesión; recarga cargos y permisos (una consulta)
     exigirPermiso('…') / reglas        403 si no puede
     validación de datos                400 / 404 / 409 / 413 / 415 con {"error": "…"}
     consulta preparada / archivo
     responder([...])                   JSON con el código HTTP
 → utilidades convierte un error HTTP o {"error"} en una excepción con el mensaje
```

Los cambios de cargos o permisos de un usuario tienen efecto en su siguiente petición,
porque `exigirUsuario()` los vuelve a cargar siempre.

## 8. Seguridad

- **Contraseñas**: `password_hash` (bcrypt con sal) y `password_verify`
  (`server/auth/contrasenas.php`). Política: 8 caracteres o más y al menos un número o
  símbolo, comprobada en el servidor. El hash nunca sale del servidor (la ruta `tabla` no
  lo devuelve; al editar, vacío = se conserva). Las sha256 antiguas se migran al entrar;
  para ver cuántas quedan: ``SELECT COUNT(*) FROM usuarios WHERE `contraseña` NOT LIKE '$2%'``.
- **Contraseña provisional y cambio propio** (E-52): la que pone el administrador (alta o
  cambio en la tabla de usuarios) es provisional. `exigirUsuario()` responde 403 con
  `contrasena_pendiente` hasta que la cambia, antes incluso que la política, y el cliente lo
  lleva a `contrasena.html`. Cada usuario cambia la suya en Configuración → «Mis
  preferencias» (`api/cuenta.php`, usuario siempre de la sesión): pide la actual, la nueva
  dos veces, la política de siempre y que sea distinta. Al cambiarla se cierran sus demás
  sesiones: la sesión guarda la hora de entrada (`$_SESSION['inicio']`) y, si
  `usuarios_contrasena.cambiada_en` es posterior, `exigirUsuario()` la cierra con 401
  `contrasena_cambiada`; la sesión que la cambia se renueva y sigue. Cada cambio queda en el
  registro de accesos (`cambiar_contrasena`, detalle `propia` o `usuario N`). Los usuarios
  anteriores a E-52 no tienen la marca.
- **Sesión**: cookie `HttpOnly`, `SameSite=Lax` y `Secure` con HTTPS (`sesion.php`).
- **Permisos siempre en el servidor** (§9). Ocultar botones en el cliente es solo comodidad.
- **SQL**: consultas preparadas con PDO; los nombres de tabla o columna que no pueden ir
  como parámetro salen del esquema (`information_schema`) o de constantes, nunca del
  usuario, y se escriben entre comillas invertidas escapadas.
- **Archivos subidos**: tipo real con `finfo`, tamaño máximo de la configuración, nombre
  aleatorio (`random_bytes`), guardados en `storage/` y servidos solo por PHP con
  `X-Content-Type-Options: nosniff`. Las rutas se comprueban con `realpath` dentro de la
  carpeta base antes de leer, mover o borrar (evita `../`).
- **Registro de accesos** (`registro_accesos`): quién, qué, sobre qué educando, cuándo y
  desde qué IP; solo se inserta desde PHP y nadie lo puede editar ni borrar. Se registran
  ver y previsualizar entregas, subirlas, descargar copias, borrados por conservación y
  cambios de contraseña (E-52).
  Cada anotación se borra al cumplir un año (`ANOS_REGISTRO_ACCESOS`, E-37).
- **Política de privacidad** (E-37): se abre desde el menú de tres rayas de la cabecera (E-45, E-47). `exigirUsuario()` responde 403 con `politica_pendiente` a
  quien no ha aceptado la versión actual, y el cliente lo lleva a `privacidad.html`. Las
  versiones publicadas guardan su texto completo y no se modifican. Si un encargo guarda un
  dato personal nuevo, hay que actualizar `privacidad.politica` en `es.json` y publicar otra.
- **Álbum de fotos** (E-41): sin cuenta, con la contraseña del álbum (`password_hash` en `galeria_album`, nunca
  en `config.php`, que está en el repositorio). La visita va en `$_SESSION['album']`, separada de la cuenta: no
  tiene cargos y solo vale para `galeria.php` `listar` y `ver`. Hay que marcar la casilla del aviso (lo comprueba el
  servidor). 5 contraseñas mal en 15 minutos desde una IP → 429 (`galeria_album_intentos`). Cada cambio de
  contraseña o cierre del álbum sube `version` y deja fuera a las visitas anteriores; también caducan por
  inactividad. Las entradas quedan en el registro de accesos sin usuario y con la IP. El hash no sale en la copia de
  `salida.php` ni por la API genérica.
- **Instalador**: con usuarios ya creados solo lo usa un administrador con sesión; con
  `INGERIAR_TOKEN_INSTALACION` además pide el token. El SQL lo genera el servidor.
- **Protección de datos**: plazos de conservación (§15.9) y copias cifradas (§18). El
  repositorio es público: solo datos ficticios (dominios `.test`) y nada de `storage/`.
- **Credenciales** (E-10): ninguna contraseña en el código. La de MySQL y las demás claves
  del servidor van en `SetEnv` o en `server/data/credenciales.php`, que no se versiona (§6).

## 9. Cargos y permisos

Control de acceso basado en roles (E-13):

```text
usuarios ─< usuarios_roles >─ roles ─< roles_permisos >─ permisos
                                 │                          │
                                 └─ comisiones ─< comisiones_permisos (E-29)
```

- **Cargo básico** (`roles.basico = 1`): administrador, monitor (`scouter`), tutor o comité
  (`comite`, E-42). Todo usuario tiene exactamente uno (`validarRolesUsuario`). Comité son las
  familias del comité del grupo: empieza con los mismos permisos que el tutor y, a diferencia de
  él, puede sumar cargos adicionales. **Un tutor no puede tener cargos adicionales** (400).
- **Cargos adicionales**: los veinte de las comisiones (E-29) y los que cree el administrador.
  Se suman al básico.
- **Comisiones** (E-29): secretaría, tesorería, animación pedagógica e intendencia. Cada cargo
  adicional pertenece como mucho a una (`roles.comision`); los básicos, a ninguna (400). Una
  comisión puede dar permisos a todos sus cargos (`comisiones_permisos`): hoy solo Tesorería, con
  los tres de facturas, que antes tenía el cargo `tesoreria` (ya no existe). Un cargo de comisión
  puede tener además permisos propios. Las comisiones no se borran: desactivada, deja de dar
  permisos, pero sus cargos siguen.
- **Permisos de un usuario** = unión de los permisos de sus cargos activos y de las comisiones
  activas de esos cargos (`cargarPermisosUsuario`). E-29: esa unión está escrita una sola vez,
  en la constante `SQL_PERMISOS_USUARIOS` de `permisos.php`, y la usan como tabla derivada
  `cargarPermisosUsuario`, `usuarioTienePermiso`, `usuariosQueGestionanRoles`,
  `Usuario::posiblesResponsables` y los responsables de `facturas.php` (no es una vista de MySQL
  porque el instalador no las admite en un `schema.sql` subido). `tienePermiso()`, `tieneAlgunPermiso()` y `exigirPermiso()`
  son las únicas comprobaciones; lo que depende de «ser tutor de» se comprueba además con
  `usuarios_educandos` (`Educando::esTutorDe`, solo educandos activos). E-32: para **ver** lo
  de sus educandos se exige siempre `educandos.ver_propios`; para entregar, las fichas piden
  `documentos.subir_propios` y las circulares y ausencias `asistencia.responder_propios`.
  La tabla completa de quién puede hacer qué está en `docs/PERMISOS.md`.
- **Tablas genéricas**: `superapi.php` tiene `PERMISOS_TABLAS` (tabla → permisos de
  lectura, escritura, borrado y menú). Una tabla que no esté en el mapa exige
  `configuracion.gestionar`.
- **Para no bloquearse**: los permisos del administrador no se editan, los cargos básicos
  no se desactivan y se rechaza cualquier cambio que deje a nadie con `roles.gestionar`
  (`usuariosQueGestionanRoles`), también al cambiar los permisos de una comisión, desactivarla o
  cambiar un cargo de comisión (E-29).

| Permiso | Para qué sirve | Admin | Monitor | Tutor y comité | Comisión Tesorería |
|---|---|:-:|:-:|:-:|:-:|
| `usuarios.ver` | Ver los posibles responsables, sin contacto (E-32) | ✓ | ✓ | | |
| `usuarios.gestionar` | Crear, editar y borrar usuarios y asignar cargos | ✓ | | | |
| `educandos.ver_propios` | Ver solo sus educandos | | | ✓ | |
| `educandos.ver_todos` | Ver todos los educandos | ✓ | ✓ | | |
| `educandos.gestionar` | Crear y editar educandos (también la baja) | ✓ | ✓ | | |
| `eventos.ver` / `eventos.gestionar` | Ver el calendario / crear, editar y borrar eventos | ✓ | ✓ / ✓ | ✓ / | |
| `asistencia.responder_propios` | Responder asistencias y subir circulares de sus educandos | | | ✓ | |
| `asistencia.ver_todas` | Ver todas las asistencias | ✓ | ✓ | | |
| `asistencia.gestionar` | Editar la tabla de asistencias | ✓ | | | |
| `documentos.ver_todos` | Ver la documentación de cualquier educando | ✓ | ✓ | | |
| `documentos.subir_propios` | Entregar las fichas de sus educandos | | | ✓ | |
| `documentos.revisar` | Revisar fichas, circulares y ausencias (no entregarlas, E-32) | ✓ | ✓ | | |
| `galeria.ver` / `galeria.subir` | Ver la galería / subir y borrar fotos | ✓ | ✓ / ✓ | ✓ / | |
| `facturas.subir_propias` | Subir y gestionar sus facturas | ✓ | ✓ | | |
| `facturas.ver_todas` | Ver las facturas de todos | ✓ | | | ✓ |
| `facturas.cambiar_estado` | Revisar y pagar facturas | ✓ | | | ✓ |
| `facturas.gestionar_todas` | Editar y borrar las facturas de todos | ✓ | | | ✓ |
| `inventario.gestionar` | Inventario y listas de material | ✓ | ✓ | | |
| `configuracion.gestionar` | Configuración del grupo y catálogos | ✓ | | | |
| `roles.gestionar` | Crear cargos y editar permisos | ✓ | | | |
| `copia.descargar` | Copias de seguridad y exportación JSON | ✓ | | | |
| `conservacion.gestionar` | Borrar datos vencidos y rondas vencidas | ✓ | | | |
| `registro.ver` | Consultar el registro de accesos | ✓ | | | |

El administrador tiene todos menos los «propios» (que describen una relación, no una
capacidad). Los cargos, las comisiones y su tabla de permisos se editan en Configuración →
«Cargos y permisos». `usuario_actual` trae la comisión de cada cargo (`null` si no tiene o está
desactivada); la cabecera muestra el cargo básico y sus comisiones sin repetir («Monitor ·
Tesorería»).

## 10. Base de datos

Base `ingeriar`, motor InnoDB, `utf8mb4`. Esquema completo en `server/data/schema.sql`.

```text
usuarios ─< usuarios_educandos >─ educandos ─< educandos_asistencias >─ eventos ─< eventos_secciones
   │                                  │                                     │
   ├─< usuarios_roles >─ roles ─< roles_permisos >─ permisos              └─< galeria_fotos >─ galeria_carpetas
   │                       └─ comisiones ─< comisiones_permisos >─ permisos (E-29)
   ├─< facturas (responsable_id, estado_cambiado_por)
   ├─< documentos_educando (subido_por, revisado_por) >─ educandos
   ├─< educandos_permisos (actualizado_por) >─ educandos, documentos_base
   └─< registro_accesos                              documentos_base ─< documentos_educando
Catálogos: tipos_evento, secciones, categorias_factura, documentos_base
```

| Tabla | Contenido y columnas clave |
|---|---|
| `usuarios` | Cuentas: nombre, apellidos, `email` y `telefono` únicos, `contraseña` (hash). Opcionales (E-24): `DNI` (único), `direccion`, `codigo_postal` (5 cifras), `municipio`, `provincia`; solo los recibe quien tiene `usuarios.gestionar`. |
| `roles`, `permisos`, `usuarios_roles`, `roles_permisos` | Cargos (`basico`, `activo`, `orden` y, desde E-29, `comision` opcional con clave foránea `SET NULL`), permisos y sus asignaciones. |
| `comisiones`, `comisiones_permisos` | E-29: comisiones (`codigo`, `nombre`, `activo`, `orden`) y los permisos que dan a todos sus cargos. No salen en el menú. |
| `educandos` | nombre, apellidos, `DNI` (único), `naz` (nacimiento, obligatoria desde E-24), `fecha_baja`. La lista añade `seccion` y `edad` (años cumplidos hoy, `edadEnFecha()`). |
| `usuarios_educandos` | Vínculo tutor–educando (un educando puede tener varios tutores) y `relacion` opcional (`madre`, `padre`, `tutor_legal`) para la circular (E-28). |
| `eventos` | nombre, `fecha_inicio`, `fecha_fin`, `id_responsable`, lugar, municipio, provincia (E-24), comunidad, `tipo` (código de `tipos_evento`), `circular`, y su plazo de respuesta propio `apertura_dias` / `cierre_horas` (NULL = el de su tipo). |
| `eventos_secciones` | Secciones convocadas por evento (PK compuesta). Sin filas = todas. |
| `educandos_asistencias` | Respuesta por educando y evento: `estado` (`pendiente`, `si`, `no`) y `archivo_entrega` (circular). Única por (educando, evento). |
| `galeria_fotos` | Foto (E-41): `ronda` (año en que empieza), y, o bien `tipo_evento` con `id_evento` opcional (NULL = sin evento concreto; al borrar el evento pasa a NULL y la foto se queda), o bien, con `tipo_evento` NULL, el Drive de la ronda con `id_carpeta` opcional (NULL = raíz). `archivo` (ruta relativa en `storage/galeria/`), nombre original, quién la subió. |
| `galeria_album` | Álbum de fotos con contraseña (E-41): una fila (`id` = 1) con `activo`, `contrasena_hash`, `version` (sube al cambiar la contraseña o cerrarlo) y quién y cuándo la cambió. |
| `galeria_album_intentos` | Contraseñas del álbum mal escritas: `ip` y `fecha` (límite de 5 en 15 minutos; se borran al día siguiente o al acertar). |
| `login_intentos` | Accesos fallidos (E-94): `cuenta` (resumen SHA-256), `ip` y `fecha` (límite de 10 en 15 minutos por cuenta e IP; se borran al día siguiente, al entrar o al cambiar la contraseña). |
| `galeria_carpetas` | Carpetas del Drive de cada ronda (E-41): `ronda`, `id_padre` (NULL = raíz; no se borra una carpeta con hijas), `nombre` (único en su sitio, lo comprueba la API). |
| `facturas` | responsable, número, CIF, fechas de emisión y compra, concepto, precio, categoría, `estado` (`pendiente`, `revisada`, `pagada`), `imagen_factura`, quién y cuándo cambió el estado. |
| `documentos_base` | Catálogo de documentos: `tipo` (`inscripcion` = ficha permanente; `actividad` = se entrega por evento: la circular `participacion` y la `autorizacion_ausencia`, E-21), plantilla en blanco, obligatorio, activo, orden. |
| `ausencias_evento` | Autorización de ausencia (E-21): evento, educando, archivo, quién la subió y cuándo, `estado` (`pendiente`, `revisado`, `corregir`), observaciones, quién y cuándo la revisó. Única por (evento, educando). Solo si el educando asiste; se borra con la ronda vencida. |
| `documentos_educando` | Ficha entregada: educando, documento, archivo, quién la subió, `estado` (`pendiente`, `revisado`, `corregir`), observaciones, quién y cuándo la revisó. Única por (educando, documento). |
| `educandos_permisos` | Permisos de cada educando (E-20): `codigo_permiso` (`whatsapp`, `volver_solo`, `vehiculo`, `imagen`), `concedido` (NULL = sin datos), de qué documento sale, cuándo y quién lo anotó. PK (educando, permiso). Los anota a mano el monitor al marcar como correcto un documento que los recoge (`PermisoEducando::DE_DOCUMENTO`); vale la última revisión. |
| `registro_accesos` | Registro inalterable de accesos a documentación sensible. |
| `usuarios_avisos` | E-19: tipos de aviso que el usuario ha desactivado (`id_usuario`, `tipo`, `activo`). Sin fila = activado. Los avisos no se guardan: los calcula `Avisos.php` en el momento. |
| `suscripciones_push` | E-53: dispositivos suscritos a los avisos push: `id_usuario`, `endpoint` (URL del servicio de push), `huella` (SHA-256 del *endpoint*, única: un dispositivo es de una sola cuenta), claves `p256dh` y `auth`, `creada_en`. Se borra al desactivar las notificaciones, al salir, al borrar la cuenta (CASCADE) o cuando el servicio la da por caducada. |
| `avisos_enviados` | E-53: ids de aviso ya enviados por push a cada usuario (PK `id_usuario`, `id_aviso`), para no repetirlos. Se borran los de más de 90 días. |
| `usuarios_preferencias` | E-36: `idioma` elegido por el usuario (NULL o sin fila = el del grupo). Aparte de `usuarios`, como `usuarios_contrasena`, para que no salga en su formulario ni en las exportaciones. |
| `usuarios_contrasena` | E-52: `provisional` (la puso el administrador; hay que cambiarla al entrar) y `cambiada_en` (cierra las sesiones anteriores). Aparte de `usuarios` para que no salga en su formulario ni en las exportaciones. Sin fila = contraseña definitiva. |
| `tipos_evento`, `secciones`, `categorias_factura` | Catálogos con `codigo` estable, nombre visible, `activo` y `orden`. Las secciones tienen edades y `color`; los tipos de evento, `color`, `hora_inicio`, `hora_fin`, `apertura_dias` y `cierre_horas` (E-18). Retirar = `activo = 0`, para conservar el histórico. |

Las claves foráneas usan `ON DELETE CASCADE` donde lo dependiente no tiene sentido solo
(asistencias, fotos, vínculos) y `SET NULL` en referencias a usuarios que pueden borrarse
(responsable de un evento, quién revisó). `Educando::borrarConDependencias()` borra a mano
lo dependiente por si la base se creó con el instalador antiguo sin claves foráneas.

**Configuración del grupo** (E-55: lo guardado en `storage/configuracion/config.json` y, para cada clave que falte,
el valor de fábrica de `server/data/config.php`; se lee con `leerConfiguracion()` y se guarda con
`guardarConfiguracion()`, de `server/data/configuracion.php`, que solo escribe las claves que cambian, con bloqueo,
fichero temporal y `rename`): `nombre_grupo`,
`logo_archivo`, `color`, `color_secundario`, `colores_panoleta` (E-34: de 1 a 8 colores
`#rrggbb`), `modo_oscuro`, `tamano_maximo_archivos_mb`,
`plazo_conservacion_anos`, `contrasena_longitud_minima`,
`sesion_inactividad_minutos`, `orden_menu`, `comisiones_menu` (E-29: entrada del menú → comisión; si no está,
Documentación en Secretaría, Facturas en Tesorería e Inventario en Intendencia) e `idioma` (E-36: idioma por defecto del grupo).

## 11. Almacenamiento de archivos (`storage/`)

```text
storage/
├── .htaccess                         Require all denied
├── configuracion/                    Logo del grupo, iconos de la PWA y config.json (configuración guardada, E-55)
├── documentos/
│   ├── biblioteca/                   Plantillas en blanco de documentos_base (nombre aleatorio)
│   ├── permanente/<id>-<educando>/   Fichas de inscripción (E-16): no dependen de la ronda
│   └── <ronda>/<sección>/<id>-<educando>/   Circulares de eventos (ronda y sección del evento)
├── galeria/<ronda>/<id>-<evento>/    Fotos de un evento (E-17): ronda de la fecha de inicio del evento
│          <ronda>/sin-evento-<tipo>/ Fotos de un tipo sin evento concreto (E-41)
│          <ronda>/drive/             Fotos del Drive de la ronda (E-41); las subcarpetas solo están en la base
├── facturas/<ronda>/                 Imágenes de facturas (E-17): ronda de la fecha de compra
└── inventario/                       inventario.json, listas.json y .bloqueo (E-04)
```

- En la base de datos se guarda la **ruta relativa** a la carpeta de su tipo.
- `server/data/almacenamiento.php` reúne las rutas de galería y facturas: `baseAlmacen`,
  `rutaEnAlmacen` (ruta segura), `anoDeRonda`, `codigoDeRonda` (2026 → `26-27`), `carpetaGaleriaEvento`,
  `carpetaGaleriaTipo`, `carpetaGaleriaDrive` (E-41), `carpetaFactura`,
  `guardarSubidoEn`, `borrarDeAlmacen` (quita carpetas vacías), `recolocarEnAlmacen`,
  `recolocarFotosEvento` y `recolocarImagenFactura`. Al cambiar la fecha o el nombre de un
  evento, o la fecha de compra de una factura, el archivo se mueve a su carpeta nueva; si cambia el tipo del evento,
  sus fotos cambian de tipo (E-41). Mover fotos en la galería también mueve su archivo.
- Los nombres de carpeta llevan el id delante (`45-acampada-de-otono`): no chocan aunque
  dos elementos se llamen igual.
- Las fotos no se borran con las rondas vencidas (decisión del usuario); las circulares y
  las facturas sí (E-33).
- Todo `storage/` (salvo los `.gitkeep`) está en `.gitignore`: puede contener datos reales.

## 12. Referencia de la API del servidor

Todas responden JSON (salvo las descargas) y exigen sesión salvo `login.php` y el
instalador vacío. Entre paréntesis, el permiso necesario.

**`login.php`** (POST `{email, contrasena}`) y **`logout.php`**.

**`superapi.php?ruta=`** (API general):

| Ruta | Método | Qué hace |
|---|---|---|
| `usuario_actual` | GET | Usuario, cargos y permisos de la sesión. |
| `dashboard` | GET | Datos del dashboard según permisos (§15.1). |
| `asistencia_evento&evento=` | GET | Vista de asistencia de un evento (E-22): evento, plazo, recuento por sección, una fila por educando con el estado de su circular y los `permisos` sobre las circulares (`asistencia.ver_todas`). |
| `entidades` | GET | Tablas del menú que el usuario puede ver. |
| `tabla&tabla=` | GET | Columnas y registros de una tabla (lectura de `PERMISOS_TABLAS`). Usuarios sin hash; educandos con su sección, edad y, para monitores y administración, `relacionados` (nombre y relación); eventos con sus convocatorias; tutores solo ven lo suyo. |
| `columnas&tabla=` | GET | Columnas con tipo, ENUM y relaciones (formularios). |
| `crear`, `editar` | POST `tabla`, `id`, `datos` (JSON) | Alta y edición genéricas (escritura). Reglas especiales: usuarios (contraseña, cargos, educandos vinculados), eventos (tipo válido, convocatorias, recolocar fotos). Las facturas no se escriben aquí. |
| `borrar` | POST `tabla`, `id` | Borrado genérico (borrado). Al borrar un evento borra también sus fotos del disco. |
| `catalogos` | GET / POST | Tipos de evento, secciones y categorías (POST: `configuracion.gestionar`). |
| `configuracion`, `configuracion_logo` | GET / POST | Configuración del grupo y logo (POST: `configuracion.gestionar`). |
| `roles` | GET / POST | Cargos y permisos (`roles.gestionar`). |
| `avisos` | GET | E-19: avisos del usuario (`Avisos::calcular()`): id, tipo, título, texto, fecha, evento y destino. |
| `asistencia_tutor` | GET `evento` / POST `{evento, educando, estado}` | Respuestas de un tutor para sus educandos (`asistencia.responder_propios`); no en eventos pasados. |
| `educando_documentos&educando=` | GET | Circulares entregadas de un educando. |
| `educandos_usuario&usuario=` | GET | Educandos vinculados a un usuario (`usuarios.gestionar`). |
| `conservacion` | GET / POST | Educandos con baja vencida y tutores que se quedarían sin educandos; POST los borra (`conservacion.gestionar`). |
| `asistencia_corregir` | POST | E-87. `evento`, `educando` y `estado`: un monitor corrige la respuesta, sin plazo (`asistencia.corregir`). La circular se adjunta con `archivo.php` `tipo=entrega`. |
| `eliminar_educando` | GET / POST | E-86. De un educando de baja (`id`): qué se perdería y qué cuentas se quedan sin educandos; POST lo borra con `nombre` y `tutores` (`conservacion.gestionar`). |
| `conservacion_rondas` | GET / POST | Rondas vencidas; POST borra su carpeta, sus asistencias y sus facturas con sus imágenes (`conservacion.gestionar`). |

**`archivo.php`** (circulares de eventos):
GET `tipo=circular&evento=` (plantilla en blanco; con `&educando=`, rellena con los datos del
evento, del educando y de su tutor, E-28: solo su tutor o `documentos.ver_todos`, no se guarda
y cada descarga va a `registro_accesos`), GET `tipo=plantilla_ausencia&evento=&educando=` (la
autorización de ausencia rellena, con las mismas reglas), GET `tipo=entrega&evento=&educando=`
(ver la entregada) y `tipo=preview` (miniatura; PDF con `pdftoppm`); POST `tipo=entrega`
con `archivo` (tutor del educando, evento con circular y en plazo; E-87: o `asistencia.corregir`, sin plazo; deja la circular
«por revisar» y borra la anterior). POST `tipo=zip&evento=` (E-88; `seccion`, `documentos`, `todos` y
`contrasena`): la documentación de los educandos en un ZIP, con las cabeceras `X-Documentos-Educandos` y `X-Documentos-Faltan` (`documentos.ver_todos`; sin `php-zip`, 501).
POST `tipo=zip_fichas` (E-89): igual, con las fichas de una sección (`seccion`, `documentos` con sus códigos) o, con `&educando=`, su carpeta.

**`documentos.php?accion=`** (documentación de inscripción): `carpetas` (E-89; secciones y educandos, `documentos.ver_todos`), `plantillas` (catálogo;
`&todos=1` para configuración), `plantilla&codigo=` (descargar en blanco), `educando&id=`
(estado de cada ficha), `ver&id=`, `subir` (POST `id_educando`, `codigo`, `archivo`),
`revisar` (POST `id`, `estado`, `observaciones`; `documentos.revisar`),
`revisar_circular` (POST `evento`, `educando`, `estado`, `observaciones`; lo mismo para la
circular de un evento, E-22) y `guardar_plantilla` (POST; `configuracion.gestionar`).
Alta con ficha (E-84, POST, `educandos.gestionar` y `documentos.revisar`): `alta_leer` (`archivo`; propone los datos sin
guardar nada; con `vista=1`, también las páginas en JPEG para el móvil, E-85), `alta_comprobar` (`datos` en JSON; qué educando y qué cuentas existen) y `alta_crear` (`archivo` y `datos`;
responde las cuentas nuevas con su contraseña provisional, que no se vuelve a mostrar).

**`album.php?accion=`** (E-41): `estado` (sin sesión: `abierto`, `dentro` y `cuenta`), `entrar` (POST JSON
`{contrasena, acepto}`; con cuenta responde `cuenta: true` sin pedirla; 401 si está mal, 429 tras 5 fallos en 15
minutos, 403 con el álbum cerrado), `salir` (POST) y, con `configuracion.gestionar`, `configuracion` (si está abierto,
si tiene contraseña y cuándo se cambió) y `guardar` (POST JSON `{activo, contrasena}`; vacía = no se cambia).
`galeria.php` admite la visita en `listar` y `ver` (también `&descargar=1`).

**`privacidad.php?accion=`** (E-37): `ver` (sin sesión), `aceptar`, y con `configuracion.gestionar`
`estado`, `vista_previa` y `publicar`.

**`cuenta.php?accion=`** (E-52, la cuenta de la sesión; funciona con la contraseña
provisional y con la política sin aceptar): `estado` (si es provisional y la longitud
mínima) y `cambiar_contrasena` (POST JSON `actual`, `nueva`, `repetida`). E-19, ya con la
cuenta al día: `avisos` (tipos que puede recibir y si están activados) y `guardar_avisos`
(POST JSON `preferencias: {tipo: bool}`; los tipos ajenos a sus permisos se ignoran).
E-53: `push_estado` (si el servidor envía avisos push y su clave pública VAPID),
`push_suscribir` (POST JSON con la suscripción del navegador: `endpoint`, `keys.p256dh`,
`keys.auth`; 503 si el servidor no está preparado, 400 si no es de un servicio de push
conocido) y `push_anular` (POST JSON `endpoint`; solo borra la del propio usuario).
E-36: `idioma` (el elegido, el del grupo y los disponibles) y `guardar_idioma` (POST JSON
`idioma`: un código de los disponibles o `null` para usar el del grupo; 400 si no existe).

**`idiomas.php`** (E-36, sin sesión, solo GET): `grupo` (idioma por defecto) y `disponibles`, para la
pantalla de acceso.

**`pwa.php?accion=`** (E-19, sin sesión): `manifiesto` (manifiesto web con el nombre y el
color del grupo) e `icono&tam=` (PNG de 180, 192 o 512 px, `IconoAplicacion`).

**`galeria.php?accion=`** (E-41; todo con `galeria.ver`, lo que escribe con `galeria.subir`): `listar` (rondas ›
tipos › una franja por evento y «sin evento», y el árbol del Drive de cada ronda), `ver&id=` (`&descargar=1`),
`opciones` (rondas que se ofrecen, primera ronda admitida, tipos y máximo por subida), `eventos&ronda=` (eventos de
una ronda), `subir` (POST `ronda`, `destino` = `tipo` con `tipo` y `evento` (0 = sin evento) o `drive` con `carpeta`
(0 = raíz); `fotos[]` y `subcarpeta[]` con la ruta de cada foto al subir una carpeta entera; también vale solo
`evento`, como antes), `borrar` (POST `id`), `mover` (POST `ids[]`, hasta 500, y el mismo destino),
`crear_carpeta` (POST `ronda`, `padre`, `nombre`), `renombrar_carpeta` (`id`, `nombre`), `mover_carpeta` (`id`,
`padre`; no dentro de sí misma → 400) y `borrar_carpeta` (`id`; con fotos o subcarpetas → 409).

**`facturas.php?accion=`**: `listar`, `imagen&id=`, `crear`, `editar`, `borrar` (POST con
los campos y la `imagen`) y `estado` (POST `id`, `estado`; `facturas.cambiar_estado`).

**`inventario.php?accion=`** (`inventario.gestionar`): `datos`, `guardar_ubicacion`,
`borrar_ubicacion`, `guardar_material`, `borrar_material`, `mover_material`,
`guardar_lista`, `copiar_lista`, `borrar_lista` (detalle en la cabecera del archivo).

**`copias.php?accion=`** (`copia.descargar`): `listar` y `descargar&nombre=`.

**`instalar.php?accion=`**: `estado`, `modelo`, `vista_previa`, `instalar`, `instalar_sql`.

**`servicios/salida.php`** (`copia.descargar`): todas las tablas en JSON, sin contraseñas.

## 13. Capa de dominio y funciones comunes del servidor

**Modelo (Active Record hecho a mano, `server/dominio/`)**. Cada subclase declara su tabla
y el mapa columna → propiedad; `Modelo` aporta `desdeFila`, `rellenar`, `buscar`, `donde`,
`aFila`, `guardar` (INSERT o UPDATE), `borrar` y `jsonSerialize`. Es lo que hace un ORM
(Doctrine, Hibernate) con anotaciones, sin dependencias.

| Clase | Reglas que concentra |
|---|---|
| `Educando` | `estaActivo`, `seccion(catálogo, fecha)`, `carpeta()`, `esTutorDe`, `deTutor`, `vencidos(fechaLímite)`, `archivos()` (circulares y fichas), `borrarConDependencias()`, `borrarArchivos(rutas)`. |
| `Evento` | `convocatoriasDeTodos`, `convocaA(convocadas, secciones)`, `respuestasAbiertas`, `contenido(id)`, `eliminar(id)`, `archivosGaleria`. |
| `Factura` | `esDe`, `puedeVerla`, `motivoNoEditable` (pagada, de otro…), `cambiarEstado` (anota quién y cuándo), `listadoPara(usuario)`. |
| `Usuario` | `nombreCompleto`, `cargosDeTodos`, `asignarCargos`, `asignarEducandos`; el JSON nunca incluye la contraseña. |
| `CircularPdf` (E-28) | `rellenar(pdf, valores)`: escribe los valores de los campos de un PDF de formulario (AcroForm) con una actualización incremental y dibuja su aspecto (Helvetica WinAnsi, con tildes); texto, casillas y desplegables (una opción de la lista o, con un número, la de esa posición); `valoresCampos`, `nombresCampos`. Sin librerías; solo tabla de referencias clásica. |
| `CircularEvento` (E-28) | `datos(db, evento, educando, usuario)` (tutor: quien descarga si lo es; si no, el primer tutor vinculado), `correspondencia(código)` (`server/data/plantillas/<código>.campos.json`), `valores`, `rellenar`. |
| `AltaConFicha` (E-84) | `leer(pdf)` (propuesta), `comprobar(db, datos)` (educando y cuentas que ya existen), `crear(db, datos, usuario)` (dentro de una transacción). Normaliza DNI, teléfonos y fechas, y propone la separación de nombre y apellidos. |
| `AlmacenJson` | `leer` (bloqueo compartido), `modificar` (bloqueo exclusivo, valida dentro, escribe en temporal y `rename`), `nuevoId`. |

Las rutas genéricas de `superapi.php` siguen trabajando con filas (se adaptan a cualquier
tabla); las reglas de negocio están en estas clases.

**Funciones comunes**:

- `server/api/comun.php`: `responder($datos, $código)`, `tamanoMaximoArchivos()`,
  `borrarCarpetaDentroDe($carpeta, $base)`.
- `server/auth/sesion.php`: arranca la sesión con cookie segura; `usuarioActual()`.
- `server/auth/permisos.php`: `cargarPermisosUsuario`, `exigirUsuario`, `tienePermiso`,
  `tieneAlgunPermiso`, `exigirPermiso`, `usuarioTienePermiso`, `usuariosQueGestionanRoles`,
  `validarRolesUsuario`.
- `server/auth/contrasenas.php`: `validarContrasena`, `cifrarContrasena`,
  `verificarContrasena`, `contrasenaNecesitaActualizarse`.
- `server/auth/registro.php`: `registrarAcceso($db, $usuario, $acción, $recurso, $educando, $detalle)`. Con
  `$usuario['id']` nulo anota una entrada sin usuario (visitas del álbum, E-41).
- `server/auth/album.php` (E-41): `estadoAlbum`, `visitaAlbumValida`, `exigirVisitaAlbum` (401 con
  `album_cerrado`), `intentosAlbum`, `minutosParaReintentar`; `INTENTOS_ALBUM` = 5 y `MINUTOS_BLOQUEO_ALBUM` = 15.
- `server/data/secciones.php`: `rondaActual(fecha)`, `seccionDeEducando`,
  `seccionDeEducandoConCatalogo`, `nombreCarpetaEducando`.
- `server/data/almacenamiento.php`: ver §11.
- `server/idioma/idioma.php` (E-36): `texto($clave, $variables)` con los mismos ficheros y reglas que el cliente.
  `idiomaActual()` elige, por este orden: el fijado con `establecerIdioma()` (política, instalador, avisos push), el del
  usuario de la sesión, la cabecera `X-Ingeriar-Idioma` (pantalla de acceso), el del grupo y `es`. También
  `idiomasDisponibles()` (los ficheros de `public/idiomas/`), `idiomaGrupo()`, `importeTexto()` y `textoCastellano()`.

## 14. Cliente: módulos JavaScript

Todas las clases están en `public/nucleo/` y se cargan como scripts normales (sin
módulos ES) desde `index.html`. Cada vista pinta dentro de `main > section`.

| Archivo / clase | Responsabilidad |
|---|---|
| `codigo.js` | Arranque, menú lateral (`cargarEntidades`, enlaces fijos), cambio de vista. |
| `utilidades.js` · `IngeriarUtilidades` | `obtenerJson`, `enviarJson`, `enviarFormulario` (convierte errores en excepciones), `tienePermiso`, miniaturas en segundo plano (ver abajo), `crearAccionesGuardar`, `claseTipoEvento`, textos comunes. |
| `iconos.js` · `IngeriarIconos` | Iconos SVG propios (E-50): `iconos.crear(nombre)`, `iconos.ponerEn(boton, nombre)` e `iconos.insigniaMenu(clave)` para el menú lateral. Trazo de 2 px con el color del texto y `aria-hidden`: lo que hace el botón lo dice su `aria-label`. |
| `tabla.js` · `IngeriarTabla` | Tablas genéricas: buscador por columna, orden, colores por sección, bajas en cursiva, acciones (ver documentación, editar, borrar) según permisos. |
| `formulario.js` · `IngeriarFormulario` | Formularios automáticos a partir de las columnas: fecha, número, ENUM, sí/no, relaciones con nombres legibles, secciones convocadas, educandos vinculados y cargos. |
| `documentacion.js` · `IngeriarDocumentacion` (E-89) | Sección Documentación: carpetas por sección y educando. |
| `descarga-documentacion.js` · `IngeriarDescargaDocumentacion` (E-88) | Ventana para elegir qué lleva el ZIP de un evento. |
| `corregir-asistencia.js` · `IngeriarCorreccionAsistencia` (E-87) | Ventana para corregir una respuesta y adjuntar la circular en nombre de la familia. |
| `asistencia-evento.js` · `IngeriarAsistenciaEvento` | Vista de asistencia de un evento (E-22): plazo, gráfica del dashboard, tabla filtrable por sección y exportación. |
| `calendario.js` · `IngeriarCalendario` | Calendario mensual, eventos por día con color por tipo, alta y edición, y la ventana de asistencias (tutor: responder y subir circular; monitor: ver por sección). |
| `dashboard.js` · `IngeriarDashboard` | Bloques por permiso (§15.1). |
| `graficas.js` · `DarkorangeGraficas` | Gráficas SVG: barras, tarta, anillo y el anillo doble agrupado por sección. |
| `galeria.js` · `IngeriarGaleria` | Rondas › tipos (todas las fotos del tipo en franjas, una por evento, como las facturas) o el Drive con sus carpetas, con migas; visor con teclado; subida múltiple o de una carpeta entera (en tandas de 20, con barra de avance); selección para mover fotos; crear, renombrar, mover y borrar carpetas del Drive (E-41). |
| `destino-galeria.js` · `IngeriarDestinoGaleria` (E-41) | Campos para elegir dónde van unas fotos: ronda (o «Otra ronda anterior…» con su año), tipo de evento o Drive, y el evento (o «sin evento concreto») o la carpeta. Lo usan la subida y el mover del escritorio y la subida del móvil. |
| `facturas.js` · `IngeriarFacturas` | Tablero de tres columnas con arrastrar entre estados, agrupado por responsable para tesorería, detalle e imagen. |
| `documentos.js` · `IngeriarDocumentos` | Fichas de inscripción de un educando (descargar plantilla, entregar, revisar) y el bloque de plantillas de Configuración. |
| `alta-ficha.js` · `IngeriarAltaFicha` (E-84) | Alta de un educando con su ficha: subirla, revisar lo leído junto a ella y ver las contraseñas provisionales. Usa la ventana de los formularios. |
| `borrar-educando.js` · `IngeriarBorradoEducando` (E-86) | Borrado definitivo de un educando de baja: qué se pierde, cuentas y confirmación con su nombre. |
| `inventario.js` · `IngeriarInventario` | Plano y tabla del inventario, arrastrar y soltar, listas con reparto automático, documento para imprimir. Los datos y los cálculos vienen de `datos/inventario.js` (E-51). Con `alCambiar`, sus formularios repintan otra pantalla en vez de la vista (los usa el móvil). |
| `configuracion.js` · `IngeriarConfiguracion` | «Mis preferencias» (E-52, para todos), configuración del grupo, catálogos, cargos y permisos, copias, datos vencidos y rondas vencidas. |
| `pwa.js` · `IngeriarPwa` | E-19: registra `public/sw.js`, opción «Instalar la aplicación» (o instrucciones en iOS), aviso de conexión (sin red, servidor caído, copia guardada con su hora, respuestas pendientes), borrado de los datos guardados al salir, `vibrar`, `compartir`, `urlMapa`. Se carga en todas las páginas. Ver `docs/PWA.md`. |
| `cola-respuestas.js` · `IngeriarColaRespuestas` | E-19: respuestas de asistencia hechas sin conexión (IndexedDB), que se envían al volver. |
| `datos/borradoresActa.js` · `IngeriarBorradoresActa` | E-71: texto del acta sin enviar (IndexedDB), por usuario. |
| `avisos.js` · `IngeriarAvisos` | E-19: «Avisos» en el menú con su contador, pantalla con la lista, notificaciones del dispositivo y su apartado en «Mis preferencias». E-53: suscripción a los avisos push al activarlas (`suscribirPush`), baja al desactivarlas o al salir (`cerrarSesion`). |
| `cambio-contrasena.js` · `IngeriarCambioContrasena` | E-52: los tres campos del cambio de la contraseña propia y su envío a `api/cuenta.php`; lo usan `contrasena.html` y «Mis preferencias». |
| `exportacion.js` · `IngeriarExportacion` | Exportar lo visible a impresión, HTML, JSON o CSV. E-26: `crearControles` (selector y botón) y `exportarInforme` para las vistas que no son tablas (calendario, facturas, inventario y listas): cada una prepara un informe con `secciones` (documento) y `datos` (CSV y JSON); imprimir carga el documento en un `iframe` oculto y abre el diálogo de impresión, sin pestaña nueva. E-35: `generar(formato)` prepara la salida una sola vez y `mostrarVistaPrevia` la enseña en un `<dialog>` (documento en un `iframe`, tablas para CSV, texto para JSON); al confirmar se descarga esa misma salida o se imprime desde el mismo `iframe`. `imprimirInforme` imprime directo (listas de material). |
| `idioma.js` · `IngeriarIdioma` | Textos de `public/idiomas/<idioma>.json` (E-36): `texto(clave, variables)` con plurales, `textoOpcional`, `fecha`, `fechaHora`, `numero`, `importe` (con `Intl`) y `aplicar()` para los `data-texto` del HTML. Se carga antes que el resto. Parte 2: empieza por el último idioma usado en el navegador (`localStorage`) o el del grupo; tras entrar manda el de la cuenta; pone `<html lang>`. `utilidades.pedir` envía `X-Ingeriar-Idioma`. |
| `datos/*.js` · `IngeriarDatos…` (E-48) | Capa de datos: `eventos.js` (eventos del calendario, días, próximos, plazo para responder, respuestas y documentos del tutor), `asistencia.js` (asistencia de un evento, resumen, revisión, ZIP), `documentos.js` (fichas de inscripción), `galeria.js` (listado, rondas, tipos y carpetas, subir en tandas, mover, carpetas y borrar), `inicio.js` (dashboard) y `educandos.js` (lista, filtro, permisos y avisos de la ficha) e `inventario.js` (E-51: árbol de ubicaciones, búsqueda, existencias, reparto de las listas, qué coger por ubicación y qué comprar). Sin HTML; las vistas las reciben en su constructor. |
| `../movil/movil.js` · `IngeriarMovil` (E-48) | Armazón móvil: barra superior (Atrás o logo, título con el nombre del grupo y la cuenta con su desplegable, que es el bloque de sesión del escritorio), pestañas inferiores, pantallas en el historial (`history.pushState`, también capas como el visor), Más (solo las vistas del cargo) y piezas comunes (filas, botones de opción con color de sección, etiquetas de sección, fechas). |
| `../movil/inventario.js` · `IngeriarMovilInventario` (E-51) | Inventario desde «Más»: ubicaciones por niveles (una pantalla por nivel), buscador con dónde está cada cosa, ficha del material con «Mover», y listas de material agrupadas por ubicación para recogerlas, con un editor sencillo y borradores sin guardar. Los formularios son los del escritorio. |
| `../movil/inicio.js` · `IngeriarMovilInicio` (E-48) | Inicio con los datos del dashboard: pendientes del tutor, próximas actividades, asistencia de los próximos eventos por sección, facturas de tesorería y próximos eventos. |
| `../movil/agenda.js`, `educandos.js`, `galeria.js` (E-48) | Pantallas móviles: Agenda (mes o próximos), evento, Responder y Asistencia; lista y ficha de educandos (bajas en un desplegable); rondas, tipos con franjas por evento, Drive con subcarpetas, visor con deslizamiento y subida (E-41). |
| `documento-preview-worker.js` | Web Worker que descarga una imagen, la reduce a 320×240 con `OffscreenCanvas` y devuelve un JPEG; cada mensaje lleva un `id` y la respuesta lo devuelve. |

**Miniaturas en segundo plano** (`IngeriarUtilidades`): `iniciarTrabajadores()` crea una
sola vez un grupo de Web Workers (tantos como núcleos, entre 2 y 4) que se reutilizan.
`encolarMiniatura(url, contenedor, nombre)` vigila el hueco con un `IntersectionObserver`
y lo pasa a la cola cuando está a menos de 400 px de verse; `procesarCola()` da una tarea a
cada trabajador libre y `terminarTarea()` coloca la imagen (con `decoding="async"`) y sigue
con la siguiente. Si se cambia de vista, `vaciarColaMiniaturas()` vacía la cola, deja de
vigilar los huecos antiguos y libera las URL de las miniaturas (`URL.revokeObjectURL`);
los resultados que llegan para elementos que ya no están en la página se descartan. Lo usan
la galería, el tablero de facturas y las circulares de la documentación del educando.
| `login.js`, `instalador.js` | Acceso (con el enlace al álbum si está abierto, E-41) e instalador. |
| `album.js` (E-41) | Álbum con contraseña: aviso, casilla y contraseña; dentro, `IngeriarGaleria` en solo lectura con «Salir del álbum». Si la visita caduca, `utilidades` vuelve a `album.html?caducada=1`. |

Convenciones: nombres en español, clases con prefijo `Ingeriar`, sin `innerHTML` con datos
del usuario (se usa `textContent`), los permisos del cliente solo deciden qué se enseña.

## 15. Funcionalidades

### 15.1 Dashboard

`superapi.php?ruta=dashboard` devuelve solo los bloques que el usuario puede ver:

- **Próximas actividades** (todos): próximo sábado, próxima acampada (cuánto falta),
  próximo evento de otro tipo y, salvo para tutores, cumpleaños de la semana (domingo a
  sábado). Para un tutor, solo eventos que convocan a las secciones de sus educandos.
- **Asistencias de los próximos eventos** (`asistencia.ver_todas`, E-39): el servidor envía
  los cinco próximos eventos de cualquier tipo en `asistencias_eventos` y las flechas ‹ ›
  junto al título pasan de uno a otro sin volver a pedir datos. Anillo doble. Dentro, una porción
  por sección; fuera, sus tramos (asiste con circular, asiste sin ella, sin responder, no
  asiste) en tonos del color de la sección, con una tabla de cifras. Al pulsar una sección
  (en el anillo o su nombre en la tabla) la tarjeta muestra su detalle: un anillo grande
  con sus tramos y la lista de educandos de cada tramo (el servidor envía los nombres en
  `asistencias_eventos[i].detalle`); «← Todas las secciones» vuelve.
- **Pendientes de este mes** (tutor): una tarjeta por evento de este mes sin terminar
  (nombre, día y «Necesita circular» si la lleva) y dentro una ficha por educando, con su
  nombre y el color de su sección, si falta confirmar la asistencia o, si va, entregar la
  circular. Con tres educandos o más la tarjeta ocupa dos columnas. **Calendario del trimestre**: próximos eventos hasta fin de trimestre.
- **Facturas** (`facturas.cambiar_estado`): pendientes de revisar y de pagar, con totales
  (las 8 más antiguas de cada una).

### 15.2 Eventos, asistencias y circulares

- Vista de mes (E-23): una fila por semana, cada una con su rejilla de 7 columnas. Las
  casillas de los días van al fondo y cada evento es una sola barra por semana, de su primer
  a su último día en esa semana; si cruza de semana o de mes, el tramo tiene la esquina recta
  en ese lado. Los carriles se reparten una vez para todo el mes
  (`IngeriarCalendario.calcularCarriles`), así un evento va a la misma altura en todas sus filas.
- Exportar (E-26): los eventos del mes que se ve en Imprimir/PDF, HTML, CSV, JSON y `.ics`
  (RFC 5545, para el calendario del móvil o Google Calendar; horas locales, UID `evento-<id>@ingeriar`).
  E-46: o los del trimestre del curso de ese mes (selector de periodo; `trimestreCurso`,
  `periodoExportado`, `exportar(formato, periodo)`); la rejilla la dibuja `crearRejillaMes(fecha)`.
- Día seleccionado (E-39): al entrar no hay ninguno y el panel lateral lista los eventos del
  mes. Al pulsar un día (o Intro/espacio con el foco en él) se marca y el panel lista solo los
  eventos que pasan por ese día; al pulsarlo otra vez se desmarca. Cambiar de mes lo desmarca.
  Pulsar la barra de un evento no marca el día. Con un día marcado, «Nuevo evento» empieza y
  acaba ese día, a la hora del tipo.
- Un evento convoca a unas secciones; sin ninguna, a todas. El formulario tiene casillas y
  «Todas las secciones».
- El tutor responde sí o no por cada educando convocado **dentro del plazo de respuesta**
  (E-18). El plazo se abre `apertura_dias` días antes del inicio (sin valor, siempre) y se
  cierra `cierre_horas` horas antes del inicio (sin valor, cuando termina el evento). Cada
  evento puede tener su propio plazo; si lo deja vacío, usa el de su tipo
  (`Evento::ventanaRespuestas`, comprobado en el servidor al responder y al subir la
  circular; fuera de plazo, 409 con la fecha). El calendario indica hasta cuándo se puede
  responder o cuándo se abre, y el dashboard solo muestra pendientes con el plazo abierto.
- Si el evento lleva circular, la familia la descarga en blanco (plantilla
  `participacion`) y sube la firmada; se guarda en la carpeta de la ronda y la sección
  **del evento**.
- E-21: si el educando asiste, la familia puede entregar además la autorización para
  ausentarse de esa actividad (opcional, también en eventos sin circular), dentro del
  mismo plazo. Solo la entrega la familia (E-32: antes también un monitor). Va a la
  misma carpeta, con el evento en el nombre del archivo (`ausencia-evento-<id>-…`), y se
  revisa en la columna «Ausencia» de la vista de asistencia. No entra en el ZIP.
  El administrador la puede desactivar en Configuración y deja de ofrecerse.
- Al crear un evento, el formulario propone la hora de inicio y de fin de su tipo.
- Los monitores ven las respuestas por sección y las circulares (cada vista queda en el
  registro de accesos). La tabla de asistencias solo la edita quien tiene
  `asistencia.gestionar`.
- **Vista de asistencia de un evento** (E-22, parte 1): se abre al pulsar un evento en el
  calendario (`asistencia.ver_todas`); editar está en el panel lateral y borrar, dentro del formulario (E-39). Plazo para responder, la gráfica del dashboard
  (`IngeriarDashboard.crearGraficaAsistencia`) y una tabla por educando con su respuesta
  y, si hay circular, si la ha entregado. Pulsar una sección filtra la tabla; se exporta lo
  que se ve. El recuento sale de `estadoAsistenciaEvento()`, el mismo que el dashboard.
- Documentos del evento (E-21): la circular y la autorización de ausencia tienen cada una
  su columna, con la misma celda en la vista del monitor y en la ventana del tutor
  (`IngeriarDocumentos.pintarDocumentoEvento`): el estado y, debajo, los iconos en huecos
  fijos (ver, descargar, subir y, el monitor, correcta y corregir; el monitor no tiene el
  de subir, E-32). Los iconos llevan
  `.no-exportar`: no salen al imprimir ni al exportar. No hay columna «Acciones».

### 15.3 Educandos y documentación de inscripción

- Tabla de educandos con color por sección; las bajas, al final y en cursiva. La fecha de
  nacimiento se ve como `12/03/2014 (12 años)` y se ordena por fecha (E-24).
- Tabla de usuarios: el DNI y el domicilio van en una fila desplegable («▸ Datos») que solo
  ve quien gestiona usuarios. En el formulario, cada educando relacionado es una fila con
  dos desplegables (educando y relación) y «Quitar» (E-24).
- Tabla de educandos: «▸ Datos» despliega los usuarios relacionados con su relación y,
  desde E-32, su email y teléfono (enlaces para escribir o llamar). Solo lo reciben del
  servidor quienes tienen `educandos.ver_todos` y `usuarios.ver` (no los tutores). La
  lista de usuarios, sin `usuarios.gestionar`, solo trae a los posibles responsables y sin
  email ni teléfono (E-32). La fila está pensada para añadir más datos (por ejemplo, permisos) (E-27).
- El botón de documentación (icono de documento, «Ver documentación» al pasar el ratón)
  abre una ventana con dos pestañas: «Fichas de inscripción
  (entregadas/obligatorias)» y «Documentos de actividades (n)» (circulares y, desde E-21,
  autorizaciones de ausencia). En las fichas, un resumen
  («6 de 8 obligatorias entregadas · 1 por revisar · 1 a corregir»), una leyenda y una
  fila por documento: nombre, etiqueta de estado de color (Sin entregar, Por revisar,
  Revisado, A corregir) con su detalle, y botones de icono SVG con su nombre al pasar el
  ratón: plantilla en blanco, ver entregado, subir o sustituir, correcto y pedir
  corrección (estos dos, solo con `documentos.revisar`; el del estado actual va relleno).
  Subir o sustituir, solo la familia (E-32).
  Cada icono tiene siempre su hueco aunque no aplique, así quedan en columna.
- El tutor (o un monitor, con copia en papel) entrega cada ficha una vez; volver a subirla
  la sustituye y la deja pendiente. Un monitor la marca revisada o pide corrección.
- Se guardan en `storage/documentos/permanente/<educando>/`.

### 15.4 Galería

Ordenada por ronda (E-41). Dentro de cada ronda hay una carpeta por tipo de evento y otra, «Drive», para lo que viene
del Drive del grupo. En un tipo se ven todas sus fotos juntas, en franjas plegables: una por evento (de la más reciente
a la más antigua) y, al final, «Sin evento concreto». El Drive tiene sus propias subcarpetas, sin evento.

- Ver: quien tenga `galeria.ver` ve toda la galería (decisión del usuario en E-41; antes un tutor solo veía los
  eventos de la sección de sus educandos).
- Subir (`galeria.subir`): se elige la ronda (de la actual a la más antigua con datos, u «Otra ronda anterior…» con
  el año, desde 1950), el tipo de evento o Drive y, según eso, el evento (o «Sin evento concreto») o la carpeta. Se
  pueden elegir varias fotos o, en el Drive, una carpeta entera del ordenador: se crean las mismas subcarpetas (hasta 6
  niveles). El cliente sube en tandas de 20; el servidor valida cada tanda entera antes de guardar nada.
- Mover: se seleccionan fotos (o una desde el visor) y se elige otro destino; el archivo cambia de carpeta en el disco.
- Al borrar un evento sus fotos se quedan en su tipo, como «Sin evento concreto».
- Álbum con contraseña (E-41, parte 2): con el álbum abierto en Configuración → «Álbum de fotos», la pantalla de
  acceso ofrece «Ver el álbum de fotos». Quien tenga la contraseña (por ejemplo, antiguos miembros) entra sin cuenta
  tras aceptar el aviso, y solo ve y descarga fotos. Quien ya tiene sesión va a la galería sin contraseña.

### 15.5 Facturas

Tablero Pendientes → Revisadas → Pagadas. Cada monitor ve, edita y borra solo las suyas
mientras están pendientes; la imagen es obligatoria. Tesorería y administración ven todas
(agrupadas por responsable), editan cualquier pendiente y cambian el estado con botones o
arrastrando. Una revisada o pagada no la edita ni la borra nadie (E-32); para corregir una
revisada, tesorería la devuelve a pendiente. Se guarda quién y cuándo cambió el estado.
E-32: al borrar un usuario, sus facturas se quedan en su estado con su nombre
(`facturas.responsable_nombre`, «Juan Pérez (usuario borrado)») y `responsable_id` a NULL;
solo las gestionan tesorería y administración, y no se les cambia el responsable.
El tablero muestra solo la ronda actual (por la fecha de compra); las facturas de rondas
anteriores van debajo, en un desplegable por ronda. Para tesorería, cada responsable de
una columna es un desplegable (plegado al cargar, en orden alfabético) con su número de
facturas e importe. Cada columna tiene un fondo teñido de su color (E-33).
Exportar (E-26): todas las facturas que ve el usuario, sin imágenes, una sección por ronda
con el resumen por estado; el CSV y el JSON llevan una fila por factura con su ronda.

### 15.6 Inventario y listas de material

- Base documental en JSON (`inventario.json`: ubicaciones en árbol y materiales con sus
  existencias por ubicación; `listas.json`: listas y plantillas). Desde E-51 cada lista de una
  salida lleva `recogida`: lo ya cogido o comprado, `{clave: {por, fecha}}`, con las claves
  `coger:<material>@<ubicación>`, `comprar:<material>` y `compra:<nombre>`.
- **Plano**: cada ubicación es una caja con sus sububicaciones dentro y una ficha por
  material. Arrastrar una ficha a otra caja mueve la cantidad elegida (`mover_material`,
  comprobado dentro del bloqueo). Arrastrar el título de una caja la mete en otra. Una
  caja ocupa tantas columnas como sububicaciones tiene, calculado en JS
  (`ajustarAnchos`). Hay vista de **tabla** y botones para hacerlo sin ratón.
- **Listas**: se dice cuánto se necesita de cada cosa; `repartir` coge primero de las
  ubicaciones elegidas arrastrando y después de donde más hay; lo que falta y lo que no
  está en el inventario sale en «Hay que comprar». La lista no descuenta del inventario y
  genera un documento para imprimir agrupado por ubicación (desde E-26 se imprime
  directamente, sin pestaña intermedia). Las listas se guardan como plantilla y se reutilizan.
- **Recogida** (E-51): en una lista de una salida, en la web y en el móvil, se marca lo que ya
  se ha cogido o comprado (`marcar_lista`). Cada marca se guarda sola, dentro del bloqueo, así
  varios monitores marcan a la vez sin pisarse, y queda quién la puso. La primera marca fija
  el reparto: desde entonces no se recalcula al abrir. `guardar_lista` conserva las marcas que
  siguen valiendo y `copiar_lista` copia sin marcas. Las plantillas no se marcan. Al imprimir,
  lo marcado sale con ☑. En el móvil se imprime abriendo el documento en una pestaña.
- **Exportar** (E-26): lo que se ve del inventario (en la tabla, con el filtro de ubicación
  y la búsqueda; en el plano, todo), una tabla por ubicación y el total de cada material.

### 15.7 Configuración

Desde E-52 la ven todos: primero va **«Mis preferencias»** (lo de la propia cuenta: por
ahora, cambiar la contraseña), después **«Idioma»** (E-36: el de la cuenta o «El del grupo»; al guardar se recarga y
vuelve a Configuración) y el resto de apartados solo
aparece con `configuracion.gestionar`, que el servidor vuelve a exigir al guardar.

Cada apartado es una caja con su propio botón «Guardar» abajo a la derecha (E-18); al
cambiar algo aparece «Cambios sin guardar» y, al salir de Configuración con cambios, se
pide confirmación. Los apartados de la configuración general envían solo sus campos (el
servidor conserva el resto). Apartados:

- Identidad del grupo, Apariencia, Información del grupo, Usuarios y educandos, Archivos.
- En Apariencia, **colores de la pañoleta** (E-34): lista con muestra, «Quitar» y «Añadir
  color». Se ven como franjas diagonales en el borde inferior de la cabecera
  (`header::after` con la variable `--franjas-panoleta`).
- **Seguridad de las cuentas**: longitud mínima de las contraseñas
  (`contrasena_longitud_minima`, 6-64) y cierre de sesión tras X minutos sin actividad
  (`sesion_inactividad_minutos`, 0 = nunca; lo comprueba `exigirUsuario` y el cliente
  vuelve al acceso con un aviso).
- Conservación de datos (plazo en años).
- **Menú de navegación**: orden de las entradas del menú lateral con flechas ↑ ↓ y «Orden
  por defecto» (`orden_menu`; el servidor solo acepta claves en minúsculas y guion bajo). E-29: cada
  entrada lleva un selector de comisión (`comisiones_menu`); está bloqueado en las que ve el tutor, y el
  servidor también las rechaza. E-91: va por bloques, como el menú, y también los ordena (`orden_grupos_menu`).
- **Listas de la aplicación**: tipos de evento (código, nombre, **color**, **hora de
  inicio y fin propuestas**, **días antes en que se abren las respuestas** y **horas
  antes en que se cierran**), secciones (código, nombre, **color**, edades) y categorías
  de factura. Las filas tienen una fila de títulos con la misma rejilla.
- Cargos y permisos (un Guardar para todos los cargos; E-29: en tres partes: comisiones con flechas para
  ordenarlas, cargos adicionales con su comisión, y la tabla de permisos con una columna por cargo básico, por
  comisión y por cargo adicional sin comisión o con permisos propios; «Mostrar la columna de un cargo» añade la de
  cualquier otro), Documentos base y plantillas (un
  Guardar que envía las filas cambiadas), copias de seguridad, exportación JSON, datos
  vencidos, rondas vencidas e **Instalación** (enlace al instalador).

Los colores de los catálogos se aplican en toda la aplicación desde
`IngeriarConfiguracion.aplicarColoresCatalogos`, que genera un `<style>` con
`.fila-seccion-<código>` (fondo: el color mezclado con blanco) y
`.cal-evento-<tipo>` (`--color-evento`); el dashboard usa los mismos colores para el
anillo de asistencias. La opción antigua «Permitir asistencia en eventos pasados» se
quitó: se guardaba pero ningún código la usaba; la sustituyen los plazos de respuesta.

### 15.8 Registro de accesos

Tabla de solo lectura (`registro.ver`). Guarda identificadores, no nombres. No se
registran las fotos de la galería (cada miniatura sería un acceso).

### 15.9 Bajas y conservación de datos

- **Baja**: con `fecha_baja` el educando desaparece de las vistas activas y su tutor ya no
  opera con él; quitar la fecha la deshace. Un educando nunca se borra desde su tabla ni por
  la ruta `borrar`, que solo lo da de baja (E-38).
- **Borrado definitivo** (E-86): el administrador (`conservacion.gestionar`) puede borrar a un educando ya dado de baja
  sin esperar al plazo, desde su formulario de edición, escribiendo su nombre.
- **Datos vencidos** (E-06): pasado el plazo desde la baja se borran el educando, sus
  asistencias, vínculos, fichas permanentes y archivos; el administrador decide si borra
  también los tutores que se quedan sin educandos.
- **Rondas vencidas** (E-16): pasado el plazo desde el final de una ronda (31 de agosto)
  se borran su carpeta de circulares y las respuestas de asistencia de sus eventos, de
  todos los educandos, y sus facturas en cualquier estado, con sus imágenes (E-33). Las
  fichas permanentes y las fotos se quedan, salvo las fichas de educandos que ya no están
  en la base, que se borran con la ronda de su archivo más reciente (E-38).
- En ambos casos el servidor recalcula qué ha vencido y el borrado queda registrado. Nunca
  es automático: lo confirma el administrador.

## 16. Estilos y criterios de interfaz

`public/estilo.css`, organizado por secciones con comentarios
(`/* ==================== FACTURAS ==================== */`): variables de color en
`:root` (las cambia la configuración del grupo), cabecera, estructura, menús, tablas,
botones, formularios y modales, calendario, dashboard, galería, facturas, inventario,
configuración, responsive e impresión.

Clases comunes: `.vista` (y `.vista-tabla`, `.vista-dashboard`…), `.vista-superficie`
(fondo, borde, radio y sombra), `.vista-formulario`, `.boton` con variantes
(`boton-crear`, `boton-editar`, `boton-borrar`, `boton-cancelar`, `boton-descargar`,
`boton-mini`), `.fila-seccion-<código>` (color de fondo de cada sección).

**Escala de diseño (E-49)**, al final de `:root`, común a la web y al móvil. Cambiar un paso
se nota en las dos versiones. Al escribir CSS nuevo se usa la escala, no valores a mano:

| Grupo | Variables |
|---|---|
| Letra | `--letra-2xs` 10 · `-xs` 11 · `-s` 12 · `-m` 13 · `-base` 14 · `-l` 15 · `-xl` 16 · `-2xl` 17 · `-3xl` 18 · `-4xl` 20 · `-5xl` 22 · `-6xl` 24 · `-7xl` 26 · `-8xl` 30 px |
| Espacios (`gap`, `padding`, `margin`) | Pasos de 4 px: `--espacio-1` 4 · `-2` 8 · `-3` 12 · `-4` 16 · `-5` 20 · `-6` 24; medios pasos `-0-5` 2 · `-1-5` 6 · `-2-5` 10 · `-3-5` 14 · `-4-5` 18 px |
| Radios | `--radio-xs` 4 · `--radio-s` 6 · `--radio-m` 8 · `--radio` 10 (cajas) · `--radio-campo` 12 (campos, E-50) · `--radio-tarjeta` 14 (E-50) · `--radio-pastilla` 999 px |
| Sombras | `--sombra` (cajas; cambia en modo oscuro), `--sombra-elevada`, `--sombra-ventana` |
| Alturas | `--altura-icono` 34 · `--altura-tactil-minima` 40 · `--altura-tactil` 44 · `--altura-fila-movil` 48 · `--altura-barra` 58 px (cabeceras de las vistas y pestañas del móvil) |
| Colores | `--color-sobre-color` (texto blanco sobre fondo de color), `--color-aviso-oscuro` (`#d97706`), `--color-texto-suave` (texto secundario; claro en modo oscuro; hoy solo lo usa el móvil) |
| Duraciones | `--duracion-rapida` .15 s · `--duracion` .2 s |

Se quedan escritos a mano los valores que no encajan, porque redondearlos cambiaría lo que se
ve; se revisan en E-50:
- letra de 19 px y los tamaños en `pt` y `em` de la impresión;
- espacios de 1, 3, 5, 7, 9, 11, 13, 15, 17, 22, 25, 26, 28, 30, 40, 48 y 60 px, y los negativos;
- radios de 3, 5 y 7 px, y `50 %` (círculos);
- alturas fijas de logos, avatares, muestras de color y gráficas;
- 54 colores sueltos (78 usos), casi todos usados una o dos veces.

Se comprobó que no cambia nada visible: el estilo calculado de todos los elementos de 66 vistas
(escritorio a 1280 px y móvil a 360 px, claro y oscuro) y sus capturas salen iguales antes y
después.

Criterios acordados con el usuario:

- **Filas alineadas**: en cualquier lista de filas con controles, todas usan la misma
  rejilla CSS (controles con ancho fijo, texto en `1fr`) y crean las mismas celdas aunque
  alguna quede vacía; así los botones y campos quedan en la misma columna y altura. No se
  usa `flex-wrap` para estas filas.
- La celda de acciones de una tabla es una celda normal (`td.acciones` con `width:1%`),
  pegada a la derecha.
- Todo debe funcionar también con teclado: cada arrastre tiene un botón equivalente.
- **Accesibilidad gráfica (E-27, base común)**: colores con significado en variables
  (`--color-peligro` rojo, `--color-exito` verde, `--color-info` azul, `--color-aviso` ámbar
  solo para avisos, `--color-foco`), todos con contraste AA (4,5:1) con texto blanco; las
  variables antiguas `--color_exito` y `--color_peligro` apuntan a ellas. «Editar» es azul.
  Botones: al pasar el ratón crecen (`scale(1.05)`) y se oscurecen, sin moverse; con
  «reducir movimiento» solo cambia el color. Foco visible con teclado (`:focus-visible`,
  anillo de `--color-foco`, más claro en modo oscuro). `cursor: pointer` solo en lo pulsable
  (las cabeceras solo en las tablas que ordenan). Los eventos del calendario reaccionan al
  ratón.
- **Accesibilidad gráfica (E-27, revisión vista por vista)**: un texto de color nunca usa
  directamente `--color_secundario`, `--color_corporativo`, `--color-peligro`, `--color-exito` ni
  `--color-info`, sino `--color-texto-suave`, `--color-texto-corporativo`, `--color-texto-peligro`,
  `--color-texto-exito` y `--color-texto-info`, que se aclaran en modo oscuro. Motivo:
  `configuracion.js` fija `--color_corporativo` y `--color_secundario` en línea en `<html>`, y el
  bloque del modo oscuro no los puede cambiar. Los campos de texto, desplegables y buscadores llevan
  `--color-borde-campo` (3:1); `--color_borde` queda para cajas y tarjetas. El foco de los campos es
  un anillo de `--color-foco`. Los colores de evento llegan a 4,5:1 con texto blanco. Las cabeceras
  que ordenan se usan con el teclado (Intro o espacio, `aria-sort`). Con el dedo, casillas y opciones
  de 24 px y su etiqueta de 40 px de alto. La revisión se hizo con un script de Chrome sin interfaz
  (contraste, bordes, foco, puntero y tamaño) sobre 72 vistas, en claro, en oscuro y con pantalla táctil.
- **Base visual (E-50 parte 1)**: estilo elegido por el usuario entre las propuestas del lienzo de
  diseño («Ahora + Scout»). Letra Nunito Sans servida por la propia aplicación
  (`public/fuentes/NunitoSans.woff2`, licencia SIL OFL; antes se pedía Ubuntu, que no se cargaba y solo
  se veía en equipos con Ubuntu), títulos en peso 900. Iconos SVG de `nucleo/iconos.js` en lugar de
  los caracteres ⌂ ▦ ☺ ▣ ☰ ‹ › ×. Menú lateral con insignia redonda por enlace. Tarjetas del inicio
  blancas, con sombra y una franja de 6 px de color distinto (amarillo, azul, verde y el del grupo),
  etiqueta en mayúsculas de 11 px y cifra en 900. Botones en pastilla (`--radio-pastilla`, peso 800) con
  los mismos colores. Campos con borde de 2 px y `--radio-campo` (12 px); `.vista-superficie` con
  `--radio-tarjeta` (14 px). Pañoleta en franjas rectas (90°) de 24 px, sin separación, en la cabecera
  y arriba de cada ventana.
- **Pantallas (E-50 parte 2)**: `configuracion.js` da a `.fila-seccion-<código>` (y a
  `.color-seccion-<código>`, para las opciones del formulario de eventos) las variables `--color-seccion` y `--color-texto-seccion` (blanco u oscuro
  según el contraste, `IngeriarConfiguracion.textoSobre()`), y la fila lleva una franja de 6 px y el
  nombre en `.pastilla-seccion` (`IngeriarTablaComun.pastillaSeccion()`); tras la revisión del usuario, las celdas llevan
  además un fondo suave de la sección mezclado con la superficie. Los botones con borde (Datos,
  Cancelar, flechas redondas, mini) invierten sus colores al pasar el ratón (variable `--tinta`,
  solo con `hover:hover`), y su borde es una sombra por dentro para medir lo mismo que los demás. El título de las ventanas
  (`#modal-formulario-titulo`) va en una banda del color del grupo con la pañoleta debajo; el relleno
  de la ventana es `--relleno-ventana`. «Cancelar» (`.boton-cancelar`) es blanco con un borde de 2 px
  hecho con `box-shadow` por dentro. Opciones que se marcan (cargos, secciones convocadas, selectores
  del móvil) en pastilla. Flechas de los desplegables dibujadas con dos bordes que giran.
- **Animaciones (E-50 parte 3)**: sección «ANIMACIONES (E-50)» de `estilo.css`, antes de la
  impresión. Solo CSS (`@keyframes`, `transition`) y clases que pone el JavaScript: `movil.js`
  elige `entrar-derecha` (pantalla hija), `entrar-izquierda` (volver atrás, número de pantalla
  menor) o `entrar-fundido` (pestaña); `codigo.js` pone `vista-entrando` en `<main>` (no en la
  sección, porque cada vista cambia su `className`). Para que una animación vuelva a empezar se
  lee `offsetWidth` entre quitar y poner la clase. Duraciones de 0,1 a 0,8 s, sin `forwards`: nada
  queda aplicado y nada bloquea un toque. Esqueletos con `utilidades.crearEsqueleto("tarjetas" |
  "filas")`, con `role="status"` y el texto «Cargando…» en `.texto-oculto`. Con
  `prefers-reduced-motion: reduce` un bloque común quita todas las animaciones y transiciones; en
  `@media print` también (la vista previa de la exportación usa esas reglas y las tarjetas que
  esperan su turno saldrían en blanco).
- **Móvil (E-25)**: todas las páginas llevan `<meta name="viewport">`. La sección «MÓVIL Y
  PANTALLAS TÁCTILES» va al final de `estilo.css`, antes de la impresión: lo que depende del
  dedo usa `@media (pointer:coarse)` (todo lo pulsable mide al menos 40 px) y lo que depende
  del ancho, `max-width` (700 px: menús de lado, formularios en una columna; 600 px: cabecera
  en una línea y calendario con franjas). Objetivo: ninguna vista desplaza la página en
  horizontal a 360 px; las tablas anchas se desplazan dentro de la tabla. En el móvil, los
  eventos del calendario no se pulsan: se pulsa el día y se usan los botones del panel.
- **Interfaz móvil (E-48)**: con `body.modo-movil` (sección «INTERFAZ MÓVIL (E-48)» de
  `estilo.css`). Filas pulsables de al menos 56 px con la misma rejilla (textos y flecha),
  botones de 44 a 48 px, botones de opción con `aria-pressed` (Lista/Mes, secciones en rejilla
  de columnas iguales), tarjetas para los educandos y visor negro a pantalla completa. Los
  textos secundarios usan `--color-texto-suave` (E-49; antes `--texto-suave-movil`), claro en modo oscuro. Cada sección conserva su
  color (franja, etiqueta con fondo `color-mix` y botones), tomado de `data-secciones`. Las
  pestañas alinean el icono desde arriba en una caja de 24 px. El inventario (E-51) no usa tablas
  ni el plano: filas por nivel y tarjetas por ubicación, sin desplazamiento lateral. Las pantallas se eligen
  por permisos (`asistencia.responder_propios`, `asistencia.ver_todas`, `eventos.gestionar`).

## 17. Instalación y migraciones

Los paquetes que hay que instalar y la lista de comprobación del primer arranque están en `docs/DEPENDENCIAS.md` (E-30).

1. Crear la base `ingeriar` y el usuario `ingeriar_app` con permisos sobre ella.
2. Configurar Apache (§6): DocumentRoot, `AllowOverride All` y variables de entorno.
3. Crear las tablas con el instalador (`instalador.html`) o con `schema.sql`.
4. Datos de prueba sencillos: `demo.sql` (contraseña `ingeriar-<n>` según el archivo; en la
   instalación local de desarrollo se usan `usuarioN@ingeriar.test` / `demo-N`). Datos
   de ejemplo completos y realistas: §19.
5. Subir las plantillas en blanco (Configuración → «Documentos base y plantillas»).
6. Dar permisos de escritura a Apache sobre `storage/`.

**Instalador (E-11)**: cuatro pasos. (1) Base de datos configurada en el servidor y token
si existe. (2) Tablas: asistente con el modelo de Ingeriar (`modelo.json`; editar tablas,
columnas, índices y claves foráneas; descargar y cargar el modelo) o subir un
`schema.sql` (solo CREATE TABLE, INSERT y ALTER TABLE … ADD). (3) Datos iniciales
(`semillas/`) y primer administrador. (4) Vista previa del SQL e instalación. El SQL lo
genera `ModeloDatos.php`. `modelo.json` se regenera con
`INGERIAR_DB_NAME=<base> php server/herramientas/generar-modelo.php` cuando cambia
`schema.sql` (la prueba INI-05 comprueba que coinciden).

**Migraciones para bases anteriores** (`server/data/migraciones/`), en este orden:
`2025-02-catalogos-eventos-secciones.sql`, `2025-03-categorias-factura.sql`,
`2025-04-estado-facturas-enum.sql`, `2026-11-galeria.sql`, `2026-11-bajas-accesos.sql`,
`2026-11-roles.sql`, `2026-11-facturas-tablero.sql`, `2026-11-claves-foraneas.sql`,
`2026-11-documentacion.sql`, `2026-11-inventario.sql`, `2026-11-configuracion-ampliada.sql`,
`2026-12-edad-domicilio.sql` (E-24; antes, comprobar que ningún educando está sin fecha de
nacimiento), `2026-12-revision-circulares.sql` (E-22), `2026-12-permisos-educandos.sql` (E-20), `2026-12-ausencia-por-actividad.sql` (E-21),
`2026-12-revision-permisos.sql` (E-32), `2026-12-politica-privacidad.sql` (E-37), `2026-12-educandos-sin-borrar.sql` (E-38), `2026-12-borrar-educandos.sql` (E-86), `2026-12-permisos-monitores.sql` (E-87),
`2026-12-cambio-contrasena.sql` (E-52), `2026-12-avisos.sql` (E-19), `2026-12-avisos-push.sql` (E-53), `2026-12-idioma-usuarios.sql` (E-36), `2026-12-cargo-comite.sql` (E-42), `2026-12-galeria-rondas.sql` (E-41), `2026-12-album-galeria.sql` (E-41), `2026-12-intentos-acceso.sql` (E-94),
`2026-12-comisiones.sql` (E-29; lleva un procedimiento con `DELIMITER`: se ejecuta con el cliente `mysql`, no
pegándola en phpMyAdmin sentencia a sentencia; volver a lanzar `2026-11-roles.sql` después recrearía el cargo
`tesoreria` vacío) y, cuando todo funcione,
`2026-11-roles-retirar-columna.sql`. Los archivos subidos antes de E-16 y E-17 se mueven
con el usuario de Apache (sin `--confirmar` solo informan; se pueden repetir):

```bash
sudo -u www-data php <ruta>/server/data/migraciones/2026-11-fichas-permanentes.php --confirmar
sudo -u www-data php <ruta>/server/data/migraciones/2026-11-carpetas-galeria-facturas.php --confirmar
```

## 18. Copias de seguridad

`server/copias/copia.php` crea `ingeriar-copia-AAAA-MM-DD-HHMMSS.zip` con el volcado de
MySQL (`mysqldump`, con la contraseña en un fichero de opciones temporal 0600) y toda la
carpeta `storage/`. Con `INGERIAR_COPIAS_CLAVE` se cifra (AES-256-CBC por bloques + HMAC
SHA-256, claves con PBKDF2) como `.zip.cifrado`. Guarda las últimas
`INGERIAR_COPIAS_RETENER` (10), no se ejecuta dos veces a la vez y anota cada ejecución
en `registro-copias.log`. Se programa con cron **como el usuario de Apache**:

```bash
sudo crontab -u www-data -e
0 3 * * * INGERIAR_DB_PASSWORD=... INGERIAR_COPIAS_CLAVE=... php /var/www/ingeriar/server/copias/copia.php
```

Configuración → «Copias de seguridad» lista y descarga las copias (cada descarga queda
registrada). Restaurar en una base vacía:
`php server/copias/restaurar.php <copia> --base=ingeriar --confirmar` (se niega a
sobrescribir salvo `--sobrescribir`). La carpeta de copias debe copiarse además fuera del
servidor, siempre cifrada y con la clave guardada aparte.

## 19. Pruebas y datos de ejemplo

**Pruebas automáticas** (`docs/PLAN-PRUEBAS.md` tiene la lista y el resultado):

```bash
INGERIAR_DB_HOST=... INGERIAR_DB_PORT=... INGERIAR_DB_PASSWORD=... \
  php server/pruebas/pruebas.php <url> --confirmar        # 318 pruebas por HTTP

  php server/pruebas/pruebas.php <url> --confirmar        # 324 pruebas por HTTP
php server/pruebas/pruebas-copias.php --base-vacia=<base> --confirmar
INGERIAR_DB_NAME=<base vacía> php server/pruebas/pruebas-instalador.php <url> --confirmar
php server/pruebas/pruebas-credenciales.php             # E-10, sin base de datos
```

Solo contra una **base de pruebas**: crean y borran sus propios datos (usuarios
`@pruebas.ingeriar.test`, eventos «Prueba automática…», DNI `9999999?Z`) y dejan los JSON
del inventario como estaban. Antes de lanzarlas hay que comprobar a qué base se conectan:
sin las variables de entorno se usa `server/data/credenciales.php` si existe en esa carpeta,
y si no hay ninguna de las dos, no se conectan (E-10). El servidor
de pruebas usa el `storage/` de la carpeta desde la que se arranca:
`php -S 127.0.0.1:8099 -t public`.

**Datos de ejemplo** (ficticios, cargados por la API como si fueran personas usando la
aplicación, así los archivos los escribe Apache y van a sus carpetas):

| Script | Qué crea |
|---|---|
| `datos-ejemplo.php <url> <correo-admin> <contraseña> --confirmar` | Todo: 8 monitores (Marta Rodríguez también con «Cuotas», de la comisión de tesorería), 19 familias con 26 educandos en todas las secciones (uno dado de baja hace meses y otro hace 6 años, que aparece en «Datos vencidos»), eventos de la ronda anterior y de la actual con sus secciones y circulares, respuestas de asistencia (algunas pendientes), circulares entregadas, fichas entregadas y revisadas (algunas «a corregir»), fotos en la galería, 20 facturas con tique en los tres estados y el inventario. Si ya están cargados, no hace nada. |
| `reiniciar-ejemplo.php <url> --confirmar` (E-43) | **Borra** todos los datos (usuarios, educandos, eventos, respuestas, documentos, fotos, facturas y registro de accesos; no los roles, permisos ni la configuración) y los archivos subidos de `storage/` (no la biblioteca ni el logo), y carga datos ficticios pensados por casos de uso (abajo). Se lanza como Apache para poder borrar `storage/`: `sudo -u www-data php server/pruebas/reiniciar-ejemplo.php <url> --confirmar`. Si no puede borrar algún archivo, sale sin tocar nada. Usa la base que diga `database.php`. |
| `inventario-ejemplo.php <url> <correo> <contraseña> --confirmar` | 18 ubicaciones, 33 materiales y 5 listas (una plantilla). No duplica. |
| `fotos-ejemplo.php --confirmar` | Fotos para eventos sin fotos y tiques para facturas sin imagen (escribe directamente en `storage/`). |

Las cuentas que crean `datos-ejemplo.php` y `reiniciar-ejemplo.php` por la API nacerían con
la contraseña provisional (E-52): `Cliente::entrar()` (`comun-ejemplo.php`) les quita la
marca en la base de datos al entrar, así se usan sin cambiarla.

Las cuentas de `datos-ejemplo.php` entran con la contraseña `Seeonee-2026`:
`marta.rodriguez@monitores.ingeriar.test` (monitora con «Cuotas»), otros monitores
`<nombre>.<apellido>@monitores.ingeriar.test` y familias
`<nombre>.<apellido>@familias.ingeriar.test` (por ejemplo `ana.garcia@…`, con Hugo en
Colonia y Lola en Manada). Las imágenes y PDF se generan en PHP puro
(`server/pruebas/dibujos.php`). Lo común a los dos scripts (cliente HTTP, archivos de
prueba, DNI…) está en `server/pruebas/comun-ejemplo.php`.

Las cuentas de `reiniciar-ejemplo.php` son `usuarioN@ingeriar.test` con la contraseña
`demo-N` («Usuario N» «Apellido N»; los hijos de la familia N se llaman «Educando K»
«Apellido N»):

| Usuario | Caso de uso |
|---|---|
| 1 | Administrador. |
| 2 | Monitor (con facturas en los tres estados). |
| 3 | Monitor con «Cuotas», de la comisión de tesorería (cambia los estados de las facturas). |
| 4 | Tutor con hijos en Colonia, Manada, Tropa y Posta: un evento sin contestar (Manada), una circular «a corregir» (Tropa), documentación sin entregar (Posta), una ficha «a corregir», fichas sin revisar y un permiso de imagen denegado. |
| 5 | Tutor con una hija de 18 años (Rutas): todo contestado, entregado y revisado. |
| 6 | Tutor con dos hijos dados de baja (uno hace 6 años, en «Datos vencidos»). |
| 7 | Comité con «Merchandising», de la comisión de tesorería (E-42; un hijo que no va a la acampada). |
| 8 | Monitor con facturas, para probar a borrarlo (sus facturas se quedan con «(usuario borrado)»). |
| 9-14 / 15-30 | Monitores y familias de relleno con respuestas al azar. |

Los pendientes del panel dependen del día en que se lance: los eventos de los casos se
crean a 5, 9 y 17 días vista.

## 20. Forma de trabajar y temas pendientes

- Reglas en `CLAUDE.md`. Tareas en `docs/ENCARGOS.md`, una rama `feat/E-XX-nombre` por
  encargo, plan y confirmación antes de cambiar código, entrada en
  `docs/REGISTRO-CAMBIOS.md`, línea en el diario (§21) y estado del encargo al terminar.
  El usuario revisa y fusiona en `main`; el «chat del documento» que redacta la memoria
  solo ve `main`.
- Código y comentarios en español; sin frameworks ni librerías nuevas sin consultarlo.
- **Pendiente**: cambiar la contraseña de MySQL de los servidores que usaron la de
  desarrollo, que está en el historial público (E-10); pruebas manuales MAN-01 a MAN-49; puesta en un servidor
  real (publicar solo `public/`, cron de copias como `www-data`, `INGERIAR_COPIAS_CLAVE`);
  la cabecera de «Cargos y permisos» es estrecha y corta el nombre «Administrador».
- **Encargos pendientes** (2026-12-09), en este orden: E-24 → E-23 → E-20 → E-21 → E-28 → E-22 →
  E-32 → E-26 → E-25 → E-19 (PWA). E-30 (dependencias del servidor) en cuanto se pueda. E-27
  (accesibilidad), E-29 (comisiones) y E-31 (conexión con la aplicación de reuniones), sin fecha.
  E-32 (revisión de quién puede ver, editar, borrar y responder cada cosa) va después de E-22.
  Ver `docs/ENCARGOS.md`. El profesor ha confirmado (2026-12-22) que la PWA (E-19) sirve para los RA1 y RA2.

## 21. Diario de cambios

### 2026-12-29 (E-101: vistas previas de las fichas)
- Miniatura de cada documento en Educandos y en Documentación (`VistaPrevia.php`), menos de la ficha sanitaria. A prueba.

### 2026-12-29 (E-100: reactivar a un educando dado de baja)
- Botón «Reactivar» al editarlo (ruta `reactivar_educando`). La fecha de baja ya no se escribe a mano.

### 2026-12-29 (E-99: revisar desde Documentación)
- En Documentación se revisa igual que en Educandos, cada carpeta dice cuánto hay por revisar, hay una carpeta «Dados de baja» y las
  actividades van por rondas. La ruta `carpetas` devuelve además `por_revisar` y `bajas`.

### 2026-12-29 (E-98: botones del inventario en una fila)
- «Tabla» y «Plano» a la izquierda y las pestañas del inventario a la derecha, en la misma fila.

### 2026-12-29 (E-97: las reuniones, en el calendario de cada uno)
- El `.ics` del calendario lleva las reuniones para quien las ve, y cada reunión por venir tiene «Añadir a mi calendario».

### 2026-12-29 (E-96: exportar el calendario y los educandos)
- El calendario lo exporta cualquiera, también desde la Agenda del móvil, y los educandos, también los monitores. En Inventario y Facturas,
  exportar va a la altura del título.

### 2026-12-29 (E-95: errores claros)
- Los formularios dicen qué dato está repetido o no vale, junto a su campo, y los fallos no previstos salen como «Error del servidor» con un
  código que está también en el registro del servidor (`responderErrorServidor()` en `comun.php`, `errorRespuesta()` en `utilidades.js`).

### 2026-12-28 (E-94: acceso, exportaciones y actas)
- Límite de intentos al entrar (`login_intentos`, `auth/intentos.php`), archivos exportados con nombre y fecha, CSV sin fórmulas, días que
  faltan bien contados y aviso de las actas en revisión.

### 2026-12-28 (E-93: arreglos tras revisar la aplicación)
- Inicio de las familias con todo lo pendiente, registro de accesos con nombres, sin «+ Nuevo» donde no toca, y al borrar un evento
  se borran también los archivos de sus circulares y ausencias.

### 2026-12-28 (E-92: Configuración al día)
- Fuera los ajustes sin uso (datos del grupo, formato del nombre, formatos…) y «Módulos»; el tamaño máximo vale también para
  las circulares y las tablas de Configuración ya no se cortan.

### 2026-12-28 (E-91: ordenar el menú por bloques)
- El editor del menú va por bloques, como el menú, y también ordena los bloques (`orden_grupos_menu`) y Reuniones.

### 2026-12-28 (E-90: Documentación en Secretaría)
- En el menú, Documentación sale en el bloque de la comisión Secretaría (`COMISIONES_MENU_POR_DEFECTO`).

### 2026-12-27 (E-89: sección Documentación)
- La documentación de los educandos en carpetas (sección → educando), para ver y descargar (`nucleo/documentacion.js`,
  `documentos.php?accion=carpetas`, `archivo.php?tipo=zip_fichas`).

### 2026-12-27 (E-88: documentación de un evento en un ZIP)
- El ZIP de la asistencia lleva circular, ficha de inscripción y sanitaria, y la lista de lo que falta; contraseña opcional
  (`ZipDocumentacion`, `nucleo/descarga-documentacion.js`).

### 2026-12-27 (E-87: monitores y bloque «Aplicación»)
- Los monitores corrigen la asistencia (`asistencia_corregir`, permiso `asistencia.corregir`) y ven a tutores y comité en «Usuarios».
- Usuarios y Registro de accesos, en el bloque fijo «Aplicación» del menú (`_aplicacion`).

### 2026-12-27 (E-86: borrado definitivo de un educando)
- El administrador borra a un educando dado de baja sin esperar al plazo (`eliminar_educando`, `nucleo/borrar-educando.js`).

### 2026-12-27 (E-85: alta con ficha en el móvil)
- La misma `IngeriarAltaFicha`, desde Educandos y con cámara. El servidor manda la ficha en imágenes (`alta_leer` con `vista=1`).

### 2026-12-27 (E-84: alta con ficha)
- «Alta con ficha» en Educandos: del PDF de inscripción salen el educando, las cuentas de sus tutores y sus permisos (`AltaConFicha`,
  `nucleo/alta-ficha.js`). Si cambia la plantilla, hay que revisar `ficha_inscripcion.campos.json`.

### 2026-12-27 (E-83: ver la contraseña)
- Ojo en todos los campos de contraseña (`nucleo/ver-contrasena.js`). Un campo nuevo solo tiene que pasar por `verContrasena.poner(campo)`.

### 2026-12-27 (E-82: tema para cada persona)
- Cada persona elige claro, oscuro o como el dispositivo (`usuarios_preferencias.tema`). El de Configuración es para quien no elija.

### 2026-12-27 (E-81: las tareas por revisar, como puntos)
- Cada tarea se revisa en un punto propio (`reuniones_tareas.id_punto_revision`): respuestas, acta, encuestas, archivos y tareas nuevas.
  Lo coloca en su reunión `RepositorioReuniones::colocarPuntosDeTareas()`.

### 2026-12-27 (E-80: rastro de las tareas y pestaña Reunión)
- «Ver el acta» e «Historial» en las tareas, y tareas nuevas que salen de una revisión (`reuniones_tareas.id_anterior`). En el móvil, Reunión
  en la barra inferior para monitores y comité; su galería, en «Más».

### 2026-12-27 (E-79: pantallas al momento y menú minimizable)
- Al volver a una pantalla sale lo último visto y se actualiza si ha cambiado (`utilidades.abrirPantalla`). Se precargan la reunión anterior y
  la siguiente, el calendario, la galería, los puntos y las actas. Botón para dejar el menú solo con iconos.

### 2026-12-27 (E-78: votar al marcar y PDF directos)
- El voto se envía al marcar. «Ver los puntos» y «Ver el acta» abren el PDF en otra pestaña, sin la hoja de E-77.
- `pki-framework` 1.6.5, por un aviso de seguridad (rama `fix/actualizar-pki-framework`).

### 2026-12-27 (E-69: encuestas y archivos en las reuniones)
- Archivos, fotos y enlaces en los puntos, y encuestas durante la reunión, con nombres o anónimas. Cinco tablas nuevas
  (`reuniones_adjuntos` y `reuniones_encuestas*`). Reglas en `docs/REUNIONES.md`, apartado 6 bis. Pruebas ADJ-01 a ADJ-05 y ENC-01 a ENC-05.

### 2026-12-27 (E-71: avisos de reuniones y uso sin conexión)
- Avisos de reunión nueva, reunión próxima, tarea nueva, tarea que vence y acta disponible, también como notificación. No dicen de qué
  trata la tarea ni el punto. Pruebas AVR-01 a AVR-03.
- La próxima reunión se puede leer sin conexión, y lo que se escribe en el acta se guarda en el dispositivo (`borradoresActa.js`) hasta que
  llega al servidor. Detalle en `docs/PWA.md`, apartado 2.2.1.

### 2026-12-27 (E-77: puntos y actas en la aplicación y en PDF)

- «Ver los puntos» y «Ver el acta» abren una hoja con el aspecto del PDF, con su botón para descargarlo.

### 2026-12-27 (E-68: privacidad y conservación de las reuniones)

- Con las rondas vencidas se borra el contenido de sus reuniones; las actas archivadas se quedan hasta que el grupo decida.
- Apartado de reuniones en la política de privacidad y títulos de colores en el PDF del acta.

### 2026-12-27 (E-76: índice en Configuración)

- Las cajas de Configuración, en siete grupos con un índice. En el móvil, primero la lista de grupos.

### 2026-12-27 (E-75: interfaz de Reuniones, sexta ronda)

- «Añadir punto» y «Apartados», en la tarjeta de la reunión con los demás botones. Se cierra el encargo.

### 2026-12-27 (E-75: interfaz de Reuniones, quinta ronda)

- Apartados que salen siempre, en Configuración; los de cada reunión, desde ella (tabla `reuniones_apartados_quitados`, migración
  `2026-12-apartados-quitados.sql`). «Crear reunión» arriba, índice arreglado y apartados más separados.

### 2026-12-27 (E-75: interfaz de Reuniones, cuarta ronda)

- Editar en azul al pasar el ratón y «Añadir tarea» antes que «Mover a la próxima». Fondo en los dos tipos de punto y listas de la
  cabecera separadas en recuadros.

### 2026-12-27 (E-75: interfaz de Reuniones, tercera ronda)

- Cuadros de una línea que crecen al escribir y botones de icono como los de Documentación.

### 2026-12-27 (E-75: interfaz de Reuniones, segunda ronda)

- Color para los puntos pedagógicos (morado) y los que son para todos (azul). Las tareas se dan a los cargos del grupo, por comisiones.

### 2026-12-27 (E-75: interfaz de Reuniones, primera ronda)

- Todos los puntos a la vista con un índice estrecho, y borrar reuniones pasadas (permiso `reuniones.borrar`). Migración
  `2026-12-permiso-borrar-reuniones.sql`. El encargo sigue abierto.

### 2026-12-27 (E-67: actas en PDF y archivos de Puntos y Actas)

- Revisar y archivar el acta, con un PDF completo y otro para el comité (`storage/reuniones/`, librería FPDF). Puntos y Actas por
  rondas y con buscador. Migración `2026-12-reuniones-actas.sql`.

### 2026-12-27 (E-66: tareas de las reuniones)

- Tareas para personas o cargos, su revisión en la reunión que toque y «Mis tareas» en el inicio. Migración
  `2026-12-reuniones-tareas.sql`.

### 2026-12-27 (E-74: moverse entre reuniones)

- Flechas y deslizamiento para pasar de una reunión a otra y de un mes a otro, con tamaños fijos para que nada salte. La asistencia y
  los papeles pasan a ser un selector.

### 2026-12-27 (E-73: calendario y reuniones)
- «Reunión de kraal» al crear un evento; día, hora y lugar habituales en Configuración (`reuniones_dia`, `reuniones_hora`, `reuniones_lugar`); sin el papel «Solo mirar».

### 2026-12-27 (E-72: reuniones en directo)
- Servidor de WebSockets en Python (`server/directo/`): las pantallas se actualizan al momento y varias personas escriben a la vez en el mismo acta. PHP sigue decidiendo los permisos y guardando.

### 2026-12-27 (E-65: reunión en curso y acta)

- Migración `2026-12-reuniones-en-curso.sql`: encargado y versiones en `reuniones`; tachado, movido, acta y copias en
  `reuniones_pasos`; papel y asistencia en `reuniones_asistencia`; tabla nueva `reuniones_respuestas_inicio`.
- Un punto está en espera si no tiene ningún paso sin mover (antes, si no tenía pasos).
- En directo sin WebSockets: `IngeriarDatosReuniones.vigilar()` pregunta por la versión de la reunión y solo recarga si cambia.
  Hay dos versiones, para que lo pedagógico no se note.
- `IngeriarTextoCompartido` guarda el acta sola. Vive en la capa de datos: repintar la pantalla no pierde lo escrito.

### 2026-12-27 (E-64: respuestas y asistencia a las reuniones)

- Tablas `reuniones_respuestas` (una por persona y punto) y `reuniones_asistencia` (migración
  `2026-12-reuniones-respuestas.sql`). Las respuestas son del punto, así que van con él aunque cambie de reunión.
- `filtroPedagogico()` de `RepositorioReuniones` vale para los puntos y para lo que cuelga de ellos.

### 2026-12-27 (E-63: reuniones, apartados y puntos)

- Tablas `reuniones`, `reuniones_apartados`, `reuniones_puntos` y `reuniones_pasos` (migración `2026-12-reuniones.sql` y
  semilla `reuniones.sql`). Un punto sin pasos está en espera; al crear una reunión entran todos los que lo están.
- Lo pedagógico se filtra solo en `RepositorioReuniones::consultarPuntos()`. La prueba REP-08 recorre todas las acciones de
  `ControladorReuniones::ACCIONES` como comité, también las que se añadan.
- `IngeriarDatosEventos` guarda las reuniones aparte de los eventos y las junta solo para pintar el calendario y la agenda.

### 2026-12-27 (E-62: base de Reuniones)

- Cuatro permisos `reuniones.…` (migración `2026-12-permisos-reuniones.sql`), interruptor `reuniones_activas` en
  Configuración, apagado de fábrica, y módulo `server/reuniones/` con entrada en `public/api/reuniones.php`.
- El bloque «Reuniones» del menú lo manda el servidor en `grupos_menu` (código `_reuniones`); el cliente solo crea los
  enlaces si lo recibe. Las tres pantallas están vacías hasta E-63.

### 2026-12-27 (E-62 a E-71: encargos de Reuniones, sin código)

- Lo planeado para Fogata pasa a hacerse dentro de Ingeriar. Diseño en `docs/REUNIONES.md` y encargos en `ENCARGOS.md`. E-31
  (conectar las dos aplicaciones) queda descartado.

### 2026-12-27 (E-61: hacer foto al subir archivos)

- `public/nucleo/foto.js` (`IngeriarFoto`): campo que abre la cámara (`capture`) y reducción de la foto si supera el tamaño
  máximo. Lo usan `facturas.js`, `documentos.js` y `movil/agenda.js`; la galería, no. Solo con pantalla táctil.

### 2026-12-26 (E-60: el álbum, más visible en el acceso)

- En `login.html`, «Ver el álbum de fotos» pasa de enlace a botón debajo de «Entrar» (`.boton-album-acceso`). Sigue
  saliendo solo con el álbum abierto.

### 2026-12-26 (E-59: DNI repetido en educandos)

- `superapi.php` (`crear` y `editar`) comprueba que el DNI no sea de otro educando y responde 400 con un aviso; antes
  fallaba la clave única con un error 500. Prueba EDA-04.

### 2026-12-26 (E-58: crear y editar educandos desde el móvil)

- Educandos en el móvil: «Nuevo educando» en la lista y «Editar» en la ficha (con «Dar de baja»), solo con
  `educandos.gestionar`. Usan `IngeriarFormulario`, como los eventos. El servidor no cambia.

### 2026-12-26 (E-56: Docker y Cloudflare Tunnel)

- `compose.yaml` y `docker/`: contenedores de la aplicación, MySQL, tareas periódicas y túnel, con los datos y las claves
  fuera del código. Scripts para preparar, actualizar, volver atrás y restaurar. Guía en `docs/DESPLIEGUE.md`.

### 2026-12-26 (E-57: inicio del móvil con áreas más separadas)

- Cada área del inicio del móvil va en un panel (`.panel-inicio-movil`) con título, icono y línea; las filas y tarjetas de
  dentro, en gris y sin borde. Saludo centrado y más grande. Mismos datos que antes.

### 2026-12-24 (E-29: nombres de cargos y comisiones sin mbstring)

- `superapi.php` usaba `mb_strlen()` para limitar a 100 caracteres el nombre de un cargo y el de una comisión; sin
  `php-mbstring` (opcional) daba un error 500. Ahora usa `nombreValido()` de `server/api/comun.php` (`iconv_strlen` y
  UTF-8 válido con `preg_match('//u')`). Pruebas DEP-03 (sin funciones `mb_` en el código propio) y CMS-12.

### 2026-12-24 (E-55: la configuración del grupo, fuera del código)

- Lo guardado en Configuración va a `storage/configuracion/config.json` (fuera del repositorio y dentro de las copias);
  `server/data/config.php` queda como valores de fábrica y la aplicación no lo escribe. Lectura y guardado en
  `server/data/configuracion.php` (solo las claves que cambian, con bloqueo, temporal y `rename`). Script
  `server/herramientas/migrar-configuracion.php` para instalaciones anteriores. Pruebas CFG-01 a CFG-07 y CPS-09.

### 2026-12-24 (E-29 parte 2: menú agrupado por comisión)

- Clave `comisiones_menu` en la configuración (por defecto Facturas → Tesorería e Inventario → Intendencia). El menú
  lateral y «Más» en el móvil muestran un bloque por comisión activa, con título, después de las demás entradas. Solo
  pueden tener comisión las entradas que no ve el tutor (lo comprueba el servidor). Editor en «Menú de navegación».
  Pruebas CMN-01 a CMN-04.

### 2026-12-23 (E-29 parte 1: comisiones y cargos de cada comisión)

- Tablas `comisiones` y `comisiones_permisos` y columna `roles.comision`. Cuatro comisiones con veinte cargos
  adicionales; la comisión Tesorería da los tres permisos de facturas y el cargo `tesoreria` desaparece
  (migración `2026-12-comisiones.sql`, repetible). La unión de permisos está una sola vez en
  `SQL_PERMISOS_USUARIOS`. Ruta nueva `comisiones` (POST, `roles.gestionar`). Configuración → «Cargos y permisos»
  en tres partes (comisiones, cargos adicionales, tabla con columnas solo para lo que hace falta). Formulario de
  usuario agrupado por comisión; cabecera con el cargo básico y sus comisiones. Pruebas CMS-01 a CMS-11 e INI-09;
  `migracion-sql.php` ejecuta en las pruebas una migración con `DELIMITER`.

### 2026-12-22 (E-50: pendientes del tutor a todo el ancho)

- `.fila-pendiente-tutor` con columnas `44px 1fr 2fr` y botones de educando con `flex:1 1 200px`: ocupan el hueco
  libre y se alinean entre filas.

### 2026-12-22 (E-50: pendientes del tutor como filas de agenda)

- `renderPendientesTutor` pinta una `.fila-agenda` por evento (día, evento con su plazo y un botón por educando con
  el color de su sección). `diaAgenda()` es común con el calendario del trimestre. Icono `reloj`. El plazo sale en
  rojo si cierra en menos de 48 h.

### 2026-12-22 (E-54: los tutores no exportan)

- Permiso `informes.exportar` (administrador, monitor y comité; migración `2026-12-permiso-exportar.sql`). Sin él,
  `IngeriarExportacion.crearControles()` devuelve un fragmento vacío y el dashboard, el calendario, la asistencia de
  un evento y las tablas no añaden los controles de exportar.

### 2026-12-22 (E-50: botón «Datos», botones de icono y rebote de las ventanas)

- Botones de la celda de acciones alineados en vertical, «Datos» y «Editar» del mismo tamaño y
  el texto de «Datos» en el mismo peso que los demás botones.
- Botones de un icono (`.boton-icono`) redondos, de 36 px y con fondo gris, como los mini del
  inventario; su color va en `--tinta` y se invierte con el ratón.
- Ventanas sin rebote (`overscroll-behavior:none`) y fondo rojo liso detrás del título.

### 2026-12-22 (E-50: ajustes tras la revisión)

- Secciones del formulario de eventos con su color, filas por sección teñidas otra vez, «Datos»
  de la misma altura que «Editar», botones con borde que invierten sus colores con el ratón y
  barra de desplazamiento fina en las ventanas.

### 2026-12-22 (E-50 parte 3: animaciones)

- Animaciones cortas con CSS: al pulsar, ventanas y menú, pantallas del móvil, vista del
  escritorio, tarjetas en cascada, barras y gráfica, y esqueletos mientras cargan. Con «reducir
  movimiento» y al imprimir no hay ninguna.

### 2026-12-22 (E-50 parte 2: pantallas)

- Tablas con filas blancas, franja y pastilla de sección; ventanas con título rojo y pañoleta;
  «Cancelar» blanco con borde; calendario, facturas, dashboard del tutor y móvil con el estilo
  «Ahora + Scout»; iconos SVG en lugar de los caracteres que quedaban.

### 2026-12-22 (E-50 parte 1: base visual)

- Estilo «Ahora + Scout»: letra Nunito Sans propia, iconos SVG (`nucleo/iconos.js`) en el menú, las
  pestañas del móvil y los botones de flecha y cierre, menú lateral con insignias, tarjetas del
  inicio con franja de color, botones en pastilla, campos de 2 px y pañoleta en franjas rectas en
  la cabecera y en las ventanas.

### 2026-12-22 (E-27 revisión vista por vista)

- Revisión de las 72 vistas, en claro y en oscuro, en escritorio y en móvil. Textos legibles en modo
  oscuro con las variables `--color-texto-*`, colores de evento con contraste, bordes de campo a
  3:1, foco azul en campos y facturas, cabeceras ordenables con el teclado, mano en casillas y
  casillas de 24 px con el dedo (permisos de los cargos: toda la celda). Enlaces del álbum y de la
  política uno al lado del otro en la pantalla de acceso.

### 2026-12-22 (E-41 parte 2: álbum con contraseña)

- Álbum de fotos desde la pantalla de acceso con una contraseña que pone el administrador en Configuración (hash en
  `galeria_album`): aviso con casilla obligatoria, 5 intentos cada 15 minutos por IP, solo ver y descargar, y la
  visita queda fuera al cambiar la contraseña o cerrar el álbum. Política de privacidad actualizada (falta
  publicarla). Migración `2026-12-album-galeria.sql`; pruebas ALB-01 a ALB-15.

### 2026-12-22 (E-41 parte 1: galería por rondas)

- La galería se ordena por ronda: en cada una, un tipo de evento con todas sus fotos en franjas por evento (y «Sin
  evento concreto») y una carpeta «Drive» con subcarpetas. Formulario de subida por ronda › tipo › evento, varias fotos
  o una carpeta entera en tandas de 20, mover fotos y gestionar carpetas. Todo el que tiene `galeria.ver` ve toda la
  galería y, al borrar un evento, sus fotos se quedan. Migración `2026-12-galeria-rondas.sql`; pruebas GAL-12 a GAL-20.

### 2026-12-22 (E-49 escala de diseño)

- Escala común en `:root` (letra, espacios, radios, sombras, alturas, colores que faltaban y duraciones) y unos 830
  valores de `estilo.css` sustituidos por ella, en la web y en el móvil. `--texto-suave-movil` pasa a ser
  `--color-texto-suave`. No cambia nada visible: estilo calculado y capturas de 66 vistas iguales antes y después.

### 2026-12-22 (E-42 cargo básico «comité»)

- Cuarto cargo básico, `comite`, con los permisos del tutor. Un tutor ya no puede tener cargos adicionales
  (`validarRolesUsuario` → 400; el formulario los desactiva al marcar «Tutor»). La migración
  `2026-12-cargo-comite.sql` pasa a comité a los tutores con algún cargo adicional. En los datos vencidos se ofrece
  borrar al comité sin cargos adicionales, como a un tutor. Pruebas COM-01 a COM-05.

### 2026-12-22 (E-52 corrección: autorrelleno de la contraseña)

- Al salir de Configuración pedía confirmar cambios sin guardar aunque no se hubiera tocado nada: el navegador rellena
  «Contraseña actual» con la guardada y eso lanza `input` y `change`. Ese campo lleva ahora `data-sin-cambios`; el aviso
  sale solo si se escribe la contraseña nueva.

### 2026-12-22 (E-36 parte 2: valenciano, inglés y selector)

- `va.json` y `en.json` completos (menos el instalador), con el glosario scout aprobado. Cada usuario elige su idioma en
  Configuración → «Idioma» (tabla `usuarios_preferencias`, migración `2026-12-idioma-usuarios.sql`) y el administrador el
  del grupo. Los errores del servidor, los avisos push y la pantalla de acceso salen en ese idioma; la política de
  privacidad, en el del grupo. Quitar un idioma es borrar su fichero. Pruebas IDI-04 a IDI-08 y PSH-07.

### 2026-12-22 (E-53 avisos push)

- Los avisos llegan al móvil con la aplicación cerrada. El dispositivo se suscribe al activar las notificaciones
  (`suscripciones_push`) y un cron cada 15 minutos (`server/push/enviar-avisos.php`) manda los avisos nuevos de
  `Avisos.php`, una sola vez cada uno (`avisos_enviados`, migración `2026-12-avisos-push.sql`). Primera librería del
  proyecto, con Composer y decidida por el usuario: `minishlink/web-push`. Solo servicios de push conocidos (SSRF).
  Pruebas PSH-01 a PSH-06.

### 2026-12-22 (E-19 reintento de la cola)

- Las respuestas de asistencia pendientes también se reintentan al volver a la aplicación (`visibilitychange`), para
  cuando lo que falló fue el servidor y no la red del móvil (visto al probarlo en el teléfono por USB).

### 2026-12-22 (E-19 aplicación instalable)

- Ingeriar se instala en el móvil (manifiesto e icono de la pañoleta generados por PHP) y se abre sin conexión con los
  datos guardados (`sw.js`). Las respuestas de asistencia sin conexión esperan en IndexedDB. Vibración, compartir la
  lista de material y mapa del lugar. Siete tipos de aviso calculados en el servidor (`Avisos.php`), con su pantalla,
  notificaciones del dispositivo y elección en «Mis preferencias» (tabla `usuarios_avisos`, migración
  `2026-12-avisos.sql`). Documento de evaluación en `docs/PWA.md`. Pruebas AVI-01 a AVI-08.

### 2026-12-22 (E-30 dependencias del servidor)

- `docs/DEPENDENCIAS.md`, sacado del código: qué instalar en Ubuntu, Apache, permisos, credenciales, cron y una lista
  de comprobación. `Dependencias.php` lo comprueba desde PHP: el instalador avisa de todo lo que falte (antes solo de
  `php-zip`) y no deja instalar sin lo obligatorio; `comprobar-servidor.php` hace la comprobación desde la terminal.
  Pruebas INI-08, DEP-01 y DEP-02.

### 2026-12-22 (E-52 cambio de contraseña)

- La contraseña que pone el administrador es provisional: al entrar hay que cambiarla
  (`contrasena.html`). Cada usuario cambia la suya en Configuración → «Mis preferencias», que
  ahora ven todos; al cambiarla se cierran sus demás sesiones y queda en el registro de accesos.
  Tabla nueva `usuarios_contrasena` (migración `2026-12-cambio-contrasena.sql`). Pruebas CTR-01 a CTR-12.

### 2026-12-22 (E-10 credenciales fuera del código)

- La contraseña de MySQL ya no está en el código: se lee del entorno, de `SetEnv` o de
  `server/data/credenciales.php` (local, fuera del repositorio) con `variableEntorno()`, común a
  la aplicación, las copias y el instalador. Pruebas CRE-01 a CRE-06.

### 2026-12-22 (E-51 marcas de recogida y Atrás en el móvil)

- Las listas de material se marcan entre todos (lo cogido y lo comprado, con quién), en la web y
  en el móvil, y se siguen pudiendo imprimir. En el móvil, Atrás con una ventana abierta solo la
  cierra.

### 2026-12-22 (E-51 inventario en el móvil)

- Capa de datos del inventario (`public/nucleo/datos/inventario.js`), usada por el escritorio y por las
  pantallas móviles nuevas (`public/movil/inventario.js`). En el móvil, las ubicaciones se recorren por
  niveles, con buscador, ficha del material y listas de material agrupadas por ubicación.

### 2026-12-22 (E-48 bajas plegadas y agenda en mes)

- En el móvil, los educandos de baja van en un desplegable al final y la Agenda empieza en «Mes». La lista pasa a
  llamarse «Próximos». Se añaden los encargos E-49 (escala de diseño común) y E-50 (mejora visual y animaciones).

### 2026-12-22 (E-48 mejoras tras la prueba en el móvil)

- Inicio con los datos del dashboard (`public/movil/inicio.js`). La vista de mes muestra todos los
  eventos hasta que se marca un día. Educandos lleva los colores de sección y se ordena por edad.
  La cuenta va arriba a la derecha, y en «Más» solo están las vistas del cargo.

### 2026-12-22 (E-48 interfaz móvil en capas)

- Capa de datos del cliente (`public/nucleo/datos/`) usada por el escritorio y por una
  interfaz móvil propia (`public/movil/`): pestañas, Atrás del teléfono, Agenda, Responder,
  Asistencia, Educandos con ficha y Galería con visor; arranca sola a 700 px o menos.

### 2026-12-22 (E-25 móvil)

- Etiqueta `viewport`, zonas de pulsación de 40 px en pantallas táctiles y vistas adaptadas
  a 360 px; en el móvil el calendario muestra franjas y los eventos del día en el panel.

### 2026-12-22 (E-47 menú de tres rayas y gráficas al imprimir)

- Configuración, la política de privacidad y Salir van en el menú del botón de tres rayas.
- Al imprimir, el anillo mide `--grafica-impresa` (45 mm, en `@media print` de `estilo.css`),
  con la leyenda al lado, y las cajas del dashboard no se parten entre páginas.

### 2026-12-21 (E-46 calendario por trimestre)

- El calendario se exporta también por trimestre del curso (sep-dic, ene-mar, abr-jun y
  verano): un mes por página al imprimir y todos sus eventos en CSV, JSON y `.ics`.

### 2026-12-21 (E-45 menú del usuario)

- «Política de privacidad» y «Salir» pasan a un menú que se abre con el nombre del usuario
  en la cabecera.

### 2026-12-21 (E-35 vista previa antes de exportar)

- «Exportar» abre una ventana con la vista previa de cada formato; se descarga o imprime
  solo al confirmar, y exactamente lo que se ha visto. Las listas de material siguen directas.
- En el HTML exportado del dashboard los bloques salen enteros, sin desplazamiento propio.

### 2026-12-21 (E-38 baja y borrado de educandos)

- Los educandos solo se dan de baja; el borrado definitivo es el de Configuración, pasado el
  plazo. Las fichas sin educando se borran con su ronda. Se retira `educandos.borrar`.

### 2026-12-21 (E-37 política de privacidad)

- Política de privacidad por versiones: se publica desde Configuración y hay que aceptarla
  para usar la aplicación. El registro de accesos se conserva un año.

### 2026-12-17 (E-26 ajuste de exportación)

- El calendario se exporta (HTML e imprimir) como calendario; las tablas iguales de un
  documento exportado o impreso tienen los mismos anchos de columna.

### 2026-12-17 (E-44 descartado)

- Se probó una vista de tabla en el editor de listas y el usuario prefirió dejar solo el
  plano: se deshizo con `git revert`.

### 2026-12-17 (E-26 exportación del calendario, las facturas y el inventario)

- Calendario, facturas e inventario se exportan en Imprimir/PDF, HTML, CSV y JSON (el
  calendario, también en `.ics`); imprimir ya no abre una pestaña intermedia. E-44 propuesto.

### 2026-12-17 (E-43 datos de ejemplo por casos de uso)

- `server/pruebas/reiniciar-ejemplo.php`: vacía la base de datos y `storage/` y carga datos
  ficticios con «Usuario N» y los casos de uso en los primeros usuarios (§19). Lo común con
  `datos-ejemplo.php` pasa a `comun-ejemplo.php`.

### 2026-12-17 (E-32 ajuste de facturas)

- Nadie edita ni borra una factura revisada o pagada (tampoco tesorería ni administración); a las de un usuario borrado
  no se les cambia el responsable (400; en el formulario, desplegable desactivado). Pruebas PRM-10 y PRM-11.
- Propuesto E-42: cargo básico «comité».

### 2026-12-17 (E-32 paso 3, cambios de permisos)

- Tutor unificado (`educandos.ver_propios` para ver lo de sus educandos), el monitor ya no entrega fichas ni ausencias
  por las familias, calendario del tutor filtrado por sus secciones, lista de usuarios del monitor sin contacto (el
  contacto de las familias pasa a «▸ Datos» de educandos), facturas que sobreviven al borrar a su responsable y
  tesorería con `facturas.gestionar_todas`. Migración `2026-12-revision-permisos.sql`; pruebas PRM-01 a PRM-09.

### 2026-12-17 (E-32 paso 1, revisión de permisos)

- Nueva `docs/PERMISOS.md`: quién puede ver, crear, editar, borrar, entregar y revisar cada cosa, sacado del código,
  con las observaciones para decidir qué cambiar. Sin cambios de código.

### 2026-12-17 (E-40 campos obligatorios)

- Los campos obligatorios llevan asterisco (CSS con `:has(:required)`, a partir del `required` que ya llega de la base de
  datos) y los formularios con alguno, el aviso «Los campos marcados con * son obligatorios» (`utilidades.avisoObligatorios`).

### 2026-12-17 (E-28 autorización de ausencia rellenada)

- La autorización de ausencia también se descarga rellena (`autorizacion_ausencia.campos.json`). Los mayores de edad
  usan la circular de menores con su propia cuenta, sin reglas especiales. La fecha de la firma es la del día de la
  descarga (en la ausencia, desplegables de día, mes y año).

### 2026-12-16 (E-28 circulares prerrellenadas)

- La circular de participación se descarga rellena con los datos del evento, del educando y de su tutor (campos
  editables, casilla madre/padre/tutor legal). PHP puro: actualización incremental del PDF y aspecto de cada campo.
  Correspondencia en `server/data/plantillas/participacion.campos.json`.

### 2026-12-16 (E-39 borrar en el formulario, día seleccionado y asistencias de los próximos eventos)

- Borrar (eventos, usuarios y demás tablas) y «Dar de baja» (educandos activos) pasan al pie del formulario de edición;
  salen de las filas y del panel del calendario. Vuelve el día seleccionado en el calendario (deshace E-27) y el
  dashboard muestra la asistencia de los cinco próximos eventos con flechas.

### 2026-12-16 (E-36 parte 1: textos en `es.json`)

- Todos los textos visibles pasan a `public/idiomas/es.json` (cliente, mensajes del servidor e instalador). Se leen
  con `idioma.texto()` en el cliente y `texto()` en PHP, con variables y plurales; fechas e importes con `Intl`.
  Norma nueva en `CLAUDE.md`: ningún texto visible en el código.

### 2026-12-10 (E-21 autorización de ausencia por actividad)

- Catálogo en dos grupos: fichas permanentes (`inscripcion`) y por actividad (`actividad`:
  circular de participación y autorización de ausencia). Tabla `ausencias_evento`; entrega
  desde la ventana del tutor o por un monitor, columna «Ausencia» en la vista de asistencia.
- Ajustes: la vista del monitor pierde la columna «Acciones» (los iconos van en la celda de
  cada documento y no se exportan) y la ventana del tutor usa la misma celda e iconos, con
  la subida desactivada fuera de plazo. Se quita del todo `autorizacion_campamento`.

### 2026-12-10 (E-20 permisos de los educandos)

- Tabla `educandos_permisos` y clase `PermisoEducando`. Al marcar como correcto un documento que
  recoge permisos, un panel pide Sí o No en cada uno; la tabla de educandos muestra ✓, ✗ o —.
- Botón de revisión común (`crearBotonRevision`) para las fichas y las circulares de E-22.

### 2026-12-10 (E-15 quitar el filtro de ubicación)

- «Todo el material» se desactiva en gris cuando ya se ve todo y toma el color de acción con
  un filtro. Pulsar otra vez la ubicación seleccionada también quita el filtro.

### 2026-12-10 (E-15 el inventario se abre en Tabla)

- El inventario se abre en la vista Tabla y el botón «Tabla» va antes que «Plano». La vista
  inicial se cambia en `this.vistaInventario` del constructor de `inventario.js`.

### 2026-12-10 (E-15 árbol de ubicaciones con líneas)

- En la vista Tabla del inventario, el árbol de ubicaciones dibuja líneas de ruta de
  carpetas (├ └ │) desde el segundo nivel. Solo CSS, con `::before`.
### 2026-12-09 (E-27 educandos de cada usuario)

- La fila desplegable «▸ Datos» de los usuarios muestra, debajo del DNI y el domicilio, los
  educandos relacionados y la relación (los de baja, marcados). Solo con `usuarios.gestionar`.

### 2026-12-09 (E-22 botón de ZIP siempre visible)

- El botón de ZIP se ve siempre con `documentos.ver_todos`; desactivado y con el motivo si
  el evento no lleva circular o nadie la ha entregado.

### 2026-12-09 (E-22 ZIP de todas las secciones)

- Un solo botón de ZIP en la cabecera de la vista de asistencia que sigue a la gráfica:
  todas las circulares (carpeta por sección) o las de la sección abierta.

### 2026-12-09 (carga más rápida y dashboard sin parpadeo)

- La sección de cada educando se calcula sin consultas por fila (caché por petición en
  `tablaExiste` y `seccionEducando`): educandos y asistencia pasan de ~0,3 s a ~0,02 s con
  100 educandos. El dashboard se recarga sin «Cargando…» y sin perder el scroll.

### 2026-12-09 (E-22 cabecera de la vista de asistencia)

- La vista de asistencia usa `.cabecera-tabla` como las demás vistas: volver y título a la
  izquierda, exportación a la derecha y la misma separación con el contenido.

### 2026-12-09 (E-22 datos del evento como en la ventana del tutor)

- La vista de asistencia usa el mismo bloque de datos del evento que la ventana del tutor
  (`crearInformacionEvento` en el calendario) y el plazo en su aviso amarillo.

### 2026-12-09 (E-22 parte 2: revisión de circulares y ZIP)

- La circular de un evento se revisa (correcta / a corregir); la vista de asistencia muestra
  el estado con iconos para abrir, descargar y revisar, y descarga un ZIP por sección
  (`php-zip`). El tutor ve las correcciones en su dashboard. Migración
  `2026-12-revision-circulares.sql`.

### 2026-12-09 (E-27 estilos de impresión)

- `@media print` rehecho: solo el contenido, negro sobre blanco, tablas con cabecera
  repetida y filas sin partir, gráficas pequeñas.

### 2026-12-09 (E-22 tabla común, una sección y listas)

- `IngeriarTablaComun` (orden, buscador y filtro) para las tablas generales y la vista de
  asistencia; un evento de una sola sección abre su detalle; listas del detalle con un
  resumen de estados y solo los que tienen a alguien.

### 2026-12-09 (E-22 vista de asistencia al pulsar el evento)

- Sin botón «Asistencia»: pulsar un evento abre su vista de asistencia (monitores y
  administración).

### 2026-12-09 (E-22 parte 1: vista de asistencia de un evento)

- E-22 se divide en dos partes. Parte 1: botón «Asistencia» en los eventos del calendario
  que abre una vista con el plazo, la gráfica del dashboard y la tabla por educando,
  filtrable por sección y exportable. Pruebas ASI-01 a ASI-05.

### 2026-12-09 (E-27 listas del dashboard en dos columnas)

- En el detalle de la gráfica de asistencia y documentación, los nombres de cada estado
  van en dos columnas.

### 2026-12-09 (E-34 ajuste de colores)

- Pañoleta por defecto: #d32f2f y #bbdefb; la muestra de Apariencia es una cabecera en
  miniatura.

### 2026-12-09 (E-34 colores de la pañoleta)

- Borde inferior de la cabecera con los colores de la pañoleta en franjas diagonales;
  se configuran en Apariencia (1 a 8 colores). Pruebas PAN-01 a PAN-03.

### 2026-12-09 (corrección: título y × de las ventanas)

- La cabecera de las ventanas es un `div`: como `header` heredaba los estilos de la barra
  superior y tapaba el título y la ×.

### 2026-12-09 (E-27 cabecera fija en todas las ventanas)

- `utilidades.crearCabeceraModal()`: todas las ventanas tienen título (y pestañas) fijos
  arriba; solo se desplaza el contenido.

### 2026-12-09 (E-27 documentación y pendientes)

- Ventana de documentación con título y pestañas fijos; solo se desplaza el panel.
- Los pendientes del tutor en el dashboard abren la ventana de asistencia del evento.

### 2026-12-09 (corrección: responsables apilados en facturas)

- Los responsables de una columna de facturas se apilan arriba y no se mueven al abrirlos.

### 2026-12-09 (E-33 columnas de facturas)

- Columnas de facturas con fondo de su color; responsables plegados y en orden alfabético.

### 2026-12-09 (corrección: columna «relacionados» en educandos)

- La tabla de educandos ya no muestra la columna «relacionados»; solo van en «▸ Datos».

### 2026-12-09 (E-33 desplegables por ronda y por responsable)

- Un desplegable por ronda anterior en las facturas; cada responsable de una columna se
  pliega y muestra su número de facturas.

### 2026-12-09 (E-27 sin título en educandos activos)

- Fuera el `caption` «Educandos activos»; el nombre de cada tabla va en `aria-label` y lo
  usa la exportación.

### 2026-12-09 (E-33 facturas por ronda)

- El tablero de facturas muestra solo la ronda actual; las anteriores, en un desplegable.
  Las facturas se borran con las rondas vencidas (cualquier estado, con sus imágenes).
  Pruebas FAC-14 y RON-06.

### 2026-12-09 (E-27 botón de las facturas pagadas)

- «Descargar imagen» ya no se estira junto al aviso de factura pagada.

### 2026-12-09 (E-27 fila desplegable de educandos)

- «Ver documentación» pasa a ser un botón pequeño con icono; los educandos tienen «▸ Datos»
  con sus usuarios relacionados y la relación (solo monitores y administración). Prueba DOM-07.

### 2026-12-09 (E-27 tablas de educandos)

- «Educandos dados de baja» se ve igual que «Educandos activos» (abierto, unido a su
  tabla) y sigue plegándose.

### 2026-12-09 (E-27 ajuste de botones y calendario)

- «Configuración» y «Salir» crecen y cambian de color al pasar el ratón; los días del
  calendario ya no se pulsan: sin hover (parpadeaba al pasar a sus eventos), sin puntero
  y sin quedar remarcados al hacer clic.

### 2026-12-09 (E-27 accesibilidad gráfica, base común)

- Colores con significado y contraste AA, botones que crecen y se oscurecen al pasar el
  ratón, foco visible con teclado, puntero solo en lo pulsable, hover en los eventos del
  calendario y título de «Educandos activos» unido a su tabla.

### 2026-12-09 (E-23 eventos multidía en el calendario)

- La vista de mes dibuja cada evento de varios días como una barra continua por semana, con
  carril constante y esquinas rectas donde continúa. Eventos de ejemplo en `demo.sql`.

### 2026-12-09 (E-24 edad y domicilio)

- Edad junto a la fecha de nacimiento; DNI, domicilio y provincia opcionales en usuarios, en
  una fila desplegable; relación con cada educando en filas de desplegables; provincia en
  eventos; `naz` obligatoria. Migración `2026-12-edad-domicilio.sql`.

### 2026-12-09 (decisiones sobre los encargos)

- Solo documentación: decisiones del usuario anotadas en E-20 a E-28 (en E-24, datos nuevos de
  usuario opcionales), encargos nuevos E-29 a E-32, redacción de E-16 corregida (sección del
  propio educando) y orden actualizado.

### 2026-12-09 (sincronización de encargos)

- Solo documentación: E-20 a E-28 añadidos a `docs/ENCARGOS.md` con el orden nuevo, anotaciones
  sobre E-13 a E-16 y E-19 (la PWA pasa a pendiente, después de E-25).

### 2026-12-09 (revisión general de pruebas)

- Las tres baterías automáticas superadas contra una base de pruebas: 131/131 generales,
  7/7 del instalador y 8/8 de copias. Sintaxis de PHP y JS correcta, sin errores 500.
  Documentación de `docs/` puesta al día.

### 2026-11-23 (educandos activos y de baja por separado)

- Educandos: dos tablas, activos (sin la columna de fecha de baja) y dados de baja, esta
  plegable con `<details>` y plegada al entrar. Lo plegado no se exporta. El buscador
  filtra por nombre de columna y sirve para las dos.

### 2026-11-18 (E-19 PWA propuesto y notas de RA)

- Encargo E-19 (PWA) propuesto sin iniciar; notas de qué RA cubre el proyecto en
  `docs/ENCARGOS.md`.

### 2026-11-18 (miniaturas con un grupo de workers)

- Grupo fijo de Web Workers reutilizables, miniaturas solo de lo que está a la vista y
  liberación de memoria al cambiar de vista; las circulares usan la misma cola.

### 2026-11-18 (orden del menú)

- Menú lateral ordenado por una lista configurable (Configuración → «Menú de
  navegación»), con el orden por defecto en `ORDEN_MENU_PREDETERMINADO`.

### 2026-11-18 (detalle de sección en el anillo del sábado)

- Sin efecto al pasar el ratón por las tarjetas de gráficas; pulsar una sección del anillo
  del sábado muestra su detalle con los nombres de cada tramo.

### 2026-11-18 (E-18 configuración ampliada)

- Un Guardar por apartado, seguridad de cuentas, colores de secciones y tipos de evento,
  horario y plazo de respuesta por tipo (y por evento), acceso al instalador y arreglos
  visuales de Configuración. Migración `2026-11-configuracion-ampliada.sql`.

### 2026-11-18 (pendientes del tutor por evento)

- Dashboard del tutor: los pendientes se agrupan en una tarjeta por evento con una ficha
  por hijo dentro.

### 2026-11-18 (ventana de documentación del educando)

- Pestañas de fichas y circulares, resumen, iconos alineados en lugar de cinco botones
  por ficha; la ventana modal ya permite bajar hasta el final (margen en `vh`).

### 2026-11-18 (documentación técnica y datos de ejemplo)

- `noteas.md` reescrito como documentación técnica completa (arquitectura, Apache,
  seguridad, permisos, base de datos, almacenamiento, API, clases, módulos del cliente,
  funcionalidades, estilos, instalación, copias y pruebas). El diario se conserva.
- `server/pruebas/datos-ejemplo.php`: datos ficticios completos cargados por la API;
  `dibujos.php` con las imágenes y un generador de PDF sencillo.

### 2026-11-18 (E-17 carpetas de galería y facturas)

- Galería en `<ronda>/<id>-<evento>/` y facturas en `<ronda>/` dentro de `storage/`;
  se mueven al cambiar la fecha o el nombre. `server/data/almacenamiento.php`, migración
  `2026-11-carpetas-galeria-facturas.php`. Pruebas GAL-10, GAL-11 y FAC-13.

### 2026-11-18 (alineación en Configuración)

- Documentos base: cada fila con las mismas cinco columnas (el nombre ocupa el espacio
  libre). Casillas de los formularios a la izquierda y controles alineados abajo.
  «Activo» y «Quitar» de las listas, en las dos últimas columnas.
- Criterio general: en las listas de filas con controles, todas las filas usan la misma
  rejilla, para que los botones y campos queden a la misma altura y en la misma columna.

### 2026-11-18 (E-16 rondas vencidas y fichas permanentes)

- Fichas de inscripción en `permanente/<educando>/`; circulares en la ronda del evento.
- Configuración → «Rondas vencidas»: borra la carpeta de la ronda y sus asistencias.
- Migración `2026-11-fichas-permanentes.php`. Pruebas RON-01 a RON-05.

### 2026-11-18 (columna de acciones)

- Tablas: la celda de acciones vuelve a ser una celda (`td.acciones`), mide lo justo y
  queda pegada a la derecha.

### 2026-11-18 (botones del plano)

- Plano: «+ Ubicación» y «+ Material» juntos a la derecha de la barra (`.botones-plano`).

### 2026-11-18 (cajas anchas en el plano)

- Plano: las ubicaciones con varias sububicaciones se ensanchan, primero a toda la fila y
  después (a petición del usuario) tantas columnas como sububicaciones tienen.

### 2026-11-18 (inventario de ejemplo)

- `server/pruebas/inventario-ejemplo.php`: ubicaciones, materiales y listas ficticias por la API.

### 2026-11-18 (listas con reparto automático)

- Listas: se indica cuánto se necesita y la aplicación reparte entre ubicaciones (primero
  las elegidas arrastrando, después donde más hay) y calcula «Hay que comprar». INV-15.

### 2026-11-17 (E-15 inventario visual)

- Inventario como plano de cajas con fichas: mover material y ubicaciones arrastrando,
  `mover_material` en el servidor, listas con el mismo plano. Pruebas INV-11 a INV-14.

### 2026-11-17 (facturas por responsable)

- Tablero de facturas: para quien ve todas, cada columna se separa por responsable.

### 2026-11-17 (facturas de tesorería)

- Dashboard: bloque «Facturas» con las pendientes de revisar y de pagar para quien
  tiene `facturas.cambiar_estado`.

### 2026-11-17 (calendario del trimestre)

- El mini calendario del dashboard solo muestra los eventos del trimestre natural en curso.

### 2026-11-17 (pendientes del tutor)

- Tutor: sin cumpleaños; «Pendientes de este mes» (fichas con el color de la sección,
  confirmar asistencia o falta documentación) y «Calendario» en bloques separados.

### 2026-11-17 (anillo doble del sábado)

- Las asistencias del sábado pasan de cinco gráficas a un único anillo doble
  (secciones por dentro, tramos por fuera) con una tabla de cifras al lado.

### 2026-11-17 (gráficas del dashboard)

- Se quitan las demás gráficas del dashboard; las del sábado van en dos columnas para
  que se vean más grandes.

### 2026-11-17 (asistencias del sábado)

- Asistencias del próximo sábado en una gráfica de anillo por sección, con los tonos
  del color de cada sección (asiste con circular → no asiste).

### 2026-11-17 (resumen del dashboard)

- «Próximas actividades»: próximo sábado, próxima acampada, próximo evento de otro
  tipo y cumpleaños de domingo a sábado (el tutor, solo los de sus educandos).

### 2026-11-17 (indicadores)

- Se quitan del dashboard los indicadores (`article.indicador`) y las consultas que
  solo servían para ellos. El resto del dashboard no cambia.

### 2026-11-17 (dashboard revertido)

- Se probó una revisión del dashboard y se deshizo a petición del usuario: el
  dashboard vuelve a ser el anterior. Se mantiene el número de versión en los scripts
  y estilos de las páginas para que el navegador no mezcle archivos de la caché.

### 2026-11-17 (E-11)

- E-11: instalador interactivo en cuatro pasos con modelo JSON (sustituye a
  `modeloDeDatos.txt`), claves foráneas reales, datos iniciales, vista previa del SQL,
  subida validada de `schema.sql` y token de instalación opcional. Comprobado que el
  asistente deja el mismo esquema que `schema.sql`.

### 2026-11-17 (E-12)

- E-12: copia de seguridad completa (base de datos y storage) en zip con cifrado
  AES-256 opcional, retención, bloqueo y registro; restauración probada en una base
  vacía; descarga desde Configuración. 111 + 8 pruebas superadas.

### 2026-11-17 (E-04)

- E-04: inventario en JSON con árbol de ubicaciones, listas de material (qué coger,
  de dónde y qué comprar), plantillas con versiones y documento para imprimir.
  Bloqueo de fichero probado con escrituras simultáneas. 107 pruebas superadas.

### 2026-11-17 (E-02)

- E-02: capa de dominio con mapeo objeto-relacional hecho a mano (`Modelo`,
  `Educando`, `Evento`, `Factura`, `Usuario`); las API la usan y se eliminan las
  funciones repetidas. 97 pruebas automáticas superadas.

### 2026-11-17 (E-14)

- E-14: documentación de inscripción. Catálogo de documentos base con plantillas que
  sube el administrador, entrega por el tutor desde la ficha del educando y revisión
  por un monitor. Se quitaron de `biblioteca/` dos PDF de pruebas antiguos.

### 2026-11-17 (E-05)

- E-05: facturas en tablero (pendiente, revisada, pagada) con miniaturas, imagen
  obligatoria, facturas pagadas bloqueadas y registro de quién cambia el estado.
  Migración de claves foráneas para bases antiguas y script de fotos de ejemplo.

### 2026-11-17 (E-13)

- E-13: roles y permisos con tablas (cargo básico único y cargos adicionales), función
  `tienePermiso`, pantalla de cargos en configuración, facturas propias para el monitor
  y migración en dos pasos. 69 pruebas automáticas superadas.

### 2026-11-17 (E-10 revertido)

- Se restauró la contraseña de desarrollo por defecto en `database.php` para seguir
  accediendo a la instalación local sin configurar Apache. E-10 vuelve a pendiente.

### 2026-11-17 (E-06)

- E-06: bajas de educandos con plazo de conservación configurable, borrado de datos
  vencidos desde configuración y registro de accesos a documentación sensible.

### 2026-11-16 (E-07)

- E-07: plan de pruebas en `docs/PLAN-PRUEBAS.md` (37 pruebas automáticas superadas
  y 20 manuales) y script `server/pruebas/pruebas.php` para repetirlas.

### 2026-11-16 (E-03)

- E-03: galería de fotos por ronda y tipo de evento, con permisos por rol y por
  sección, subida validada, miniaturas con el Web Worker y visor. Nuevo `.gitignore`
  para no subir archivos de usuarios al repositorio.

### 2026-11-16 (E-09)

- E-09: el instalador queda bloqueado cuando la aplicación está en uso (solo
  administrador). Se corrigió el instalador para que respete las claves primarias
  del modelo y una línea partida de `modeloDeDatos.txt`; ya instala el modelo completo.

### 2026-11-16 (E-08)

- E-08: `salida.php` exige sesión de administrador, excluye las contraseñas y se
  descarga desde configuración; se eliminó `entrada.php`, que estaba vacío.

### 2026-11-16 (E-10)

- E-10: se quitó la contraseña de MySQL por defecto de `database.php`; ahora solo
  se lee de la variable de entorno. Revisado el repositorio sin otras credenciales.

### 2026-11-16

- E-01: contraseñas con `password_hash`/`password_verify`, migración automática
  de sha256 al entrar, reglas de contraseña, hash oculto al cliente, primer
  administrador opcional en el instalador y `demo.sql` con hashes bcrypt.

### 2026-11-09

- Se amplió la configuración con identidad del grupo, logo subido, colores,
  modo oscuro, información de contacto, nombres de roles, archivos y listas.
- Se eliminó la configuración específica del calendario y se mejoró el contraste
  del modo oscuro.
- Se añadió la selección opcional de sección para los eventos y se filtraron las
  asistencias según la sección calculada de cada educando.
- Se sustituyó la selección única por casillas para convocar una o varias
  secciones, con la opción de convocar a todas.
- Se añadieron colores diferentes para los eventos del calendario según su tipo.
- Se cambió la tabla de facturas para mostrar el nombre del responsable en vez
  de su identificador.
- Se creó un dashboard con indicadores y gráficas específicas para administrador,
  scouter y tutor.
- Se limitó el ancho de una gráfica cuando es la única visible.
- Se agrupó el usuario y el botón de configuración en la cabecera de administrador.
- Se corrigió el selector de tipo de evento al editar un evento.
- Se limpió código no utilizado de las gráficas y se reutilizaron consultas del
  dashboard.
- Se añadió el botón de documentación de educandos para los usuarios autorizados.
- Se creó `storage/facturas/` y se añadió la subida validada de imágenes de facturas.
- Se unificaron las superficies y controles de las vistas mediante las clases
  `.vista` y `.vista-superficie`.
- Se corrigieron los márgenes de modales y del visor de circulares.
- Se reorganizó `estilo.css` con títulos por sección y estilos comunes para
  formularios y selectores.
- Se actualizó esta documentación con la arquitectura, los flujos, los permisos,
  las decisiones técnicas y las migraciones.
