# Plan de pruebas

Pruebas funcionales y de permisos de Ingeriar (encargo E-07). Hay dos tipos:

- **Automáticas**: las repite el script `server/pruebas/pruebas.php` por HTTP contra la aplicación en marcha.
- **Manuales**: comprueban la interfaz en el navegador. Se marcan a mano con el resultado y la fecha.

Cuando se añada una funcionalidad, se añaden sus pruebas aquí y, si se puede, al script.

## Cómo ejecutar las pruebas automáticas

1. Preparar una base de datos **de pruebas** con `server/data/schema.sql` (el script necesita los catálogos
   iniciales de `secciones` y `tipos_evento`). No hace falta cargar `demo.sql`.
2. Tener la aplicación accesible por HTTP (Apache o `php -S localhost:8000 -t public`).
3. Desde la raíz del proyecto, con las mismas variables de entorno de base de datos que usa Apache:

```bash
INGERIAR_DB_PASSWORD=... php server/pruebas/pruebas.php http://localhost:8000 --confirmar
```

- `--confirmar` es obligatorio: el script crea y borra datos (usuarios `@pruebas.ingeriar.test`, un educando y
  dos eventos «Prueba automática…») y los elimina al terminar, aunque una prueba falle.
- `--markdown` imprime además la tabla de resultados para copiarla en este documento.
- Devuelve el código de salida 0 si todas las pruebas se superan y 1 si alguna falla.
- Solo se ejecuta desde la línea de comandos: desde el navegador responde 403.

Usuarios que crea el script: un administrador, un scouter, un tutor con un educando de la sección tropa,
un usuario con la contraseña antigua en sha256 y otro con la contraseña guardada en claro.

## Pruebas automáticas

Entorno de la última ejecución (2026-12-09): MySQL 8.4.13 en una instancia de pruebas aparte (puerto 3399, nunca la
base local), PHP 8.5.4 con su servidor integrado, base creada con `schema.sql` y `demo.sql`. La columna Fecha indica
cuándo se superó cada prueba por primera vez; todas se volvieron a superar el 2026-12-09.

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| AUT-01 | Login con contraseña correcta | RF-01 | Superada | 2026-11-16 |
| AUT-02 | Login con contraseña incorrecta → 401 | RF-01, RNF-03 | Superada | 2026-11-16 |
| AUT-03 | Login con email inexistente → 401 (mismo mensaje) | RNF-03 | Superada | 2026-11-16 |
| AUT-04 | Login sin datos → 400 | RF-01 | Superada | 2026-11-16 |
| AUT-05 | Login por GET → 405 | RNF-03 | Superada | 2026-11-16 |
| AUT-06 | Usuario con sha256 antiguo entra y queda migrado a `password_hash` | RNF-03 | Superada | 2026-11-16 |
| AUT-07 | Contraseña guardada en claro no da acceso → 401 | RNF-03 | Superada | 2026-11-16 |
| AUT-08 | API sin sesión → 401 | RNF-03 | Superada | 2026-11-16 |
| AUT-09 | Diez contraseñas mal en 15 minutos bloquean esa cuenta desde esa IP → 429; otra cuenta entra (E-94) | RNF-03 | Superada | 2026-12-28 |
| AUT-10 | Un correo que no existe se bloquea igual y no se guarda; una contraseña nueva quita el bloqueo (E-94) | RNF-03 | Superada | 2026-12-28 |
| CON-01 | Alta con contraseña de menos de 8 caracteres → 400 | RF-01, RNF-03 | Superada | 2026-11-16 |
| CON-02 | Alta con contraseña solo de letras → 400 | RF-01, RNF-03 | Superada | 2026-11-16 |
| CON-03 | Alta sin contraseña → 400 | RF-01 | Superada | 2026-11-16 |
| CON-04 | Alta válida guarda un hash de `password_hash` | RNF-03 | Superada | 2026-11-16 |
| CON-05 | Editar sin contraseña conserva la actual | RF-01 | Superada | 2026-11-16 |
| CON-06 | La tabla usuarios no envía contraseñas (administrador) | RNF-03 | Superada | 2026-11-16 |
| CON-07 | La tabla usuarios no envía contraseñas (scouter) | RNF-03 | Superada | 2026-11-16 |
| PER-01 | Tutor no puede leer usuarios → 403 | RF-01, RNF-03 | Superada | 2026-11-16 |
| PER-02 | Tutor solo ve sus educandos | RF-02, RNF-03 | Superada | 2026-11-16 |
| PER-03 | Tutor no puede crear eventos → 403 | RF-03, RNF-03 | Superada | 2026-11-16 |
| PER-04 | Scouter no puede crear usuarios → 403 | RF-01, RNF-03 | Superada | 2026-11-16 |
| PER-05 | Scouter no puede borrar usuarios → 403 | RF-01, RNF-03 | Superada | 2026-11-16 |
| PER-06 | Tutor solo tiene la entidad educandos | RF-01 | Superada | 2026-11-16 |
| PER-07 | Scouter no puede guardar la configuración → 403 | RF-07, RNF-03 | Superada | 2026-11-16 |
| PER-08 | Tutor no puede consultar educandos de otro usuario → 403 | RF-02, RNF-03 | Superada | 2026-11-16 |
| PAN-01 | La configuración trae colores de la pañoleta (dos por defecto si no hay) | RF-07 | Superada | 2026-12-09 |
| PAN-02 | El administrador guarda tres colores y se devuelven en minúsculas | RF-07 | Superada | 2026-12-09 |
| PAN-03 | Lista vacía, más de 8 colores o un color mal escrito → 400 (y no se guarda) | RF-07, RNF-03 | Superada | 2026-12-09 |
| CFG-01 | Guardar en Configuración no cambia `server/data/config.php` y lo guardado va a `storage/configuracion/config.json` (E-55) | RNF-03, RNF-05 | Superada | 2026-12-24 |
| CFG-02 | Sin nada guardado: la configuración trae los valores de fábrica, se puede entrar y el manifiesto de la PWA responde | RNF-05 | Superada | 2026-12-24 |
| CFG-03 | A lo guardado le falta una clave: se toma de los valores de fábrica | RNF-05 | Superada | 2026-12-24 |
| CFG-04 | Guardar un apartado solo escribe lo que cambia: lo demás sigue saliendo de fábrica y lo que guardó otro se conserva | RF-07, RNF-04 | Superada | 2026-12-24 |
| CFG-05 | Si lo guardado está dañado: se usan los valores de fábrica y guardar no lo sobrescribe (y la petición no se queda esperando) | RNF-04 | Superada | 2026-12-24 |
| CFG-06 | Migración: `migrar-configuracion.php` copia el `config.php` antiguo a `storage/`; repetida no cambia nada; con `--sobrescribir` sí; sin origen, error | RNF-04, RNF-05 | Superada | 2026-12-24 |
| CFG-07 | El instalador y la comprobación del servidor ya no piden escribir en `server/data/config.php` | RNF-05 | Superada | 2026-12-24 |
| CFG-08 | El tamaño máximo de Configuración vale también para las circulares (E-92) | RNF-05 | Superada | 2026-12-28 |
| CFG-09 | Los ajustes retirados ya no salen ni se guardan (E-92) | RF-07 | Superada | 2026-12-28 |
| INI-01 | Inicio de la familia: pendientes sin límite de mes y fichas por corregir (E-93) | RF-03 | Superada | 2026-12-28 |
| INI-02 | El calendario dice a la familia si aún puede responder (E-93) | RF-03 | Superada | 2026-12-28 |
| EVB-01 | Borrar un evento avisa y borra los archivos de sus circulares y ausencias (E-93) | RF-03, RNF-03 | Superada | 2026-12-28 |
| REG-01 | El registro de accesos se enseña con nombres (E-93) | RNF-03 | Superada | 2026-12-28 |
| SAL-01 | Copia de seguridad sin sesión → 401 | RNF-03, RNF-04 | Superada | 2026-11-16 |
| SAL-02 | Copia de seguridad como scouter → 403 | RNF-03, RNF-04 | Superada | 2026-11-16 |
| SAL-03 | El administrador descarga la copia sin contraseñas | RNF-04 | Superada | 2026-11-16 |
| INS-01 | Instalador con la aplicación en uso, sin sesión → 403 | RNF-03 | Superada | 2026-11-16 |
| INS-02 | Instalador con la aplicación en uso, como tutor → 403 | RNF-03 | Superada | 2026-11-16 |
| GAL-01 | Tutor no puede subir fotos → 403 | RF-04, RNF-03 | Superada | 2026-11-16 |
| GAL-02 | Archivo que no es imagen → 415 | RF-04, RNF-03 | Superada | 2026-11-16 |
| GAL-03 | Scouter sube fotos válidas | RF-04 | Superada | 2026-11-16 |
| GAL-04 | El tutor ve las fotos de todos los eventos (E-41) | RF-04, RNF-03 | Superada | 2026-12-22 |
| GAL-05 | El tutor abre una foto de su sección | RF-04 | Superada | 2026-11-16 |
| GAL-06 | El tutor abre también una foto de otra sección (E-41) | RF-04 | Superada | 2026-12-22 |
| GAL-07 | Ver una foto sin sesión → 401 | RNF-03 | Superada | 2026-11-16 |
| GAL-08 | Tutor no puede borrar fotos → 403 | RF-04, RNF-03 | Superada | 2026-11-16 |
| GAL-09 | Scouter borra una foto y su archivo | RF-04 | Superada | 2026-11-16 |
| GAL-10 | Una foto se guarda en la carpeta de la ronda y del evento | RF-04 | Superada | 2026-11-18 |
| GAL-11 | Al cambiar la fecha de un evento a otra ronda, sus fotos se mueven | RF-04 | Superada | 2026-11-18 |
| GAL-12 | Fotos de una ronda y un tipo sin evento concreto (en `<ronda>/sin-evento-<tipo>/`) | RF-04 | Superada | 2026-12-22 |
| GAL-13 | Drive: la ruta de cada foto crea sus subcarpetas | RF-04 | Superada | 2026-12-22 |
| GAL-14 | Ronda, tipo, destino, carpeta o evento que no casan → 400 | RF-04, RNF-03 | Superada | 2026-12-22 |
| GAL-15 | Mover fotos a otro destino mueve también el archivo | RF-04 | Superada | 2026-12-22 |
| GAL-16 | Carpetas del Drive: crear, repetida (409), dentro de sí (400), renombrar y borrar | RF-04 | Superada | 2026-12-22 |
| GAL-17 | Carpeta con fotos no se borra (409); el tutor no gestiona la galería → 403 | RF-04, RNF-03 | Superada | 2026-12-22 |
| GAL-18 | Cambiar el tipo de un evento cambia el de sus fotos | RF-04 | Superada | 2026-12-22 |
| GAL-19 | Al borrar un evento sus fotos se quedan, sin evento concreto | RF-04 | Superada | 2026-12-22 |
| GAL-20 | El listado agrupa por ronda, tipo y evento, y trae el Drive | RF-04 | Superada | 2026-12-22 |
| ALB-01 | Sin álbum configurado está cerrado y no se puede entrar → 403 | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-02 | Abrir el álbum sin contraseña o con una contraseña corta → 400 | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-03 | Solo la administración gestiona el álbum → 403 | RNF-03 | Superada | 2026-12-22 |
| ALB-04 | El administrador lo abre con contraseña; el hash no sale nunca | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-05 | Entrar sin marcar el aviso → 400; con la contraseña mal → 401 | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-06 | Sin entrar, la visita no lista la galería → 401 | RNF-03 | Superada | 2026-12-22 |
| ALB-07 | La visita entra y ve la galería sin poder editarla | RF-04 | Superada | 2026-12-22 |
| ALB-08 | La visita abre y descarga una foto | RF-04 | Superada | 2026-12-22 |
| ALB-09 | La visita no puede nada más (subir, borrar, carpetas, tablas, copia, configuración) → 401 | RNF-03 | Superada | 2026-12-22 |
| ALB-10 | Con una cuenta iniciada se entra sin contraseña | RF-04 | Superada | 2026-12-22 |
| ALB-11 | Al cambiar la contraseña la visita queda fuera; entra con la nueva | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-12 | Al cerrar el álbum la visita queda fuera y no se puede entrar → 403 | RF-04, RNF-03 | Superada | 2026-12-22 |
| ALB-13 | Cinco contraseñas mal en 15 minutos bloquean la entrada → 429 | RNF-03 | Superada | 2026-12-22 |
| ALB-14 | Las entradas quedan en el registro de accesos, sin usuario | RNF-03 | Superada | 2026-12-22 |
| ALB-15 | El hash no sale en la copia ni en la API genérica | RNF-03, RNF-04 | Superada | 2026-12-22 |

| BAJ-01 | El tutor no ve a su educando dado de baja | RF-02, RNF-03 | Superada | 2026-11-17 |
| BAJ-02 | El tutor confirma la asistencia de un educando activo | RF-03 | Superada | 2026-11-17 |
| BAJ-03 | El tutor no confirma la asistencia de un educando de baja → 400 | RF-03, RNF-03 | Superada | 2026-11-17 |
| BAJ-04 | El administrador sigue viendo al educando de baja | RF-02 | Superada | 2026-11-17 |
| BAJ-05 | La descarga de la copia completa queda registrada | RNF-03 | Superada | 2026-11-17 |
| BAJ-06 | Ver una entrega queda registrado | RF-04, RNF-03 | Superada | 2026-11-17 |
| BAJ-07 | Archivos sin sesión → 401 | RNF-03 | Superada | 2026-11-17 |
| BAJ-08 | Nadie puede borrar el registro de accesos, ni el administrador → 403 | RNF-03 | Superada | 2026-11-17 |
| BAJ-09 | Scouter no accede a los datos vencidos → 403 | RNF-03 | Superada | 2026-11-17 |
| BAJ-10 | Se lista el educando vencido y no el dado de baja ayer | RF-02, RNF-03 | Superada | 2026-11-17 |
| BAJ-11 | No se puede borrar un educando que no ha vencido → 400 | RNF-03 | Superada | 2026-11-17 |
| BAJ-12 | Eliminar vencidos borra educando, tutor elegido y archivos | RF-02, RF-04, RNF-03 | Superada | 2026-11-17 |
| RON-01 | Un monitor no ve las rondas vencidas → 403 | RNF-03 | Superada | 2026-11-18 |
| RON-02 | La ronda 00-01 aparece vencida con su circular, su respuesta y su factura (E-33), y la actual no | RF-04 | Superada | 2026-11-18 |
| RON-03 | No se borra una ronda que no ha vencido → 400 | RF-04, RNF-03 | Superada | 2026-11-18 |
| RON-04 | Borrar la ronda vencida elimina su carpeta, sus asistencias y autorizaciones de ausencia, pero no el evento ni las fichas permanentes | RF-04 | Superada | 2026-12-10 |
| RON-05 | Una circular se guarda en la carpeta de la ronda del evento | RF-04 | Superada | 2026-11-18 |
| RON-06 | Con la ronda vencida se borran sus facturas (aunque estén pendientes) y sus imágenes, y no las de otras rondas | RF-04, RF-05 | Superada | 2026-12-09 |

