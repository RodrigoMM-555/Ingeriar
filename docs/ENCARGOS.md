# Encargos de desarrollo

Estados: `pendiente`, `en curso`, `hecho` (rama sin fusionar), `fusionado`.

Orden de ejecución (actualizado el 2026-12-14): E-24 → E-23 → E-20 → E-21 → E-36 (parte 1) → E-39 → E-28 → E-22 → E-32 → E-37 → E-38 →
E-35 → E-26 → E-25 → E-19 → E-53 → E-36 (parte 2). E-36 (idiomas) se parte en dos: la base cuanto antes, para que los encargos siguientes
ya nazcan con sus textos en los ficheros de idioma, y las traducciones al final, cuando los textos no cambien (decisión
del usuario). E-35 va antes que E-26 (decisión del usuario). E-37 (privacidad) va
después de E-32, que deja la tabla de quién ve cada dato (decisión del usuario). E-24 va primero porque
aporta los datos (DNI, provincia, domicilio, relación) que necesita E-28; E-25 antes que E-19 porque la PWA se apoya en
la adaptación a móvil. E-30 se hace en cuanto se pueda, porque no depende de nadie. E-32 (revisión de permisos) va
después de E-22: no es urgente, pero tampoco de prioridad baja (decisión del usuario). E-27 y E-31 son de prioridad
baja y sin fecha; de E-29 se empieza la parte 1 el 2026-12-23 (decisión del usuario). E-10 se hizo el 2026-12-22 (con fichero local de credenciales); después va E-52 (contraseñas de los usuarios).
E-53 (avisos push) va justo después de E-19, que deja calculados los avisos (decisión del usuario, 2026-12-22).

Orden anterior (2026-11-17, ya completado salvo E-10): E-10 → E-13 → E-05 → E-02 → E-04 → E-12 → E-11. E-13 iba antes que
E-05 porque las facturas dependen de los permisos nuevos; E-11 al final porque el instalador debía construirse sobre el
esquema ya estable.
Requisitos: RF-01 usuarios y roles · RF-02 educandos · RF-03 eventos y asistencia · RF-04 documentación y galería ·
RF-05 justificantes de gasto · RF-06 inventario · RF-07 dashboard, exportación y configuración ·
RNF-01 disponibilidad · RNF-02 compatibilidad · RNF-03 seguridad y datos · RNF-04 copias · RNF-05 mantenimiento ·
RNF-06 usabilidad y accesibilidad · RNF-07 rendimiento.

## E-01 · Contraseñas con password_hash
- Requisitos: RNF-03. Apartados de la memoria afectados: 2.6, 3.1, 4.4, 5.2.
- Hoy `server/api/login.php` compara con `sha256` sin sal. Pasar a `password_hash` y `password_verify`.
- Migración transparente: si el hash guardado es sha256 y coincide, permitir el acceso y reescribirlo con `password_hash`.
- Actualizar `demo.sql`, `schema.sql`, el instalador y cualquier alta de usuario en `superapi.php`.
- Aceptación: login correcto e incorrecto; usuario antiguo entra y queda migrado; ninguna contraseña en claro ni en sha256 tras entrar.
- Estado: fusionado

## E-02 · Capa de clases de dominio (acceso a datos con objetos)
- Requisitos: RF-02, RF-03, RF-05, RNF-05. Resultado de aprendizaje: Acceso a datos RA3 y RA6.
- Crear en `server/` clases PHP (`Educando`, `Evento`, `Factura`, `Usuario`) que mapeen filas de la base de datos a objetos y los serialicen a JSON.
- Mover a esas clases las consultas hoy repartidas en `superapi.php` (sin cambiar el comportamiento visible).
- Aceptación: las pantallas actuales funcionan igual; `superapi.php` reduce su tamaño; cada clase tiene métodos de carga, guardado y borrado.
- Decisión: mapeo hecho a mano, sin librerías ORM (el chat del documento no cambió el encargo). En la memoria se
  compara con Doctrine e Hibernate.
- Estado: fusionado (rama `feat/E-02-clases-dominio`)

## E-03 · Galería de fotografías
- Requisitos: RF-04, RNF-03. Apartados afectados: 3.1, 3.4.
- Subida de imágenes a `storage/galeria/` con validación (tipo real, tamaño, nombre aleatorio), miniaturas con el Web Worker existente, visor y permisos por rol y por sección.
- Las fotografías se sirven solo a través de PHP tras comprobar permisos.
- Aceptación: un tutor solo ve fotos de las secciones de sus educandos; un monitor sube y borra; acceso directo a la ruta de `storage` denegado.
- Decisión del usuario (2026-11-16): cada foto pertenece a un evento, pero la galería se organiza por carpetas
  ronda → tipo de evento (por ejemplo «Ronda 2026-2027 / Sábados», «Reuniones de familias», «Otros»), con una carpeta
  por cada tipo del catálogo `tipos_evento`, de modo que los tipos nuevos aparecen solos.
- Estado: fusionado (rama `feat/E-03-galeria`)

## E-04 · Inventario en JSON y listas de material
- Requisitos: RF-06. Resultado de aprendizaje: Acceso a datos RA1 y RA5.
- Definido con el usuario el 2026-11-17 (amplía el texto original de «plantillas e informe de faltantes»):
  - **Inventario**: árbol libre de ubicaciones (por ejemplo Trastero → Zona A → Estantería 1; Local → Estantería 2) y
    materiales con su cantidad en cada ubicación. Un mismo material puede estar en varias ubicaciones.
  - **Listas de material** (por ejemplo «Acampada de verano»): a la izquierda lo que hay y dónde; a la derecha lo que se lleva.
    Se pasa la cantidad deseada arrastrando o con un botón. La lista **no descuenta del inventario**: sirve para generar un documento.
  - **Reparto y compras**: si se piden 60 bolígrafos y hay 40 (20 en un almacén y 20 en otro), el documento indica de qué
    ubicación coger cada cantidad y que hay que comprar 20. Decisión del usuario: el monitor elige a mano de qué
    ubicación coge cada cantidad (no hay reparto automático). También se pueden apuntar a mano cosas que no están en el inventario.
  - **Documento** para imprimir o guardar en PDF y enviarlo al resto de monitores.
  - **Plantillas**: cualquier lista se guarda como plantilla; de una plantilla se crea una lista nueva, se modifica y se
    puede guardar como otra plantilla (versiones).
- Datos en ficheros JSON en `storage/inventario/`, leídos y escritos solo desde PHP con bloqueo (`flock`), fuera del repositorio.
- Permisos (decisión del usuario): administrador y scouter gestionan el inventario y las listas; el tutor no tiene acceso.
- Aceptación: alta, edición y borrado de ubicaciones y material; una lista calcula de dónde coger cada cosa y qué comprar;
  las plantillas se guardan y se reutilizan; el JSON no queda accesible desde la web.
- Estado: fusionado (rama `feat/E-04-inventario`)

## E-05 · Facturas en tablero (sustituye al E-05 anterior, 2026-11-17)
- Requisitos: RF-05, RF-01, RNF-06. Depende de E-13. Apartados afectados: 2.5, 2.6 (RF-05), 3.1, 3.4, 3.9.
- Cambio de estados (decisión del usuario): tres estados, `pendiente`, `revisada` y `pagada`. Se elimina `rechazada`.
  Migración: las facturas `rechazada` pasan a `pendiente` (avisar de cuántas hay antes de migrar). Actualizar `schema.sql` y el modelo.
- Nueva vista «Facturas» en forma de tablero, similar a la de circulares y a la galería:
  - Tres columnas: Pendientes, Revisadas y Pagadas.
  - Cada factura es una tarjeta con la miniatura de la imagen (reutilizar el Web Worker) y la información relevante:
    concepto, importe, fecha de compra, categoría y, para tesorería, el responsable.
  - Al pulsar una tarjeta se abre el detalle con la imagen grande y todos los campos.
- Monitor (`facturas.subir_propias`): ve solo sus facturas, sube nuevas con un formulario (número, CIF del proveedor, fechas,
  concepto, importe, categoría e imagen) y puede editarlas o borrarlas únicamente mientras están `pendiente`.
- Tesorería y administrador (`facturas.ver_todas` y `facturas.cambiar_estado`): ven las facturas de todos, suben las suyas y
  cambian el estado de cualquiera (botones en la tarjeta; se puede añadir arrastrar entre columnas, pero siempre con botones
  para que se pueda usar con teclado). Nadie más puede cambiar un estado, ni siquiera sobre sus propias facturas.
- Registrar quién cambió el estado y cuándo (`estado_cambiado_por`, `estado_cambiado_en`).
- La comprobación es en el servidor (permisos del E-13), no solo en la interfaz.
- Confirmado por el usuario (2026-11-17): imagen obligatoria al subir; una factura pagada no se puede editar ni borrar
  (tesorería puede devolverla a revisada).
- Adelantado en E-13 (decisión del usuario): el servidor ya aplica que el monitor ve, edita y borra solo sus facturas,
  que el responsable es quien la sube y que solo `facturas.cambiar_estado` cambia estados. Falta el tablero, los estados
  nuevos y `estado_cambiado_por` / `estado_cambiado_en`.
- Aceptación: monitor ve solo las suyas y no puede cambiar estados; tesorería y administrador las ven todas y pueden cambiarlos;
  un monitor que intenta cambiar un estado por la API recibe 403; las miniaturas cargan; pruebas automáticas nuevas.
- Estado: fusionado (rama `feat/E-05-facturas`)

## E-06 · Bajas, conservación y registro de accesos
- Requisitos: RF-02, RF-04, RNF-03.
- Regla (decidida con el usuario el 2026-11-17, sustituye a «se eliminan los archivos»): cuando un educando deja el grupo
  se le pone `fecha_baja`; desaparece de las vistas activas pero sus datos se conservan. Cuando pasa el plazo configurable
  (5 años por defecto) se borran definitivamente sus archivos **y su registro** (con asistencias y vínculos). Los tutores
  que se quedan sin educandos se muestran y el administrador decide si borrar también su cuenta.
- Registrar los accesos a documentación sensible (quién, qué, cuándo) en una tabla que nadie puede modificar.
- Aceptación: un proceso (botón de administración) lista y elimina lo vencido; los accesos quedan en una tabla de registro.
- Estado: fusionado (rama `feat/E-06-conservacion`)

## E-07 · Plan de pruebas
- Requisitos: todos. Apartados afectados: 3.9, 5.1, 5.2, 5.7.
- Lista de pruebas funcionales y de permisos por rol, con resultado (superada o no) y fecha. Un script o una página de comprobación para repetirlas.
- Estado: fusionado (rama `feat/E-07-pruebas`). Ampliado con las pruebas de E-02 a E-06 y de E-11 a E-18: 146 pruebas
  automáticas en tres scripts (131 generales, 7 del instalador y 8 de copias), todas superadas en la revisión
  general del 2026-12-09. Con E-24 (rama sin fusionar) son 155: 140 generales, 7 y 8.
- Mejoras posibles (sin encargo; las decide el usuario): llevar a `pruebas.php` lo que ese día se comprobó solo a mano
  (`logout.php` y las acciones de `superapi.php` que no tienen prueba propia: `dashboard`, `configuracion`,
  `catalogos` de lectura, `roles`, `modulos`, `columnas`…). La interfaz del navegador solo tiene pruebas manuales.

## E-08 · Proteger la exportación completa (`servicios/salida.php`)
- Requisitos: RNF-03, RNF-04, RF-07. Apartados de la memoria afectados: a determinar por el chat del documento (seguridad y copias).
- Hoy `public/servicios/salida.php` devuelve todas las tablas en JSON sin comprobar la sesión: cualquiera que conozca la URL descarga
  educandos, usuarios y hashes de contraseñas. `public/servicios/entrada.php` delega en `server/servicios/entrada.php`, que está vacío.
- Exigir sesión de administrador en el servidor (`exigirRol(['administrador'])`) o, si no se usa, eliminar ambos servicios.
  Si se mantiene, excluir la columna `contraseña` y valorar ofrecerla como copia de seguridad desde la configuración (RNF-04).
- Decidir con el usuario si `entrada.php` (importación) se implementa o se elimina.
- Aceptación: sin sesión o con rol scouter/tutor la URL devuelve 401/403; como administrador funciona y no incluye contraseñas.
- Estado: fusionado (rama `feat/E-08-salida`)

## E-09 · Proteger el instalador
- Requisitos: RNF-03, RNF-05. Apartados de la memoria afectados: a determinar (instalación y seguridad).
- Hoy `public/instalador.html` y `public/api/instalar.php` se pueden ejecutar sin sesión en cualquier momento y crean tablas con el modelo recibido.
  Desde E-01 no permiten crear un administrador si ya hay usuarios, pero siguen abiertos.
- Bloquear el instalador una vez instalada la aplicación. Opciones: marca en `storage/` tras la primera instalación,
  rechazarlo si ya existe la tabla `usuarios` con datos, o exigir sesión de administrador para reinstalar. Elegir con el usuario.
- Aceptación: en una instalación en uso, el instalador responde 403 sin modificar la base de datos; en una instalación nueva funciona.
- Estado: fusionado (rama `feat/E-09-instalador`)

## E-10 · Credenciales fuera del repositorio
- Requisitos: RNF-03, RNF-05.
- `server/data/database.php` usa como valor por defecto una contraseña de MySQL escrita en el código, visible en el repositorio público.
- Quitar el valor por defecto: si falta `INGERIAR_DB_PASSWORD`, mostrar el error de configuración que ya existe.
  Documentar en `noteas.md` que la contraseña de cualquier servidor que la haya usado debe cambiarse (sigue en el historial de git).
- Revisar el resto del repositorio en busca de claves o datos reales.
- Aceptación: ninguna credencial en el código; sin la variable de entorno, la aplicación muestra el mensaje de configuración.
- Revertido (2026-11-17, decisión del usuario): se vuelve a usar la contraseña de desarrollo escrita en `database.php`
  cuando Apache no define `INGERIAR_DB_PASSWORD`, para seguir accediendo a la instalación local. Se retomará más adelante.
  Contradice la regla de `CLAUDE.md` de no subir credenciales; la contraseña ya estaba en el historial público.
- 2026-11-30 (commit `61497e9`): el comentario de `database.php` ya no cita este encargo («Pendiente de volver a
  variables de entorno»). La contraseña de desarrollo sigue en el código, así que el encargo sigue pendiente.
- Retomado (2026-12-22, decisión del usuario): para no perder el acceso a la instalación local sin tocar Apache, además de
  la variable de entorno se lee un fichero local `server/data/credenciales.php` (en `.gitignore`; plantilla
  `credenciales.ejemplo.php`). Orden: entorno, `SetEnv` de Apache, `credenciales.php`. Una sola función,
  `variableEntorno()` en `server/data/variables.php`, para la aplicación, las copias, la restauración, sus pruebas y el
  instalador, que tenían cada uno su copia de la lectura y de la contraseña. El instalador no pide los datos de MySQL, así
  que no escribe `credenciales.php`. Revisado el repositorio: no hay más claves ni datos reales (el único DNI válido es el
  de ejemplo `12345678Z` y el único correo real es el contacto público de la FEV de la política de privacidad).
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-10-credenciales-locales`). La contraseña antigua sigue en el
  historial de git: hay que cambiarla en MySQL en cualquier servidor que la haya usado (el usuario la cambiará al pasar
  a un servidor real; en desarrollo se mantiene).

## E-11 · Instalador interactivo
- Requisitos: RNF-05, RNF-06, RNF-03. Apartados afectados: 3.1, 3.5, 4.4. Depende de que el esquema esté estable
  (después de E-13, E-05 y E-04).
- Sustituir el formato de texto `modeloDeDatos.txt` por un asistente interactivo en `instalador.html`:
  - Paso de base de datos y conexión (nombre de la base; la contraseña sigue viniendo de variable de entorno).
  - Creador de tablas: añadir tablas y columnas, elegir tipo (VARCHAR con longitud, INT, DECIMAL, DATE, DATETIME, BOOLEAN,
    TEXT, ENUM con sus valores), NULL o NOT NULL, valor por defecto, clave primaria, AUTO_INCREMENT y UNIQUE.
  - Claves foráneas: elegir columna, tabla y columna destino, y ON DELETE / ON UPDATE.
  - Datos iniciales (catálogos, roles y permisos) y primer administrador.
  - Vista previa del SQL generado y confirmación antes de ejecutar.
- Modo alternativo: subir un `schema.sql` y construir la base desde él. Validar el archivo: solo sentencias CREATE DATABASE,
  CREATE TABLE, INSERT y ALTER TABLE ... ADD; rechazar DROP, GRANT, LOAD, INTO OUTFILE y similares; límite de tamaño;
  ejecución en transacción cuando sea posible.
- Poder descargar el modelo creado en el asistente (como JSON y como `schema.sql`) y volver a cargarlo.
- Corregir lo detectado en E-09: crear de verdad las claves foráneas, insertar los catálogos iniciales y que
  `facturas.categoria` coincida con `schema.sql`.
- Mantener el bloqueo de E-09 (403 si la aplicación ya está en uso). Valorar un token de instalación en variable de entorno
  para que no baste con llegar a la URL en una instalación nueva.
- Aceptación: instalar solo con el asistente deja un esquema equivalente a `schema.sql` (incluidas las claves foráneas y los
  roles); instalar subiendo `schema.sql` funciona; un archivo con DROP se rechaza; en una instalación en uso responde 403; pruebas nuevas.
- Estado: fusionado (rama `feat/E-11-instalador`)

## E-12 · Copia de seguridad de la base de datos y de storage
- Requisitos: RNF-04, RNF-03. Apartados afectados: 2.6 (RNF-04), 3.5, 3.6, 4.4, 4.5.
- Script de línea de comandos `server/copias/copia.php`, pensado para programarlo con cron en el servidor del grupo:
  - Genera un único archivo .zip con fecha en el nombre que contiene el volcado de la base de datos (mysqldump, lanzado como
    proceso externo) y la carpeta `storage/` (documentos, facturas, galería, configuración, inventario).
  - La contraseña de MySQL no se pasa por la línea de comandos (usar variable de entorno o archivo de opciones).
  - Destino configurable por variable de entorno, fuera de `public/`; archivo con permisos 0600.
  - Cifrado opcional del zip (AES) con clave en variable de entorno; avisar en el registro si no está activado, porque la
    copia contiene datos de menores.
  - Retención configurable (por ejemplo, conservar las últimas N copias), bloqueo para que no se ejecuten dos a la vez y
    registro de cada ejecución (correcta o con error, tamaño y fecha).
- Botón en Configuración (`copia.descargar`): lista las copias existentes y descarga la última; la descarga se anota en `registro_accesos`.
- Script de restauración y procedimiento documentado en `noteas.md`. Probar una restauración completa en una base vacía.
- La copia externa (por ejemplo, a Google Drive) queda como paso manual documentado, no como código de la aplicación.
- `servicios/salida.php` se mantiene como exportación en JSON; la copia de seguridad real es la nueva.
- Aceptación: el script genera el zip con base de datos y archivos; restaurarlo en una base vacía reproduce los datos y los
  archivos; la retención elimina las copias antiguas; el botón solo funciona con permiso; el zip no queda accesible desde la web.
- Nota de implementación: el cifrado AES del propio zip necesita la extensión `php-zip`, que no está instalada; se cifra
  el zip completo con AES-256 (openssl) y HMAC. Ver el registro de cambios.
- Estado: fusionado (rama `feat/E-12-copias`)

## E-13 · Roles y permisos (RBAC)
- Requisitos: RF-01, RNF-03, RNF-05. Apartados de la memoria afectados: 2.5, 2.6 (RF-01), 3.1, 3.4, 3.9.
- Hoy `usuarios.rol` es un `ENUM('administrador','scouter','tutor')` y los permisos están escritos en el código de cada ruta.
- Modelo nuevo (decisión del usuario): usuarios ← usuarios_roles → roles ← roles_permisos → permisos. Un usuario puede tener
  varios roles (por ejemplo monitor y tesorería) y se pueden añadir roles y permisos sin tocar las rutas.
  - `roles` (codigo PK, nombre, activo, orden).
  - `permisos` (codigo PK, descripcion).
  - `usuarios_roles` (id_usuario, codigo_rol), clave primaria compuesta, claves foráneas con ON DELETE CASCADE.
  - `roles_permisos` (codigo_rol, codigo_permiso), clave primaria compuesta.
- Roles iniciales: administrador (todos los permisos), scouter (nombre visible «Monitor»), tutor y tesoreria.
- Permisos iniciales (revisar contra el código y ajustar): usuarios.gestionar, educandos.gestionar, educandos.ver_propios,
  eventos.gestionar, eventos.ver, asistencia.responder_propios, asistencia.ver_todas, documentos.ver_todos, galeria.ver,
  galeria.subir, facturas.subir_propias, facturas.ver_todas, facturas.cambiar_estado, configuracion.gestionar,
  roles.gestionar, copia.descargar, conservacion.gestionar.
- Una única función `tienePermiso(codigo)` en `server/auth/` que lee los permisos guardados en la sesión (unión de los de
  todos sus roles). Sustituir las comprobaciones de rol por permisos en `superapi.php`, `archivo.php`, `galeria.php`,
  `salida.php`, la conservación y el instalador. Los datos que dependen de «ser tutor de» un educando siguen comprobándose con la relación.
- Migración: crear tablas, insertar roles y permisos, copiar cada `usuarios.rol` a `usuarios_roles` y retirar la columna
  `rol` al final, cuando las pruebas pasen. Los nombres visibles de rol de `config.php` pasan a la tabla `roles`.
- Interfaz: el formulario de usuario permite elegir varios roles. En Configuración, una pantalla para ver y editar los
  permisos de cada rol y crear roles nuevos (solo con `roles.gestionar`). Evitar el bloqueo: no se puede quitar
  `roles.gestionar` al rol administrador ni dejar el sistema sin ningún usuario que lo tenga.
- Dashboard con varios roles: proponer una regla (por ejemplo, combinar los indicadores de todos sus roles) y confirmarla con el usuario.
- Aceptación: un usuario con dos roles obtiene la unión de sus permisos; las 49 pruebas automáticas siguen superadas
  (actualizando las que dependen de rol) y hay pruebas nuevas de varios roles y de no bloqueo; ya no existe `usuarios.rol`.
- Riesgo: toca todas las comprobaciones de permisos. Hacerlo en una rama propia, con las pruebas automáticas como red de seguridad.
- Decisiones del usuario (2026-11-17): administrador, monitor y tutor son cargos básicos excluyentes (exactamente uno por
  usuario); los cargos adicionales (tesorería y futuros) se combinan con cualquiera, también con tutor, y no repiten permisos
  del básico. El monitor gestiona educandos (alta, edición y baja) pero no asistencias; solo el administrador borra educandos.
  El monitor ve solo sus facturas; tesorería ve todas y cambia estados. Permisos recargados en cada petición.
  Dashboard: suma de bloques según permisos.
- Nota (2026-11-23): un educando mayor de edad que quiera gestionar sus documentos tiene una cuenta de tutor vinculada a
  su propia ficha (`usuarios_educandos`). No hay cambios de código. Ver «Anotaciones sobre encargos anteriores».
- Estado: fusionado (rama `feat/E-13-roles-permisos`). La columna `usuarios.rol` se retira con la
  segunda migración, que el usuario ejecuta en su base después de comprobar las pruebas.

## E-14 · Documentación de inscripción
- Requisitos: RF-04, RF-02, RNF-03. Propuesto por Claude Code y definido con el usuario el 2026-11-17.
  Apartados de la memoria afectados: a determinar por el chat del documento (documentación y galería, RF-04).
- Hoy solo existe la circular de participación (fija en el código) que se adjunta a los eventos con circular. Las fichas
  básicas del grupo (ficha sanitaria, hoja de inscripción, exclusión de responsabilidad y autorización para ausentarse)
  no se pueden descargar ni entregar desde la aplicación.
- Catálogo de documentos base con su plantilla en blanco (en `storage/documentos/biblioteca/`). El administrador sube y
  cambia las plantillas desde Configuración, porque cada grupo usa las suyas (este grupo, las de la FEV). La circular de
  participación pasa a ser una entrada más del catálogo.
- El tutor descarga cada plantilla y sube el documento relleno desde la ficha de su educando. Las fichas se entregan una
  vez; se pueden volver a subir para actualizar los datos (vuelven a quedar pendientes de revisión).
- Un monitor revisa cada documento (revisado o a corregir, con observaciones). Decisión provisional del usuario: puede
  cambiar cuando lo consulte con el grupo.
- Se guardan junto a las circulares, en la carpeta del educando en la ronda: `storage/documentos/<ronda>/<sección>/<educando>/`.
  El borrado de datos vencidos (E-06) los elimina con el resto. Cada acceso queda en `registro_accesos`.
- Dashboard: documentos pendientes para el tutor y documentos por revisar para el monitor.
- Aceptación: el tutor descarga las plantillas y sube los documentos de sus educandos (no de otros); el monitor los ve y
  los revisa; el administrador cambia las plantillas; volver a subir deja el documento pendiente; pruebas automáticas nuevas.
- Nota (2026-11-23): `autorizacion_ausencia` sale de las fichas permanentes; pasa a entregarse por evento (E-21).
- Cambio (E-21, 2026-12-10, decisión del usuario): el catálogo queda en dos grupos, fichas permanentes (`inscripcion`) y
  documentos por actividad (`actividad`). La circular de participación pasa a `actividad` y se reconoce por su código
  (`participacion`); el tipo `participacion` desaparece.
- Estado: fusionado (rama `feat/E-14-documentacion`)

## E-15 · Inventario visual con arrastrar y soltar
- Requisitos: RF-06, RNF-06. Pedido por el usuario el 2026-11-17 (amplía E-04).
- La pestaña «Material y ubicaciones» se ve como un plano: cada ubicación es una caja con sus sububicaciones dentro y una
  ficha por material con su cantidad. Se mantiene la tabla anterior como vista alternativa (decisión del usuario).
- Arrastrar una ficha a otra caja mueve la cantidad elegida (por defecto todo; si el destino ya tiene ese material, se
  suma). Arrastrar una caja dentro de otra la convierte en sububicación; al fondo, en ubicación principal.
- Las listas de material usan el mismo plano a la izquierda. A la derecha se indica cuánto se necesita de cada cosa
  (arrastrando una ficha o escribiendo el nombre) y la aplicación reparte sola entre las ubicaciones: primero las
  elegidas arrastrando y después donde más hay. Lo que no se cubre, o lo que no está en el inventario, aparece solo en
  «Hay que comprar». **Cambia la decisión de E-04** («el monitor elige a mano de qué ubicación coge cada cantidad»):
  ahora el reparto es automático y se corrige arrastrando la ficha de la ubicación preferida (decisión del usuario,
  2026-11-18).
- Alternativa sin ratón: botones en cada ficha. Acción nueva en el servidor `mover_material`, dentro del bloqueo del JSON.
- Aceptación: mover material y ubicaciones arrastrando; el servidor rechaza mover más de lo que hay; pruebas automáticas nuevas.
- Nota (2026-11-23): el rediseño del inventario sigue aparcado; en móvil se usan los botones de cada ficha (E-25).
- Ajuste (2026-12-10): en la vista Tabla, el árbol de ubicaciones dibuja líneas de ruta de carpetas (├ └ │) desde el
  segundo nivel (rama `feat/E-15-arbol-con-lineas`, fusionada en `main` el 2026-12-10).
- Ajuste (2026-12-10, decisión del usuario): el inventario se abre en la vista Tabla y el Plano pasa a ser la
  alternativa (cambia lo decidido arriba). Misma rama.
- Ajuste (2026-12-10): «Todo el material» desactivado y en gris sin filtro; pulsar otra vez la ubicación
  seleccionada también quita el filtro (decisión del usuario). Misma rama.
- Estado: fusionado (rama `feat/E-15-inventario-visual`)

## E-16 · Rondas vencidas y fichas permanentes
- Requisitos: RF-04, RF-02, RNF-03. Pedido por el usuario el 2026-11-18. Modifica E-06 y E-14.
- Las fichas de inscripción (E-14) se guardan en una carpeta por educando dentro de `storage/documentos/permanente/`,
  fuera de las rondas. **Cambia E-14**, donde iban en la carpeta del educando en la ronda junto a las circulares.
- Las circulares de actividades siguen en `<ronda>/<sección>/<educando>/`, con la ronda del evento y la sección del
  propio educando, calculada con su fecha de nacimiento a la fecha del evento. Un evento puede convocar a varias
  secciones, pero cada educando tiene una sola. (Redacción corregida el 2026-12-09: decía «la sección del evento»; el
  código de `server/api/archivo.php` siempre lo hizo así.)
- Pasados 5 años (el plazo configurable) desde el final de una ronda, el administrador borra la ronda entera: su
  carpeta y las respuestas de asistencia de sus eventos, de todos los educandos (decisión del usuario: también las
  asistencias). **Amplía E-06**, que solo borraba lo de los educandos dados de baja.
- Se mantiene la fecha de baja (decisión del usuario): el educando, sus fichas permanentes y sus datos se borran 5 años
  después de la baja, como en E-06, para no conservarlos sin límite.
- Script de migración para mover las fichas ya entregadas a la carpeta permanente.
- Aceptación: borrar una ronda vencida elimina su carpeta y sus asistencias y no toca las fichas permanentes ni rondas
  sin vencer; pruebas automáticas nuevas.
- Nota (2026-11-23): `autorizacion_ausencia` sale de las fichas permanentes; pasa a entregarse por evento (E-21).
- Estado: fusionado (rama `feat/E-16-conservacion-rondas`)

## E-17 · Carpetas por ronda para la galería y las facturas
- Requisitos: RF-04, RF-05, RNF-03. Pedido por el usuario el 2026-11-18.
- Hasta ahora todas las fotos estaban sueltas en `storage/galeria/` y todas las facturas en `storage/facturas/`; las
  carpetas de la galería solo existían en la aplicación (calculadas desde la base de datos).
- Decisiones del usuario: galería en `storage/galeria/<ronda>/<id>-<evento>/` (ronda de la fecha del evento); facturas
  en `storage/facturas/<ronda>/` (ronda de la fecha de compra); las fotos **no** se borran con las rondas vencidas.
- Al cambiar la fecha o el nombre de un evento, o la fecha de compra de una factura, el archivo se mueve a su carpeta.
- Script de migración para mover los archivos existentes.
- Aceptación: las subidas nuevas van a su carpeta; editar mueve los archivos; la migración se puede repetir; pruebas nuevas.
- Estado: fusionado (rama `feat/E-17-carpetas-galeria-facturas`)

## E-18 · Configuración ampliada
- Requisitos: RF-03, RF-07, RNF-03, RNF-06. Pedido por el usuario el 2026-11-18.
- Cada apartado de Configuración se guarda por separado con un único botón en el mismo sitio y aviso de cambios sin
  guardar (decisión del usuario).
- Colores editables de secciones y tipos de evento, con los actuales como valor inicial; se aplican en toda la aplicación.
- Por tipo de evento: horario propuesto al crear un evento y plazo de respuesta de las familias (cuántos días antes se
  abre y cuántas horas antes se cierra); cada evento puede cambiar su plazo (decisión del usuario).
- Seguridad de las cuentas: longitud mínima de contraseña y cierre de sesión por inactividad.
- Acceso al instalador desde Configuración y arreglos visuales (tabla de permisos, botones «Añadir»).
- Aceptación: fuera de plazo el servidor rechaza respuestas y circulares; guardar un apartado no cambia los demás;
  pruebas automáticas nuevas.
- Estado: fusionado (rama `feat/E-18-configuracion`)

## E-19 · Aplicación instalable para el móvil (PWA)
- Requisitos: RNF-02 compatibilidad, RNF-06 usabilidad, RNF-01 disponibilidad, RF-03 eventos y asistencia.
  Resultados de aprendizaje: **Programación multimedia y dispositivos móviles, RA1 y RA2**.
- Propuesto por Claude Code y aceptado por el usuario el 2026-11-18. Actualizado el 2026-11-23: el usuario confirma que
  la PWA cuenta como el desarrollo móvil del proyecto. **Se empieza después de E-25** (adaptación a móvil), en la que se apoya.
- Motivo: las familias usan la aplicación sobre todo desde el móvil. Una PWA (aplicación web progresiva) se instala en
  la pantalla de inicio y usa funciones del dispositivo con APIs estándar del navegador, sin frameworks ni librerías.
- Alcance previsto:
  - `manifest.json` (nombre, iconos, colores del grupo, pantalla completa) y *service worker* para instalarla.
  - Funcionamiento sin conexión: el calendario y los pendientes quedan guardados; las respuestas de asistencia hechas sin
    cobertura se guardan en el móvil (IndexedDB) y se envían al recuperar la conexión (el servidor sigue comprobando
    permisos y plazos).
  - Cámara: fotografiar la circular firmada o el tique de una factura desde el propio formulario.
  - Funciones del dispositivo: vibración al confirmar, compartir (Web Share) la lista de material, abrir el lugar del
    evento en el mapa y avisos del sistema cuando se abre un plazo de respuesta.
- RA1 (evaluar tecnologías y capacidades): documento que compare PWA, aplicación nativa e híbrida (ventajas y límites en
  Android e iOS), detección de capacidades del dispositivo (cámara, modo sin conexión, avisos) y pruebas en móviles o
  emuladores. RA2 (desarrollar la aplicación): lo anterior implementado.
- Confirmado (2026-12-22, el usuario lo ha consultado con el profesor): la PWA sirve para los RA1 y RA2.
- Aceptación (cuando se haga): se instala en Android; funciona sin conexión para consultar y responder; la cámara sube
  la circular; pruebas manuales nuevas en `docs/PLAN-PRUEBAS.md`.
- Decisiones del usuario (2026-12-22):
  - Icono: la pañoleta del grupo con sus colores de Configuración, sobre el color corporativo.
  - Avisos: los siete tipos propuestos, por usuario y elegibles en «Mis preferencias»: plazo abierto, plazo que cierra
    mañana, circular que falta de un evento cercano y documento «a corregir» (familias); evento propio que cierra
    respuestas con familias sin contestar (monitores); facturas por revisar (tesorería); factura propia pagada.
  - En E-19 los avisos son locales (en la aplicación y como notificación del dispositivo mientras está abierta o en
    segundo plano). Los avisos push, con la aplicación cerrada, van en un encargo aparte justo después: E-53. El cálculo
    de los avisos se hace en el servidor para que E-53 lo reutilice.
  - Se pueden usar tecnologías fuera del temario si es más fácil, avisando y explicándolo. No ha hecho falta ninguna:
    todo son APIs del navegador (*service worker*, Cache API, IndexedDB, Notification, Web Share, Vibration) y PHP.
- Hecho (2026-12-22):
  - Manifiesto e iconos generados por PHP (`api/pwa.php`, `IconoAplicacion.php`), `public/sw.js`, `nucleo/pwa.js`,
    `nucleo/cola-respuestas.js` y `nucleo/avisos.js`; `server/dominio/Avisos.php` y tabla `usuarios_avisos` (migración
    `2026-12-avisos.sql`). Documento de RA1 en `docs/PWA.md`.
  - Cámara (decisión técnica de Claude Code, avisada al usuario): no se usa el atributo `capture`, que en Android abre
    solo la cámara y no deja elegir un PDF o una foto ya hecha. Los selectores aceptan tipos de imagen, con lo que el
    móvil ofrece «Cámara» dentro del selector. La interfaz móvil ya lo hacía (E-48); se ha añadido al escritorio.
  - El mapa se abre con un enlace de Google Maps (`maps/search/?api=1`), que en el móvil abre la aplicación de mapas.
    Solo se envía la dirección, y solo si se pulsa.
  - La política de privacidad amplía «Cookies» con lo que se guarda en el dispositivo; falta que el administrador
    publique la versión nueva.
  - Pruebas AVI-01 a AVI-08 y MAN-123 a MAN-131.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-19-pwa`). Migración `2026-12-avisos.sql`, ya aplicada en la
  base local. Falta la prueba manual (MAN-123 a MAN-131) en un Android y un iPhone y publicar la versión nueva de la
  política.