| ROL-01 | Un monitor solo ve sus facturas | RF-05, RNF-03 | Superada | 2026-11-17 |
| ROL-02 | Un monitor con tesorería (E-29: con «Cuotas», de la comisión) ve todas las facturas | RF-01, RF-05 | Superada | 2026-11-17 |
| ROL-03 | Un monitor no puede editar la factura de otro → 403 | RF-05, RNF-03 | Superada | 2026-11-17 |
| ROL-04 | Un monitor edita su factura pendiente pero no cambia estados (403) | RF-05, RNF-03 | Superada | 2026-11-17 |
| ROL-05 | Tesorería cambia el estado de una factura ajena y queda registrado quién | RF-05 | Superada | 2026-11-17 |
| ROL-06 | La factura nueva de un monitor es suya y queda pendiente | RF-05 | Superada | 2026-11-17 |
| ROL-07 | Unión de permisos: comité con tesorería (E-42; antes, tutor; E-29: con «Merchandising») ve todas las facturas pero no sube fotos | RF-01 | Superada | 2026-11-17 |
| ROL-08 | Un usuario no puede tener dos cargos básicos → 400 | RF-01 | Superada | 2026-11-17 |
| ROL-09 | Un usuario sin cargo básico → 400 | RF-01 | Superada | 2026-11-17 |
| ROL-10 | Alta con cargo básico y adicional guarda los dos | RF-01 | Superada | 2026-11-17 |
| COM-01 | Un tutor con un cargo adicional → 400, al crearlo y al editarlo (E-42) | RF-01, RNF-03 | Superada | 2026-12-22 |
| COM-02 | Alta de un usuario de comité con un cargo adicional (E-29: «Merchandising») guarda los dos cargos | RF-01 | Superada | 2026-12-22 |
| COM-03 | Comité sin cargos adicionales tiene los permisos de un tutor más los de exportar y participar en reuniones (E-54), y no ve las facturas | RF-01, RNF-03 | Superada | 2026-12-22 |
| COM-04 | La migración pasa a comité a los tutores con cargo adicional, y se puede repetir | RF-01 | Superada | 2026-12-22 |
| COM-05 | Datos vencidos: se ofrece borrar al comité sin cargos adicionales, no al que lleva uno (E-29: «Merchandising») | RNF-03 | Superada | 2026-12-22 |
| EXP-01 | Tienen el permiso de exportar el administrador, el monitor y comité; el tutor no (E-54) | RF-07, RF-01 | Superada | 2026-12-22 |
| EXP-02 | La migración del permiso de exportar se puede repetir y no se lo da al tutor ni a los cargos adicionales (E-54) | RF-07 | Superada | 2026-12-22 |
| ROL-11 | Un monitor no puede ver ni editar los cargos → 403 | RF-01, RNF-03 | Superada | 2026-11-17 |
| ROL-12 | Los permisos del administrador no se pueden cambiar → 400 | RNF-03 | Superada | 2026-11-17 |
| ROL-13 | Un cargo básico no se puede desactivar → 400 | RNF-03 | Superada | 2026-11-17 |
| ROL-14 | Un cargo nuevo da permisos y quitarlos tiene efecto sin volver a entrar | RF-01, RNF-03 | Superada | 2026-11-17 |
| ROL-15 | Un cargo desactivado no da permisos | RF-01 | Superada | 2026-11-17 |
| ROL-16 | Un usuario borrado pierde la sesión al momento → 401 | RNF-03 | Superada | 2026-11-17 |
| ROL-17 | Un monitor da de alta y edita educandos | RF-02 | Superada | 2026-11-17 |
| ROL-18 | Nadie borra un educando de baja por la API: tutor 403; monitor y administrador 400 (E-38) | RF-02, RNF-03 | Superada | 2026-12-21 |
| ROL-19 | Un monitor no edita la tabla de asistencias → 403 | RF-03, RNF-03 | Superada | 2026-11-17 |
| ROL-20 | La cabecera recibe los nombres de los cargos (E-29: y sus comisiones, «Monitor · Tesorería») | RF-01 | Superada | 2026-11-17 |
| CMS-01 | Un monitor con solo «Cuotas» ve, edita y cambia de estado todas las facturas, con su aviso y su bloque del dashboard (E-29) | RF-01, RF-05 | Superada | 2026-12-23 |
| CMS-02 | Un comité con «Merchandising» edita la factura de otro, pero no crea una a su nombre (400) | RF-05 | Superada | 2026-12-23 |
| CMS-03 | Un cargo de Secretaría (salvo Actas), Animación pedagógica o Intendencia no cambia lo que ve un monitor | RF-01, RNF-03 | Superada | 2026-12-23 |
| CMS-04 | Un tutor con un cargo de cualquier comisión → 400 | RF-01, RNF-03 | Superada | 2026-12-23 |
| CMS-05 | Quitar el cargo de la comisión quita el acceso a las facturas en la siguiente petición | RF-01, RNF-03 | Superada | 2026-12-23 |
| CMS-06 | Desactivar la comisión Tesorería quita el acceso y la comisión de la cabecera; activarla lo devuelve | RF-01, RNF-03 | Superada | 2026-12-23 |
| CMS-07 | Si solo una comisión da `roles.gestionar`: no se puede desactivar, quitarle el permiso ni sacar el cargo de ella (400) | RNF-03 | Superada | 2026-12-23 |
| CMS-08 | Un cargo básico no puede tener comisión y la comisión tiene que existir (400) | RF-01 | Superada | 2026-12-23 |
| CMS-09 | `usuario_actual` trae la comisión de cada cargo | RF-01 | Superada | 2026-12-23 |
| CMS-10 | Un cargo de una comisión puede tener además permisos propios | RF-01 | Superada | 2026-12-23 |
| CMS-11 | La migración: quien tenía «tesoreria» conserva el acceso y el cargo desaparece; repetirla no devuelve lo quitado; la factura conserva quién y cuándo cambió su estado | RF-01, RNF-05 | Superada | 2026-12-23 |
| CMS-12 | El nombre de un cargo y el de una comisión se cuentan en caracteres: 100 «ñ» se guardan y 101 → 400 | RF-01, RNF-05 | Superada | 2026-12-24 |
| CMN-01 | Sin guardar nada, Documentación sale en Secretaría (E-90), Facturas sale en Tesorería e Inventario en Intendencia; quien gestiona la configuración recibe la asignación, las comisiones y las entradas que ve el tutor | RF-01, RF-07 | Superada | 2026-12-24 |
| CMN-02 | El tutor recibe los grupos del menú, pero no la asignación ni las comisiones, y no puede guardarla (403) | RF-01, RNF-03 | Superada | 2026-12-24 |
| CMN-03 | Una entrada que ve el tutor, una comisión que no existe, una clave rara o algo que no es una lista → 400, y la asignación no cambia | RF-07, RNF-03 | Superada | 2026-12-24 |
| CMN-04 | Guardar la asignación: los vacíos quedan sin comisión; una comisión desactivada no forma grupo en el menú | RF-07 | Superada | 2026-12-24 |
| CMN-05 | Orden de los bloques del menú (E-91): se guarda, lo reciben todos, lo que no existe se descarta y vacío vuelve al de las comisiones | RF-07, RNF-03 | Superada | 2026-12-28 |
| CMN-06 | Una comisión que no estaba en el orden guardado sale detrás de la que la precede | RF-07 | Superada | 2026-12-28 |
| REU-01 | Apagado: ninguna ruta de reuniones responde (403), tampoco al administrador, y no hay bloque en el menú | RF-07, RNF-03 | Superada | 2026-12-27 |
| REU-02 | Solo quien gestiona la configuración puede encenderlo (los demás, 403) | RF-07, RNF-03 | Superada | 2026-12-27 |
| REU-03 | Encendido: administrador, monitor y comité tienen el bloque y las tres pantallas; una acción no declarada → 403 | RF-01, RNF-03 | Superada | 2026-12-27 |
| REU-04 | Encendido: el tutor sigue sin bloque y recibe 403; sin sesión → 401; con POST → 405 | RF-01, RNF-03 | Superada | 2026-12-27 |
| REU-05 | Los bloques de las comisiones siguen igual; las entradas de Reuniones no admiten comisión (400) | RF-07 | Superada | 2026-12-27 |
| REU-06 | Reparto de los cuatro permisos por cargos; Actas solo añade revisar las actas | RF-01 | Superada | 2026-12-27 |
| REU-07 | La migración pone los mismos permisos que una instalación nueva y se puede repetir | RF-01 | Superada | 2026-12-27 |
| REP-01 | Sin reunión se apuntan puntos y quedan en espera, con su autor | RF-07 | Superada | 2026-12-27 |
| REP-02 | Al crear la reunión entran solos los puntos en espera; la próxima es la más cercana y una segunda no se los lleva | RF-07 | Superada | 2026-12-27 |
| REP-03 | Fecha que no existe, pasada o mal escrita y lugar demasiado largo → 400 | RF-07 | Superada | 2026-12-27 |
| REP-04 | Comité no crea, edita ni anula reuniones, ni toca los apartados (403); el tutor, nada | RF-01, RNF-03 | Superada | 2026-12-27 |
| REP-05 | Un punto lo cambia su autor o un monitor: comité no edita ni borra el de otro (403), sí el suyo | RF-01, RNF-03 | Superada | 2026-12-27 |
| REP-06 | Apartados: crear con comisión, ordenar y uno de una sola reunión, que no sirve en otra ni en espera (400) | RF-07 | Superada | 2026-12-27 |
| REP-07 | Cambiar o borrar un apartado no altera las reuniones terminadas; sí la abierta | RF-07 | Superada | 2026-12-27 |
| REP-08 | Recorrido de todas las acciones como comité: nada de los puntos pedagógicos, en espera ni en la reunión | RF-01, RNF-03 | Superada | 2026-12-27 |
| REP-09 | Anular la reunión devuelve sus puntos a la espera, también los de un apartado propio, y se va del calendario | RF-07 | Superada | 2026-12-27 |
| REP-10 | Las tablas de reuniones no se leen ni se escriben por la API genérica, y no salen en el menú ni en los eventos | RF-01, RNF-03 | Superada | 2026-12-27 |
| REP-11 | Al borrar a una persona, su punto se queda con su nombre | RF-07 | Superada | 2026-12-27 |
| REP-12 | Los apartados que salen siempre solo los cambia quien gestiona la configuración (403); desde una reunión se quitan y se reponen, y sus puntos los conservan | RF-07, RNF-06 | Superada | 2026-12-27 |
| RES-01 | Una respuesta por persona, con su nombre: responder otra vez la cambia, vacía la quita y la ven todos | RF-07 | Superada | 2026-12-27 |
| RES-02 | También se responde a un punto en espera, y la respuesta va con él al entrar en una reunión | RF-07 | Superada | 2026-12-27 |
| RES-03 | Comité no responde a un punto pedagógico ni con su identificador (404); demasiado larga o que no es texto → 400 | RF-01, RNF-03 | Superada | 2026-12-27 |
| RES-04 | Avisar de si se irá: sí, no y quitarlo; lo ven todos con el nombre; el tutor no puede (403) | RF-07 | Superada | 2026-12-27 |
| RES-05 | Cuando la reunión empieza ya no se responde ni se avisa (409), y lo escrito se sigue viendo | RF-07 | Superada | 2026-12-27 |
| CUR-01 | Empezar: solo un monitor (403), solo una a la vez (409); quien empieza es el encargado y cuenta como asistente | RF-07 | Superada | 2026-12-27 |
| CUR-02 | Nunca dos encargados: relevar hay que pedirlo (409), el anterior pasa a participar y comité no puede (403) | RF-01, RNF-03 | Superada | 2026-12-27 |
| CUR-03 | Entrar cuenta como asistencia y para mirar no hay que entrar (400); el encargado la corrige, también de quien no ha entrado; nadie más | RF-07 | Superada | 2026-12-27 |
| CUR-04 | Tachar y destachar, solo el encargado; un punto improvisado solo lo añade quien participa | RF-07 | Superada | 2026-12-27 |
| CUR-05 | Acta: el encargado mientras no la tome nadie; un monitor, mientras no esté Actas; nunca quien solo participa | RF-01, RNF-03 | Superada | 2026-12-27 |
| CUR-06 | Dos personas cambian el mismo texto: el segundo no se guarda y recibe el del primero (409); repetir lo mismo no molesta | RF-07 | Superada | 2026-12-27 |
| CUR-07 | Título y explicación: con una revisión vieja no se guarda y se devuelve lo que hay (409) | RF-07 | Superada | 2026-12-27 |
| CUR-08 | Lo pedagógico en curso no le llega a comité, ni en la versión: el acta, tachar y mover solo cambian la de los monitores | RF-01, RNF-03 | Superada | 2026-12-27 |
| CUR-09 | Mover a la próxima y devolver; al moverlo se queda aquí con lo que tenía, aunque después se edite | RF-07 | Superada | 2026-12-27 |
| CUR-10 | Terminar: solo el encargado; los puntos sin tachar pasan a la próxima, los tachados se quedan y ya no se cambia nada (409) | RF-07 | Superada | 2026-12-27 |
| CUR-11 | Un punto movido dos veces conserva sus respuestas y enseña todas sus reuniones; sin próxima, vuelve a la espera | RF-07 | Superada | 2026-12-27 |
| VIV-01 | El pase para el directo dice quién es, si ve lo pedagógico y quién escribe; sin permiso, 403; sin clave, no hay directo | RF-07, RNF-03 | Superada | 2026-12-27 |
| VIV-02 | La ruta interna no contesta sin su firma (403); lo pedagógico, 404 sin permiso; guarda y avisa de lo que ha cambiado (409) | RNF-03 | Superada | 2026-12-27 |
| VIV-03 | Cada cambio avisa al servidor en directo después de guardarse | RF-07 | Superada | 2026-12-27 |
| PRO-01 | Día, hora y lugar habituales: solo se aceptan válidos (400) y solo los cambia quien gestiona la configuración (403) | RF-07, RNF-03 | Superada | 2026-12-27 |
| PRO-02 | La reunión nueva se propone el próximo día habitual libre, o el elegido en el calendario si no ha pasado; comité y tutor, 403 | RF-07, RNF-03 | Superada | 2026-12-27 |
| NAV-01 | Cada reunión dice cuál va antes y cuál después por fecha, y cuál es la próxima | RF-07 | Superada | 2026-12-27 |
| TAR-01 | Solo el encargado o quien toma el acta crea tareas (403); los datos se validan (400) | RF-07, RNF-03 | Superada | 2026-12-27 |
| TAR-02 | Se editan y se borran solo en la reunión en la que se crean; un punto con tareas no se borra | RF-07 | Superada | 2026-12-27 |
| TAR-03 | La de un cargo la ven todos los que lo tienen y basta con que uno la haga; quien no la tiene, 404 | RF-07, RNF-03 | Superada | 2026-12-27 |
| TAR-04 | La de un punto pedagógico no llega al comité, tampoco por su cargo | RF-07, RNF-03 | Superada | 2026-12-27 |
| TAR-05 | Con fecha del día 10 sale en la reunión del 14 y no en la del 8 | RF-07 | Superada | 2026-12-27 |
| TAR-06 | Se revisan solo con la reunión en curso; el resultado y la nota se quedan en ella | RF-07 | Superada | 2026-12-27 |
| TAR-07 | Al terminar, las hechas quedan revisadas y las pendientes pasan a la siguiente | RF-07 | Superada | 2026-12-27 |
| TAR-08 | Sin reunión creada esperan en la pantalla Reunión; se conserva el nombre de una persona borrada | RF-07 | Superada | 2026-12-27 |
| TAR-09 | Una tarea es para cualquier cargo del grupo, aunque no lo tenga nadie; monitor o administrador no son cargos | RF-07 | Superada | 2026-12-27 |
| ACT-01 | Terminada la reunión, la corrige quien revisa las actas; el encargado ya no | RF-04, RF-07 | Superada | 2026-12-27 |
| ACT-02 | Archiva solo quien revisa las actas y ve lo pedagógico; después no se cambia | RF-04, RNF-03 | Superada | 2026-12-27 |
| ACT-03 | El PDF del comité no lleva nada pedagógico, ni en los metadatos; pedir el otro da 404 | RF-04, RNF-03 | Superada | 2026-12-27 |
| ACT-04 | Un acta larga sigue en varias páginas sin perder líneas ni tildes | RF-04, RF-07 | Superada | 2026-12-27 |
| ACT-05 | Corregir un acta crea otra versión y conserva la anterior | RF-04, RF-07 | Superada | 2026-12-27 |
| ACT-06 | Puntos, tal como estaban al empezar; buscar no encuentra lo pedagógico | RF-04, RF-07 | Superada | 2026-12-27 |
| BRR-01 | Borrar una reunión pasada: solo el administrador y ya terminada; se van sus puntos, tareas, actas y PDF | RF-07, RNF-03 | Superada | 2026-12-27 |
| BRR-02 | Un punto que ha pasado por dos reuniones se queda en la otra y no vuelve a la espera | RF-07 | Superada | 2026-12-27 |
| ACT-07 | En el PDF, el título de un punto es azul y el de uno pedagógico, morado; el del comité no tiene nada morado | RF-04, RNF-06 | Superada | 2026-12-27 |
| HOJ-01 | El acta se ve en la aplicación igual que en su PDF, también las versiones anteriores; el comité no recibe nada pedagógico ni pidiendo la otra (404) | RF-07, RNF-03 | Superada | 2026-12-27 |
| HOJ-02 | Un acta archivada antes de guardar su contenido: la última se compone igual; de las anteriores, solo el PDF | RF-07 | Superada | 2026-12-27 |
| HOJ-03 | Los puntos en PDF, de una reunión empezada y de una sin empezar: cada uno con lo suyo, y no se guarda ningún archivo | RF-04, RNF-03 | Superada | 2026-12-27 |
| CNS-01 | La ronda vencida cuenta sus reuniones con acta y avisa de las que no la tienen; un monitor no la ve (403) | RNF-03 | Superada | 2026-12-27 |
| CNS-02 | Si falta el PDF del acta, la reunión no se borra | RNF-03, RNF-04 | Superada | 2026-12-27 |
| CNS-03 | Al borrar la ronda se borra el contenido de la reunión y quedan sus actas; ni la que no tiene acta ni la reciente cambian | RNF-03 | Superada | 2026-12-27 |
| CNS-04 | De esa reunión se siguen abriendo los dos PDF; no sale en Puntos y su acta ya no se corrige (409) | RNF-03 | Superada | 2026-12-27 |
| CNS-05 | Al borrar la cuenta de quien participó, su nombre se queda en la reunión | RNF-03 | Superada | 2026-12-27 |

| FAC-01 | Crear una factura sin imagen → 400 | RF-05 | Superada | 2026-11-17 |
| FAC-02 | Crear una factura con un archivo que no es imagen → 415 | RF-05, RNF-03 | Superada | 2026-11-17 |
| FAC-03 | Datos incompletos → 400 | RF-05 | Superada | 2026-11-17 |
| FAC-04 | El monitor solo lista las suyas y no puede cambiar estados | RF-05, RNF-03 | Superada | 2026-11-17 |
| FAC-05 | El monitor ve la imagen de su factura; sin sesión 401; tesorería (E-29: «Cuotas») la ve | RF-05, RNF-03 | Superada | 2026-11-17 |
| FAC-06 | Otro monitor no ve la imagen de una factura ajena → 403 | RNF-03 | Superada | 2026-11-17 |
| FAC-07 | El monitor no edita su factura cuando ya está revisada → 403 | RF-05 | Superada | 2026-11-17 |
| FAC-08 | Una factura pagada no la edita ni la borra nadie, ni el administrador (409) | RF-05 | Superada | 2026-11-17 |
| FAC-09 | Tesorería puede devolver una factura pagada a revisada | RF-05 | Superada | 2026-11-17 |
| FAC-10 | Las rutas genéricas ya no escriben facturas → 400 | RF-05, RNF-03 | Superada | 2026-11-17 |
| FAC-11 | El monitor borra su factura pendiente y su imagen | RF-05 | Superada | 2026-11-17 |
| FAC-12 | Un tutor no accede a las facturas → 403 | RNF-03 | Superada | 2026-11-17 |
| FAC-13 | La imagen de una factura va a la carpeta de la ronda de compra y se mueve si cambia la fecha | RF-05 | Superada | 2026-11-18 |
| FAC-14 | La lista trae la ronda de cada factura (por la fecha de compra) y la ronda actual | RF-05 | Superada | 2026-12-09 |

| DOC-01 | Cualquier usuario descarga la circular de participación en blanco | RF-04 | Superada | 2026-11-17 |
| DOC-02 | Un documento sin plantilla → 404 | RF-04 | Superada | 2026-11-17 |
| DOC-03 | El administrador sube la plantilla y el tutor la descarga | RF-04, RF-07 | Superada | 2026-11-17 |
| DOC-04 | Un monitor no cambia las plantillas → 403 | RNF-03 | Superada | 2026-11-17 |
| DOC-05 | El tutor ve la documentación de su educando | RF-04 | Superada | 2026-11-17 |
| DOC-06 | El tutor no ve la documentación de otro educando → 403 | RNF-03 | Superada | 2026-11-17 |
| DOC-07 | El tutor entrega un documento y queda pendiente en la carpeta permanente del educando | RF-04 | Superada | 2026-11-18 |
| DOC-08 | El tutor no entrega documentos de otro educando → 403 | RNF-03 | Superada | 2026-11-17 |
| DOC-09 | Un archivo con formato no admitido → 415 | RNF-03 | Superada | 2026-11-17 |
| DOC-10 | El tutor no puede revisar → 403 | RNF-03 | Superada | 2026-11-17 |
| DOC-11 | Un monitor pide corrección (con observaciones obligatorias) | RF-04 | Superada | 2026-11-17 |
| DOC-12 | Volver a entregar deja el documento pendiente y borra el archivo anterior | RF-04 | Superada | 2026-11-17 |
| DOC-13 | Un monitor ve el documento y el acceso queda registrado | RNF-03 | Superada | 2026-11-17 |
| DOC-14 | La circular de participación de los eventos sale del catálogo | RF-03, RF-04 | Superada | 2026-11-17 |
| DOC-15 | Miniatura de una ficha: monitor y su familia; a otra familia, 403 (E-101) | RF-04, RNF-03 | Superada | 2026-12-29 |
| ALT-01 | Leer la ficha propone educando, tutores, domicilio y permisos; una casilla doble o sin marcar queda sin decidir | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-02 | Una ficha sin campos (escaneada, foto) no da error: propuesta vacía; un formato no admitido → 415 | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-03 | El tutor no puede leer, comprobar ni crear → 403; sin sesión → 401; por GET → 405 | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-04 | Datos que no valen → 400 y no se crea nada, tampoco la primera cuenta si falla la segunda | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-05 | Un monitor crea el alta: educando, dos cuentas de tutor vinculadas, permisos y ficha revisada | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-06 | La contraseña provisional sirve para entrar y obliga a cambiarla | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-07 | Segundo hijo: se vinculan las cuentas que ya existen, sin cambiar sus datos ni sus otros educandos | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-08 | Una coincidencia parcial no es segura, y no se puede vincular una cuenta que no coincide | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-09 | Un educando que ya está → 400; uno de baja solo se reactiva si se pide, y conserva su registro | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-10 | Fechas y nombres escritos de otras formas; valores dentro de un flujo de objetos comprimido | RF-01, RF-02, RF-04, RNF-03 | Superada | 2026-12-27 |
| ALT-11 | Para el móvil, la ficha llega también en imágenes (con pdftoppm); sin pedirlo o si es una foto, no | RF-04, RNF-02 | Superada | 2026-12-27 |

| MOD-01 | Educando: guardar crea la fila, buscar la recupera y borrar la elimina | RF-02, RNF-05 | Superada | 2026-11-17 |
| MOD-02 | Usuario: el JSON no incluye la contraseña | RNF-03 | Superada | 2026-11-17 |
| MOD-03 | Educando: sección según la edad en la fecha y activo según la baja | RF-02 | Superada | 2026-11-17 |
| MOD-04 | Evento: un evento sin secciones convoca a todas | RF-03 | Superada | 2026-11-17 |