## E-20 · Permisos de los educandos
- Requisitos: RF-02, RF-04. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.5 (gestión de educandos), 2.6 (RF-02 «Permisos y autorizaciones» y RF-04).
- Cuatro permisos por educando: grupos de WhatsApp, volver solo a casa, viaje en vehículo privado y uso de imágenes y vídeos.
  Cada uno tiene su circular propia en el catálogo `documentos_base` (`autorizacion_whatsapp`, `autorizacion_volver_solo`,
  `autorizacion_vehiculo`, `autorizacion_imagen_menor` y `autorizacion_imagen_mayor`). Las dos de imagen se mantienen
  (decisión del usuario): se rellena la que se quiera, también un mayor de edad que quiera actualizarla; cualquiera de
  las dos actualiza el mismo permiso.
- La hoja de inscripción (`ficha_inscripcion`) lleva cuatro casillas de sí/no, una por permiso. Después, cada permiso se
  puede cambiar con su circular específica y, aunque no sea lo correcto, a veces se actualiza la hoja de inscripción
  (decisión del usuario).
- Solo primera fase: el scouter lee el documento al revisarlo y anota el permiso a mano. La detección automática de
  casillas (por píxeles o con IA) queda fuera de alcance y se menciona en la memoria como línea futura.
- Tabla nueva `educandos_permisos` (id_educando, codigo_permiso, concedido, codigo_documento, fecha, actualizado_por),
  clave primaria (id_educando, codigo_permiso). `concedido` admite NULL: «sin datos». Claves foráneas con ON DELETE CASCADE.
- Al marcar un documento como «revisado», el monitor indica el valor: en la hoja de inscripción, las cuatro casillas; en una
  circular específica, solo su permiso. Prevalece el valor de la última revisión (propuesta: volver a subir un documento lo
  deja pendiente, pero el permiso anterior se mantiene hasta que se revise el nuevo).
- Interfaz: la tabla de educandos muestra una columna por permiso con ✓ (sí), ✗ (no) o — (sin datos). Se ven con el permiso
  que ya da acceso a esa tabla.
- ~~También añade sus cuatro columnas de permisos a la vista de asistencia de un evento (E-22).~~ Decisión del usuario
  (2026-12-10): los permisos solo se ven en la tabla de educandos; en la vista de asistencia no hacen falta.
- Decisión del usuario (2026-12-10): un documento correcto no quiere decir que el permiso sea un sí (la familia puede
  rellenar bien la circular y decir que no), también en la ficha de inscripción. Al marcarlo como correcto, quien revisa
  indica Sí o No en cada permiso; sin valor previo no hay nada marcado y hay que elegir.
- Aceptación: revisar la hoja de inscripción rellena los cuatro permisos; revisar una circular específica solo cambia el
  suyo; la última revisión prevalece; un educando sin documentos revisados muestra «—»; borrar un educando borra sus
  permisos; pruebas automáticas nuevas.
- Decisión del usuario (2026-12-09): la interfaz de revisión de E-20 se hace reutilizable, porque la usan también la
  autorización de ausencia (E-21) y la circular de participación (E-22). Hecho (2026-12-10): las fichas y las
  circulares de E-22 usan el mismo botón (`IngeriarDocumentos.crearBotonRevision`); E-21 lo reutilizará.
- Estado: fusionado en `main` el 2026-12-10 (rama `feat/E-20-permisos-educandos`). Migración `2026-12-permisos-educandos.sql`.

## E-21 · Autorización de ausencia por actividad
- Requisitos: RF-03, RF-04, RNF-03. Pedido por el usuario el 2026-11-23. **Modifica E-14 y E-16.**
  Apartados de la memoria afectados: 2.5 (gestión documental y eventos), 2.6 (RF-03 y RF-04).
- Hoy `autorizacion_ausencia` («Autorización para ausentarse de actividades») está en el catálogo como ficha permanente que
  el tutor entrega una vez. Es un error de planteamiento: vale para una actividad concreta y se puede rellenar varias veces.
  No es lo mismo que «volver solo a casa», que sí es un permiso permanente (E-20).
- Se retira de las fichas permanentes: se desactiva en el catálogo (`activo = FALSE`) sin borrar los archivos ya subidos.
- Se entrega por evento y educando desde la respuesta de asistencia del tutor, en el calendario. Es opcional y se puede
  entregar en cada evento. La plantilla en blanco la sube el administrador en Configuración, como el resto del catálogo.
- Se guarda junto a la circular de participación, en `<ronda>/<sección>/<educando>/`, con el evento en el nombre del
  archivo. Se borra con la ronda vencida (E-16) y cada acceso queda en `registro_accesos`.
- Tabla nueva `ausencias_evento` (id, id_evento, id_educando, archivo, subido_por, fecha_subida, estado, observaciones,
  revisado_por, revisado_en), con clave única (id_evento, id_educando) y el mismo flujo pendiente / revisado / corregir de
  `documentos_educando`. No se reutiliza esa tabla porque tiene clave única (id_educando, codigo_documento).
- Plazo: el mismo plazo de respuesta del evento (E-18) (propuesta, a confirmar).
- Aparece como columna en la vista de monitores del evento (E-22): la añade este encargo (se pasó aquí desde E-22
  parte 2 el 2026-12-09), con los mismos iconos de ver, descargar y revisar que la circular de participación.
- Aceptación: un tutor entrega la autorización de ausencia de un evento solo para sus educandos; puede entregar una para otro
  evento; el monitor la revisa; ya no aparece entre las fichas permanentes; fuera de plazo el servidor la rechaza;
  pruebas automáticas nuevas.
- Decisiones del usuario (2026-12-09):
  - Plazo: el mismo plazo de respuesta que el evento (E-18). Deja de ser propuesta.
  - Sección: la del propio educando (como en E-16). No existe «la sección de un evento con varias».
  - Hace falta una migración que ponga `activo = FALSE` en `autorizacion_ausencia` en las bases ya instaladas, porque
    `INSERT IGNORE` no cambia filas existentes; también se cambian `schema.sql` y `semillas/documentos-base.sql`.
- Decisiones del usuario (2026-12-10):
  - **Cambia lo anterior:** en lugar de desactivarla (un documento inactivo no deja descargar su plantilla), el catálogo
    tiene un tipo nuevo, `actividad`, con la autorización de ausencia y también la circular de participación. Configuración
    los muestra en dos grupos: «Fichas permanentes» y «Por actividad». La autorización se puede desactivar ahí y entonces
    deja de ofrecerse. Las entregas antiguas como ficha se conservan.
  - El monitor también la entrega, en nombre de la familia y también fuera de plazo.
  - Solo se entrega si el educando asiste. Si la respuesta pasa a «No», se conserva pero no se muestra.
  - No entra en el ZIP de circulares.
  - Sale en la ventana de documentación del educando, pestaña «Documentos de actividades».
- Cambio (2026-12-10, decisión del usuario): sin columna «Acciones» en la vista del monitor; cada documento lleva sus
  iconos en su celda (no se exportan) y la ventana del tutor usa la misma celda e iconos.
- Estado: fusionado en `main` el 2026-12-14 (rama `feat/E-21-ausencia-por-actividad`). Migración `2026-12-ausencia-por-actividad.sql`.

## E-22 · Vista de monitores del evento y ZIP de circulares por sección
- Requisitos: RF-03, RF-04, RNF-03. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.5 (control de
  asistencia y gestión documental), 2.6 (RF-03 y RF-04).
- Vista solo de consulta, para el cargo Monitor (y el administrador). Reutiliza los permisos existentes `asistencia.ver_todas`
  y `documentos.ver_todos`; no hace falta un permiso nuevo.
- Contenido, para un evento: la gráfica de asistencia del dashboard reutilizada y una tabla con un educando por fila:
  sección, asistencia, estado de la circular de participación (pendiente / entregada / revisada), autorización de ausencia
  del evento si existe (E-21) y sus cuatro permisos (E-20). Filtro por sección.
- Se pueden ver todas las circulares del evento y descargar cada una.
- Un botón por sección descarga un ZIP con las circulares de participación de ese evento de los educandos de esa sección.
  Un botón, un ZIP. Sirve para imprimirlas y llevarlas en el pen de cada sección junto a las fichas de inscripción y
  sanitarias, que se suben a mano. Se agrupan los archivos de `<ronda>/<sección>/<educando>/`.
- Nombre del ZIP con evento y sección. Dentro, un archivo por educando con su nombre. Solo se incluyen las circulares
  entregadas y la respuesta indica cuántos educandos no la han entregado (propuesta, a confirmar).
- Cada descarga queda en `registro_accesos` y el servidor comprueba el permiso en cada petición.
- Requiere la extensión `zip` de PHP (`ZipArchive`); el instalador (E-11) debe avisar si falta.
- Aceptación: un monitor ve la vista y descarga el ZIP de su sección con las circulares de ese evento; un tutor no puede
  acceder; el ZIP no incluye educandos de otras secciones ni de otros eventos; la descarga queda registrada; pruebas nuevas.
- Decisiones del usuario (2026-12-09):
  - **Revisión de la circular de participación (amplía E-22):** se revisa como los demás documentos, con estado
    pendiente / correcta / a corregir, observaciones, revisor y fecha. Hoy `educandos_asistencias.archivo_entrega` no
    tiene estado de revisión: hay que añadirlo (columnas nuevas y migración). Se reutiliza la interfaz de revisión de E-20.
  - ZIP: se instala `php-zip` y se usa `ZipArchive`. El instalador (E-11) avisa si falta. Se documenta en E-30.
  - Sección: la del propio educando (como en E-16).
- **División en dos partes (decisión del usuario, 2026-12-09):**
  - **Parte 1 · Vista de asistencia del evento** (se hace ya, no depende de nada): sección propia, como el calendario o
    el inventario, a la que se llega pulsando el evento en el calendario (al principio era un botón «Asistencia» en
    el panel lateral; el usuario prefirió el clic, que deja «Editar» y «Borrar» en el panel). Muestra la fecha límite
    para responder (E-18), la gráfica de asistencia del dashboard para ese evento y una tabla con nombre, apellidos,
    sección, asistencia («Sí», «No», «Sin responder») y, si el evento lleva circular, si se ha entregado («Entregada»,
    «Falta»; «—» si no asiste). No muestra el estado de revisión. Al pulsar una sección en la gráfica se ve su detalle
    y la tabla se filtra a esa sección. Se puede exportar (imprimir, HTML, CSV, JSON) con el filtro aplicado, porque
    es habitual pasársela a los tutores. Permiso `asistencia.ver_todas`.
  - **Parte 2** (hecha, 2026-12-09): ZIP de circulares por sección (`php-zip`), estado de revisión de la circular
    (migración) y ver y descargar cada circular. Las columnas de autorización de ausencia y de permisos pasan a E-21 y
    E-20, que las añadirán a esta vista. Decisiones del usuario: la columna Circular muestra el estado («Falta», «Por
    revisar», «Correcta», «A corregir» o «—») y se exporta; las acciones van en iconos aparte que no se exportan; el
    tutor ve «Circular a corregir» con las observaciones en su dashboard y en la ventana de asistencia.
  - Ajustes de la parte 1 (2026-12-09): se abre al pulsar el evento; tabla con el buscador y el orden de las tablas
    generales (`IngeriarTablaComun`); un evento de una sola sección abre directamente su detalle; listas del detalle
    más claras. Impresión mejorada con estilos de impresión para toda la aplicación (opción 1, rama
    `feat/E-27-estilos-impresion`); la opción 2 (informe propio para imprimir) queda por si hace falta.
- Estado: fusionado (ramas `feat/E-22-vista-asistencia-evento` y `feat/E-22-parte2-revision-zip`, actualizado el 2026-12-16).

## E-23 · Calendario con eventos multidía continuos
- Requisitos: RF-03, RNF-06. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.5 (eventos).
- Cambio solo visual en la vista de mes (no se cambia ni se añade nada más, decisión del usuario).
- Un evento de varios días se dibuja como una barra continua en la fila de la semana, como en Google Calendar. Un evento
  de miércoles a sábado ocupa esos cuatro días sin cortes. Si cruza de semana, se corta al final de la fila y continúa
  en la siguiente.
- Todas las barras del mismo evento van a la misma altura (mismo carril) en cada fila.
- Aceptación: evento de miércoles a sábado en una sola barra; evento de jueves a martes en dos tramos; carril constante;
  eventos de un día sin cambios; comprobación a mano con eventos de ejemplo en `demo.sql`.
- Decisión del usuario (2026-12-09): el tramo que continúa en otra semana u otro mes lleva la esquina recta en ese lado.
- Estado: fusionado en `main` local el 2026-12-09 (rama `feat/E-23-calendario-multidia`)

## E-24 · Edad de los educandos y domicilio de los usuarios
- Requisitos: RF-02, RF-01. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.6 (RF-02 «Edad y fecha de nacimiento»; RF-01).
- Educandos: junto a la fecha de nacimiento, en la misma columna, los años cumplidos entre paréntesis, con letra más pequeña
  y color atenuado: `12/03/2014 (12 años)`. Solo años.
- Usuarios: campos nuevos `direccion`, `codigo_postal` y `municipio`, obligatorios en el formulario de alta y edición. Para rellenar
  las circulares (E-28) hacen falta además `provincia` y `dni` del tutor (propuesta, a confirmar si también son obligatorios).
  En la tabla de usuarios no son columnas: se ven en una fila desplegable por usuario, como en la primera versión.
  Propuesta: en la base de datos admiten NULL para no romper a los usuarios existentes, y se piden al editarlos.
  El código postal se valida con cinco dígitos. Revisar `schema.sql`, `demo.sql` y el instalador (primer administrador).
- Aceptación: la edad se calcula a la fecha actual y cambia el día del cumpleaños; no se puede guardar un usuario sin los tres
  campos; la fila desplegable muestra el domicilio; pruebas automáticas nuevas.
- Decisiones del usuario (2026-12-09):
  - `usuarios.DNI` (en mayúsculas, como en `educandos`) y `usuarios.provincia` admiten NULL y se pueden editar después;
    se piden al editar al usuario.
  - `educandos.DNI` se queda `CHAR(9) NOT NULL UNIQUE`: los educandos tienen DNI.
  - `usuarios.telefono` se queda `NOT NULL UNIQUE`: los educandos mayores de edad tienen su propia cuenta de tutor y su
    propio teléfono; los padres no comparten teléfono.
  - `educandos.naz` pasa a `NOT NULL`. Antes de migrar se avisa de cuántos educandos la tienen vacía (incluidos los de
    `demo.sql`). Así siempre hay edad y sección.
  - Se adelantan a E-24 las migraciones que necesita E-28: `provincia` en `eventos` y `relacion` en
    `usuarios_educandos`.