| INV-01 | Un tutor no accede al inventario → 403 | RF-06, RNF-03 | Superada | 2026-11-17 |
| INV-02 | Se crea un árbol de ubicaciones | RF-06 | Superada | 2026-11-17 |
| INV-03 | Un material puede estar en varias ubicaciones | RF-06 | Superada | 2026-11-17 |
| INV-04 | No se borra una ubicación con otras dentro ni con material (409) | RF-06 | Superada | 2026-11-17 |
| INV-05 | Una ubicación no se puede mover dentro de sí misma → 400 | RF-06 | Superada | 2026-11-17 |
| INV-06 | Cantidad negativa → 400 | RF-06 | Superada | 2026-11-17 |
| INV-07 | Una lista guarda de dónde se coge cada cantidad y no descuenta del inventario | RF-06 | Superada | 2026-11-17 |
| INV-08 | No se puede coger de un sitio más de lo que hay → 400 | RF-06 | Superada | 2026-11-17 |
| INV-09 | Una lista se guarda como plantilla y de la plantilla sale una lista nueva | RF-06 | Superada | 2026-11-17 |
| INV-10 | Diez escrituras simultáneas no pierden ningún dato (bloqueo de fichero) | RF-06, RNF-03 | Superada | 2026-11-17 |
| INV-11 | Mover material entre ubicaciones resta del origen y suma en el destino | RF-06 | Superada | 2026-11-17 |
| INV-12 | No se mueve más de lo que hay en el origen → 409 | RF-06 | Superada | 2026-11-17 |
| INV-13 | Mover a la misma ubicación o 0 unidades → 400 | RF-06 | Superada | 2026-11-17 |
| INV-14 | Un tutor no puede mover material → 403 | RF-06, RNF-03 | Superada | 2026-11-17 |
| INV-15 | Una lista guarda las ubicaciones preferidas y descarta las que no existen | RF-06 | Superada | 2026-11-18 |
| INV-16 | Se marca y se desmarca lo que se coge y lo que se compra, con quién lo marcó (E-51) | RF-06 | Superada | 2026-12-22 |
| INV-17 | No se marca lo que no está en la lista (400), una plantilla (400) ni sin permiso (403); lista inexistente, 404 | RF-06, RNF-03 | Superada | 2026-12-22 |
| INV-18 | Guardar la lista conserva las marcas que siguen valiendo y quita las demás (las marcas no vienen del cliente) | RF-06 | Superada | 2026-12-22 |
| INV-19 | Una lista con marcas se copia como plantilla sin marcas | RF-06 | Superada | 2026-12-22 |
| INV-20 | La primera marca fija el reparto que se ve; no se acepta uno que pase de lo necesario | RF-06 | Superada | 2026-12-22 |
| INV-21 | Diez monitores marcando a la vez no pierden ninguna marca (bloqueo de fichero) | RF-06 | Superada | 2026-12-22 |
| EDA-01 | La edad cambia justo el día del cumpleaños (y el 29 de febrero, el 1 de marzo) | RF-02 | Superada | 2026-12-09 |
| EDA-02 | La lista de educandos trae la edad de hoy junto a la fecha de nacimiento | RF-02 | Superada | 2026-12-09 |
| EDA-03 | Un educando sin fecha de nacimiento no se guarda (400) y la base lo impide | RF-02 | Superada | 2026-12-09 |
| EDA-04 | Dos educandos no comparten DNI, ni al crear ni al editar → 400 con aviso; guardar el suyo → 200 | RF-02 | Superada | 2026-12-26 |
| DOM-01 | Un usuario se guarda sin DNI ni domicilio (son opcionales) | RF-01 | Superada | 2026-12-09 |
| DOM-02 | Se guardan el domicilio y el DNI (en mayúsculas) | RF-01 | Superada | 2026-12-09 |
| DOM-03 | Código postal o DNI mal escritos → 400 | RF-01, RNF-03 | Superada | 2026-12-09 |
| DOM-04 | Dos usuarios no comparten DNI → 400 | RF-01 | Superada | 2026-12-09 |
| ERR-01 | Correo o teléfono de otro usuario, al crear y al editar → 400, con el motivo y el campo (E-95) | RF-01, RNF-06 | Superada | 2026-12-29 |
| ERR-02 | Un dato demasiado largo o una fecha imposible → 400 con su campo (E-95) | RF-01, RNF-06 | Superada | 2026-12-29 |
| ERR-03 | Un fallo no previsto → 500 en JSON con un código y sin detalles internos (E-95) | RNF-03, RNF-06 | Superada | 2026-12-29 |
| DOM-05 | El DNI y el domicilio solo los ve quien gestiona usuarios | RNF-03 | Superada | 2026-12-09 |
| DOM-06 | La relación con cada educando se guarda y se devuelve; una relación inventada → 400 | RF-01 | Superada | 2026-12-09 |
| DOM-07 | Los usuarios relacionados de cada educando los ven los monitores, no los tutores | RF-01, RNF-03 | Superada | 2026-12-09 |
| ASI-01 | Un tutor no ve la vista de asistencia de un evento → 403 | RF-03, RNF-03 | Superada | 2026-12-09 |
| ASI-02 | El monitor ve cada educando con su respuesta y si falta la circular, el recuento y el plazo | RF-03, RF-04 | Superada | 2026-12-09 |
| ASI-03 | Solo salen los educandos de las secciones convocadas | RF-03 | Superada | 2026-12-09 |
| ASI-04 | Un evento que no existe → 404 | RF-03 | Superada | 2026-12-09 |
| ASI-05 | El dashboard y la vista dan el mismo recuento para el próximo sábado | RF-03 | Superada | 2026-12-09 |
| REV-01 | Recién subida, la circular sale «por revisar» en la vista | RF-04 | Superada | 2026-12-09 |
| REV-02 | Un tutor no puede revisar circulares → 403 | RNF-03 | Superada | 2026-12-09 |
| REV-03 | Pedir corrección sin decir qué → 400 | RF-04 | Superada | 2026-12-09 |
| REV-04 | Revisar una circular que no se ha entregado → 404 | RF-04 | Superada | 2026-12-09 |
| REV-05 | A corregir: la vista y la ventana del tutor muestran las observaciones | RF-03, RF-04 | Superada | 2026-12-09 |
| REV-06 | Al volver a subirla, vuelve a «por revisar» sin observaciones y se borra el archivo anterior | RF-04 | Superada | 2026-12-09 |
| REV-07 | Marcada como correcta, la vista dice «revisado» | RF-04 | Superada | 2026-12-09 |
| ZIP-01 | Un tutor no descarga la documentación (403), sin sesión 401; sin documentos o contraseña corta 400 (E-88) | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-02 | Una sección sin nada entregado → 404 | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-03 | Solo las circulares: un archivo por educando, y queda registrado | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-04 | Tres documentos: una carpeta por educando y la lista de lo que falta; solo quien asiste | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-05 | Con «todos», también las fichas de quien no ha respondido | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-06 | Con contraseña, todo el contenido va cifrado | RF-04, RNF-03 | Superada | 2026-12-27 |
| ZIP-07 | No quedan copias temporales en el servidor | RF-04, RNF-03 | Superada | 2026-12-27 |
| CAR-01 | El tutor no ve las carpetas ni descarga fichas (403); sin sesión 401 (E-89) | RF-04, RNF-03 | Superada | 2026-12-27 |
| CAR-02 | Educandos activos por sección, con sus fichas obligatorias entregadas | RF-04, RNF-03 | Superada | 2026-12-27 |
| CAR-03 | Todas las fichas de un tipo de una sección, con el nombre de cada educando | RF-04, RNF-03 | Superada | 2026-12-27 |
| CAR-04 | La carpeta de un educando: solo lo suyo, cifrada si se pide | RF-04, RNF-03 | Superada | 2026-12-27 |
| CAR-05 | «Por revisar» cuenta fichas, circulares y ausencias pendientes, y baja al revisar (E-99) | RF-04 | Superada | 2026-12-29 |
| CAR-06 | Dado de baja: en su carpeta, se descarga, y no va en el ZIP de la sección; tutor, 403 (E-99) | RF-04, RNF-03 | Superada | 2026-12-29 |
| CAR-07 | El historial dice la ronda y el estado de cada documento de actividad (E-99) | RF-04 | Superada | 2026-12-29 |
| CAR-08 | La ficha sanitaria no tiene miniatura, tampoco a mano (E-101) | RNF-03 | Superada | 2026-12-29 |
| PED-01 | Sin documentos revisados, los cuatro permisos salen «sin datos» | RF-02 | Superada | 2026-12-10 |
| PED-02 | La ficha dice qué permisos recoge, con su valor actual | RF-02, RF-04 | Superada | 2026-12-10 |
| PED-03 | Marcar la ficha como correcta sin indicar todos los permisos → 400 | RF-02 | Superada | 2026-12-10 |
| PED-04 | Un tutor no puede revisar ni anotar permisos → 403 | RNF-03 | Superada | 2026-12-10 |
| PED-05 | Revisar la ficha guarda los cuatro permisos, también los «no» | RF-02, RF-04 | Superada | 2026-12-10 |
| PED-06 | Revisar una circular específica solo cambia su permiso | RF-02, RF-04 | Superada | 2026-12-10 |
| PED-07 | Las dos autorizaciones de imagen cambian el mismo permiso y vale la última | RF-02 | Superada | 2026-12-10 |
| PED-08 | «A corregir» no cambia los permisos | RF-02, RF-04 | Superada | 2026-12-10 |
| PED-09 | Volver a entregar deja el documento pendiente y mantiene el permiso | RF-02, RF-04 | Superada | 2026-12-10 |
| PED-10 | El tutor ve los permisos de su educando en la tabla | RF-02 | Superada | 2026-12-10 |
| PED-11 | Borrar un educando borra sus permisos | RF-02, RNF-03 | Superada | 2026-12-10 |
| AUS-01 | El catálogo tiene dos grupos y la autorización ya no está entre las fichas permanentes | RF-04 | Superada | 2026-12-10 |
| AUS-02 | La circular de participación sigue sin poder desactivarse → 400 | RF-04 | Superada | 2026-12-10 |
| AUS-03 | Si el educando no asiste, no se entrega → 409 | RF-03, RF-04 | Superada | 2026-12-10 |
| AUS-04 | El tutor la entrega (también sin circular) y va a la carpeta del educando en la ronda del evento | RF-03, RF-04 | Superada | 2026-12-10 |
| AUS-05 | El tutor no la entrega para otro educando → 403 | RNF-03 | Superada | 2026-12-10 |
| AUS-06 | Se puede entregar otra para otro evento | RF-04 | Superada | 2026-12-10 |
| AUS-07 | Fuera de plazo el tutor no la entrega (409) y un monitor tampoco (403) (cambiada en E-32) | RF-03, RNF-03 | Superada | 2026-12-17 |
| AUS-08 | Un tutor no la revisa (403); corregir exige decir qué (400); el monitor la marca correcta | RF-04, RNF-03 | Superada | 2026-12-10 |
| AUS-09 | Volver a entregarla la deja por revisar y borra el archivo anterior | RF-04 | Superada | 2026-12-10 |
| AUS-10 | El monitor la ve y el acceso queda registrado; un tutor no ve la de otro educando (403) | RNF-03 | Superada | 2026-12-10 |
| AUS-11 | La ventana de documentación del educando incluye sus autorizaciones de ausencia | RF-04 | Superada | 2026-12-10 |
| AUS-12 | Si el administrador la desactiva, deja de ofrecerse y no se entrega (409) | RF-04, RF-07 | Superada | 2026-12-10 |
| PLZ-01 | Antes de que se abra el plazo el tutor no puede responder → 409 | RF-03 | Superada | 2026-11-18 |
| PLZ-02 | Con el plazo cerrado no se responde ni se sube la circular → 409 | RF-03 | Superada | 2026-11-18 |
| PLZ-03 | Dentro del plazo el tutor responde | RF-03 | Superada | 2026-11-18 |
| PLZ-04 | Sin plazo propio, el evento usa el de su tipo | RF-03 | Superada | 2026-11-18 |
| CAT-01 | El catálogo guarda color, horario y plazos de un tipo de evento | RF-07 | Superada | 2026-11-18 |
| CAT-02 | Un color con formato incorrecto → 400 | RNF-03 | Superada | 2026-11-18 |
| CAT-03 | Un monitor no puede cambiar los catálogos → 403 | RNF-03 | Superada | 2026-11-18 |
| COP-01 | Un monitor no ve las copias de seguridad → 403 | RNF-03, RNF-04 | Superada | 2026-11-17 |
| COP-02 | El administrador ve la lista de copias | RNF-04 | Superada | 2026-11-17 |
| COP-03 | Un nombre que no es de copia (../) se rechaza → 400 | RNF-03 | Superada | 2026-11-17 |
| COP-04 | Descargar una copia queda en el registro de accesos | RNF-03, RNF-04 | Superada | 2026-11-17 |
| PRM-01 | Un monitor no entrega fichas en nombre de la familia (403) y no se le ofrece | RF-04, RNF-03 | Superada | 2026-12-17 |
| PRM-02 | Un monitor no entrega la autorización de ausencia, ni en plazo (403) | RF-03, RNF-03 | Superada | 2026-12-17 |
| PRM-03 | El tutor ve lo de su educando con educandos.ver_propios en todas las rutas (sin él, 403) | RF-01, RNF-03 | Superada | 2026-12-17 |
| PRM-04 | El calendario del tutor solo trae los eventos de las secciones de sus educandos y los de todos | RF-03 | Superada | 2026-12-17 |
| PRM-05 | El monitor solo recibe de la lista de usuarios a los posibles responsables, sin email ni teléfono | RF-01, RNF-03 | Superada | 2026-12-17 |
| PRM-06 | En educandos, el monitor recibe el email y el teléfono de los relacionados | RF-02 | Superada | 2026-12-17 |
| PRM-07 | Tesorería edita la factura de otro; un monitor no (403) | RF-05, RNF-03 | Superada | 2026-12-17 |
| PRM-08 | Un comité con tesorería (E-42; antes, tutor) no crea facturas a su nombre (400), sí para un monitor | RF-05 | Superada | 2026-12-17 |
| PRM-09 | Al borrar un usuario sus facturas se quedan, con su nombre, y las gestiona tesorería | RF-01, RF-05 | Superada | 2026-12-17 |
| PRM-10 | Nadie edita una factura revisada (403), ni tesorería; tesorería la devuelve a pendiente y entonces sí | RF-05, RNF-03 | Superada | 2026-12-17 |
| PRM-11 | A una factura de un usuario borrado no se le cambia el responsable (400) | RF-05 | Superada | 2026-12-17 |
| PRV-01 | Se puede leer sin iniciar sesión; aceptar sin sesión → 401 | RNF-03 | Superada | 2026-12-21 |
| PRV-02 | Monitor y tutor no ven el estado ni el borrador, ni publican → 403 | RNF-03 | Superada | 2026-12-21 |
| PRV-03 | No se publica si falta un dato del grupo (400) | RF-07, RNF-03 | Superada | 2026-12-21 |
| PRV-04 | El borrador lleva los datos del grupo y el plazo configurado, sin claves ni variables sin sustituir | RF-07, RNF-03 | Superada | 2026-12-21 |
| PRV-05 | No se publica un borrador distinto del que se ha revisado (409) | RF-07, RNF-03 | Superada | 2026-12-21 |
| PRV-06 | Al publicar, nadie usa la API hasta aceptar (403), tampoco el administrador ni el instalador | RNF-03 | Superada | 2026-12-21 |
| PRV-07 | Una sesión nueva también queda bloqueada, y puede leerla y salir | RNF-03 | Superada | 2026-12-21 |
| PRV-08 | Aceptar otra versión → 409; aceptar la actual guarda usuario, versión y fecha, y da acceso | RNF-03 | Superada | 2026-12-21 |
| PRV-09 | El administrador ve quién falta por aceptarla | RNF-03 | Superada | 2026-12-21 |
| PRV-10 | Nadie modifica ni borra versiones o aceptaciones por la API genérica (403), ni salen en el menú | RNF-03 | Superada | 2026-12-21 |
| PRV-11 | Una versión nueva sin aceptación no bloquea; con aceptación la vuelve a pedir, y la anterior se conserva | RNF-03 | Superada | 2026-12-21 |
| PRV-12 | El registro de accesos borra lo que tiene más de un año y conserva lo demás | RNF-03 | Superada | 2026-12-21 |
| PRV-13 | El apartado de las reuniones sale solo si el grupo las usa, y dice qué pasa con las actas | RNF-03 | Superada | 2026-12-27 |
| EBJ-01 | Un tutor no da de baja a su educando → 403, y sigue activo | RF-02, RNF-03 | Superada | 2026-12-21 |
| EBJ-02 | La ruta borrar da de baja con la fecha de hoy y conserva datos y vínculos | RF-02, RNF-03 | Superada | 2026-12-21 |
| EBJ-03 | El administrador tampoco borra: da de baja al activo (200) y un segundo intento se rechaza (400); si no existe, 404 | RF-02, RNF-03 | Superada | 2026-12-21 |
| EBJ-04 | El permiso educandos.borrar ya no existe | RNF-03 | Superada | 2026-12-21 |
| EBJ-05 | Reactivar: solo quien gestiona educandos, y solo a uno dado de baja (E-100) | RF-02, RNF-03 | Superada | 2026-12-29 |
| EBJ-06 | Editar un educando no cambia su baja (E-100) | RF-02 | Superada | 2026-12-29 |
| EBJ-05 | Las fichas sin educando salen en la ronda de su archivo más reciente; las de un educando existente, en ninguna | RF-04, RNF-03 | Superada | 2026-12-21 |
| EBJ-06 | Al borrar la ronda se borran sus fichas sin educando y no las demás; en el registro no queda el nombre | RF-04, RNF-03 | Superada | 2026-12-21 |
| ELE-01 | Borrar para siempre: monitor y tutor 403, sin sesión 401; un activo 400 y uno que no existe 404 (E-86) | RF-02, RNF-03 | Superada | 2026-12-27 |
| ELE-02 | Antes de borrar dice qué se pierde y qué cuentas se quedan sin educandos, y no borra nada | RF-02, RNF-03 | Superada | 2026-12-27 |
| ELE-03 | Con otro nombre → 400 y no se borra | RF-02, RNF-03 | Superada | 2026-12-27 |
| ELE-04 | Se borra con su actividad, permisos y archivos y la cuenta elegida; no las de quien tiene otro educando u otro cargo | RF-02, RNF-03 | Superada | 2026-12-27 |
| MON-01 | El monitor ve en «Usuarios» a tutores y comité, sin DNI ni domicilio; el tutor, 403 (E-87) | RF-01, RNF-03 | Superada | 2026-12-27 |
| MON-02 | El monitor no crea, edita ni borra usuarios (403) | RF-01, RNF-03 | Superada | 2026-12-27 |
| MON-03 | Bloque «Aplicación» del menú: monitor sin registro, tutor sin bloque, sin comisión (400) | RNF-03 | Superada | 2026-12-27 |
| MON-04 | Un monitor corrige una respuesta fuera de plazo y queda en el registro; los demás casos se rechazan | RF-03, RNF-03 | Superada | 2026-12-27 |
| MON-05 | Adjunta la circular solo si asiste; al pasar a «no» se conserva; el tutor sigue con plazo | RF-03, RF-04 | Superada | 2026-12-27 |
| CTR-01 | Una cuenta que crea el administrador entra con la contraseña provisional y no puede hacer nada más → 403 | RF-01, RNF-03 | Superada | 2026-12-22 |
| CTR-02 | Con la contraseña provisional se puede consultar el estado de la cuenta | RF-01 | Superada | 2026-12-22 |
| CTR-03 | Con la contraseña actual mal no se cambia → 400 | RNF-03 | Superada | 2026-12-22 |
| CTR-04 | Si las dos nuevas no coinciden no se cambia → 400 | RNF-03 | Superada | 2026-12-22 |
| CTR-05 | La nueva no puede ser igual que la actual → 400 | RNF-03 | Superada | 2026-12-22 |
| CTR-06 | La nueva tiene que cumplir la política de contraseñas → 400 | RNF-03 | Superada | 2026-12-22 |
| CTR-07 | Tras cambiarla se usa la aplicación, la otra sesión abierta se cierra (401) y queda en el registro | RF-01, RNF-03 | Superada | 2026-12-22 |
| CTR-08 | Si el administrador le pone otra, se cierra su sesión y al entrar se le vuelve a pedir el cambio | RF-01, RNF-03 | Superada | 2026-12-22 |
| CTR-09 | Sin sesión no se puede cambiar ninguna contraseña → 401 | RNF-03 | Superada | 2026-12-22 |
| CTR-10 | Un id en la petición no sirve para cambiar la contraseña de otro: solo cambia la propia | RNF-03 | Superada | 2026-12-22 |
| CTR-11 | Un tutor abre «Mis preferencias» (lee la configuración) pero no puede guardar la del grupo → 403 | RF-07, RNF-03 | Superada | 2026-12-22 |
| CTR-12 | El administrador que cambia la suya desde la tabla de usuarios sigue con su sesión y no queda provisional | RF-01 | Superada | 2026-12-22 |
| AVI-01 | Familia: plazo abierto, plazo que cierra, circular que falta y documentos por corregir; nada de eventos lejanos, pasados o con el plazo sin abrir | RF-03, RNF-06 | Superada | 2026-12-22 |
| AVI-02 | Los textos de los avisos nombran el evento o el documento, nunca al educando | RNF-03 | Superada | 2026-12-22 |
| AVI-03 | El responsable del evento recibe «cierra pronto con respuestas pendientes»; el tutor no recibe avisos de monitor ni de facturas | RF-03, RNF-03 | Superada | 2026-12-22 |
| AVI-04 | Tesorería: facturas por revisar; el id del aviso cambia al llegar una factura nueva | RF-05 | Superada | 2026-12-22 |
| AVI-05 | Quien sube facturas: aviso de las pagadas hace poco, no de las antiguas ni de las de otros | RF-05, RNF-03 | Superada | 2026-12-22 |
| AVI-06 | Preferencias: solo los tipos de sus permisos; desactivar uno lo quita y no se guardan tipos ajenos | RF-07, RNF-03 | Superada | 2026-12-22 |
| AVI-07 | Avisos y preferencias sin sesión → 401; guardar por GET → 405 | RNF-03 | Superada | 2026-12-22 |
| AVR-01 | Reunión nueva hasta que se contesta y próxima si falta menos de un día, menos a quien no va; el tutor no recibe ninguno | RF-07 | Superada | 2026-12-27 |
| AVR-02 | Tarea nueva, que vence y vencida; la de un punto pedagógico no llega al comité y ningún aviso dice de qué trata | RF-07, RNF-03 | Superada | 2026-12-27 |
| AVR-03 | Acta disponible al archivarla; con las reuniones apagadas no hay avisos ni se pueden elegir | RF-07 | Superada | 2026-12-27 |
| ADJ-01 | Un archivo se sube y se ve; con otro contenido o la extensión cambiada → 415, y no queda en el disco | RNF-03 | Superada | 2026-12-27 |
| ADJ-02 | Un enlace solo puede ser de una página web (400) | RNF-03 | Superada | 2026-12-27 |
| ADJ-03 | El comité no abre, quita ni añade nada en un punto pedagógico, ni con su dirección (404) | RNF-03 | Superada | 2026-12-27 |
| ADJ-04 | Hasta 10 por punto; al quitar uno, o borrar el punto, se va su archivo | RF-04 | Superada | 2026-12-27 |
| ADJ-05 | Al borrar la reunión se van los archivos de sus puntos | RNF-03 | Superada | 2026-12-27 |
| ENC-01 | Solo el encargado la lanza, con la reunión en curso; entre 2 y 10 opciones distintas | RF-07 | Superada | 2026-12-27 |
| ENC-02 | Vota quien participa, una vez; votar otra vez cambia el voto | RF-07 | Superada | 2026-12-27 |
| ENC-03 | Anónima: un solo voto, ninguna tabla dice quién votó qué y el resultado sale al cerrarla | RNF-03 | Superada | 2026-12-27 |
| ENC-04 | La de un punto pedagógico no la ve ni la vota el comité | RNF-03 | Superada | 2026-12-27 |
| ENC-05 | Al terminar se cierran, y el acta lleva el resultado y los archivos | RF-04, RF-07 | Superada | 2026-12-27 |
| RAS-01 | Al revisar una tarea se puede poner otra que sale de ella; solo quien lleva la reunión y solo de las que se revisan en ella | RF-07 | Superada | 2026-12-27 |
| RAS-02 | El historial cuenta la cadena entera desde cualquiera de sus tareas; lo pedagógico, 404 para quien no puede verlo | RNF-03 | Superada | 2026-12-27 |
| RAS-03 | Una tarea lleva al acta archivada en la que se puso, y el acta dice qué tareas nuevas salieron | RF-07 | Superada | 2026-12-27 |
| PTA-01 | Una tarea por revisar es un punto: se responde antes de la reunión; no se edita, ni se borra, ni se mueve por su cuenta (409) | RF-07 | Superada | 2026-12-27 |
| PTA-02 | Tiene acta, encuestas y tareas; si se habla de ella sin decir cómo está, sigue pendiente y sale en la siguiente con sus respuestas y el acta vacía | RF-07 | Superada | 2026-12-27 |
| PTA-03 | La migración deja las tareas que ya había igual que las coloca la aplicación, aunque se ejecute dos veces | RF-07 | Superada | 2026-12-27 |
| PTA-04 | Al hacer pedagógico el punto, la revisión de sus tareas se oculta al comité; al borrar la reunión de origen no queda nada de ellas | RNF-03 | Superada | 2026-12-27 |
| TEM-01 | Cada usuario elige su tema, y solo el suyo; uno que no existe → 400, por GET → 405 y sin sesión → 401; null vuelve al del grupo | RNF-06 | Superada | 2026-12-27 |
| AVI-08 | Manifiesto (`display: standalone`, 2 iconos) e icono PNG de 192 px sin sesión; tamaño no válido → 404 | RNF-02 | Superada | 2026-12-22 |
| PSH-01 | Solo se aceptan suscripciones `https` de servicios de push conocidos (no otras direcciones: SSRF), con claves en base64url | RNF-03 | Superada | 2026-12-22 |
| PSH-02 | Al suscribirse, los avisos que ya tiene se dan por enviados; el envío solo manda los nuevos, una vez | RF-03 | Superada | 2026-12-22 |
| PSH-03 | Una suscripción caducada (404/410) se borra; con un error del servicio, el aviso se reintenta en la vuelta siguiente | RF-03, RNF-01 | Superada | 2026-12-22 |
| PSH-04 | Un dispositivo suscrito con otra cuenta pasa a la nueva; anular solo quita la del propio usuario | RNF-03 | Superada | 2026-12-22 |
| PSH-05 | Rutas push sin sesión → 401; suscribir por GET → 405; anular un dispositivo que no es suyo no falla ni lo borra | RNF-03 | Superada | 2026-12-22 |
| PSH-06 | Con la librería y las claves en el servidor, suscribirse por la API guarda la suscripción y una mala → 400; sin ellas → 503 | RF-03 | Superada | 2026-12-22 |
| PSH-07 | Cada aviso push sale en el idioma de su usuario | RF-03, RNF-06 | Superada | 2026-12-22 |
| IDI-01 | `es.json` es JSON válido y tiene el código regional | RNF-06 | Superada | 2026-12-16 |
| IDI-02 | Toda clave de texto usada en el código existe en `es.json` | RNF-06 | Superada | 2026-12-16 |
| IDI-03 | `texto()` en el servidor devuelve el texto o, si falta, la propia clave | RNF-06 | Superada | 2026-12-16 |
| IDI-04 | `va.json` y `en.json` tienen las mismas claves, variables y plurales que `es.json` (el instalador va aparte) | RNF-06 | Superada | 2026-12-22 |
| IDI-05 | El usuario elige su idioma: los errores del servidor salen en él; uno que no existe → 400; `null` vuelve al del grupo | RNF-06, RF-07 | Superada | 2026-12-22 |
| IDI-06 | Sin sesión vale la cabecera `X-Ingeriar-Idioma` si ese idioma existe (`../es` no); `api/idiomas.php` es pública y solo GET | RNF-03, RNF-06 | Superada | 2026-12-22 |
| IDI-07 | Cada usuario cambia solo su idioma: un id en la petición no sirve para cambiar el de otro | RNF-03 | Superada | 2026-12-22 |
| IDI-08 | Idioma del grupo: el tutor → 403; uno que no existe → 400; con `va`, quien no ha elegido lo recibe y la política se redacta en él | RF-07, RNF-03 | Superada | 2026-12-22 |

Resultado: 259 de 259 superadas el 2026-12-22 con AVI-01 a AVI-08 (aplicación instalable y avisos, E-19), contra una base de
pruebas recién creada con `schema.sql` y `demo.sql` y la migración `2026-12-avisos.sql` aplicada dos veces. La primera
ejecución dio 258 de 259: AVI-05 encontró que `mb_strlen()` no existe sin `mbstring`, que no es una dependencia del servidor;
se cambió por `iconv_strlen()`. El *service worker*, la cola sin conexión, el aviso de conexión, compartir, el mapa y la
pantalla de avisos se probaron además en Chromium sin interfaz por el protocolo de depuración, apagando el servidor
para simular la falta de conexión.

Comprobación de E-49 (escala de diseño, 2026-12-22), en Chromium sin interfaz contra la base de pruebas. Se volcó el
estilo calculado de todos los elementos, con sus `::before` y `::after` y 42 propiedades (letra, colores, bordes, radios,
sombras, espacios, tamaños y transiciones). Se hizo en 66 vistas: escritorio a 1280 px (acceso, política, todas las vistas
del administrador, el formulario de usuario, Configuración, monitor y tutor) y móvil a 360 px (todas las pestañas del tutor
y del administrador, Configuración y acceso), en claro y en oscuro.
- Antes y después: 0 diferencias y las 62 capturas iguales píxel a píxel. Dos pasadas antes del cambio también daban 0
  diferencias, así que la comparación es estable.
- Al cambiar `--espacio-2` y `--letra-m` solo durante la prueba, cambiaron las 38 vistas de escritorio y las 28 del móvil.

Contenedores (E-56, 2026-12-26), en el servidor del grupo, con datos ficticios y sin abrirlo a internet:

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| CNT-01 | `comprobar-servidor.php` como `www-data`: ningún FALTA ni AVISO después de instalar | RNF-05 | Superada | 2026-12-26 |
| CNT-02 | Borrar los contenedores y volver a crearlos: mismos eventos, respuestas, foto, color y nombre del grupo | RNF-04 | Superada | 2026-12-26 |
| CNT-03 | `CF-Connecting-IP` inventada desde el servidor o desde otro contenedor no cambia la IP registrada; desde la IP del túnel, sí | RNF-03 | Superada | 2026-12-26 |
| CNT-04 | La cookie lleva `Secure` solo si el HTTPS lo indica el túnel | RNF-03 | Superada | 2026-12-26 |
| CNT-05 | `server/`, `storage/` y `copias/` → 404; la imagen no lleva claves, datos ni `.git`; el código no se puede modificar | RNF-03 | Superada | 2026-12-26 |
| CNT-06 | MySQL sin puertos publicados ni salida a internet; PHP y MySQL con la hora de Madrid | RNF-03 | Superada | 2026-12-26 |
| CNT-07 | Copia automática cifrada y restauración en otra instalación vacía: mismos datos y archivos. Con otra clave, no cambia nada | RNF-04 | Superada | 2026-12-26 |
| CNT-08 | Actualizar con dos migraciones de prueba (SQL y PHP) y volver atrás: sin pérdida de datos y sin restos | RNF-04 | Superada | 2026-12-26 |
| CNT-09 | El túnel no arranca sin token ni sin usuarios; el instalador sin token → 403 | RNF-03 | Superada | 2026-12-26 |
| CNT-10 | Pruebas automáticas dentro de los contenedores, con una base aparte: 325 de 325, instalador 9 de 9, copias 9 de 9, credenciales 9 de 9 | RNF-05 | Superada | 2026-12-26 |

Resultado: 325 de 325 superadas el 2026-12-26 al fusionar en `main` E-29 (arreglo de `mbstring`) y E-55, contra una base de
pruebas recién creada con `schema.sql` y `demo.sql`. Instalador: 9 de 9. Copias: 9 de 9. Credenciales y dependencias: 9 de 9.
PSH-07 falla si el servidor de pruebas no tiene las tres variables `INGERIAR_VAPID_*`: hay que definirlas también.

Resultado: 318 de 318 superadas el 2026-12-24 con CMS-12 (nombres contados sin `mbstring`, arreglo de E-29), contra una
base de pruebas recién creada con `schema.sql` y `demo.sql`. Credenciales y dependencias: 9 de 9. Además, con un `php -S`
sin `mbstring` (`php -n` y solo `pdo`, `mysqlnd`, `pdo_mysql`, `iconv`, `fileinfo`, `ctype` y `phar`, sin OPcache): con el
código de `main`, guardar un cargo y una comisión daba «Call to undefined function mb_strlen()» (error 500); con el arreglo,
200 en los dos.

Resultado: 324 de 324 superadas el 2026-12-24 con CFG-01 a CFG-07 (configuración del grupo fuera del código, E-55),
contra una base de pruebas recién creada con `schema.sql` y `demo.sql`. Las pruebas guardan y restauran
`storage/configuracion/config.json` (o lo borran si no existía) en lugar de `config.php`. La primera pasada dio 322:
- IDI-08 falló porque la configuración se guardaba en memoria toda la ejecución, y un proceso largo (las pruebas, el
  cron) no veía lo guardado después; ahora se lee cada vez;
- CFG-05 se quedó esperando: con el fichero dañado, el error de `AlmacenJson` llamaba a `texto()`, que lee el idioma
  del grupo y esperaba el bloqueo que tenía el propio proceso. Ahora `configuracion.php` no usa `AlmacenJson` ni
  `texto()`, y leer no bloquea (el guardado renombra, así que se lee el fichero entero, viejo o nuevo).

Instalador: 9 de 9, sin configuración guardada. Copias: 9 de 9 (con CPS-09). Credenciales: 8 de 8. Aceptación a mano,
en una copia de la rama en el scratchpad con la base de pruebas: guardar nombre, color, CIF y logo deja `git status`
limpio; sustituir todo el código por un clon nuevo, conservando solo `storage/` y la base, mantiene la configuración y el
logo (idéntico byte a byte) y el manifiesto de la PWA lleva el nombre guardado. Actualización desde `main`: con el código
de `main` se guarda la configuración (se escribe `config.php`); se copia el código nuevo sin `config.php`, se lanza
`migrar-configuracion.php` (repetido, no cambia nada), se deja `config.php` de fábrica y la aplicación sigue mostrando
lo guardado.

Resultado: 384 de 384 superadas el 2026-12-27 con REP-12 (E-75, quinta ronda). Antes, 383 de 383 con TAR-09 (E-75, segunda ronda). Antes, 382 de 382 con BRR-01 y BRR-02 (E-75), y los guiones del navegador adaptados a la pantalla nueva. Antes, 380 de 380 con ACT-01 a ACT-06 (E-67), y 15 comprobaciones en el navegador. Antes, 374 de 374 con TAR-01 a TAR-08 (E-66), y 21 comprobaciones en el navegador. Antes, 366 de 366 con NAV-01 (E-74). Antes, 365 de 365 con PRO-01 y PRO-02 (E-73), y 16 comprobaciones en el navegador. Antes, 363 de 363 con VIV-01 a VIV-03 (E-72). Antes, 360 de 360 el mismo día con CUR-01 a CUR-11 (E-65), contra una base anterior con la migración
`2026-12-reuniones-en-curso.sql` aplicada dos veces. RES-05 empieza ya la reunión de verdad. Instalador: 9 de 9.

Carga de una reunión en curso (E-65), en el equipo de desarrollo: 30 sesiones a la vez durante 30 segundos, 25 puntos y un cambio
cada 3 segundos. 600 peticiones sin errores: 2 ms de mediana al preguntar y 5 ms el 95 % de las recargas. Falta medirlo en el
servidor del grupo, que es menos potente.

Resultado: 349 de 349 superadas el 2026-12-27 con RES-01 a RES-05 (E-64), contra una base anterior con la migración
`2026-12-reuniones-respuestas.sql` aplicada dos veces. REP-08 incluye ya las respuestas pedagógicas. Instalador: 9 de 9.

Resultado: 344 de 344 superadas el 2026-12-27 con REP-01 a REP-11 (E-63), contra una base anterior con la migración
`2026-12-reuniones.sql` aplicada dos veces. Instalador: 9 de 9 (INI-09 compara también las tablas de reuniones).

Resultado: 333 de 333 superadas el 2026-12-27 con REU-01 a REU-07 (E-62), contra una base anterior con la migración
`2026-12-permisos-reuniones.sql` aplicada. Instalador: 9 de 9 (INI-09 aplica también esa migración). COM-03, COM-04 y CMS-03
cambian: el comité tiene además `reuniones.participar`, y el cargo Actas, `reuniones.revisar_actas`.

Resultado: 317 de 317 superadas el 2026-12-24 con CMN-01 a CMN-04 (menú agrupado por comisión, E-29 parte 2), contra una
base de pruebas recién creada con `schema.sql` y `demo.sql`. La primera pasada dio 316: CMN-01 contaba cuatro comisiones y
las pruebas CMS crean una más; se cambió para comprobar que están las cuatro de la semilla. En Chromium sin interfaz, a
1280 px y a 360 px, en claro y en oscuro: el menú lateral del administrador termina con «Tesorería · Facturas» e
«Intendencia · Inventario»; el monitor con «Cuotas» ve los dos bloques; el tutor no ve ningún título. El editor del
menú muestra la comisión de cada entrada, con el selector bloqueado en las que ve el tutor (en el móvil, debajo del
nombre); con el teclado, Intro en «Bajar» mueve la fila y el foco sigue en la flecha. «Más» en el móvil separa los
bloques con el nombre de la comisión.

Resultado: 313 de 313 superadas el 2026-12-23 con CMS-01 a CMS-11 (comisiones, E-29 parte 1), contra una base de
pruebas recién creada con `schema.sql` y `demo.sql` y la migración `2026-12-comisiones.sql` aplicada dos veces encima con
el cliente `mysql`. Las pruebas que usaban el cargo `tesoreria` pasan a «Cuotas» (monitor) y «Merchandising» (comité) y
siguen comprobando lo mismo; COM-04 crea al tutor con «Cuotas». La migración se probó además sobre el esquema y la demo de
`main` con el cliente `mysql`, dos veces: el usuario 2 conserva el acceso con los cinco cargos de tesorería y el cargo
antiguo desaparece. Instalador: 9 de 9. Credenciales: 8 de 8. En Chromium sin interfaz (protocolo de depuración), a
1280 px y a 360 px, en claro y en oscuro: «Cargos y permisos» en sus tres partes sin desbordes (en el móvil, el código y
el nombre en su propia línea); con el teclado, Intro en «Bajar» mueve la comisión y el foco se queda en la flecha;
«Mostrar la columna de un cargo» añade la de Actas y lleva el foco a su primera casilla; Guardar deja el orden nuevo de
las comisiones, el permiso propio de Actas y Correos sin comisión. El formulario de usuario agrupa los cargos por
comisión (y «Otros cargos») y con «Tutor» desactiva todos. La cabecera del usuario 2 dice «Monitor · Tesorería», en el
escritorio y en el móvil, y la tabla de usuarios, «Monitor · Cuotas».

Resultado: 302 de 302 superadas el 2026-12-22 con EXP-01 y EXP-02 (permiso de exportar, E-54; COM-03 y COM-04 cambian
porque comité tiene un permiso más que el tutor), a la primera, contra una base de pruebas recién creada con
`schema.sql` y `demo.sql`. En Chromium a 1280 px: el tutor no tiene controles de exportar en el dashboard, el
calendario, la galería ni educandos; el administrador los tiene en el dashboard, el calendario, educandos, usuarios,
inventario, facturas y el registro de accesos.

Resultado: 300 de 300 superadas el 2026-12-22 con ALB-01 a ALB-15 (álbum con contraseña, E-41 parte 2), a la primera y
dos veces seguidas (la segunda comprueba que las pruebas dejan el álbum como estaba), contra una base de pruebas recién
creada con `schema.sql` y `demo.sql` y la migración `2026-12-album-galeria.sql` aplicada dos veces. Instalador: 8 de 8.
Credenciales: 8 de 8. Copias: 8 de 8. En Chromium (1280 px y 360 px): el bloque de Configuración (abrir sin contraseña
avisa; con contraseña queda abierto), el enlace en la pantalla de acceso, la entrada con contraseña mal y bien, la
galería sin botones de editar, el visor con «Descargar» y sin «Mover» ni «Borrar», la visita que caduca al cambiar la
contraseña (vuelve a la entrada con el aviso), «Salir del álbum» y, con cuenta, `album.html` lleva a la aplicación;
sin desbordes ni errores en la consola.

Resultado: 285 de 285 superadas el 2026-12-22 con GAL-12 a GAL-20 (galería por rondas, E-41 parte 1; GAL-04 y GAL-06
cambian porque el tutor ahora ve toda la galería), a la primera, contra una base de pruebas recién creada con
`schema.sql` y `demo.sql`. La migración `2026-12-galeria-rondas.sql` se probó sobre el esquema anterior con dos fotos
de eventos: rellena la ronda y el tipo, se puede aplicar dos veces, deja las tablas como `schema.sql` y, al borrar un
evento, su foto se queda sin evento. Instalador: 8 de 8. Credenciales: 8 de 8. Copias: 8 de 8. En Chromium (escritorio
a 1280 px y móvil a 360 px): subir con el formulario a un tipo sin evento, aviso sin fotos, Drive con una carpeta
entera, franjas por evento, seleccionar y mover al Drive, nueva carpeta, visor, el tutor en el móvil y la subida desde
el móvil, sin desbordes ni errores en la consola.

Resultado: 276 de 276 superadas el 2026-12-22 con COM-01 a COM-05 (cargo comité, E-42), a la primera, contra una base
de pruebas recién creada con `schema.sql` y `demo.sql` y la migración `2026-12-cargo-comite.sql` aplicada dos veces. La
migración se probó además sobre el esquema anterior a E-42, con un tutor con tesorería y un permiso añadido a mano al
tutor: el tutor pasa a comité con su tesorería, el monitor con tesorería no cambia y comité recibe los mismos permisos.
Instalador: 8 de 8. Credenciales: 8 de 8. El formulario de usuario se probó en Chromium: al marcar «Tutor» se desmarca y
desactiva tesorería y sale la nota; con comité o monitor se puede marcar.

Resultado: 271 de 271 superadas el 2026-12-22 con IDI-04 a IDI-08 y PSH-07 (idiomas, E-36 parte 2), contra una base de
pruebas recién creada con `schema.sql` y `demo.sql` y la migración `2026-12-idioma-usuarios.sql` aplicada dos veces. IDI-05
falló la primera vez por la propia prueba (`?? 'x'` con un valor `null`). Al terminar no queda ninguna fila en
`usuarios_preferencias` y `config.php` vuelve al castellano. Instalador: 8 de 8 (INI-05 con la tabla nueva en
`modelo.json`). Credenciales y dependencias: 8 de 8. Además se probó en Chromium sin interfaz, por el protocolo de
depuración, en 1280 y 390 px: cambio a valenciano y a inglés desde Configuración (escritorio y móvil), errores del servidor
en el idioma elegido, pantalla de acceso en el último idioma usado y ninguna vista desbordada (dashboard, calendario,
galería, facturas, inventario, educandos y las pantallas del móvil).