- Decisiones del usuario sobre el plan (2026-12-09), **cambian el encargo**: los datos obligatorios se mantienen al mínimo.
  - Usuarios: `DNI`, `direccion`, `codigo_postal`, `municipio` y `provincia` son **opcionales** (antes: dirección, código
    postal y municipio obligatorios). Si faltan, la circular de E-28 sale con esos huecos en blanco. El código postal se
    valida (cinco dígitos) solo si se rellena. `usuarios.DNI` es único (admite varios NULL).
  - `relacion` (madre, padre o tutor legal) es opcional y no tiene más valores. Cuando un educando cumple 18 años y quiere
    gestionarse, se crea su cuenta de usuario, se vincula a su ficha y, si él quiere, se quitan los vínculos de sus padres;
    ese vínculo queda sin relación. No es obligatorio que un usuario esté vinculado a algún educando.
  - Educandos: nombre, apellidos, DNI y fecha de nacimiento obligatorios; fecha de baja opcional. La base local
    (2026-12-09) no tiene ningún educando sin fecha de nacimiento.
  - La tabla de usuarios muestra el domicilio y el DNI en una fila desplegable por usuario (diseño nuevo: no hay rastro en
    git de la «primera versión»).
  - Los selectores de relación se unifican con el de eventos (un `select` por valor, como el responsable): en el
    formulario de usuarios, la lista de selección múltiple de educandos pasa a filas con un `select` de educando y otro
    de relación.
  - Aceptación ajustada: un usuario se guarda sin domicilio; un código postal mal escrito se rechaza; la fila desplegable
    muestra los datos; la edad cambia el día del cumpleaños; insertar un educando sin fecha de nacimiento falla.
- Estado: fusionado en `main` local el 2026-12-09 (rama `feat/E-24-edad-domicilio`)

## E-25 · Adaptación a móvil de todas las vistas
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.6 (RNF 1 y 2: la
  adaptación a móviles deja de ser «posterior» y pasa a ser parte del desarrollo).
- Que funcionen en pantallas de móvil todas las vistas: calendario, tabla de educandos, vista de monitores (E-22), documentación,
  asistencia, galería, usuarios y configuración. También facturas e inventario, que son las menos prioritarias (decisión del usuario).
- Las tablas anchas se adaptan (desplazamiento horizontal dentro de la tabla o tarjetas), los formularios y menús se
  pueden usar con el dedo, y la página no se desplaza horizontalmente.
- Inventario: el arrastrar y soltar no funciona bien con el dedo; en móvil se usan los botones de cada ficha de E-15
  (el rediseño completo del inventario sigue aparcado).
- Es previa a E-19: la PWA se apoya en esta adaptación.
- Aceptación: ninguna vista tiene desplazamiento horizontal de página con 360 px de ancho; comprobación en las herramientas de
  desarrollo del navegador con varios tamaños y en un móvil real; los botones se pueden pulsar con el dedo.
- Hecho el 2026-12-22 (plan confirmado por el usuario): etiqueta `viewport` (faltaba en `index.html`, `login.html` y
  `privacidad.html`: el móvil pintaba un escritorio de 980 px encogido); zonas de pulsación de 40 px en pantallas táctiles;
  cabecera en una línea; menú de vistas que se desplaza de lado con un degradado si quedan más; calendario con los eventos
  como franjas de color y el panel del día con botones (y «Asistencia» para quien ve todas las asistencias, porque las
  franjas no se pulsan); tablas con desplazamiento dentro de la tabla (no tarjetas, decisión del usuario); formularios en una
  columna. El escritorio con ratón no cambia.
- Estado: fusionado (rama `feat/E-25-movil`)

## E-26 · Exportación del calendario, las facturas y el inventario
- Requisitos: RF-07, RF-03, RF-05, RF-06. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.5 y 2.6 (la
  exportación todavía no aparece en los requisitos funcionales de la memoria y habría que añadirla).
- Hoy las tablas y el dashboard se exportan con `IngeriarExportacion` (`public/nucleo/exportacion.js`: imprimir, HTML, JSON y CSV),
  con el selector «Exportar como...» y el botón «Exportar». Se reutiliza ese mismo componente y esos formatos.
- Calendario: exporta los eventos del mes que se está viendo. Propuesta: además de los formatos actuales, un archivo `.ics`
  para importarlo en el calendario del móvil o de Google Calendar (a confirmar).
- Facturas: exporta el listado de facturas con sus estados, respetando los permisos (el monitor solo exporta las suyas;
  tesorería, todas), sin las imágenes de los justificantes (propuesta, a confirmar).
- Inventario: exporta las ubicaciones con su material y sus cantidades, y las listas de material con lo que falta por comprar.
- Aceptación: cada vista tiene su selector y su botón con los formatos acordados; lo exportado respeta los permisos de quien exporta;
  el CSV se abre bien en una hoja de cálculo (UTF-8, tildes correctas); pruebas automáticas nuevas para los datos que genera el servidor.
- Decisiones del usuario (2026-12-09): sí al archivo `.ics` del calendario; las facturas se exportan sin las imágenes de
  los justificantes; el CSV lleva BOM para que las hojas de cálculo lean bien las tildes (ya lo lleva: `exportacion.js` antepone
  `\ufeff`; el informe de Claude Code del 2026-12-09 decía lo contrario por error).
- Decisiones del usuario (2026-12-17):
  - Inventario: las listas de material ya tienen su propio documento, así que no se exportan aquí. La pestaña Inventario
    tiene su botón para exportar **lo que se ve** (en la vista de tabla, con el filtro de ubicación y la búsqueda; en el
    plano, todo) en Imprimir/PDF, HTML, CSV y JSON, con una tabla por ubicación y el **total de cada material**.
  - Imprimir (listas de material y las tres vistas nuevas) va directo al diálogo de impresión, **sin la pestaña
    intermedia**, con el mismo formato del documento de las listas. El PDF se saca con «Guardar como PDF» del navegador.
  - Facturas: se exportan todas las que ve el usuario, una sección por ronda con el resumen por estado.
- Pruebas: no hay pruebas automáticas nuevas porque el servidor no genera datos nuevos; los informes se hacen en el
  cliente con los datos que ya da la API, cuyos permisos ya están probados (FAC, PRM). Probado en Chromium; pruebas
  manuales MAN-86 a MAN-89.
- Ajuste del 2026-12-17 (pedido por el usuario, sin encargo nuevo; rama `feat/E-26-ajustes-exportacion`): el calendario
  se exporta en HTML e imprimir como la rejilla del mes, no como tabla; en toda exportación HTML o impresión, las tablas
  con las mismas columnas tienen los mismos anchos.
- Estado: fusionado en `main` el 2026-12-17 (rama `feat/E-26-exportaciones`); ajuste en revisión

## E-27 · Revisión de la accesibilidad gráfica
- Requisitos: RNF-06 usabilidad y accesibilidad. Pedido por el usuario el 2026-11-23. Prioridad baja y trabajo iterativo:
  se hace poco a poco, con muchas pruebas, hasta encontrar un resultado que convenza al usuario. Apartados de la memoria afectados:
  2.6 (la memoria todavía no tiene un requisito no funcional de usabilidad y accesibilidad) y el módulo Desarrollo de interfaces (RA4).
- Colores con significado coherente: rojo para eliminar o acciones peligrosas, azul para información (sustituye al amarillo
  actual), verde para éxito y ámbar solo para avisos. Definir el conjunto en variables CSS (`--color-peligro`, `--color-info`,
  etc.) y usarlo en toda la aplicación, con modo oscuro incluido.
- Contraste suficiente (propuesta: nivel AA de WCAG, 4,5:1 en texto y 3:1 en bordes y controles) y el significado nunca depende
  solo del color (acompañar con texto o icono).
- Puntero: `cursor: pointer` solo en lo que se puede pulsar. Revisar los elementos que lo tienen sin ser pulsables o que
  no lo necesitan.
- Los eventos del calendario se pueden pulsar pero no reaccionan: darles `:hover` y foco visible para que se vea que son
  pulsables. Lo mismo para cualquier otro elemento pulsable que hoy no responda.
- Botones: hoy `.boton:hover` solo mueve el botón 1 px (`translateY`) y le da sombra, lo que desenfoca el texto y no cambia el color.
  Probar alternativas sin movimiento (cambio de fondo y de borde, subrayado, anillo de foco) hasta que el usuario elija. El
  hover de la barra de navegación se mantiene porque gusta.
- Foco visible con teclado (`:focus-visible`) en todos los controles, y tamaños de letra y de zona pulsable adecuados,
  también en móvil (E-25).
- Aceptación: lista de comprobación revisada vista por vista (contraste, hover, foco, puntero y color con significado) y el
  usuario da el visto bueno a la nueva apariencia de los botones. Se puede dar por cerrado por partes.
- Decisión del usuario (2026-12-09): prioridad muy baja; se hace poco a poco, sin fecha.
- Decisiones del usuario para la primera parte (2026-12-09): nivel AA; «Editar» pasa del amarillo al azul de
  información; al pasar el ratón el botón crece un poco (`scale`) y cambia algo de color; la primera parte es la
  base común (variables, botones, foco, puntero y eventos del calendario). Se arregla de paso el título de
  «Educandos activos», que se veía como una caja suelta.
- Parte 1 (base común): hecha el 2026-12-09 (rama `feat/E-27-accesibilidad-base`). Queda la revisión vista por vista
  (contraste de textos de color en modo oscuro, estados, avisos…) y el visto bueno del usuario a los botones.
- Ajuste (2026-12-09, rama `feat/E-27-ajustes-botones`): «Configuración» y «Salir» también crecen al pasar el ratón
  y los días del calendario dejan de ser pulsables (sin hover, sin puntero y sin día remarcado). Después, el
  desplegable de educandos dados de baja toma el aspecto del título de «Educandos activos» (rama
  `feat/E-27-tablas-educandos`). Luego, botón de documentación con icono y fila desplegable «▸ Datos» en
  educandos con los usuarios relacionados (rama `feat/E-27-detalle-educandos`). «Descargar imagen» de las facturas
  pagadas con tamaño normal (rama `feat/E-27-boton-factura`). Se quita el título «Educandos activos» (rama
  `feat/E-27-sin-caption`). Corregida la columna «relacionados» que salía de más en educandos (rama
  `fix/E-27-columna-relacionados`). Cabecera fija en la ventana de documentación y pendientes del dashboard que
  abren la ventana de asistencia (rama `feat/E-27-documentacion-y-pendientes`); la cabecera fija se extiende a todas
  las ventanas con una estructura común (rama `feat/E-27-cabecera-modales`, corregida en `fix/E-27-cabecera-modales`).
  Nombres en dos columnas en el detalle de las gráficas del dashboard (rama `feat/E-27-listas-dashboard`).
  Educandos relacionados y su relación en la fila «▸ Datos» de los usuarios, solo con `usuarios.gestionar`
  (rama `feat/E-27-educandos-de-usuario`).
- Revisión vista por vista (2026-12-22, rama `feat/E-27-revision-vistas`), en tres partes:
  - A: textos legibles en modo oscuro (variables `--color-texto-*`) y colores de evento con 4,5:1.
  - B: bordes de los campos a 3:1, foco azul en campos y facturas, cabeceras ordenables con el teclado y mano en
    casillas.
  - C: con el dedo, casillas de 24 px con su etiqueta de 40 px; en los permisos de los cargos, toda la celda.
  - Antes, a petición del usuario: enlaces del álbum y de la política uno al lado del otro en la pantalla de acceso.
- Estado: fusionado en `main` el 2026-12-22 (revisión vista por vista; queda el visto bueno del usuario a los botones)

## E-28 · Circulares de evento prerrellenadas
- Requisitos: RF-04, RF-03, RNF-03. Pedido por el usuario el 2026-11-23. Apartados de la memoria afectados: 2.6 (RF-04, que ya
  prevé «rellenando previamente los campos de la circular»; se concreta, no se contradice) y 2.5 (gestión documental).
- **Antes de empezar, Claude Code pregunta al usuario cuál es la circular correcta.** El PDF que se usó para estudiar el encargo
  no es el definitivo (el usuario lo confirma el 2026-11-23): la correspondencia de campos de abajo es solo un ejemplo y se rehace
  con la circular buena.
- Las circulares son los PDF de la FEV con campos de formulario rellenables (AcroForm). El archivo de ejemplo
  («Autorización para la participación en actividades», 1 página) tiene 30 campos con nombres genéricos (`Text1` a `Text30`
  y `Button4` a `Button27`), sin XFA y sin cifrar. No se usa una plantilla DOCX con marcadores, como se había propuesto.
- Al descargar la circular de un evento para uno de sus educandos, el servidor devuelve el PDF de la plantilla con los
  campos rellenos pero editables, de modo que el tutor solo corrige lo que haga falta y firma. Sin restricción de firma
  (decisión del usuario): se puede imprimir y firmar a mano o firmar digitalmente, y se sube el archivo como ahora. Que la firma
  digital pase a ser obligatoria queda como línea futura.
- Correspondencia provisional con el PDF de ejemplo (por posición, de arriba abajo):
  - Se rellenan con datos del evento: `Text1` actividad (nombre), `Text15` grupo scout (configuración del grupo), `Text16` y
    `Text17` fecha de inicio y de fin, `Text18` lugar, `Text19` municipio, `Text20` provincia, `Text21` responsable.
  - Con datos del educando: `Text12` nombre y apellidos, `Text13` DNI, `Text14` fecha de nacimiento.
  - Con datos del tutor que descarga: `Text2` nombre y apellidos, `Text3` DNI, `Text7` dirección, `Text10` municipio,
    `Text11` provincia, y `Text28` y `Text29` (nombre y DNI de quien firma). La calidad (`Button4` madre, `Button5` padre,
    `Button6` tutor legal) sale de la relación con el educando.
  - Se dejan en blanco, porque decide el tutor: los consentimientos de datos y declaraciones (`Button22` a `Button27`), `Text8`
    y `Text9` (número y puerta, mientras la dirección sea un solo campo) y la firma. La fecha `Text30` se rellena con el día
    de la descarga (decisión del usuario, 2026-12-17).
- La correspondencia se guarda en un archivo JSON junto a cada plantilla (`<código>.campos.json`: campo del PDF → dato). Si
  el administrador cambia la plantilla por otra con otros nombres de campo, hay que actualizar ese archivo. Un campo que no existe
  se ignora y se anota, sin fallar. Una plantilla sin campos de formulario se descarga tal cual, en blanco.
- Rellenar sin librerías: el PDF de ejemplo es PDF 2.0, sin flujos de objetos ni de referencias cruzadas, así que se puede
  añadir una actualización incremental (nuevos objetos con el valor `/V` de cada campo y `NeedAppearances` activado), con PHP
  puro. Los valores se escriben en UTF-16 para conservar tildes y eñes. Hay que probar el resultado en Chrome, Firefox, Acrobat
  y el visor del móvil; si un visor no muestra los valores, se estudiará generar también el aspecto de cada campo (`/AP`).
- Datos que faltan hoy y se añaden: `dni` y `provincia` en usuarios (E-24); `relacion` en `usuarios_educandos`
  (madre, padre o tutor legal); `provincia` en eventos. Hoy los eventos tienen `municipio` y `comunidad`, pero la memoria
  (2.6, RF-03) habla de «provincia y localidad»: se corrige uno de los dos (propuesta: añadir `provincia`).
- La circular para mayores de edad es otro PDF de la FEV; no se cubre en este encargo.
- Privacidad: el archivo se genera al momento y no se guarda; solo lo descarga el tutor de ese educando (o un monitor con el
  permiso de ver documentos); cada descarga queda en `registro_accesos`.
- Se usa también para la autorización de ausencia por actividad (E-21) cuando el usuario aporte ese PDF de la FEV, con su propio
  archivo de correspondencia.
- Aceptación: el tutor descarga la circular de un evento con los datos del evento, del educando y suyos ya escritos y
  editables; no puede descargarla de educandos ajenos; con datos con tildes se ven bien; la plantilla sin campos se descarga
  en blanco; se abre en los visores probados; pruebas automáticas nuevas sobre los valores generados.
- Decisiones del usuario (2026-12-09): las columnas `provincia` de `eventos` y `relacion` de `usuarios_educandos` se
  crean en E-24. La circular de mayores de edad es otro PDF y queda fuera de este encargo. Hoy el calendario muestra
  `eventos.comunidad` con la etiqueta «Provincia» (`calendario.js:314`); se corrige al añadir `provincia`.
- Decisiones del usuario (2026-12-16): la circular buena es «Autorización participación actividad_Cast.pdf» (la misma del
  estudio; la correspondencia provisional coincide campo a campo). Si descarga un monitor, los datos del tutor son los del
  primer tutor vinculado al educando (opción B). La correspondencia va en `server/data/plantillas/participacion.campos.json`
  y no junto a la plantilla, porque `storage/` no está en el repositorio y las plantillas subidas tienen nombre aleatorio.
- Decisiones del usuario (2026-12-17), **cambian el encargo**:
  - La autorización de ausencia también se descarga rellena (`autorizacion_ausencia.campos.json`), en esta misma rama.
  - No se usa la circular de mayores de edad: en el grupo, los mayores rellenan la de menores autorizándose a sí mismos.
    En la aplicación tienen cuenta de usuario y ficha de educando vinculadas y se autorizan como si fueran sus padres.
    Sin reglas especiales ni relación nueva: usuario y ficha tienen los mismos datos, así que la circular sale bien.
    `usuarios.DNI` sigue siendo opcional.
  - El monitor no necesita descargar la circular rellena de un educando: no se añade botón en su vista.
  - En la autorización de ausencia la actividad va también en «a ausentarse de la actividad». En las dos, la fecha de la
    firma es la del día en que se descarga.
- Estado: fusionado (rama `feat/E-28-circulares-prerrellenadas`)

## E-29 · Comisiones
- Requisitos: RF-01, RF-05, RF-07, RNF-03, RNF-05, RNF-06. Propuesto por el usuario. Se parte en dos (decisión del
  usuario, 2026-12-23).
- Relación con E-31: la futura app de reuniones (Fogata) leerá de aquí las comisiones y los cargos.

### Parte 1 · Comisiones y cargos de cada comisión
- Motivo: los cargos del grupo se reparten en comisiones. Casi ninguno tiene utilidad dentro de Ingeriar, así que no
  dan permisos. La excepción es tesorería: cualquiera con un cargo de esa comisión gestiona las facturas.
- **Cambio sobre lo que decía E-29 (decisión del usuario, 2026-12-23):** las comisiones eran solo una agrupación, sin
  permisos. Ahora una comisión puede dar permisos a todos sus cargos. Tampoco hace falta esperar a saber qué entidad va
  en cada comisión: eso queda para la parte 2.
- Comisiones y cargos. Todos son cargos adicionales (`basico = FALSE`); los códigos son una propuesta, los nombres
  visibles son estos. No se crean ni Jefatura ni Gestión.

  | Comisión | Cargos (código) |
  |---|---|
  | Secretaría (`secretaria`) | Lista de espera (`lista_espera`), Actas (`actas`), RRI (`rri`), Documentación y CUDU (`documentacion_cudu`), Comunicación y Drive (`comunicacion_drive`), Correos (`correos`) |
  | Tesorería (`tesoreria`) | Dinero en el banco (`dinero_banco`), Cuotas (`cuotas`), Dinero en efectivo (`dinero_efectivo`), Subvenciones (`subvenciones`), Merchandising (`merchandising`) |
  | Animación pedagógica (`animacion_pedagogica`) | Creequip (`creequip`), Entorno Seguro (`entorno_seguro`), Actividades pedagógicas (`actividades_pedagogicas`), Participación infantil (`participacion_infantil`), Formación interna (`formacion_interna`), Acción social (`accion_social`), Biblioteca (`biblioteca`) |
  | Intendencia (`intendencia`) | Gestión de material y compras (`material_compras`), Guías verdes (`guias_verdes`) |

- Datos:
  - Tabla `comisiones` (`codigo`, `nombre`, `activo`, `orden`), como los demás catálogos.
  - Columna `comision` en `roles`: opcional, con clave foránea. Un cargo pertenece como mucho a una comisión. Los
    cargos básicos no tienen.
  - Tabla `comisiones_permisos` (`codigo_comision`, `codigo_permiso`), como `roles_permisos`.
  - Tesorería recibe los tres permisos que hoy tiene el cargo `tesoreria`: `facturas.ver_todas`,
    `facturas.cambiar_estado` y `facturas.gestionar_todas`. Las otras tres comisiones no tienen permisos.
- Permisos:
  - Los permisos de una persona son la unión de los de sus cargos activos y los de las comisiones activas de esos cargos.
  - Un cargo de una comisión puede tener además permisos propios. Hoy ninguno los tiene, pero Fogata necesitará uno
    solo para Actas.
  - Hoy la consulta de permisos está repetida en cinco sitios: `server/auth/permisos.php` (`cargarPermisosUsuario`,
    `usuarioTienePermiso` y `usuariosQueGestionanRoles`), `server/dominio/Usuario.php` y `server/api/facturas.php`.
    Todos tienen que contar los permisos de la comisión. Mejor si la unión se escribe una sola vez. No se usa una vista
    de MySQL: el instalador solo admite `CREATE TABLE`, `INSERT` y `ALTER TABLE … ADD` en un `schema.sql` subido.
  - Las rutas siguen preguntando por permisos, nunca por el nombre del cargo o de la comisión.
  - Sigue valiendo lo de E-42: un tutor no puede tener ninguno de estos cargos; monitor y comité, sí.
  - `usuariosQueGestionanRoles` tampoco puede quedar en cero al cambiar los permisos de una comisión, al desactivarla
    o al cambiar un cargo de comisión.
  - `usuario_actual` devuelve también la comisión de cada cargo.
- El cargo Tesorería desaparece:
  - Migración nueva, repetible, en el estilo de las que ya hay: (1) crea las comisiones, la columna y los cargos;
    (2) copia a la comisión Tesorería los permisos que tenga el cargo `tesoreria` en ese momento, por si se cambiaron
    en Configuración; (3) da los cinco cargos de tesorería a quien tenga hoy `tesoreria`, para que nadie pierda el
    acceso a las facturas (después el administrador quita los que no correspondan); (4) borra el cargo `tesoreria`.
  - Una segunda ejecución no puede devolver cargos que el administrador haya quitado.
  - Los demás cargos adicionales que ya existan se quedan sin comisión y con sus permisos.
  - Una factura conserva quién y cuándo cambió su estado.
  - Cambian también `schema.sql`, `semillas/roles-permisos.sql`, `modelo.json`, `demo.sql` y los datos de ejemplo
    (usuarios 3 y 7 y Marta Rodríguez), que pasan a tener un cargo de la comisión.
- Interfaz:
  - Configuración: crear, renombrar, ordenar y desactivar comisiones, y elegir la comisión de cada cargo adicional. No
    se borran, solo se desactivan. Desactivar una comisión no borra sus cargos, pero deja de dar permisos.
  - Tabla de permisos: con veinte cargos más no cabe una columna por cargo. Columnas para los cargos básicos, para las
    comisiones y solo para los cargos adicionales que no tengan comisión o que tengan permisos propios. Ningún permiso
    puede quedar oculto.
  - Formulario de usuario: los cargos adicionales, agrupados por comisión.
  - Cabecera: el cargo básico y sus comisiones, sin repetir («Monitor · Tesorería»). Con varios cargos, la lista
    completa no cabría en el móvil. La tabla de usuarios muestra los cargos.
  - Textos nuevos en los tres idiomas. Revisar los que nombran el cargo Tesorería, como la nota del tutor en el
    formulario y la semilla del instalador.
  - `comisiones` y `comisiones_permisos` no salen como entidades en el menú.
- Fuera de la parte 1: agrupar el menú o las entidades por comisiones (parte 2) y la API para Fogata y sus permisos (E-31).
- Aceptación:
  - Un monitor con solo «Cuotas» ve, edita y cambia de estado todas las facturas, igual que hoy con Tesorería. También
    recibe el aviso de facturas por revisar y ve el bloque del dashboard.
  - Un comité con «Merchandising» gestiona las facturas, pero no puede crear una a su nombre, como hoy.
  - Dar a un monitor un cargo de Secretaría, Animación pedagógica o Intendencia no cambia lo que puede ver ni hacer.
  - Un tutor con cualquiera de estos cargos da 400.
  - Quitar el cargo, o desactivar la comisión Tesorería, quita el acceso en la siguiente petición.
  - Tras la migración, quien tenía `tesoreria` conserva el acceso y el cargo antiguo ya no existe. Ejecutarla dos veces
    deja lo mismo.
  - La migración desde el esquema anterior y una instalación nueva dejan la misma estructura.
  - Pruebas automáticas para cada regla. Las que hoy usan `tesoreria` pasan a un cargo de la comisión, sin perder lo
    que comprueban (ojo con las que vuelven a lanzar la migración de E-42, que crean un tutor con ese cargo).
  - Interfaz comprobada a 360 px y en escritorio, en claro y en oscuro, y con teclado.
- Hecho el 2026-12-23 en la rama `feat/E-29-comisiones`:
  - migración `2026-12-comisiones.sql`;
  - la unión de permisos, escrita una sola vez en `SQL_PERMISOS_USUARIOS` (`server/auth/permisos.php`);
  - ruta `comisiones` (POST, `roles.gestionar`);
  - pruebas CMS-01 a CMS-11 e INI-09; las que usaban `tesoreria` pasan a «Cuotas» y «Merchandising».
- Decisiones (2026-12-23):
  - las comisiones se gestionan con `roles.gestionar`, dentro de «Cargos y permisos»;
  - en la cabecera, un cargo sin comisión, o con la comisión desactivada, sale con su nombre;
  - una comisión desactivada no da permisos ni sale en la cabecera, pero sus cargos se pueden seguir asignando.