Resultado: 265 de 265 superadas el 2026-12-22 con PSH-01 a PSH-06 (avisos push, E-53), con la migración
`2026-12-avisos-push.sql` aplicada dos veces y el servidor de pruebas con claves VAPID de usar y tirar. El envío real a
los servicios de push no se prueba aquí: las pruebas usan un enviador falso que responde «enviado», «caducada» o «error».
Se probó en el móvil (MAN-132). PSH-06 fallaba la segunda vez porque miraba si el push estaba disponible en el proceso
de las pruebas y no en el servidor web; ahora se lo pregunta al servidor (`push_estado`). Instalador: 8 de 8 (INI-05 con
las dos tablas nuevas en `modelo.json`). Credenciales y dependencias: 8 de 8.

Resultado anterior: 251 de 251 superadas el 2026-12-22 con CTR-01 a CTR-12 (cambio de contraseña, E-52), contra una base de pruebas
recién creada con `schema.sql` y `demo.sql`. La migración `2026-12-cambio-contrasena.sql` se aplicó dos veces sobre esa base
y una vez sobre el esquema anterior a E-52. Instalador: 7 de 7 (el modelo incluye la tabla nueva). Copias: 8 de 8.
Credenciales: 6 de 6. `reiniciar-ejemplo.php` crea sus 30 cuentas sin ninguna contraseña provisional.

Resultado anterior: 239 de 239 superadas el 2026-12-22 con INV-16 a INV-21 (marcas de recogida de las listas, E-51), contra una base de
pruebas recién creada. Instalador: 7 de 7. Copias: 8 de 8.

Resultado anterior: 233 de 233 superadas el 2026-12-21 con EBJ-01 a EBJ-06 (baja de educandos, E-38) y ROL-18 y PED-11 adaptadas, contra una base
de pruebas recién creada. La migración `2026-12-educandos-sin-borrar.sql`, aplicada dos veces sobre el esquema anterior, deja los mismos
permisos que `schema.sql`. Instalador: 7 de 7. Copias: 8 de 8.

Resultado anterior: 227 de 227 superadas el 2026-12-21 con PRV-01 a PRV-12 (política de privacidad, E-37), contra una base de pruebas recién
creada con `schema.sql` y `demo.sql` (MySQL 8.4.13, puerto 3399). La migración `2026-12-politica-privacidad.sql`, aplicada dos veces sobre
el esquema anterior, deja la misma estructura que `schema.sql`. Instalador: 7 de 7, con `modelo.json` regenerado. Copias: 8 de 8.

Resultado anterior: 215 de 215 superadas el 2026-12-17 con PRM-01 a PRM-11 (revisión de permisos, E-32) y AUS-07 cambiada, contra
una base de pruebas recién creada con `schema.sql` (MySQL 8.4.13, puerto 3399). La migración
`2026-12-revision-permisos.sql`, aplicada dos veces sobre el esquema anterior, deja la tabla `facturas` y los permisos igual
que `schema.sql`. Instalador: 7 de 7, con `modelo.json` regenerado.

Resultado anterior: 185 de 185 superadas el 2026-12-10 con AUS-01 a AUS-12 (autorización de ausencia, E-21) y RON-04 ampliada
(la ronda vencida borra también las autorizaciones). La migración `2026-12-ausencia-por-actividad.sql`, aplicada sobre el
esquema anterior, deja la misma estructura y el mismo catálogo que `schema.sql`. Instalador: 7 de 7.

Resultado anterior: 173 de 173 superadas el 2026-12-10 con PED-01 a PED-11 (permisos de los educandos, E-20), contra una
base de pruebas recién creada con `schema.sql`. REV-01 a REV-07 siguen superadas con el botón de revisión común.
Las pruebas del instalador (INI-01 a INI-07) también, con `modelo.json` regenerado.

Resultado anterior: 162 de 162 superadas el 2026-12-09 con ZIP-04 (ZIP de todas las secciones), ya con `php-zip`
instalado: ZIP-02 a ZIP-04 comprueban el contenido real del ZIP.

Resultado anterior: 161 de 161 superadas el 2026-12-09 con REV-01 a REV-07 y ZIP-01 a ZIP-03 (revisión de circulares y ZIP,
E-22 parte 2). En este equipo no está `php-zip`: ZIP-02 y ZIP-03 comprobaron la respuesta 501; con la extensión
instalada comprueban el 404 y el contenido del ZIP.

Resultado anterior: 151 de 151 superadas el 2026-12-09 con ASI-01 a ASI-05 (vista de asistencia de un evento, E-22 parte 1).

Resultado anterior: 146 de 146 superadas el 2026-12-09 con PAN-01 a PAN-03 (colores de la pañoleta, E-34).

Resultado anterior: 143 de 143 superadas el 2026-12-09 con FAC-14 y RON-06 (facturas por ronda, E-33).

Resultado anterior: 141 de 141 superadas el 2026-12-09 con DOM-07 (usuarios relacionados en la fila desplegable del
educando, E-27).

Resultado anterior: 140 de 140 superadas el 2026-12-09 con las 9 pruebas de E-24 (EDA-01 a EDA-03 y DOM-01 a DOM-06),
en la base de pruebas migrada. También 7/7 del instalador y 8/8 de copias.

Resultado anterior: 131 de 131 superadas el 2026-12-09 (revisión general de todas las funciones; sin cambios de código desde
la ejecución anterior salvo las tablas separadas de educandos del 2026-11-23, que solo afectan al cliente).

Resultado anterior: 131 de 131 superadas el 2026-11-18 (con las pruebas de E-15 a E-18).

Resultado anterior: 107 de 107 superadas el 2026-11-17 (servidor de PHP con 4 procesos para que las escrituras sean simultáneas).
El script copia los JSON del inventario al empezar y los restaura al terminar.

Resultado anterior: 97 de 97 superadas el 2026-11-17 con `schema.sql` y `demo.sql` nuevos tras la refactorización de E-02
(las 93 anteriores sirven para comprobar que el comportamiento no ha cambiado).

Resultado anterior: 93 de 93 superadas el 2026-11-17 con `schema.sql` y `demo.sql` nuevos, y en una copia de la base del usuario
con todas las migraciones aplicadas.

Resultado anterior: 79 de 79 superadas el 2026-11-17 con `schema.sql` y `demo.sql` nuevos, y en una copia de la base del usuario
tras aplicar todas las migraciones.

Resultado anterior: 69 de 69 superadas el 2026-11-17 en tres bases: con el esquema anterior más `2026-11-roles.sql`
(columna `rol` aún presente), después de `2026-11-roles-retirar-columna.sql` y con `schema.sql` y `demo.sql` nuevos.

### Copias de seguridad (`server/pruebas/pruebas-copias.php --base-vacia=<base> --confirmar`)

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| CPS-01 | La copia genera un zip con la base de datos y storage/, con permisos 0600 | RNF-04 | Superada | 2026-11-17 |
| CPS-02 | La retención conserva solo las N copias más recientes | RNF-04 | Superada | 2026-11-17 |
| CPS-03 | No se ejecutan dos copias a la vez (bloqueo) | RNF-04 | Superada | 2026-11-17 |
| CPS-04 | Con clave, la copia se cifra con AES-256 y no se puede abrir sin ella | RNF-03, RNF-04 | Superada | 2026-11-17 |
| CPS-05 | El registro anota cada ejecución y avisa de las copias sin cifrar | RNF-04 | Superada | 2026-11-17 |
| CPS-06 | Con una clave incorrecta no se restaura nada | RNF-03 | Superada | 2026-11-17 |
| CPS-07 | Restaurar la copia cifrada en una base vacía reproduce datos y archivos | RNF-04 | Superada | 2026-11-17 |
| CPS-08 | No se restaura sobre una base con datos sin --sobrescribir | RNF-04 | Superada | 2026-11-17 |
| CPS-09 | La copia restaurada trae la configuración del grupo (`storage/configuracion/config.json`, E-55). Si no hay, la prueba crea una y la borra al terminar | RNF-04 | Superada | 2026-12-24 |
| CPS-10 | La copia restaurada trae las reuniones y los PDF de sus actas | RNF-04 | Superada | 2026-12-27 |

Resultado: 10 de 10 superadas el 2026-12-27 (con CPS-10, E-68).

Resultado: 8 de 8 superadas el 2026-12-09 (origen: la base de pruebas con `demo.sql`; restauración en otra base vacía).

Resultado anterior: 8 de 8 superadas el 2026-11-17 (CPS-07 compara el número de filas de todas las tablas y el contenido
de cada archivo de storage/ entre el origen y la restauración).

### Reuniones en directo (`python3 server/pruebas/pruebas-directo.py` y `node server/pruebas/pruebas-texto.js`)

Sin base de datos: la primera arranca el servidor de verdad con un PHP simulado; la segunda prueba el código del navegador. Para que
VIV-01 a VIV-03 se prueben enteras, el servidor web y `pruebas.php` necesitan la misma `INGERIAR_DIRECTO_CLAVE` e
`INGERIAR_DIRECTO_AVISOS=127.0.0.1:<puerto libre>`.

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| DIR-01 | Sin un pase firmado para eso y reciente no se entra, ni se admite un aviso | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-02 | Dos personas escriben a la vez en el mismo texto: queda lo de las dos, igual para todos, y se guarda | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-03 | Si alguien guarda sin directo mientras se escribe, se une | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-04 | De un punto pedagógico no le llega nada a quien no puede verlo: ni el texto, ni quién responde, ni que algo ha cambiado | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-05 | Quien no toma el acta no escribe; al dejar de tomarla se le corta al momento | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-06 | Si un punto pasa a ser pedagógico, se le cierra a quien lo tuviera abierto | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-07 | Tras un corte se recibe solo lo que falta, y la conexión anterior de la misma pestaña deja de contar | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-08 | Límites: tamaño del texto, mensajes mal hechos y demasiados mensajes | RF-07, RNF-03 | Superada | 2026-12-27 |
| DIR-09 | Antes de terminar la reunión se guarda lo último que se ha escrito | RF-07, RNF-03 | Superada | 2026-12-27 |
| TXT-01 | Transformar, componer y comparar operaciones: 40 000 casos al azar | RF-07 | Superada | 2026-12-27 |
| TXT-02 | 400 reuniones simuladas con 3 pantallas, retrasos y cortes: todas acaban igual y no falta ni se repite nada | RF-07, RNF-02 | Superada | 2026-12-27 |

Navegador (E-72): 21 comprobaciones con cuatro sesiones (dos ordenadores y dos móviles) y 30 sin el servidor en directo, superadas.
Carga, en el equipo de desarrollo: 30 personas en el mismo acta y 5 escribiendo a la vez durante 25 segundos; 629 cambios, el mismo texto
para todas, confirmación en 0,9 ms de mediana (p95: 1,3 ms) y 42 MB de memoria.

### Instalador (`INGERIAR_DB_NAME=<base vacía> server/pruebas/pruebas-instalador.php <url> --confirmar`)

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| INI-01 | En una base vacía el instalador está disponible sin sesión | RNF-05 | Superada | 2026-11-17 |
| INI-02 | Un schema.sql con DROP, GRANT o INTO OUTFILE se rechaza sin ejecutar nada | RNF-03 | Superada | 2026-11-17 |
| INI-03 | Un modelo con errores se rechaza con un mensaje claro | RNF-06 | Superada | 2026-11-17 |
| INI-04 | Instalar subiendo schema.sql crea el esquema completo | RNF-05 | Superada | 2026-11-17 |
| INI-05 | Instalar con el asistente deja el mismo esquema y datos que schema.sql (aceptación) | RNF-05 | Superada | 2026-11-17 |
| INI-06 | El primer administrador entra con su cargo y sus permisos | RF-01 | Superada | 2026-11-17 |
| INI-07 | Con la aplicación en uso, el instalador responde 403 sin sesión (desde E-30, tampoco dice qué dependencias faltan) | RNF-03 | Superada | 2026-11-17 |
| INI-08 | El estado dice qué dependencias del servidor faltan, con su paquete (E-30) | RNF-05 | Superada | 2026-12-22 |
| INI-09 | Migrar a las comisiones desde el esquema anterior deja la misma estructura y datos que instalar de cero (E-29) | RNF-05 | Superada | 2026-12-23 |

Resultado: 9 de 9 superadas el 2026-12-23 con INI-09 (E-29; INI-05 compara también `comisiones` y
`comisiones_permisos`).

Resultado anterior: 8 de 8 superadas el 2026-12-22 con INI-08 (E-30). Comprobado además a mano con `php -n -S` (PHP sin
extensiones): el estado lista `pdo_mysql`, `fileinfo`, `iconv`, `ctype`, `phar` y `zip`, no deja instalar, y la acción
`instalar` responde 500 con el aviso de dependencias.

Resultado anterior: 7 de 7 superadas el 2026-12-09, con un servidor de PHP propio apuntando a una base vacía; al terminar la
base quedó vacía otra vez.

Resultado anterior: 7 de 7 superadas el 2026-11-18 (con el modelo de E-18). El token de instalación (`INGERIAR_TOKEN_INSTALACION`) se comprobó a mano:
sin token o con uno incorrecto, 403; con el correcto, 200.

### Credenciales y dependencias del servidor (`server/pruebas/pruebas-credenciales.php`, E-10 y E-30)

No necesita base de datos: copia los ficheros que intervienen en una carpeta temporal y ejecuta cada caso sin las
variables `INGERIAR_*` de la terminal, así nunca lee ni escribe un `credenciales.php` de verdad.

| ID | Prueba | Requisito | Resultado | Fecha |
|---|---|---|---|---|
| CRE-01 | Sin variable ni `credenciales.php` no se conecta y explica dónde configurar la contraseña | RNF-03, RNF-05 | Superada | 2026-12-22 |
| CRE-02 | La contraseña se toma de la variable de entorno | RNF-05 | Superada | 2026-12-22 |
| CRE-03 | Sin variable, los datos se toman de `credenciales.php` | RNF-05 | Superada | 2026-12-22 |
| CRE-04 | La variable de entorno manda sobre `credenciales.php` y lo que falta usa el valor por defecto | RNF-05 | Superada | 2026-12-22 |
| CRE-05 | La plantilla `credenciales.ejemplo.php` se puede copiar tal cual y trae todas las claves de la base | RNF-05 | Superada | 2026-12-22 |
| CRE-06 | Ninguna contraseña de MySQL escrita en el código del servidor | RNF-03 | Superada | 2026-12-22 |
| DEP-01 | Cada extensión de PHP que usa el código está en `Dependencias::EXTENSIONES` | RNF-05 | Superada | 2026-12-22 |
| DEP-02 | Cada programa externo que lanza el código está en `Dependencias::PROGRAMAS` | RNF-05 | Superada | 2026-12-22 |
| DEP-03 | El código propio no llama a funciones `mb_` (mira los tokens de PHP, no los comentarios), y `nombreValido()`, en un PHP sin `mbstring` y solo con `iconv`, cuenta caracteres y rechaza lo vacío y lo que no es UTF-8 | RNF-05 | Superada | 2026-12-24 |

Resultado: 9 de 9 superadas el 2026-12-24 (con DEP-03, arreglo de `mbstring` de E-29). Con el `superapi.php` de `main`,
DEP-03 falla y señala las dos llamadas a `mb_strlen`.

Resultado: 8 de 8 superadas el 2026-12-22 (con DEP-01 y DEP-02, E-30).

### Comprobaciones complementarias (2026-12-09)

Hechas a mano desde la línea de comandos, porque no están en ningún script:

| Comprobación | Resultado |
|---|---|
| `php -l` sobre todos los `.php` de `server/` y `public/` | Sin errores |
| `node --check` sobre todos los `.js` de `public/` | Sin errores |
| Registro de los servidores de PHP durante las tres baterías | Ninguna respuesta 500 ni avisos de PHP |
| Restos de las pruebas (usuarios, eventos, archivos en `storage/`, base del instalador) | Ninguno |
| `logout.php` y, después, la API | 200 y luego 401 |
| Acciones de `superapi.php` sin prueba automática, como administrador: `usuario_actual`, `entidades`, `roles`, `catalogos`, `configuracion`, `dashboard`, `conservacion`, `conservacion_rondas`, `columnas`, `tabla` (educandos, eventos, usuarios), `educandos_usuario` | 200 con datos coherentes |
| Páginas estáticas (`index.html`, `login.html`, `instalador.html`, JS y CSS) | 200 |

Pendiente: pasar estas comprobaciones de `logout.php` y de esas acciones de `superapi.php` a `pruebas.php`. La interfaz
del navegador no tiene pruebas automáticas; se comprueba con las pruebas manuales de abajo.

## Pruebas manuales (interfaz)

Para hacerlas en el navegador con `demo.sql` cargado: administrador `usuario1@ingeriar.test` / `ingeriar-1`,
scouter `usuario2@ingeriar.test` / `ingeriar-2`, tutor `usuario3@ingeriar.test` / `ingeriar-3`.
Rellenar la columna Resultado con «Superada» o «No superada (motivo)» y la fecha.