- Estado: fusionado en `main` el 2026-12-23 (rama `feat/E-29-comisiones`). Migración `2026-12-comisiones.sql`
  aplicada en la base local.

### Parte 2 · Agrupar por comisiones las entidades y el menú
- Cada entidad (facturas, inventario, etc.) se asigna a una comisión y el menú lateral se agrupa y se ordena por
  comisiones (se apoya en el orden configurable del menú ya existente). Sin permisos nuevos: cada persona sigue
  viendo solo las entradas que le permiten sus cargos.
- Decisiones del usuario (2026-12-24):
  - Facturas va en Tesorería e Inventario en Intendencia. El resto (dashboard, calendario, galería, educandos,
    usuarios y registro de accesos) sin comisión.
  - Las agrupaciones por comisión son solo para entidades que únicamente pueden ver los monitores o comité, no los
    tutores.
- Hecho el 2026-12-24 en la rama `feat/E-29-comisiones-menu`:
  - clave `comisiones_menu` de la configuración (entrada → comisión; sin guardar, Facturas en Tesorería e Inventario
    en Intendencia), editable en Configuración → «Menú de navegación»;
  - el servidor rechaza poner comisión a una entrada que ve el tutor y devuelve a todos `grupos_menu`;
  - el menú lateral y «Más» en el móvil muestran cada comisión como un bloque con título, después de las demás entradas;
  - pruebas CMN-01 a CMN-04.
- Estado: fusionado en `main` el 2026-12-24 (rama `feat/E-29-comisiones-menu`).

### Arreglo · Nombres sin mbstring
- `superapi.php` usaba `mb_strlen()` para el nombre de los cargos y las comisiones; sin `php-mbstring` (opcional)
  guardarlos daba un error 500. Ahora usa `nombreValido()` (`iconv_strlen` y UTF-8 válido). Pruebas DEP-03 y CMS-12.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-29-mbstring`).

## E-30 · Dependencias y requisitos del servidor
- Requisitos: RNF-05, RNF-01, RNF-04. Pedido por el usuario el 2026-12-09. Prioridad media: no depende de otros encargos.
- Crear `docs/DEPENDENCIAS.md` (y enlazarlo desde `noteas.md` §6 y §17) con todo lo que hay que instalar y configurar para
  poner Ingeriar en marcha en un servidor o entorno nuevo, deducido del código real y no de memoria:
  - Versión de PHP y extensiones necesarias (por ejemplo `pdo_mysql`, `mbstring`, `fileinfo`, `zip` para E-22, `openssl`,
    `json` y las que ya usa el código), con la orden de instalación para Ubuntu Server.
  - MySQL (versión y usuario no `root` con sus permisos), `mysqldump`, `poppler-utils` (`pdftoppm` para las vistas previas
    de PDF) y cualquier otra herramienta externa que lance el código.
  - Apache: módulos, publicar solo `public/`, permisos de `storage/` y `copias/`, usuario `www-data`.
  - Cron de copias de seguridad, variables de entorno (`INGERIAR_DB_PASSWORD`, `INGERIAR_COPIAS_CLAVE`, destino de las
    copias, token del instalador si existe) y dónde se definen.
  - Lista de comprobación para el primer arranque: comandos para verificar cada dependencia, orden de instalación y cómo
    pasar las pruebas automáticas.
  - Marca de lo que depende de encargos aún sin hacer (por ejemplo `php-zip` para E-22).
  - `php-zip` (E-22, 2026-12-09): ya lo usa la descarga de circulares por sección (`archivo.php?tipo=zip`); sin él
    responde 501 con un mensaje claro y el instalador muestra un aviso (`extensiones_faltan` en la acción `estado`).
    Instalación: `sudo apt install php-zip` y reiniciar Apache.
- Debe mantenerse al día: cada encargo que añada una dependencia nueva la anota aquí.
- Aceptación: un servidor Ubuntu limpio se puede dejar listo solo con ese documento; las dependencias coinciden con lo que
  el código usa realmente (revisado con `git grep`); el instalador avisa si falta alguna extensión.
- Hecho (2026-12-22):
  - `docs/DEPENDENCIAS.md`. La lista sale de buscar en el código las funciones y clases de cada extensión y los
    programas que se lanzan con `proc_open`. No se usan `mbstring`, `gd` ni `intl`. PHP 8.1 como mínimo, por el tipo
    `never`. MySQL 8.0, por `WITH RECURSIVE` en `demo.sql`.
  - `server/instalacion/Dependencias.php` reúne la lista: extensiones, programas y carpetas en las que se escribe.
  - El instalador la usa:
    - en `estado`, para dar la lista completa (sustituye a `extensiones_faltan`, que solo miraba `php-zip`), y solo a
      quien puede instalar;
    - para no dejar instalar si falta algo obligatorio.
  - `server/herramientas/comprobar-servidor.php` hace la comprobación desde la terminal, como `www-data`.
  - Las pruebas DEP-01 y DEP-02 vigilan que la lista no se quede atrás cuando el código use algo nuevo.
  - Añadido respecto al texto: el instalador y la comprobación también miran los permisos de escritura de `storage/` y
    de `config.php`, que es el fallo más habitual al instalar.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-30-dependencias`). Falta seguir el documento en un Ubuntu limpio.

## E-31 · Conexión con la aplicación de reuniones (API de entrada y salida) — baja prioridad
- Requisitos: RF-07, RNF-03, RNF-05. Pedido por el usuario el 2026-12-09. **Prioridad bajísima, como E-27: puede que no
  llegue a desarrollarse.** No empezar; sirve para dejar constancia y evitar decisiones que lo compliquen.
- Contexto: está planeada una segunda aplicación, aparte, para reuniones, actas, listas de puntos, cargos, asistencias,
  encuestas y otras cosas. No forma parte de Ingeriar.
- Idea: comunicar las dos aplicaciones con una API de salida y otra de entrada, para que
  - Ingeriar muestre en el dashboard y el calendario información de la otra aplicación (por ejemplo, reuniones);
  - la otra aplicación lea de Ingeriar los monitores y otros datos, sin duplicarlos. Ingeriar sería la fuente de usuarios,
    cargos y secciones.
- Puntos a tener en cuenta cuando se diseñe:
  - Hoy `public/servicios/salida.php` solo acepta sesión de administrador (E-08) y `entrada.php` está vacío. Una conexión
    entre aplicaciones necesita otra forma de autenticarse (por ejemplo, una clave de API) sin abrir los datos al público.
  - Compartir solo lo mínimo: nada de datos de menores salvo lo imprescindible, sin contraseñas, y cada acceso queda en
    `registro_accesos` (RNF-03).
  - Relación con E-29 (comisiones y cargos).
  - Con el montaje de E-56, Fogata tendrá su propio nombre en el mismo túnel y su contenedor se unirá a la red
    `ingeriar_tunel`: enviará solo `/api/reuniones/` a `http://ingeriar`. El navegador ve un único origen, sin CORS.
- Aceptación (si algún día se hace): a definir con el usuario.
- Estado: descartado el 2026-12-27. Las reuniones se hacen dentro de Ingeriar (E-62 a E-71), así que no hay dos aplicaciones que
  conectar.

## E-32 · Revisión de quién puede ver, editar, borrar y responder cada cosa
- Requisitos: RF-01, RNF-03. Pedido por el usuario el 2026-12-09. Prioridad media: va después de E-22.
- Motivo: los permisos se definieron en E-13 y se han ido ampliando encargo a encargo, pero nunca se han revisado juntos.
  Ejemplo que plantea el usuario: quién puede borrar a los educandos dados de baja. Hoy borrar un educando exige
  `educandos.borrar` (solo el administrador) y, además, la conservación (E-06, E-16) los borra a los 5 años de la baja.
- Paso 1 (Claude Code, sin cambiar código): sacar del código real, no de memoria, una tabla por entidad (usuarios,
  educandos, educandos dados de baja, eventos, asistencias, documentos y circulares, galería, facturas, inventario,
  configuración, cargos, copias, registro de accesos) y por acción (ver, crear, editar, borrar, responder o entregar,
  revisar), con el permiso que exige cada una y qué cargos lo tienen hoy. Incluir las reglas que no son permisos
  (por ejemplo, «solo sus educandos» o «solo facturas pendientes»).
- Paso 2 (usuario): marcar qué hay que cambiar.
- Paso 3 (Claude Code): aplicar los cambios en el servidor (`roles_permisos`, comprobaciones de `superapi.php` y
  demás puntos de entrada) con su migración, y ajustar la interfaz.
- Aceptación: la tabla queda en `docs/` y coincide con el código; cada cambio decidido tiene su prueba automática
  (incluido un 403 para quien ya no puede hacer algo).
- Paso 1 hecho el 2026-12-17 (rama `feat/E-32-revision-permisos`): tabla en `docs/PERMISOS.md`, con 12 observaciones
  para que el usuario decida en el paso 2.
- Paso 2 (decisiones del usuario, 2026-12-17; detalle en `docs/PERMISOS.md`): se unifica la comprobación del tutor
  (`educandos.ver_propios` para ver lo de sus educandos); el monitor no entrega nada en nombre de las familias (ni fichas
  ni autorizaciones de ausencia; cambia lo decidido en E-14 y E-21); el calendario del tutor solo trae los eventos de
  las secciones de sus educandos; la lista de usuarios del monitor solo trae a los posibles responsables y sin contacto,
  y el email y el teléfono de las familias pasan a «▸ Datos» de educandos; al borrar un usuario sus facturas se
  conservan con su nombre; tesorería ve, edita y cambia el estado de todas las facturas. El borrado de educandos
  desde la tabla se deja para E-38. El resto se queda como está.
- Paso 3 hecho el 2026-12-17 en la misma rama, con la migración `2026-12-revision-permisos.sql` y las pruebas PRM-01 a
  PRM-09 (AUS-07 cambia: el monitor ya no la entrega fuera de plazo).
- Ajuste (2026-12-17, misma rama): nadie edita ni borra una factura revisada o pagada (tampoco tesorería) y a las de un
  usuario borrado no se les cambia el responsable. Pruebas PRM-10 y PRM-11.
- Estado: fusionado en `main` el 2026-12-17 (rama `feat/E-32-revision-permisos`). Migración `2026-12-revision-permisos.sql`.

## E-33 · Facturas por ronda y borrado de las facturas vencidas
- Requisitos: RF-05, RF-04, RNF-03. Pedido por el usuario el 2026-12-09. **Amplía E-05, E-16 y E-17.**
- Motivo: el tablero de facturas no filtraba por fecha y nada borraba las facturas, así que «Pagadas» acumulaba todas
  las facturas desde el principio y sus imágenes se quedaban en `storage/` para siempre.
- Tablero: muestra solo las facturas de la ronda actual (por la fecha de compra, como su carpeta de E-17) en las
  tres columnas (decisión del usuario). Las de rondas anteriores, en cualquier estado, van debajo en un desplegable
  plegado «Facturas de rondas anteriores (N)», con el mismo tablero, como los educandos dados de baja.
- Borrado: las facturas entran en Configuración → «Rondas vencidas» (E-16). Pasado el plazo de conservación desde el
  final de la ronda, el administrador borra todas las facturas de esa ronda, en cualquier estado (decisión del
  usuario), con sus imágenes y la carpeta `storage/facturas/<ronda>/`. El plazo es el mismo `plazo_conservacion_anos`
  (5 años por defecto). Aviso dado al usuario: el plazo legal para documentos contables puede ser distinto (Código de
  Comercio, 6 años; Ley General Tributaria, 4); lo debe confirmar quien lleve las cuentas del grupo.
- Aceptación: la lista trae la ronda de cada factura y la ronda actual; las facturas de una ronda vencida aparecen en
  «Rondas vencidas» y se borran con ella, aunque estén pendientes, sin tocar las de otras rondas; pruebas nuevas.
- Ajuste (2026-12-09, rama `feat/E-33-desplegables-facturas`): un desplegable por cada ronda anterior en vez de uno
  para todas, y cada responsable de una columna es un desplegable con su número de facturas e importe. Después,
  columnas con fondo de su color y responsables plegados al cargar (rama `feat/E-33-columnas-facturas`), siempre
  apilados arriba (rama `fix/E-33-apilar-responsables`).
- Estado: fusionado en main local (rama `feat/E-33-facturas-por-ronda`)

## E-34 · Colores de la pañoleta en la cabecera
- Requisitos: RF-07 (configuración), RNF de usabilidad. Pedido por el usuario el 2026-12-09.
- El borde inferior de la cabecera muestra los colores de la pañoleta del grupo en franjas diagonales que se
  intercalan. Cada grupo tiene un número distinto de colores, así que se pueden añadir y quitar en Configuración →
  Apariencia. Por defecto, dos: rojo claro y azul muy claro, casi blanco (decisión del usuario).
- Aceptación: la configuración guarda de 1 a 8 colores `#rrggbb` y rechaza lo demás; la cabecera los muestra al
  guardar; pruebas nuevas.
- Ajuste (2026-12-09, rama `feat/E-34-ajuste-colores`): rojo más fuerte (#d32f2f) y azul más azul (#bbdefb) por
  defecto; la muestra de Configuración imita la cabecera.
- Estado: fusionado en main local (rama `feat/E-34-colores-panoleta`)

## E-35 · Vista previa de los informes antes de exportarlos
- Requisitos: RF-07, RNF-06. Pedido por el usuario el 2026-12-14. **Amplía la exportación existente y se relaciona con E-26.**
  Apartados de la memoria afectados: 2.5 y 2.6 (junto con la exportación, ver E-26).
- Hoy «Exportar» descarga el archivo (o abre la impresión) directamente: hasta abrirlo no se sabe qué filas, columnas o
  filtros lleva. Se quiere ver el informe antes de exportarlo, sea cual sea el formato elegido.
- Al pulsar «Exportar» se abre una ventana con la vista previa y los botones «Exportar» (o «Imprimir») y «Cancelar». No se
  descarga ni se imprime nada hasta confirmar.
- Se hace en el componente común `IngeriarExportacion` (`public/nucleo/exportacion.js`), para que lo tengan a la vez todas
  las vistas que ya exportan (tablas, dashboard y asistencia de un evento) y las que añada E-26.
- Vista previa según el formato (confirmado por el usuario el 2026-12-14):
  - Imprimir y HTML: el informe con su aspecto final, sin botones ni filtros.
  - CSV: una tabla por cada tabla exportada, con sus columnas y filas.
  - JSON: el texto con sangría, con desplazamiento dentro de la ventana.
  - `.ics` (cuando exista, E-26): la lista de eventos con su fecha, hora y lugar.
- La vista previa y el archivo salen del mismo contenido, generado una sola vez: lo que se ve es lo que se exporta (filtro
  aplicado, sin lo plegado ni lo marcado con `.no-exportar`).
- Fuera del encargo (confirmado por el usuario el 2026-12-14): la exportación completa en JSON y las copias de seguridad de Configuración, y
  el ZIP de circulares, porque son descargas de datos o archivos y no informes.
- Sin librerías nuevas. No cambia los permisos: solo se muestra lo que el usuario ya tiene en pantalla.
- Aceptación: en todas las vistas con «Exportar como...», cada formato abre su vista previa; cancelar no descarga nada; al
  confirmar, el archivo contiene lo mismo que se ha visto; sin formato elegido o sin tablas que exportar se avisa como
  ahora; la ventana se usa con teclado (foco, Escape) y en modo oscuro; casos nuevos en `docs/PLAN-PRUEBAS.md`.
- Orden (decisión del usuario, 2026-12-14): antes de E-26, para que el calendario, las facturas y el inventario nazcan con vista previa.
- Las listas de material del inventario se imprimen directamente, sin vista previa: solo tienen una forma de imprimirse
  (confirmado por el usuario el 2026-12-21).
- Estado: fusionado (rama `feat/E-35-vista-previa`)

## E-36 · Aplicación en varios idiomas (castellano, valenciano e inglés)
- Requisitos: RNF-06, RNF-05, RF-07 (configuración). Pedido por el usuario el 2026-12-14. Apartados de la memoria afectados:
  2.6 (requisito nuevo: la memoria no habla de idiomas), 2.5 y el módulo Desarrollo de interfaces.
- Hoy los textos están escritos dentro del código: más de 300 en el cliente (`public/nucleo/`, `codigo.js`, `login.js`,
  `instalador.js` y los HTML) y unos 180 mensajes de error en el servidor. Las fechas y los importes usan `es-ES` fijo.
- **Parte 1: base y extracción de textos** (después de fusionar E-21 y antes de E-28):
  - Un fichero JSON por idioma (`es.json`, `va.json`, `en.json`) con las mismas claves, agrupadas por vista
    (`calendario.titulo`, `comun.guardar`). Añadir un idioma es añadir un fichero, sin tocar el código.
  - Una función común sin librerías, en el cliente y en PHP, que recibe la clave y devuelve el texto, con variables
    («Faltan {n} documentos») y singular y plural. Si falta una clave, se usa el castellano.
  - Todos los textos actuales pasan a `es.json`, también los de `title`, `placeholder` y `aria-label`, los nombres de los
    campos de los formularios y los mensajes de error del servidor. Se hace vista por vista, con un commit por vista.
  - El idioma se aplica también a `<html lang>`, a las fechas y a los importes (`Intl`).
  - El código no puede decidir nada comparando textos visibles: hoy `exportacion.js` descarta la columna que se llama
    «Acciones», y dejaría de funcionar al traducirla. Se marca la columna con una clase (la ya existente `no-exportar`, en
    su cabecera y en sus celdas) y la exportación mira la clase, no el texto (idea del usuario, 2026-12-14). Se revisan todos
    los casos.
  - Al terminar, la aplicación se ve igual que antes, en castellano.
- **Parte 2: traducciones y selector** (después de E-19):
  - `va.json` y `en.json` completos. Claude Code propone las traducciones y el usuario las revisa, sobre todo los términos
    scouts (educando, ronda, sección, circular).
  - El idioma se elige en Configuración (decisión del usuario, 2026-12-14), en un apartado nuevo «Mis preferencias» que
    ven **todos los usuarios**, tutores incluidos. Hoy el botón «Configuración» solo aparece con `configuracion.gestionar`:
    pasa a verse siempre, y los apartados actuales siguen exigiendo sus permisos, en el cliente y en el servidor.
    (2026-12-22: E-52 ya ha creado «Mis preferencias», con el cambio de contraseña, y el botón se ve siempre. Aquí solo
    queda añadir el idioma a ese apartado.)
  - La elección se guarda en la cuenta del usuario (columna nueva en `usuarios`, con su migración). Cada usuario cambia solo
    la suya: el servidor toma el usuario de la sesión, nunca de la petición.
    (2026-12-22, decisión del usuario: en una tabla aparte, `usuarios_preferencias`, en lugar de una columna en `usuarios`.)
  - El administrador elige además el idioma por defecto del grupo, para quien no haya elegido ninguno. La pantalla de
    acceso usa el último idioma usado en ese navegador o, si no hay, el del grupo.
- Regla desde la parte 1: ningún encargo añade textos escritos en el código; van a `es.json`. Al cerrarla se propone añadir esta
  regla a `CLAUDE.md`. El código, los comentarios y las claves siguen en español.
- No se traduce: lo que escriben los usuarios (nombres de eventos, observaciones, material), los nombres configurables del
  grupo (secciones, cargos, tipos de evento), los PDF de la FEV ni los valores guardados en la base de datos (`pendiente`,
  `revisado`…), de los que solo se traduce cómo se muestran.
- Decisiones del usuario (2026-12-14): el instalador no se traduce (sus textos se extraen, pero se queda en castellano) y los
  informes exportados salen en el idioma de quien exporta, con los nombres de columna traducidos.
- Aceptación de la parte 1: no quedan textos visibles escritos en el código (revisado con `git grep`); las pruebas
  automáticas siguen pasando; una prueba nueva comprueba que toda clave usada existe en `es.json`.
- Aceptación de la parte 2: se cambia de idioma sin volver a entrar y se conserva en otro dispositivo; los errores del servidor
  salen en el idioma elegido; un tutor entra en Configuración, ve solo «Mis preferencias» y recibe un 403 si intenta
  guardar la configuración del grupo; una prueba comprueba que los tres ficheros tienen las mismas claves y variables; las vistas
  no se descolocan con los textos más largos, tampoco en móvil (E-25).
- Glosario aprobado por el usuario (2026-12-22):

  | Castellano | Valenciano | Inglés |
  |---|---|---|
  | educando | educand | youth member |
  | ronda | ronda | scout year |
  | sección | secció | section |
  | circular | circular | consent letter |
  | tutor | tutor/a | parent or guardian |
  | monitor/scouter | monitor/scouter | leader |
  | autorización de ausencia | autorització d'absència | absence authorisation |
  | tesorería | tresoreria | treasurer |

- Decisiones de la parte 2 (2026-12-22):
  - La política de privacidad se redacta y se publica en el idioma por defecto del grupo: es un texto legal con versión, y
    todos aceptan el mismo.
  - El instalador sigue en castellano, también `errores.instalador.*` y `errores.modelo.*`, que no están en `va.json` ni en
    `en.json` (se usa el castellano al faltar la clave).
  - La lista de idiomas sale de los ficheros que hay en `public/idiomas/`. El inglés se pide en clase y el usuario lo quitará al
    poner la aplicación en marcha: basta con borrar `en.json`; quien lo tuviera elegido pasa al idioma del grupo.
  - Los avisos push salen en el idioma de cada usuario.
- Estado: parte 1 hecha (rama `feat/E-36-idiomas-parte1`, 2026-12-16); parte 2 hecha (rama `feat/E-36-idiomas-parte2`,
  2026-12-22), fusionada en `main` el 2026-12-22.

## E-37 · Política de privacidad y su aceptación
- Requisitos: RNF-03, RF-01, RF-04, RF-07. Pedido por el usuario el 2026-12-14. Apartados de la memoria afectados: 2.6 (RNF-03) y
  3.1 (seguridad y protección de datos).
- Motivo: la aplicación guarda datos de menores, también de salud, y hoy no informa a las familias ni guarda constancia de
  que hayan leído cómo se tratan. Marco legal: RGPD y LOPDGDD (Ley Orgánica 3/2018).
- **El texto lo debe revisar el grupo o la FEV antes de usarlo con datos reales.** Claude Code redacta un borrador a partir de lo
  que la aplicación guarda de verdad; no es asesoramiento legal.

**Datos que tiene que explicar** (sacados de `schema.sql`; se repasan al empezar el encargo):
- Usuarios: nombre, apellidos, correo, teléfono, DNI, domicilio, contraseña (solo su hash), cargos y relación con sus educandos.
- Educandos: nombre, apellidos, DNI, fecha de nacimiento, fecha de baja y asistencia a las actividades.
- Documentos: ficha de inscripción, **ficha sanitaria** (datos de salud, categoría especial del artículo 9 del RGPD), exclusión de
  responsabilidad, circulares de participación y autorizaciones de ausencia, con sus observaciones y quién las revisó.
- Permisos del educando (E-20): WhatsApp, volver solo a casa, vehículo privado y uso de imagen.
- Fotografías de la galería, facturas de los monitores, registro de accesos (correo, acción, fecha e IP), copias de seguridad
  y la cookie de sesión (propia y necesaria; no hay cookies de terceros).

**Contenido de la política** (en lenguaje sencillo):
- Quién es el responsable y cómo contactar, para qué se usa cada dato y con qué base legal, y quién puede verlo según su cargo (sale de
  la tabla de E-32).
- A quién se comunican los datos (por ejemplo, la FEV) y dónde se alojan: **lo tiene que decir el usuario**.
- Cuánto se conservan (5 años por defecto, E-06, E-16 y E-33) y qué se borra.
- Derechos de acceso, rectificación, supresión, oposición, limitación y portabilidad, cómo ejercerlos, cómo retirar un
  consentimiento y la posibilidad de reclamar ante la AEPD.

**Aceptación en la aplicación**:
- Las cuentas las crea el grupo, así que la política se muestra en el primer acceso. Sin aceptarla solo se puede leerla, aceptarla
  o salir; el servidor lo comprueba en cada petición, no solo el cliente.
- Se guarda quién la aceptó, qué versión y cuándo (tabla nueva con su migración). Si cambia de forma importante, se publica otra
  versión y se vuelve a pedir; las anteriores se conservan.
- La casilla no viene marcada. La política se puede leer sin entrar, desde la pantalla de acceso, y siempre desde «Mis
  preferencias» (E-36). El administrador ve quién falta por aceptarla.
- **Aceptar la política no concede ningún permiso.** El uso de imagen, WhatsApp, volver solo y el vehículo privado siguen siendo
  decisiones aparte, con su documento (E-20): se puede decir que no y seguir usando la aplicación. Los datos de salud necesitan su
  propio consentimiento expreso: se comprueba si la ficha sanitaria de la FEV ya lo recoge.
- El nombre del grupo, el responsable y el contacto se rellenan en Configuración, porque el repositorio es público. Los textos siguen
  E-36 y se traducen en su parte 2.

**Huecos encontrados en el código** (a decidir con el usuario):
- `registro_accesos` no se borra nunca, tampoco la IP: falta un plazo de conservación.
- Las fotografías de la galería solo se borran a mano o al borrar su evento: no entran en las rondas vencidas (E-16) ni se borran con el educando.
- El permiso de imagen (E-20) solo se anota: la galería no avisa al subir fotos de un evento con educandos sin ese permiso.
- Los datos borrados siguen en las copias de seguridad hasta que estas se eliminan (E-12): la política debe decirlo.

- Aceptación: un usuario nuevo no puede usar la aplicación ni la API hasta aceptar (403); la aceptación queda guardada con su versión y
  su fecha; una versión nueva la vuelve a pedir; la política coincide con los datos, plazos y permisos reales del código;
  pruebas automáticas nuevas y casos en `docs/PLAN-PRUEBAS.md`.
- Debe mantenerse al día: cada encargo que guarde un dato personal nuevo actualiza la política (por ejemplo, E-19, que guarda datos en
  el móvil).
- **Decisiones del usuario (2026-12-21)**:
  - Tienen cuenta madres, padres, tutores legales, educandos mayores de edad, monitores y comité, todos reconocidos por el grupo. Monitores y
    comité, además, deben constar en CUDU (aplicación de la FEV) y estar reconocidos por la FEV o el MEV. La aplicación no puede
    comprobarlo: lo recuerda al crear el usuario.
  - El servidor está en un equipo físico, en el local del grupo o en casa de un monitor. La aplicación no envía datos a terceros: las
    cesiones a la FEV y al seguro se hacen aparte, según lo firmado en las fichas.
  - Responsable: la FEV (el grupo no tiene CIF propio). Contacto del grupo: el cargo, sin nombre, porque cambia casi cada año.
  - El registro de accesos se conserva 1 año.
  - Galería: no se añade ningún aviso al subir fotos. La política explica que las fotos internas no están censuradas, quién las ve y que no
    se publican fuera sin descartarlas o tapar caras. El acceso de antiguos miembros sin cuenta queda para E-41, con otra versión.
- **Preguntas para la FEV, al final del proyecto y antes de usar datos reales** (decisión del usuario):
  1. Si el grupo puede guardar las fichas, incluidas las sanitarias, en un servidor propio con el consentimiento actual. La casilla de las
     fichas habla de «fines informativos o para recibir comunicaciones» y la sanitaria no menciona expresamente los datos de salud.
  2. Si es correcto que la FEV figure como responsable de esta aplicación.
  3. Si se pueden guardar en la galería interna fotos de menores sin autorización de uso de imagen.
- Antes de publicarla con datos reales hacía falta E-38 (borrar un educando desde la tabla dejaba sus archivos en `storage/`): hecho.
- Estado: fusionado en `main` el 2026-12-21 (rama `feat/E-37-privacidad`). Migración `2026-12-politica-privacidad.sql`.

## E-38 · Dar de baja desde la tabla y borrado de educandos solo desde Configuración
- Requisitos: RF-02, RF-04, RNF-03. Pedido por el usuario el 2026-12-16. Apartados de la memoria afectados: 2.5 (gestión de
  educandos) y 2.6 (RF-02 y RNF-03, conservación de datos).
- Motivo: hoy el botón «Borrar» de la tabla de educandos (ruta genérica `borrar` de `superapi.php`) borra al educando al
  momento, esté activo o de baja y sin esperar al plazo de E-06. Las filas dependientes se van en cascada, pero sus archivos
  se quedan en `storage/` sin nada que los liste.
- **No cambia E-06** (decisión del usuario): el borrado definitivo sigue siendo solo el del proceso de Configuración, para los
  educandos con 5 años o más de baja (el plazo configurable), junto con toda su documentación.
- Dar de baja: el botón «Borrar» de la tabla de educandos activos pasa a ser «Dar de baja». Pone `fecha_baja` con la fecha de
  hoy, previa confirmación, y el educando pasa a la tabla de bajas. Lo puede hacer cualquiera con `educandos.gestionar` (monitor
  y administrador) sobre cualquier educando activo. El servidor lo aplica en la ruta `borrar`: con la tabla `educandos` nunca
  ejecuta un `DELETE`, aunque se llame a la API directamente.
- Tabla de bajas: no tiene botón de borrar para nadie, tampoco para el administrador. El servidor rechaza borrar un educando de
  baja por la ruta genérica (400).
- Se retira el permiso `educandos.borrar`, que deja de usarse (el borrado de vencidos usa `conservacion.gestionar`): migración
  que lo quita de `permisos` y `roles_permisos`, y se quita de `schema.sql`, de la semilla y de `PERMISOS_TABLAS` / `tabla.js`.
- Fichas permanentes sin educando: si un educando desapareciera de la base sin pasar por la Conservación (por ejemplo, borrado a
  mano en la base de datos), sus circulares y autorizaciones de ausencia ya se borran con su ronda (E-16), porque están en
  `<ronda>/<sección>/<educando>/`. Sus fichas permanentes (`permanente/<id>-<nombre>-<apellidos>/`) no estaban en ninguna ronda
  y se quedaban para siempre. Regla (decisión del usuario): el borrado de rondas vencidas también borra las carpetas de
  `permanente/` cuyo id ya no existe en `educandos`, cuando la ronda de su archivo más reciente (por la fecha del archivo) está
  vencida. Se conservan así al menos 5 años desde la última entrega, por seguridad, y no se guardan sin límite.
- Se muestran en Configuración, en el apartado de rondas vencidas, antes de borrarlas: carpeta (con nombre del educando) y
  número de archivos, dentro de la ronda en la que vencen. Las carpetas de educandos que siguen en la base no se tocan nunca
  desde aquí. Queda constancia en `registro_accesos`.
- Aceptación: un monitor da de baja a un educando activo y este pasa a la tabla de bajas sin perder datos; nadie puede borrar un
  educando desde la tabla ni por la API (ni activo ni de baja); el permiso `educandos.borrar` ya no existe; la Conservación
  sigue borrando los vencidos con su documentación; una carpeta de fichas sin educando aparece en la ronda en la que vence y se
  borra con ella; una carpeta de un educando existente no se borra; pruebas automáticas nuevas y casos en `docs/PLAN-PRUEBAS.md`.
- Nota (2026-12-16, E-39): el botón «Dar de baja» no va en la fila de la tabla, sino en el formulario de edición del educando
  activo, abajo a la derecha. Si E-39 se hace antes, E-38 lo encuentra ya ahí y solo cambia lo que hace el servidor.
- Decisiones al hacerlo (usuario, 2026-12-21): «Dar de baja» llama a la ruta `borrar` y solo cambia la fecha de baja, sin guardar otros
  cambios del formulario. Las carpetas de fichas vacías no tienen fecha de entrega, así que ni se listan ni se borran.
- Estado: fusionado en `main` el 2026-12-21 (rama `feat/E-38-baja-educandos`). Migración `2026-12-educandos-sin-borrar.sql`.

## E-39 · Borrar dentro del formulario, día seleccionado en el calendario y asistencias de los próximos eventos
- Requisitos: RF-03, RF-04 (calendario y asistencias), RF-02 (educandos), RNF-03. Pedido por el usuario el 2026-12-16.
  Apartados de la memoria afectados: 2.5 (calendario, dashboard, tablas de educandos y usuarios).
- Se empieza después de fusionar E-36 (parte 1) en `main`, porque toca los mismos archivos (decisión del usuario).
- Antes se valoró quitar el panel lateral del calendario y poner botones en cada evento o una ficha intermedia al pulsarlo.
  Se descarta (decisión del usuario): el pulsar un evento sigue llevando directo a lo que toca (tutor: rellenar la asistencia;
  monitor: vista de asistencia), sin pantallas intermedias, y el panel lateral se queda.
- **Parte 1 · Borrar dentro del formulario de edición**:
  - Eventos y usuarios: el botón «Borrar» sale del panel lateral del calendario y de las filas de la tabla de usuarios, y pasa
    al formulario de edición, abajo a la derecha, con confirmación. Solo al editar (no al crear) y solo con el permiso de
    borrado de esa tabla; el servidor lo sigue comprobando como ahora. En la fila queda «Editar».
  - Educandos: lo mismo con el botón de dar de baja, que pasa de la fila de la tabla al formulario de edición del educando
    activo, con el texto «Dar de baja». En un educando de baja no hay botón. El resto de E-38 (que el servidor nunca borre
    educandos por la ruta genérica, quitar `educandos.borrar`, carpetas sin educando) se queda en E-38.
- **Parte 2 · Día seleccionado en el calendario** (vuelve atrás la decisión de E-27 de que los días no sean pulsables):
  - Al entrar no hay ningún día seleccionado y el panel lateral muestra todos los eventos del mes, como ahora.
  - Al pulsar un día se marca y el panel muestra solo los eventos de ese día, también los de varios días que pasan por él.
    Al volver a pulsar el mismo día se quita la selección y vuelve la lista del mes; al pulsar otro, cambia.
  - Pulsar la barra de un evento sigue haciendo lo de ahora y no selecciona el día. El día también se selecciona con el teclado.
- **Parte 3 · Dashboard: asistencias de los próximos eventos**:
  - El bloque «Asistencias del próximo sábado» pasa a mostrar el próximo evento de cualquier tipo, con dos flechas ‹ › junto
    al nombre para pasar por los próximos 5 eventos.
  - El servidor envía los 5 eventos con su estado de asistencia en la misma respuesta (misma cuenta que la vista de
    asistencia, E-22) y con el mismo permiso que hoy (`asistencia.ver_todas`); las flechas cambian la gráfica sin esperar.
  - La tarjeta «Próximo sábado» del resumen no cambia.
- Los textos nuevos van a `es.json` (norma de E-36).
- Aceptación: borrar un evento o un usuario y dar de baja un educando solo se puede desde su formulario de edición; sin
  permiso no aparece el botón y el servidor responde 403; el calendario empieza sin día seleccionado, filtra el panel al
  pulsar un día (incluidos los eventos de varios días) y vuelve a la lista del mes al pulsarlo otra vez; el dashboard muestra
  la gráfica del próximo evento y las flechas recorren los 5 siguientes; las pruebas automáticas siguen pasando.
- Estado: fusionado (rama `feat/E-39-borrar-formulario-dia-dashboard`)

## E-40 · Marcar en los formularios qué campos son obligatorios
- Requisitos: RNF-06 (usabilidad y accesibilidad). Pedido por el usuario el 2026-12-17. Apartados de la memoria afectados:
  2.5 (formularios), 3.x (interfaz).
- Hoy el formulario genérico ya sabe qué campos son obligatorios: `superapi.php` envía `required` según la base de datos
  (columna `NOT NULL`) y `formulario.js` lo pone en el control al clonar la plantilla. El navegador impide guardar con un
  obligatorio vacío, pero no se ve cuáles son hasta intentarlo.
- Marca: un asterisco tras la etiqueta de cada campo obligatorio, puesto solo con CSS (`.campo:has(:required)`), sin tocar
  las plantillas: sigue también a los campos que cambian de obligatorio a opcional (la contraseña, obligatoria solo al crear).
  Para los lectores de pantalla el asterisco no se lee (ya anuncian «obligatorio» por el atributo `required`).
- Aviso al principio de cada formulario con algún obligatorio: «Los campos marcados con * son obligatorios» (`es.json`).
- Formularios: el genérico (tablas), facturas, subir fotos de la galería e inventario. No llevan marca los Sí/No (siempre
  tienen una opción marcada) ni el alta de cargos de Configuración (dos casillas sin etiqueta, ambas obligatorias).
- Se empieza ya, en una rama que sale de `feat/E-28-circulares-prerrellenadas` (sin fusionar), porque comparte archivos con
  ella (decisión del usuario: hacerlo ahora). Hay que fusionar E-28 antes que E-40.
- Aceptación: en cada formulario los obligatorios llevan asterisco y los opcionales no; al editar un usuario la contraseña
  no lo lleva y al crearlo sí; el aviso sale solo si hay obligatorios; las pruebas automáticas siguen pasando.
- Los grupos de opciones obligatorios (los cargos del usuario) llevan el asterisco tras su leyenda.
- Estado: fusionado (rama `feat/E-40-campos-obligatorios`)

## E-41 · Galería como álbum histórico
- Requisitos: RF-04 (galería), RNF-03 (seguridad y datos). Propuesto por el usuario el 2026-12-17, al revisar los permisos
  (E-32, observación 9). Prioridad sin fijar. **No empezar** hasta concretar cómo se entra y qué fotos se ven.
- Idea: la galería pasa a ser un álbum histórico del grupo donde se ven todas las rondas guardadas, y pueden entrar
  también antiguos miembros sin cuenta ni hijos en el grupo. Hoy el grupo tiene un Drive con fotos de muchas rondas al
  que entra cualquiera con la contraseña.
- Hoy: cada tutor solo ve las fotos de los eventos que convocaban a la sección de sus educandos en la fecha del evento,
  y los monitores, todas (E-03, E-17).
- A decidir: cómo se entra sin cuenta (por ejemplo, una contraseña de álbum como la del Drive, o cuentas de «antiguo
  miembro»); qué pasa con los educandos sin permiso de imagen (E-20) en un álbum abierto; si se importan las fotos
  del Drive y cómo (por ronda y evento, E-17); si los tutores pasan a ver todas las rondas. Son fotos de menores: hay que
  revisarlo con la política de privacidad (E-37).
- Decisiones (2026-12-22): el encargo se divide en dos partes.
  - **Parte 1, galería por rondas** (rama `feat/E-41-galeria-rondas`):
    - Cada ronda tiene una carpeta por tipo de evento y otra, «Drive», con sus propias subcarpetas y sin evento.
    - En un tipo se ven todas sus fotos juntas, en franjas por evento como en las facturas, y «Sin evento concreto».
    - Para subir se elige ronda › tipo › evento (o «Sin evento concreto»), o ronda › Drive › carpeta. Así se pueden
      subir, por ejemplo, todas las fotos de los sábados de una ronda sin saber de qué sábado es cada una.
    - Se pueden subir varias fotos o, en el Drive, una carpeta entera con sus subcarpetas.
    - Se pueden mover fotos y crear, renombrar, mover y borrar carpetas.
    - Tres decisiones del usuario:
      1. Todo el que tiene `galeria.ver` ve toda la galería: los tutores también, todas las rondas.
      2. Al borrar un evento sus fotos se quedan como «Sin evento concreto».
      3. El selector de ronda va de la actual a la más antigua con datos, más «Otra ronda anterior…» con el año.
  - **Parte 2, acceso al álbum con contraseña** (rama `feat/E-41-album-contrasena`):
    - Se entra al álbum desde la pantalla de inicio de sesión con una contraseña de álbum.
    - Quien ya ha iniciado sesión no la necesita.
    - Lleva límite de intentos, un aviso con casilla de aceptación y una versión nueva de la política de privacidad
      (E-37). Allí también se revisa lo que la política dice de quién ve las fotos.
    - Decisiones del usuario (2026-12-22): la visita puede ver y descargar las fotos, y el límite es de 5 intentos
      cada 15 minutos. Otras decisiones:
      - La contraseña la pone el administrador en Configuración y se guarda con `password_hash` en la base de datos
        (`config.php` está en el repositorio).
      - La visita es una sesión aparte, sin cargos, que solo puede usar `listar` y `ver` de la galería.
      - Cambiar la contraseña o cerrar el álbum deja fuera a las visitas que había.
      - La casilla del aviso se pide en cada entrada, porque la visita no tiene cuenta donde guardar que la aceptó.
- Estado: parte 1 fusionada en `main` el 2026-12-22 (rama `feat/E-41-galeria-rondas`), migración `2026-12-galeria-rondas.sql` aplicada en la base local. Parte 2 fusionada en `main` el 2026-12-22 (rama `feat/E-41-album-contrasena`), migración `2026-12-album-galeria.sql` aplicada en la base local. Encargo terminado.

## E-42 · Cargo básico «comité»
- Requisitos: RF-01 (usuarios y roles), RNF-03. Propuesto por el usuario el 2026-12-17, al revisar los permisos de las
  facturas (E-32). Se empieza después de fusionar E-32, en su propia rama.
- Cargos básicos: administrador, monitor, tutor (el usuario normal; el código interno y el nombre visible siguen siendo
  «tutor») y **comité**, para las familias que están en el comité del grupo.
- Comité tiene los mismos permisos que un tutor (sus educandos, responder asistencias y entregar documentos). Ve más
  solo si se le suma un cargo adicional (por ejemplo, tesorería).
- Los tutores **no** pueden tener cargos adicionales; el monitor y el comité sí (el administrador ya los tiene todos).
  El servidor rechaza con 400 un tutor con cargos adicionales (`validarRolesUsuario`).
- Migración: los tutores que hoy tienen algún cargo adicional pasan a comité, para que ninguno quede en un estado que ya
  no se permite. Revisar las reglas que preguntan por el cargo `tutor` (por ejemplo, los tutores que la conservación
  ofrece borrar) y las pruebas que usan un tutor con tesorería.
- Aceptación: crear un usuario de comité con tesorería funciona y ve todas las facturas; un tutor con tesorería → 400;
  comité sin cargos adicionales ve lo mismo que un tutor; pruebas automáticas de cada regla.
- Decisiones (2026-12-22):
  - El código `tutor` queda fijo en `validarRolesUsuario`, como ya lo está `administrador`. No hace falta una columna
    nueva, porque desde Configuración no se crean cargos básicos.
  - La migración `2026-12-cargo-comite.sql` copia a comité los permisos que tenga el tutor en ese momento. Desde
    entonces se editan por separado.
  - Datos vencidos (decisión del usuario): se ofrece borrar al comité sin cargos adicionales igual que a un tutor; al que
    lleva tesorería u otro cargo, no.
  - El formulario de usuario desactiva los cargos adicionales al marcar «Tutor», solo para avisar; lo exige el servidor.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-42-cargo-comite`). Migración `2026-12-cargo-comite.sql`
  aplicada en la base local.

## E-43 · Datos de ejemplo por casos de uso
- Requisitos: RNF de pruebas (datos ficticios para comprobar la aplicación). Pedido por el usuario el 2026-12-17, para
  limpiar la base de datos local y probar los permisos de E-32 con cuentas fáciles de recordar.
- Script `server/pruebas/reiniciar-ejemplo.php`: vacía las tablas de datos (no los roles, permisos ni la configuración) y
  los archivos subidos de `storage/` (no la biblioteca ni el logo), y vuelve a cargar datos ficticios por la API con
  usuarios «Usuario N» «Apellido N» (`usuarioN@ingeriar.test`, contraseña `demo-N`).
- Los casos de uso están en los primeros usuarios: 1 administrador, 2 monitor, 3 monitor con tesorería, 4 tutor con hijos
  en todas las secciones menos Rutas (con algo pendiente en cada uno), 5 tutor con todo en orden, 6 tutor con dos hijos
  dados de baja (uno con los datos vencidos), 7 tutor con tesorería, 8 monitor con facturas (para probar a borrarlo).
- Antes de borrar nada comprueba que puede borrar todo lo de `storage/`; si no, sale sin tocar nada. Por eso se lanza con
  el usuario de Apache (`sudo -u www-data`).
- Lo común con `datos-ejemplo.php` pasa a `server/pruebas/comun-ejemplo.php`.
- Estado: fusionado en `main` el 2026-12-17 (rama `feat/E-43-datos-ejemplo-casos`)

## E-44 · Elegir tabla o plano al preparar una lista de material (descartado)
- Requisitos: RF-06. Pedido por el usuario el 2026-12-17, al hablar de E-26.
- Hoy el editor de una lista muestra el inventario solo como plano (a la izquierda) y la pestaña Inventario deja elegir
  entre tabla y plano. Se añade el mismo selector «Tabla / Plano» al editor de la lista.
- Propuesta para la vista de tabla de la lista: el árbol de ubicaciones para filtrar y la tabla de materiales con lo
  que queda en cada ubicación (descontando lo que ya coge la lista) y un botón «Llevar» en cada ubicación, que pide la
  cantidad igual que las fichas del plano (`mover`). La búsqueda filtra la tabla.
- La vista elegida se recuerda al cambiar entre la pestaña Inventario y el editor de la lista (a confirmar).
- Aceptación: con la vista de tabla se prepara una lista igual que con el plano, sin arrastrar; el reparto, lo que hay
  que comprar y el documento salen iguales.
- 2026-12-17: se hizo (commit `13acbdc`) y, al verlo, el usuario decidió quitar la vista de tabla y dejar el editor de
  la lista solo con el plano, como estaba. Se deshizo con `git revert` (commit `200a8ce`). Si se retoma, el código
  está en `13acbdc`.
- Estado: descartado

## E-45 · Menú del usuario en la cabecera
- Requisitos: RNF-06 (usabilidad), RNF-03 (la política sigue a mano). Pedido por el usuario el 2026-12-21: el enlace
  «Política de privacidad» de la cabecera (E-37) ocupaba bastante y no le gustaba su sitio.
- El avatar y el nombre pasan a ser un botón que despliega un menú con «Política de privacidad» y «Salir» (elegido por
  el usuario frente al pie del menú lateral o un pie de página).
- Se cierra con Escape (el foco vuelve al botón), con un clic fuera o al salir con el tabulador. En el móvil solo se ve el
  avatar y el botón se nombra con `aria-label`. El enlace de la pantalla de acceso no cambia.
- Aceptación: la cabecera solo muestra el nombre; el menú se usa con ratón y teclado y se lee en modo oscuro.
- Estado: fusionado (rama `feat/E-45-menu-usuario`)

## E-46 · Exportar el calendario por trimestre del curso
- Requisitos: RF-03, RF-07. Pedido por el usuario el 2026-12-21. Amplía la exportación del calendario (E-26, E-35).
- Junto a «Exportar como...» del calendario, un selector de periodo: «Mes que se ve» o «Trimestre». El trimestre es el del
  mes que se ve, por trimestres del curso (elegido por el usuario): 1.º septiembre-diciembre, 2.º enero-marzo, 3.º
  abril-junio y verano julio-agosto.
- Imprimir y HTML: los meses uno detrás de otro (al imprimir, cada mes en su página). CSV, JSON y `.ics`: todos los
  eventos de esos meses, cada uno una sola vez. Todo con la vista previa de E-35. El calendario de pantalla no cambia; sin
  cambios en el servidor ni en los permisos.
- Estado: fusionado (rama `feat/E-46-calendario-trimestre`)

## E-47 · Menú de tres rayas y gráficas más pequeñas al imprimir
- Requisitos: RNF-06, RF-07. Pedido por el usuario el 2026-12-22; los dos cambios van en la misma rama (decisión del usuario).
- Menú: el perfil (avatar, nombre y cargo) solo se muestra. A su derecha, en el sitio del antiguo botón ⚙, un botón de tres
  rayas abre el menú del E-45 con «Configuración» (solo con el permiso `configuracion.gestionar`), «Política de privacidad» y
  «Salir». Mismo uso con teclado y ratón que en el E-45; elegir una opción cierra el menú.
- Gráficas al imprimir: la gráfica salía grande (el alto mínimo de pantalla, 260 px, ganaba al máximo de impresión) y su
  caja se partía entre páginas. El anillo se imprime con un tamaño fijo, la leyenda va a su lado y los bloques del dashboard
  no se parten. El tamaño se cambia en una variable al principio de `@media print` de `estilo.css`, para que el usuario
  pueda probar otros valores.
- Estado: fusionado (rama `feat/E-47-menu-y-graficas`)

## E-48 · Interfaz móvil propia con el cliente separado en capas
- Requisitos: RNF-02, RNF-06, RF-03, RF-02, RF-04. Pedido por el usuario el 2026-12-22, después de E-25 (opción B: separar
  en el cliente la lógica de la presentación y hacer una presentación móvil propia). Apartados de la memoria afectados: 2.6
  (de «adaptación a móvil» a interfaz móvil propia), 2.5 y el módulo de Desarrollo de interfaces (cliente en capas).
- Capa de datos del cliente (`public/nucleo/datos/`): pide a la API, filtra y calcula, sin HTML. El escritorio la usa y se
  ve igual. Presentación móvil (`public/movil/`): armazón con barra inferior, pantallas con «Atrás» (también el botón del
  móvil, con `history.pushState`) y una clase por pantalla. El servidor no cambia.
- Pantallas según permisos, no según el nombre del cargo: con `asistencia.responder_propios` (tutor y el futuro comité de
  E-42) Inicio con pendientes, Agenda, evento, Responder, Mis educandos y Galería; con `asistencia.ver_todas` (monitor)
  Inicio, Agenda, evento, Asistencia del evento, Educandos con ficha (tutores con «Llamar» y «Correo») y Galería con subida.
  El resto se abre desde «Más» con la adaptación de E-25.
- Decisiones del usuario (2026-12-22): la versión móvil arranca sola al cargar con 700 px o menos y en «Más» se puede
  pedir la de escritorio (y al revés), guardado en el navegador; la Agenda empieza en lista, con la cuadrícula del mes
  como opción.
- Fases, un commit cada una: 1) capa de datos y escritorio sobre ella (capturas iguales a `main`); 2) armazón, Inicio y
  Más; 3) Agenda, evento, Responder y Asistencia; 4) Educandos y ficha; 5) Galería.
- Aceptación: a 360 y 390 px, ninguna pantalla móvil desplaza la página de lado, todo lo pulsable mide 40 px, el botón
  Atrás del móvil vuelve a la pantalla anterior, se usa con teclado y en modo oscuro; el escritorio no cambia; un tutor
  solo ve lo suyo (lo filtra el servidor); prueba en un móvil real.
- Mejoras pedidas por el usuario el 2026-12-22, tras probarlo en el móvil:
  - Inicio con los datos del dashboard;
  - en el mes, todos los eventos, y los de un día al marcarlo (se desmarca tocándolo otra vez);
  - colores de sección y orden por edad en Educandos;
  - la cuenta como desplegable arriba a la derecha, y en «Más» solo las vistas del cargo;
  - iconos de las pestañas alineados.
- Segunda tanda, también del 2026-12-22:
  - los educandos de baja van en un desplegable cerrado al final de la lista, como en la web;
  - la Agenda empieza en «Mes», y la lista pasa a ser la segunda opción con el nombre «Próximos». Esto cambia la decisión
    anterior de empezar en lista. La lista se mantiene para ver lo que viene aunque caiga en el mes siguiente.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-48-movil-capas`). Falta la prueba en un móvil real (MAN-105 a
  MAN-114).