| ID | Rol | Prueba | Resultado esperado | Requisito | Resultado | Fecha |
|---|---|---|---|---|---|---|
| MAN-01 | Todos | Iniciar sesión desde `login.html` | Entra y muestra el dashboard de su rol | RF-01, RF-07 | Pendiente | |
| MAN-02 | Todos | Contraseña incorrecta | Mensaje «Email o contraseña incorrectos» sin recargar | RF-01 | Pendiente | |
| MAN-03 | Todos | Botón «Salir» | Vuelve a `login.html`; al pulsar Atrás no se ven datos | RF-01 | Pendiente | |
| MAN-04 | Administrador | Editar un usuario | El campo contraseña aparece vacío; guardarlo vacío no la cambia | RF-01, RNF-03 | Pendiente | |
| MAN-05 | Administrador | Crear usuario con `abcdefgh` | Aviso con el motivo; no se cierra el formulario | RF-01 | Pendiente | |
| MAN-06 | Administrador | Crear, editar y borrar un educando | Los cambios aparecen en la tabla con su sección | RF-02 | Pendiente | |
| MAN-07 | Tutor | Menú y tabla de educandos | Solo la entidad educandos y solo sus educandos | RF-01, RF-02 | Pendiente | |
| MAN-08 | Scouter | Crear un evento con varias secciones | Aparece en el calendario con el color de su tipo | RF-03 | Pendiente | |
| MAN-09 | Tutor | Confirmar asistencia y subir una entrega | Se guarda; no se permite tras la fecha de fin | RF-03, RF-04 | Pendiente | |
| MAN-10 | Scouter | Crear una factura con imagen | La factura se guarda con la imagen | RF-05 | Pendiente | |
| MAN-11 | Administrador | Cambiar color y nombre del grupo en configuración | Se aplican al guardar | RF-07 | Pendiente | |
| MAN-12 | Administrador | Configuración → «Descargar copia (JSON)» | Descarga `ingeriar-copia-<fecha>.json` | RNF-04 | Pendiente | |
| MAN-13 | Administrador | Exportar una tabla a CSV, JSON, HTML e impresión | Los cuatro formatos funcionan | RF-07 | Pendiente | |
| MAN-14 | Scouter | Galería → «Subir fotos» a un evento | Aparecen en «Ronda / tipo / evento» con miniaturas | RF-04 | Pendiente | |
| MAN-15 | Todos | Visor de la galería | Flechas del teclado pasan de foto; Escape cierra; «Descargar» funciona | RF-04, RNF-06 | Pendiente | |
| MAN-16 | Tutor | Galería | Sin botón de subir ni de borrar; solo eventos de sus secciones | RF-04, RNF-03 | Pendiente | |
| MAN-17 | Todos | Galería y formularios en modo oscuro | Textos y carpetas legibles | RNF-06 | Pendiente | |
| MAN-18 | Todos | Pantalla estrecha (móvil) | La galería y las tablas se pueden usar sin desbordarse | RNF-02, RNF-06 | Pendiente | |
| MAN-19 | Cualquiera | Abrir `/storage/galeria/<archivo>` y `/server/` en Apache | Acceso denegado | RNF-03 | Pendiente | |
| MAN-20 | Sin sesión | Abrir `instalador.html` y enviarlo con la aplicación en uso | «La aplicación ya está instalada…» | RNF-03 | Pendiente | |
| MAN-21 | Administrador | Poner `fecha_baja` a un educando desde su formulario | Sale en cursiva al final de la tabla; desaparece del tutor y del dashboard | RF-02 | Pendiente | |
| MAN-22 | Administrador | Configuración → «Datos vencidos» con un educando de baja de hace más de 5 años | Aparece con su número de archivos; al eliminar desaparece | RF-02, RNF-03 | Pendiente | |
| MAN-23 | Administrador | Abrir la tabla `registro_accesos` tras ver una entrega | Aparece la fila; editar o borrar da error | RNF-03 | Pendiente | |
| MAN-24 | Administrador | Crear un usuario: elegir un cargo básico y marcar Tesorería | Se guardan los dos; la tabla muestra «Monitor · Tesorería» | RF-01 | Pendiente | |
| MAN-25 | Administrador | Configuración → «Cargos y permisos»: crear «Secretaría» y darle `educandos.gestionar` | Aparece la columna; un tutor con ese cargo puede editar educandos | RF-01 | Pendiente | |
| MAN-26 | Administrador | En una base con un único administrador, quitarle el cargo o borrarlo | «No se puede: nadie podría gestionar los cargos» | RNF-03 | Pendiente | |
| MAN-27 | Monitor | Tabla de educandos | Ve Nuevo y Editar, no Borrar; puede rellenar `fecha_baja` | RF-02 | Pendiente | |
| MAN-28 | Monitor con tesorería | Cabecera, dashboard y facturas | Cabecera «Monitor · Tesorería»; ve el gasto total y todas las facturas | RF-01, RF-07 | Pendiente | |
| MAN-29 | Monitor | Facturas → «+ Nueva factura» con imagen | Aparece en Pendientes con su miniatura | RF-05 | Pendiente | |
| MAN-30 | Tesorería | Mover una factura con los botones y arrastrándola | Cambia de columna; el detalle muestra quién y cuándo | RF-05, RNF-06 | Pendiente | |
| MAN-31 | Cualquiera | Abrir una factura pagada | Sin botones de editar ni borrar; aviso de bloqueo | RF-05 | Pendiente | |
| MAN-32 | Monitor | Tablero en pantalla estrecha | Las columnas se apilan | RNF-02, RNF-06 | Pendiente | |
| MAN-33 | Administrador | Configuración → «Documentos base y plantillas»: subir la ficha sanitaria | Aparece «Plantilla actual» | RF-04, RF-07 | Pendiente | |
| MAN-34 | Tutor | Educandos → «Ver documentación»: descargar y subir la ficha sanitaria | Queda «pendiente de revisión»; el dashboard baja el contador | RF-04 | Pendiente | |
| MAN-35 | Monitor | Revisar ese documento y pedir una corrección | El tutor ve «A corregir» con la observación | RF-04 | Pendiente | |
| MAN-36 | Monitor | Inventario: crear Trastero › Zona A y Local, y material en ambos | Árbol y tabla con «Dónde está» | RF-06 | Pendiente | |
| MAN-37 | Monitor | Listas: arrastrar material a la derecha y usar «→» con el teclado | Pide la cantidad; calcula lo que hay que comprar | RF-06, RNF-06 | Pendiente | |
| MAN-38 | Monitor | «Documento para imprimir» | Material agrupado por ubicación y lista de compras | RF-06 | Pendiente | |
| MAN-39 | Monitor | Guardar como plantilla y «Usar para una salida» | Se crea la lista con el contenido de la plantilla | RF-06 | Pendiente | |
| MAN-40 | Sin sesión | Instalador en una base vacía: recorrer los 4 pasos con el modelo de Ingeriar | Se instala y se puede entrar con el administrador | RNF-05, RNF-06 | Pendiente | |
| MAN-41 | Sin sesión | Instalador: añadir una tabla con una clave foránea, descargar y volver a cargar el modelo JSON | La vista previa muestra la tabla y la clave | RNF-05 | Pendiente | |
| MAN-42 | Monitor | Plano del inventario: arrastrar una ficha a otra caja y elegir la cantidad | Se resta del origen y se suma en el destino | RF-06 | Pendiente | |
| MAN-43 | Monitor | Plano: arrastrar el título de una caja dentro de otra, y luego al fondo | Pasa a ser sububicación y luego ubicación principal | RF-06 | Pendiente | |
| MAN-44 | Monitor | Plano con teclado: botón «⇄» de una ficha | Pide destino y cantidad y mueve el material | RF-06, RNF-06 | Pendiente | |
| MAN-45 | Monitor | Lista: pedir 20 de un material del que hay 10 repartidos en dos sitios | Coge de donde más hay primero y pone 10 en «Hay que comprar» | RF-06 | Pendiente | |
| MAN-46 | Monitor | Lista: arrastrar la ficha de la ubicación con menos cantidad; luego «Reparto automático» | Esa ubicación se coge primero («elegida»); al pulsar, vuelve al reparto por cantidad | RF-06 | Pendiente | |
| MAN-47 | Monitor | Lista: escribir «Malvaviscos» y 30 en «+ Añadir» | Aparece en «Hay que comprar» como «no está en el inventario» | RF-06 | Pendiente | |
| MAN-48 | Tutor | Entregar una ficha de inscripción | El archivo queda en `storage/documentos/permanente/<educando>/` | RF-04 | Pendiente | |
| MAN-49 | Administrador | Configuración → «Rondas vencidas» | Lista solo rondas terminadas hace más del plazo; al eliminar desaparecen su carpeta y sus asistencias | RF-04 | Pendiente | |
| MAN-50 | Administrador | Configuración: cambiar un campo de un apartado y salir sin guardar | Aparece «Cambios sin guardar» y al salir pide confirmación | RNF-06 | Pendiente | |
| MAN-51 | Administrador | Cambiar el color de una sección y de un tipo de evento y guardar | Las filas de educandos, las fichas del tutor, el anillo del dashboard y el calendario usan los colores nuevos | RF-07 | Pendiente | |
| MAN-52 | Monitor | Crear un evento de tipo Sábado y elegir el día | Se proponen las 10:30 y las 13:30; los campos de plazo indican el del tipo | RF-03 | Pendiente | |
| MAN-53 | Tutor | Abrir la asistencia de un evento con el plazo sin abrir y otro con el plazo abierto | El primero indica cuándo se abre y no deja responder; el segundo, hasta cuándo | RF-03 | Pendiente | |
| MAN-54 | Administrador | Poner 1 minuto de inactividad, esperar y usar la aplicación | Vuelve al acceso con «La sesión se ha cerrado por inactividad» | RNF-03 | Pendiente | |
| MAN-55 | Monitor | Educandos: columna «Naz» | Fecha como `12/03/2014` con «(12 años)» más pequeño y atenuado; ordenar por esa columna ordena por fecha | RF-02 | Pendiente | |
| MAN-56 | Administrador | Usuarios: pulsar «▸ Datos» en una fila, ordenar y buscar | Se abre debajo una fila con dirección, código postal, municipio, provincia y DNI («—» si falta); al ordenar o buscar va con su usuario | RF-01 | Pendiente | |
| MAN-57 | Monitor | Usuarios | No aparece «▸ Datos» ni ninguna columna de DNI o domicilio | RNF-03 | Pendiente | |
| MAN-58 | Administrador | Editar un usuario: «+ Añadir educando», elegir educando y relación, «Quitar» otro | Filas alineadas con dos desplegables (como el responsable de un evento); al guardar y volver a abrir se conservan | RF-01, RNF-06 | Pendiente | |
| MAN-59 | Administrador | Formulario de usuario con código postal `4600` | El navegador avisa (5 números) y, si se fuerza, el servidor responde con el mensaje de error | RF-01 | Pendiente | |
| MAN-60 | Tutor | Abrir la asistencia de un evento con provincia | Aparecen «Provincia» y «Comunidad» con sus valores (antes «Provincia» mostraba la comunidad) | RF-03 | Pendiente | |
| MAN-61 | Monitor | Calendario de enero de 2027 con `demo.sql`: «Acampada de invierno» (mié 13 a sáb 16) | Una sola barra de miércoles a sábado, sin cortes | RF-03 | Pendiente | |
| MAN-62 | Monitor | Mismo mes: «Ruta de jueves a martes» (21 a 26) | Dos tramos: jueves a domingo y lunes a martes, a la misma altura, con la esquina recta donde continúa | RF-03 | Pendiente | |
| MAN-63 | Monitor | Mismo mes: «Excursión de dos días» (14 y 15), que se solapa con la acampada | Va en el carril de debajo; los eventos de un día siguen como antes | RF-03 | Pendiente | |
| MAN-64 | Monitor | Enero y febrero de 2027: «Campamento entre meses» (29 ene a 2 feb) | En enero acaba el 31 con la esquina recta; en febrero empieza el 1 con la esquina recta | RF-03 | Pendiente | |
| MAN-65 | Tutor | Pulsar la barra de un evento de varios días | Abre la asistencia del evento (el monitor, su edición), como antes | RF-03 | Pendiente | |
| MAN-66 | Cualquiera | Pasar el ratón por botones (Nuevo, Editar, Borrar…) | Crecen un poco y se oscurecen, sin moverse hacia arriba ni desenfocar el texto | RNF-06 | Pendiente | |
| MAN-67 | Cualquiera | Recorrer una vista con Tab | Cada botón, enlace, casilla y plegable muestra un anillo de foco azul (más claro en modo oscuro) | RNF-06 | Pendiente | |
| MAN-68 | Monitor | Educandos | «Educandos activos» va unido a la tabla (mismo borde, esquinas redondeadas arriba y sombra) | RNF-06 | Pendiente | |
| MAN-69 | Monitor | Calendario: pasar el ratón por un evento y llegar a él con Tab | Se oscurece con un borde claro al pasar el ratón; con Tab, anillo de foco | RNF-06 | Pendiente | |
| MAN-70 | Cualquiera | Pasar el ratón por cabeceras de tablas que no se ordenan (asistencias, dashboard) | Puntero normal; en las tablas generales, mano | RNF-06 | Pendiente | |
| MAN-71 | Scouter | Educandos → «▸ Datos» de un educando con tutores | Se despliega una fila con los usuarios relacionados y su relación (Madre, Padre, Tutor legal o «Sin indicar») | RF-01 | Pendiente | |
| MAN-72 | Tutor | Educandos | No aparece «▸ Datos»; sí el botón de documentación (icono), que abre la misma ventana que antes | RNF-03 | Pendiente | |
| MAN-73 | Tesorería | Facturas | El tablero muestra solo la ronda actual; abajo hay un desplegable por ronda anterior («Ronda 25-26 (N facturas)») con su propio tablero, donde se puede cambiar el estado. En cada columna, los responsables aparecen plegados y en orden alfabético, con «N facturas · importe»; cada columna tiene fondo de su color | RF-05 | Pendiente | |
| MAN-78 | Scouter | Calendario → pulsar un evento con circular en el mes; pulsar una sección de la gráfica; exportar en CSV; imprimir; «← Volver al calendario» | Se ven los datos del evento como en la ventana del tutor, el plazo, la gráfica y la tabla completa; al pulsar la sección, su detalle y la tabla solo con esa sección; el CSV solo trae esa sección; al imprimir no salen los botones; se vuelve al mismo mes. «Editar» y «Borrar» siguen en el panel lateral. Un evento de una sola sección abre directamente su detalle. Como tutor, pulsar el evento abre su respuesta | RF-03, RF-04 | Pendiente | |
| MAN-79 | Scouter | Educandos: buscar por una columna y ordenar por Sección, Naz y Nombre; lo mismo en la vista de asistencia de un evento, junto con pulsar una sección de la gráfica | Busca y ordena igual que antes; Sección en el orden del catálogo; en la vista de asistencia el buscador y la sección elegida se suman | RNF-06 | Pendiente | |
| MAN-81 | Scouter y tutor | Tutor: subir la circular de un evento. Scouter: abrir el evento, pulsar el lápiz de esa fila y escribir qué corregir. Tutor: ver el dashboard y la ventana de asistencia, y volver a subirla. Scouter: marcarla como correcta y exportar en CSV | La tabla pasa de «Por revisar» a «A corregir» (con el texto) sin perder el filtro; el tutor ve «Circular a corregir» con el texto; tras volver a subirla sale «Por revisar»; después «Correcta» con el icono marcado; el CSV trae el estado y no los iconos | RF-03, RF-04 | Pendiente | |
| MAN-82 | Scouter | En la vista de asistencia de un evento de varias secciones: «Descargar todas las circulares (ZIP)»; después pulsar una sección en la gráfica y descargar otra vez; volver a «Todas las secciones» | El primero trae una carpeta por sección con un archivo «Apellidos, Nombre» por circular; al abrir una sección el botón pasa a «Descargar circulares de <sección>» y trae solo esa; al volver, otra vez «todas». El aviso dice cuántas faltan. Sin `php-zip`, el aviso explica que falta | RF-04, RNF-05 | Pendiente | |
| MAN-80 | Scouter | «Exportar como… → Imprimir» en la vista de asistencia de un evento (también con una sección elegida), en Educandos y en el dashboard | La vista previa muestra solo el contenido en negro sobre blanco, sin menú ni botones; la cabecera de las tablas se lee y se repite en cada página; ninguna fila partida; leyendas con sus colores | RNF-06 | Pendiente | |
| MAN-77 | Administrador | Configuración → Apariencia: añadir un color, cambiar otro, quitar uno y guardar | La muestra cambia al momento; tras guardar, el borde inferior de la cabecera muestra las franjas diagonales con esos colores; no deja quitar el último ni pasar de 8 | RF-07 | Pendiente | |
| MAN-75 | Scouter | Desplazar hacia abajo en cada ventana: formulario largo (Nuevo evento), asistencia de un evento, detalle de factura, «Subir fotos», inventario y documentación de un educando | El título (y las pestañas de la documentación) se quedan arriba; solo se desplaza el contenido; la × sigue visible; «Guardar» sigue abajo | RNF-06 | Pendiente | |
| MAN-76 | Tutor | Dashboard → pulsar un pendiente («Confirmar asistencia» o «Falta la circular»), resolverlo y cerrar | Se abre la ventana de asistencia del evento; al cerrarla el pendiente desaparece del dashboard | RF-02, RF-03 | Pendiente | |
| MAN-74 | Administrador | Configuración → «Rondas vencidas» con una ronda que tenga facturas | Cada ronda indica su número de facturas; al borrarla, el aviso final cuenta las facturas borradas | RF-04 | Pendiente | |
| MAN-55 | Administrador | Configuración → «Menú de navegación»: subir Inventario dos puestos y guardar | El menú lateral cambia al momento y se mantiene al volver a entrar (también para otros usuarios) | RNF-06 | Pendiente | |
| MAN-83 | Scouter | Educandos → «▸ Datos» de un educando con tutores; pulsar un email y un teléfono | Cada usuario relacionado sale con su relación, su email y su teléfono, en columnas alineadas; el email abre el correo y el teléfono, la llamada. En la vista de asistencia de un evento ya no aparece el botón de subir la autorización de ausencia; en la documentación del educando, tampoco el de subir fichas | RF-02, RNF-03 | Pendiente | |
| MAN-84 | Tutor con hijos en una sola sección | Calendario | Solo aparecen los eventos de esa sección y los que son para todos | RF-03 | Pendiente | |
| MAN-85 | Administrador y tesorería | Borrar un monitor con facturas; abrir Facturas como tesorería, editar una de sus facturas pendientes y cambiarle el estado | El borrado funciona; sus facturas siguen en su columna como «Nombre (usuario borrado)», agrupadas aparte; al editar, el responsable se ve pero no se puede cambiar; tesorería las edita mientras están pendientes y les cambia el estado; una revisada no ofrece «Editar» | RF-01, RF-05 | Pendiente | |
| MAN-86 | Monitor | Calendario → «Exportar como...» → cada formato; importar el `.ics` en Google Calendar o en el móvil | Salen los eventos del mes que se ve; el CSV se abre en la hoja de cálculo con las tildes bien; el `.ics` crea los eventos con su hora, lugar y descripción; «Imprimir o PDF» abre el diálogo de impresión sin abrir otra pestaña | RF-03, RF-07 | Pendiente | |
| MAN-87 | Monitor y tesorería | Facturas → exportar en CSV y en «Imprimir o PDF» | El monitor solo exporta las suyas; tesorería, todas. Una sección por ronda con su resumen por estado; sin imágenes | RF-05, RF-07 | Pendiente | |
| MAN-88 | Monitor | Inventario → filtrar una ubicación y buscar un material → exportar; pasar a Plano y exportar | En la tabla sale solo lo filtrado (la ubicación con lo que tiene dentro, y el material buscado); en el plano sale todo; al final, el total de cada material | RF-06, RF-07 | Pendiente | |
| MAN-89 | Monitor | Listas de material → abrir una lista → «Imprimir o guardar en PDF» | Se abre el diálogo de impresión directamente, sin la pestaña intermedia, con el mismo documento de antes | RF-06 | Pendiente | |
| MAN-90 | Administrador | Configuración → rellenar «Datos para la política de privacidad» → «Revisar y publicar» → Publicar | Se lee el borrador con los datos del grupo; al publicar lleva a aceptarla; después se ve la versión y quién falta por aceptarla | RNF-03, RF-07 | Pendiente | |
| MAN-91 | Tutor | Entrar con una política publicada; intentar abrir `index.html` sin aceptar; «Salir sin aceptar»; volver a entrar, marcar la casilla y aceptar | La casilla no viene marcada; sin aceptar siempre vuelve a la política; al aceptar entra y no se vuelve a pedir | RNF-03 | Pendiente | |
| MAN-92 | Cualquiera, sin sesión | Pantalla de acceso → «Política de privacidad», también en el móvil | Se lee entera sin entrar y «Volver» lleva al acceso | RNF-03, RNF-06 | Pendiente | |
| MAN-93 | Monitor | Educandos → Editar un educando activo → «Dar de baja»; volver a editarlo desde la tabla de bajas | Pasa a la tabla de bajas con la fecha de hoy y conserva sus datos; al editarlo ya no hay botón de baja ni de borrar | RF-02 | Pendiente | |
| MAN-94 | Administrador | Configuración → «Rondas vencidas» con una carpeta de fichas sin educando | Sale bajo su ronda, con el nombre de la carpeta y el número de archivos | RF-04, RNF-03 | Pendiente | |
| MAN-95 | Monitor | Educandos → «Exportar como...» CSV → «Exportar»; «Cancelar»; repetir y pulsar Escape; repetir y «Exportar» | Sale la ventana con las tablas; cancelar o Escape no descargan nada y devuelven el foco al botón; al confirmar, el CSV tiene las mismas filas y columnas | RF-07, RNF-06 | Pendiente | |
| MAN-96 | Monitor | Dashboard y asistencia de un evento → Imprimir → «Imprimir» | La vista previa es igual que el papel; el diálogo de impresión se abre y al cerrarlo se cierra la ventana | RF-07 | Pendiente | |
| MAN-97 | Monitor | Calendario → `.ics` y JSON → «Exportar» | El `.ics` muestra los eventos del mes con inicio, fin y lugar; el JSON, el texto con sangría; los archivos coinciden | RF-07 | Pendiente | |
| MAN-98 | Monitor | Modo oscuro → exportar en HTML; Inventario → imprimir una lista de material | La ventana se lee bien en modo oscuro; la lista de material va directa a imprimir, sin vista previa | RF-07, RNF-06 | Pendiente | |
| MAN-99 | Cualquiera | Pulsar el botón de tres rayas de la cabecera; elegir cada opción; repetir solo con teclado (Enter, tabulador, Escape) y en el móvil; entrar como administrador y como tutor | Se despliega el menú; el administrador ve «Configuración», «Política de privacidad» y «Salir», el tutor solo las dos últimas; Escape lo cierra y deja el foco en el botón; un clic fuera o elegir una opción lo cierra | RNF-06, RNF-03 | Pendiente | |
| MAN-100 | Monitor | Calendario en diciembre → periodo «Trimestre» → Imprimir/PDF, CSV y `.ics`; ir a enero y repetir; ir a julio y elegir `.ics` | Diciembre: septiembre a diciembre, un mes por página; enero: enero a marzo; la acampada de Navidad sale una vez en cada uno; el periodo se mantiene al cambiar de mes; en un trimestre sin eventos, el `.ics` avisa | RF-03, RF-07 | Pendiente | |
| MAN-101 | Monitor | Dashboard y asistencia de un evento → «Exportar como...» Imprimir → «Imprimir» → Guardar como PDF | El anillo sale pequeño con la leyenda a su lado; ninguna caja del dashboard ni la gráfica se parten entre dos páginas | RF-07, RNF-06 | Pendiente | |
| MAN-102 | Cualquiera | En un móvil real conectado a la misma wifi, abrir `http://<IP del ordenador>/Ingeriar/public/`, entrar y recorrer todas las vistas en vertical | Nada desplaza la página de lado; todo se lee y se pulsa con el dedo sin acercar la imagen; el menú de vistas se desliza y se nota que hay más | RNF-02, RNF-06 | Pendiente | |
| MAN-103 | Monitor | En el móvil, Calendario → tocar un día con eventos → «Asistencia» y «Editar» de un evento | Al tocar el día (también sobre la franja de color) se marca y el panel de debajo sube con sus eventos; «Asistencia» abre la vista de asistencia y «Editar» el formulario | RF-03, RNF-02 | Pendiente | |
| MAN-104 | Tutor | En el móvil, Calendario → tocar un día → «+ Asistencia»; responder y subir un documento | La ventana ocupa casi toda la pantalla, se lee entera y los botones se pulsan con el dedo | RF-03, RNF-02 | Pendiente | |
| MAN-105 | Cualquiera | En un móvil real, entrar; pulsar cada pestaña de abajo; abrir pantallas y volver con el botón Atrás del teléfono; en «Más» → «Versión de escritorio» y, desde el menú ☰, «Versión móvil» | Arranca en la versión móvil; cada pestaña abre su pantalla; Atrás vuelve a la pantalla anterior; con una ventana (formulario, vista previa) o el visor abiertos, Atrás solo los cierra (E-51); la elección de versión se mantiene al recargar | RNF-02, RNF-06 | Pendiente | |
| MAN-106 | Tutor | En el móvil: Inicio → pulsar un pendiente → «Asiste» de un educando → «Entregar o hacer foto» de su circular con la cámara | Se abre Responder del evento; la respuesta se guarda (sigue al volver a entrar); la cámara se ofrece y la circular pasa a «Por revisar» | RF-03, RNF-02 | Pendiente | |
| MAN-107 | Monitor | En el móvil: Agenda → tocar un día → un evento → «Asistencia»; elegir una sección, buscar un educando y marcar una circular como correcta; volver y «Editar» | Lista y mes muestran los mismos eventos; el resumen cambia con la sección; la circular pasa a «Correcta»; el formulario ocupa toda la pantalla y al guardar se ve el evento cambiado | RF-03, RNF-02 | Pendiente | |
| MAN-108 | Monitor y tutor | En el móvil: Educandos → secciones y buscador → ficha; pulsar «Llamar» y «Correo» de un tutor; como tutor, «Mis educandos» → ficha → entregar un documento | El monitor ve avisos, permisos, tutores y documentación; «Llamar» abre el teléfono y «Correo» el correo; el tutor solo ve a sus educandos, sin datos de otras familias, y puede entregar | RF-02, RNF-02 | Pendiente | |
| MAN-109 | Monitor y tutor | En el móvil: Galería → álbum → foto; deslizar a los lados; Atrás; como monitor, «Subir fotos» con la cámara y borrar una | El visor ocupa la pantalla y pasa de foto al deslizar; Atrás lo cierra; el tutor no ve subir ni borrar; la foto subida aparece en su álbum | RF-04, RNF-02 | Pendiente | |
| MAN-110 | Cualquiera | Ordenador con la ventana a menos de 700 px o en modo responsive, y con teclado; después modo oscuro | Con el tabulador se llega a pestañas, filas y botones, con el anillo de foco visible; Enter los pulsa; en modo oscuro se lee todo | RNF-06 | Pendiente | |
| MAN-111 | Monitor, tesorería y tutor | En el móvil, Inicio: tocar una tarjeta de próximas actividades, una de asistencia y una de facturas | El monitor ve las próximas actividades (con «Faltan N días» para la acampada y los cumpleaños) y la asistencia con una barra por sección; tesorería ve además las facturas por revisar y por pagar; el tutor, sus pendientes y las actividades, sin asistencia ni facturas; cada tarjeta abre su pantalla y Atrás vuelve a Inicio | RF-03, RF-05, RF-07, RNF-02 | Pendiente | |
| MAN-112 | Cualquiera | En el móvil: Agenda; tocar un día con eventos; tocarlo otra vez; pasar al mes siguiente; «Próximos» | La Agenda se abre en «Mes»; sin día marcado se ven todos los eventos del mes; con el día marcado, solo los suyos; al tocarlo otra vez vuelven todos | RF-03, RNF-02 | Pendiente | |
| MAN-113 | Monitor y tutor | En el móvil: Educandos; elegir una sección; abrir una ficha; en un evento, «Asistencia» | Cada fila lleva la franja y la etiqueta del color de su sección; los botones de sección también tienen su color; la lista va por sección y de menor a mayor edad, con los de baja en el desplegable «Educandos dados de baja (N)», cerrado, al final; al buscar uno de baja se abre; en modo oscuro la etiqueta se lee | RF-02, RNF-02 | Pendiente | |
| MAN-114 | Cualquiera | En el móvil: pulsar el círculo de la cuenta arriba a la derecha; elegir cada opción; abrir «Más» | El menú muestra el nombre, los cargos, Configuración (si hay permiso), Política de privacidad, Versión de escritorio y Salir; se cierra con un toque fuera; Configuración se abre con Atrás; «Más» solo tiene las vistas del cargo y el tutor no la tiene; los iconos de las pestañas están a la misma altura | RNF-02, RNF-06 | Pendiente | |
| MAN-115 | Monitor | En el móvil: Más → Inventario; entrar en una ubicación y en una de dentro; buscar un material; abrir su ficha; «⇄» para mover 1 a otra ubicación; «+ Material» y «+ Ubicación» dentro de una ubicación; Editar y Borrar; volver con Atrás | Cada nivel es una pantalla con su ruta, sus ubicaciones y su material; la búsqueda dice el total y cada sitio en una línea; los formularios ocupan la pantalla y, al guardar, se ve el cambio; Atrás sube un nivel; no hay que desplazarse de lado | RF-06, RNF-02 | Pendiente | |
| MAN-116 | Monitor | En el móvil: Inventario → Listas de material → una lista; «Editar lista», añadir algo que no está en el inventario y cambiar una cantidad; volver con Atrás sin guardar; «Guardar»; abrir una plantilla y «Usar para una salida»; «+ Nueva lista» | La lista sale agrupada por ubicación con su cantidad y, al final, lo que hay que comprar; al volver sin guardar aparece «Esta lista tiene cambios sin guardar» con Guardar y Descartar; al guardar se ve en el escritorio; la plantilla crea una lista nueva | RF-06, RNF-02 | Pendiente | |
| MAN-117 | Dos monitores | Los dos abren la misma lista de una salida, uno en el móvil y otro en la web; cada uno marca algo; el del móvil sale a otra aplicación y vuelve; desmarcar algo; abrir una plantilla | Cada marca se guarda al momento y sale tachada con «por» quién; el otro la ve al volver a entrar o al volver a la aplicación; arriba se ve «Recogido N de M» y también en la lista; la plantilla no tiene casillas; con cambios sin guardar no se puede marcar | RF-06, RNF-02 | Pendiente | |
| MAN-118 | Monitor | En el móvil: una lista con marcas → «Imprimir o guardar en PDF»; «Guardar como plantilla»; en la web, imprimir la misma lista | En el móvil se abre el documento en una pestaña y se pide imprimir; lo ya cogido sale con ☑ y lo demás con ☐; la plantilla nueva sale sin marcas | RF-06, RNF-02 | Pendiente | |
| MAN-119 | Administrador y usuario nuevo | El administrador crea un usuario en la tabla de usuarios; ese usuario entra con la contraseña que le han puesto; prueba con la actual mal, con dos nuevas distintas y con una nueva igual a la actual; después la cambia bien | Al entrar va directamente a «Cambiar la contraseña», con la explicación de que la puso la administración y solo «Salir»; cada error sale en rojo debajo de los campos; al cambiarla entra en la aplicación (o en la política de privacidad, si falta aceptarla) | RF-01, RNF-03 | Pendiente | |
| MAN-120 | Cualquiera | Con dos sesiones abiertas (por ejemplo, el móvil y la web), Configuración → «Mis preferencias» → cambiar la contraseña en una; usar la otra | En la primera sale «Contraseña cambiada» y sigue dentro; la otra vuelve al acceso con el aviso «La contraseña de tu cuenta ha cambiado» | RF-01, RNF-03 | Pendiente | |
| MAN-121 | Tutor | Menú de tres rayas → Configuración, en la web y en el móvil | Solo aparece «Mis preferencias» con el cambio de contraseña; ningún apartado del grupo | RF-07, RNF-03 | Pendiente | |
| MAN-122 | Administrador | Menú de tres rayas → Configuración | «Mis preferencias» va primero y debajo siguen todos los apartados de siempre; los tres campos de la contraseña están alineados en la misma fila | RF-07, RNF-06 | Pendiente | |
| MAN-123 | Cualquiera | Android, Chrome por USB (`docs/PWA.md` §4): abrir la aplicación; menú → «Instalar la aplicación»; abrirla desde el icono | Sale el diálogo de instalación; el icono es la pañoleta con los colores del grupo; se abre a pantalla completa, sin barra del navegador; la opción ya no sale en el menú | RNF-02, RNF-06 | Pendiente | |
| MAN-124 | Cualquiera | iPhone, Safari con HTTPS: menú → «Instalar la aplicación»; seguir las instrucciones | Sale la explicación de «Compartir → Añadir a pantalla de inicio»; instalada, se abre sin barra de Safari | RNF-02 | Pendiente | |
| MAN-125 | Tutor | Con la aplicación abierta una vez, modo avión; abrirla de nuevo; ir a la agenda y a «Mis educandos» | Se abre igual, con el aviso amarillo «Sin conexión. Se muestran los datos guardados el …»; lo que nunca se abrió dice que no está guardado | RNF-01 | Pendiente | |
| MAN-126 | Tutor | Sin conexión, responder «Asiste» a un evento abierto; volver a activar la red | El aviso cuenta «1 respuesta pendiente de enviar»; la respuesta se ve marcada; al volver la red desaparece y en la web del monitor sale la respuesta | RF-03, RNF-01 | Pendiente | |
| MAN-127 | Tutor | Entregar la circular desde el móvil con «Entregar o hacer foto» → Cámara | El selector ofrece la cámara y los archivos; la foto se sube y se ve en la entrega | RF-03 | Pendiente | |
| MAN-128 | Monitor | En el móvil: una lista de material → «Compartir»; un evento con lugar → pulsar el lugar | Se abre el menú de compartir del teléfono con la lista en texto (lo recogido con ✓); el lugar abre la aplicación de mapas | RF-06, RNF-06 | Pendiente | |
| MAN-129 | Tutor | Menú → «Avisos»; «Ver» en uno; «Elegir qué avisos recibo», desmarcar uno y guardar | El botón del menú tiene un punto rojo y «Avisos» el número; «Ver» abre la respuesta del evento; el tipo desmarcado deja de salir | RF-03, RF-07 | Pendiente | |
| MAN-130 | Cualquiera | Android instalada: «Mis preferencias» → «Activar notificaciones en este dispositivo»; con la aplicación en segundo plano, que aparezca un aviso nuevo (por ejemplo, el monitor marca una circular «a corregir») | El navegador pide permiso; en menos de 15 minutos (o al volver a la aplicación) llega la notificación con la pañoleta; al pulsarla se abre la aplicación | RF-03, RNF-06 | Pendiente | |
| MAN-131 | Administrador | Configuración → publicar la versión nueva de la política de privacidad; un tutor entra | El apartado «Cookies y datos guardados en el dispositivo» explica lo que se guarda sin conexión y cuándo se borra | RNF-03 | Pendiente | |
| MAN-132 | Cualquiera | Android instalada, con el servidor preparado para push (`docs/DEPENDENCIAS.md` §2.10): «Mis preferencias» → «Activar notificaciones en este dispositivo»; **cerrar la aplicación** (quitarla de las recientes); en el ordenador, `php server/push/enviar-avisos.php --probar=<su correo>` | «Mis preferencias» dice que llegan también con la aplicación cerrada; el script escribe «Dispositivo N: ok»; en el móvil sale la notificación de prueba con la pañoleta; al pulsarla se abre la aplicación | RF-03, RNF-06 | Pendiente | |
| MAN-133 | Tutor y monitor | Tutor con las notificaciones activadas y la aplicación cerrada; el monitor marca una circular suya «a corregir»; esperar al cron (o ejecutar `enviar-avisos.php` sin `--probar`) | Llega una sola notificación que nombra el documento y no al educando; al volver a ejecutar el script no llega otra | RF-03, RNF-03 | Pendiente | |
| MAN-134 | Cualquiera | Con las notificaciones activadas en el móvil, «Salir»; ejecutar `enviar-avisos.php --probar=<su correo>` | El script dice que ese usuario no tiene ningún dispositivo suscrito; en el móvil no llega nada | RNF-03 | Pendiente | |
| MAN-135 | Tutor | Configuración → «Idioma» → Valencià → Guardar | La aplicación se recarga en valenciano y vuelve a Configuración; al entrar desde otro navegador o desde el móvil también sale en valenciano | RNF-06 | Pendiente | |
| MAN-136 | Cualquiera | Con el valenciano elegido, «Salir» | La pantalla de acceso sigue en valenciano; con una contraseña mal, el error sale en valenciano | RNF-06 | Pendiente | |
| MAN-137 | Administrador | Configuración → identidad del grupo → «Idioma por defecto» → Valencià; un usuario sin idioma elegido entra en un navegador nuevo | Ve la pantalla de acceso y la aplicación en valenciano; la política de privacidad se redacta en valenciano | RF-07, RNF-06 | Pendiente | |
| MAN-138 | Cualquiera | Móvil (E-25): Más → Configuración → idioma inglés; recorrer Inicio, Agenda, Educandos y Más | Todo sale en inglés y nada se sale de la pantalla con los textos más largos | RNF-06, RNF-02 | Pendiente | |
| MAN-139 | Revisor | Leer `va.json` y `en.json`, sobre todo los términos scouts del glosario de E-36 | Los textos son correctos y usan el glosario aprobado | RNF-06 | Pendiente | |
| MAN-140 | Administrador | Usuarios → nuevo: marcar «Tutor» y después «Comité» | Con «Tutor», «Tesorería» se desmarca, no se puede marcar y sale la nota; con «Comité» se puede marcar y el usuario se guarda con los dos cargos | RF-01 | Pendiente | |
| MAN-141 | Comité con tesorería | Entrar con el usuario 7 de los datos de ejemplo | Ve a sus educandos y sus pendientes como un tutor, y además las facturas de todos | RF-01, RF-05 | Pendiente | |
| MAN-142 | Monitor | Galería → «Subir fotos»: ronda actual, «Sábado», «Sin evento concreto», varias fotos | Se suben con barra de avance y salen en Sábado, en la franja «Sin evento concreto» | RF-04 | Pendiente | |
| MAN-143 | Monitor | Galería → «Subir fotos»: «Otra ronda anterior…» con 2010, «Drive», «O una carpeta entera» con subcarpetas y algún archivo que no sea imagen | Avisa de los archivos saltados; sale la ronda 2010-2011 con el Drive y las mismas subcarpetas | RF-04 | Pendiente | |
| MAN-144 | Monitor | En un tipo, «Seleccionar», elegir varias fotos y «Mover las elegidas» a un evento; desde el visor, «Mover» una sola | Las fotos pasan a la franja del evento elegido | RF-04 | Pendiente | |
| MAN-145 | Monitor | Drive → «+ Nueva carpeta», renombrarla, moverla dentro de otra, intentar moverla dentro de sí misma y borrarla con fotos y vacía | Cada paso funciona; dentro de sí misma y con fotos sale el error | RF-04 | Pendiente | |
| MAN-146 | Tutor | Galería en el escritorio y en el móvil | Ve todas las rondas, tipos y el Drive, sin botones de subir ni mover | RF-04, RNF-02 | Pendiente | |
| MAN-147 | Administrador | Borrar un evento con fotos | Sus fotos siguen en su tipo, en «Sin evento concreto» | RF-04 | Pendiente | |
| MAN-148 | Administrador | Configuración → «Álbum de fotos»: marcar «Álbum abierto» sin contraseña y guardar; después con una contraseña | Sin contraseña avisa; con ella dice la fecha del cambio | RF-04 | Pendiente | |
| MAN-149 | Cualquiera, sin sesión | Pantalla de acceso → «Ver el álbum de fotos»; contraseña mal; después bien, con la casilla | Sale el aviso; con la mal, el error; con la buena, la galería sin botones de subir; las fotos se abren y se descargan | RF-04 | Pendiente | |
| MAN-150 | Cualquiera, sin sesión | Escribir mal la contraseña del álbum 6 veces | La sexta dice cuántos minutos esperar | RNF-03 | Pendiente | |
| MAN-151 | Administrador y visita | Con una visita dentro, el administrador cambia la contraseña; la visita abre otra carpeta o foto | La visita vuelve a la entrada con «La visita al álbum se ha cerrado» | RF-04, RNF-03 | Pendiente | |
| MAN-152 | Administrador | Configuración → política de privacidad → revisar y publicar la versión nueva | Los apartados de acceso, galería, conservación y cookies hablan del álbum y de que las familias ven toda la galería | RF-04, RNF-03 | Pendiente | |
| MAN-153 | Cualquiera, sin sesión | Álbum desde el móvil | El aviso, la entrada y la galería se ven sin desplazarse de lado, con dos fotos por fila | RNF-02 | Pendiente | |
| MAN-154 | Administrador | Activar el modo oscuro y recorrer el dashboard, el calendario, educandos, facturas y Configuración | Ningún texto sale negro ni granate oscuro sobre el fondo oscuro; las cifras del dashboard y las flechas del calendario se leen | RNF-06 | Pendiente | |
| MAN-155 | Cualquiera | Pantalla de acceso con el álbum abierto, en el escritorio y en el móvil | «Ver el álbum de fotos» y «Política de privacidad» salen en la misma línea; con el álbum cerrado solo sale la política | RNF-06, RNF-02 | Pendiente | |
| MAN-156 | Administrador | Educandos: con el teclado, Tab hasta la cabecera «Nombre» e Intro; después espacio | La cabecera tiene un anillo blanco; Intro ordena de la A a la Z y espacio al revés | RNF-06 | Pendiente | |
| MAN-157 | Administrador | En un formulario, pulsar en un campo de texto, en claro y en oscuro | El borde del campo se ve antes de pulsar; al pulsar sale un anillo azul | RNF-06 | Pendiente | |
| MAN-158 | Administrador | Móvil: Configuración → cargos y permisos; tocar en una celda, fuera de la casilla | La casilla cambia; las casillas de avisos y catálogos son de 24 px y se marcan tocando el texto | RNF-06, RNF-02 | Pendiente | |
| MAN-159 | Administrador | Abrir la aplicación en un equipo sin la letra Nunito Sans instalada | Los textos salen en Nunito Sans (títulos muy gruesos); la letra se descarga de `fuentes/`, no de fuera | RNF-06 | Pendiente | |
| MAN-160 | Administrador | Escritorio: mirar el menú lateral, el botón de tres rayas y la × de una ventana; móvil: las pestañas de abajo y las flechas del calendario | Cada enlace del menú lleva su icono en una insignia redonda (la activa, rosada); los iconos son dibujos, no letras, iguales en todos los navegadores | RNF-06 | Pendiente | |
| MAN-161 | Administrador | Inicio: tarjetas de próximas actividades, en claro y en oscuro | Cada tarjeta tiene una franja de color distinta a la izquierda (amarillo, azul, verde, granate) y la etiqueta en mayúsculas | RNF-06 | Pendiente | |
| MAN-163 | Administrador | Educandos y la asistencia de un evento, en claro y en oscuro | Filas blancas con una franja del color de la sección a la izquierda y el nombre de la sección en una pastilla de su color, con el texto legible (oscuro en Manada) | RNF-06 | Pendiente | |
| MAN-164 | Administrador | Abrir «Nuevo usuario» y pulsar Cancelar | El título va en una banda roja con la pañoleta debajo y la × en un círculo; los cargos son pastillas que se marcan enteras; «Cancelar» es blanco con borde oscuro | RNF-06 | Pendiente | |
| MAN-165 | Tutor | Inicio: pendientes y calendario del trimestre | Cada ficha de pendiente es blanca con la franja de la sección; cada evento del trimestre sale con el día en grande y la franja del color de su tipo | RNF-06 | Pendiente | |
| MAN-166 | Administrador | Móvil: agenda e inicio | Bajo la barra roja se ve la pañoleta; «Mes / Próximos» es una pastilla con la opción elegida en blanco; las tarjetas del inicio tienen franjas amarilla, azul, verde y granate | RNF-06, RNF-02 | Pendiente | |
| MAN-167 | Administrador | Móvil: abrir un evento de la agenda y volver con Atrás; cambiar de pestaña | El evento entra desde la derecha, al volver la agenda entra desde la izquierda y la pestaña aparece con un fundido; se puede tocar sin esperar | RNF-06, RNF-02 | Pendiente | |
| MAN-168 | Administrador | Escritorio: abrir el dashboard y una ventana; abrir el menú del usuario | Las tarjetas suben una tras otra, la gráfica se abre girando, la ventana y el menú aparecen con un fundido | RNF-06 | Pendiente | |
| MAN-169 | Administrador | Con la red lenta (herramientas del navegador), abrir el dashboard y el inicio del móvil | Mientras cargan se ve la silueta gris de las tarjetas con un brillo, no el texto «Cargando…» | RNF-06 | Pendiente | |
| MAN-170 | Administrador | Activar «reducir movimiento» en el sistema y repetir MAN-167 a MAN-169 | Nada se mueve: todo sale directamente en su sitio y los esqueletos se quedan quietos | RNF-06 | Pendiente | |
| MAN-171 | Administrador | Nuevo evento: quitar «Todas las secciones» y marcar Manada y Tropa | Cada sección marcada se resalta con su color (amarillo y azul), no con el granate | RNF-06 | Pendiente | |
| MAN-172 | Administrador | Educandos y asistencia de un evento, en claro y en oscuro | Cada fila tiene un fondo suave de su sección, la franja a la izquierda y la pastilla; el texto se lee | RNF-06 | Pendiente | |
| MAN-173 | Administrador | Usuarios: pasar el ratón por «Datos» y por «Cancelar» de una ventana | Tienen la misma altura que «Editar»; con el ratón encima el fondo y el texto se intercambian | RNF-06 | Pendiente | |
| MAN-174 | Administrador | Abrir un formulario largo (nuevo evento) en el escritorio | La barra de desplazamiento es fina y gris; la banda roja y la pañoleta llegan hasta el borde derecho | RNF-06 | Pendiente | |
| MAN-175 | Tutor | Recorrer el dashboard y el calendario en el escritorio y en el móvil | Solo el calendario tiene selector de formato y botón «Exportar» (E-96) | RF-07 | Pendiente | |
| MAN-176 | Administrador | En Configuración → «Cargos y permisos», dar `informes.exportar` al tutor y volver a entrar como tutor | Aparecen los controles de exportar; al quitarlo desaparecen | RF-07, RF-01 | Pendiente | |
| MAN-177 | Tutor con pendientes | Dashboard en el escritorio, en claro y en oscuro, y a menos de 760 px | Una fila por evento con el día, el plazo (en rojo si cierra en menos de dos días) y un botón por educando con el color de su sección; pulsarlo abre la asistencia del evento | RNF-06 | Pendiente | |
| MAN-178 | Administrador | Configuración → «Cargos y permisos»: desactivar la comisión Tesorería y guardar; entrar como un monitor con «Cuotas» | No ve las facturas de los demás ni el bloque de tesorería; la cabecera dice «Monitor · Cuotas». Al activarla vuelve todo | RF-01, RF-05 | Pendiente | |
| MAN-179 | Administrador | Editar un usuario y marcar «Tutor»; luego «Monitor» y un cargo de Secretaría | Con «Tutor» se desactivan los cargos de todas las comisiones; con «Monitor» se guarda y no cambia lo que ve | RF-01 | Pendiente | |
| MAN-180 | Administrador | «Cargos y permisos» en el móvil: ordenar las comisiones con las flechas, mostrar la columna de un cargo y guardar | Las filas no se salen de la pantalla, la tabla se desplaza en horizontal y el orden se guarda | RNF-06 | Pendiente | |
| MAN-181 | Administrador | Configuración → «Menú de navegación»: poner Usuarios en Secretaría y guardar; entrar como un monitor y como un tutor | El administrador ve el bloque «Secretaría» con Usuarios; el monitor sin permiso de usuarios no ve ese bloque; el tutor no ve ningún título | RF-01, RF-07 | Pendiente | |
| MAN-182 | Monitor | En el móvil, abrir «Más» | Las entradas sin comisión salen primero y después un bloque por comisión con su nombre | RNF-06 | Pendiente | |
| MAN-183 | Administrador del servidor | En una instalación anterior a E-55, seguir `docs/DEPENDENCIAS.md` §4.1 (guardar el `config.php` antiguo, actualizar, `migrar-configuracion.php`, dejar `config.php` de fábrica) | El nombre, los colores, el logo y los plazos siguen igual; `git status` limpio | RNF-04, RNF-05 | Pendiente | |
| MAN-184 | Monitor y tutor | En el móvil, abrir Inicio, en claro y en oscuro | Cada área sale en su panel, separada de las demás; el saludo, centrado; no falta ningún dato y las filas y tarjetas se abren al pulsarlas | RNF-02, RNF-06 | Pendiente | |
| MAN-185 | Cualquiera | Con el túnel conectado, entrar desde el móvil con datos, sin la wifi de casa | Se entra por HTTPS, la cookie lleva `Secure`, la aplicación se instala y el registro de accesos muestra la IP del móvil | RNF-03 | Pendiente | |
| MAN-186 | Administrador del servidor | Pasar las copias a un disco externo cifrado con `docker/copiar-a-disco.sh` y restaurar una desde el disco | Están las copias de Ingeriar y la del Drive, y la restaurada funciona | RNF-04 | Pendiente | |
| MAN-187 | Monitor, administrador y tutor | En el móvil, Educandos: crear un educando, abrir su ficha, editarlo y darlo de baja; en el formulario, pulsar Atrás | El nuevo sale en la lista; el nombre cambia también en el título; la baja pasa al desplegable; Atrás solo cierra el formulario; el tutor no ve los botones | RNF-02, RNF-06 | Pendiente | |
| MAN-188 | Sin cuenta | En el móvil, abrir la pantalla de acceso con el álbum abierto y con el álbum cerrado | Abierto: botón «Ver el álbum de fotos» debajo de «Entrar», que lleva al álbum; cerrado: no sale | RNF-02, RNF-06 | Pendiente | |
| MAN-189 | Tutor y monitor | En un Android y en un iPhone, «Hacer foto» en una ficha, una circular, una autorización de ausencia y una factura | Se abre la cámara trasera, la foto se envía derecha y se ve al abrirla; en la galería no sale el botón | RNF-02, RNF-06 | Pendiente | |
| MAN-190 | Administrador, monitor, comité y tutor | Configuración → Reuniones: activarlo; entrar con cada cargo en el ordenador y en el móvil; apagarlo | Activado: bloque «Reuniones» con Reunión, Puntos y Actas (en el móvil, en «Más»), menos para el tutor; apagado: desaparece | RF-01, RF-07, RNF-05 | Pendiente | |
| MAN-191 | Monitor y comité | En el móvil y en el ordenador, con Reuniones activado: apuntar puntos sin reunión, crear la reunión, editarla, abrirla desde la agenda y anularla; un punto pedagógico visto como comité | Los puntos entran al crearla y vuelven a la espera al anularla; el comité no ve el pedagógico ni nada que lo indique | RF-07, RNF-03, RNF-06 | Pendiente | |
| MAN-192 | Monitor y comité | En el móvil, responder a un punto, cambiar la respuesta y quitarla; pulsar «Sí» y «No» en «¿Irás?» y volver a pulsar lo elegido | La respuesta sale con el nombre a los demás; el aviso cambia y, al pulsarlo otra vez, se quita | RF-07, RNF-06 | Pendiente | |
| MAN-193 | Dos monitores y alguien del comité, con sus móviles | Empezar una reunión, elegir papeles, relevar al encargado, tachar y mover puntos, escribir el acta entre dos a la vez y terminar | Todas las pantallas se ponen al día solas en unos segundos; si dos cambian el mismo texto salen los dos; el relevado recibe el aviso | RF-07, RNF-06, RNF-07 | Pendiente | |
| MAN-194 | Dos personas que toman el acta y alguien del comité, con sus móviles y por internet | Escribir a la vez en el mismo cuadro, poner un móvil en modo avión, seguir escribiendo y volver; terminar la reunión | Todos ven lo mismo al momento, con el cursor de los demás, y no falta ni se repite nada | Pendiente |  |
| MAN-195 | Monitor, comité y tutor | Crear una reunión desde el calendario y desde la agenda del móvil; mirar los calendarios de los tres | Sale con el día y la hora habituales; la ven monitor y comité, y el tutor no | Pendiente |  |
| MAN-196 | Monitor, con el ordenador y el móvil | Pasar por reuniones pasadas y futuras con las flechas y con el dedo; cambiar de mes en el calendario y en la agenda | Se desliza y nada cambia de sitio | Pendiente |  |
| MAN-197 | Encargado, comité y otro monitor, con el ordenador y el móvil | Crear en la reunión una tarea para una persona y otra para un cargo; marcar una como hecha en el inicio; revisarlas en la reunión siguiente | Salen en el inicio de quien las tiene y, en la siguiente, en «Tareas por revisar»; la nota y el resultado se quedan en ella | Pendiente |  |
| MAN-198 | Quien revisa las actas, monitor y comité, con el ordenador y el móvil | Terminar una reunión con un punto normal y otro pedagógico; corregir el acta y archivarla; abrir el PDF con cada cuenta; corregirla y archivarla otra vez | El comité no ve el punto pedagógico ni que exista otra versión; las dos versiones quedan en Actas | Pendiente |  |
| MAN-199 | Monitor y comité, con el ordenador y el móvil | Abrir una reunión con muchos puntos; ir a uno desde el índice; escribir en uno mientras otra persona añade otro | Se ven todos seguidos; lo que se escribe no se pierde ni se mueve | Pendiente |  |
| MAN-200 | Administrador | Borrar una reunión de prueba desde Reunión y otra desde Actas | Pide confirmación y desaparece de Reunión, Puntos y Actas | Pendiente |  |
| MAN-201 | Monitor y comité | Mirar una reunión con puntos de los dos tipos; añadir una tarea para un cargo de tesorería | El monitor distingue los pedagógicos por el color; el comité no ve la leyenda; la tarea le sale a quien tiene el cargo | Pendiente |  |
| MAN-202 | Monitor | En una reunión empezada, escribir varias líneas en un acta y usar los iconos de un punto, en ordenador y móvil | El cuadro crece con el texto; cada icono hace lo que dice la leyenda | Pendiente |  |
| MAN-203 | Monitor | Abrir una reunión convocada y otra en curso, en ordenador y móvil; pulsar varios puntos del índice | Cada lista de nombres se lee por separado; el punto elegido se distingue por el fondo | Pendiente |  |
| MAN-204 | Administrador y monitor | El administrador añade y ordena un apartado en Configuración; el monitor quita uno de una reunión y lo repone | El nuevo sale en todas; el quitado, solo falta en esa, y sus puntos vuelven a él al reponerlo | Pendiente |  |
| MAN-205 | Monitor | Pulsar en el índice puntos de apartados distintos, también el último, en ordenador y móvil | Queda señalado el pulsado hasta que se mueve la pantalla | Pendiente |  |
| MAN-206 | Encargado, quien toma el acta y comité | Mirar los botones de una reunión en curso, en ordenador y móvil | El encargado ve Asistencia, Terminar reunión y Añadir punto; los demás, solo Añadir punto | Pendiente |  |
| MAN-207 | Administrador y tutor | Recorrer los grupos de Configuración, dejar un cambio sin guardar y pasar a otro, en ordenador y móvil | El cambio sigue y el índice lo señala; en el móvil, Atrás vuelve a la lista; el tutor no ve índice | Pendiente |  |
| MAN-208 | Administrador | Con las reuniones activadas, Configuración → Álbum y privacidad → revisar la política | Sale el apartado de las reuniones, con el plazo del grupo y lo que pasa con las actas | Pendiente |  |
| MAN-209 | Monitor y comité | Archivar un acta con un punto pedagógico y abrir los dos PDF | Títulos en azul y el pedagógico en morado; en el del comité no hay nada morado | Pendiente |  |
| MAN-210 | Monitor y comité | En Puntos y en Actas, abrir el PDF en el móvil y volver a la aplicación | Se abre directamente y se puede volver; el comité no ve nada pedagógico | Pendiente |  |
| MAN-211 | Encargado y quien toma el acta | En una reunión en curso, poner el móvil en modo avión, escribir en el acta, cerrar la aplicación, abrirla y quitar el modo avión | Lo escrito sigue ahí, llega entero y una sola vez, y desaparece el aviso de texto sin enviar | Pendiente |  |
| MAN-212 | Monitor y comité | Con las notificaciones activadas, convocar una reunión, dar una tarea y archivar un acta | Llega cada aviso y al pulsarlo se abre la aplicación; el comité no recibe nada de una tarea pedagógica | Pendiente |  |
| MAN-213 | Monitor | Con texto del acta sin enviar, salir de la sesión en modo avión | Avisa antes de salir de que ese texto se borra | Pendiente |  |
| MAN-214 | Monitor | En el móvil, añadir a un punto una foto hecha en el momento, un PDF y un enlace, y abrirlos | Los tres se abren; la foto se ve bien | Pendiente |  |
| MAN-215 | Encargado, monitor y comité | Lanzar una encuesta con nombres y otra anónima, votar desde varios móviles y archivar el acta | Cada uno vota una vez; la anónima no enseña nada hasta cerrarla; los resultados salen en el acta | Pendiente |  |
| MAN-216 | Monitor | En el móvil, con datos móviles, ir y volver entre pestañas y pasar entre reuniones y meses | Lo ya visto sale al momento, sin parpadeo; un cambio hecho desde otro dispositivo aparece solo | Pendiente |  |
| MAN-217 | Monitor | En el ordenador, minimizar el menú, recargar, ampliarlo y arrastrar su borde | Quedan solo los iconos y se recuerda; no baja de su tamaño base | Pendiente |  |
| MAN-218 | Encargado | Revisar una tarea, ponerle otra que la siga y abrir su historial y su acta desde el inicio | Se ve la cadena entera y se abre el PDF de la reunión de origen | Pendiente |  |
| MAN-219 | Monitor, comité y tutor | Mirar la barra inferior del móvil | Monitor y comité tienen Reunión, y la galería en «Más»; el tutor sigue con Galería | Pendiente |  |
| MAN-220 | Encargado y monitor | Responder a una tarea por revisar antes de la reunión y, en ella, escribir su acta, lanzar una encuesta y ponerle una tarea nueva | Todo sale en su punto y en el PDF del acta | Pendiente |  |
| MAN-221 | Encargado | Marcar una tarea como hecha desde el inicio y abrir la reunión; en otra, elegir «Sigue pendiente» y cambiar el día | La hecha sale plegada al final; la otra sale en la reunión de ese día | Pendiente |  |
| MAN-222 | Cualquiera | Elegir «Oscuro» en el móvil, cerrar la aplicación y volver a abrirla; después, «Como el dispositivo» y cambiar el del móvil | Se abre en oscuro sin destello blanco y después sigue al móvil | Pendiente |  |
| MAN-223 | Cualquiera | En el móvil, escribir la contraseña de acceso y pulsar el ojo dos veces | Se ve y se vuelve a ocultar, sin que se cierre el teclado ni se borre nada | Pendiente |  |
| MAN-224 | Monitor | En Educandos, «Alta con ficha» con una ficha de la FEV rellenada en el ordenador; revisar y crear el alta | Los datos salen rellenos junto a la ficha; se crean el educando y las dos cuentas, y cada una entra con su contraseña provisional | Pendiente |  |
| MAN-225 | Monitor | Repetirlo con la ficha de un hermano | Avisa de que las dos cuentas existen y solo las vincula | Pendiente |  |
| MAN-226 | Monitor | Repetirlo con una ficha escaneada o una foto y cerrar la ventana a medias | Se ve la ficha con el formulario vacío y, al cerrar, pide confirmación | Pendiente |  |
| MAN-227 | Monitor | En un Android y un iPhone, Educandos → «Alta con ficha» con un PDF rellenado; abrir la ficha y tocarla | Los datos salen rellenos y la ficha se ve y se amplía | Pendiente |  |
| MAN-228 | Monitor | En el móvil, «Hacer foto» de una ficha en papel; pulsar Atrás, decir que no y después que sí | Sale la foto para copiar los datos; con «no» sigue el alta y con «sí» vuelve a la lista | Superada | 2026-12-28 |
| MAN-229 | Administrador | Dar de baja a un educando ficticio, editarlo y pulsar «Borrar definitivamente»; escribir mal el nombre y después bien | El botón solo se activa con el nombre correcto; desaparece de la tabla. Un monitor no ve el botón | Pendiente |  |
| MAN-230 | Monitor | En un móvil, Agenda → evento terminado → Asistencia → «Corregir asistencia»: marcar «Sí» y hacer una foto de la circular | Cambia la respuesta y la circular queda «Por revisar» | Superada | 2026-12-28 |
| MAN-231 | Monitor y administrador | Mirar el bloque «Aplicación» del menú y entrar en Usuarios | El monitor solo ve familias y comité, sin botones de editar; el administrador, a todos y el registro | Pendiente |  |
| MAN-232 | Monitor | En la asistencia de un evento con entregas, descargar la documentación con contraseña y abrirla en Windows con 7-Zip | Pide la contraseña; hay una carpeta por educando y «Falta por entregar.txt» | Superada | 2026-12-28 |
| MAN-233 | Monitor | En el móvil, «Más» → Documentación → sección → educando: ver una ficha, descargarla y volver con Atrás | Cada carpeta es una pantalla y Atrás sube un nivel | Superada | 2026-12-28 |
| MAN-234 | Administrador | En Configuración → Menú de navegación, mover una entrada, un bloque y guardar; mirar el menú y el «Más» del móvil | Los dos salen con el orden elegido | Superada | 2026-12-28 |
| MAN-235 | Administrador | En Configuración → Documentos y listas, en un portátil: ver las tablas enteras, subir una plantilla y añadir un tipo de evento | No se corta nada y se guarda | Superada | 2026-12-28 |
| MAN-236 | Familia | Con un documento por corregir y un evento del mes que viene sin responder, mirar Inicio en el ordenador y en el móvil, y pulsar cada pendiente | Salen los dos y cada uno abre lo suyo | Superada | 2026-12-28 |
| MAN-237 | Administrador | En el móvil, abrir «Más» → Registro de accesos | Sale con nombres y sin «+ Nuevo» | Superada | 2026-12-28 |
| MAN-238 | Monitor | Editar un evento de prueba con respuestas y pulsar Borrar | El aviso dice cuántas respuestas y circulares se pierden | Superada | 2026-12-28 |
| MAN-239 | Sin cuenta | Escribir mal 10 veces la contraseña de una cuenta de prueba y probar la buena; después, entrar con otra cuenta | Avisa de cuántos minutos hay que esperar; la otra cuenta entra | Superada | 2026-12-28 |
| MAN-240 | Administrador | Exportar Educandos y Registro de accesos en CSV y abrirlos en una hoja de cálculo | El archivo lleva nombre y fecha; en el registro, el correo va en su columna | Superada | 2026-12-28 |
| MAN-241 | Monitor | Terminar una reunión de prueba y abrir Actas | Sale la reunión en «Actas que aún se están revisando» | Superada | 2026-12-28 |
| MAN-242 | Administrador | Crear un usuario con el correo de otro; corregirlo y guardar | Dice «Ya hay otro usuario con ese correo» debajo del campo, no se borra lo escrito y después se guarda | Pendiente |  |
| MAN-243 | Tutor | En el móvil, Calendario → Mes: exportar el trimestre en `.ics` y abrirlo; imprimir el mes | El teléfono ofrece añadir los eventos a su calendario; se imprime o se guarda en PDF solo el calendario | Pendiente |  |
| MAN-244 | Monitor | Filtrar Educandos y exportar en CSV | Salen solo los filtrados | Pendiente |  |
| MAN-245 | Administrador | Abrir Inventario y Facturas en el ordenador y en el móvil | Exportar está con el título; debajo, las pestañas y «Nueva factura» | Pendiente |  |
| MAN-246 | Monitor | En el móvil, abrir una reunión por venir → «Añadir a mi calendario» y abrir el archivo | El teléfono ofrece añadirla, con su hora y su lugar | Pendiente |  |
| MAN-247 | Monitor y tutor | Exportar en `.ics` un mes con reuniones; el monitor, también en PDF | Salen solo en el `.ics` del monitor | Pendiente |  |
| MAN-248 | Administrador | Inventario: cambiar entre las dos pestañas y entre tabla y plano, en el ordenador y en el móvil | Los cuatro botones van en una fila (en el móvil, en dos) y las pestañas no se mueven | Pendiente |  |
| MAN-249 | Monitor | Documentación: abrir una carpeta con «por revisar», marcar una ficha correcta (con sus permisos) y pedir corrección de una circular | Cambia el estado, baja el número de la carpeta y la familia ve la corrección | Pendiente |  |
| MAN-250 | Monitor | Documentación → «Dados de baja»: abrir a uno y descargar su carpeta | Se ven sus fichas y sus actividades por rondas, sin botones de revisar | Pendiente |  |
| MAN-251 | Monitor | Educandos → dados de baja → «Editar» → «Reactivar», en el ordenador y en el móvil | Pide confirmación y vuelve a los activos, en su sección y con sus fichas | Pendiente |  |
| MAN-252 | Monitor y tutor | Ver la documentación de un educando en Educandos y en Documentación, en el ordenador y en el móvil | Cada documento entregado tiene su miniatura y se abre al pulsarla; la ficha sanitaria, solo un icono | Pendiente |  |
| MAN-162 | Administrador | Configuración → apariencia: poner tres colores de pañoleta y guardar; abrir una ventana | La cabecera y la parte de arriba de la ventana muestran franjas rectas de los tres colores, sin blanco entre ellas | RNF-06 | Pendiente | |