## E-51 · Inventario en el móvil
- Requisitos: RF-06, RNF-02 y RNF-06. Pedido por el usuario el 2026-12-22, después del E-48. El inventario lo usarán
  muchos monitores desde el teléfono, así que debe ser cómodo de usar en él. Usuarios y Registro de accesos se quedan
  con la adaptación del E-25, porque solo los usa el administrador.
- Decisiones del usuario (2026-12-22):
  - ubicaciones con una pantalla por nivel, y Atrás sube un nivel;
  - nada de desplazarse de lado;
  - en el móvil no hay plano.
- Capa de datos (`public/nucleo/datos/inventario.js`): la lógica que estaba dentro de `nucleo/inventario.js` (árbol,
  búsqueda y reparto de las listas) pasa aquí, y el escritorio la usa sin cambiar lo que se ve.
- Pantallas móviles (`public/movil/inventario.js`), desde «Más»:
  - ubicaciones principales y buscador;
  - cada ubicación con su ruta, sus sububicaciones y el material que hay ahí;
  - ficha del material con su total y dónde está (con «Mover»);
  - listas de material con lo que hay que coger agrupado por ubicación y lo que hay que comprar;
  - editor sencillo de la lista (añadir escribiendo, cantidades, quitar). Los cambios sin guardar se conservan al
    volver con Atrás, hasta guardarlos o descartarlos.
  - Los formularios (material, ubicación, mover) son los del escritorio. El servidor no cambia.
- Fuera del móvil: el plano, la exportación y el reparto eligiendo la ubicación arrastrando.
- Aceptación: a 360 y 390 px no hay desplazamiento lateral y todo lo pulsable mide al menos 40 px; funciona en modo
  oscuro; el escritorio se ve igual que en `main`; las pruebas automáticas pasan.
- Segunda parte, con el plan confirmado por el usuario el 2026-12-22:
  - **Atrás:** en el móvil, Atrás con una ventana abierta solo la cierra.
  - **Plantillas y listas:** las plantillas son modelos que se editan pero no se marcan. De ellas salen las listas de cada
    salida, que se editan, se rellenan entre todos y se pueden guardar como plantilla nueva.
  - **Marcas de recogida:** en la web y en el móvil se marca lo cogido y lo comprado, con quién lo marcó. Se guardan en el
    servidor, una a una, para que varios monitores se coordinen sin depender del papel.
  - **Imprimir:** se mantiene en las dos versiones (decisión del usuario).
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-51-inventario-movil`). Falta la prueba en un móvil real (MAN-115
  a MAN-118).

## E-49 · Escala de diseño común en `estilo.css`
- Requisitos: RNF-05 (mantenimiento) y RNF-06. Pedido por el usuario el 2026-12-22. Prepara el rework visual (E-50): un
  cambio en un sitio tiene que aplicarse a la web y al móvil a la vez.
- Situación de partida: la web y el móvil comparten los colores de `:root`, el modo oscuro, `--radio`, `--sombra` y las
  clases de botones, tarjetas, formularios y ventanas. En cambio, los tamaños de letra, los espacios, la mayoría de los
  radios y algunos colores están escritos a mano en cada regla: en torno a 115 tamaños de letra y otros tantos colores
  fijos entre las dos partes. El móvil tiene además su propia variable de texto secundario (`--texto-suave-movil`).
- Trabajo:
  - definir en `:root` una escala con nombres: tamaños de letra, espacios, radios, sombras, alturas de botón y de fila,
    colores de estado y duraciones de transición;
  - sustituir los valores escritos a mano por esa escala, en la web y en el móvil;
  - hacer común la variable del móvil y explicar la escala en `noteas.md`.
- Aceptación: no cambia nada visible. Las capturas de escritorio a 1280 px y del móvil a 360 px, en claro y en oscuro,
  salen iguales que antes. Cambiar un valor de la escala se nota en las dos versiones.
- Decisiones (2026-12-22, aprobadas por el usuario): nombres `--letra-*` por tallas y `--espacio-*` en pasos de 4 px con
  medios pasos. Solo se sustituye un valor si coincide exactamente con un paso; los que no encajan se quedan escritos a
  mano (lista en `noteas.md` §16) y se revisan en E-50, porque redondearlos sería un cambio visible.
  `--texto-suave-movil` pasa a ser `--color-texto-suave`, en `:root`; el escritorio sigue con `--color_secundario`
  hasta E-50.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-49-escala-diseno`). Va antes de E-50.

## E-50 · Mejora visual completa y animaciones
- Requisitos: RNF-06 y el módulo de Desarrollo de interfaces. Pedido por el usuario el 2026-12-22. Se hace al final,
  cuando las funcionalidades estén terminadas, y se apoya en la escala de E-49.
- Rework estético de toda la aplicación, en la web y en el móvil:
  - revisar la tipografía, los colores, los espacios, las tarjetas, las tablas, los estados vacíos y el modo oscuro;
  - iconos coherentes en lugar de los caracteres actuales;
  - animaciones que den fluidez y dinamismo, por ejemplo:
    - pantallas del móvil que entran y salen deslizando;
    - ventanas y menús que aparecen con un fundido;
    - respuesta al pulsar los botones;
    - barras y gráficas que crecen al cargar;
    - esqueletos mientras llegan los datos.
- Límites: solo CSS (`transition`, `@keyframes`) y JavaScript propio, sin librerías. Con `prefers-reduced-motion` las
  animaciones se quitan o se reducen. Las animaciones no deben retrasar el uso: duraciones cortas y nunca bloquean un
  toque.
- Aceptación: plan visual con capturas de antes y después, aprobado por el usuario antes de programarlo; mismas
  comprobaciones de 360 px, 40 px pulsables, teclado y modo oscuro que en E-25 y E-48.
- Plan visual (2026-12-22): lienzo de diseño con 27 propuestas en cuatro rondas. El usuario eligió la 15, «Ahora +
  Scout», y lo divide en tres partes: 1) base visual (letra, iconos, menú, tarjetas, botones, campos y pañoleta);
  2) pantallas (dashboard, calendario, facturas, formularios y móvil, y los caracteres que quedan: ↑ ↓ ▸ ↕, × del
  inventario y del instalador, › de las migas); 3) animaciones con «reducir movimiento».
- Parte 1 hecha (2026-12-22, rama `feat/E-50-base-visual`): Nunito Sans propia, `nucleo/iconos.js`, menú con
  insignias, tarjetas con franja de color, botones en pastilla, campos de 2 px y pañoleta en franjas rectas de 24 px
  sin separación (decisión del usuario), también arriba de las ventanas. Auditoría de 72 vistas igual que al cerrar
  E-27 y 300 de 300 pruebas.
- Parte 2 hecha (2026-12-22, rama `feat/E-50-pantallas`), con las tres decisiones del usuario: filas de las tablas
  blancas con la franja y la pastilla de su sección (antes, la fila entera coloreada), título de las ventanas en una
  banda roja con la pañoleta debajo y «Cancelar» blanco con borde oscuro (antes, gris). Además: barra de filtros blanca,
  calendario en tarjeta con casillas grises, facturas con columnas de franja de 6 px y número en pastilla, pendientes
  del tutor con franja de sección, calendario del trimestre como agenda, cargos y secciones convocadas en pastillas,
  pañoleta en la barra del móvil, selector del móvil en pastilla e iconos en lugar de ↕ ▸ ▾ ↑ ↓ + ✎ × ›.
- Parte 3 hecha (2026-12-22, rama `feat/E-50-animaciones`): respuesta al pulsar, ventanas y menú con fundido,
  pantallas del móvil que entran deslizando según la dirección, fundido de la vista en el escritorio, tarjetas del inicio
  en cascada, barras y gráfica que crecen, esqueletos en el dashboard y en el inicio, educandos, galería e inventario
  del móvil, y un bloque común para «reducir movimiento» (también se quitan al imprimir). Comprobado con Chrome en los
  dos modos.
- Ajustes tras la revisión del usuario (2026-12-22, rama `feat/E-50-ajustes`): secciones convocadas del formulario de
  eventos resaltadas con el color de cada sección; las filas por sección vuelven a ir teñidas enteras (además de la
  franja y la pastilla) en todas las tablas; «Datos» con la misma altura que «Editar»; los botones con borde invierten
  sus colores al pasar el ratón; barra de desplazamiento de las ventanas fina y sin el borde blanco.
- Arreglo del botón «Datos» (2026-12-22, rama `feat/E-50-boton-datos`): seguía viéndose más grande que «Editar»
  aunque tenían el mismo alto. Iba más arriba (no estaba alineado en vertical), su texto salía en peso 400 y era más
  ancho. Ahora los botones de la celda de acciones van alineados, «Datos» y «Editar» miden lo mismo (84 × 36) y el
  icono de documentación es de 36 × 36.
- En la misma rama: al estirar una ventana más allá del principio se veía dos veces la cabecera. Ahora la ventana no
  rebota y el fondo que asoma es rojo liso. Los botones de un icono (documentación, descargar, ver, subir, revisar)
  pasan a tener el aspecto de los botones mini del inventario: redondos, de 36 px y con fondo gris.
- Estado: fusionado en `main` el 2026-12-22 (las tres partes, los ajustes y los arreglos). Pendientes del tutor como filas de agenda: rama `feat/E-50-pendientes-tutor`, fusionada en `main` el 2026-12-22. Pendientes a todo el ancho: rama `feat/E-50-pendientes-ancho`, fusionada en `main` el 2026-12-22.

## E-57 · Inicio del móvil con áreas más separadas
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-12-26: el inicio del móvil se ve muy cargado. No se quita
  información; se marcan más las separaciones entre áreas.
- Plan confirmado por el usuario: cada área en su propio panel, a 24 px del siguiente; títulos más grandes, con icono y
  línea debajo; filas y tarjetas de dentro en gris, sin borde ni sombra, con sus franjas de color. Después pidió el saludo
  centrado y más grande.
- Aceptación: mismos textos que antes; a 360 y 390 px nada se sale de la pantalla y lo pulsable mide 40 px o más; contraste
  de 4,5:1 en claro y oscuro; el escritorio y las demás pantallas del móvil no cambian.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-57-inicio-movil`). Falta la prueba en un
  móvil real (MAN-184).

## E-58 · Crear y editar educandos desde el móvil
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-12-26: en la versión móvil no se podían crear educandos, y
  monitores y administradores deben poder hacerlo.
- Plan confirmado por el usuario: botón «Nuevo educando» encima de la lista y «Editar» en la ficha, con el formulario del
  escritorio (que al editar incluye «Dar de baja»). El servidor no cambia: ya lo permite con `educandos.gestionar`.
- Aceptación: monitor y administrador crean, editan y dan de baja desde el móvil; el tutor no ve los botones y el servidor
  se lo rechaza; «Atrás» solo cierra el formulario; a 360 y 390 px nada se sale y los botones miden 40 px o más.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-58-crear-educandos-movil`). Falta la prueba en un móvil
  real (MAN-187).

## E-59 · Aviso claro al repetir el DNI de un educando
- Requisitos: RF-02. Pedido por el usuario el 2026-12-26, tras verlo en las pruebas de E-58: con un DNI que ya existe el
  servidor daba un error 500 y salía un mensaje técnico.
- Aceptación: al crear o editar un educando con el DNI de otro, 400 con un aviso en el idioma del usuario; guardar un
  educando sin cambiar su DNI sigue funcionando.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-59-dni-repetido`).

## E-60 · El álbum de fotos, más visible en la pantalla de acceso
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-12-26: el enlace al álbum (E-41) era pequeño y gris, y la gente
  sin cuenta podía no verlo. Cambia la decisión de E-41 de ponerlo al lado de la política de privacidad.
- Aceptación: con el álbum abierto, un botón debajo de «Entrar» y de su mismo ancho, que mide 40 px o más en el móvil; con
  el álbum cerrado no sale.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-60-album-en-acceso`).

## E-61 · Hacer foto al subir archivos
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-12-27: al subir una factura, una circular u otro documento,
  poder hacer la foto además de elegir un archivo. Hasta ahora dependía de que el móvil ofreciera la cámara.
- Plan confirmado por el usuario: botón «Hacer foto» junto al de subir en facturas, circulares, autorizaciones de ausencia y
  fichas de inscripción. **En la galería no** (decisión del usuario). Solo en móviles y tabletas.
- Aceptación: el botón abre la cámara trasera; si la foto supera el tamaño máximo se reduce antes de enviarla; el servidor
  comprueba lo mismo que antes; a 360 y 390 px nada se sale y los botones miden 40 px o más; en el ordenador no cambia nada.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-61-hacer-foto`). Falta la prueba con la cámara de un móvil
  real (MAN-189).

## E-62 a E-71 · Reuniones: orden y fases
- Decisión del usuario (2026-12-27): lo planeado para Fogata se hace dentro de Ingeriar, como un bloque del menú con tres
  pantallas: Reunión, Puntos y Actas. Sustituye a E-31. Diseño completo y dudas abiertas: `docs/REUNIONES.md`.
- Fases: 1) preparar una reunión (E-62 a E-64); 2) celebrarla y sacar el acta (E-65 a E-68); 3) extras (E-69 a E-71).
- Al terminar la fase 2 se prueba con el grupo antes de seguir. **E-68 va antes de usarlo con datos reales.**
- Mientras el interruptor de E-62 esté apagado no se ve nada, aunque esté fusionado. Si no da tiempo, se queda apagado.
- En todos: textos en los tres idiomas, móvil de 360 px y ordenador, permisos en `PERMISOS.md` y pruebas automáticas.

## E-62 · Reuniones: base, permisos y menú
- Requisitos: RF-01, RF-07, RNF-03, RNF-05. Diseño: `REUNIONES.md`, apartados 3, 4 y 7. Va primero.
- Los cuatro permisos `reuniones.…` y su reparto por cargos, con migración repetible y en las semillas.
- Interruptor «Reuniones» en Configuración, apagado de fábrica.
- Módulo `server/reuniones/` con sus capas y `public/api/reuniones.php`. Una acción sin permiso declarado se rechaza.
- Bloque «Reuniones» en el menú y en «Más» del móvil, con las tres pantallas y su mensaje de vacío.
- Aceptación: apagado, no hay menú y toda ruta da 403; encendido, lo ven administrador, monitor y comité, y un tutor nunca; el orden del menú y los bloques de las comisiones siguen igual.
- La capa de repositorio la estrena E-63, con las primeras tablas: aquí aún no hay nada que leer.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-62-reuniones-base`). Migración
  `2026-12-permisos-reuniones.sql`.

## E-63 · Reuniones: crear reuniones, apartados y puntos en espera
- Requisitos: RF-07, RNF-06. Diseño: `REUNIONES.md`, apartados 4.1 y 5. Depende de E-62.
- Crear, editar y anular reuniones con fecha, hora y lugar.
- Apartados predeterminados, que edita cualquier monitor y pueden enlazarse a una comisión, y apartados de una sola reunión.
- Crear, editar y borrar puntos (título, explicación, apartado y autor automático), con o sin reunión creada.
- Casilla «pedagógico», con el filtro en un único sitio del servidor.
- La reunión sale en el calendario solo a quien puede verla.
- Aceptación: sin reunión se apuntan puntos y al crearla entran solos; anularla los devuelve a la espera; cambiar un apartado predeterminado no altera las reuniones archivadas; una prueba recorre todas las acciones como comité y no encuentra nada de un punto pedagógico (se amplía en cada encargo).
- Decidido al programarlo: un punto lo cambian su autor o cualquier monitor; anular borra la
  reunión; borrar un apartado deja sus puntos «Sin apartado»; las reuniones no salen en el calendario exportado, porque se
  reparte a las familias.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-63-reuniones-puntos`). Migración
  `2026-12-reuniones.sql`.

## E-64 · Reuniones: respuestas antes de la reunión
- Requisitos: RF-07, RNF-06. Diseño: `REUNIONES.md`, apartado 5. Depende de E-63.
- Una respuesta por persona y punto, con su nombre. La ven todos los que ven el punto.
- Avisar antes de si se irá a la reunión.
- Aceptación: la respuesta se cambia hasta que empieza la reunión y después no; el comité no puede responder a un punto pedagógico ni conociendo su identificador.
- Decidido al programarlo: también se responde a los puntos en espera, y quién va y quién no lo ven todos los que participan.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-64-reuniones-respuestas`). Migración
  `2026-12-reuniones-respuestas.sql`.

## E-65 · Reuniones: llevar la reunión y tomar el acta
- Requisitos: RF-07, RNF-06, RNF-07. Diseño: `REUNIONES.md`, apartado 5. Depende de E-64.
- Elegir papel al entrar, relevar al encargado con un aviso, y asistencia.
- Iniciar y terminar. Tachar, destachar y mover puntos. Puntos improvisados. Al iniciar se guarda cómo estaban los puntos.
- Acta y conclusión de cada punto, con guardado automático.
- Las pantallas de todos se actualizan solas.
- Aceptación: nunca hay dos encargados; un punto movido dos veces conserva sus respuestas y muestra sus dos reuniones; si dos personas cambian el mismo texto no se pierde ninguno; se mide la carga con 30 personas simuladas.
- Decidido con el usuario (2026-12-27): toma el acta Actas o, si no hay nadie, el encargado o un monitor; las pantallas preguntan
  cada 3 segundos (sin WebSockets, que necesitarían otro programa siempre en marcha).
- Decidido al programarlo: solo una reunión en curso a la vez; quien la empieza es el encargado; un punto que ya ha estado en una
  reunión no se borra; uno tratado como pedagógico no deja de serlo; una reunión terminada no se reabre.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-65-reuniones-en-curso`). Migración
  `2026-12-reuniones-en-curso.sql`.

## E-66 · Reuniones: tareas y su revisión
- Requisitos: RF-07, RNF-06. Diseño: `REUNIONES.md`, apartado 6. Depende de E-65.
- Crear tareas desde un punto, para personas o cargos, con fecha límite «para la próxima reunión» o un día concreto.
- Apartado «Tareas por revisar», el primero de la reunión: hecha, sigue pendiente o ya no hace falta, con una nota.
- «Mis tareas» en el inicio de la web y del móvil. No sale si no hay ninguna.
- Aceptación: una tarea con fecha del día 10 sale en la reunión del 14 y no en la del 8; si sigue pendiente vuelve a salir en la que toque; una tarea para un cargo la ven todos los que lo tienen y basta con que uno la complete; una de un punto pedagógico no llega a nadie del comité.
- Hecho: además, las tareas las crean y revisan el encargado o quien toma el acta, con la reunión en curso. Las que ya estaban hechas al
  terminar la reunión quedan revisadas. Quien marca una tarea como hecha puede deshacerlo hasta entonces.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-66-reuniones-tareas`, que parte de la de E-74). Migración
  `2026-12-reuniones-tareas.sql`.

## E-67 · Reuniones: revisar, PDF y archivos de Puntos y Actas
- Requisitos: RF-04, RF-07, RNF-03. Diseño: `REUNIONES.md`, apartados 4.2, 4.3 y 5. Depende de E-66.
- **Decisión previa del usuario:** PDF con un generador propio o con una librería.
- El cargo Actas revisa y archiva. Entonces se crean los PDF en `storage/reuniones/`, en versión de monitores y de comité.
- El acta lleva fecha, lugar, encargado, asistencia, tareas revisadas y, por apartados, cada punto con sus respuestas, acta, conclusión y tareas.
- Pantallas Puntos y Actas por ronda y fecha, con búsqueda. Los PDF solo se sirven tras comprobar el permiso.
- Aceptación: el título de un punto pedagógico no aparece en el PDF del comité ni en sus metadatos; pedir la otra versión da 404; un acta de varias páginas se corta bien y conserva las tildes.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-67-reuniones-actas`). Migración
  `2026-12-reuniones-actas.sql`. El usuario elige crear el PDF en el servidor con una librería: FPDF.

## E-68 · Reuniones: privacidad y conservación
- Requisitos: RNF-03, RNF-04. Diseño: `REUNIONES.md`, apartado 8. Depende de E-67. **Obligatorio antes de usar datos reales.**
- **Decidido por el usuario (2026-12-27):** el mismo plazo que las rondas. Por ahora **las actas no se borran**: el grupo todavía no sabe
  si debe hacerlo.
- Al borrar una ronda vencida (E-16) se borran los puntos, las respuestas, la asistencia y las tareas de sus reuniones. Quedan la fecha, el
  lugar y las actas archivadas. Una reunión sin acta archivada no se toca, y se avisa.
- Apartado nuevo en la política de privacidad, solo si el grupo usa las reuniones. Los votos se añadirán con E-69.
- En el PDF del acta, los títulos de los puntos en azul y los de los pedagógicos en morado (pedido el 2026-12-27).
- Aceptación: restaurar una copia recupera las reuniones con sus PDF; borrar una ronda vencida borra el contenido de sus reuniones y deja
  sus actas; borrar un usuario conserva su nombre en las actas.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-68-privacidad-reuniones`). Migración `2026-12-reuniones-vencidas.sql`.
  Falta que el grupo decida el plazo de las actas y publique la versión nueva de la política.

## E-69 · Reuniones: encuestas y archivos adjuntos
- Requisitos: RF-04, RF-07, RNF-03. Diseño: `REUNIONES.md`, apartado 8. Depende de E-67.
- El encargado lanza encuestas durante la reunión, de una o varias opciones, visibles o anónimas. El resultado sale en el acta.
- Archivos y enlaces en un punto, con «Hacer foto» (E-61) y las mismas comprobaciones de tipo y tamaño que el resto.
- Aceptación: nadie vota dos veces; en una anónima ninguna tabla relaciona persona y opción; el comité no abre un adjunto pedagógico ni con su dirección; un archivo con la extensión cambiada se rechaza.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-69-encuestas-adjuntos`)

## E-70 · Reuniones: cronómetro y turno de palabra (opcional)
- Requisitos: RF-07, RNF-06. Diseño: `REUNIONES.md`, apartado 8. Depende de E-65. Solo si el grupo lo echa de menos al probar la fase 2.
- Cronómetro de cada punto y de la reunión entera. Pedir la palabra desde el móvil, por orden.
- Aceptación: recargar la página no pierde el tiempo contado; la cola respeta el orden y se vacía al cambiar de punto.
- Estado: pendiente

## E-71 · Reuniones: avisos y uso sin conexión
- Requisitos: RF-07, RNF-02. Diseño: `REUNIONES.md`, apartado 7. Depende de E-68.
- Avisos con lo que ya hay (E-19 y E-53): reunión nueva o próxima, tarea asignada o a punto de vencer y acta disponible.
- Consultar sin conexión la próxima reunión, y guardar en el móvil lo que escriban el encargado y quien toma el acta hasta que vuelva.
- Aceptación: un aviso no dice nada de un punto pedagógico a quien no puede verlo; una reunión en modo avión llega entera y sin duplicados.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-71-avisos-sin-conexion`)

## E-72 · Reuniones en directo
- Requisitos: RF-07, RNF-02, RNF-03, RNF-06. Diseño: `REUNIONES.md`, apartado 7. Depende de E-65. Va antes que E-66 (decisión del usuario, 2026-12-27).
- Ver al momento lo que pasa en la reunión: quién entra, qué se tacha o se mueve, quién está respondiendo.
- Escribir el acta y la conclusión como en un documento compartido: varias personas a la vez en el mismo cuadro, viendo el cursor de las demás.
- Tecnología: WebSockets con un servidor en Python, como lo visto en clase (Programación de servicios y procesos).
- Aceptación:
  - dos personas que escriben a la vez en el mismo texto acaban con el mismo, sin perder ni repetir nada, también tras un corte;
  - no le llega nada de un punto pedagógico a quien no puede verlo;
  - PHP sigue comprobando los permisos y es el único que guarda;
  - sin el servidor en directo, la reunión funciona como en E-65.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-72-reuniones-directo`). Sin migración; en el
  servidor hay que lanzar `docker/directo.sh` y añadir una ruta en Cloudflare (`DESPLIEGUE.md`, apartado 3).

## E-73 · Calendario y reuniones
- Requisitos: RF-03, RF-07, RNF-03. Pedido por el usuario el 2026-12-27, antes de E-66. Depende de E-63 y E-65.
- Día de la semana, hora y lugar habituales de las reuniones en Configuración (de fábrica, martes a las 20:30).
- Una reunión nueva empieza con el próximo día habitual que no tenga ya una reunión.
- «Reunión de kraal» entre los tipos al crear un evento, en el calendario y en la agenda del móvil. Crea la reunión con sus puntos.
- Se quita el papel «Solo mirar»: para ver la reunión no hace falta entrar.
- Aceptación: la reunión del calendario y la de Reuniones son la misma; ni las familias ni el calendario exportado la enseñan; el
  comité la ve y no puede crearla.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-73-calendario-reuniones`). Sin migración.

## E-101 · Vistas previas de las fichas
- Requisitos: RF-04, RNF-03, RNF-06. Pedido por el usuario el 2026-12-29. **A prueba:** si no le convence, se quita.
- Miniatura de la primera página a la izquierda de cada fila, en las fichas de Educandos (ordenador y móvil) y en Documentación (fichas y
  actividades). Al pulsarla se abre el documento.
- Las actividades se ven igual en los dos sitios: las mismas filas, por rondas y con los botones de revisar para quien puede.
- La ficha sanitaria, sin miniatura, solo con un icono: los datos de salud no se muestran en la aplicación (E-88). Los Word, igual.
- Estado: hecho el 2026-12-29 (rama `feat/E-101-vistas-previas`, sobre la del E-100), sin fusionar. Sin migración.

## E-100 · Reactivar a un educando dado de baja
- Requisitos: RF-02, RNF-06. Pedido por el usuario el 2026-12-29.
- Botón «Reactivar» al editar a un educando dado de baja, con confirmación, para quien puede darlo de baja. Vuelve a los activos con sus
  fichas y sus vínculos, y a la sección que le toque por edad.
- La fecha de baja deja de escribirse a mano: la pone «Dar de baja» y la quita «Reactivar». Antes había que vaciarla.
- Estado: hecho el 2026-12-29 (rama `feat/E-100-reactivar-educando`, sobre la del E-99), sin fusionar. Sin migración.

## E-99 · Revisar desde Documentación y carpeta de dados de baja
- Requisitos: RF-04, RNF-06. Pedido por el usuario el 2026-12-29.
- **Aviso:** cambia lo decidido en E-89 («solo se ve y se descarga» y «solo educandos activos»). Lo decide el usuario.
- Los mismos botones que en Educandos: «correcto» y «pedir corrección» en fichas, circulares y autorizaciones de ausencia, para quien tiene
  `documentos.revisar`. Si la ficha recoge permisos, se piden al marcarla correcta (E-20).
- Cada carpeta dice cuántos documentos tiene por revisar.
- Carpeta «Dados de baja»: solo para ver y descargar la de cada uno. No entran en los ZIP de las secciones ni en los pendientes.
- Las actividades de cada educando, agrupadas por rondas.
- Estado: hecho el 2026-12-29 (rama `feat/E-99-revisar-documentacion`, sobre la del E-98), sin fusionar. Sin migración.

## E-98 · Botones del inventario en una fila
- Requisitos: RF-06, RNF-06. Pedido por el usuario el 2026-12-29.
- «Tabla» y «Plano» a la izquierda, y «Material y ubicaciones» y «Listas de material» a la derecha, en la misma fila. Las pestañas no se
  mueven al cambiar de una a otra. En el móvil, si no caben, bajan de línea.
- Estado: hecho el 2026-12-29 (rama `feat/E-98-botones-inventario`), sin fusionar. Sin migración.

## E-97 · Las reuniones, en el calendario de cada uno
- Requisitos: RF-07, RNF-06. Pedido por el usuario el 2026-12-29.
- **Aviso:** cambia lo decidido en E-63 y E-73 («las reuniones no salen en el calendario exportado»). El usuario decide que el `.ics` las
  lleve, para quien ya las ve en el calendario. Imprimir, HTML, CSV y JSON siguen sin ellas, porque se reparten a las familias.
- «Añadir a mi calendario» en cada reunión que está por venir, para monitores y comité: un `.ics` con fecha, hora y lugar.
- Aceptación: el `.ics` de un tutor no lleva reuniones; el de un monitor, sí; ninguno lleva puntos ni apartados.
- Estado: fusionado en `main` el 2026-12-29 (rama `feat/E-97-reuniones-ics`). Sin migración.

## E-96 · Exportar el calendario y los educandos
- Requisitos: RF-07, RF-01, RNF-06. Pedido por el usuario el 2026-12-29, tras enseñar la aplicación a un compañero.
- **Aviso:** cambia lo decidido en E-54 («los tutores no exportan»). El usuario decide que el calendario lo exporte cualquiera que lo vea,
  en el ordenador y en el móvil. Lo demás sigue pidiendo `informes.exportar`, que el tutor no tiene.
- Los monitores exportan la tabla de educandos, que ya ven entera. El comité no: solo ve a los suyos.
- Inventario y Facturas: los controles de exportar, a la altura del título. Debajo, las pestañas del inventario y «Nueva factura».
- Aceptación: un tutor exporta el mes y el trimestre desde el móvil y no ve «Exportar» en ninguna otra pantalla.
- Estado: fusionado en `main` el 2026-12-29 (rama `feat/E-96-exportar-calendario-educandos`). Sin migración.

## E-95 · Errores claros
- Requisitos: RF-01, RNF-03, RNF-06. Pedido por el usuario el 2026-12-29: no pudo crear un usuario y la aplicación no le dijo por qué.
- Un dato repetido, demasiado largo o no válido dice cuál es, junto a su campo, sin borrar lo escrito.
- Un fallo de la aplicación dice «Error del servidor», con un código que también queda en el registro del servidor.
- Decisión del usuario: sin guías nuevas en los formularios. Quedan fuera los `alert()` de las demás pantallas, que ya distinguen los errores
  del servidor porque el mensaje se prepara en `utilidades.js`.
- Aceptación: crear un usuario con el correo o el teléfono de otro lo dice; un 500 nunca llega vacío ni enseña detalles internos.
- Estado: fusionado en `main` el 2026-12-29 (rama `feat/E-95-errores-claros`). Sin migración.

## E-94 · Arreglos en el acceso, las exportaciones y las actas
- Requisitos: RF-07, RNF-03, RNF-06. Pedido por el usuario el 2026-12-28, tras revisar reuniones, exportaciones y pantallas de acceso.
- Acceso: 10 contraseñas mal en 15 minutos con la misma cuenta y desde la misma IP la bloquean 15 minutos (decisión del usuario). Se
  explica qué hacer si se olvida la contraseña.
- Exportar: cada archivo lleva el nombre de su pantalla y la fecha; el CSV no deja fórmulas; el correo del registro va en su columna; la
  tabla de educandos cabe en el HTML, y «Imprimir o PDF» se llama igual en todas partes.
- Inicio: los días que faltan se cuentan por días de calendario.
- Reuniones: la asistencia corregida se ve al momento, y en Actas se dice cuáles se están revisando.
- Álbum: el aviso enseña el contacto del grupo, si está puesto en Configuración.
- Estado: fusionado en `main` el 2026-12-28 (rama `feat/E-94-arreglos-acceso-exportacion`). Migración: `2026-12-intentos-acceso.sql`.

## E-93 · Arreglos tras revisar la aplicación
- Requisitos: RF-02, RF-03, RNF-03, RNF-06. Pedido por el usuario el 2026-12-28, tras revisar todo menos Configuración.
- Inicio de la familia: los pendientes ya no se limitan al mes en curso e incluyen las ausencias y las fichas por corregir; el
  calendario enseña los próximos tres meses (antes, el trimestre natural, que se quedaba vacío al final).
- Móvil: ya no sale «+ Nuevo» a quien no puede crear (Usuarios de los monitores y Registro de accesos).
- Fuera de plazo, la familia ve «Ver asistencia» en lugar de «+ Asistencia» o «Responder».
- Registro de accesos: nombres en lugar de números y códigos, y sin columnas que sobran.
- Borrar un evento borra también los archivos de sus circulares y ausencias, y antes avisa de cuántas son.
- Formularios: pulsar el nombre de un campo lleva al campo. «Inicio» y «Calendario» se llaman igual en ordenador y móvil.
- Fuera restos sin uso, y arreglada la prueba PSH-07.
- Estado: fusionado en `main` el 2026-12-28 (rama `feat/E-93-arreglos`). Sin migración.

## E-92 · Configuración al día
- Requisitos: RF-07, RNF-05. Pedido por el usuario el 2026-12-28, tras revisar Configuración.
- Se quitan los ajustes que no usaba nadie: formato del nombre, mostrar educandos sin sección, formatos de entrega e información del
  grupo (CIF, dirección, municipio, provincia, teléfono, correo y coordinador), y el menú «Módulos», siempre vacío.
- Se arregla: el tamaño máximo de archivos también vale para circulares y ausencias (eran 10 MB fijos); los días de la semana
  («MiéRcoles»); y las tablas de Documentos y listas, que se cortaban por la derecha.
- Textos: la política de privacidad dice que los monitores crean las cuentas de las familias (E-84), y el aviso de que no hay copias
  ya no habla de «cron».
- Estado: fusionado en `main` el 2026-12-28 (rama `feat/E-92-configuracion-al-dia`). Sin migración.

## E-91 · Ordenar el menú por bloques
- Requisitos: RF-07. Pedido por el usuario el 2026-12-28.
- Motivo: el editor del menú (Configuración) era una lista única y el menú va por bloques: había flechas que no cambiaban nada, no
  salían las entradas de Reuniones y los bloques no se podían mover.
- El editor tiene la forma del menú: primero lo que no tiene comisión y después cada bloque (comisiones, Reuniones y Aplicación). Las
  flechas mueven las entradas dentro de su bloque y los bloques enteros; al cambiar la comisión, la entrada pasa a su bloque.
- El orden de los bloques es solo del menú: el de las comisiones no cambia. Lo que no tiene comisión sigue siempre lo primero.
- Estado: fusionado en `main` el 2026-12-28 (rama `feat/E-91-orden-menu`). Sin migración.

## E-90 · Documentación, en la comisión Secretaría
- Requisitos: RF-07. Pedido por el usuario el 2026-12-28.
- La entrada «Documentación» del menú sale en el bloque de Secretaría, como Facturas en Tesorería e Inventario en Intendencia. Solo
  cambia el sitio: la siguen viendo los mismos (`documentos.ver_todos`). Se puede mover en Configuración.
- Decisión: las fichas de menor se usan para todos y cuáles se muestran se gestiona en Configuración; no se filtran por edad.
- Estado: fusionado en `main` el 2026-12-28 (rama `feat/E-90-documentacion-secretaria`). Sin migración.

## E-89 · Sección Documentación
- Requisitos: RF-04, RNF-03. Pedido por el usuario el 2026-12-27.
- Nueva entrada del menú para quien tiene `documentos.ver_todos` (monitores y administrador): secciones → educandos → sus fichas de
  inscripción y sus documentos de cada actividad, con la navegación de la galería. En el móvil, desde «Más».
- Solo se ve y se descarga: las carpetas las forma el servidor con los datos y no cambia cómo se guardan los archivos. Entregar y
  revisar sigue en Educandos.
- «Descargar fichas (ZIP)»: las fichas elegidas de una sección o de todas. «Descargar su carpeta (ZIP)»: todo lo de un educando.
  Con la contraseña opcional y la lista de lo que falta de E-88.
- Aceptación: tutor, 403; solo educandos activos; cada ficha vista y cada ZIP quedan en el registro.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-89-documentacion`). Sin migración.

## E-88 · Documentación de un evento en un ZIP
- Requisitos: RF-04, RNF-03. Pedido por el usuario el 2026-12-27. **Sustituye** el ZIP de circulares de E-22 (parte 2).
- Motivo: a cada acampada se lleva un pen por sección con la ficha sanitaria, la de inscripción y la circular de cada educando, y las
  fichas había que bajarlas una a una.
- En la asistencia de un evento, «Descargar documentación (ZIP)» pregunta qué incluir (las tres, marcadas), de qué sección y si se
  añade también a quien no asiste o no ha respondido (por defecto, solo quien asiste). Contraseña opcional (AES-256).
- Dentro: una carpeta por educando (y por sección, si son todas) y «Falta por entregar.txt», con lo que falta, lo que hay que corregir
  y quién no ha respondido. Con un solo tipo de documento, los archivos van sueltos, con el nombre del educando.
- Los datos de salud no se leen ni se muestran en la aplicación (decisión del usuario): la ficha sanitaria es un documento más.
- Aceptación: tutor, 403; solo educandos de la sección pedida; con contraseña no se lee nada sin ella; queda en el registro.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-88-zip-documentacion`). Sin migración.

## E-87 · Más libertad para los monitores y bloque «Aplicación» en el menú
- Requisitos: RF-01, RF-03, RF-04, RNF-03. Pedido por el usuario el 2026-12-27. **Cambia E-32** en dos puntos: el monitor ve a las
  familias en «Usuarios» y puede adjuntar una circular en su nombre.
- Asistencia: en la vista de un evento (ordenador y móvil), el monitor corrige la respuesta de un educando, también fuera de plazo,
  y adjunta la circular que la familia ha enviado por correo. Queda en el registro quién lo hizo. Permiso nuevo `asistencia.corregir`.
- La autorización de ausencia y las fichas las sigue entregando solo la familia (E-32).
- Usuarios: el monitor entra y ve solo a tutores y comité, con contacto y educandos, sin DNI ni domicilio. **Solo ver**: crear, editar
  y borrar sigue siendo del administrador.
- Menú: Usuarios y Registro de accesos van en un bloque fijo «Aplicación», el último. No pueden estar en una comisión.
- Aceptación: tutor, 403 en todo; el monitor no ve a otros monitores en esa pantalla ni el registro; el tutor sigue teniendo plazo.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-87-monitores`). Migración `2026-12-permisos-monitores.sql`.

## E-86 · Borrado definitivo de un educando por el administrador
- Requisitos: RF-02, RF-04, RNF-03. Pedido por el usuario el 2026-12-27. **Cambia E-38** (nadie podía borrar a un educando de baja)
  y añade una excepción al plazo de E-06.
- Motivo: un alta equivocada no se podía quitar y sus datos se guardaban 5 años.
- Dar de baja sigue igual. En el formulario de un educando **ya dado de baja**, quien tiene `conservacion.gestionar` (administrador)
  ve «Borrar definitivamente». A uno activo hay que darlo antes de baja.
- También si tiene actividad (decisión del usuario: se confía en el administrador), con un aviso más fuerte.
- Dice qué se pierde, ofrece borrar las cuentas que se quedan sin educandos (sin marcar) y pide escribir el nombre completo.
- Se borran también sus archivos. En `registro_accesos` queda quién y cuándo, sin el nombre del educando.
- Aceptación: monitor y tutor, 403; activo, 400; no se borra la cuenta de quien tiene otro educando u otro cargo; los vencidos y
  la ruta `borrar` siguen igual.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-86-borrar-educandos`). Migración `2026-12-borrar-educandos.sql` (solo la descripción del permiso).

## E-85 · Alta con ficha en el móvil
- Requisitos: RF-01, RF-02, RF-04, RNF-02, RNF-06. Pedido por el usuario el 2026-12-27. Amplía E-84.
- «Alta con ficha» junto a «Nuevo educando» en la pantalla Educandos del móvil, con los mismos pasos, permisos y reglas que E-84.
- La ficha se elige o se fotografía con la cámara. Se ve en imágenes en un desplegable, y al tocarla se amplía.
- Atrás pregunta antes de perder un alta a medias; si se dice que no, sigue abierta.
- Aceptación: a 390 px no se desborda; al terminar, la lista enseña al educando nuevo; el alta de escritorio sigue igual.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-85-alta-con-ficha-movil`). Sin migración.

## E-84 · Alta de un educando con su ficha de inscripción
- Requisitos: RF-01, RF-02, RF-04, RNF-03. Pedido por el usuario el 2026-12-27.
- En Educandos, «Alta con ficha»: se sube la ficha de inscripción, se revisa lo leído y, al confirmar, se crean el educando y las
  cuentas de sus tutores, se vinculan, se anotan los cuatro permisos y se archiva la ficha.
- Lee los campos del PDF de la FEV (`server/data/plantillas/ficha_inscripcion.campos.json`). Una ficha a mano, escaneada o en foto
  no tiene campos: se copia a mano en la misma pantalla. Sin IA ni reconocimiento de imágenes, como en E-20.
- Un tutor que ya tiene cuenta (segundo hijo) no se crea: se vincula, sin cambiar sus datos ni sus otros educandos. Se busca por DNI,
  email y teléfono; si solo coincide en parte, decide quien revisa.
- Un educando con el mismo DNI no se duplica; si está de baja, se puede reactivar.
- Decisiones del usuario (2026-12-27):
  - Lo usan administración y **monitores**. Por aquí un monitor crea cuentas, pero solo con el cargo de tutor; el resto de la gestión
    de usuarios sigue siendo de administración.
  - La ficha queda **revisada** al confirmar el alta. Es una excepción a E-32 (las fichas las entrega la familia) y a E-20 (los
    permisos se anotan al revisar): aquí quien confirma ya ha comprobado los datos y los permisos.
  - Se crean las cuentas de las dos personas de la ficha; se puede quitar una.
- Aceptación: nada se guarda sin confirmar y, si algo falla, no queda nada a medias; el tutor recibe 403; la contraseña provisional se
  enseña una sola vez y hay que cambiarla al entrar (E-52).
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-84-alta-con-ficha`). Sin migración.

## E-83 · Ver la contraseña al escribirla
- Requisitos: RNF-06. Pedido por el usuario el 2026-12-27.
- Un ojo dentro de cada campo de contraseña: acceso, cambio de contraseña, usuarios, álbum e instalador.
- Aceptación: empieza oculta y se oculta al enviar; no borra, no envía ni quita el foco; se usa con el teclado y dice qué hace.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-83-ver-contrasena`). Sin cambios en el servidor ni en la base de datos.

## E-82 · Tema claro u oscuro para cada persona
- Requisitos: RNF-06. Pedido por el usuario el 2026-12-27. Mismo sitio que el idioma (E-36).
- En «Mi cuenta», cada persona elige el del grupo, claro, oscuro o como el dispositivo. Vale en todos sus dispositivos.
- El modo oscuro de Configuración queda para quien no elija.
- Aceptación: se ve al elegirlo; al abrir con el oscuro no hay destello blanco; lo que elige uno no cambia a los demás.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-82-modo-oscuro-personal`). Migración `2026-12-tema-usuarios.sql`.

## E-81 · Las tareas por revisar, como puntos completos
- Requisitos: RF-07, RNF-03, RNF-06. Pedido por el usuario el 2026-12-27. Depende de E-66, E-69 y E-80.
- Cada tarea por revisar es un punto: respuestas antes de la reunión, y acta, conclusión, encuestas, archivos y tareas nuevas en ella.
- En lugar de tratado: hecha, sigue pendiente o ya no hace falta. Si se habla de ella y no se dice nada, sigue pendiente.
- Las que ya vienen hechas salen plegadas al final. En el PDF del acta van primero, con todo lo suyo.
- La nota de la revisión desaparece; las que había se siguen viendo.
- Aceptación: lo que no se decide pasa a la siguiente con sus respuestas y el acta vacía; la revisión de una tarea pedagógica no llega al comité.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-81-tareas-como-puntos`). Migración `2026-12-tareas-como-puntos.sql`.

## E-80 · Rastro de las tareas y pestaña Reunión
- Requisitos: RF-07, RNF-03, RNF-06. Pedido por el usuario el 2026-12-27. Depende de E-66 y E-67.
- Cada tarea lleva al acta de la reunión en la que se puso; si no está archivada, a la reunión.
- Al revisar una tarea se puede poner otra que sale de ella. El historial enseña la cadena: puesta, revisada, tarea nueva…
- En el móvil, monitores y comité tienen Reunión en la barra inferior. Su galería pasa a «Más». Las familias no cambian.
- Aceptación: el historial es el mismo desde cualquier tarea de la cadena; nada pedagógico llega al comité, ni por el identificador.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-80-rastro-tareas`). Migración `2026-12-tareas-rastro.sql`.

## E-79 · Pantallas al momento y menú minimizable
- Requisitos: RNF-02, RNF-06. Pedido por el usuario el 2026-12-27.
- Al volver a una pantalla sale lo último que se vio y se pone al día solo si ha cambiado. Sin parpadeo al cambiar de pantalla.
- La reunión anterior y la siguiente, el calendario, la galería, los puntos y las actas se piden antes de abrirlos.
- El menú no baja de su tamaño base; un botón abajo del todo lo deja solo con los iconos y se recuerda. Se quita la franja redimensionable
  de la izquierda.
- Aceptación: con 150 ms de retraso de red, volver a una pantalla o pasar de reunión tarda menos de 60 ms; lo cambiado por otra persona
  aparece solo; una respuesta que llega tarde no se pinta encima de otra pantalla.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-79-rapidez-y-menu`). Sin migración.

## E-78 · Votar al marcar y PDF directos
- Requisitos: RF-04, RF-07, RNF-06. Pedido por el usuario el 2026-12-27, después de E-69. Cambia lo decidido en E-77.
- En una encuesta el voto se envía al marcar la opción. En una anónima de una opción se pregunta antes, porque no se puede cambiar; en una
  anónima de varias queda el botón «Votar», para poder marcarlas todas.
- «Ver los puntos» y «Ver el acta» abren el PDF en otra pestaña. Quien ve lo pedagógico tiene al lado «Versión del comité».
- Aceptación: marcar varias opciones seguidas deja el último voto; el comité solo recibe su versión.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-78-voto-directo-y-pdf`). Sin migración.

## E-77 · Puntos y actas: verlos en la aplicación y descargarlos en PDF
- Requisitos: RF-04, RF-07, RNF-06. Pedido por el usuario el 2026-12-27. Depende de E-67.
- «Ver los puntos» y «Ver el acta» abren una hoja en la aplicación con el aspecto del PDF del acta, y desde ella se descarga el PDF.
- En Puntos salen también las reuniones sin empezar, para llevar el orden del día.
- Quien ve lo pedagógico elige entre la versión completa y la del comité. El comité solo recibe la suya.
- El PDF de los puntos se crea al pedirlo y no se guarda.
- Aceptación: la hoja de un acta dice lo mismo que su PDF, también en las versiones anteriores; nada pedagógico llega al comité.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-77-hoja-puntos-actas`). Migración `2026-12-actas-contenido.sql`.

## E-76 · Índice en Configuración
- Requisitos: RNF-02, RNF-03, RNF-06. Pedido por el usuario el 2026-12-27: Configuración tenía 24 cajas seguidas.
- Las cajas se reparten en siete grupos con un índice, y se ve un grupo cada vez: Mi cuenta, El grupo, Personas y permisos, Reuniones,
  Documentos y listas, Álbum y privacidad, Datos y copias.
- En el móvil sale primero la lista de grupos; al pulsar uno se entra en él y Atrás vuelve a la lista.
- Cambiar de grupo no pierde lo que esté sin guardar, y el índice señala dónde está.
- Cada caja mantiene su contenido, su botón Guardar y sus permisos. Quien solo tiene «Mi cuenta» no ve el índice.
- Aceptación: están las mismas cajas que antes, cada una en un solo grupo; salir de Configuración sin guardar sigue avisando.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-76-indice-configuracion`). Sin migración.

## E-75 · Interfaz de Reuniones
- Requisitos: RF-07, RNF-02, RNF-06. Pedido por el usuario el 2026-12-27, después de E-67.
- Se hizo por rondas: el usuario lo iba probando en el servidor del grupo y pedía los cambios. Cerrado por él el 2026-12-27.
- Primera ronda:
  - la lista de puntos ocupa menos y solo dice el título y quién lo ha puesto; el texto de los puntos ocupa más;
  - se ven todos los puntos a la vez, sin tener que pulsar en la lista para cambiar;
  - el administrador puede borrar reuniones pasadas, con sus puntos y sus actas.
- Segunda ronda:
  - los puntos pedagógicos y los que son para todos se distinguen en el índice, sin usar verde, rojo ni amarillo, que en el grupo ya
    significan otra cosa. No hay un tercer tipo «a criterio del responsable»;
  - una tarea se da a los cargos del grupo (Dinero en efectivo, Gestión de material…), no a los de la aplicación (Monitor…).
- Tercera ronda:
  - los cuadros de acta, conclusión y respuesta empiezan con una línea y crecen al escribir;
  - los botones de cada punto son los redondos de un icono de Documentación, con su leyenda.
- Quinta ronda:
  - «Crear reunión» va arriba, en la línea del título, fuera de la reunión que se está viendo;
  - los apartados que salen siempre se cambian en Configuración (solo el administrador; cambia lo decidido en E-63). Desde una reunión
    se añaden los suyos y se quitan de ella los de siempre, sin afectar a las demás;
  - el punto pulsado en el índice sigue señalado, y cada apartado se separa con un título más grande.
- Sexta ronda, con la que se cierra: «Añadir punto» va en la tarjeta de la reunión, el último de sus botones; quien toma el acta o
  participa solo ve ese.
- Aceptación: con todos los puntos a la vista no se pierde lo que se está escribiendo aunque otra persona añada o mueva uno; borrar
  una reunión no deja ningún PDF; un punto que ha pasado por dos reuniones se conserva en la otra.
- Estado: hecho y fusionado en `main` el 2026-12-27 (sexta ronda: rama `feat/E-75-ronda-6`). Primera ronda fusionada en `main` el 2026-12-27 (rama `feat/E-75-interfaz-reuniones`). Migración
  `2026-12-permiso-borrar-reuniones.sql`. Segunda ronda fusionada en `main` el 2026-12-27 (rama `feat/E-75-ronda-2`), sin migración. Tercera ronda fusionada en `main` el 2026-12-27 (rama `feat/E-75-ronda-3`), sin migración. Cuarta ronda (botones, índice y cabecera de la reunión) fusionada en `main` el 2026-12-27 (rama `feat/E-75-ronda-4`), sin migración. Quinta ronda fusionada en `main` el 2026-12-27 (rama `feat/E-75-ronda-5`). Migración `2026-12-apartados-quitados.sql`.

## E-74 · Moverse entre reuniones
- Requisitos: RF-07, RF-03, RNF-02. Pedido por el usuario el 2026-12-27, antes de E-66.
- Lo que se pide:
  - Al cambiar de reunión nada se mueve de sitio: cada parte tiene un tamaño inicial fijo y solo crece si hay mucha información.
  - En lugar de los botones de «Otras reuniones», flechas a los lados para ir a las pasadas, la actual y las futuras, con efecto de
    deslizamiento. El mismo efecto en el calendario.
  - Los botones de asistencia se distinguen de los demás.
- Hecho: flechas (y el dedo, en el móvil) por todas las reuniones en orden de fecha, con una etiqueta que dice cuál se está viendo y un
  enlace para volver a la próxima o a la que está en curso. «Voy / No voy» y los papeles son un selector de una sola pieza. El
  calendario y la agenda ocupan siempre seis semanas.
- Aceptación: pasar de una reunión con respuestas a otra sin ellas no mueve nada; con «reducir movimiento» no se desliza.
- Estado: fusionado en `main` el 2026-12-27 (rama `feat/E-74-moverse-entre-reuniones`). Sin migración.

## E-52 · Cambio de contraseña por el propio usuario (propuesta, sin empezar)
- Requisitos: RF-01 (usuarios), RNF-03 (seguridad). Pedido por el usuario el 2026-12-22, al hacer E-10. Apartados de la
  memoria afectados: 2.5 (RF-01), 2.6 (RNF-03) y el apartado de seguridad.
- Hoy solo cambia contraseñas quien tiene `usuarios.gestionar` (tabla de usuarios, `superapi.php`): ningún usuario puede
  cambiar la suya, y la que pone el administrador al crear la cuenta se queda para siempre.
- Lo que se pide:
  - Cada usuario cambia su propia contraseña cuando quiera, escribiendo la actual y la nueva dos veces. Se aplica la misma
    política que hoy (`validarContrasena()`, longitud mínima de Configuración). El servidor toma el usuario de la sesión,
    nunca de la petición.
  - Contraseña provisional: cuando el administrador crea una cuenta o le pone una contraseña nueva, el usuario tiene que
    cambiarla al entrar. Columna nueva en `usuarios` (por ejemplo `debe_cambiar_contrasena`), con su migración.
  - Mientras tenga la provisional, el servidor no le deja hacer nada más: igual que con la política de privacidad (E-37),
    `exigirUsuario()` responde 403 con un código propio y el cliente lo lleva a la pantalla de cambio, en la web y en el
    móvil (E-48).
  - La nueva no puede ser igual que la provisional.
- Decisiones del usuario (2026-12-22):
  - Se cambia en un apartado nuevo «Mis preferencias» de Configuración, la configuración de cada usuario. Esto adelanta
    una parte de E-36 parte 2: el botón «Configuración» pasa a verlo todo el mundo, tutores incluidos, y los apartados
    de ahora siguen exigiendo sus permisos, en el cliente y en el servidor. E-36 añadirá después el idioma en ese
    mismo apartado.
  - La migración no marca a los usuarios que ya existen: solo las cuentas nuevas y las contraseñas que ponga el
    administrador a partir de ahora. Así, los usuarios de prueba y de ejemplo siguen entrando como hasta ahora.
  - Al cambiar la contraseña se cierran las demás sesiones abiertas de ese usuario, pero no la que la cambia. Como
    las sesiones de PHP son ficheros y no se pueden recorrer, se guarda en `usuarios` cuándo se cambió la contraseña
    y `exigirUsuario()`, que ya recarga los permisos en cada petición, cierra cualquier sesión iniciada antes.
  - Registro (lo decide Claude Code, a petición del usuario): cada cambio queda en `registro_accesos` (acción
    `cambiar_contrasena`, recurso `cuenta`, quién, cuándo e IP), tanto si lo hace el propio usuario como si es el
    administrador. La contraseña no se guarda nunca. Como la política de privacidad describe lo que guarda ese
    registro, hay que ampliar el texto y publicar una versión nueva (E-37).
- Hecho (2026-12-22): tabla `usuarios_contrasena` en lugar de columnas en `usuarios` (aprobado por el usuario): la tabla
  de usuarios es genérica y unas columnas nuevas saldrían en su formulario, su lista y las exportaciones. Sin fila = la
  contraseña no es provisional, así que los usuarios que ya existen (y los que crean las pruebas directamente en la base)
  no cambian nada. Ruta nueva `api/cuenta.php`, pantalla `contrasena.html` y «Mis preferencias» en Configuración. Los
  scripts de ejemplo quitan la marca a sus cuentas al entrar. El texto de la política ya cita los cambios de contraseña,
  pero la versión nueva la publica el administrador desde Configuración. Pruebas CTR-01 a CTR-12 y MAN-119 a MAN-122.
- Aceptación: un usuario recién creado entra, solo puede ir a la pantalla de cambio y, si llama a otra API, recibe 403;
  tras cambiarla usa la aplicación con normalidad; si el administrador le pone otra, se le vuelve a pedir; cambiar la
  propia exige la actual correcta; nadie puede cambiar la de otro sin `usuarios.gestionar`; pruebas automáticas nuevas.
- Estado: fusionado en `main` el 2026-12-22 (rama `feat/E-52-cambio-contrasena`). Migración `2026-12-cambio-contrasena.sql`,
  ya aplicada en la base local. Falta la prueba manual (MAN-119 a MAN-122) y publicar la versión nueva de la política.
  Corrección del 2026-12-22 (en `main`, a petición del usuario): la contraseña que rellena el navegador en «Contraseña
  actual» ya no cuenta como cambio sin guardar al salir de Configuración.

## E-53 · Avisos push
- Requisitos: RF-03 (eventos y asistencia), RNF-06 (usabilidad). Resultados de aprendizaje: Programación multimedia y
  dispositivos móviles, RA2. Decidido por el usuario el 2026-12-22, al hacer E-19: va justo después.
- Motivo: los avisos de E-19 solo llegan con la aplicación abierta o en segundo plano. Para que lleguen al móvil con la
  aplicación cerrada (se abre un plazo, se acerca una entrega), el servidor tiene que enviarlos: Web Push.
- Hecho:
  - Claves VAPID (RFC 8292) generadas una vez con `server/herramientas/generar-claves-vapid.php` y guardadas fuera del
    repositorio, en `credenciales.php` (`INGERIAR_VAPID_PUBLICA`, `_PRIVADA`, `_CONTACTO`).
  - Suscripción del navegador con `PushManager.subscribe()` al activar las notificaciones en «Mis preferencias». Tabla
    `suscripciones_push` (migración `2026-12-avisos-push.sql`); se borran las que el servicio de push da por caducadas.
  - Script de `cron` cada 15 minutos (`server/push/enviar-avisos.php`, como `www-data`) que calcula los avisos de cada
    usuario suscrito con `Avisos.php` y envía los que no estén en `avisos_enviados`. `--probar=<correo>` manda uno de
    prueba.
  - En `sw.js`, el evento `push` muestra la notificación; el `notificationclick` de E-19 abre la aplicación.
  - Política de privacidad ampliada (la suscripción se guarda en el servidor; el aviso pasa cifrado por el servicio de
    push del navegador) y `docs/DEPENDENCIAS.md` §2.10 (librería, claves y cron).
- Decisiones:
  - **Cambio sobre lo previsto (decisión del usuario, 2026-12-22):** el cifrado (RFC 8291) y la firma no se hacen a mano
    con `openssl`, sino con la librería `minishlink/web-push` instalada con Composer, que se ve en Programación
    multimedia y dispositivos móviles y en Desarrollo de interfaces. Es la primera librería del proyecto y es opcional:
    sin ella, sin las extensiones (`mbstring`, `curl`; `gmp` recomendada) o sin claves, la aplicación sigue con las
    notificaciones locales de E-19.
  - Solo se aceptan suscripciones `https` de los servicios de push de Google, Mozilla, Apple y Microsoft, para que el
    servidor no se pueda usar para llamar a otras direcciones (SSRF).
  - Al suscribirse, los avisos que el usuario ya tiene se dan por enviados, para que no le lleguen todos de golpe.
  - Un dispositivo es de una sola cuenta: si entra otra persona en el mismo móvil, la suscripción pasa a la suya. Al
    salir, el dispositivo se da de baja.
  - Con push activo, el dispositivo no muestra también las notificaciones locales, para que no salgan dos veces.
- Límites: necesita HTTPS (o `localhost`) y que el móvil tenga internet; en iPhone y iPad solo con la aplicación instalada
  (iOS 16.4 o posterior).
- Pruebas: PSH-01 a PSH-06 (automáticas) y MAN-132 a MAN-134 (en el móvil).
- Estado: fusionado (rama `feat/E-53-avisos-push`, fusionada en `main` el 2026-12-22).

## E-54 · Los tutores no exportan
- Requisitos: RF-07 (dashboard, exportación y configuración), RF-01 (roles). Pedido por el usuario el 2026-12-22.
- **Cambiado en E-96 (2026-12-29):** el calendario lo exporta cualquiera, y los educandos, también los monitores.
- **Aviso:** RF-07 incluye la exportación sin distinguir cargos; desde E-54 los tutores no la tienen. El usuario lo
  decidió así.
- Hecho:
  - Permiso nuevo `informes.exportar` en `schema.sql`, `semillas/roles-permisos.sql` y la migración
    `2026-12-permiso-exportar.sql`. Lo tienen el administrador, el monitor y comité; el tutor no. Tesorería no lo lleva
    porque es un cargo adicional y se suma al básico. Se puede cambiar en Configuración → «Cargos y permisos».
  - Sin el permiso no se muestran los controles de exportar en ninguna pantalla: dashboard, calendario (también el
    `.ics` y el periodo), asistencia de un evento, facturas, inventario y tablas genéricas.
    `IngeriarExportacion.crearControles()` devuelve un fragmento vacío y los demás sitios lo comprueban antes de
    añadir los controles.
- Decisiones:
  - No hay comprobación en el servidor porque no hay nada que proteger: la exportación se hace en el navegador con los
    datos que el usuario ya ve, que el servidor ya filtra. La exportación completa (`servicios/salida.php`) sigue con
    `copia.descargar`.
  - La lista de material del inventario no cambia: se imprime con `inventario.gestionar`, que el tutor no tiene.
  - Las tablas genéricas siguen pidiendo además `configuracion.gestionar` (solo el administrador), como antes.
- Pruebas: EXP-01 y EXP-02 (automáticas); COM-03 y COM-04 cambian (comité tiene un permiso más que el tutor);
  MAN-175 y MAN-176.
- Estado: fusionado (rama `feat/E-54-exportar-sin-tutores`, fusionada en `main` el 2026-12-22).

## E-55 · La configuración del grupo, fuera del código
- Requisitos: RNF-03, RNF-04, RNF-05. Pedido por el usuario el 2026-12-24. Es corto y va antes de poner Ingeriar en
  marcha con Docker.
- Motivo: lo que se guarda en Configuración (nombre, colores, logo, plazos, contraseñas) se escribe en
  `server/data/config.php`, que está dentro del código y versionado en un repositorio público. Tiene tres problemas:
  - en un contenedor, cada actualización del código volvería a poner los valores de fábrica;
  - la copia de seguridad (`server/copias/copia.php`) guarda la base de datos y `storage/`, pero **no este archivo**: al
    restaurar se pierde la configuración;
  - los datos del grupo (CIF, dirección, teléfono) pueden acabar en un commit por descuido.
- Qué hay que hacer:
  - La configuración guardada pasa a `storage/configuracion/config.json`, que ya está en `.gitignore` y entra en las
    copias.
  - `server/data/config.php` se queda como valores de fábrica. La aplicación ya no lo modifica ni necesita permiso de
    escritura sobre él.
  - Leer y guardar se escribe una sola vez. Hoy leen el archivo por su cuenta `comun.php`, `superapi.php`, `pwa.php`,
    `privacidad.php`, `idioma.php`, `contrasenas.php`, `permisos.php`, `album.php` y `CircularEvento.php` (buscar por si
    falta alguno).
  - Si no existe el archivo guardado, se usan los valores de fábrica. Si le falta una clave, se toma de ellos.
  - El guardado es atómico: archivo temporal y `rename`, como en `AlmacenJson`.
  - En una instalación que ya funciona no se pierde nada: documentar cómo pasar su `config.php` modificado a `storage/`
    antes de actualizar el código, o hacerlo con un script de migración que se pueda repetir.
  - Actualizar `Dependencias.php` (carpetas con escritura), las pruebas que tocan `config.php` y `docs/DEPENDENCIAS.md`.
- Aceptación:
  - Guardar en Configuración no cambia ningún archivo versionado: `git status` queda limpio.
  - La configuración y el logo siguen ahí después de sustituir todo el código y conservar solo `storage/` y la base de
    datos.
  - Una copia hecha con `copia.php` y restaurada en una base y una carpeta vacías recupera también la configuración.
  - Sin archivo guardado, la aplicación, el login y el instalador funcionan con los valores de fábrica.
  - Las pruebas que ya hay siguen pasando.
- Hecho el 2026-12-24 en la rama `feat/E-55-configuracion-persistente`:
  - `server/data/configuracion.php`: `leerConfiguracion()` (lo guardado y, para lo que falte, los valores de fábrica) y
    `guardarConfiguracion()` (solo las claves que cambian, sobre lo guardado en ese momento, con `flock`, temporal y
    `rename`). Las trece lecturas sueltas (en nueve archivos) y el guardado de `superapi.php` la usan.
  - `server/data/config.php` sale de `Dependencias::ESCRITURA`.
  - `server/herramientas/migrar-configuracion.php` (repetible; `--desde`, `--storage`, `--sobrescribir`) y los pasos en
    `docs/DEPENDENCIAS.md` §4.1.
  - Pruebas CFG-01 a CFG-07 y CPS-09; las que guardaban `config.php` guardan ahora `config.json`.
- Decisiones (2026-12-24):
  - Se escriben solo las claves que cambian: así dos administradores que guardan apartados distintos a la vez no se
    pisan (E-18), y un valor de fábrica nuevo llega a quien no lo había cambiado.
  - No se reutiliza la clase `AlmacenJson`: sus errores llaman a `texto()`, que lee la configuración, y con el bloqueo
    puesto el proceso se esperaba a sí mismo. Misma técnica, en `configuracion.php`.
  - Si lo guardado está dañado se usan los valores de fábrica (la aplicación y el acceso siguen funcionando) y guardar
    falla sin sobrescribirlo.
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-55-configuracion-persistente`). La instalación local
  necesita lanzar `migrar-configuracion.php` antes de recibir este código.

## E-56 · Puesta en marcha con Docker y Cloudflare Tunnel
- Requisitos: RNF-01, RNF-03, RNF-04, RNF-05. Pedido por el usuario el 2026-12-24. Va después de la corrección de
  `mbstring` (rama `feat/E-29-mbstring`) y de E-55.
- Motivo: Ingeriar se aloja en el servidor físico del grupo, que está en casa del usuario, con un dominio propio (decisión
  del usuario, 2026-12-23). En ese servidor habrá más aplicaciones. Una será Fogata, la app de reuniones, que usará la API
  de Ingeriar (E-31). El objetivo es que añadir después Fogata, o actualizar Ingeriar, no obligue a rehacer el montaje ni
  haga perder datos.
- Direcciones:
  - Cada aplicación tiene su propio nombre, por ejemplo `ingeriar.<dominio>` y `fogata.<dominio>`. Ingeriar va en la raíz
    del suyo, con `DocumentRoot` en `public/`.
  - **Reserva para Fogata; ahora no se monta.** Su nombre servirá sus archivos y, además, enviará solo `/api/reuniones/`
    al contenedor de Ingeriar. Así el navegador ve un único origen: no hacen falta accesos cruzados (CORS) ni una cookie
    compartida. Basta con que la red de Docker y el túnel permitan añadirlo. Anotarlo en E-31.
  - El dominio no se escribe en el código.
- Contenedores:
  - Tres servicios: Ingeriar (Apache con PHP), MySQL 8.4 y `cloudflared`. Versiones fijadas, nunca `latest`, y reinicio
    automático.
  - PHP 8.2 o posterior con todas las extensiones de `docs/DEPENDENCIAS.md`, también las opcionales (`zip`, `curl`,
    `mbstring`, `gmp`), `pdftoppm` y `vendor/` instalado con `composer.lock`.
  - `mysqldump` y `mysql` compatibles con MySQL 8.4. La imagen oficial de PHP se basa en Debian, cuyo cliente es el de
    MariaDB: comprobar una copia **y su restauración**, no solo que el programa exista.
  - MySQL no publica ningún puerto fuera de Docker. Ingeriar, como mucho, en `127.0.0.1`. No se abren puertos en el
    router.
  - La aplicación se conecta con `ingeriar_app`, nunca con `root`, y solo tiene permisos sobre su base.
  - Misma zona horaria, `Europe/Madrid`, en PHP (`date.timezone`) y en MySQL. El código compara fechas con `NOW()`.
- Lo que tiene que sobrevivir: al borrar y volver a crear los contenedores se conservan, en volúmenes o carpetas del
  servidor, los datos de MySQL, `storage/` entera (archivos subidos, inventario y configuración) y `copias/`. `www-data`
  puede escribir en `storage/` y `copias/`. El código va dentro de la imagen y no se modifica en marcha.
- Detrás de Cloudflare:
  - **IP real.** `REMOTE_ADDR` tiene que ser la de la persona: `mod_remoteip` con `CF-Connecting-IP`, y solo si la
    petición viene de la red del túnel. Sin esto, el bloqueo del álbum y el registro de accesos ven a todos con la misma IP.
  - **HTTPS.** Cloudflare termina el HTTPS y Apache recibe HTTP. PHP tiene que ver `$_SERVER['HTTPS']` cuando el proxy lo
    indica (`X-Forwarded-Proto`), o la cookie de sesión sale sin `Secure`. Se resuelve en Apache, sin tocar `sesion.php`.
  - **Tamaño.** Cloudflare admite hasta 100 MB por petición en los planes Free y Pro. Ajustar `upload_max_filesize`,
    `post_max_size` y `max_file_uploads` por debajo y de forma coherente con «Tamaño máximo de archivos».
- Claves:
  - Contraseñas de MySQL nuevas (la de desarrollo está en el historial público), `INGERIAR_COPIAS_CLAVE`,
    `INGERIAR_TOKEN_INSTALACION`, claves VAPID y token del túnel. Van en un archivo del servidor fuera del repositorio. En
    git, solo una plantilla sin valores.
  - `.dockerignore` deja fuera `credenciales.php`, el archivo de claves, `storage/`, `copias/` y `.git`: ninguna clave ni
    dato real queda dentro de la imagen.
  - **El instalador no puede quedar abierto en internet.** Se instala y se crea el administrador antes de conectar el
    túnel, y además con `INGERIAR_TOKEN_INSTALACION`.
- Tareas periódicas:
  - La copia diaria y los avisos push cada 15 minutos (`docs/DEPENDENCIAS.md`, 2.9 y 2.10) se ejecutan como `www-data` y
    con las mismas claves. Ojo: `cron` dentro de un contenedor no recibe las variables de entorno.
  - Las copias van cifradas. Decisión del usuario (2026-12-26): se pasan a un disco duro externo conectado al servidor, que
    luego se desconecta y se guarda; no se usa el Drive, por espacio. Hasta comprar el disco, un pendrive. La clave se
    guarda aparte.
- Actualizar (decisión del usuario, 2026-12-26): con un script lanzado a mano (copia, bajar `main`, imagen nueva,
  migraciones y comprobación). No se actualiza solo con cada cambio de GitHub.
- Guía: un documento corto, `docs/DESPLIEGUE.md`, con las órdenes para el primer arranque, los pasos en Cloudflare,
  actualizar (copia, imagen nueva, migraciones pendientes en orden y comprobación), volver atrás y restaurar una copia en
  un servidor vacío.
- Fuera de este encargo:
  - Montar Fogata y hacer la API de E-31.
  - Meter datos reales. Antes, la política de privacidad tiene que nombrar a Cloudflare, por donde pasa el tráfico
    descifrado. El texto lo decide el usuario.
- Aceptación:
  - `comprobar-servidor.php`, dentro del contenedor y como `www-data`, no da ningún FALTA ni AVISO.
  - Se crea un evento, se sube una foto y se cambia el color del grupo. Se borran los contenedores, sin los volúmenes, y
    se vuelven a crear: sigue todo.
  - Desde el móvil con datos, sin la wifi de casa: se entra por HTTPS, la cookie lleva `Secure`, la aplicación se
    instala y el registro de accesos muestra la IP del móvil.
  - Una cabecera `CF-Connecting-IP` inventada desde otro contenedor o desde el propio servidor no cambia la IP
    registrada, salvo que venga del túnel.
  - `/server/data/config.php` y `/storage/` no se pueden abrir desde internet.
  - Una hora creada en la aplicación coincide con la hora local.
  - Se hace una copia y se restaura en una base y una carpeta vacías, con sus archivos y su configuración.
  - Se ensaya una actualización con una migración de prueba, sin perder datos.
  - Las pruebas automáticas pasan contra una base de pruebas en contenedores, nunca contra la de producción.
- Hecho el 2026-12-26 en la rama `feat/E-56-docker`: `compose.yaml`, `docker/` y `docs/DESPLIEGUE.md`. Probado en el
  servidor con datos ficticios y sin abrirlo a internet. Hay un cuarto contenedor, `tareas`, con la misma imagen, para la
  copia diaria y los avisos.
- Falta, con la instalación de verdad: el dominio y el túnel, la prueba desde el móvil sin la wifi de casa (MAN-185) y el
  disco externo (MAN-186).
- Estado: fusionado en `main` el 2026-12-26 (rama `feat/E-56-docker`).

## Anotaciones sobre encargos anteriores (2026-11-23)
- **E-13 (nota):** un educando mayor de edad que quiera gestionar sus propios documentos tiene una cuenta de tutor vinculada a
  su propia ficha (`usuarios_educandos`, que ya permite varios tutores). No hay cambios de código. El grupo decide si el
  educando deja o no que sus padres sigan viendo su ficha, y en ese caso se borra la relación de las cuentas de sus padres. La
  cuenta de tutor se crea a mano para quien quiera autogestionarse, y el paso a mayor de edad lo gestiona un scouter a mano.
- **E-14 y E-16:** `autorizacion_ausencia` sale de las fichas permanentes (E-21).
- **E-15:** el rediseño del inventario sigue aparcado; en móvil se usan los botones (E-25).
- **E-19:** el usuario confirma (2026-11-23) que la PWA cuenta como el desarrollo móvil del proyecto. Se empieza después de E-25.
- Orden propuesto: E-24, E-23, E-20, E-21, E-28, E-22, E-26 y E-25, y después E-19. E-27 se va haciendo poco a poco, sin fecha.

## Observaciones de Claude Code (2026-12-09)
Resueltas por el usuario el mismo día: ver las decisiones del 2026-12-09 en E-21, E-22, E-24, E-26 y E-28.
- **E-21:** hace falta una migración que ponga `activo = FALSE` en `autorizacion_ausencia` en las bases ya instaladas, porque `INSERT IGNORE` no cambia las filas existentes (`schema.sql:336`).
- **E-24:** `usuarios.telefono` es `NOT NULL UNIQUE`; dos tutores no pueden compartir teléfono, ni un educando mayor con cuenta propia usar el de sus padres.
- **E-24 / E-28:** `educandos.DNI` es `CHAR(9) NOT NULL UNIQUE` y va en mayúsculas; el nuevo campo de usuarios debería llamarse igual. Además, muchos educandos de 5 a 13 años no tienen DNI.
- **E-28:** `eventos` no tiene `provincia` y `usuarios_educandos` no tiene `relacion`.

## Resultados de aprendizaje: notas para la memoria (2026-11-18)

Decisiones del usuario sobre qué RA se justifican con el proyecto (no es obligatorio cubrirlos todos):

- **Programación multimedia y dispositivos móviles**
  - RA1 y RA2 (móviles): con la PWA del E-19, cuando se haga.
  - RA3 (contenidos multimedia): con la galería existente (E-03, E-17 y la mejora de miniaturas): subida de imágenes con
    comprobación del tipo real (`finfo`), miniaturas generadas en el navegador con `createImageBitmap`, `OffscreenCanvas`
    y un grupo de Web Workers, visor con teclado, vistas previas de PDF convertidos a imagen con `pdftoppm` e imágenes
    de ejemplo generadas en PHP sin librerías. Riesgo: si el profesor exige audio o vídeo, la ampliación más pequeña
    sería admitir vídeos cortos en la galería. Pendiente de confirmar.
  - RA4 y RA5 (motores de juegos): **no se cubren** (decisión del usuario).
- **Programación de servicios y procesos**
  - Concurrencia: grupo de Web Workers de las miniaturas (registro del 2026-11-18) y bloqueo de ficheros con `flock`
    en el inventario (E-04). Falta confirmar a qué RA corresponde.
  - RA3 (comunicación en red con sockets): E-72, servidor de WebSockets en Python y avisos por TCP desde PHP. Falta
    confirmar que cubre el RA. Antes se habían propuesto: un
    servidor WebSocket propio en PHP (`stream_socket_server` y `stream_select`) para avisos en tiempo real (asistencias
    del sábado, estados de facturas, plazos abiertos), o el envío de las copias de seguridad a un servidor de copias
    externo por TCP con un protocolo propio (cabecera, hash SHA-256 y confirmación). También se valoraron el envío de
    avisos por correo hablando SMTP con sockets y una comprobación del estado de los servicios.
