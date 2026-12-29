# Registro de cambios

Este archivo lo rellena Claude Code al terminar cada encargo. El chat del documento lo lee para actualizar la memoria.
Añadir las entradas nuevas arriba. Formato:

```
## AAAA-MM-DD · E-XX · título corto
- Rama / commit:
- Qué se ha hecho (2-4 líneas):
- Archivos creados o modificados:
- Decisiones técnicas y motivo:
- Requisitos que cubre (RF/RNF):
- Cómo probarlo (pasos):
- Impacto en la memoria (apartados que habría que revisar):
- Pendiente o problemas:
```

## 2026-12-29 · E-101 · Vistas previas de las fichas
- Rama / commit: `feat/E-101-vistas-previas`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: cada documento entregado lleva su miniatura en Educandos y en Documentación.
- Archivos creados o modificados: `dominio/VistaPrevia.php` (nuevo), `documentos.php` (`ver` con `vista=1`), `archivo.php`, `superapi.php`,
  `documentos.js`, `documentacion.js`, `tabla.js`, `movil/educandos.js`, `codigo.js`, `estilo.css`, idiomas, `sw.js`, `pruebas.php` y documentación.
- Decisiones técnicas y motivo:
  - La primera página del PDF la saca una clase común, que usan también las circulares. Ya no crea archivos temporales.
  - Las filas de las actividades salen de `crearListasActividades()` (`documentos.js`) en Documentación y en la ventana de Educandos, que
    antes las enseñaba en una rejilla de tarjetas.
  - El servidor niega la miniatura de la ficha sanitaria aunque se pida a mano. Se reconoce por su código (`sanitaria`).
  - Se cargan solo al acercarse a la pantalla, con los trabajadores de la galería.
- Requisitos que cubre (RF/RNF): RF-04, RNF-03, RNF-06.
- Cómo probarlo (pasos): DOC-15, CAR-08 y MAN-252.
- Impacto en la memoria (apartados que habría que revisar): documentación de los educandos.
- Pendiente o problemas: abrir a un educando deja en el registro una línea por miniatura. Está a prueba.

## 2026-12-29 · E-100 · Reactivar a un educando dado de baja
- Rama / commit: `feat/E-100-reactivar-educando`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: botón «Reactivar» en el formulario de los educandos dados de baja, y la fecha de baja ya no es un campo.
- Archivos creados o modificados: `superapi.php` (`reactivar_educando`, `crear` y `editar`), `formulario.js`, `estilo.css`, idiomas, `sw.js`,
  `pruebas.php` y documentación.
- Decisiones técnicas y motivo: `editar` no toca `fecha_baja` aunque se mande, para que solo haya una forma de dar y de quitar la baja.
- Requisitos que cubre (RF/RNF): RF-02, RNF-03, RNF-06.
- Cómo probarlo (pasos): EBJ-05, EBJ-06 y MAN-251.
- Impacto en la memoria (apartados que habría que revisar): educandos y conservación de datos.
- Pendiente o problemas: la baja es siempre con la fecha de hoy; no se puede poner una anterior.

## 2026-12-29 · E-99 · Revisar desde Documentación y carpeta de dados de baja
- Rama / commit: `feat/E-99-revisar-documentacion`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: en Documentación se marcan como correctos o a corregir las fichas, las circulares y las ausencias; las carpetas dicen
  cuántos documentos hay por revisar; hay una carpeta «Dados de baja», y las actividades se agrupan por rondas.
- Archivos creados o modificados: `documentacion.js`, `codigo.js`, `estilo.css`, `documentos.php` (`carpetas`), `archivo.php` (`zip_fichas`),
  `superapi.php` (`educando_documentos`), idiomas, `sw.js`, `pruebas.php` y documentación.
- Decisiones técnicas y motivo:
  - Los botones y el panel de permisos son los de `IngeriarDocumentos`, y la revisión usa las rutas que ya había: no hay permisos nuevos.
  - Los pendientes los cuenta el servidor en la misma petición de las carpetas, y solo para quien puede revisar.
  - La sección sigue calculándose con la edad de hoy: la carpeta de un educando cambia de sección con la ronda, con todo dentro.
- Requisitos que cubre (RF/RNF): RF-04, RNF-03, RNF-06.
- Cómo probarlo (pasos): CAR-05 a CAR-07, MAN-249 y MAN-250.
- Impacto en la memoria (apartados que habría que revisar): documentación de los educandos.
- Pendiente o problemas: ninguno.

## 2026-12-29 · E-98 · Botones del inventario en una fila
- Rama / commit: `feat/E-98-botones-inventario`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: «Tabla» y «Plano» y las pestañas del inventario comparten fila, cada grupo a un lado.
- Archivos creados o modificados: `inventario.js` (`crearSelectorVista()`), `estilo.css`, `sw.js`, versiones en los `.html` y documentación.
- Decisiones técnicas y motivo: las pestañas van siempre a la derecha, aunque en las listas no haya vistas, para que no cambien de sitio.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): MAN-248.
- Impacto en la memoria (apartados que habría que revisar): capturas del inventario.
- Pendiente o problemas: ninguno.

## 2026-12-29 · E-97 · Las reuniones, en el calendario de cada uno
- Rama / commit: `feat/E-97-reuniones-ics`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: el `.ics` del calendario lleva las reuniones para quien las ve, y cada reunión por venir tiene «Añadir a mi calendario».
- Archivos creados o modificados: `calendario.js`, `reuniones.js`, `datos/reuniones.js`, `codigo.js`, `index.html`, `sw.js`, idiomas y
  documentación.
- Decisiones técnicas y motivo:
  - La reunión va sin hora de fin (`DTEND`), porque la aplicación no la sabe, y sin descripción: solo fecha, hora y lugar.
  - El identificador (`UID`) es fijo, así que el calendario puede reconocer la misma reunión si se vuelve a añadir.
- Requisitos que cubre (RF/RNF): RF-07, RNF-06.
- Cómo probarlo (pasos): MAN-246 y MAN-247.
- Impacto en la memoria (apartados que habría que revisar): calendario, reuniones y exportación.
- Pendiente o problemas: el `.ics` de un monitor lleva las reuniones: a las familias hay que pasarles el PDF, o que exporten el suyo.

## 2026-12-29 · E-96 · Exportar el calendario y los educandos
- Rama / commit: `feat/E-96-exportar-calendario-educandos`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: el calendario lo exporta cualquiera, también desde la Agenda del móvil; los monitores exportan los educandos; en
  Inventario y Facturas, exportar está a la altura del título y lo demás debajo.
- Archivos creados o modificados: `exportacion.js`, `calendario.js`, `tabla.js`, `inventario.js`, `facturas.js`, `codigo.js`,
  `movil/agenda.js`, `estilo.css`, `index.html`, `sw.js` y documentación.
- Decisiones técnicas y motivo:
  - La Agenda del móvil usa los controles y la exportación del calendario de escritorio, con los eventos que ya tiene cargados.
  - Sin permiso nuevo ni cambios en el servidor: el informe se crea en el navegador con lo que cada uno ya ve.
  - En «Listas de material» no sale exportar: sacaría el inventario. Cada lista tiene su botón de imprimir.
- Requisitos que cubre (RF/RNF): RF-07, RF-01, RNF-06.
- Cómo probarlo (pasos): MAN-175 (cambiada) y MAN-243 a MAN-245.
- Impacto en la memoria (apartados que habría que revisar): exportación, permisos por cargo y capturas de Inventario, Facturas y Agenda.
- Pendiente o problemas: el archivo de educandos lleva DNI y fechas de nacimiento; quien lo descarga tiene que cuidarlo.

## 2026-12-29 · E-95 · Errores claros
- Rama / commit: `feat/E-95-errores-claros`, fusionada en `main` el 2026-12-29.
- Qué se ha hecho: los formularios dicen qué dato hay que corregir y los fallos de la aplicación salen como «Error del servidor» con un
  código. Antes, un correo o un teléfono repetidos daban un 500 vacío y un mensaje del navegador que no se entendía.
- Archivos creados o modificados: `api/comun.php`, `api/superapi.php`, `api/archivo.php`, `utilidades.js`, `formulario.js`, `facturas.js`,
  `datos/documentos.js`, `estilo.css`, `sw.js`, páginas HTML (versiones), idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Se traduce el rechazo de MySQL (1062, 1406, 1292…) en lugar de consultar antes si el dato existe: dos altas a la vez también se detectan.
  - `set_exception_handler` en `comun.php` recoge lo no previsto en todas las API. El detalle va solo al registro del servidor.
  - El botón Guardar se desactiva mientras se envía: con dos pulsaciones, la segunda diría que el correo está repetido.
- Requisitos que cubre (RF/RNF): RF-01, RNF-03, RNF-06.
- Cómo probarlo (pasos): ERR-01 a ERR-03; MAN-242.
- Impacto en la memoria (apartados que habría que revisar): control de errores y gestión de usuarios.
- Pendiente o problemas: las demás pantallas siguen enseñando los errores con `alert()`.

## 2026-12-28 · E-94 · Arreglos en el acceso, las exportaciones y las actas
- Rama / commit: `feat/E-94-arreglos-acceso-exportacion`, fusionada en `main` el 2026-12-28.
- Qué se ha hecho: límite de intentos al entrar, exportaciones más claras y seguras, y arreglos pequeños en Inicio, reuniones y álbum.
- Archivos creados o modificados: `auth/intentos.php`, `api/login.php`, `api/album.php`, `api/superapi.php`, `ContrasenaUsuario.php`,
  `ServicioReuniones.php`, `schema.sql`, `modelo.json`, `migraciones/2026-12-intentos-acceso.sql`, `exportacion.js`, `tabla.js`,
  `dashboard.js`, `idioma.js`, `reuniones.js`, `actas-reunion.js`, `movil/inicio.js`, `login.html`, `album.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Los fallos se cuentan por cuenta e IP a la vez: solo por cuenta, cualquiera podría dejar fuera a otra persona; solo por IP, se
    bloquearía una familia entera.
  - Se guarda un resumen SHA-256 de la cuenta, no lo escrito. Se cuenta por el id si existe: MySQL iguala mayúsculas y tildes.
  - Una cuenta que no existe se bloquea igual, para no revelar qué correos hay. Una contraseña nueva quita el bloqueo.
  - En el CSV, lo que parece una fórmula lleva un apóstrofo delante; los números y los teléfonos no cambian.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): AUT-09, AUT-10 y ACT-01; MAN-239 a MAN-241.
- Impacto en la memoria (apartados que habría que revisar): seguridad del acceso, modelo de datos (tabla `login_intentos`), exportación.
- Pendiente o problemas: el texto de la política de privacidad menciona ahora los intentos fallidos; la versión publicada no cambia hasta
  que el usuario publique otra.

## 2026-12-28 · E-93 · Arreglos tras revisar la aplicación
- Rama / commit: `feat/E-93-arreglos`, fusionada en `main` el 2026-12-28.
- Qué se ha hecho: pendientes de la familia completos, botones que sobraban en el móvil, registro de accesos legible, borrado de los
  archivos de un evento y otros arreglos pequeños.
- Archivos creados o modificados: `Evento.php`, `Educando.php`, `auth/registro.php`, `api/superapi.php`, `dashboard.js`, `tabla.js`,
  `formulario.js`, `calendario.js`, `movil/inicio.js`, `movil/agenda.js`, `codigo.js`, `estilo.css`, `index.html`, `sw.js`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Los pendientes salen de los eventos con el plazo abierto: el propio plazo del tipo de evento ya limita cuántos hay.
  - El registro sigue guardando solo identificadores; los nombres se añaden al enseñarlo.
  - Los archivos del evento se borran después de confirmar el borrado en la base, como los de un educando. Las fotos se quedan (E-41).
  - `[hidden]` se oculta siempre desde `estilo.css`: una clase con otro `display` lo enseñaba.
- Requisitos que cubre (RF/RNF): RF-02, RF-03, RNF-03, RNF-06.
- Cómo probarlo (pasos): INI-01, INI-02, EVB-01 y REG-01; MAN-236 a MAN-238.
- Impacto en la memoria (apartados que habría que revisar): inicio de las familias, conservación de datos, registro de accesos y las
  capturas donde ponga «Dashboard» o «Agenda».
- Pendiente o problemas: los archivos de eventos borrados antes de este cambio siguen en `storage/documentos` hasta que se borre su ronda.

## 2026-12-28 · E-92 · Configuración al día
- Rama / commit: `feat/E-92-configuracion-al-dia`, fusionada en `main` el 2026-12-28.
- Qué se ha hecho: fuera los ajustes que no hacían nada y arreglados los que fallaban.
- Archivos creados o modificados: `configuracion.js`, `utilidades.js`, `codigo.js`, `sw.js`, `index.html`, `estilo.css`,
  `data/config.php`, `api/superapi.php`, `api/archivo.php`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Las tablas de Configuración se adaptan al ancho de su zona (`@container`), no al de la ventana: el menú también ocupa.
  - La política ya publicada no cambia: el texto corregido sale en la próxima versión que se publique.
- Requisitos que cubre (RF/RNF): RF-07, RNF-05.
- Cómo probarlo (pasos): CFG-08 y CFG-09; MAN-235.
- Impacto en la memoria (apartados que habría que revisar): Configuración y cualquier mención a los datos del grupo o a «módulos».
- Pendiente o problemas: si un grupo había guardado esos datos, siguen en su `storage/configuracion/config.json`, sin uso.

## 2026-12-28 · E-91 · Ordenar el menú por bloques
- Rama / commit: `feat/E-91-orden-menu`, fusionada en `main` el 2026-12-28.
- Qué se ha hecho: el editor del menú de Configuración va por bloques, como el menú, y también ordena los bloques y Reuniones.
- Archivos creados o modificados: `configuracion.js`, `codigo.js`, `api/superapi.php`, `index.html`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Clave nueva `orden_grupos_menu` en la configuración. Si coincide con el orden de las comisiones se guarda vacía, para que el menú
    las siga si cambian. Una comisión nueva sale detrás de la que la precede.
  - El servidor manda `grupos_menu` ya ordenado: el menú y el «Más» del móvil no cambian.
- Requisitos que cubre (RF/RNF): RF-07.
- Cómo probarlo (pasos): CMN-05 y CMN-06; MAN-234.
- Impacto en la memoria (apartados que habría que revisar): Configuración.
- Pendiente o problemas: ninguno.

## 2026-12-28 · E-90 · Documentación, en la comisión Secretaría
- Rama / commit: `feat/E-90-documentacion-secretaria`, fusionada en `main` el 2026-12-28.
- Qué se ha hecho: la entrada «Documentación» del menú sale en el bloque de Secretaría.
- Archivos creados o modificados: `server/api/superapi.php` y pruebas.
- Decisiones técnicas y motivo: se cambia el reparto por defecto. Si un grupo ya ha guardado el suyo, se respeta y se mueve en
  Configuración.
- Requisitos que cubre (RF/RNF): RF-07.
- Cómo probarlo (pasos): CMN-01.
- Impacto en la memoria (apartados que habría que revisar): el menú por comisiones.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-89 · Sección Documentación
- Rama / commit: `feat/E-89-documentacion`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: la documentación de los educandos en carpetas (sección → educando), para verla y descargarla.
- Archivos creados o modificados: `nucleo/documentacion.js` (nuevo), `ZipDocumentacion.php`, `api/archivo.php` (`zip_fichas`),
  `api/documentos.php` (`carpetas`), `api/superapi.php`, `descarga-documentacion.js`, `datos/documentos.js`, `datos/asistencia.js`,
  `asistencia-evento.js`, `configuracion.js`, `iconos.js`, `codigo.js`, `index.html`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Las carpetas no existen en el disco: se calculan con la edad y las secciones activas, así nadie queda en una carpeta vieja.
  - La ventana y las comprobaciones del ZIP son las de E-88, compartidas.
  - Si el grupo ya había guardado el orden del menú, la entrada nueva sale al final; se mueve en Configuración.
- Requisitos que cubre (RF/RNF): RF-04, RNF-03.
- Cómo probarlo (pasos): CAR-01 a CAR-04; MAN-233.
- Impacto en la memoria (apartados que habría que revisar): RF-04 y la lista de vistas.
- Pendiente o problemas: las fichas de menor y de mayor de edad cuentan todas como obligatorias si están activas, igual que en Educandos.

## 2026-12-27 · E-88 · Documentación de un evento en un ZIP
- Rama / commit: `feat/E-88-zip-documentacion`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: el ZIP de circulares de un evento lleva también las fichas de inscripción y sanitarias, y la lista de lo que falta.
- Archivos creados o modificados: `server/dominio/ZipDocumentacion.php` y `nucleo/descarga-documentacion.js` (nuevos),
  `server/api/archivo.php`, `asistencia-evento.js`, `datos/asistencia.js`, `codigo.js`, `index.html`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - `tipo=zip` pasa de GET a POST: la contraseña no queda en la dirección ni en los registros de Apache. No se guarda.
  - AES-256 con `ZipArchive`. Si no se puede cifrar, no se entrega el ZIP. Los nombres de los archivos no van cifrados: es una
    limitación del formato.
  - El temporal se borra aunque se corte la descarga.
- Requisitos que cubre (RF/RNF): RF-04, RNF-03.
- Cómo probarlo (pasos): ZIP-01 a ZIP-07; MAN-232.
- Impacto en la memoria (apartados que habría que revisar): RF-04 y la vista de asistencia.
- Pendiente o problemas: el Explorador de Windows no abre ZIP con AES-256; hace falta 7-Zip. En el servidor se han puesto las 11
  plantillas en blanco de la FEV (ningún documento tenía).

## 2026-12-27 · E-87 · Más libertad para los monitores y bloque «Aplicación» en el menú
- Rama / commit: `feat/E-87-monitores`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: los monitores corrigen la asistencia y ven a las familias; Usuarios y el registro de accesos tienen su bloque en el menú.
- Archivos creados o modificados: `nucleo/corregir-asistencia.js` (nuevo), `asistencia-evento.js`, `tabla.js`, `configuracion.js`,
  `datos/asistencia.js`, `movil/agenda.js`, `codigo.js`, `index.html`, `estilo.css`, `server/api/superapi.php`, `server/api/archivo.php`,
  `server/dominio/Usuario.php`, migración `2026-12-permisos-monitores.sql`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Permiso propio (`asistencia.corregir`) en lugar de `asistencia.gestionar`: este escribe en la tabla sin reglas ni registro.
  - Al corregir a «no», la circular entregada no se borra: deja de verse y vuelve si se corrige de nuevo.
  - La lista de familias se pide con `familias=1`; sin él, el monitor sigue recibiendo solo a los posibles responsables.
- Requisitos que cubre (RF/RNF): RF-01, RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos): MON-01 a MON-05; MAN-230 y MAN-231.
- Impacto en la memoria (apartados que habría que revisar): tabla de permisos por cargo y menú.
- Pendiente o problemas: la cámara, sin probar en un móvil real.

## 2026-12-27 · E-86 · Borrado definitivo de un educando por el administrador
- Rama / commit: `feat/E-86-borrar-educandos`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: el administrador puede borrar para siempre a un educando dado de baja, sin esperar al plazo de conservación.
- Archivos creados o modificados: `nucleo/borrar-educando.js` (nuevo), `nucleo/formulario.js`, `codigo.js`, `index.html`, `estilo.css`,
  `server/api/superapi.php` (ruta `eliminar_educando`), `server/dominio/Educando.php`, migración `2026-12-borrar-educandos.sql`, idiomas
  y pruebas.
- Decisiones técnicas y motivo:
  - Usa `conservacion.gestionar`, que ya permitía borrar para siempre: no hay un permiso nuevo.
  - El borrado de los vencidos y este comparten código (`Educando::eliminar`): base en una transacción y después los archivos.
  - El servidor exige que esté de baja y que llegue su nombre, y vuelve a calcular qué cuentas se pueden borrar.
- Requisitos que cubre (RF/RNF): RF-02, RF-04, RNF-03.
- Cómo probarlo (pasos): ELE-01 a ELE-04; MAN-229.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (gestión de educandos) y 2.6 (RF-02 y RNF-03): el borrado ya no es solo
  el de los datos vencidos.
- Pendiente o problemas: lo borrado sigue en las copias de seguridad hasta que se renuevan. La política de privacidad no se ha cambiado:
  ya recoge el derecho de supresión.

## 2026-12-27 · E-85 · Alta con ficha en el móvil
- Rama / commit: `feat/E-85-alta-con-ficha-movil`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: el alta con ficha de E-84, también desde la pantalla Educandos del móvil y con la cámara.
- Archivos creados o modificados: `nucleo/alta-ficha.js`, `movil/educandos.js`, `movil/movil.js`, `codigo.js`, `index.html`, `estilo.css`,
  `server/api/documentos.php`, `server/dominio/AltaConFicha.php` (`paginas()`), idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Es la misma clase que en el escritorio: solo cambia cómo se enseña la ficha.
  - Muchos móviles no enseñan un PDF dentro de la página: con `vista=1`, `alta_leer` devuelve sus dos primeras páginas en imágenes, con
    `pdftoppm`. Van en la misma respuesta para no subir el archivo dos veces; si no se pueden hacer, el alta sigue.
  - Si una ventana pide confirmación y no se cierra, `movil.js` le devuelve su paso del historial: el siguiente Atrás vuelve a preguntar.
- Requisitos que cubre (RF/RNF): RF-01, RF-02, RF-04, RNF-02, RNF-06.
- Cómo probarlo (pasos): ALT-11; MAN-227 y MAN-228.
- Impacto en la memoria (apartados que habría que revisar): interfaz móvil.
- Pendiente o problemas: probado con un móvil emulado; falta en un Android y un iPhone. Cada foto es una sola página: para guardar las dos
  hay que subir un PDF.

## 2026-12-27 · E-84 · Alta de un educando con su ficha de inscripción
- Rama / commit: `feat/E-84-alta-con-ficha`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: botón «Alta con ficha» en Educandos. Lee la ficha, propone los datos para revisarlos junto a ella y crea de una vez el
  educando, las cuentas de sus tutores (o vincula las que ya existen), sus permisos y la ficha revisada.
- Archivos creados o modificados:
  - Nuevos: `server/dominio/AltaConFicha.php`, `server/data/plantillas/ficha_inscripcion.campos.json`, `public/nucleo/alta-ficha.js`.
  - Modificados: `server/api/documentos.php` (`alta_leer`, `alta_comprobar`, `alta_crear`; `guardarFicha()` común con `subir`),
    `server/dominio/CircularPdf.php`, `nucleo/tabla.js`, `nucleo/formulario.js` (`antesDeCerrar`), `codigo.js`, `index.html`, `estilo.css`,
    idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Se leen los campos del formulario PDF con la clase de E-28, sin librerías ni IA. Ahora también lee los que algunos visores guardan en
    flujos comprimidos (`/ObjStm`), con un límite de tamaño al descomprimir.
  - `alta_leer` no guarda nada: el navegador conserva el archivo y lo vuelve a enviar al confirmar. Así no quedan fichas abandonadas.
  - Todo va en una transacción; si falla, se borra también el archivo.
  - El servidor solo vincula una cuenta que coincida con la ficha en DNI, email o teléfono, y nunca acepta cargos del cliente.
  - El monitor no recibe el DNI, el email ni el teléfono de la cuenta encontrada: solo su nombre y en qué coincide.
- Requisitos que cubre (RF/RNF): RF-01, RF-02, RF-04, RNF-03.
- Cómo probarlo (pasos): ALT-01 a ALT-10; MAN-224 a MAN-226.
- Impacto en la memoria (apartados que habría que revisar): gestión de usuarios y educandos, gestión documental y permisos (excepciones a
  E-20 y E-32).
- Pendiente o problemas:
  - Solo en el escritorio; en el móvil, E-85.
  - Email, teléfono y DNI siguen siendo únicos: dos tutores que comparten email necesitan uno cada uno.
  - `PSH-07` falla en la base de pruebas usada, también en `main` sin este cambio.

## 2026-12-27 · E-83 · Ver la contraseña al escribirla
- Rama / commit: `feat/E-83-ver-contrasena`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: botón con un ojo para ver u ocultar lo escrito en los campos de contraseña.
- Archivos creados o modificados:
  - Nuevo: `public/nucleo/ver-contrasena.js`.
  - Modificados: `login.js`, `album.js`, `instalador.js`, `nucleo/cambio-contrasena.js`, `nucleo/formulario.js`, `nucleo/configuracion.js`,
    `nucleo/iconos.js`, `estilo.css`, las páginas e idiomas.
- Decisiones técnicas y motivo:
  - Una sola pieza para todos los campos, que envuelve el que ya había: los formularios se envían igual que antes.
  - Se oculta al enviar, para que no se quede a la vista.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): MAN-223.
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-82 · Tema claro u oscuro para cada persona
- Rama / commit: `feat/E-82-modo-oscuro-personal`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: apartado «Aspecto» en la cuenta de cada persona.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/tema.js` y la migración `2026-12-tema-usuarios.sql` (columna `usuarios_preferencias.tema`).
  - Modificados: `server/api/cuenta.php` (`guardar_tema`), `server/auth/permisos.php`, `schema.sql`, `modelo.json`, `nucleo/configuracion.js`,
    `index.html`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - `tema.js` se carga en `<head>` y empieza con el último tema usado en el navegador: si no, la página saldría blanca hasta recibir la cuenta.
  - Se guarda al elegirlo, sin botón: se ve el resultado al momento.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): TEM-01; MAN-222.
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz y modelo de datos.
- Pendiente o problemas: la pantalla de acceso y las páginas públicas siguen siempre en claro, como antes.

## 2026-12-27 · E-81 · Las tareas por revisar, como puntos completos
- Rama / commit: `feat/E-81-tareas-como-puntos`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: cada tarea tiene un punto propio en el que se revisa, con todo lo que tiene un punto.
- Archivos creados o modificados:
  - Nuevo: migración `2026-12-tareas-como-puntos.sql` (columna `reuniones_tareas.id_punto_revision`; los títulos de los puntos pasan a 500).
  - Modificados: `server/reuniones/`, `schema.sql`, `modelo.json`, `nucleo/reuniones.js`, `nucleo/tareas-reunion.js`, `nucleo/adjuntos-reunion.js`,
    `nucleo/datos/reuniones.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Es un punto de verdad y no una copia de sus funciones: el directo, las encuestas y los archivos sirven sin cambios.
  - `colocarPuntosDeTareas()` deja cada uno en la reunión que toca cada vez que cambian las tareas o las reuniones: no hay otro sitio que lo decida.
  - No se edita, se mueve ni se borra por su cuenta: sale de la tarea.
  - La columna está en la tarea y no en el punto, para que las dos tablas no dependan una de otra a la vez.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): PTA-01 a PTA-04; MAN-220 y MAN-221.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos e interfaz de reuniones.
- Pendiente o problemas: el modo oscuro es de todo el grupo; que cada persona elija el suyo sería otro encargo.

## 2026-12-27 · E-80 · Rastro de las tareas y pestaña Reunión
- Rama / commit: `feat/E-80-rastro-tareas`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: acta de origen e historial en las tareas, tareas nuevas desde una revisión y pestaña Reunión en el móvil.
- Archivos creados o modificados:
  - Nuevo: migración `2026-12-tareas-rastro.sql` (columna `reuniones_tareas.id_anterior`).
  - Modificados: `server/reuniones/`, `schema.sql`, `modelo.json`, `nucleo/tareas-reunion.js`, `nucleo/datos/reuniones.js`, `movil/movil.js`,
    `movil/reuniones.js`, `codigo.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - La tarea nueva es del mismo punto que la anterior: hereda si es pedagógica. Por eso, si se borra la reunión del punto, se borran las dos.
  - En el acta va junto a la tarea revisada de la que sale.
  - Reunión ocupa el sitio de Galería: con seis pestañas quedarían demasiado estrechas a 360 px.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): RAS-01 a RAS-03; MAN-218 y MAN-219.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos e interfaz de reuniones.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-79 · Pantallas al momento y menú minimizable
- Rama / commit: `feat/E-79-rapidez-y-menu`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: las pantallas ya vistas salen sin esperar, se precargan las más usadas, no hay parpadeo y el menú se puede minimizar.
- Archivos creados o modificados: `nucleo/utilidades.js` (`abrirPantalla`, `precargar`), `nucleo/datos/reuniones.js`, `nucleo/reuniones.js`,
  `movil/movil.js`, `movil/reuniones.js`, `codigo.js`, `estilo.css` e idiomas.
- Decisiones técnicas y motivo:
  - La espera era el viaje por la red: el servidor contesta en 3–13 ms (en local) y pintar cuesta menos de 10 ms.
  - Lo recordado está solo en la memoria de la página. Se olvida al guardar algo y siempre se vuelve a pedir al abrir la pantalla.
  - El parpadeo era el fundido de E-50: se aplicaba a la pantalla vieja antes de llegar la nueva. En el ordenador se quita.
  - Una reunión en curso no se precarga: cambia a cada momento. Con el ahorro de datos del móvil no se precarga nada al entrar.
  - Educandos, usuarios y facturas no se piden hasta que se abren, por ser datos personales.
  - En el móvil, la lista de puntos desplegada deja un espacio debajo del último.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): MAN-216 y MAN-217.
- Impacto en la memoria (apartados que habría que revisar): interfaz y rendimiento.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-78 · Votar al marcar y PDF directos
- Rama / commit: `feat/E-78-voto-directo-y-pdf`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: el voto se envía al marcar la opción, y los puntos y las actas abren directamente su PDF.
- Archivos creados o modificados: `nucleo/encuestas-reunion.js`, `nucleo/actas-reunion.js`, `nucleo/datos/reuniones.js`, `estilo.css`, idiomas,
  `ServicioReuniones.php`, `RepositorioReuniones.php` y pruebas.
- Decisiones técnicas y motivo:
  - Los votos se envían de uno en uno: si se cambia mientras se envía, después va el último.
  - En una encuesta con nombres, desmarcar todo retira el voto. En una anónima no se puede, porque no se sabe cuál era.
  - Se quita la hoja de E-77 de la pantalla. `hoja_puntos` y `hoja_acta` siguen en la API: las pruebas comprueban con ellas lo que dice cada PDF.
- Requisitos que cubre (RF/RNF): RF-04, RF-07, RNF-06.
- Cómo probarlo (pasos): ENC-02; MAN-210 y MAN-215.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones.
- Pendiente o problemas: ninguno.

## 2026-12-27 · Mantenimiento · `pki-framework` 1.6.5
- Rama / commit: `fix/actualizar-pki-framework`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: `spomky-labs/pki-framework`, de los avisos push, pasa de la 1.6.4 a la 1.6.5, que corrige un fallo de gravedad media
  (una cadena de certificados preparada para ello podía ocupar el servidor varios segundos).
- Archivos creados o modificados: `composer.lock`.
- Decisiones técnicas y motivo: se pone la versión que corrige el fallo y no la 1.7.0, que trae más cambios. La 1.6.5 necesita
  `symfony/polyfill-intl-normalizer`, que Composer instala con ella.
- Requisitos que cubre (RF/RNF): RNF-03.
- Cómo probarlo (pasos): `composer audit` no avisa de nada; PSH-01 a PSH-07.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-69 · Reuniones: encuestas y archivos adjuntos
- Rama / commit: `feat/E-69-encuestas-adjuntos`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: archivos, fotos y enlaces en los puntos, y encuestas durante la reunión, con nombres o anónimas. Todo sale en el acta.
- Archivos creados o modificados:
  - Nuevos: `nucleo/adjuntos-reunion.js`, `nucleo/encuestas-reunion.js`, migración `2026-12-reuniones-encuestas-adjuntos.sql`.
  - Modificados: `server/reuniones/`, `api/superapi.php`, `schema.sql`, `modelo.json`, `nucleo/reuniones.js`, `iconos.js`, `estilo.css`,
    `index.html`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - En una anónima, quién ha votado y cuántos votos lleva cada opción van en tablas sin relación entre sí. Por eso el voto no se cambia.
  - Su resultado no se ve hasta cerrarla: viéndolo cambiar se sabría qué ha votado cada uno.
  - El tipo del archivo se mira por su contenido, y su extensión tiene que ser la de ese tipo.
  - Los archivos se borran del disco después de confirmar en la base de datos, también al vencer una ronda.
- Requisitos que cubre (RF/RNF): RF-04, RF-07, RNF-03.
- Cómo probarlo (pasos): ADJ-01 a ADJ-05, ENC-01 a ENC-05; MAN-214 y MAN-215.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (cinco tablas), interfaz de reuniones y privacidad.
- Pendiente o problemas: la política de privacidad ha cambiado y hay que publicarla de nuevo.

## 2026-12-27 · E-71 · Reuniones: avisos y uso sin conexión
- Rama / commit: `feat/E-71-avisos-sin-conexion`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: cinco avisos nuevos (reunión nueva, reunión próxima, tarea nueva, tarea que vence y acta disponible), en la aplicación y
  como notificación. Sin conexión se puede leer la próxima reunión, y lo escrito en el acta se guarda en el dispositivo hasta que se envía.
- Archivos creados o modificados: `dominio/Avisos.php`, `reuniones/RepositorioReuniones.php`, `nucleo/datos/borradoresActa.js` (nuevo),
  `nucleo/datos/textoCompartido.js`, `nucleo/datos/reuniones.js`, `nucleo/reuniones.js`, `nucleo/pwa.js`, `sw.js`, `codigo.js`, `index.html`,
  `estilo.css`, idiomas y pruebas. Sin cambios en la base de datos.
- Decisiones técnicas y motivo:
  - Los avisos no dicen de qué trata la tarea ni el punto: se ven con la pantalla bloqueada.
  - Cada borrador lleva el texto del que partía. Así se une con lo que hayan escrito los demás, y no se repite lo que ya había llegado.
  - Van en otra base de IndexedDB que las respuestas de asistencia, para no tener que cambiar la versión de aquella.
  - En el dispositivo se guarda solo la reunión que toca, no todas las que se miren.
- Requisitos que cubre (RF/RNF): RF-07, RNF-02, RNF-03.
- Cómo probarlo (pasos): AVR-01 a AVR-03; MAN-211 a MAN-213.
- Impacto en la memoria (apartados que habría que revisar): uso sin conexión, avisos y privacidad (datos en el dispositivo).
- Pendiente o problemas: sin conexión no se pueden tachar ni mover puntos, ni crear tareas. La política de privacidad ha cambiado: hay
  que publicarla de nuevo. Falta probarlo en móviles de verdad.

## 2026-12-27 · E-77 · Puntos y actas: verlos en la aplicación y descargarlos en PDF
- Rama / commit: `feat/E-77-hoja-puntos-actas`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: los puntos y las actas se leen en una hoja con el aspecto del PDF, que se descarga desde ella. Puntos enseña también las
  reuniones sin empezar.
- Archivos creados o modificados: `server/reuniones/`, `schema.sql`, `modelo.json`, migración `2026-12-actas-contenido.sql`,
  `instalacion/ModeloDatos.php`, `public/instalador.js`, `nucleo/actas-reunion.js`, `nucleo/datos/reuniones.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - La pantalla y el PDF salen del mismo contenido (`ServicioReuniones::hoja`), así no pueden decir cosas distintas.
  - Al archivar se guarda ese contenido (JSON) con cada versión: sirve para las anteriores y cuando su ronda ya ha vencido. En las actas
    archivadas antes, la última se vuelve a componer; las demás solo están en PDF, y la ventana lo dice.
  - Las acciones `hoja_puntos`, `pdf_puntos` y `hoja_acta` sustituyen a `puntos_reunion`.
  - El instalador admite columnas `MEDIUMTEXT`: un acta larga no cabe en `TEXT`.
- Requisitos que cubre (RF/RNF): RF-04, RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): HOJ-01 a HOJ-03; MAN-210.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos e interfaz de reuniones.
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-68 · Reuniones: privacidad y conservación
- Rama / commit: `feat/E-68-privacidad-reuniones`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: al borrar una ronda vencida se borra también el contenido de sus reuniones, y se conservan las actas archivadas. La
  política de privacidad tiene un apartado de reuniones. En el PDF, los títulos de los puntos van en azul o, si son pedagógicos, en morado.
- Archivos creados o modificados: `server/reuniones/`, `api/superapi.php`, `dominio/PoliticaPrivacidad.php`, `schema.sql`, `modelo.json`,
  migración `2026-12-reuniones-vencidas.sql`, `nucleo/configuracion.js`, `reuniones.js`, `actas-reunion.js`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - `reuniones.contenido_borrado` marca las que solo tienen el acta: no salen en Puntos y su acta no se corrige, porque la versión nueva
    saldría vacía.
  - Sin acta archivada, o si falta alguno de sus PDF, la reunión no se toca: se perdería lo único que queda de ella.
  - El apartado de la política solo sale con las reuniones activadas.
  - Los colores del PDF son algo más oscuros que en la pantalla, para leerse en papel. Las actas ya archivadas no cambian.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-04, RNF-05.
- Cómo probarlo (pasos): ACT-07, CNS-01 a CNS-05, PRV-13, CPS-10; MAN-208 y MAN-209.
- Impacto en la memoria (apartados que habría que revisar): protección de datos y modelo de datos.
- Pendiente o problemas: plazo de las actas; el grupo tiene que revisar y publicar la política nueva.

## 2026-12-27 · E-76 · Índice en Configuración
- Rama / commit: `feat/E-76-indice-configuracion`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: Configuración tiene un índice con siete grupos y enseña las cajas de uno cada vez. En el móvil, primero la lista y
  después el grupo. Un punto señala los grupos con cambios sin guardar.
- Archivos creados o modificados: `public/nucleo/configuracion.js`, `movil/movil.js`, `codigo.js`, `estilo.css`, idiomas.
- Decisiones técnicas y motivo:
  - Los grupos que no se ven siguen en la página, escondidos: así no se pierde lo escrito y vale el aviso de salir sin guardar.
  - En el móvil un grupo es una capa del historial, como el visor de fotos. Ahora una ventana abierta encima no la cierra, y cambiar de
    pestaña ocupa su sitio.
  - «Apartados de las reuniones» aparece o se esconde al guardar el interruptor, sin volver a abrir Configuración.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-207.
- Impacto en la memoria (apartados que habría que revisar): interfaz de Configuración (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, sexta ronda (cierra el encargo)
- Rama / commit: `feat/E-75-ronda-6`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: «Añadir punto» y «Apartados» pasan a la tarjeta de la reunión, con los demás botones. Debajo de ella ya no hay ninguno.
- Archivos creados o modificados: `public/nucleo/reuniones.js`, `estilo.css`, idiomas.
- Decisiones técnicas y motivo: «Añadir punto» es siempre el último, haya los botones que haya. Hasta 1100 px de ancho los botones van
  en su propia línea, porque no caben junto a la elección del papel.
- Requisitos que cubre (RF/RNF): RNF-03.
- Cómo probarlo (pasos): MAN-206.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, quinta ronda (encargo abierto)
- Rama / commit: `feat/E-75-ronda-5`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: «Crear reunión» pasa a la línea del título. Los apartados que salen siempre se gestionan en Configuración, y desde
  cada reunión, los suyos: añadir propios y quitar o reponer los de siempre. Arreglado el índice, que señalaba otro punto distinto del
  pulsado. Títulos de apartado más grandes y lápiz azul.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/apartados-reunion.js`, `server/data/migraciones/2026-12-apartados-quitados.sql`.
  - Modificados: `server/reuniones/*Reuniones.php`, `superapi.php`, `schema.sql`, `modelo.json`, `public/nucleo/{reuniones,configuracion}.js`,
    `datos/reuniones.js`, `codigo.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Tabla `reuniones_apartados_quitados` (reunión, apartado). El punto conserva su apartado: mientras está quitado sale en «Sin
    apartado» y, al reponerlo, vuelve a su sitio.
  - Los de siempre piden `configuracion.gestionar`; los de una reunión, `reuniones.gestionar`, y solo antes de que empiece. En E-63 los
    de siempre los cambiaba cualquier monitor: lo cambia el usuario, porque afectan a todas las reuniones.
  - El índice deja de seguir la pantalla después de pulsar un punto, hasta que la persona la mueve.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-204 y MAN-205.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (tabla nueva), permisos e interfaz de reuniones (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, cuarta ronda (encargo abierto)
- Rama / commit: `feat/E-75-ronda-4`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: el botón de editar se pone azul al pasar el ratón y «Añadir tarea» va antes que «Mover a la próxima». En el índice,
  los dos tipos de punto llevan fondo y el que se está viendo se marca con el fondo más fuerte, sin recuadro. En la cabecera, cada
  lista de nombres va en su recuadro con el título en negrita, y elegir papel o asistencia ocupa lo mismo que un botón. En el móvil,
  el rótulo «Acta» ya no se parte cuando otra persona escribe.
- Archivos creados o modificados: `public/nucleo/reuniones.js`, `estilo.css`, idiomas.
- Decisiones técnicas y motivo: la leyenda sigue el mismo orden que los botones.
- Requisitos que cubre (RF/RNF): RNF-03.
- Cómo probarlo (pasos): MAN-202 y MAN-203.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, tercera ronda (encargo abierto)
- Rama / commit: `feat/E-75-ronda-3`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: los cuadros de acta, conclusión y respuesta ocupan una línea y crecen con lo escrito. Los botones de los puntos y
  de sus tareas son los de Documentación (`boton-icono`), con una leyenda encima de los puntos.
- Archivos creados o modificados: `public/nucleo/{reuniones,tareas-reunion,iconos}.js`, `estilo.css` e idiomas.
- Decisiones técnicas y motivo:
  - El tamaño lo ajusta el navegador (`field-sizing`); en los que no lo tienen se calculan las líneas.
  - La leyenda solo enseña los botones que le salen a cada persona. El nombre está también en `title` y `aria-label`.
  - «Añadir tarea» pasa a la cabecera del punto, con los demás. Un punto tratado lleva el botón relleno, como una ficha revisada.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-202.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, segunda ronda (encargo abierto)
- Rama / commit: `feat/E-75-ronda-2`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: en el índice y en cada punto, azul si es para todos y morado si es pedagógico, con una leyenda. En las tareas,
  «Para quién» enseña todos los cargos del grupo por comisiones y, aparte, las personas.
- Archivos creados o modificados: `server/reuniones/RepositorioReuniones.php`, `public/nucleo/{reuniones,tareas-reunion}.js`,
  `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - La leyenda solo sale a quien ve los pedagógicos: a los demás no se les dice que los hay. Los lectores de pantalla lo leen.
  - Salen también los cargos que no tiene nadie que participe, señalados con «sin nadie ahora»: la tarea se revisa igual en la reunión.
  - El servidor rechaza los cargos básicos. Las tareas que ya estaban a nombre de uno se conservan.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-201.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones (capturas).
- Pendiente o problemas: ninguno.

## 2026-12-27 · E-75 · Interfaz de Reuniones, primera ronda (encargo abierto)
- Rama / commit: `feat/E-75-interfaz-reuniones`, fusionada en `main` el 2026-12-27. Parte de la de E-67.
- Qué se ha hecho: la reunión enseña todos sus puntos seguidos, con un índice estrecho a la izquierda (título y quién lo ha puesto).
  La ficha de la reunión ocupa menos. El administrador puede borrar reuniones pasadas.
- Archivos creados o modificados:
  - Nuevos: `server/data/migraciones/2026-12-permiso-borrar-reuniones.sql`.
  - Modificados: `public/nucleo/{reuniones,tareas-reunion,actas-reunion}.js`, `datos/reuniones.js`, `public/movil/reuniones.js`,
    `estilo.css`, `server/reuniones/*.php`, `schema.sql`, `semillas/roles-permisos.sql`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - El ordenador y el móvil usan la misma pantalla. En el móvil el índice empieza plegado.
  - Al llegar un cambio solo se repintan los puntos que han cambiado, y la ficha en la que se escribe no se mueve de sitio en el
    documento: así no se pierde el foco. En directo se siguen los textos de todos los puntos a la vez.
  - Borrar tiene su propio permiso, `reuniones.borrar`, que de fábrica solo tiene el administrador. Queda en el registro de accesos.
  - Se borran los puntos que acabaron en esa reunión y las tareas creadas en ella. Si un punto pasó antes por otra, se queda allí.
  - Solo se borran las terminadas; una sin empezar se anula, y sus puntos vuelven a la espera.
- Requisitos que cubre (RF/RNF): RF-07, RNF-02, RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-199 y MAN-200.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones (capturas) y permisos.
- Pendiente o problemas: las copias de seguridad hechas antes de borrar una reunión la siguen teniendo.

## 2026-12-27 · E-67 · Reuniones: revisar, PDF y archivos de Puntos y Actas
- Rama / commit: `feat/E-67-reuniones-actas`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: al terminar una reunión, quien revisa las actas la corrige y la archiva. Entonces se crean dos PDF, el completo y el
  del comité. Puntos y Actas enseñan las reuniones por rondas, con buscador.
- Archivos creados o modificados:
  - Nuevos: `server/reuniones/ActaPdf.php`, `public/nucleo/actas-reunion.js`, `server/data/migraciones/2026-12-reuniones-actas.sql`,
    `storage/reuniones/`.
  - Modificados: `composer.json` y `composer.lock`, `server/reuniones/*.php`, `server/data/almacenamiento.php`, `schema.sql`,
    `modelo.json`, `server/api/superapi.php`, `server/instalacion/Dependencias.php`, `docker/{Dockerfile,arranque.sh}`,
    `public/codigo.js`, `public/nucleo/reuniones.js`, `datos/reuniones.js`, `public/movil/reuniones.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - FPDF: un solo archivo, licencia libre y sin más dependencias. Declara `gd`, pero solo la usa con imágenes GIF o
    WebP, que aquí no hay; `composer.json` la da por presente para no instalarla.
  - El PDF del comité se hace leyendo los datos como si los pidiera el comité, no quitando cosas del completo. Los dos archivos se
    llaman igual y, a quien no puede ver el completo, no se le dice que exista (404).
  - Corregir un acta archivada la deja otra vez por revisar; al archivarla se crea otra versión y la anterior se conserva.
  - Archivar exige revisar las actas y ver lo pedagógico: quien archiva da por buena el acta entera.
  - El PDF va en el idioma del grupo, no en el de quien archiva.
- Requisitos que cubre (RF/RNF): RF-04, RF-07, RNF-03.
- Cómo probarlo (pasos): MAN-198.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (una tabla), reuniones, almacenamiento y dependencias.
- Pendiente o problemas:
  - Los puntos se consultan en pantalla, sin PDF propio. Los añadidos con la reunión ya empezada salen en el acta, no en Puntos.
  - Un punto que se marque como pedagógico después de archivar sigue en el PDF del comité ya creado: hay que corregir el acta, y la
    versión anterior también se conserva.
  - Los emoticonos no salen en el PDF.
  - Cuánto tiempo se guardan las actas se decide en E-68.
  - `composer audit` avisa de un fallo de gravedad media en `spomky-labs/pki-framework` 1.6.4, de los avisos push y anterior a este
    encargo. Se arregla con la 1.6.5.

## 2026-12-27 · E-66 · Reuniones: tareas y su revisión
- Rama / commit: `feat/E-66-reuniones-tareas`, fusionada en `main` el 2026-12-27. Parte de la de E-74.
- Qué se ha hecho: de un punto salen tareas para personas o cargos, con fecha. Se revisan en la primera reunión que toque, en un
  apartado propio, y cada persona ve las suyas en su inicio.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/tareas-reunion.js`, `server/data/migraciones/2026-12-reuniones-tareas.sql`.
  - Modificados: `server/reuniones/*.php`, `server/api/superapi.php`, `schema.sql`, `modelo.json`, `public/codigo.js`,
    `public/nucleo/{reuniones,dashboard}.js`, `datos/reuniones.js`, `public/movil/inicio.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - En qué reunión se revisa una tarea no se guarda: se calcula al leer. Así, crear, mover o anular una reunión no obliga a cambiar nada.
  - La de un cargo se guarda con el cargo, no con sus personas: la ve quien lo tenga en cada momento.
  - Lo que se dice en cada reunión tiene su propia tabla, para que cada acta conserve lo suyo.
  - Las tareas pasan por el mismo filtro de lo pedagógico que los puntos, y sus cambios no se notan desde el comité.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): MAN-197.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (tres tablas), reuniones e inicio.
- Pendiente o problemas: no se avisa con una notificación al recibir una tarea. El resultado sale en el acta en PDF con E-67.

## 2026-12-27 · E-74 · Moverse entre reuniones
- Rama / commit: `feat/E-74-moverse-entre-reuniones`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: se pasa de una reunión a otra con flechas o con el dedo, deslizándose, sin que nada cambie de sitio. El calendario y
  la agenda se deslizan igual al cambiar de mes. La asistencia y los papeles son un selector, distinto de los botones.
- Archivos creados o modificados: `server/reuniones/ServicioReuniones.php`, `public/nucleo/{reuniones,calendario,utilidades}.js`,
  `datos/reuniones.js`, `public/movil/{reuniones,agenda}.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Se reserva el alto de una reunión en curso, que es la que más enseña. Las líneas de nombres salen también cuando no hay nadie.
  - El servidor dice cuál es la anterior y la siguiente; el cliente no necesita la lista entera.
  - El deslizamiento usa la API de animaciones del navegador, sin librerías. No se hace con los cambios que llegan en directo.
  - Seis semanas siempre en el calendario, aunque el mes tenga cuatro o cinco. La exportación no cambia.
- Requisitos que cubre (RF/RNF): RF-03, RF-07, RNF-02.
- Cómo probarlo (pasos): MAN-196.
- Impacto en la memoria (apartados que habría que revisar): interfaz de reuniones y calendario (capturas).
- Pendiente o problemas: con muchos nombres en la asistencia la ficha sí crece, como se pidió.

## 2026-12-27 · E-73 · Calendario y reuniones
- Rama / commit: `feat/E-73-calendario-reuniones`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: las reuniones se crean también desde el calendario, empiezan con el día, la hora y el lugar habituales, y se quita
  el papel «Solo mirar».
- Archivos creados o modificados: `server/reuniones/*.php`, `server/api/superapi.php`, `server/data/config.php`,
  `public/codigo.js`, `public/nucleo/{formulario,configuracion,reuniones}.js`, `datos/reuniones.js`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - «Reunión de kraal» sale entre los tipos de evento, pero no se guarda como evento: abre el formulario de las reuniones. Así hay un
    solo dato, no dos que haya que mantener iguales, y ninguna consulta de eventos puede enseñarla a las familias.
  - La fecha la propone el servidor, que sabe qué días ya tienen reunión.
  - El valor `mirando` sigue en la base de datos, sin uso, para no necesitar una migración.
- Requisitos que cubre (RF/RNF): RF-03, RF-07, RNF-03.
- Cómo probarlo (pasos): MAN-195.
- Impacto en la memoria (apartados que habría que revisar): calendario, configuración y reuniones.
- Pendiente o problemas: los puntos en espera entran en la primera reunión que se crea, aunque no sea la más próxima.

## 2026-12-27 · E-72 · Reuniones en directo
- Rama / commit: `feat/E-72-reuniones-directo`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: las pantallas de una reunión se actualizan al momento, se ve quién está respondiendo, y varias personas pueden
  escribir a la vez en el mismo texto del acta viendo el cursor de las demás.
- Archivos creados o modificados:
  - Nuevos: `server/directo/{servidor,texto}.py`, `server/reuniones/Directo.php`, `server/api/reuniones-directo.php` y su entrada en
    `public/api/`, `public/nucleo/cursores.js`, `public/nucleo/datos/{directo,operacionesTexto}.js`, `docker/directo.sh`,
    `server/pruebas/pruebas-directo.py` y `pruebas-texto.js`.
  - Modificados: `textoCompartido.js`, `reuniones.js` (datos y vista), `server/reuniones/*.php`, `compose.yaml`, `docker/`, `estilo.css`, idiomas.
- Decisiones técnicas y motivo:
  - Un proceso de Python aparte y no Apache: cada WebSocket ocuparía uno de sus 15 procesos durante toda la reunión.
  - PHP es el único que decide permisos y guarda. El servidor en directo no tiene acceso a la base de datos: si fallara, no podría
    enseñar ni cambiar nada que PHP no permita.
  - Transformación de operaciones y no un turno por cuadro: el usuario quería que fuera como un documento de Google. Se ha programado
    sin librería.
  - Lo de E-65 (preguntar cada 3 segundos y avisar del conflicto) se conserva para cuando no hay directo.
- Requisitos que cubre (RF/RNF): RF-07, RNF-02, RNF-03, RNF-06, RNF-07.
- Cómo probarlo (pasos): `DEPENDENCIAS.md`, paso 2.11, y MAN-194.
- Impacto en la memoria (apartados que habría que revisar): tecnologías (Python y WebSockets), arquitectura y despliegue (un servicio
  más), y edición simultánea.
- Pendiente o problemas:
  - Falta la ruta `/directo` en Cloudflare. La imagen de Docker no se ha construido en el equipo de desarrollo.
  - Cuando llega un cambio de otra persona, Ctrl+Z deja de poder deshacer lo anterior: el navegador borra su historial.
  - Las respuestas se ven al enviarlas; mientras tanto solo se ve quién está respondiendo.
  - Si el servidor en directo se reinicia mientras se escribe, los textos se unen comparándolos, que es menos exacto.

## 2026-12-27 · E-65 · Reuniones: llevar la reunión y tomar el acta
- Rama / commit: `feat/E-65-reuniones-en-curso`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: empezar y terminar reuniones, papeles y relevo del encargado, asistencia, tachar y mover puntos, puntos
  improvisados, acta y conclusión con guardado automático, y pantallas que se actualizan solas.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/datos/textoCompartido.js`, `server/data/migraciones/2026-12-reuniones-en-curso.sql`.
  - Modificados: `server/reuniones/*.php`, `server/api/superapi.php`, `schema.sql`, `modelo.json`, `public/nucleo/reuniones.js`,
    `datos/reuniones.js`, `utilidades.js`, `public/movil/reuniones.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - El encargado es una columna de la reunión: no puede haber dos.
  - Preguntar cada 3 segundos en lugar de WebSockets: no hace falta otro programa en marcha ni una librería. Se pregunta por un
    número de versión, y hay otro para quien no ve lo pedagógico, que no sube con esos cambios.
  - Cada texto lleva su revisión. Si no coincide, el servidor no guarda y devuelve lo que hay: se enseñan los dos.
  - Al empezar se copian los puntos y sus respuestas, y al mover un punto, su título y explicación: editarlo después no
    cambia la reunión de la que salió.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06, RNF-07.
- Cómo probarlo (pasos): aplicar la migración, activar Reuniones y seguir MAN-193.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (una tabla y varias columnas), permisos, y cómo se
  resuelve la edición simultánea.
- Pendiente o problemas: el acta de una reunión terminada solo se puede leer hasta E-67. La carga se ha medido en el equipo de
  desarrollo, no en el servidor del grupo.

## 2026-12-27 · E-64 · Reuniones: respuestas antes de la reunión
- Rama / commit: `feat/E-64-reuniones-respuestas`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: cada persona responde a los puntos antes de la reunión y avisa de si irá.
- Archivos creados o modificados: `server/data/migraciones/2026-12-reuniones-respuestas.sql` (nuevo), `schema.sql`,
  `modelo.json`, `server/reuniones/*.php`, `server/api/superapi.php`, `public/nucleo/reuniones.js`, `datos/reuniones.js`,
  `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Clave única por punto y usuario: responder otra vez cambia la respuesta; vacía, la quita.
  - Primero se comprueba si se puede ver el punto y después el resto: uno pedagógico responde igual que uno que no existe.
  - La reunión se bloquea en la transacción, para que no empiece mientras se guarda.
  - Se guarda el nombre: si se borra la cuenta, la respuesta se conserva.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): aplicar la migración, activar Reuniones y seguir MAN-192.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (dos tablas) y permisos.
- Pendiente o problemas: empezar la reunión llega con E-65; el cierre de las respuestas se ha probado cambiando el estado en la base.

## 2026-12-27 · E-63 · Reuniones: crear reuniones, apartados y puntos en espera
- Rama / commit: `feat/E-63-reuniones-puntos`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: crear, editar y anular reuniones; apuntar puntos con o sin reunión, también pedagógicos; apartados
  predeterminados y de una sola reunión; las reuniones en el calendario y en la agenda.
- Archivos creados o modificados:
  - Nuevos: `server/reuniones/RepositorioReuniones.php`, `ErrorReunion.php`, `public/movil/reuniones.js`,
    `server/data/migraciones/2026-12-reuniones.sql`, `server/data/semillas/reuniones.sql`.
  - Modificados: `server/reuniones/ControladorReuniones.php`, `ServicioReuniones.php`, `server/api/reuniones.php`,
    `superapi.php`, `instalar.php`, `server/data/schema.sql`, `modelo.json`, `public/codigo.js`, `public/nucleo/reuniones.js`,
    `calendario.js`, `datos/reuniones.js`, `datos/eventos.js`, `public/movil/agenda.js`, `estilo.css`, idiomas y pruebas.
- Decisiones técnicas y motivo:
  - Una sola consulta lee puntos y aplica el filtro pedagógico; uno oculto responde igual que uno que no existe (404).
  - El nombre y el orden de un apartado se copian en las reuniones terminadas justo antes de cambiarlo.
  - Al crear una reunión se bloquean los puntos en la transacción, para que dos a la vez no se lleven los mismos.
  - La API genérica no llega a estas tablas, tampoco como administrador.
  - Las reuniones no son eventos y no se exportan con el calendario, que se reparte a las familias.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): aplicar la migración, activar Reuniones y seguir MAN-191.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos (cuatro tablas), permisos y calendario.
- Pendiente o problemas: una reunión cuya fecha ya ha pasado sigue saliendo como la próxima hasta que se anule o se cambie de
  fecha; empezarla y terminarla llega con E-65.

## 2026-12-27 · E-62 · Reuniones: base, permisos y menú
- Rama / commit: `feat/E-62-reuniones-base`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: permisos de las reuniones, interruptor en Configuración (apagado de fábrica), módulo del servidor y bloque
  «Reuniones» en el menú y en «Más», con Reunión, Puntos y Actas vacías.
- Archivos creados o modificados:
  - Nuevos: `server/reuniones/ControladorReuniones.php`, `ServicioReuniones.php`, `server/api/reuniones.php`,
    `public/api/reuniones.php`, `public/nucleo/reuniones.js`, `public/nucleo/datos/reuniones.js`,
    `server/data/migraciones/2026-12-permisos-reuniones.sql`.
  - Modificados: `server/api/superapi.php`, `server/data/config.php`, `schema.sql`, `semillas/roles-permisos.sql`,
    `public/codigo.js`, `public/nucleo/configuracion.js`, `iconos.js`, `public/index.html`, `public/idiomas/*.json`, pruebas.
- Decisiones técnicas y motivo:
  - Lista de acciones con su permiso en el controlador: lo que no está, o está sin permiso, da 403.
  - Apagado, el servidor rechaza todo, también al administrador: no basta con ocultar el menú.
  - El bloque es fijo: no sale en el editor del menú ni admite comisión.
  - Sin repositorio todavía: no hay tablas. Lo crea E-63.
- Requisitos que cubre (RF/RNF): RF-01, RF-07, RNF-03, RNF-05.
- Cómo probarlo (pasos): aplicar la migración; Configuración → Reuniones, activarlo y guardar (MAN-190).
- Impacto en la memoria (apartados que habría que revisar): permisos por cargo, estructura del servidor y menú.
- Pendiente o problemas: las pantallas no hacen nada aún; el interruptor debe seguir apagado para el grupo.

## 2026-12-27 · E-61 · Hacer foto al subir archivos
- Rama / commit: `feat/E-61-hacer-foto`, fusionada en `main` el 2026-12-27.
- Qué se ha hecho: en móviles y tabletas, botón «Hacer foto» junto al de subir archivo en facturas, circulares,
  autorizaciones de ausencia y fichas de inscripción. Abre la cámara trasera. La galería se queda como estaba.
- Archivos creados o modificados: `public/nucleo/foto.js` (nuevo), `public/nucleo/documentos.js`, `facturas.js`,
  `configuracion.js`, `public/movil/agenda.js`, `public/estilo.css`, `public/idiomas/*.json`; versiones en los HTML.
  Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Un campo aparte con `capture`: puesto en el campo de siempre, no dejaría elegir un PDF.
  - Las fotos que superan el tamaño máximo de la configuración se reducen en el móvil con `canvas`; las demás no se tocan.
  - En facturas la foto se pone en el campo de imagen que ya había, así que el envío no cambia.
  - Se decide por el puntero (`pointer: coarse`), no por el ancho: en un ordenador `capture` no abre la cámara.
  - «Entregar o hacer foto» pasa a llamarse «Subir archivo». El servidor no cambia.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): en un móvil, entregar una ficha y una circular y crear una factura con «Hacer foto» (MAN-189).
- Impacto en la memoria (apartados que habría que revisar): 2.6 (interfaz móvil) y funciones del dispositivo de la PWA.
- Pendiente o problemas: no se ha probado con una cámara real, solo con una imagen en el navegador.

## 2026-12-26 · E-60 · El álbum de fotos, más visible en la pantalla de acceso
- Rama / commit: `feat/E-60-album-en-acceso`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: «Ver el álbum de fotos» es un botón debajo de «Entrar», en escritorio y en móvil. La política de
  privacidad se queda sola en el pie.
- Archivos creados o modificados: `public/login.html`, `public/estilo.css`; versiones en los HTML. Documentación:
  `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: botón secundario (`boton-cancelar`), para que «Entrar» siga siendo el principal.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): abrir la pantalla de acceso con el álbum abierto y con el álbum cerrado (MAN-188).
- Impacto en la memoria (apartados que habría que revisar): capturas de la pantalla de acceso.
- Pendiente o problemas: ninguno.

## 2026-12-26 · E-59 · Aviso claro al repetir el DNI de un educando
- Rama / commit: `feat/E-59-dni-repetido`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: al crear o editar un educando con el DNI de otro sale «Ya existe un educando con ese DNI. Puede estar
  entre los dados de baja», en escritorio y en móvil. Antes, un error 500 con un mensaje técnico.
- Archivos creados o modificados: `server/api/superapi.php`, `public/idiomas/es.json`, `en.json`, `va.json`,
  `server/pruebas/pruebas.php`. Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/PERMISOS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: la misma comprobación que ya tenían los usuarios (E-24). La clave única de la base se
  mantiene. No se comprueba el formato del DNI de los educandos, como hasta ahora.
- Requisitos que cubre (RF/RNF): RF-02.
- Cómo probarlo (pasos): crear dos educandos con el mismo DNI. Prueba automática EDA-04.
- Impacto en la memoria (apartados que habría que revisar): validaciones del servidor y plan de pruebas.
- Pendiente o problemas: ninguno.

## 2026-12-26 · E-58 · Crear y editar educandos desde el móvil
- Rama / commit: `feat/E-58-crear-educandos-movil`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: en la interfaz móvil, monitores y administradores tienen «Nuevo educando» encima de la lista y «Editar»
  en la ficha, que incluye «Dar de baja». El tutor no ve los botones.
- Archivos creados o modificados: `public/movil/educandos.js`, `public/movil/movil.js`, `public/codigo.js`,
  `public/estilo.css`; versiones en los HTML. Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Se usa el formulario del escritorio, como ya hacen los eventos: mismos campos y validaciones, sin duplicar código.
  - Los botones dependen del permiso `educandos.gestionar`, no del cargo. El servidor lo comprueba al guardar, como antes.
  - Al crear un educando se quitan el buscador y la sección elegida, para que el nuevo se vea en la lista.
  - `actualizarTitulo()` en `movil.js`: al cambiar el nombre cambia también el título de la barra superior.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): en el móvil, como monitor, crear un educando, editarlo y darlo de baja; como tutor, comprobar que
  no salen los botones (MAN-187).
- Impacto en la memoria (apartados que habría que revisar): 2.6 (interfaz móvil) y sus capturas de Educandos.
- Pendiente o problemas:
  - Con un DNI que ya existe, el servidor da un error 500 y sale un mensaje que no se entiende. Ya pasaba (la ruta
    `crear` es la misma que en el escritorio). Se arregla en E-59.

## 2026-12-26 · E-56 · Puesta en marcha con Docker y Cloudflare Tunnel
- Rama / commit: `feat/E-56-docker`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: Ingeriar se instala en el servidor del grupo con contenedores (aplicación, MySQL, tareas y túnel). Los
  datos y las claves quedan fuera del código. Hay scripts para preparar, conectar el túnel, actualizar, volver atrás,
  restaurar y pasar las copias a un disco.
- Archivos creados o modificados: `compose.yaml`, `.dockerignore`, `docker/`, `docs/DESPLIEGUE.md`. Documentación:
  `docs/DEPENDENCIAS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`. No cambia nada en `server/` ni `public/`.
- Decisiones técnicas y motivo:
  - Imagen sobre Ubuntu 26.04 y no la oficial de PHP: trae PHP 8.5, con el que se prueba la aplicación, y el `mysqldump` de
    MySQL 8.4; el de Debian es el de MariaDB.
  - La IP y el HTTPS que manda Cloudflare solo se creen si la petición llega de la IP fija del contenedor del túnel. El
    resto de contenedores recibe IP de otro rango. `sesion.php` no cambia.
  - Las tareas las lanza un bucle y no `cron`, que no recibe las variables del contenedor. Si el servidor estaba apagado a
    la hora de la copia, se hace al encenderlo.
  - Las migraciones pendientes salen de comparar el repositorio con una lista guardada en el servidor, en el orden en que se
    añadieron: el nombre solo lleva el mes.
  - MySQL sin registro binario y con 128 MB de caché: el servidor tiene 3,2 GB de memoria y un disco mecánico.
  - El túnel no arranca si no hay ningún usuario creado, para que el instalador no quede abierto.
- Requisitos que cubre (RF/RNF): RNF-01, RNF-03, RNF-04, RNF-05.
- Cómo probarlo (pasos): `docs/DESPLIEGUE.md`; pruebas CNT-01 a CNT-10.
- Impacto en la memoria (apartados que habría que revisar): despliegue, arquitectura, copias de seguridad, seguridad (IP
  real, red interna, claves) y plan de pruebas.
- Pendiente o problemas:
  - El túnel no se ha probado con Cloudflare: falta el dominio (MAN-185). Tampoco el disco externo de verdad (MAN-186).
  - `server/pruebas/datos-ejemplo.php` se para al revisar las fichas («Indica si la familia concede el permiso
    «WhatsApp»»): no manda los permisos que ahora pide la API. No es de este encargo; no se ha tocado.

## 2026-12-26 · E-57 · Inicio del móvil con áreas más separadas
- Rama / commit: `feat/E-57-inicio-movil`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: en el inicio del móvil cada área (pendientes, próximas actividades, asistencias, facturas y próximos
  eventos) va en su propio panel, con un título más grande, un icono y una línea debajo. Las filas y tarjetas de dentro
  pasan a fondo gris, sin borde ni sombra. El saludo va centrado y más grande. No se quita información.
- Archivos creados o modificados: `public/movil/inicio.js`, `public/estilo.css`; versiones en los HTML. Documentación:
  `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Los estilos cuelgan de `.panel-inicio-movil`, porque las filas y los títulos se comparten con otras pantallas del móvil.
  - En modo claro el texto secundario se oscurece un poco dentro de los paneles: sobre el gris, el de siempre se queda en
    4,4:1. En modo oscuro se mantiene el suyo.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): abrir Inicio en el móvil como monitor y como tutor, en claro y en oscuro (MAN-184).
- Impacto en la memoria (apartados que habría que revisar): 2.6 (interfaz móvil) y sus capturas del inicio.
- Pendiente o problemas:
  - La pantalla es más larga que antes: alrededor de un 15 % para el monitor y un 19 % para el tutor.
  - Las pruebas automáticas del servidor no se han pasado: no cambia nada en `server/`.

## 2026-12-24 · E-29 · Nombres de cargos y comisiones sin mbstring (arreglo)
- Rama / commit: `feat/E-29-mbstring`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: `superapi.php` usaba `mb_strlen()` para limitar a 100 caracteres el nombre de un cargo y el de una
  comisión (rutas `roles` y `comisiones`). `mbstring` es opcional (`Dependencias.php`, `docs/DEPENDENCIAS.md`), así que
  en un servidor sin `php-mbstring` guardar un cargo o una comisión daba un error 500. Ahora se cuenta con `iconv`.
- Archivos creados o modificados:
  - Servidor: `server/api/comun.php` (función `nombreValido()`), `server/api/superapi.php`.
  - Pruebas: `server/pruebas/pruebas-credenciales.php` (DEP-03), `server/pruebas/pruebas.php` (CMS-12).
  - Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`.
- Decisiones técnicas y motivo:
  - `nombreValido(string $nombre, int $maximo = 100)` va en `comun.php`, que ya cargan todas las API. Comprueba que no
    esté vacío, que sea UTF-8 válido (`preg_match('//u')`, como `esUtf8Valido()` del instalador) y que
    `iconv_strlen(…, 'UTF-8')` no pase del máximo. La comprobación de UTF-8 va antes porque `iconv_strlen` con bytes no
    válidos devuelve `false` y da un aviso. Por HTTP no llega un nombre así (el cuerpo es JSON y `json_decode` lo
    rechaza), pero la función no depende de eso.
  - DEP-01 sigue igual: comprueba que cada extensión usada esté en la lista. La regla nueva («el código propio no usa
    `mbstring`») es otra prueba, DEP-03. Mira los tokens de PHP y no el texto, para que un comentario que nombre
    `mb_strlen()` no cuente. También ejecuta `nombreValido()` en un PHP sin las extensiones del `php.ini` y solo con
    `iconv`.
  - `docs/DEPENDENCIAS.md` ya decía que el código propio no necesita `mbstring`: no cambia.
- Requisitos que cubre (RF/RNF): RF-01, RNF-05.
- Cómo probarlo (pasos):
  1. En un servidor sin `php-mbstring`, Configuración → «Cargos y permisos»: crear o renombrar un cargo y una comisión y
     guardar. Antes daba un error; ahora se guarda.
  2. Un nombre de 101 caracteres sigue dando el aviso de nombre no válido.
  3. Pruebas automáticas: `pruebas.php` (318 de 318) y `pruebas-credenciales.php` (9 de 9).
- Impacto en la memoria (apartados que habría que revisar):
  - dependencias del servidor (el código propio no usa `mbstring`, y ahora hay una prueba que lo vigila);
  - plan de pruebas.
- Pendiente o problemas:
  - Ninguno.

## 2026-12-24 · E-55 · La configuración del grupo, fuera del código
- Rama / commit: `feat/E-55-configuracion-persistente`, fusionada en `main` el 2026-12-26.
- Qué se ha hecho: lo que se guarda en Configuración va a `storage/configuracion/config.json`, fuera del código y del
  repositorio, y entra en las copias de seguridad. `server/data/config.php` queda como valores de fábrica: la
  aplicación no lo escribe ni necesita permiso sobre él. Lectura y guardado están en un solo sitio, y un script pasa la
  configuración de una instalación anterior a `storage/`.
- Archivos creados o modificados:
  - Creados: `server/data/configuracion.php`, `server/herramientas/migrar-configuracion.php`.
  - Servidor (usan `leerConfiguracion()`): `server/api/superapi.php` (logo, lectura, guardado y los dos plazos de
    conservación), `server/api/comun.php`, `server/api/pwa.php`, `server/api/privacidad.php`,
    `server/idioma/idioma.php`, `server/auth/contrasenas.php`, `server/auth/permisos.php`, `server/auth/album.php`,
    `server/dominio/CircularEvento.php`; comentario de `server/api/album.php`.
  - Dependencias: `server/instalacion/Dependencias.php` (sin `server/data/config.php` en `ESCRITURA`).
  - Pruebas: `server/pruebas/pruebas.php` (CFG-01 a CFG-07; las copias de la configuración pasan a `config.json`),
    `server/pruebas/pruebas-copias.php` (CPS-09), `server/pruebas/pruebas-credenciales.php` (ficheros de la carpeta
    temporal).
  - Documentación: `docs/DEPENDENCIAS.md` (§2.6 y §4.1), `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - `leerConfiguracion()` devuelve lo guardado más, para cada clave que falte, el valor de fábrica. Se lee cada vez (es
    un fichero pequeño): guardarla en memoria hacía que un proceso largo, como el cron o las pruebas, no viera lo
    guardado después.
  - `guardarConfiguracion()` escribe solo las claves que cambian, sobre lo guardado en ese momento, con bloqueo
    exclusivo (`flock`), fichero temporal y `rename`. Así dos administradores que guardan apartados distintos a la vez
    no se pisan (antes se reescribía el archivo entero con lo leído al empezar), y un valor de fábrica nuevo llega a quien
    nunca lo cambió.
  - Leer no bloquea: como el guardado renombra, se lee siempre un fichero entero, el viejo o el nuevo.
  - No se reutiliza la clase `AlmacenJson` aunque la técnica es la misma: sus errores llaman a `texto()`, que lee el
    idioma del grupo de la configuración, y con el bloqueo puesto el proceso se esperaba a sí mismo (lo encontró
    CFG-05). En `configuracion.php` nada llama a `texto()`; quien guarda responde con su propio mensaje.
  - Si `config.json` está dañado, se usan los valores de fábrica para que la aplicación y el acceso funcionen, y
    guardar falla sin sobrescribirlo, para no perder lo que haya.
  - La migración es un script que se puede repetir: si ya hay algo guardado en `storage/` no lo toca (salvo con
    `--sobrescribir`). Copia el `config.php` antiguo entero, porque en una instalación anterior el archivo modificado y el
    de fábrica están en la misma ruta y no se pueden comparar.
  - `pruebas-copias.php` escribe en `storage/` por primera vez: si no hay `config.json`, crea uno de prueba para CPS-09 y
    lo borra al terminar.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-04, RNF-05.
- Cómo probarlo (pasos):
  1. Guardar cualquier apartado de Configuración y el logo: `git status` sigue limpio y aparece
     `storage/configuracion/config.json`.
  2. Sustituir todo el código por un clon nuevo, conservando `storage/` y la base: la configuración y el logo siguen.
  3. Hacer una copia con `copia.php` y restaurarla en una base y una carpeta vacías: `storage/configuracion/config.json`
     está restaurado.
  4. Borrar `config.json`: la aplicación, el acceso y el instalador funcionan con los valores de fábrica.
  5. Instalación anterior: `docs/DEPENDENCIAS.md` §4.1.
  6. Pruebas automáticas: `pruebas.php` (324 de 324), `pruebas-copias.php` (9 de 9), `pruebas-instalador.php` (9 de 9) y
     `pruebas-credenciales.php` (8 de 8).
- Impacto en la memoria (apartados que habría que revisar):
  - arquitectura y estructura de carpetas (`server/data/configuracion.php`, `config.json` en `storage/`);
  - Configuración (dónde se guarda);
  - copias de seguridad (ahora incluyen la configuración);
  - despliegue y dependencias (permisos, actualización de una instalación anterior, preparación para Docker);
  - plan de pruebas.
- Pendiente o problemas:
  - La instalación local (`/var/www/html/Ingeriar`) tiene su configuración en `server/data/config.php`: hay que lanzar
    `migrar-configuracion.php` allí antes de copiar este código.

## 2026-12-24 · E-29 · Menú agrupado por comisión (parte 2)
- Rama / commit: `feat/E-29-comisiones-menu`, fusionada en `main` el 2026-12-24.
- Qué se ha hecho: las entradas del menú lateral se pueden asignar a una comisión. Las que tienen comisión salen al
  final, en un bloque con el nombre de la comisión; en el móvil, igual en «Más». Por defecto, Facturas va en Tesorería
  e Inventario en Intendencia, y el resto sin comisión. Solo pueden tener comisión las entradas que no ve el tutor.
- Archivos creados o modificados:
  - Servidor: `server/api/superapi.php`.
  - Cliente: `public/codigo.js`, `public/movil/movil.js`, `public/nucleo/configuracion.js`, `public/estilo.css`,
    `public/idiomas/es.json`, `va.json` y `en.json`; versiones en los HTML.
  - Pruebas: `server/pruebas/pruebas.php`.
  - Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - La asignación es una clave más de `config.php` (`comisiones_menu`) y no una columna de `comisiones`, porque las
    entradas del menú no son filas de la base (hay vistas fijas como Facturas) y así no hace falta migración. Si la
    clave no está, se usa el valor por defecto de la decisión del usuario.
  - El servidor devuelve a todos `grupos_menu` (solo comisiones activas, en su orden). Cada usuario sigue viendo solo
    las entradas que le permiten sus cargos: no hay permisos nuevos, y un bloque sin entradas visibles no sale.
  - «Solo para lo que no ve el tutor» se comprueba con los permisos del cargo `tutor`: las vistas, con el permiso de
    cada una; las tablas, con el permiso de menú de la tabla. El editor bloquea el selector y el servidor responde 400.
  - Una comisión desactivada no forma bloque: sus entradas vuelven a la lista normal.
  - Con 700 px o menos los títulos de la barra lateral se ocultan, porque allí manda la
    versión móvil con «Más».
- Requisitos que cubre (RF/RNF): RF-01, RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos):
  1. Entrar como administrador: el menú lateral termina con «Tesorería · Facturas» e «Intendencia · Inventario».
  2. Configuración → «Menú de navegación»: Dashboard, Calendario, Galería y Educandos tienen el selector bloqueado.
     Poner Usuarios en Secretaría y guardar: aparece el bloque «Secretaría».
  3. Entrar como tutor: no sale ningún título de comisión.
  4. En el móvil, «Más» separa los bloques con el nombre de la comisión.
  5. Pruebas automáticas: `pruebas.php` (317 de 317).
- Impacto en la memoria (apartados que habría que revisar):
  - Configuración (menú de navegación con comisión por entrada);
  - interfaz (menú lateral agrupado y «Más» en el móvil);
  - RF-01 y RF-07;
  - plan de pruebas.
- Pendiente o problemas:
  - Ninguno. No hay migración: la clave nueva tiene valor por defecto.

## 2026-12-23 · E-29 · Comisiones y cargos de cada comisión (parte 1)
- Rama / commit: `feat/E-29-comisiones`, fusionada en `main` el 2026-12-23.
- Qué se ha hecho: los cargos adicionales se reparten en cuatro comisiones (Secretaría, Tesorería, Animación pedagógica
  e Intendencia), con veinte cargos. Una comisión puede dar permisos a todos sus cargos: Tesorería da los tres de
  facturas, que antes tenía el cargo `tesoreria`, y ese cargo desaparece. Quien lo tenía recibe los cinco cargos de la
  comisión. Configuración permite crear, renombrar, ordenar y desactivar comisiones y elegir la comisión de cada cargo.
  El formulario de usuario agrupa los cargos por comisión y la cabecera muestra el cargo básico y sus comisiones.
- Archivos creados o modificados:
  - Creados: `server/data/migraciones/2026-12-comisiones.sql`, `server/pruebas/migracion-sql.php`.
  - Datos: `server/data/schema.sql`, `server/data/semillas/roles-permisos.sql`, `server/data/modelo.json`,
    `server/data/demo.sql`.
  - Servidor: `server/auth/permisos.php`, `server/dominio/Usuario.php`, `server/api/facturas.php`,
    `server/api/superapi.php`.
  - Cliente: `public/nucleo/configuracion.js`, `public/nucleo/formulario.js`, `public/nucleo/utilidades.js`,
    `public/estilo.css`, `public/idiomas/es.json`, `va.json` y `en.json`; versiones en los HTML.
  - Pruebas y ejemplo: `server/pruebas/pruebas.php`, `pruebas-instalador.php`, `reiniciar-ejemplo.php`,
    `datos-ejemplo.php`.
  - Documentación: `noteas.md`, `docs/PERMISOS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - La unión «permisos de los cargos + permisos de sus comisiones» está escrita una sola vez, en la constante
    `SQL_PERMISOS_USUARIOS`. Los cinco sitios que la necesitaban la usan como tabla derivada. No es una vista de
    MySQL porque el instalador no las admite en un `schema.sql` subido.
  - Las comisiones se gestionan con `roles.gestionar` y no con `configuracion.gestionar`, porque dan permisos. Están
    en «Cargos y permisos», no en los catálogos.
  - La tabla de permisos tiene una columna por cargo básico, por comisión y por cargo adicional sin comisión o con
    permisos propios. «Mostrar la columna de un cargo» añade la de cualquier otro, para que ningún permiso quede
    oculto.
  - Las altas de cargo y de comisión son inmediatas (como ya lo era la de cargo). El resto va con el Guardar del
    bloque: primero las comisiones y después los cargos.
  - La cabecera muestra el nombre de la comisión en vez del de cada cargo, sin repetir. Un cargo sin comisión, o con
    la comisión desactivada, sale con su nombre, para que no desaparezca.
  - La migración añade la columna con un procedimiento, como `2026-12-revision-permisos.sql` (MySQL 8.4 no tiene
    `ADD COLUMN IF NOT EXISTS`). La clave foránea va sin nombre, como en `schema.sql`, para que las dos bases queden
    iguales (lo comprueba INI-09).
  - Datos de ejemplo: el usuario 2 de `demo.sql`, el 3 de `reiniciar-ejemplo.php` y Marta Rodríguez llevan «Cuotas»;
    el 7 (comité), «Merchandising».
- Requisitos que cubre (RF/RNF): RF-01, RF-05, RF-07, RNF-03, RNF-05, RNF-06.
- Cómo probarlo (pasos):
  1. Ejecutar la migración con el cliente `mysql`:
     `mysql -u <usuario> -p ingeriar < server/data/migraciones/2026-12-comisiones.sql`.
  2. Entrar como un monitor que tuviera Tesorería: sigue viendo todas las facturas y la cabecera dice
     «Monitor · Tesorería».
  3. Como administrador, abrir Configuración → «Cargos y permisos»:
     - desactivar la comisión Tesorería y guardar: ese monitor deja de ver las facturas de los demás;
     - volver a activarla.
  4. Editar un usuario: los cargos adicionales salen agrupados por comisión. Con «Tutor», no se pueden marcar.
  5. Pruebas automáticas: `pruebas.php` (313 de 313) y `pruebas-instalador.php` (9 de 9).
- Impacto en la memoria (apartados que habría que revisar):
  - modelo de datos (tablas `comisiones` y `comisiones_permisos`, columna `roles.comision`);
  - cargos y permisos (unión con las comisiones; el cargo Tesorería pasa a ser una comisión);
  - RF-01 (los cargos se agrupan en comisiones);
  - Configuración;
  - plan de pruebas;
  - migraciones.
- Pendiente o problemas:
  - Parte 2: agrupar por comisiones las entidades y el menú. Falta saber qué entidad va en cada comisión.
  - La API para Fogata es E-31.
  - Si se volviera a lanzar `2026-11-roles.sql` después de esta migración, recrearía el cargo `tesoreria` vacío.
  - Pruebas manuales MAN-178 a MAN-180 pendientes.

## 2026-12-22 · E-50 · Pendientes del tutor a todo el ancho
- Rama / commit: `feat/E-50-pendientes-ancho`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho: los botones de los educandos ya no se quedan pegados a la derecha. Cada fila reparte su ancho
  igual que las demás: un tercio para el evento y dos tercios para los educandos, cuyos botones se estiran hasta
  llenar el hueco. Así quedan alineados de una fila a otra.
- Archivos creados o modificados: `public/estilo.css`; versiones en los HTML y en `public/sw.js`.
- Decisiones técnicas y motivo: un reparto fijo (`1fr 2fr`) en vez de que el evento ocupe lo que necesite, para
  que las filas queden alineadas (con `fit-content` cada fila empezaba los botones a una altura distinta).
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): dashboard de un tutor con pendientes en el escritorio: los botones llegan desde la columna
  del evento hasta el borde derecho y empiezan a la misma altura en todas las filas.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-50 · Pendientes del tutor como filas de agenda
- Rama / commit: `feat/E-50-pendientes-tutor`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho: los «Pendientes de este mes» del dashboard del tutor eran una tarjeta por evento con el título sin
  negrita, un «· responde antes…» con un punto suelto y una ficha blanca por educando con una pastilla gris. Ahora
  son filas de agenda, como el «Calendario del trimestre» de debajo:
  - el día a la izquierda;
  - el evento con la franja del color de su tipo y el plazo con un reloj, en rojo si cierra en menos de dos días;
  - «Necesita circular» como pastilla;
  - a la derecha, un botón por educando con el fondo suave y la franja de su sección, lo que falta (en rojo si es la
    circular) y una flecha.
  - En pantallas de menos de 760 px, los educandos pasan debajo del evento.
- Archivos creados o modificados: `public/nucleo/dashboard.js` (`renderPendientesTutor`, `fichaPendienteTutor` y
  `diaAgenda`, que comparte con el calendario del trimestre); `public/nucleo/iconos.js` (icono `reloj`);
  `public/estilo.css`; `server/api/superapi.php` (los pendientes llevan el tipo del evento); `responde_antes` en los
  tres idiomas; versiones en los HTML y en `public/sw.js`.
- Decisiones técnicas y motivo:
  - Se reutiliza `.fila-agenda` para que las dos listas del tutor se vean iguales.
  - El texto de lo que hay que corregir usa el color del tema: antes era `#252525` y no se leía en oscuro, también en
    la tabla de asistencia.
  - Se quitan las reglas que ya no usa nadie (`.etiqueta-confirmar`, `.etiqueta-falta-documentacion` y las de la
    tarjeta antigua).
- Requisitos que cubre (RF/RNF): RNF-06 y RF-03.
- Cómo probarlo (pasos): entrar como un tutor con pendientes (por ejemplo, `usuario18`) y mirar el dashboard en el
  escritorio, en claro y en oscuro. Pulsar un educando abre la ventana de asistencia del evento.
- Impacto en la memoria (apartados que habría que revisar): capturas del dashboard del tutor.
- Pendiente o problemas: `pruebas.php` no se ha repetido (en el servidor solo se añade un campo a la respuesta).

## 2026-12-22 · E-54 · Los tutores no exportan
- Rama / commit: `feat/E-54-exportar-sin-tutores`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho: permiso nuevo `informes.exportar` para el administrador, el monitor y comité. El tutor no lo tiene,
  así que no ve los controles de exportar en ninguna pantalla (dashboard, calendario, asistencia de un evento,
  facturas, inventario y tablas). El permiso se puede cambiar en Configuración → «Cargos y permisos».
- Archivos creados o modificados: `server/data/migraciones/2026-12-permiso-exportar.sql` (nuevo); `schema.sql` y
  `semillas/roles-permisos.sql`; `public/nucleo/exportacion.js`, `calendario.js`, `dashboard.js`,
  `asistencia-evento.js` y `tabla.js`; versiones en `index.html` y `sw.js`; `server/pruebas/pruebas.php`;
  `docs/PERMISOS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md` y `noteas.md`.
- Decisiones técnicas y motivo:
  - Es un permiso y no una regla fija del cargo tutor, para que se pueda cambiar desde Configuración sin tocar código.
  - Tesorería no lo lleva porque es un cargo adicional: quien la tiene ya tiene un cargo básico.
  - No hay comprobación en el servidor porque la exportación se genera en el navegador con los datos que el usuario
    ya ve (el servidor ya los filtra por sus permisos). La exportación completa sigue con `copia.descargar`.
- Requisitos que cubre (RF/RNF): RF-07 y RF-01. RF-07 deja de incluir la exportación para los tutores.
- Cómo probarlo (pasos): aplicar la migración; entrar como tutor (`usuario3`): en el dashboard y el calendario no hay
  selector ni botón «Exportar». Entrar como administrador: siguen en todas las pantallas. `pruebas.php` 302 de 302.
- Impacto en la memoria (apartados que habría que revisar): RF-07 y la tabla de permisos por cargo (RF-01).
- Pendiente o problemas: el tutor puede seguir imprimiendo la página con el navegador; eso no se puede impedir.

## 2026-12-22 · E-50 · Botones de icono como los del inventario y ventanas sin cabecera doble
- Rama / commit: `feat/E-50-boton-datos`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Ventanas: al estirar más allá del principio, el contenido rebotaba y dejaba ver el fondo de la ventana, que llevaba
    pintada la banda roja con la pañoleta (detrás de la barra de desplazamiento): parecía una segunda cabecera. Ahora
    la ventana no rebota y ese fondo es rojo liso, sin pañoleta.
  - Botones de un icono (documentación del educando en la tabla, plantilla, ver entregado, subir, correcto y pedir
    corrección): antes cuadrados, con borde fino y fondo blanco, distintos del resto. Ahora, como los botones mini del
    inventario: redondos, de 36 × 36, fondo gris y borde fino. El icono conserva su color y con el ratón encima se
    invierte; el estado marcado sigue relleno.
- Archivos creados o modificados: `public/estilo.css`; versiones en los HTML y en `public/sw.js`; `noteas.md` y
  `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: `overscroll-behavior:none` en `#contenedor-formulario` quita el rebote en Chrome,
  Firefox y Safari; el fondo rojo liso es por si algún navegador rebota igualmente. El color de cada botón de icono va
  en la variable `--tinta`, como en los demás botones con borde, para poder invertirlo.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): abrir la documentación de un educando: los botones son redondos y del mismo tamaño que los
  del inventario; con el ratón encima se rellenan de su color. En un formulario largo, estirar hacia abajo estando
  arriba del todo: no aparece una segunda cabecera. Auditoría de 72 vistas igual que antes; `pruebas.php` 300 de 300.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-50 · Botón «Datos» del mismo tamaño que «Editar»
- Rama / commit: `feat/E-50-boton-datos`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho: el usuario seguía viendo «Datos» más grande. Tenía el mismo alto, pero iba unos 3 px más arriba
  (es `inline-flex` y se alineaba con el texto de la celda), su texto salía en peso 400 y era más ancho. Ahora todos
  los botones de la celda de acciones van centrados en vertical, «Datos» y «Editar» tienen el mismo ancho mínimo
  (84 × 36) y el icono de documentación mide 36 × 36.
- Archivos creados o modificados: `public/estilo.css`; versiones en los HTML y en `public/sw.js`; `noteas.md` y
  `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: la regla `table tbody tr td *` (peso 400 en las celdas) alcanzaba al `<span>` con el
  texto de «Datos»; se sobrescribe solo para ese `<span>`, para no tocar otros botones.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): Usuarios y Educandos: los botones de una fila tienen la misma altura, están en la misma
  línea y «Datos» y «Editar» miden igual (MAN-173). `pruebas.php` 300 de 300.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-50 · Ajustes tras la revisión del usuario
- Rama / commit: `feat/E-50-ajustes`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Formulario de eventos: cada sección convocada marcada se resalta con su color (fondo suave y borde); «Todas las
    secciones» sigue con el del grupo.
  - Tablas por sección (educandos y asistencias): la fila entera vuelve a llevar un fondo suave de su sección, además
    de la franja y la pastilla de la parte 2.
  - «Datos» mide lo mismo que «Editar» (36 px; antes 40 por el borde de 2 px).
  - Los botones con borde (Datos, Cancelar, flechas redondas del calendario y del dashboard, botones mini + ✎ × ↑ ↓)
    invierten texto y fondo al pasar el ratón, sin oscurecerse.
  - Ventanas: barra de desplazamiento fina, gris y sin fondo; detrás, la banda roja y la pañoleta del título llegan
    hasta el borde derecho (antes la barra blanca parecía un borde distinto).
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/formulario.js` (clase `color-seccion-<código>`),
  `public/nucleo/configuracion.js` (el color de la sección también para esa clase); versiones en `public/index.html`,
  los demás HTML y `public/sw.js`; documentación en `noteas.md`, `docs/PLAN-PRUEBAS.md` (MAN-171 a MAN-174) y
  `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - El tinte va en las celdas y mezclado con `--color_superficie`: en modo oscuro sale un tinte oscuro y el texto claro
    se lee; la auditoría de contraste no da avisos nuevos.
  - El borde de «Datos» y de las flechas es una sombra por dentro, como el de «Cancelar»: no suma alto.
  - La inversión solo se aplica con `@media (hover:hover)`: en una pantalla táctil el color se quedaría puesto
    después de tocar. Se comprobó forzando `:hover` con las herramientas de Chrome (Chrome sin interfaz no tiene ratón).
  - La banda detrás de la barra se pinta en el fondo de la ventana con el alto fijo del título
    (`--alto-titulo-ventana`, 66 px). En el móvil las barras se superponen y no ocupan sitio.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): MAN-171 a MAN-174. Auditoría de 72 vistas igual que antes; `pruebas.php` 300 de 300.
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz (colores de las secciones y botones).
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-50 parte 3 · Animaciones
- Rama / commit: `feat/E-50-animaciones`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Al pulsar, botones, pestañas, filas, tarjetas y días del calendario se hunden un poco.
  - Ventanas y menú del usuario aparecen con un fundido; al cerrar se quitan al momento.
  - Móvil: una pantalla hija entra desde la derecha, al volver atrás desde la izquierda y una pestaña con un fundido.
    Escritorio: la vista elegida en el menú aparece con un fundido.
  - Tarjetas del inicio en cascada; barras de asistencia del móvil que se llenan y gráfica de anillos que se abre.
  - Esqueletos (silueta gris con brillo) en lugar de «Cargando…» en el dashboard del escritorio y en el inicio,
    educandos, galería e inventario del móvil.
  - «Reducir movimiento» del sistema: ninguna animación ni transición. Al imprimir y en la vista previa de la
    exportación, tampoco.
- Archivos creados o modificados:
  - `public/estilo.css`: sección «ANIMACIONES (E-50)», `--duracion-entrada`, `.boton:active` y bloque de impresión.
  - `public/nucleo/utilidades.js`: `crearEsqueleto()`. `public/nucleo/dashboard.js`: esqueleto al cargar.
  - `public/codigo.js`: clase `vista-entrando` en `<main>` al elegir una vista.
  - `public/movil/movil.js`: dirección de la animación en `pintar()` y `esqueleto()`. `public/movil/inicio.js`,
    `educandos.js`, `galeria.js` e `inventario.js`: esqueleto al cargar.
  - Versiones en los HTML y en `public/sw.js`; documentación en `noteas.md` (§16 y §21), `docs/PLAN-PRUEBAS.md`
    (MAN-167 a MAN-170) y `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Solo CSS y clases puestas por el JavaScript, sin librerías (límite del encargo). Ninguna animación usa
    `forwards`: al acabar no queda nada aplicado (un `transform` que se quedara cambiaría la posición de lo que va
    dentro con `position:fixed`).
  - La gráfica de anillos se anima entera (gira y crece desde el centro): llenar cada trozo por separado complicaría
    `graficas.js` sin ganar mucho.
  - La dirección del móvil se saca del número de pantalla del historial: uno menor es volver atrás.
  - En `@media print` se quitan las animaciones porque la exportación pasa esas reglas a la vista previa: las tarjetas
    con retraso salían transparentes.
  - Los textos de carga pequeños (ventanas de Configuración y de documentos) se quedan como texto.
- Requisitos que cubre (RF/RNF): RNF-06 y RNF-02; módulo de Desarrollo de interfaces.
- Cómo probarlo (pasos): MAN-167 a MAN-170. Prueba con Chrome sin interfaz, en modo normal y con «reducir
  movimiento»: animaciones de cada caso, esqueletos con red lenta y ninguna animación en el modo reducido. Auditoría de
  72 vistas igual que en la parte 2; `pruebas.php` 300 de 300.
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz (animaciones y accesibilidad).
- Pendiente o problemas: con esto se cierra E-50 (falta la revisión del usuario).

## 2026-12-22 · E-50 parte 2 · Pantallas
- Rama / commit: `feat/E-50-pantallas`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Tablas: barra de filtros blanca; filas blancas con una franja de 6 px del color de la sección y el nombre en una
    pastilla de su color (decisión del usuario; antes, la fila entera teñida); icono de ordenar; botón «Datos» con
    una flecha que gira.
  - Dashboard: fichas de pendientes del tutor blancas con la franja de la sección; calendario del trimestre como
    agenda (día grande y franja del color del tipo); flechas redondas.
  - Calendario: el mes en una tarjeta blanca, casillas grises sin borde, días de la semana en mayúsculas, eventos con
    esquinas de 6 px y panel del día en filas con la franja del tipo.
  - Facturas: columnas con franja de 6 px y fondo suave de su estado, nombre en mayúsculas, número en pastilla e
    importe a la derecha; importe de cada factura en peso 900.
  - Ventanas: título en una banda del color del grupo con la pañoleta debajo y la × en un círculo translúcido;
    etiquetas en peso 800; cargos y secciones convocadas en pastillas; «Cancelar» blanco con borde oscuro (decisiones
    del usuario).
  - Móvil: pañoleta bajo la barra, tarjetas del inicio con franja de color, selector «Mes / Próximos» en pastilla y
    etiquetas de sección de color sólido.
  - Iconos en lugar de ↕, ▸ ▾ (también los desplegables de facturas y galería, ahora con CSS), ↑ ↓ de Configuración,
    + ✎ × del inventario, × del inventario del móvil y del instalador, y › de las migas de la galería.
- Archivos creados o modificados:
  - `public/estilo.css`.
  - `public/nucleo/`: `iconos.js` (ordenar, subir, bajar, añadir, editar), `tabla.js` (pastilla, icono de orden, botón
    «Datos»), `configuracion.js` (variables de sección y `textoSobre()`, ↑ ↓), `dashboard.js` (agenda del tutor),
    `calendario.js` y `asistencia-evento.js` (pastilla de sección), `facturas.js` (título de columna), `galeria.js`
    (migas), `inventario.js` (`botonIcono()`).
  - `public/movil/movil.js` (etiqueta de sección) y `public/movil/inventario.js` (×).
  - `public/instalador.js` y `public/instalador.html`: botón × con icono y nombre accesible (antes no tenía).
  - `server/api/superapi.php`: el calendario del trimestre envía también el tipo de cada evento.
  - Idiomas: `instalador.quitar_columna` y `instalador.quitar_foranea` (solo en `es.json`, como el resto del
    instalador); se quita `facturas.titulo_columna`, que ya no se usa (en los tres idiomas).
  - Versiones en los HTML y en `public/sw.js`; documentación en `noteas.md`, `docs/PLAN-PRUEBAS.md` (MAN-163 a
    MAN-166) y `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - El color de la sección pasa a variables (`--color-seccion`, `--color-texto-seccion`) en lugar de un fondo: la misma
    clase sirve para la franja de la fila, la pastilla y las fichas del tutor. El color del texto de la pastilla se
    calcula con la luminancia de WCAG: blanco si llega a 4,5:1, si no, casi negro (Manada y Colonia).
  - La franja de la fila es un `box-shadow` por dentro de la primera celda: con `border-collapse:separate` un borde
    en la fila no se dibuja.
  - El borde de «Cancelar» es un `box-shadow` por dentro: así mide lo mismo que los otros botones.
  - Las columnas de facturas «Pendientes» usaban `--color_secundario`, que es negro si el grupo no elige otro; ahora,
    gris fijo.
  - La exportación no cambia: el calendario tiene sus propios estilos y las tablas exportan el texto de las celdas.
- Requisitos que cubre (RF/RNF): RNF-06 y RNF-02; módulo de Desarrollo de interfaces.
- Cómo probarlo (pasos): MAN-163 a MAN-166. Auditoría de las 72 vistas: 8 avisos de contraste menos (las fichas
  pastel del tutor) y ninguno nuevo; `pruebas.php` 300 de 300.
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz y capturas de las pantallas.
- Pendiente o problemas: parte 3 (animaciones con «reducir movimiento»).

## 2026-12-22 · E-50 parte 1 · Base visual «Ahora + Scout»
- Rama / commit: `feat/E-50-base-visual`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Plan visual: lienzo de diseño con 27 propuestas en cuatro rondas (plano, degradado, cristal, bento, brutalista,
    Material 3, web 2.0, Bootstrap, scout, cuaderno y mezclas). El usuario eligió la 15, «Ahora + Scout»: el estilo de
    ahora con detalles scout.
  - Letra Nunito Sans servida por la propia aplicación, con títulos en peso 900.
  - Iconos SVG propios en lugar de caracteres: menú lateral (en una insignia redonda), pestañas del móvil, botón del
    menú del usuario, × de las ventanas y flechas del calendario, del dashboard, de la agenda del móvil, del visor de
    la galería y de las filas del móvil.
  - Tarjetas del inicio blancas, con sombra y franja de color a la izquierda; botones en pastilla con letra gruesa (los
    mismos colores); campos con borde de 2 px y esquinas de 12 px.
  - Pañoleta en franjas rectas de 24 px, sin separación entre colores, en la cabecera y arriba de cada ventana.
- Archivos creados o modificados:
  - Nuevos: `public/fuentes/NunitoSans.woff2`, `public/fuentes/OFL-NunitoSans.txt` (licencia) y
    `public/nucleo/iconos.js`.
  - `public/estilo.css`: `@font-face`, radios `--radio-campo` y `--radio-tarjeta`, menú, insignias, tarjetas, botones,
    campos, franja de las ventanas y sección «ICONOS (E-50)».
  - `public/nucleo/configuracion.js`: `franjasPanoleta()` a 90° y 24 px.
  - `public/codigo.js`: insignias del menú en `ordenarMenu()`.
  - `public/nucleo/calendario.js`, `dashboard.js`, `galeria.js`, `public/movil/movil.js`, `inicio.js`, `agenda.js`,
    `galeria.js`: los botones de flecha y cierre usan `iconos.ponerEn()`.
  - `public/index.html` (iconos de ☰ y ×, script `iconos.js`), `public/album.html` (script `iconos.js`), versiones en
    los HTML y en `public/sw.js`.
  - Documentación: `noteas.md` (§14, §16 y §21), `docs/PLAN-PRUEBAS.md` (MAN-159 a MAN-162) y `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - La letra va en `public/fuentes/` y no en un servicio externo: la aplicación no pide nada a terceros (privacidad) y
    funciona sin conexión con el service worker. Un solo archivo variable de 31 KB con todos los pesos y los caracteres
    latinos. Licencia SIL OFL, que permite incluirla. Antes se pedía Ubuntu, que nunca se cargaba: solo se veía en
    equipos con Ubuntu instalado.
  - Iconos dibujados en SVG por la aplicación (sin librería de iconos): los caracteres ⌂ ▦ ☺ ▣ ☰ ‹ › × se veían distintos
    en cada sistema. Toman el color del texto (`currentColor`) y llevan `aria-hidden`, porque cada botón ya tenía su
    `aria-label`. El SVG no tiene texto, así que el código que lee `textContent` de los enlaces del menú no cambia.
  - Pañoleta: franjas rectas y sin blanco entre los colores, por decisión del usuario.
  - Colores de las franjas de las tarjetas: amarillo, azul y verde fijos y el cuarto, el del grupo.
- Requisitos que cubre (RF/RNF): RNF-06 (interfaz y accesibilidad) y el módulo de Desarrollo de interfaces.
- Cómo probarlo (pasos): MAN-159 a MAN-162. Comprobado con la auditoría de E-27 (72 vistas; los mismos avisos que al
  cerrar E-27, todos falsos positivos ya revisados) y `pruebas.php` (300 de 300).
- Impacto en la memoria (apartados que habría que revisar): diseño de la interfaz (tipografía, iconos, colores y
  componentes); capturas de pantalla.
- Pendiente o problemas: parte 2 (pantallas una a una y los caracteres que quedan: ↑ ↓ ▸ ↕, × del inventario y del
  instalador, › de las migas) y parte 3 (animaciones).

## 2026-12-22 · E-27 · Revisión de la accesibilidad vista por vista
- Rama / commit: `feat/E-27-revision-vistas`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Revisión automática de 72 vistas (administrador, monitor, tutor, acceso y álbum; escritorio y móvil; claro y
    oscuro) con un script de Chrome sin interfaz: contraste del texto, borde de los campos, foco con teclado, puntero
    y tamaño pulsable. Cada aviso se comprobó después en capturas; los falsos positivos se descartaron.
  - Parte A: en modo oscuro unos 35 tipos de texto salían negros o granates sobre el fondo oscuro. Ahora se leen.
    Excursión, campamento, taller y convivencia tienen colores más oscuros, con 4,5:1 con el texto blanco.
  - Parte B: borde de los campos a 3:1, anillo de foco azul en campos, buscadores y tarjetas de factura, cabeceras
    ordenables con el teclado y mano en casillas, opciones y selectores de archivo y color.
  - Parte C: con pantalla táctil, casillas y opciones de 24 × 24 y su etiqueta con 40 px de alto; en la tabla de
    permisos de los cargos se pulsa toda la celda.
  - Pantalla de acceso: los enlaces del álbum y de la política, uno al lado del otro.
- Archivos creados o modificados:
  - `public/estilo.css`: variables nuevas, reglas de texto, bordes, foco y bloque táctil.
  - `public/nucleo/tabla.js`: cabeceras ordenables con `tabindex`, Intro o espacio y `aria-sort`.
  - `public/nucleo/configuracion.js`: cada casilla de permiso dentro de una etiqueta que llena la celda.
  - `public/login.html`: contenedor `.enlaces-login`.
  - Versiones en los HTML y en `public/sw.js`.
  - Documentación: `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - `configuracion.js` pone `--color_corporativo` y `--color_secundario` en línea en `<html>`, con negro si el grupo no
    elige secundario. Un estilo en línea gana al bloque del modo oscuro, así que esas variables no se pueden aclarar
    allí. Por eso los textos usan variables propias (`--color-texto-suave`, `-corporativo`, `-peligro`, `-exito`,
    `-info`): en claro valen lo mismo que antes y en oscuro se aclaran. El color del grupo se mezcla al 55 % con blanco
    (`color-mix`), así sirve para cualquier color que elija el grupo.
  - `--color-borde-campo` es aparte de `--color_borde`: oscurecer el borde de todas las cajas recargaba la interfaz,
    y el 3:1 solo se exige a los controles.
  - El anillo de foco de los campos pasa del granate (con halo al 20 %, casi invisible en oscuro) al azul de
    `--color-foco`, como el resto de controles. Sobre las cabeceras de tabla, que llevan el color del grupo, el anillo
    es blanco y va por dentro de la celda.
  - Los sectores del gráfico del dashboard siguen siendo pulsables solo con el ratón: la leyenda ya son botones que
    hacen lo mismo con el teclado.
  - Con el dedo, 24 px es el mínimo de WCAG 2.5.8. Donde la casilla tiene etiqueta, la zona pulsable es toda la
    etiqueta (40 px de alto).
- Requisitos que cubre (RF/RNF): RNF-06 (usabilidad y accesibilidad), RNF-02 (móvil).
- Cómo probarlo (pasos):
  1. Recargar con Ctrl+F5 (o cerrar y abrir la aplicación instalada).
  2. Pruebas manuales MAN-154 a MAN-158.
- Impacto en la memoria: 2.6 (RNF-06) y el apartado de interfaz (criterios de color, foco y tamaño en móvil); módulo
  Desarrollo de interfaces (RA4): el método de revisión (script de auditoría con Chrome sin interfaz).
- Pendiente o problemas:
  - Visto bueno del usuario a la apariencia de los botones (aceptación original del encargo).
  - En modo claro solo cambian los colores de cuatro tipos de evento y el foco de los campos (de granate a azul).

## 2026-12-22 · E-41 parte 2 · Álbum de fotos con contraseña
- Rama / commit: `feat/E-41-album-contrasena`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Desde la pantalla de acceso, «Ver el álbum de fotos» lleva a `album.html`. Quien tenga la contraseña del álbum
    (por ejemplo, antiguos miembros sin cuenta) entra tras aceptar un aviso, y solo puede ver y descargar las fotos.
  - Quien ya tiene sesión va a la galería sin contraseña.
  - El administrador abre o cierra el álbum y cambia su contraseña en Configuración → «Álbum de fotos».
  - Límite de 5 contraseñas mal en 15 minutos por IP.
  - Nueva versión de la política de privacidad (pendiente de publicar desde Configuración).
- Archivos creados o modificados:
  - Nuevos: `server/auth/album.php`, `server/api/album.php`, `public/api/album.php`, `public/album.html`,
    `public/album.js`, `server/data/migraciones/2026-12-album-galeria.sql`.
  - Servidor:
    - `server/api/galeria.php`: admite la visita en `listar` y `ver`.
    - `server/auth/registro.php`: entradas sin usuario.
    - `server/api/superapi.php`: tablas nuevas fuera del menú y sin acceso genérico.
    - `server/servicios/salida.php`: sin el hash.
    - `server/data/schema.sql` y `server/data/modelo.json`.
  - Cliente:
    - `public/login.html` y `public/login.js`: el enlace al álbum.
    - `public/nucleo/configuracion.js`: el bloque del álbum.
    - `public/nucleo/utilidades.js`: vuelta a `album.html` cuando la visita caduca.
    - `public/estilo.css`, los idiomas (es, va, en) y las versiones de los HTML y `sw.js`.
  - Pruebas: `server/pruebas/pruebas.php` (ALB-01 a ALB-15), `server/pruebas/reiniciar-ejemplo.php`.
  - Documentación: `noteas.md`, `docs/PERMISOS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - La contraseña se guarda con `password_hash` en `galeria_album`. En `config.php` no puede ir, porque está en el
    repositorio, que es público. Nunca se devuelve: tampoco sale en la copia de `salida.php` ni por la API genérica.
  - La visita va en `$_SESSION['album']`, separada de la cuenta. Como no tiene cargos, ninguna ruta que use
    `exigirUsuario()` la acepta. Solo `galeria.php` la deja pasar, y solo en `listar` y `ver`.
  - Cada cambio de contraseña o cierre del álbum sube `version`. Es la misma idea que el cierre de sesiones de
    E-52, pero con un contador para no depender de la hora.
  - Los fallos se cuentan por IP en la base de datos (`galeria_album_intentos`), sin depender de la sesión, porque
    borrar la cookie no debe reiniciar el contador. Con 5 fallos en la ventana, ni la contraseña buena entra.
  - Las entradas quedan en el registro de accesos sin usuario y con la IP, como el resto de accesos.
  - La política cambia en cuatro apartados:
    - acceso: las familias ven toda la galería, desde la parte 1, y se añade la visita del álbum;
    - galería: quién entra con la contraseña, el aviso y el bloqueo;
    - conservación: las fotos ya no se borran con su actividad;
    - cookies: la misma cookie sirve para la visita.
- Requisitos que cubre (RF/RNF): RF-04 (galería), RNF-03 (seguridad y datos), RNF-02 (móvil), RNF-06.
- Cómo probarlo (pasos):
  1. Aplicar `server/data/migraciones/2026-12-album-galeria.sql`.
  2. Como administrador, en Configuración → «Álbum de fotos», poner una contraseña, marcar «Álbum abierto» y guardar.
  3. Salir. En la pantalla de acceso, «Ver el álbum de fotos»: con la contraseña mal sale un error; con la buena y la
     casilla marcada se ve la galería sin botones de editar, y las fotos se pueden descargar.
  4. Cambiar la contraseña desde otra sesión: la visita vuelve a la entrada con un aviso.
  5. Publicar la versión nueva de la política desde Configuración.
  6. Automáticas: `pruebas.php` 300 de 300, dos veces seguidas; instalador, credenciales y copias, 8 de 8 cada una.
     Se probó en Chromium a 1280 px y 360 px.
- Impacto en la memoria (apartados que habría que revisar):
  - RF-04: el álbum para personas sin cuenta.
  - Seguridad: el hash, el límite de intentos y la sesión aparte.
  - El modelo de datos: las dos tablas nuevas.
  - La tabla de permisos: la visita.
  - La política de privacidad: cuatro apartados cambian.
- Pendiente o problemas:
  - Hay que publicar la versión nueva de la política. Hasta entonces sigue vigente la anterior, que ya no describe
    bien la galería.
  - El límite por IP afecta a todas las personas detrás de la misma red (por ejemplo, la wifi del local). Una vez
    pasados los 15 minutos, se puede volver a intentar.

## 2026-12-22 · E-41 parte 1 · Galería por rondas, con Drive y franjas por evento
- Rama / commit: `feat/E-41-galeria-rondas`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - La galería se ordena por ronda. En cada ronda hay una carpeta por tipo de evento y una carpeta «Drive» para las
    fotos que vienen del Drive del grupo, con sus propias subcarpetas.
  - En un tipo se ven todas sus fotos juntas, en franjas plegables: una por evento y «Sin evento concreto».
  - El formulario de subida pide ronda › tipo › evento (o «Sin evento concreto»), o ronda › Drive › carpeta. Acepta
    varias fotos o, en el Drive, una carpeta entera con subcarpetas, y sube en tandas de 20 con barra de avance.
  - Se pueden seleccionar fotos para moverlas y crear, renombrar, mover y borrar carpetas del Drive.
  - El móvil tiene la misma organización y también puede subir.
- Archivos creados o modificados:
  - Nuevos: `server/data/migraciones/2026-12-galeria-rondas.sql`, `public/nucleo/destino-galeria.js`.
  - Servidor: `server/api/galeria.php` (reescrito), `server/data/almacenamiento.php` (rondas y carpetas nuevas),
    `server/api/superapi.php` (no borra las fotos al borrar un evento; `galeria_carpetas` fuera del menú),
    `server/dominio/Evento.php` (se quita `archivosGaleria`), `server/data/schema.sql`, `server/data/modelo.json`.
  - Cliente: `public/nucleo/galeria.js` y `public/movil/galeria.js` (reescritos), `public/nucleo/datos/galeria.js`,
    `public/estilo.css`, `public/idiomas/es.json`, `va.json`, `en.json`, `public/index.html`, los HTML (versión de
    `estilo.css`) y `public/sw.js`.
  - Pruebas: `server/pruebas/pruebas.php` (GAL-04 y GAL-06 cambian, GAL-12 a GAL-20 nuevas, limpieza de fotos y
    carpetas), `server/pruebas/reiniciar-ejemplo.php` (vacía `galeria_carpetas`).
  - Documentación: `noteas.md`, `docs/PERMISOS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Cada foto guarda su ronda y su tipo, y el evento pasa a ser opcional. Así una foto puede estar en un tipo sin
    evento y sobrevivir al borrado del evento (`ON DELETE SET NULL`).
  - Una foto con tipo está en la carpeta de ese tipo; una sin tipo está en el Drive, en su carpeta o en la raíz.
  - Las carpetas del Drive están en la base de datos (`galeria_carpetas`, con `id_padre`), no en el disco. En el disco,
    las fotos del Drive van todas a `<ronda>/drive/` con nombre aleatorio, y las de un tipo sin evento, a
    `<ronda>/sin-evento-<tipo>/`. Por eso renombrar o mover una carpeta no mueve archivos.
  - La ronda se guarda como el año en que empieza (2026 = 2026-2027). Se admite desde 1950 hasta la ronda del evento
    más lejano.
  - La subida en tandas la hace el cliente: el servidor sigue con su máximo de 20 por petición y valida cada tanda
    entera antes de guardar. Si una tanda falla, se avisa de cuántas fotos se subieron.
  - La carpeta entera usa `webkitdirectory` del navegador (sin librerías). Cada foto envía su ruta en
    `subcarpeta[]` y el servidor crea las carpetas que falten, hasta 6 niveles.
  - Al cambiar el tipo de un evento, sus fotos cambian de tipo (`recolocarFotosEvento`).
  - `subir` sigue aceptando solo `evento`, así que `reiniciar-ejemplo.php` funciona sin cambios.
- Requisitos que cubre (RF/RNF): RF-04 (galería), RNF-03 (todo se comprueba en el servidor), RNF-02 (móvil), RNF-06.
- Cómo probarlo (pasos):
  1. Aplicar `server/data/migraciones/2026-12-galeria-rondas.sql`.
  2. Como monitor, en Galería → «Subir fotos», elegir la ronda actual, «Sábado» y «Sin evento concreto», con varias
     fotos: salen en Sábado, en la franja «Sin evento concreto».
  3. Subir al Drive una carpeta entera con subcarpetas: aparecen las mismas carpetas.
  4. En un tipo, «Seleccionar» y «Mover las elegidas» a otro destino.
  5. En el Drive, crear, renombrar, mover y borrar carpetas.
  6. Como tutor (escritorio y móvil): se ve todo, sin botones de subir.
  7. Automáticas: `pruebas.php` 285 de 285; instalador 8 de 8; credenciales 8 de 8; copias 8 de 8. La migración se
     probó sobre el esquema anterior, dos veces. Se probó en Chromium a 1280 px y en el móvil a 360 px.
- Impacto en la memoria (apartados que habría que revisar):
  - RF-04 y el apartado de la galería: organización por ronda, Drive, subir y mover.
  - El modelo de datos: `galeria_fotos` cambia y aparece `galeria_carpetas`.
  - La tabla de permisos: el tutor ve toda la galería.
  - La política de privacidad: el texto de la galería sigue valiendo, pero lo que dice de quién ve las fotos se revisa
    en la parte 2.
- Pendiente o problemas:
  - Parte 2 (acceso al álbum con contraseña desde el inicio de sesión).
  - Los eventos de `demo.sql` tienen tipos que no están en el catálogo («Campamento», «Taller»…). Sus fotos se ven,
    pero en el formulario no se puede elegir ese tipo, porque solo ofrece los del catálogo. Con eventos creados desde la
    aplicación no pasa.

## 2026-12-22 · E-49 · Escala de diseño común en `estilo.css`
- Rama / commit: `feat/E-49-escala-diseno`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Escala de diseño con nombres al final de `:root`, común a la web y al móvil: letra, espacios, radios, sombras,
    alturas, dos colores que faltaban y duraciones.
  - Unos 830 valores escritos a mano en `estilo.css` pasan a usar la escala: 124 tamaños de letra, 562 espacios, 44
    radios, 32 alturas, 4 sombras, 17 duraciones y 45 colores.
  - `--texto-suave-movil` pasa a ser `--color-texto-suave`, definida en `:root` y en el modo oscuro.
  - No cambia nada visible.
- Archivos creados o modificados: `public/estilo.css`, los cinco HTML (versión de `estilo.css`), `public/sw.js`
  (versión de la caché), `noteas.md` (§16: la escala y sus excepciones), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`.
- Decisiones técnicas y motivo:
  - Nombres aprobados por el usuario: `--letra-*` por tallas (de `2xs` a `8xl`) y `--espacio-*` en pasos de 4 px con
    medios pasos (`--espacio-2` = 8 px, `--espacio-1-5` = 6 px).
  - Solo se sustituye un valor si coincide exactamente con un paso de la escala. Los que no encajan (19 px de letra; 3, 5,
    7, 9, 22 o 25 px de espacio; radios de 3, 5 y 7 px; 54 colores sueltos) se quedan escritos a mano y listados en
    `noteas.md`. Redondearlos ya es un cambio visible, y eso le toca a E-50.
  - La sustitución la hizo un script que no toca los comentarios ni las variables y solo cambia propiedades conocidas.
  - El escritorio sigue usando `--color_secundario` para el texto secundario: pasarlo a `--color-texto-suave`
    cambiaría el modo oscuro, y queda para E-50.
- Requisitos que cubre (RF/RNF): RNF-05 (mantenimiento) y RNF-06.
- Cómo probarlo (pasos):
  1. Recargar la aplicación en el escritorio y en el móvil: todo se ve igual.
  2. Cambiar, por ejemplo, `--espacio-2` en `:root`: se nota en las dos versiones.
  3. Se comprobó en Chromium con 66 vistas (escritorio a 1280 px y móvil a 360 px, claro y oscuro): el estilo calculado de
     todos los elementos y las capturas salen iguales antes y después; con un paso cambiado solo para la prueba, cambian
     todas.
  4. `pruebas.php`: 276 de 276.
- Impacto en la memoria (apartados que habría que revisar): módulo Desarrollo de interfaces (variables CSS y escala de
  diseño) y el apartado de mantenimiento (RNF-05).
- Pendiente o problemas: los valores fuera de la escala se revisan en E-50.

## 2026-12-22 · E-42 · Cargo básico «comité»
- Rama / commit: `feat/E-42-cargo-comite`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Cuarto cargo básico, «Comité» (`comite`), para las familias del comité del grupo. Tiene los mismos permisos que el
    tutor y puede sumar cargos adicionales (por ejemplo, tesorería).
  - Un tutor ya no puede tener cargos adicionales: el servidor responde 400. En el formulario, al marcar «Tutor», los
    cargos adicionales se desmarcan y se desactivan, con una nota.
  - La migración pasa a comité a los tutores que ya tenían algún cargo adicional.
- Archivos creados o modificados:
  - Nuevo: `server/data/migraciones/2026-12-cargo-comite.sql`.
  - Servidor: `server/auth/permisos.php` (`validarRolesUsuario`), `server/api/superapi.php` (datos vencidos),
    `server/data/schema.sql`, `server/data/semillas/roles-permisos.sql`.
  - Cliente: `public/nucleo/formulario.js`, `public/index.html` y `public/sw.js` (versiones), `public/idiomas/es.json`,
    `va.json` y `en.json`.
  - Pruebas y documentos: `server/pruebas/pruebas.php` (COM-01 a COM-05; el usuario «tutor con tesorería» pasa a
    comité), `server/pruebas/reiniciar-ejemplo.php` (el usuario 7 pasa a comité con tesorería), `docs/PERMISOS.md`,
    `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - El código `tutor` queda fijo en `validarRolesUsuario`, como `administrador`. Desde Configuración solo se crean cargos
    adicionales, así que no hace falta una columna nueva en `roles`.
  - La migración copia a comité los permisos que tenga el tutor en ese momento, por si se cambiaron en Configuración.
    Desde entonces se editan por separado.
  - Datos vencidos (decisión del usuario): se ofrece borrar al comité sin cargos adicionales igual que a un tutor.
  - El formulario solo avisa; la regla la comprueba el servidor en altas y ediciones.
- Requisitos que cubre (RF/RNF): RF-01 (usuarios y cargos), RNF-03 (permisos comprobados en el servidor).
- Cómo probarlo (pasos):
  1. Aplicar la migración `2026-12-cargo-comite.sql`.
  2. Como administrador, Usuarios → nuevo: con «Tutor», tesorería no se puede marcar; con «Comité», sí.
  3. Entrar con el usuario 7 de los datos de ejemplo (comité con tesorería): ve sus educandos y todas las facturas.
  4. `server/pruebas/pruebas.php`: 276 de 276.
- Impacto en la memoria (apartados que habría que revisar): análisis de usuarios y roles (cargos básicos: ahora cuatro),
  la tabla de permisos y el diagrama de la base de datos si enumera los cargos.
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-52 (corrección) · El autorrelleno de la contraseña no cuenta como cambio
- Rama / commit: directamente en `main`, a petición del usuario.
- Qué se ha hecho: al salir de Configuración ya no pide confirmar «cambios sin guardar» cuando solo el navegador ha
  rellenado «Contraseña actual» con la contraseña guardada.
- Archivos creados o modificados: `public/nucleo/cambio-contrasena.js`, `public/index.html` y `public/contrasena.html`
  (versión del script), `public/sw.js` (versión de la caché), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: el autorrelleno lanza los mismos eventos `input` y `change` que escribir, así que no se
  pueden distinguir. El campo «Contraseña actual» se marca con `data-sin-cambios`, igual que el alta de un cargo: el
  aviso sale solo si se escribe en «Contraseña nueva» o «Repite la contraseña nueva». Si solo se escribe la actual, no se
  pierde nada al salir. El servidor sigue comprobando la contraseña actual igual que antes.
- Requisitos que cubre (RF/RNF): RNF-06 (usabilidad).
- Cómo probarlo (pasos): con la contraseña guardada en el navegador, entrar en Configuración y salir sin tocar nada: no
  pregunta. Escribir algo en «Contraseña nueva» y salir: pregunta. Se probó en Chromium sin interfaz simulando el
  autorrelleno (antes marcaba la caja; ahora no).
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-36 (parte 2) · Valenciano, inglés y selector de idioma
- Rama / commit: `feat/E-36-idiomas-parte2`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - `public/idiomas/va.json` y `public/idiomas/en.json` completos, con las mismas claves, variables y plurales que
    `es.json`, menos el instalador.
  - Cada usuario elige su idioma en Configuración → «Idioma». La elección se guarda en su cuenta y vale en todos sus
    dispositivos. El administrador elige el idioma por defecto del grupo, que reciben quienes no eligen ninguno.
  - Los errores del servidor y los avisos push salen en el idioma de cada usuario. La pantalla de acceso usa el último
    idioma usado en ese navegador o, si no hay, el del grupo. `<html lang>`, las fechas y los importes siguen al idioma.
- Archivos creados o modificados:
  - Nuevos: `public/idiomas/va.json`, `public/idiomas/en.json`, `server/api/idiomas.php`, `public/api/idiomas.php`,
    `server/data/migraciones/2026-12-idioma-usuarios.sql`.
  - Servidor: `server/idioma/idioma.php`, `server/auth/permisos.php` (idioma en la sesión),
    `server/api/cuenta.php` (`idioma`, `guardar_idioma`), `server/api/superapi.php` (idioma del grupo),
    `server/api/instalar.php`, `server/api/pwa.php`, `server/dominio/PoliticaPrivacidad.php`,
    `server/dominio/Avisos.php`, `server/dominio/AvisosPush.php`, `server/push/enviar-avisos.php`,
    `server/data/schema.sql`, `server/data/modelo.json`.
  - Cliente: `public/nucleo/idioma.js`, `public/nucleo/utilidades.js`, `public/nucleo/configuracion.js`,
    `public/codigo.js`, `public/login.js`, `public/instalador.js`, `public/sw.js`, `public/idiomas/es.json` y los HTML
    (versión de los scripts).
  - Pruebas y documentos: `server/pruebas/pruebas.php` (IDI-04 a IDI-08, PSH-07), `server/pruebas/reiniciar-ejemplo.php`,
    `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - **Tabla aparte (decisión del usuario):** el idioma va en `usuarios_preferencias` y no en una columna de `usuarios`,
    igual que `usuarios_contrasena`. Así no sale en el formulario de usuarios ni en las exportaciones. El encargo decía
    «columna nueva en `usuarios`».
  - El usuario se toma siempre de la sesión. Un código de idioma solo vale si existe su fichero (`^[a-z]{2,3}$`), así que
    no se puede leer otro archivo con `../`.
  - Los idiomas disponibles son los ficheros de `public/idiomas/`. Para quitar el inglés al poner la aplicación en marcha
    basta con borrar `en.json`: quien lo tuviera elegido pasa al idioma del grupo.
  - La política de privacidad se redacta y se publica en el idioma del grupo: es un texto legal con versión, y todos
    aceptan el mismo. El instalador sigue en castellano (decisión de 2026-12-14).
  - Sin sesión, el cliente manda el idioma en la cabecera `X-Ingeriar-Idioma`, para que los errores de la pantalla de
    acceso salgan en ese idioma.
  - Al cambiar de idioma se recarga la página: es más sencillo y seguro que volver a pintar cada vista. Configuración se
    vuelve a abrir sola.
  - Glosario scout aprobado por el usuario (en `ENCARGOS.md`, E-36).
- Requisitos que cubre (RF/RNF): RNF-06, RNF-05, RF-07, RNF-03 (el usuario de la sesión y el código validado).
- Cómo probarlo (pasos):
  1. Aplicar la migración `2026-12-idioma-usuarios.sql`.
  2. Entrar como tutor → Configuración → «Idioma» → Valencià → Guardar: todo sale en valenciano y vuelve a Configuración.
  3. «Salir»: la pantalla de acceso sigue en valenciano.
  4. Como administrador, cambiar el idioma por defecto del grupo y entrar con un usuario sin idioma elegido.
  5. En el móvil, lo mismo desde Más → Configuración.
  6. `server/pruebas/pruebas.php`: 271 de 271.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RNF-06, idiomas), 2.5, 3.x (base de datos: tabla
  `usuarios_preferencias`; API: `cuenta.php` e `idiomas.php`) y el módulo Desarrollo de interfaces (internacionalización
  sin librerías).
- Pendiente o problemas:
  - El usuario debe revisar las traducciones, sobre todo los términos scouts.
  - Los nombres configurables del grupo (secciones, cargos, tipos de evento) y lo que escriben los usuarios no se
    traducen, como decía el encargo.

## 2026-12-22 · E-53 · Avisos push con la aplicación cerrada
- Rama / commit: `feat/E-53-avisos-push`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Los avisos de E-19 llegan también al móvil con la aplicación cerrada. Al activar las notificaciones en «Mis
    preferencias», el dispositivo se suscribe con `PushManager.subscribe()` y la suscripción se guarda en el servidor.
  - Un cron cada 15 minutos calcula los avisos de cada usuario suscrito con `Avisos.php` y le manda los nuevos, una vez
    cada uno. El *service worker* los muestra (evento `push`) y al pulsarlos se abre la aplicación.
- Archivos creados o modificados:
  - Nuevos: `server/dominio/AvisosPush.php`, `server/push/enviar-avisos.php`,
    `server/herramientas/generar-claves-vapid.php`, `server/data/migraciones/2026-12-avisos-push.sql`, `composer.json`,
    `composer.lock`.
  - Servidor: `server/api/cuenta.php` (`push_estado`, `push_suscribir`, `push_anular`), `server/api/superapi.php` (las dos
    tablas nuevas no salen en las entidades), `server/data/schema.sql`, `server/data/modelo.json`,
    `server/data/credenciales.ejemplo.php`, `server/instalacion/Dependencias.php` (`mbstring`, `curl`, `gmp`).
  - Cliente: `public/nucleo/avisos.js`, `public/sw.js`, `public/index.html` (salir da de baja el dispositivo),
    `public/idiomas/es.json` (textos y política de privacidad).
  - Pruebas y documentos: `server/pruebas/pruebas.php` (PSH-01 a PSH-06), `server/pruebas/reiniciar-ejemplo.php`,
    `.gitignore` (`vendor/`), `docs/PWA.md` (§2.4), `docs/DEPENDENCIAS.md` (§2.10), `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - **Librería con Composer (decisión del usuario):** `minishlink/web-push` 11 en lugar del cifrado a mano con `openssl`
    que proponía el encargo. El cifrado RFC 8291 y la firma VAPID son fáciles de hacer mal. Composer se ve en
    Programación multimedia y dispositivos móviles y en Desarrollo de interfaces. Es opcional: sin la librería, sin las
    extensiones o sin las claves, la aplicación sigue con las notificaciones locales de E-19.
  - Cifrado `aes128gcm` (el estándar) puesto de forma explícita, porque la librería usa por defecto el borrador antiguo.
  - Solo *endpoints* `https` de los servicios de push de Google, Mozilla, Apple y Microsoft, para evitar SSRF.
  - Al suscribirse, lo que el usuario ya tiene se da por enviado. Un dispositivo es de una sola cuenta (huella SHA-256 del
    *endpoint*). Al salir se da de baja. Las caducadas (404/410) se borran; con otros errores se reintenta.
  - Con push activo, el dispositivo no muestra además las notificaciones locales, para que no salgan dos veces.
- Requisitos que cubre (RF/RNF): RF-03, RNF-06 y RNF-03 (privacidad: los textos no nombran al educando y el contenido va
  cifrado hasta el dispositivo).
- Cómo probarlo (pasos):
  - Servidor: `composer install --no-dev`, claves con `generar-claves-vapid.php` en `credenciales.php` y la migración
    (`docs/DEPENDENCIAS.md` §2.10).
  - En el móvil: MAN-132 a MAN-134. Activar las notificaciones, cerrar la aplicación y ejecutar
    `php server/push/enviar-avisos.php --probar=<correo>`.
  - Automáticas: `pruebas.php` 265 de 265; instalador 8 de 8; credenciales y dependencias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar):
  - Tecnologías: primera librería externa, con Composer y su motivo.
  - Desarrollo móvil (RA2): avisos con la aplicación cerrada.
  - Base de datos: `suscripciones_push` y `avisos_enviados`.
  - Seguridad: la lista de servicios permitidos contra SSRF y las claves VAPID fuera del repositorio.
  - Despliegue: el cron nuevo.
  - Privacidad: el aviso pasa cifrado por el servicio de push del navegador.
- Pendiente o problemas:
  - El envío real solo se puede probar en el móvil: las pruebas automáticas usan un enviador falso.
  - En el servidor real hace falta HTTPS.
  - Hay que publicar la versión nueva de la política de privacidad.

## 2026-12-22 · E-19 · Reintento de las respuestas pendientes al volver a la aplicación
- Rama / commit: `feat/E-19-reintento-cola`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho: las respuestas de asistencia hechas sin conexión también se envían al volver a la aplicación
  (desbloquear el teléfono, cambiar de pestaña), no solo al abrirla y cuando vuelve la red.
- Archivos creados o modificados: `public/nucleo/pwa.js` (`vigilarCola`), versión de `pwa.js` en los cuatro HTML,
  `docs/PWA.md` (§2.2) y `noteas.md` (diario).
- Decisiones técnicas y motivo: al probarlo en el móvil por USB, con el cable desconectado el teléfono seguía con wifi y
  no llegaba ningún evento `online` al reconectar. Pasa igual si se cae el servidor. Se reintenta con
  `visibilitychange`, y solo si hay respuestas pendientes.
- Requisitos que cubre: RNF-01 (disponibilidad), RF-03.
- Cómo probarlo: MAN-126 desconectando el cable USB en lugar de usar el modo avión; al reconectar
  (`adb reverse tcp:8080 tcp:80`), salir de la aplicación y volver a ella: la respuesta se envía sin pulsar «Actualizar».
- Impacto en la memoria: ninguno nuevo (mismo apartado de E-19).
- Pendiente o problemas: ninguno.

## 2026-12-22 · E-19 · Aplicación instalable para el móvil (PWA)
- Rama / commit: `feat/E-19-pwa` (cinco commits, E-19 1/5 a 5/5), fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Ingeriar se instala en el móvil como aplicación. El icono es la pañoleta con los colores del grupo y se abre a
    pantalla completa.
  - Sin conexión, abre con los últimos datos guardados y avisa de su hora. Las respuestas de asistencia hechas sin
    conexión se envían al volver.
  - La cámara se ofrece al entregar documentos. El móvil vibra al confirmar, comparte la lista de material y abre el
    lugar del evento en el mapa.
  - Siete tipos de aviso, calculados en el servidor según los permisos, con su pantalla, notificaciones del dispositivo
    y elección en «Mis preferencias».
- Archivos creados o modificados:
  - Nuevos:
    - `docs/PWA.md`: evaluación PWA, nativa e híbrida, detección de capacidades y cómo probarla (RA1);
    - `public/sw.js`, `public/nucleo/pwa.js`, `public/nucleo/cola-respuestas.js` y `public/nucleo/avisos.js`;
    - `server/api/pwa.php` y `public/api/pwa.php` (manifiesto e iconos);
    - `server/dominio/IconoAplicacion.php` (PNG en PHP puro) y `server/dominio/Avisos.php`;
    - `server/data/migraciones/2026-12-avisos.sql` (tabla `usuarios_avisos`).
  - `server/data/schema.sql` y `server/data/modelo.json`: tabla `usuarios_avisos`.
  - `server/api/superapi.php`: ruta `avisos`. Además, `usuarios_contrasena` (E-52) y `usuarios_avisos` dejan de salir
    en el menú de tablas: la primera aparecía por error.
  - `server/api/cuenta.php`: acciones `avisos` y `guardar_avisos`.
  - Cliente:
    - `public/nucleo/utilidades.js`: mensaje propio sin conexión; los errores llevan `sinConexion` o el estado HTTP;
      `obtenerJson` detecta las copias guardadas;
    - `public/nucleo/datos/eventos.js`: encola sin conexión y aplica lo pendiente;
    - `public/codigo.js`: cola, avisos, «Instalar» y `abrirAviso()`;
    - `public/nucleo/configuracion.js`: apartado de avisos en «Mis preferencias»;
    - `public/nucleo/documentos.js`: tipos de imagen en el selector, para la cámara;
    - `public/movil/agenda.js`: vibración y enlace al mapa;
    - `public/movil/inventario.js`: vibración y «Compartir»;
    - `public/login.js` y `index.html`: borran los datos guardados.
  - `public/estilo.css`: sección «APLICACIÓN INSTALABLE (E-19)».
  - `public/idiomas/es.json`: grupos `pwa` y `avisos`, y la política de privacidad («Cookies y datos guardados en el
    dispositivo»).
  - Los cuatro HTML: manifiesto, `apple-touch-icon`, `pwa.js` y las versiones nuevas.
  - `server/pruebas/pruebas.php` (AVI-01 a AVI-08) y `server/pruebas/reiniciar-ejemplo.php` (vacía `usuarios_avisos`).
  - Documentación: `noteas.md` (§5, §10, §12, §14, §17 y diario), `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md` (E-19, E-53
    nuevo y orden) y `docs/DEPENDENCIAS.md` (HTTPS).
- Decisiones técnicas y motivo:
  - Sin tecnologías nuevas: solo APIs del navegador (*service worker*, Cache API, IndexedDB, Notification, Web Share,
    Vibration) y PHP con sus extensiones de siempre.
  - **Manifiesto e iconos en PHP.** Así llevan el nombre y los colores de Configuración. El icono se dibuja sin `gd`,
    que no es una dependencia del servidor.
  - **Lista cerrada de lecturas guardadas.** Solo se guardan lecturas que el usuario ya ve, con su hora, y se borran al
    salir. Nunca documentos, fotos ni facturas.
  - **Cola sin conexión.** Solo un rechazo del servidor (4xx) quita una respuesta de la cola. Si no hay red, la sesión
    ha caducado o el servidor falla, la respuesta espera.
  - **Cámara sin `capture`.** El atributo abriría solo la cámara y no dejaría elegir un PDF.
  - **Avisos calculados, no guardados.** Cada uno tiene un id estable para no notificarlo dos veces, y los textos no
    nombran al educando: así E-53 los podrá enviar a la pantalla bloqueada.
  - `iconv_strlen` y no `mb_strlen`: `mbstring` no está entre las dependencias (lo encontró AVI-05).
- Requisitos que cubre:
  - RNF-02 (compatibilidad), RNF-06 (usabilidad), RNF-01 (disponibilidad sin conexión), RF-03 (eventos y asistencia),
    RF-05 (facturas, avisos) y RNF-03 (privacidad de lo guardado).
  - Programación multimedia y dispositivos móviles: RA1 (`docs/PWA.md`) y RA2.
- Cómo probarlo:
  1. Aplicar `server/data/migraciones/2026-12-avisos.sql` en la base.
  2. `pruebas.php`: 259 de 259. Instalador: 8 de 8.
  3. En Chrome: Herramientas → Application (manifiesto, *service worker*, Cache Storage, IndexedDB) y Network →
     Offline.
  4. En Android por USB con `chrome://inspect` (`docs/PWA.md` §4): MAN-123 a MAN-131.
- Impacto en la memoria:
  - Programación multimedia y dispositivos móviles: evaluación de tecnologías (`docs/PWA.md` §1 y §3) y desarrollo (§2).
  - Diseño de la interfaz móvil, base de datos (`usuarios_avisos`), API, seguridad y privacidad (datos en el
    dispositivo) y plan de pruebas.
- Pendiente o problemas:
  - Sin probar en un teléfono de verdad (solo en Chromium sin interfaz, por el protocolo de depuración). Las
    notificaciones no se pueden probar ahí: MAN-130.
  - Falta publicar la versión nueva de la política de privacidad. Los avisos con la aplicación cerrada son E-53.

## 2026-12-22 · E-30 · Dependencias y requisitos del servidor
- Rama / commit: `feat/E-30-dependencias`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - Documento nuevo `docs/DEPENDENCIAS.md`, con todo lo que hay que instalar y configurar en un Ubuntu limpio y una lista
    de comprobación del primer arranque. La lista sale del código, no de memoria.
  - El instalador avisa de todo lo que falte en el servidor (antes solo de `php-zip`) y no deja instalar si falta algo
    obligatorio.
  - Un script de terminal comprueba lo mismo y además la conexión con MySQL.
- Archivos creados o modificados:
  - Nuevos:
    - `docs/DEPENDENCIAS.md`;
    - `server/instalacion/Dependencias.php`: extensiones con su paquete, programas externos y carpetas que tienen que
      ser escribibles;
    - `server/herramientas/comprobar-servidor.php`.
  - `server/api/instalar.php`: `estado` devuelve `dependencias` solo a quien puede instalar; sin `pdo_mysql` avisa sin
    consultar la base; `exigirAcceso()` no deja instalar si falta algo obligatorio.
  - `public/instalador.js`: la lista de lo que falta, en la pantalla de inicio del instalador.
  - `public/estilo.css`: `.lista-dependencias`. `public/idiomas/es.json`: textos `instalador.dependencia*` y
    `errores.instalador.dependencias`; se retira `instalador.falta_zip`.
  - Versiones de los scripts y estilos en los HTML.
  - `server/pruebas/pruebas-credenciales.php` (DEP-01 y DEP-02) y `server/pruebas/pruebas-instalador.php` (INI-08, e
    INI-07 ampliada).
  - `noteas.md` (§5, §6, §17, §20 y diario), `docs/PLAN-PRUEBAS.md` y `docs/ENCARGOS.md` (E-30, y en E-19 la confirmación
    del profesor de que la PWA sirve para los RA1 y RA2).
- Decisiones técnicas y motivo:
  - Las extensiones que trae `php-common` también se comprueban: se pueden desactivar en `php.ini`. Con `php -n`, que
    carga PHP sin extensiones, faltan `fileinfo`, `iconv`, `ctype` y `phar` además de `pdo_mysql`.
  - Los programas se buscan en el PATH igual que los encuentra `proc_open()`, sin ejecutar nada.
  - Los detalles del servidor solo se dan a quien puede instalar: con la aplicación en uso y sin sesión de
    administrador, `dependencias` vale `null`.
  - En el documento se recomienda `credenciales.php` antes que `SetEnv`: el cron de las copias no ve las variables de
    Apache.
- Requisitos que cubre: RNF-05 (mantenimiento y despliegue), RNF-01 (disponibilidad) y RNF-04 (copias).
- Cómo probarlo:
  1. `php server/pruebas/pruebas-credenciales.php`: 8 de 8.
  2. `sudo -u www-data php server/herramientas/comprobar-servidor.php` en la instalación local.
  3. Abrir `instalador.html`: sin avisos si no falta nada.
  4. Pruebas del instalador: 8 de 8.
- Impacto en la memoria: implantación y despliegue (requisitos del servidor y pasos de instalación) y plan de pruebas.
  Para el apartado de Programación multimedia: la PWA (E-19) queda confirmada para los RA1 y RA2.
- Pendiente o problemas: `pruebas.php` no se ha vuelto a pasar entero, porque el cambio solo toca el instalador. No se
  ha probado en un Ubuntu limpio de verdad: solo en este equipo y con `php -n`.

## 2026-12-22 · E-52 · Cambio de contraseña por el propio usuario
- Rama / commit: `feat/E-52-cambio-contrasena`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - La contraseña que pone el administrador al crear una cuenta o al cambiarla es provisional. Al entrar, el usuario va a
    una pantalla de cambio y el servidor no le deja hacer nada más hasta que la cambia.
  - Cada usuario cambia la suya cuando quiere en Configuración → «Mis preferencias», que ahora ven todos.
  - Al cambiarla se cierran sus demás sesiones abiertas, pero no la sesión desde la que se cambia, y el cambio queda en el
    registro de accesos.
- Archivos creados o modificados:
  - Nuevos:
    - `server/data/migraciones/2026-12-cambio-contrasena.sql` y `server/dominio/ContrasenaUsuario.php`;
    - `server/api/cuenta.php` y `public/api/cuenta.php`;
    - `public/contrasena.html` y `public/contrasena.js`;
    - `public/nucleo/cambio-contrasena.js`.
  - `server/data/schema.sql` y `server/data/modelo.json`: tabla `usuarios_contrasena`.
  - `server/auth/permisos.php`: `exigirUsuario()` cierra las sesiones anteriores al último cambio (401) y bloquea con la
    contraseña provisional (403). El nuevo parámetro `$exigirContrasena` lo pone a `false` solo `api/cuenta.php`.
  - `server/api/login.php`: guarda la hora de entrada en la sesión y responde `contrasena_provisional`.
  - `server/api/superapi.php`: al crear o editar un usuario con contraseña, la marca como provisional. Si es la cuenta del
    propio administrador, la marca como definitiva. En los dos casos, al editar queda en el registro.
  - `server/api/instalar.php`: con la contraseña provisional tampoco se reinstala.
  - `public/nucleo/utilidades.js`, `public/login.js`, `public/nucleo/configuracion.js` y `public/codigo.js`: redirecciones,
    «Mis preferencias» y el botón Configuración para todos.
  - `public/estilo.css`: sección «Cambio de contraseña (E-52)». `public/idiomas/es.json`: textos nuevos y la política de
    privacidad ampliada (los datos de la cuenta, el registro y quién ve qué).
  - Las páginas `.html` llevan las versiones nuevas de los scripts y estilos.
  - `server/pruebas/pruebas.php`: CTR-01 a CTR-12.
  - `server/pruebas/comun-ejemplo.php`: `Cliente::entrar()` quita la marca a las cuentas de ejemplo.
  - `server/pruebas/reiniciar-ejemplo.php`: vacía la tabla nueva.
  - `noteas.md`, `docs/PLAN-PRUEBAS.md` (CTR-01 a CTR-12 y MAN-119 a MAN-122) y `docs/ENCARGOS.md` (E-52 y E-36).
- Decisiones técnicas y motivo:
  - Tabla aparte `usuarios_contrasena` y no columnas en `usuarios` (aprobado por el usuario). La tabla de usuarios es
    genérica: se pinta, se edita y se exporta columna a columna, y estos datos internos aparecerían en todos esos sitios.
    Sin fila, la contraseña no es provisional, así que la migración no marca a nadie (decisión del usuario).
  - Cerrar las demás sesiones sin recorrerlas: PHP guarda cada sesión en un fichero y no se pueden listar. Por eso la
    sesión guarda su hora de entrada, y `exigirUsuario()`, que ya recarga los permisos en cada petición, cierra la que
    empezó antes del último cambio. La sesión que hace el cambio se renueva (`session_regenerate_id`). La fecha se lee
    con `UNIX_TIMESTAMP()`, para que se compare bien con `time()` aunque MySQL y PHP tengan distinta zona horaria.
  - El orden de los bloqueos es primero la contraseña y después la política. Así nadie acepta la política de una cuenta
    que todavía tiene la contraseña provisional.
  - Una contraseña actual incorrecta responde 400 y no 401, para que el cliente no dé la sesión por cerrada.
  - El administrador que se cambia su propia contraseña desde la tabla de usuarios no queda con contraseña provisional:
    la ha elegido él.
- Requisitos que cubre: RF-01 (usuarios), RF-07 (configuración) y RNF-03 (seguridad).
- Cómo probarlo:
  1. Aplicar la migración (ya hecho en la base local).
  2. Como administrador, crear un usuario y entrar con él: va a «Cambiar la contraseña». Probar los errores y cambiarla.
  3. Con dos sesiones abiertas, cambiarla en «Mis preferencias»: la otra vuelve al acceso con un aviso.
  4. Entrar como tutor: Configuración solo muestra «Mis preferencias».
  5. `pruebas.php` contra una base de pruebas: 251 de 251.
- Impacto en la memoria: requisitos (RF-01: cambio de contraseña y contraseña provisional), seguridad (cierre de sesiones
  y registro), modelo de datos (tabla nueva), configuración («Mis preferencias») y plan de pruebas.
- Pendiente o problemas:
  - Falta la prueba manual en el navegador y en el móvil (MAN-119 a MAN-122).
  - La versión nueva de la política de privacidad, con el texto ampliado, la tiene que publicar el administrador desde
    Configuración.

## 2026-12-22 · E-10 · Credenciales fuera del código
- Rama / commit: `feat/E-10-credenciales-locales`, fusionada en `main` el 2026-12-22.
- Qué se ha hecho:
  - La contraseña de MySQL ya no está escrita en el código. Estaba en cuatro sitios: `database.php`, las copias de
    seguridad, la restauración y sus pruebas.
  - Los datos del servidor se leen con una sola función, `variableEntorno()`. Busca en la variable de entorno, después
    en el `SetEnv` de Apache y, al final, en un fichero local `server/data/credenciales.php`, que no se sube al
    repositorio.
  - Sin contraseña configurada, la aplicación y los scripts paran con un mensaje que dice dónde ponerla.
  - Se ha revisado el repositorio: no hay más claves ni datos reales.
- Archivos creados o modificados:
  - Nuevos: `server/data/variables.php` (`variableEntorno()` y `contrasenaBaseDatos()`),
    `server/data/credenciales.ejemplo.php` (plantilla) y `server/pruebas/pruebas-credenciales.php` (CRE-01 a CRE-06).
  - `server/data/database.php`: usa `variables.php`, sin contraseña por defecto.
  - `server/copias/comun-copias.php`: quita su copia de `variableEntorno()`. Lee la contraseña antes de crear el
    fichero temporal de opciones de MySQL, para que no quede sin borrar si falta.
  - `server/copias/restaurar.php` y `server/pruebas/pruebas-copias.php`: `contrasenaBaseDatos()`.
  - `server/api/instalar.php`: el nombre de la base y el token del instalador también se leen con `variableEntorno()`.
  - `.gitignore` (`server/data/credenciales.php`).
  - `public/idiomas/es.json`: `errores.base_datos.sin_contrasena` e `instalador.base_ayuda` citan `credenciales.php`.
  - `noteas.md` (§5, §6, §8, §19, §20 y diario), `docs/PLAN-PRUEBAS.md` y `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Fichero local además de la variable de entorno (decisión del usuario). El encargo se revirtió porque sin la
    contraseña escrita en el código la instalación local dejaba de conectarse. Con `credenciales.php` sigue funcionando
    sin tocar el VirtualHost, y en un servidor real se puede seguir usando `SetEnv`.
  - Si los dos definen lo mismo, manda la variable de entorno, para que el cron o la terminal puedan apuntar a otra base
    (pruebas) sin editar el fichero.
  - El fichero es PHP (`return [...]`) y no JSON ni `.ini`. Está fuera de `public/` y, aunque se sirviera por error,
    PHP lo ejecutaría y no mostraría su contenido.
  - El instalador no escribe `credenciales.php`: no pide los datos de MySQL (los toma del servidor) y así PHP no
    necesita permiso de escritura en `server/data/` para eso.
- Requisitos que cubre: RNF-03 (seguridad y datos) y RNF-05 (mantenimiento y despliegue).
- Cómo probarlo:
  1. `php server/pruebas/pruebas-credenciales.php`: 6 de 6.
  2. Sin `SetEnv` ni `credenciales.php`, abrir la aplicación: sale el mensaje de configuración.
  3. Copiar `credenciales.ejemplo.php` como `credenciales.php` con la contraseña real: la aplicación entra.
  4. `git status` no muestra `credenciales.php`.
- Impacto en la memoria: despliegue y configuración del servidor (cómo se configuran las credenciales), seguridad
  (ninguna credencial en el repositorio) y plan de pruebas (batería CRE).
- Pendiente o problemas:
  - La contraseña antigua sigue en el historial público de git: hay que cambiarla en MySQL en cualquier servidor que la
    haya usado, incluida la instalación local.
  - `pruebas.php` y `pruebas-copias.php` no se han vuelto a ejecutar contra la base de pruebas. Leen la conexión por el
    mismo camino ya probado en CRE-01 a CRE-04.

## 2026-12-22 · E-51 · Marcar lo cogido de las listas y Atrás cierra las ventanas
- Rama / commit: `feat/E-51-inventario-movil` (sin fusionar).
- Qué se ha hecho:
  - Las listas de material de una salida se rellenan entre todos, en la web y en el móvil. Se marca cada «coger N de tal
    ubicación» y cada compra, y queda quién lo marcó. Arriba de la lista y en cada tarjeta se ve «Recogido N de M».
  - Las plantillas no se marcan. De una plantilla sale una lista de una salida, que se edita, se marca y se puede
    guardar como plantilla nueva, también desde el móvil.
  - Imprimir sigue en las dos versiones, y lo ya marcado sale con ☑.
  - En el móvil, Atrás con una ventana abierta (formulario, mover, documentación o vista previa) solo la cierra.
- Archivos creados o modificados:
  - `server/api/inventario.php`: acción `marcar_lista`; `guardar_lista` conserva las marcas que siguen valiendo; funciones
    `tomasValidas`, `clavesDeLista` y `recogidaValida`.
  - `server/pruebas/pruebas.php`: INV-16 a INV-21.
  - `public/nucleo/datos/inventario.js`: claves, `marca`, `marcables`, `progreso` y `marcar`. Con marcas, el reparto
    no se recalcula.
  - `public/nucleo/inventario.js`: casillas en el editor de la lista, progreso en las tarjetas, ☑ al imprimir e
    `informeLista()` separado de `imprimir()`.
  - `public/movil/inventario.js`: filas que se marcan, progreso, «Guardar como plantilla» e imprimir en una pestaña.
  - `public/movil/movil.js`: `vigilarVentana`, `hayVentana` y `cerrarVentanas`.
  - `public/estilo.css`, `public/idiomas/es.json` y `public/index.html`.
- Decisiones técnicas y motivo:
  - Las marcas van en la propia lista (`recogida` en `listas.json`), sin migración. Cada marca es una petición propia
    dentro del bloqueo del fichero, así dos monitores no se pisan. `guardar_lista` no acepta marcas del cliente: conserva
    las del servidor que siguen valiendo.
  - La primera marca fija el reparto que ve quien marca (el servidor comprueba que no se coja más de lo que hay ni de lo
    que se necesita). Así, aunque alguien mueva material durante la recogida, todos ven «coger N de tal sitio» igual.
  - Con cambios sin guardar en la lista no se marca: primero hay que guardarlos o descartarlos.
  - Las marcas de los demás se ven al entrar en la lista y, en el móvil, al volver a la aplicación (`visibilitychange`).
    No se pregunta al servidor cada cierto tiempo.
  - La clave de una compra lleva el nombre tal como se guarda: el PHP del servidor de pruebas no tiene `mbstring`, y no
    hace falta pasar a minúsculas.
  - En el móvil se imprime abriendo el documento en una pestaña que pide imprimir al cargarse: imprimir un marco oculto
    no funciona igual en todos los navegadores del móvil.
  - Atrás: cada ventana abierta (`#modal-formulario` o un `<dialog>`) es un paso del historial. Si se cierra sola, ese
    paso se quita, así Atrás nunca hay que pulsarlo dos veces.
- Requisitos que cubre (RF/RNF): RF-06, RNF-02, RNF-03 (permiso comprobado en el servidor) y RNF-06.
- Cómo probarlo (pasos):
  - MAN-117 y MAN-118, y MAN-105 actualizado (Atrás).
  - Pruebas automáticas: 239 de 239 (con INV-16 a INV-21), instalador 7 de 7 y copias 8 de 8.
  - Recorrido en Chromium con dos monitores a la vez en el móvil (360 y 390 px) y un tercero en la web:
    - cada uno marca, el otro lo ve al volver a la aplicación, y la web muestra las casillas marcadas con «por» quién;
    - con un cambio sin guardar en la web, marcar avisa y no cambia;
    - en el móvil, con cambios sin guardar no hay casillas;
    - «Guardar como plantilla» crea una plantilla sin casillas;
    - el documento impreso lleva ☑ en lo marcado;
    - en modo oscuro se lee todo.

    Atrás cierra solo la ventana en todos estos casos, y después vuelve una sola pantalla atrás:
    - formulario del material abierto, cerrado con Cancelar, con Guardar y con Escape;
    - cuadro de mover;
    - formulario de un evento.

    Imprimir no abre ventana en el móvil. El visor de fotos sigue igual. Sin errores en la consola.
  - Escritorio a 1280 px igual que en `main`, salvo el «Recogido N de M» de la tarjeta de una lista marcada.
- Impacto en la memoria (apartados que habría que revisar): modelo de datos JSON del inventario (`recogida`), RF-06 (el
  inventario pasa a ser colaborativo), 2.5 (capturas) y Desarrollo de interfaces (historial con ventanas).
- Pendiente o problemas: falta probar en un móvil real que imprimir desde la pestaña funciona en Chrome de Android y en
  Safari de iPhone (MAN-118).

## 2026-12-22 · E-51 · Inventario en el móvil
- Rama / commit: `feat/E-51-inventario-movil` (sin fusionar). Sin cambios en el servidor ni en los JSON del inventario.
- Qué se ha hecho: el inventario tiene pantallas propias en la versión móvil, sin tablas ni plano, y no hay que
  desplazarse de lado:
  - el árbol de ubicaciones se recorre por niveles y Atrás sube un nivel;
  - un buscador dice cuánto hay de cada material y dónde, un sitio por línea;
  - cada material tiene su ficha, con «Mover» en cada sitio;
  - las listas de material salen agrupadas por ubicación, para recogerlas en el trastero, con lo que hay que comprar
    al final y un editor sencillo.

  La lógica que estaba dentro de la vista de escritorio pasa a una capa de datos, que usan las dos.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/datos/inventario.js` (`IngeriarDatosInventario`) y `public/movil/inventario.js`
    (`IngeriarMovilInventario`).
  - `public/nucleo/inventario.js`: usa la capa de datos (`datos`) en lugar de sus propios datos y cálculos. Con la
    opción nueva `alCambiar`, sus formularios repintan otra pantalla.
  - `public/movil/movil.js`: `vistasPropias` (vistas de «Más» con pantalla propia), títulos que pueden ser una
    función (se actualizan al renombrar) y `pantallaActual()`.
  - `public/codigo.js`, `public/estilo.css` (subsección «Inventario» de la interfaz móvil), `public/idiomas/es.json`
    y `public/index.html`.
- Decisiones técnicas y motivo:
  - Una pantalla por nivel en lugar de un árbol con sangrías, por decisión del usuario: en el móvil las sangrías se
    comen el ancho, y Atrás sube un nivel de forma natural.
  - Para no duplicar los formularios, el móvil usa una segunda instancia de `IngeriarInventario` con `alCambiar`,
    compartiendo la capa de datos. Mover se hace eligiendo el destino de una lista, porque no se puede arrastrar.
  - Las listas se editan sobre una copia. Al volver con Atrás sin guardar se conserva como borrador y la lista avisa
    con «Guardar» y «Descartar». No se bloquea Atrás, porque el botón del teléfono no se puede cancelar.
  - En el móvil no hay plano, exportación, impresión ni reparto eligiendo la ubicación: siguen en el escritorio.
  - No hay marcas de «ya cogido»: el usuario no lo ha decidido todavía (ver Pendiente).
- Requisitos que cubre (RF/RNF): RF-06, RNF-02 y RNF-06.
- Cómo probarlo (pasos):
  - MAN-115 y MAN-116.
  - Recorrido en Chromium con emulación táctil, con el administrador y el monitor a 360 px y el monitor con tesorería a
    390 px en oscuro:
    - entrar en dos niveles;
    - buscar con y sin resultados;
    - crear, renombrar y borrar una ubicación;
    - crear, mover y borrar un material;
    - comprobar que Atrás cierra el formulario abierto y vuelve atrás;
    - abrir una lista, editarla y volver sin guardar (sale el aviso), descartar, guardar y deshacer;
    - usar una plantilla para una salida y borrarla, y crear y borrar una lista nueva.

    Sin errores, sin desplazamiento lateral y todo lo pulsable con al menos 40 px. El tutor no lo ve: no tiene permiso
    de inventario.
  - Escritorio a 1280 px: las 18 capturas son iguales que en `main`. Incluyen tabla, plano, listas y editor del
    inventario. La única diferencia es una línea de 3 px en el borde del selector de exportar del dashboard, que
    también cambia entre dos ejecuciones.
  - Pruebas automáticas: 233 de 233, 7 de 7 y 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (capturas del inventario en el móvil), 2.6 y el
  módulo de Desarrollo de interfaces (otra vista sobre la capa de datos).
- Pendiente o problemas: las marcas de lo cogido y que Atrás solo cierre la ventana se resolvieron después, en la
  entrada de arriba.

## 2026-12-22 · E-48 · Bajas plegadas y la Agenda empieza en el mes
- Rama / commit: `feat/E-48-movil-capas` (sin fusionar). Sin cambios en el servidor.
- Qué se ha hecho:
  - En Educandos del móvil, los educandos de baja van en un desplegable cerrado al final, «Educandos dados de baja (N)»,
    como la tabla plegable de la web. El contador de arriba cuenta solo los activos.
  - La Agenda del móvil se abre en «Mes». La lista pasa a ser la segunda opción y se llama «Próximos».
- Archivos creados o modificados: `public/movil/educandos.js`, `public/movil/agenda.js`, `public/estilo.css` (subsección
  Educandos de la interfaz móvil), `public/idiomas/es.json` (`movil.proximos` sustituye a `movil.lista`) y
  `public/index.html`.
- Decisiones técnicas y motivo:
  - El desplegable es un `<details>`, como en la web, así que se abre con el teclado sin código propio. Recuerda si estaba
    abierto al volver de una ficha.
  - El buscador y los botones de sección filtran también las bajas. Si lo buscado solo está entre las bajas, el
    desplegable se abre; si no hay ninguna que coincida, no sale.
  - Se mantiene «Próximos» porque enseña lo que viene aunque sea del mes siguiente, algo que el mes no muestra.
    La vista elegida se recuerda mientras la página siga abierta.
- Requisitos que cubre (RF/RNF): RF-02, RF-03 y RNF-02.
- Cómo probarlo (pasos):
  - MAN-112 y MAN-113, actualizados.
  - Recorrido en Chromium a 360 y 390 px, en claro y en oscuro, con el administrador, el monitor, el monitor con
    tesorería, el tutor 4 y el tutor 6 (con dos hijos de baja). Comprueba:
    - entre los 31 educandos, los 2 de baja salen plegados al final;
    - al buscar uno de baja se abre el desplegable;
    - una sección sin bajas oculta el desplegable;
    - Enter abre y cierra el desplegable;
    - la Agenda se abre en «Mes» y recuerda «Próximos»;
    - no hay desbordes ni errores, y todo lo pulsable mide al menos 40 px.
  - El tutor 6 no ve a sus hijos de baja porque el servidor no se los envía, igual que en la web.
  - Escritorio igual que en `main`.
  - Pruebas automáticas: 233 de 233, 7 de 7 y 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (capturas de Educandos y de la Agenda en el móvil).
- Pendiente o problemas: se añaden E-49 (escala de diseño común) y E-50 (mejora visual y animaciones al final).

## 2026-12-22 · E-48 · Mejoras de la interfaz móvil tras probarla en el teléfono
- Rama / commit: `feat/E-48-movil-capas` (sin fusionar), commit `3390c4f`. Sin cambios en el servidor.
- Qué se ha hecho: tras la prueba en un móvil real, el usuario pidió cinco cambios:
  - Inicio junta los datos del dashboard: pendientes del tutor, próximas actividades en tarjetas, asistencia de los
    próximos eventos con una barra por sección (monitor), facturas por revisar y por pagar (tesorería) y próximos eventos.
    Desaparece «Ver el panel completo».
  - En la vista de mes de la Agenda se ven todos los eventos del mes. Al tocar un día solo se ven los suyos y, al tocarlo
    otra vez, se desmarca, como en el calendario de escritorio.
  - Educandos y Asistencia llevan el color de cada sección en la franja de la fila, en una etiqueta y en los botones de
    sección. La lista se ordena por sección y por edad (de menor a mayor), y los educandos de baja van al final.
  - Cabecera nueva: a la izquierda, Atrás o el logo; en el centro, el título con el nombre del grupo debajo; a la derecha,
    la cuenta con su desplegable, como en la web (perfil, Configuración, Política de privacidad, Versión de escritorio y
    Salir). «Más» solo lleva las vistas que dependen del cargo, y el tutor no tiene esa pestaña.
  - En las pestañas de abajo, el icono y el texto se alinean desde arriba, a la misma altura en todas, aunque un texto
    ocupe dos líneas.
- Archivos creados o modificados:
  - Nuevo: `public/movil/inicio.js` (`IngeriarMovilInicio`).
  - Modificados:
    - `public/movil/movil.js`: cabecera y cuenta, Más, `colorSeccion`, `etiquetaSeccion` y `opcionesSecciones`.
    - `public/movil/agenda.js`: vista de mes y colores en Asistencia.
    - `public/movil/educandos.js`: colores en la lista y en la ficha.
    - `public/nucleo/datos/inicio.js`: `cifrasAsistencia`.
    - `public/nucleo/datos/educandos.js`: orden por sección y edad.
    - `public/codigo.js`, `public/estilo.css`, `public/idiomas/es.json` y `public/index.html`.
- Decisiones técnicas y motivo:
  - Inicio usa los mismos datos que el dashboard (ruta `dashboard`), así que cada cargo ve lo que el servidor le da. El
    cumpleaños solo sale si llega en los datos, y llega solo para los monitores.
  - La cuenta reutiliza el bloque de sesión del escritorio (`.sesion-actual`), que en el móvil se pasa a la barra superior.
    Así conserva su comportamiento: Escape, clic fuera y tabulador. Configuración se abre como una pantalla más, con Atrás.
  - El color sale del catálogo de secciones (`data-secciones`). Las etiquetas llevan un fondo suave mezclado con
    `color-mix` y el texto normal, porque el amarillo y el modo oscuro no admiten texto blanco.
  - En la base, el nombre del grupo está en minúsculas. No se cambia desde el código: se corrige en Configuración →
    Identidad.
- Requisitos que cubre (RF/RNF): RNF-02 y RNF-06, RF-03 (calendario y asistencia), RF-02 (educandos), RF-05
  (facturas de tesorería en Inicio) y RF-07 (dashboard en Inicio).
- Cómo probarlo (pasos):
  - Casos manuales MAN-111 a MAN-114.
  - Recorrido automatizado en Chromium con emulación táctil, con el administrador, el monitor, el monitor con tesorería y
    el tutor, a 360 y 390 px y en modo oscuro. Comprueba:
    - Inicio muestra los bloques que corresponden a cada cargo, y la asistencia y las facturas abren su pantalla y vuelven
      con Atrás;
    - en el mes se ven los 7 eventos; al marcar un día, solo el suyo; al desmarcarlo, otra vez los 7;
    - los colores y el orden por edad son correctos, y el filtro por sección funciona;
    - la cuenta abre el desplegable, que se cierra con Escape (el foco vuelve al botón) y con un clic fuera;
    - Configuración se abre con Atrás;
    - el tutor no tiene «Más»;
    - nada desplaza la página de lado, todo lo pulsable mide al menos 40 px y no hay errores en la consola.
  - Los iconos de las pestañas quedan todos a la misma altura: 8 px desde arriba, también con «Mis educandos» en dos líneas.
  - Escritorio a 1280 px: las 15 capturas (dashboard, calendario, educandos, galería y menú, como administrador, monitor y
    tutor) son iguales que en `main`.
  - Pruebas automáticas: 233 de 233, instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (capturas del móvil: Inicio, cabecera y Educandos con
  colores) y 2.6.
- Pendiente o problemas: falta la prueba en un móvil real (MAN-105 a MAN-114).

## 2026-12-22 · E-48 · Interfaz móvil propia con el cliente separado en capas
- Rama / commit: `feat/E-48-movil-capas` (sin fusionar), un commit por fase: `a6755d4` (capa de datos), `3d83bde` (armazón),
  `7c97710` (Agenda), `8d1ea12` (Educandos) y `3d940af` (Galería). Sin migración ni cambios en el servidor.
- Qué se ha hecho: el cliente queda en dos capas. La capa de datos (`public/nucleo/datos/`) pide a la API y calcula, sin HTML;
  la usan las vistas de escritorio, que se ven igual que antes, y una presentación móvil nueva (`public/movil/`). Con 700 px o
  menos la aplicación arranca en la versión móvil: barra superior con «Atrás», cinco pestañas abajo (Inicio, Agenda, Educandos
  o Mis educandos, Galería y Más) y pantallas propias: Inicio con pendientes y próximos eventos, Agenda en lista o en mes,
  ficha del evento, Responder (tutor), Asistencia en tarjetas (monitor), lista y ficha de educandos con «Llamar» y «Correo»,
  y galería por álbumes con visor a pantalla completa. Lo demás (usuarios, inventario, facturas, Configuración…) se abre desde
  «Más» con la adaptación del E-25. En «Más» se cambia a la versión de escritorio y, desde el menú ☰, se vuelve a la móvil.
- Archivos creados o modificados:
  - Nuevos: `public/nucleo/datos/` (`eventos.js`, `asistencia.js`, `documentos.js`, `galeria.js`, `inicio.js`,
    `educandos.js`) y `public/movil/` (`movil.js` armazón, `agenda.js`, `educandos.js`, `galeria.js`).
  - Modificados para usar la capa de datos, sin cambiar lo que pintan: `calendario.js`, `asistencia-evento.js`,
    `dashboard.js`, `galeria.js`, `documentos.js` y `tabla.js` de `public/nucleo/` (este último acepta además `alCerrar`
    en `mostrarDocumentosEducando`).
  - `public/codigo.js`: crea las capas de datos y el armazón móvil, arranca en móvil o escritorio, y añade «Versión
    móvil» al menú ☰ del escritorio.
  - `public/estilo.css`: sección nueva «INTERFAZ MÓVIL (E-48)», solo con `body.modo-movil`.
  - `public/idiomas/es.json`: grupo `movil.*`.
  - `public/index.html`: scripts y versiones.
- Decisiones técnicas y motivo:
  - Las capas siguen el modelo cliente-servidor del proyecto: la del servidor no cambia, y en el cliente se separa la
    lógica (datos) de la presentación (escritorio y móvil). Cada clase de datos recibe `utilidades` y devuelve promesas o
    resultados calculados (`plazo`, `documentoTutor`, `resumen`, `albumes`, `avisos`…). La capa de datos no usa clases
    de vista.
  - Las pantallas se eligen por permisos y no por el nombre del cargo: `asistencia.responder_propios` sin
    `asistencia.ver_todas` es «familia» (tutor y el futuro comité del E-42); `asistencia.ver_todas` ve la asistencia;
    `eventos.gestionar` crea y edita. El servidor lo comprueba todo igual que antes.
  - Cada pantalla es una entrada del historial (`history.pushState`): el botón Atrás del móvil vuelve a la anterior y
    cierra antes la ventana o el visor que haya abiertos. El visor es una «capa» del historial, que se cierra sin
    repintar el álbum.
  - Todo se pinta en el mismo `main > section` que el escritorio, así las vistas sin pantalla propia funcionan dentro del
    armazón.
  - La elección de interfaz se guarda en `localStorage` (`ingeriar.interfaz`).
  - Crear y editar eventos usa el formulario de siempre, a pantalla completa. Con `vistaActual = "movil"`, al guardar se
    repinta la pantalla móvil.
  - La revisión de un documento que recoge permisos (E-20) y las circulares de las actividades se hacen en la ventana de
    documentación de escritorio, que en el móvil ocupa toda la pantalla.
  - En la parte móvil, el texto secundario usa una variable propia, clara en modo oscuro (ver el aviso del E-25).
- Requisitos que cubre (RF/RNF): RNF-02 y RNF-06 (uso en el móvil), RF-03 (calendario y asistencia), RF-02 (educandos),
  RF-04 (galería).
- Cómo probarlo (pasos):
  - Casos manuales MAN-105 a MAN-110.
  - Recorrido automatizado en Chromium con emulación táctil a 360 y 390 px, como administrador, monitor, monitor con
    tesorería y tutor, por todas las pantallas móviles y por las vistas de «Más». Resultado:
    - ninguna desplaza la página de lado y todo lo pulsable mide al menos 40 px;
    - Atrás (también con una ventana o el visor abiertos) vuelve a la pantalla anterior;
    - con el tabulador y Enter se llega a todo, con el anillo de foco visible; en modo oscuro todo se lee;
    - el cambio a escritorio y de vuelta funciona.
  - Con datos reales de prueba:
    - el tutor responde (y se guarda), entrega una autorización con una foto, solo ve sus 4 educandos y no recibe datos
      de contacto;
    - el monitor la ve «Por revisar», la marca correcta, filtra por sección, ve los tutores con `tel:` y `mailto:`, y
      sube y borra una foto.
  - Escritorio a 1280 px con ratón: las 16 capturas (11 vistas y 5 ventanas que usan la capa) son iguales que en `main`,
    salvo una línea de 2 px del enlace activo que cambia también entre dos ejecuciones de `main` (transición del menú).
  - Pruebas automáticas: 233 de 233, instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar):
  - 2.6: la versión móvil ya no es solo una adaptación: es una interfaz propia.
  - 2.5: diagrama de la interfaz y capturas del móvil.
  - Arquitectura: cliente en capas (datos y presentación) sobre el cliente-servidor.
  - Módulo de Desarrollo de interfaces: dos presentaciones sobre la misma lógica, navegación con el historial,
    accesibilidad.
- Pendiente o problemas:
  - Falta la prueba en un móvil real (la hace el usuario).
  - La subida desde la cámara depende del navegador del móvil (`accept="image/*"` ofrece la cámara en Android e iOS).
  - El aviso de contraste de `--color_secundario` en modo oscuro sigue pendiente en el escritorio.

## 2026-12-22 · E-25 · Adaptación a móvil de todas las vistas
- Rama / commit: `feat/E-25-movil` (sin fusionar). Sin migración ni cambios en el servidor.
- Qué se ha hecho: la aplicación se usa con el dedo en pantallas de 360 px. Faltaba la etiqueta `viewport` en `index.html`,
  `login.html` y `privacidad.html` (el móvil pintaba un escritorio de 980 px encogido). En pantallas táctiles todo lo pulsable
  mide al menos 40 px. En pantallas estrechas: cabecera en una línea (solo el nombre del grupo), menú de vistas que se desplaza
  de lado con un degradado mientras quedan vistas y que centra la abierta, formularios en una columna con la ventana casi a
  pantalla completa, filtros de las tablas que bajan de línea y cabeceras de vista con los controles debajo. En el calendario
  los eventos son franjas de color que no se pulsan: al tocar el día, el panel de debajo sube a la vista con sus eventos y
  botones; quien ve todas las asistencias tiene ahí el botón «Asistencia», que en escritorio sigue oculto.
- Archivos creados o modificados: `public/estilo.css` (sección nueva «MÓVIL Y PANTALLAS TÁCTILES» antes de la impresión y botón
  del panel; se quita un `@media` roto sin reglas), `public/codigo.js` (`indicarMasVistas`, `marcarEnlaceActivo`),
  `public/nucleo/calendario.js` (`seleccionarFecha`, botón «Asistencia» del panel), `es.json` (`calendario.asistencia_panel`),
  `index.html`, `login.html`, `privacidad.html` (viewport y versiones), `instalador.html` (versión).
- Decisiones técnicas y motivo: lo que depende del dedo va en `@media (pointer:coarse)` y lo que depende del ancho en
  `max-width`, todo en una sección al final de la hoja para que mande sobre las reglas de escritorio. Así se corrige también
  que la regla de una columna de `.formulario` (E-27) iba antes que la general y no se aplicaba. Las tablas anchas se
  desplazan dentro de la tabla (decisión del usuario). El panel del día usa la misma rejilla en todas sus filas.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-06.
- Cómo probarlo (pasos): casos MAN-102 a MAN-104. Recorrido automatizado en Chromium con emulación táctil a 360, 390 y 768 px
  (administrador a los tres anchos y tutor a 360) por todas las vistas, el menú, el día del calendario, la galería, la
  asistencia, Configuración, el formulario, el plano y las listas del inventario, una factura y la ventana de responder del
  tutor: ninguna desplaza la página en horizontal y todo lo pulsable mide al menos 40 px (el campo de archivo mide 38 px dentro
  de su etiqueta de 40, que es lo que se pulsa). Funciones: tocar una franja marca el día y no abre la asistencia, el panel sube
  a la vista, el botón «Asistencia» la abre, el degradado del menú. Escritorio a 1280 px con ratón: las 11 capturas son iguales
  píxel a píxel que en `main`. Pruebas automáticas: 233 de 233, instalador 7 de 7 y copias 8 de 8. Falta probarlo en un móvil
  real (lo hace el usuario).
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RNF 1 y 2: la adaptación a móvil ya está hecha), 2.5
  (interfaz) y las capturas de móvil.
- Pendiente o problemas: con un color secundario oscuro, en modo oscuro los textos que usan `--color_secundario` (etiquetas
  de los datos del evento, ayudas) casi no se leen; pasa igual en `main` y en escritorio. Queda para otro encargo.

## 2026-12-22 · E-47 · Menú de tres rayas y gráficas más pequeñas al imprimir
- Rama / commit: `feat/E-47-menu-y-graficas` (sin fusionar). Sin migración.
- Qué se ha hecho: el botón ⚙ de la cabecera pasa a ser un botón de tres rayas que abre el menú del usuario con
  «Configuración» (si hay permiso), «Política de privacidad» y «Salir»; el perfil queda a su izquierda, solo para verlo. Al
  imprimir, el anillo de asistencias mide 45 × 45 mm (antes 65 × 69), la leyenda va a su lado y las cajas no se parten: el
  dashboard pasa de 3 a 2 páginas y la asistencia del evento de ejemplo, de 2 a 1.
- Archivos creados o modificados: `public/index.html`, `public/codigo.js` (`prepararMenuUsuario`), `public/nucleo/configuracion.js`
  (`crearBoton` añade la opción al menú; el constructor recibe `menu` en lugar de `cabecera`), `public/estilo.css` (perfil,
  botón de tres rayas y bloque `@media print`), `es.json` (`cabecera.menu`; se quita `cabecera.menu_usuario`) y los HTML
  (versiones).
- Decisiones técnicas y motivo: el tamaño de impresión está en dos variables (`--grafica-impresa` para el anillo y
  `--alto-grafica-impresa` para las demás) al principio de `@media print`, para cambiarlo en un solo sitio; la vista previa de
  E-35 aplica esas reglas, así el cambio se ve sin imprimir. El alto mínimo de pantalla se anula en papel. La opción de
  Configuración la sigue añadiendo `configuracion.crearBoton()` solo si el usuario tiene el permiso (el servidor lo comprueba
  igualmente al abrirla).
- Requisitos que cubre (RF/RNF): RNF-06, RF-07.
- Cómo probarlo (pasos): casos MAN-99 (actualizado) y MAN-101. Comprobado en Chromium: menú con el administrador, un monitor y
  un tutor (solo el primero ve «Configuración»), a 1280 y 400 px, con ratón y teclado, clic fuera, modo oscuro, política y
  salir; PDF del dashboard y de la asistencia de un evento con `main` y con la rama. Pruebas automáticas: 233 de 233,
  instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (cabecera e impresión de informes), capturas de la cabecera.
- Pendiente o problemas: ninguno.

## 2026-12-21 · E-46 · Exportar el calendario por trimestre del curso
- Rama / commit: `feat/E-46-calendario-trimestre` (sin fusionar; sale de `feat/E-45-menu-usuario`, que va antes). Sin migración.
- Qué se ha hecho: junto a «Exportar como...» del calendario hay un selector «Mes que se ve / Trimestre». El trimestre es el del
  curso al que pertenece el mes que se ve: 1.º septiembre-diciembre, 2.º enero-marzo, 3.º abril-junio y verano julio-agosto.
  Imprimir y HTML ponen los meses uno detrás de otro, con su nombre, y al imprimir cada mes va en su página; CSV, JSON y `.ics`
  llevan todos los eventos de esos meses, cada uno una sola vez. Pasa por la vista previa de E-35.
- Archivos creados o modificados: `public/nucleo/calendario.js`, `public/estilo.css`, `es.json` y los HTML (versiones).
- Decisiones técnicas y motivo: el dibujo de la rejilla sale de `render()` a `crearRejillaMes(fecha)`, que usan la pantalla y la
  exportación, así un mes que no está en pantalla se exporta igual que si se viera; para copiar el color de cada tipo de evento,
  la rejilla se pone un momento invisible en la vista. `exportarMes` pasa a `exportar(formato, periodo)` y los eventos de un
  intervalo salen de `obtenerEventosEntre`. Todo en el cliente: el calendario ya tiene cargados los eventos que el usuario
  puede ver. El periodo elegido se recuerda al cambiar de mes. Trimestres del curso elegidos por el usuario.
- Requisitos que cubre (RF/RNF): RF-03, RF-07.
- Cómo probarlo (pasos): Calendario → periodo «Trimestre» → «Exportar como...» Imprimir/PDF → «Exportar»: salen los meses del
  trimestre, uno por página. Caso MAN-100. Comprobado en Chromium contra `main` con los mismos datos: la pantalla (también con un
  día marcado) y la exportación del mes en los cinco formatos salen iguales (el documento del mes solo añade las reglas CSS de los
  trimestres); para cada mes del curso, el trimestre, el título, el nombre del archivo, el número de eventos (también en el `.ics`)
  y de meses son los esperados; el evento que cruza diciembre y enero sale una vez en cada trimestre; sin eventos, el `.ics`
  avisa; el PDF del 1.er trimestre tiene 4 páginas. Pruebas automáticas: 233 de 233, instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (calendario y exportación), plan de pruebas.
- Pendiente o problemas: ninguno.

## 2026-12-21 · E-45 · Menú del usuario en la cabecera
- Rama / commit: `feat/E-45-menu-usuario` (sin fusionar). Sin migración.
- Qué se ha hecho: el enlace «Política de privacidad» y el botón «Salir» salen de la cabecera y pasan a un menú que se abre al
  pulsar el avatar y el nombre del usuario. La cabecera queda solo con el nombre y el botón de Configuración.
- Archivos creados o modificados: `public/index.html` (botón y menú), `public/codigo.js` (`prepararMenuUsuario`),
  `public/estilo.css` (`.boton-usuario`, `.menu-usuario`; se quitan `.enlace-privacidad` y `.sesion-actual button`),
  `es.json` (`cabecera.menu_usuario`) y los HTML (versiones).
- Decisiones técnicas y motivo: se sigue el patrón de botón que despliega (`aria-expanded`, `aria-controls`) en lugar de
  `role="menu"`, que obliga a manejar las flechas; con dos opciones basta el tabulador. Al abrir, el foco va a la primera
  opción; Escape lo devuelve al botón. En el móvil solo se ve el avatar, y el botón se nombra con `aria-label`
  («Menú de Usuario 1 Apellido 1»). Ubicación elegida por el usuario.
- Requisitos que cubre (RF/RNF): RNF-06, RNF-03.
- Cómo probarlo (pasos): pulsar el nombre de la cabecera → «Política de privacidad» o «Salir». Con teclado: tabulador hasta el
  nombre, Enter, tabulador entre las opciones, Escape. Caso MAN-99. Recorrido automatizado en Chromium a 1280 y 400 px de ancho
  (abrir, cerrar con Escape, clic fuera, segundo clic y tabulador, foco, enlace, salir) y capturas en modo oscuro. Pruebas
  automáticas: 233 de 233, instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (interfaz: cabecera) y las capturas de la cabecera.
- Pendiente o problemas: ninguno.

## 2026-12-21 · E-35 · Vista previa antes de exportar
- Rama / commit: `feat/E-35-vista-previa` (sin fusionar). Sin migración.
- Qué se ha hecho: al pulsar «Exportar» se abre una ventana con la vista previa y «Cancelar» / «Exportar» (o «Imprimir»). Nada se
  descarga ni se imprime hasta confirmar. Imprimir y HTML muestran el documento final; CSV, sus tablas; JSON, el texto con sangría;
  `.ics`, los eventos con inicio, fin y lugar. Lo tienen todas las vistas que exportan: tablas, dashboard, asistencia de un evento,
  calendario, facturas e inventario.
- Archivos creados o modificados: `public/nucleo/exportacion.js` (generación y ventana), `calendario.js` (`.ics`), `inventario.js`
  (listas de material), `estilo.css`, `es.json` y los HTML (versiones).
- Decisiones técnicas y motivo: cada formato se genera una sola vez y la ventana enseña y descarga exactamente ese contenido. La
  impresión se hace desde el mismo `iframe` de la vista previa, con las reglas `@media print` de `estilo.css` aplicadas siempre,
  así lo que se ve es lo que sale en papel; el resultado impreso es igual que antes (comparado en PDF). Las listas de material se
  imprimen directas (decisión del usuario). El HTML exportado conserva el color del grupo. Se corrige de paso que el CSV y el JSON
  de las gráficas de asistencia perdían el nombre de la sección (celda `th`) y corrían los valores una columna. En el HTML
  exportado la página crece hacia abajo como al imprimir: los bloques del dashboard ya no se reparten el alto de la ventana con
  desplazamiento propio (petición del usuario).
- Requisitos que cubre (RF/RNF): RF-07, RNF-06.
- Cómo probarlo (pasos): en cualquier vista con «Exportar como...», elegir un formato y pulsar «Exportar»; «Cancelar» o Escape no
  descargan nada; «Exportar» descarga lo mismo que se ve. Casos MAN-95 a MAN-98. Recorrido automatizado en Chromium con las siete
  vistas y todos sus formatos (archivo igual a la vista previa, foco, Escape, clic fuera, modo oscuro). Pruebas automáticas: 233
  de 233, instalador 7 de 7 y copias 8 de 8.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (exportación de informes) y 2.6 (RF-07), plan de pruebas.
- Pendiente o problemas: ninguno.

## 2026-12-21 · E-38 · Dar de baja y borrado de educandos solo desde Configuración
- Rama / commit: `feat/E-38-baja-educandos` (sin fusionar). **Lleva migración**: `2026-12-educandos-sin-borrar.sql`.
- Qué se ha hecho: la ruta `borrar` ya no elimina educandos: da de baja al activo con la fecha de hoy y rechaza al que ya está de
  baja, también al administrador. El único borrado definitivo es el de los datos vencidos de Configuración. Se retira el permiso
  `educandos.borrar`. «Rondas vencidas» muestra y borra también las fichas permanentes de educandos que ya no están en la base.
- Archivos creados o modificados: `server/api/superapi.php` (rutas `borrar` y `conservacion_rondas`, `PERMISOS_TABLAS`),
  `schema.sql`, `semillas/roles-permisos.sql`, la migración (nueva), `public/nucleo/formulario.js`, `configuracion.js`,
  `utilidades.js`, `es.json`, `estilo.css`, los HTML (versiones), `server/pruebas/pruebas.php` y la documentación.
- Decisiones técnicas y motivo: la regla está en el servidor, así que se cumple aunque se llame a la API directamente. La ronda
  de unas fichas sin educando sale de la fecha de su archivo más reciente; si al restaurar una copia cambia esa fecha, se
  conservan más tiempo, nunca menos. Se vuelven a buscar justo antes de borrar, y en el registro solo quedan los identificadores.
- Requisitos que cubre (RF/RNF): RF-02, RF-04, RNF-03.
- Cómo probarlo (pasos): como monitor, Educandos → Editar → «Dar de baja»: pasa a la tabla de bajas. Al editarlo de nuevo no hay
  botón de borrar para nadie. Pruebas automáticas: 233 de 233 (EBJ-01 a EBJ-06; ROL-18 y PED-11 adaptadas), instalador 7 de 7 y
  copias 8 de 8. Recorrido hecho en Chromium.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (gestión de educandos), 2.6 (RF-02 y RNF-03) y plan de pruebas.
- Pendiente o problemas: los archivos de las circulares de un evento borrado siguen hasta que vence su ronda (sin decidir, E-32).

## 2026-12-21 · E-37 · Política de privacidad y su aceptación
- Rama / commit: `feat/E-37-privacidad` (sin fusionar). **Lleva migración**: `2026-12-politica-privacidad.sql`.
- Qué se ha hecho: el administrador rellena los datos del grupo en Configuración, revisa el borrador completo y lo publica como
  versión numerada. Desde entonces nadie puede usar la aplicación ni la API (403) hasta aceptarla. Se guarda quién aceptó qué
  versión y cuándo, y el administrador ve quién falta. Se lee sin iniciar sesión desde el acceso y siempre desde la cabecera.
  El registro de accesos (con la IP) se borra al cumplir un año.
- Archivos creados o modificados: nuevos `server/dominio/PoliticaPrivacidad.php`, `server/api/privacidad.php`,
  `public/api/privacidad.php`, `public/privacidad.html`, `public/privacidad.js` y la migración. Modificados
  `server/auth/permisos.php` (bloqueo en `exigirUsuario`), `server/auth/registro.php` y `server/api/login.php` (plazo del
  registro), `server/api/superapi.php` (datos del grupo y tablas protegidas), `server/api/instalar.php`, `schema.sql`, `modelo.json`,
  `public/nucleo/configuracion.js`, `utilidades.js`, `formulario.js`, `public/codigo.js`, `index.html`, `login.html`,
  `instalador.html` (versión), `estilo.css`, `es.json`, los scripts de pruebas y ejemplo, y la documentación.
- Decisiones técnicas y motivo: el bloqueo está en la función por la que pasan todas las API, no en cada una; el instalador
  se comprueba aparte porque no la usa. Al publicar se guarda el texto completo ya compuesto: demuestra qué se aceptó y evita
  que los datos reales del grupo lleguen al repositorio. Al publicar se envía la huella SHA-256 del borrador revisado; si ha
  cambiado, 409. Las tablas no se pueden modificar por la API genérica. El registro se vacía al entrar y al anotar accesos,
  sin tarea programada. Mientras no hay ninguna publicada, la aplicación no pide nada y Configuración avisa.
- Requisitos que cubre (RF/RNF): RNF-03, RF-01, RF-04, RF-07.
- Cómo probarlo (pasos): aplicar la migración; Configuración → rellenar el nombre del grupo y «Datos para la política de
  privacidad»; «Revisar y publicar» → Publicar; aceptar; entrar con otro usuario y comprobar que solo puede leer, aceptar o salir.
  Pruebas automáticas: 227 de 227 (PRV-01 a PRV-12), instalador 7 de 7 y copias 8 de 8. Recorrido hecho en Chromium.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RNF-03), 3.1 (seguridad y protección de datos), modelo de datos
  (dos tablas nuevas) y plan de pruebas.
- Pendiente o problemas: el texto es un borrador sin revisión legal; las preguntas para la FEV están en `ENCARGOS.md` (E-37) y se
  dejan para el final del proyecto. Antes de usar datos reales hace falta también E-38. Los datos de ejemplo no publican
  ninguna política. «Mis preferencias» llega con la parte 2 de E-36: de momento el enlace está en la cabecera.

## 2026-12-17 · E-26 · Ajuste: calendario exportado como calendario y tablas iguales con los mismos anchos
- Rama / commit: `feat/E-26-ajustes-exportacion` (sin fusionar). Pequeño ajuste pedido por el usuario, sin encargo nuevo.
- Qué se ha hecho: al exportar el calendario en HTML o imprimirlo sale la rejilla del mes tal como se ve (días, colores
  por tipo y eventos de varios días en una barra), en vez de una tabla de eventos; CSV, JSON e `.ics` no cambian. En
  cualquier exportación HTML o impresión, las tablas con las mismas columnas (una por ubicación, por ronda, etc.) tienen
  los mismos anchos de columna en todo el documento.
- Archivos creados o modificados: `public/nucleo/exportacion.js` (`normalizarTablas`, campos `html` y `estilos` del
  informe), `public/nucleo/calendario.js` (`rejillaExportable`, `estilosExportables`), `public/index.html` (versiones).
- Decisiones técnicas y motivo: el calendario copia la rejilla que ya está pintada (no repite el cálculo de carriles de
  E-23) y le quita el foco, los botones, el día marcado y hoy; lleva sus estilos con colores fijos para no depender de
  `estilo.css` ni del tema, y se imprime apaisado. Para igualar las tablas, cada tabla de un grupo recibe dos filas
  invisibles (`visibility: collapse`, `aria-hidden`) con las celdas de texto más largo y de palabra más larga de todo el
  grupo: el navegador calcula así los mismos anchos en todas sin partir palabras. Se probó antes un reparto en
  porcentajes según la longitud del texto y partía palabras («Pendien-te»). Al imprimir una vista de la aplicación, las
  filas se quitan después de imprimir.
- Requisitos que cubre (RF/RNF): RF-07, RF-03, RNF-06.
- Cómo probarlo (pasos): Calendario → Exportar como HTML e Imprimir: sale el calendario del mes. Facturas o Inventario →
  HTML o Imprimir: las tablas de cada ronda o ubicación tienen las columnas alineadas. Probado en Chromium.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (exportación del calendario).
- Pendiente o problemas: los nombres de evento largos se cortan con «…» como en la aplicación.

## 2026-12-17 · E-44 · Tabla o plano en el editor de listas (descartado)
- Rama / commit: `feat/E-44-lista-tabla-plano`: hecho en `13acbdc` y deshecho en `200a8ce`.
- Qué se ha hecho: se añadió una vista de tabla al panel «Lo que hay» del editor de una lista y, a petición del usuario,
  se quitó: el editor de la lista se queda solo con el plano, como antes. La pestaña Inventario sigue con tabla y plano.
- Archivos creados o modificados: ninguno en el resultado final (solo `docs/ENCARGOS.md`, `noteas.md` y este registro).
- Decisiones técnicas y motivo: se deshace con `git revert` para que quede en el historial y se pueda recuperar.
- Requisitos que cubre (RF/RNF): ninguno.
- Cómo probarlo (pasos): abrir una lista de material: «Lo que hay» se ve como plano, sin botones de vista.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-17 · E-26 · Exportación del calendario, las facturas y el inventario
- Rama / commit: `feat/E-26-exportaciones` (sin fusionar).
- Qué se ha hecho: el calendario, las facturas y el inventario tienen el selector «Exportar como...» con Imprimir/PDF,
  HTML, CSV y JSON; el calendario además genera un `.ics` con los eventos del mes. Imprimir ya no abre una pestaña
  intermedia: el documento (con el formato de las listas de material) se imprime directamente, también el de las listas.
- Archivos creados o modificados: `public/nucleo/exportacion.js` (informes hechos con datos, controles e impresión en
  un marco oculto), `public/nucleo/calendario.js` (exportación del mes y `.ics`), `public/nucleo/facturas.js`
  (listado por ronda con resumen), `public/nucleo/inventario.js` (exportación de lo que se ve con totales; las listas
  usan el documento común), `public/idiomas/es.json`, `public/estilo.css`, `public/index.html`, `login.html` e
  `instalador.html` (versiones), `docs/ENCARGOS.md` (decisiones y E-44 propuesto), `docs/PLAN-PRUEBAS.md` y `noteas.md`.
- Decisiones técnicas y motivo: las vistas no son tablas, así que cada una prepara un «informe» con sus datos
  (`secciones` para imprimir y HTML, `datos` para CSV y JSON) y `IngeriarExportacion.exportarInforme` lo convierte al
  formato. El PDF lo hace el navegador al imprimir, sin librerías. Se imprime desde un `iframe` oculto, que se quita al
  cerrar el diálogo. El `.ics` sigue el RFC 5545 (texto escapado, líneas partidas a 75 bytes, horas locales). Las
  facturas salen de la misma llamada que el tablero, que ya filtra por permisos, y sin imágenes.
- Requisitos que cubre (RF/RNF): RF-03, RF-05, RF-06, RF-07.
- Cómo probarlo (pasos): pruebas manuales MAN-86 a MAN-89. Probado en Chromium sin interfaz con los datos de E-43:
  CSV, HTML, JSON, `.ics` e impresión de las tres vistas y de una lista, sin ventanas nuevas ni errores; un monitor
  exporta solo sus 5 facturas.
- Impacto en la memoria (apartados que habría que revisar): 2.5 y 2.6 (la exportación aún no está en los requisitos
  funcionales), y los apartados de calendario, facturas e inventario.
- Pendiente o problemas: no hay pruebas automáticas nuevas (no hay datos nuevos del servidor). E-44 (tabla o plano al
  preparar una lista) queda propuesto.

## 2026-12-17 · E-43 · Datos de ejemplo por casos de uso
- Rama / commit: `feat/E-43-datos-ejemplo-casos` (sale de `feat/E-32-revision-permisos`; sin fusionar).
- Qué se ha hecho: script que vacía los datos de la base y los archivos subidos y vuelve a cargar datos ficticios por la
  API, con usuarios «Usuario N» «Apellido N» y los casos de uso concentrados en los ocho primeros (administrador, monitor,
  monitor con tesorería, tutor con algo pendiente en cada sección, tutor con todo en orden, tutor con hijos dados de baja,
  tutor con tesorería y monitor con facturas para borrarlo).
- Archivos creados o modificados: `server/pruebas/reiniciar-ejemplo.php` (nuevo), `server/pruebas/comun-ejemplo.php`
  (nuevo, lo común con `datos-ejemplo.php`), `server/pruebas/datos-ejemplo.php` (usa `comun-ejemplo.php`),
  `docs/ENCARGOS.md` y `noteas.md` (§19 y diario).
- Decisiones técnicas y motivo: los datos se cargan por la API, como en `datos-ejemplo.php`, para que los archivos los
  escriba Apache y pasen por las mismas validaciones. Solo el administrador se inserta a mano (hace falta uno para
  empezar) y las contraseñas finales `demo-N` se ponen con `cifrarContrasena`, porque la política de contraseñas pide
  ocho caracteres. Antes de borrar se comprueba que se puede borrar todo `storage/`, para no dejar la base vacía con los
  archivos a medias. Los eventos de los casos se crean con fechas relativas al día en que se lanza.
- Requisitos que cubre (RF/RNF): ninguno nuevo; sirve para probar RF-01 a RF-08 y los permisos de E-32.
- Cómo probarlo (pasos): `sudo -u www-data php server/pruebas/reiniciar-ejemplo.php <url> --confirmar`; entrar como
  `usuario4@ingeriar.test` / `demo-4` y ver tres pendientes en el panel; `usuario5` sin pendientes; `usuario3` ve las 19
  facturas y edita las pendientes. Probado contra una copia de la base local: 30 usuarios, 31 educandos, 32 eventos,
  50 fichas, 53 fotos y 19 facturas, en unos 20 segundos.
- Impacto en la memoria (apartados que habría que revisar): pruebas y datos de ejemplo.
- Pendiente o problemas: el script borra todo; no lanzarlo nunca contra datos reales.

## 2026-12-17 · E-32 (ajuste) · Facturas: solo se editan las pendientes
- Rama / commit: `feat/E-32-revision-permisos` (sin fusionar).
- Qué se ha hecho: a petición del usuario, nadie edita ni borra una factura revisada o pagada, tampoco tesorería ni
  administración (antes podían editar las revisadas). A las facturas de un usuario borrado no se les puede cambiar el
  responsable, para que no se pierda a quién eran.
- Archivos creados o modificados: `server/dominio/Factura.php` (`motivoNoEditable`), `server/api/facturas.php`,
  `public/nucleo/facturas.js` (desplegable del responsable desactivado), `public/idiomas/es.json`
  (`errores.facturas.responsable_borrado`), `server/pruebas/pruebas.php` (PRM-10 y PRM-11), `docs/PERMISOS.md`,
  `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md` (E-42 propuesto) y `noteas.md`.
- Decisiones técnicas y motivo: para corregir una revisada, tesorería la devuelve a «pendiente», la edita y la vuelve a
  pasar a revisada; así ninguna factura revisada cambia sin dejar rastro del cambio de estado. El borrado sigue la misma
  regla que la edición. Si llega un responsable nuevo para una factura sin dueño, 400.
- Requisitos que cubre (RF/RNF): RF-05, RNF-03.
- Cómo probarlo (pasos): `pruebas.php` (215 de 215, con PRM-10 y PRM-11) y la manual MAN-85.
- Impacto en la memoria (apartados que habría que revisar): facturas (RF-05): quién edita y en qué estado.
- Pendiente o problemas: E-42 (cargo básico «comité») queda propuesto para después de fusionar E-32.

## 2026-12-17 · E-32 (pasos 2 y 3) · Cambios de permisos decididos por el usuario
- Rama / commit: `feat/E-32-revision-permisos` (sin fusionar).
- Qué se ha hecho: se aplican las decisiones del usuario sobre la tabla del paso 1 (`docs/PERMISOS.md`, apartado
  «Decisiones del paso 2»). El tutor se comprueba igual en todas las rutas; los monitores ya no entregan documentos en
  nombre de las familias; el calendario del tutor se filtra por sus secciones; la lista de usuarios deja de enviar a los
  monitores las familias y los datos de contacto, que pasan a la fila «▸ Datos» de educandos; las facturas sobreviven
  al borrado de su responsable; tesorería ve, edita y cambia el estado de todas las facturas.
- Archivos creados o modificados:
  - Servidor: `server/api/superapi.php`, `server/api/documentos.php`, `server/api/archivo.php`,
    `server/api/facturas.php`, `server/dominio/Usuario.php`, `server/dominio/Factura.php`.
  - Datos: `server/data/schema.sql`, `server/data/semillas/roles-permisos.sql`, `server/data/modelo.json`
    (regenerado) y la migración nueva `server/data/migraciones/2026-12-revision-permisos.sql`.
  - Cliente: `public/nucleo/tabla.js`, `facturas.js`, `asistencia-evento.js`, `documentos.js`, `public/estilo.css`,
    `public/idiomas/es.json` (`facturas.usuario_borrado`) e `index.html`, `login.html` e `instalador.html` (versiones).
  - Pruebas y documentos: `server/pruebas/pruebas.php`, `docs/PERMISOS.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`
    (con el encargo propuesto E-41) y `noteas.md`.
- Decisiones técnicas y motivo:
  - Tutor: para **ver** lo de sus educandos se exige siempre `educandos.ver_propios` (antes, según la ruta,
    `documentos.subir_propios` o `asistencia.responder_propios`). Para **entregar**, cada cosa mantiene su permiso. Así
    cada permiso significa una sola cosa.
  - Monitor y entregas: `documentos.php?accion=subir` y `archivo.php` (POST `ausencia`) solo aceptan al tutor del
    educando. **Contradice lo decidido en E-14 y E-21** (el monitor entregaba fichas y ausencias por la familia,
    también fuera de plazo); el usuario lo cambia porque prefiere que solo las suban las familias. Cambia la
    descripción de `documentos.revisar`.
  - Lista de usuarios: sin `usuarios.gestionar` solo se reciben los posibles responsables (usuarios con
    `eventos.gestionar` o `facturas.subir_propias`, `Usuario::posiblesResponsables`) y sin email ni teléfono
    (`Usuario::DATOS_CONTACTO`). Antes, la opción del menú estaba oculta, pero la API enviaba todos los usuarios con
    su contacto.
  - Facturas: `responsable_id` admite NULL, columna nueva `responsable_nombre` y la clave foránea pasa de
    `ON DELETE RESTRICT` a `SET NULL`. Al borrar un usuario, `Usuario::conservarFacturas` copia su nombre antes. Las
    consultas usan `LEFT JOIN` y `COALESCE`. Sin dueño, solo las edita quien tiene `facturas.gestionar_todas`.
  - Tesorería recibe `facturas.gestionar_todas`. Al crear, el responsable tiene que tener `facturas.subir_propias`,
    para que un tutor con tesorería no se quede con una factura a su nombre.
  - Calendario del tutor: el mismo criterio que el dashboard (sección actual de sus educandos activos, y los eventos sin
    secciones).
  - Se mantiene: `configuracion.gestionar` y las tablas fuera del mapa (solo lo tiene el administrador), la
    reactivación de bajas por el monitor, los eventos y fotos editables por cualquier monitor, y el inventario solo
    de monitores.
- Requisitos que cubre (RF/RNF): RF-01, RF-02, RF-03, RF-04, RF-05 y RNF-03.
- Cómo probarlo (pasos): aplicar `2026-12-revision-permisos.sql`; `pruebas.php` (213 de 213, con PRM-01 a PRM-09) y
  `pruebas-instalador.php` (7 de 7) contra una base de pruebas; manuales MAN-83 a MAN-85 de `docs/PLAN-PRUEBAS.md`.
- Impacto en la memoria (apartados que habría que revisar): roles y permisos (tabla de permisos por cargo: tesorería
  con `facturas.gestionar_todas`); documentación de inscripción y autorización de ausencia (ya no las entrega el monitor,
  E-14 y E-21); facturas (se conservan al borrar al usuario; RF-05); modelo de datos (`facturas.responsable_nombre`,
  `responsable_id` admite NULL, `ON DELETE SET NULL`); protección de datos (el monitor ya no recibe el contacto de
  todos los usuarios, solo el de las familias de los educandos, RNF-03); plan de pruebas.
- Pendiente o problemas: el borrado de educandos solo desde Configuración va en E-38. Sin decidir: los archivos de las
  circulares y ausencias de un evento borrado se quedan en `storage/`. En el móvil, la fila «▸ Datos» con cuatro
  columnas puede quedar ancha (E-25). Nuevo encargo propuesto: E-41, galería como álbum histórico.

## 2026-12-17 · E-32 (paso 1) · Tabla de quién puede ver, editar, borrar y responder cada cosa
- Rama / commit: `feat/E-32-revision-permisos`.
- Qué se ha hecho: tabla por entidad y por acción sacada del código (no de la documentación): permiso que exige cada
  ruta del servidor, qué cargos lo tienen hoy y las reglas que no son permisos (solo sus educandos, plazos, estados).
  No se ha cambiado código.
- Archivos creados o modificados: `docs/PERMISOS.md` (nuevo), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: la tabla recoge solo lo que comprueba el servidor (la interfaz solo oculta botones).
  Al final van 12 observaciones para el paso 2; la más importante es que `configuracion.gestionar` puede escribir
  `roles_permisos` y `usuarios_roles` por la API genérica y saltarse `roles.gestionar`.
- Requisitos que cubre (RF/RNF): RF-01, RNF-03.
- Cómo probarlo (pasos): leer `docs/PERMISOS.md` y contrastar cada fila con la ruta indicada.
- Impacto en la memoria (apartados que habría que revisar): seguridad y control de acceso (roles y permisos); se
  puede incluir la tabla del apartado 0 y un resumen por entidad.
- Pendiente o problemas: paso 2 (el usuario marca qué cambiar) y paso 3 (aplicarlo con migración y pruebas).

## 2026-12-17 · E-40 · Marcar en los formularios qué campos son obligatorios
- Rama / commit: `feat/E-40-campos-obligatorios` (sale de `feat/E-28-circulares-prerrellenadas`: fusionar E-28 antes).
- Qué se ha hecho: los campos obligatorios llevan un asterisco rojo tras su etiqueta y los formularios con alguno
  empiezan con «Los campos marcados con * son obligatorios». En el formulario genérico (todas las tablas), facturas,
  subida de fotos de la galería e inventario.
- Archivos creados o modificados: `public/estilo.css` (asterisco y aviso), `public/nucleo/utilidades.js`
  (`avisoObligatorios`), `public/nucleo/formulario.js`, `facturas.js`, `galeria.js` e `inventario.js` (llaman al aviso;
  en inventario el texto de la etiqueta va en un `span.texto-etiqueta`), `public/idiomas/es.json`
  (`formulario.aviso_obligatorios`), `index.html`, `login.html` e `instalador.html` (versiones).
- Decisiones técnicas y motivo:
  - Las plantillas `<template>` no cambian: el servidor ya envía `required` según la base de datos (`NOT NULL`) y
    `formulario.js` lo pone en el control. El asterisco lo pone el CSS con `:has(:required)`, así sigue solo a los campos
    que cambian (la contraseña, obligatoria solo al crear un usuario).
  - `content: " *" / ""`: el asterisco no lo leen los lectores de pantalla, que ya anuncian «obligatorio».
  - Grupos de opciones obligatorios (los cargos del usuario): el asterisco va tras la leyenda. Los Sí/No no lo llevan
    porque siempre tienen una opción marcada; el alta de cargos de Configuración tampoco (casillas sin etiqueta).
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos):
  1. Nuevo usuario: Nombre, Apellidos, Email, Teléfono, Contraseña y Cargos con asterisco; DNI y domicilio sin él.
  2. Editar un usuario: la contraseña ya no lleva asterisco.
  3. Nuevo evento, nueva factura, subir fotos y nueva ubicación del inventario: asterisco y aviso; «Circular» sin él.
  4. Pruebas automáticas: 204 de 204 (con E-28 debajo).
- Impacto en la memoria (apartados que habría que revisar): 2.5 (formularios), RNF-06 (usabilidad y accesibilidad).
- Pendiente o problemas: ninguno.

## 2026-12-17 · E-28 (ampliación) · Autorización de ausencia rellenada
- Rama / commit: `feat/E-28-circulares-prerrellenadas` (sobre la entrada del 2026-12-16).
- Qué se ha hecho: la autorización de ausencia (E-21) también se descarga rellena desde la ventana del tutor: actividad,
  nombre y DNI del tutor, casilla madre/padre/tutor legal, nombre y DNI del educando, grupo y la fecha de la firma (el día de la descarga, también en la
  circular de participación). Los mayores de edad usan los documentos de menores con su
  propia cuenta, sin trato especial.
- Archivos creados o modificados:
  - Nuevo: `server/data/plantillas/autorizacion_ausencia.campos.json`.
  - `server/api/archivo.php` (GET `tipo=plantilla_ausencia&evento=&educando=`), `public/nucleo/calendario.js`
    (enlace del tutor), `public/idiomas/es.json`
    (`asistencia.descargar_rellena_ausencia` sustituye a `descargar_blanco_ausencia`), `public/index.html` (versión),
    `server/pruebas/pruebas.php` (CIR-12 a CIR-16), `server/dominio/CircularPdf.php` (desplegables),
    `server/dominio/CircularEvento.php` (fecha de la descarga), `participacion.campos.json` (`Text30`).
- Decisiones técnicas y motivo:
  - Misma ruta que la circular (`archivo.php`), mismos permisos, `no-store` y registro (`descargar`, `ausencia`). En
    blanco se sigue descargando desde `documentos.php?accion=plantilla`.
  - La actividad va en sus dos campos (`Text1` y `Text9`, «a ausentarse de la actividad»). Se dejan en blanco desde y
    hasta, quién se hace responsable, consentimientos y el lugar de la firma: solo los sabe la familia.
  - Fecha de la firma: el día de la descarga (decisión del usuario), tomado de MySQL como el registro de accesos (PHP no
    tiene zona horaria configurada y a medianoche daría el día anterior). En la autorización de ausencia son tres
    desplegables (día, mes por nombre y año): `CircularPdf` elige la opción igual al valor o, si el valor es un número,
    la de esa posición (mes 12 → «diciembre», en el idioma del PDF, sin depender de la extensión `intl`). Un valor que no
    encaja (un año fuera de la lista) se anota y se deja en blanco.
  - Mayores de edad: en el grupo, los mayores rellenan la circular de menores autorizándose a sí mismos. En la aplicación
    tienen cuenta de usuario y ficha de educando vinculadas (sin relación, E-24); como ambas tienen sus mismos datos, la
    circular sale bien sin ninguna regla especial (decisión del usuario). Si su usuario no tiene DNI (es opcional), ese
    hueco sale en blanco, como con cualquier tutor. No se usa la circular de mayores de edad de la FEV.
  - El monitor no necesita descargar los documentos rellenos de un educando: no se añade botón (el servidor lo sigue
    permitiendo con `documentos.ver_todos`, como las entregas).
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos):
  1. En Configuración, subir «Autorización ausentarse actividades_Cast.pdf» como plantilla de la autorización de ausencia.
  2. Como tutor, en un evento con «Sí», pulsar el icono de descarga de la columna de ausencia: sale rellena.
  3. Pruebas automáticas: 204 de 204.
- Visores probados: poppler, Chrome y Firefox (también los desplegables de la fecha) con la plantilla real de la FEV.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RF-03, autorización de ausencia rellena; mayores de edad
  con la circular de menores y su propia cuenta).
- Pendiente o problemas: probar en Acrobat y en el visor del móvil.

## 2026-12-16 · E-28 · Circulares de evento prerrellenadas
- Rama / commit: `feat/E-28-circulares-prerrellenadas`.
- Qué se ha hecho: al descargar la circular de un evento para un educando, el servidor devuelve la plantilla de la FEV con
  los campos ya rellenos y editables: datos del evento (nombre, fechas, lugar, municipio, provincia, responsable), del
  grupo (nombre), del educando (nombre, DNI, fecha de nacimiento) y del tutor (nombre, DNI, dirección, municipio, provincia,
  casilla madre/padre/tutor legal y nombre y DNI de quien firma). Se dejan en blanco número, puerta, consentimientos, fecha
  y firma. El icono de descarga de la ventana del tutor pasa a «Descargar la circular rellenada».
- Archivos creados o modificados:
  - Nuevos: `server/dominio/CircularPdf.php`, `server/dominio/CircularEvento.php`,
    `server/data/plantillas/participacion.campos.json`.
  - `server/api/archivo.php` (`tipo=circular&educando=`), `public/nucleo/calendario.js` (enlace del tutor),
    `public/idiomas/es.json`, `public/index.html` (versión), `server/pruebas/pruebas.php` (CIR-01 a CIR-11).
- Decisiones técnicas y motivo:
  - Sin librerías: se añade al PDF una actualización incremental (copias de los campos con `/V` y una tabla de
    referencias nueva con `/Prev`), como hace un visor al guardar. El original no se toca y los campos siguen editables.
  - El aspecto de cada campo relleno lo dibuja el servidor (Helvetica con codificación WinAnsi, el fondo y el borde del
    campo). Con solo `NeedAppearances` cada visor lo redibujaba a su manera y poppler perdía las tildes. Las fuentes del
    formulario sin codificación pasan a WinAnsi para que tampoco se pierdan al corregir un campo.
  - Las casillas usan el dibujo de «marcada» que ya trae el PDF (en las de la FEV ese estado se llama «No»).
  - La correspondencia campo → dato está en `server/data/plantillas/<código>.campos.json` (en el repositorio) y no junto a
    la plantilla en `storage/`, que no se versiona y donde las plantillas tienen nombre aleatorio. Un campo que la plantilla
    no tiene se anota en el registro de errores de PHP y no impide la descarga.
  - Si descarga un monitor, los datos del tutor son los del primer tutor vinculado (decisión del usuario, opción B).
  - Solo PDF con tabla de referencias clásica, sin flujos de objetos y sin cifrar (como las circulares de la FEV); con otro
    formato, sin campos o con una plantilla que no es PDF, se descarga en blanco.
  - Privacidad: el PDF se genera al momento, no se guarda, se envía con `Cache-Control: no-store` y cada descarga queda en
    `registro_accesos` (`descargar`, `circular`).
- Requisitos que cubre (RF/RNF): RF-04 (circular prerrellenada), RF-03, RNF-03.
- Cómo probarlo (pasos):
  1. En Configuración, subir «Autorización participación actividad_Cast.pdf» como plantilla de la circular de participación.
  2. Como tutor, abrir un evento con circular, marcar «Sí» en un educando y pulsar el icono de descarga: sale la circular
     rellena; los campos se pueden corregir.
  3. Pedir `api/archivo.php?tipo=circular&evento=<id>&educando=<otro>` con un educando ajeno: 403.
  4. `php server/pruebas/pruebas.php <url> --confirmar`: 199 de 199.
- Visores probados: Chrome (PDFium), Firefox (pdf.js, leyendo los campos con WebDriver BiDi) y poppler (`pdftoppm`).
  Falta probar en Acrobat y en el visor del móvil.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RF-04: la circular se rellena; ya lo preveía), 2.5
  (gestión documental: descarga rellena y registro de accesos).
- Pendiente o problemas: la autorización de ausencia, en la ampliación del 2026-12-17.

## 2026-12-16 · E-39 · Borrar dentro del formulario, día seleccionado en el calendario y asistencias de los próximos eventos
- Rama / commit: `feat/E-39-borrar-formulario-dia-dashboard` (`2a93674` parte 1, `2db0b4b` parte 2, `2c697df` parte 3).
- Qué se ha hecho: el botón «Borrar» sale de las filas de las tablas y del panel lateral del calendario y pasa al pie del
  formulario de edición, a la derecha; en los educandos activos ese botón es «Dar de baja» (pone la fecha de baja de hoy y
  guarda). En el calendario se puede volver a marcar un día: el panel lateral muestra solo sus eventos (también los de
  varios días) y al pulsarlo otra vez vuelve la lista del mes. El dashboard muestra la asistencia del próximo evento de
  cualquier tipo, con flechas ‹ › para recorrer los cinco próximos.
- Archivos creados o modificados:
  - `public/nucleo/formulario.js` (`crearBotonQuitar`, `darDeBaja`, `borrar`), `public/nucleo/tabla.js` (sin «Borrar»
    en la fila), `public/nucleo/utilidades.js` (`permisosTabla` y `puedeEnTabla`, antes dentro de la tabla).
  - `public/nucleo/calendario.js` (`fechaSeleccionada`, `seleccionarFecha`, `obtenerEventosDia`, panel filtrado; sin
    «Borrar» en el panel), `public/nucleo/dashboard.js` (`renderAsistenciasEventos` en lugar de `renderAsistenciasSabado`).
  - `server/api/superapi.php` (`asistencias_eventos` en lugar de `asistencias_sabado`), `server/pruebas/pruebas.php` (ASI-05).
  - `public/idiomas/es.json`, `public/estilo.css`, versiones en `index.html`, `login.html` e `instalador.html`.
- Decisiones técnicas y motivo:
  - Se descartó quitar el panel del calendario o añadir una ficha intermedia (decisión del usuario): pulsar un evento
    sigue llevando directo a lo que toca.
  - «Dar de baja» no llama a una ruta nueva: rellena `fecha_baja` en el propio formulario y lo envía, así pasa por la
    misma validación y los mismos permisos que «Guardar». El servidor sigue comprobando el permiso de borrado.
  - Los permisos por tabla del cliente (`permisosTabla`) se mueven a `utilidades.js` para que la tabla y el formulario
    usen el mismo mapa (solo deciden qué botones se ven).
  - El día marcado se dibuja con borde y fondo del color corporativo para distinguirlo de hoy (solo borde). Las casillas
    tienen `role="button"`, `tabindex` y `aria-pressed` y se marcan con Intro o espacio. Cambiar de mes quita la marca.
  - El servidor envía los cinco eventos de una vez (misma cuenta que la vista de asistencia, E-22), así las flechas no
    esperan. Al recargar el dashboard se queda en el evento que se veía; al entrar, vuelve al primero.
  - Los títulos del mes («Enero de 2027») y del día del panel usan `::first-letter` en lugar de `capitalize`, que ponía
    en mayúscula cada palabra («Enero De 2027»).
- Requisitos que cubre (RF/RNF): RF-02, RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos):
  1. Educandos: la fila solo tiene «Editar»; en un educando activo el formulario tiene «Dar de baja» a la derecha y pide
     confirmación; en uno de baja no aparece. Usuarios y eventos: «Borrar» en el formulario de edición, no al crear.
  2. Calendario: sin día marcado se ven los eventos del mes; pulsar un día filtra el panel («No hay eventos este día.» si
     no hay), pulsarlo otra vez lo desmarca; con el teclado, Tab hasta el día e Intro. En enero de 2027, el día 15 muestra
     la acampada y la excursión de dos días.
  3. Dashboard (administración o monitor): el bloque de asistencias muestra el próximo evento; ‹ › recorren cinco y se
     desactivan en los extremos. El tutor no ve el bloque.
  4. `php server/pruebas/pruebas.php <url> --confirmar`: 188 de 188.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (calendario: día seleccionado y panel; dashboard:
  asistencias de los próximos eventos; tablas de educandos y usuarios: borrar y dar de baja en el formulario).
  Las capturas del calendario, del dashboard y de las tablas han cambiado.
- Pendiente o problemas: el resto de E-38 (el servidor no borra educandos por la ruta genérica, quitar
  `educandos.borrar`) sigue pendiente.
- Ajuste (pedido después): con un día marcado, «Nuevo evento» abre el formulario con ese día como inicio y fin, a la hora
  del tipo elegido (`formulario.mostrar(null, "id", {fecha})`); sin día marcado, las fechas salen vacías como antes.

## 2026-12-16 · E-36 (parte 1) · Base de idiomas y textos fuera del código
- Rama / commit: `feat/E-36-idiomas-parte1` (de `05befa9` a `785331c`, un commit por vista).
- Qué se ha hecho: todos los textos visibles de la aplicación pasan a `public/idiomas/es.json`, agrupados por vista
  (unas 980 claves). El cliente los lee con la clase `IngeriarIdioma` (`idioma.texto()`) y el servidor con `texto()`
  de `server/idioma/idioma.php`, que usa el mismo fichero. Las fechas, los números y los importes se muestran con
  `Intl` según el idioma, y `<html lang>` también. La aplicación se ve igual que antes, en castellano, salvo pequeñas
  correcciones (singulares, nombres de campo con tildes, títulos «Nuevo educando»).
- Archivos creados o modificados:
  - Nuevos: `public/idiomas/es.json`, `public/nucleo/idioma.js`, `server/idioma/idioma.php`.
  - Cliente: todos los módulos de `public/nucleo/`, `codigo.js`, `login.js`, `instalador.js`, `index.html`,
    `login.html`, `instalador.html` y `estilo.css`.
  - Servidor: todas las API de `server/api/`, `server/auth/`, `server/dominio/`, `server/data/almacenamiento.php`,
    `server/data/database.php`, `server/servicios/salida.php`, `server/copias/comun-copias.php` y
    `server/instalacion/ModeloDatos.php`.
  - Pruebas: `server/pruebas/pruebas.php` (IDI-01 a IDI-03; AUT-03 compara con `texto()`).
- Decisiones técnicas y motivo:
  - Sin librerías y sin la extensión intl de PHP, que no viene instalada en todos los servidores. En el cliente se usa
    `Intl` del navegador (fechas, números, importes y regla de plural); en PHP, la regla «1 → uno, el resto → otros».
  - Las frases con datos son una sola clave con variables (`{nombre}`, `{n}`), nunca trozos unidos en el código,
    porque cada idioma ordena la frase a su manera. Los plurales son `{"uno": …, "otros": …}`.
  - Si falta una clave en un idioma se usa la castellana, y si tampoco existe, la propia clave.
  - `textoOpcional()` para los textos que dependen de un dato: nombres de tablas y campos, la descripción del
    dashboard por cargo y el título del formulario por tabla («Nuevo educando», «Nueva factura»).
  - El código no decide nada por un texto visible: la exportación descarta la columna de acciones por la clase
    `no-exportar`, no por llamarse «Acciones».
  - Los valores guardados no se traducen (estados, «uds» del inventario, nombres de tipos de evento antiguos). Las
    constantes de PHP no pueden llamar a `texto()`, así que `PermisoEducando::NOMBRES` pasa a `CODIGOS` con el método
    `nombres()`, y el instalador saca los nombres de las semillas con `nombreSemilla()`.
  - El instalador sigue en castellano (decisión del usuario), pero sus textos también están en `es.json`. Los scripts
    de terminal (`copia.php`, `restaurar.php`, migraciones, `generar-modelo.php`) se quedan con sus mensajes en el
    código: solo los ve quien administra el servidor.
  - Nueva norma en `CLAUDE.md`: ningún texto visible se escribe en el código.
- Requisitos que cubre (RF/RNF): RNF-06 y RNF-05 (base para varios idiomas), RF-07 (la configuración también usa
  los textos del fichero).
- Cómo probarlo (pasos): `php server/pruebas/pruebas.php <url> --confirmar` contra una base de pruebas (188 de 188;
  IDI-02 comprueba que toda clave usada en `public/` y `server/` existe en `es.json`) y
  `pruebas-instalador.php` contra una base vacía (7 de 7). Recorrer todas las vistas: los textos son los de antes. Cambiar
  un texto en `es.json` y ver que cambia en la pantalla sin tocar el código.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (requisito nuevo de idiomas), 2.5 (textos e
  interfaz), Desarrollo de interfaces (internacionalización con `Intl` y ficheros de textos) y la descripción de
  la arquitectura (nuevos `idioma.js` e `idioma.php`).
- Pendiente o problemas: parte 2 de E-36 (`va.json` y `en.json`, selector en «Mis preferencias», idioma guardado en
  la cuenta). `idiomaActual()` devuelve siempre `es` hasta entonces. IDI-02 no comprueba las claves que se forman
  uniendo un prefijo y un código (`configuracion.campo_` + clave…); esas se revisaron a mano en el navegador.

## 2026-12-10 · E-21 · Misma celda de documentos para el monitor y el tutor
- Rama / commit: `feat/E-21-ausencia-por-actividad`
- Qué se ha hecho: la vista de asistencia del monitor pierde la columna «Acciones»: cada documento del evento
  (circular y autorización de ausencia) lleva sus iconos en su propia celda, debajo del estado, y no se exportan ni se
  imprimen. La ventana de asistencia del tutor usa la misma celda, los mismos colores y los iconos en el mismo orden
  (ver, descargar la plantilla, subir), con columnas «Circular» y «Ausencia» en lugar de «Circular / entrega». Se
  quita del todo la plantilla de prueba `autorizacion_campamento` de los datos de ejemplo.
- Archivos creados o modificados: `public/nucleo/documentos.js` (`pintarDocumentoEvento`, subida desactivada),
  `public/nucleo/asistencia-evento.js`, `public/nucleo/calendario.js` (`pintarDocumentoTutor`), `public/codigo.js`,
  `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261210g`),
  `server/pruebas/datos-ejemplo.php`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Una sola función pinta la celda en las dos vistas: estado, observaciones si hay que corregir y una fila de iconos
    con `.no-exportar`. Los iconos que no tocan dejan un hueco para que queden alineados en todas las filas.
  - Fuera de plazo, el tutor ve el icono de subir desactivado con el motivo en el título (el servidor lo sigue
    comprobando). Si el educando no asiste, la celda muestra «—» sin iconos.
  - Al responder «No», el cliente olvida la circular entregada, igual que hace el servidor.
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos): como monitor, abrir un evento con circular y ver que no hay columna «Acciones» y que al
  exportar a CSV o imprimir no salen los iconos. Como tutor, abrir el mismo evento en el calendario: mismas columnas y
  mismos iconos; con el plazo cerrado, el icono de subir sale gris. Pruebas automáticas: 185 de 185.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (vista de asistencia y ventana del tutor), capturas de
  la interfaz.
- Pendiente o problemas: ninguno.

## 2026-12-10 · E-21 · Autorización de ausencia por actividad
- Rama / commit: `feat/E-21-ausencia-por-actividad`
- Qué se ha hecho: la autorización para ausentarse deja de ser una ficha permanente y se entrega por evento y
  educando, opcional y solo si asiste. La entrega el tutor desde su ventana de asistencia del calendario (dentro del
  plazo del evento) o un monitor desde la vista de asistencia (también fuera de plazo). Se guarda en la carpeta del
  educando en la ronda del evento y se revisa en la nueva columna «Ausencia» de la vista de asistencia, con el botón
  de revisión común de E-20. El catálogo de documentos queda en dos grupos: fichas permanentes y documentos por
  actividad (la circular de participación y la autorización de ausencia).
- Archivos creados o modificados: `server/data/migraciones/2026-12-ausencia-por-actividad.sql` (nuevo),
  `server/data/schema.sql`, `server/data/semillas/documentos-base.sql`, `server/data/modelo.json`,
  `server/api/archivo.php`, `server/api/documentos.php`, `server/api/superapi.php`, `server/dominio/Educando.php`,
  `server/pruebas/pruebas.php`, `public/nucleo/calendario.js`, `public/nucleo/asistencia-evento.js`,
  `public/nucleo/documentos.js`, `public/nucleo/tabla.js`, `public/nucleo/utilidades.js`, `public/estilo.css`,
  `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261210f`), `noteas.md`,
  `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`.
- Decisiones técnicas y motivo:
  - Tipo nuevo `actividad` en `documentos_base` en lugar de desactivar la autorización (decisión del usuario): un
    documento inactivo no deja descargar su plantilla. El tipo `participacion` desaparece y la circular se reconoce por
    su código. La migración amplía el ENUM, cambia las filas y quita el valor viejo, sin perder datos.
  - Tabla propia `ausencias_evento` (la de fichas es única por educando y documento) con el mismo flujo de revisión.
  - `archivo.php`: la validación del archivo, la carpeta de la ronda y el borrado del archivo anterior pasan a funciones
    que usan la circular y la autorización. Errores en texto: `utilidades.enviarArchivo` los muestra.
  - La ronda vencida (E-16) y el borrado de un educando borran también sus autorizaciones.
  - En la vista de asistencia, la columna «Ausencia» va antes de «Acciones» para que el buscador por columnas siga
    coincidiendo con el orden de las celdas; sus iconos tienen huecos fijos para quedar alineados.
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): aplicar `2026-12-ausencia-por-actividad.sql`. En Configuración → Documentos base, ver los dos
  grupos y subir la plantilla de la autorización. Como tutor, en un evento con el plazo abierto, responder «Sí» y
  entregar la autorización. Como monitor, en la vista de asistencia del evento, verla, marcarla correcta o pedir
  corrección, y entregar otra en nombre de un educando. Pruebas automáticas AUS-01 a AUS-12 y RON-04.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (gestión documental y eventos), 2.6 (RF-03 y RF-04),
  modelo de datos (`ausencias_evento` y el tipo de `documentos_base`), plan de pruebas.
- Pendiente o problemas: ninguno nuevo. Sigue pendiente aparte que el borrado de un educando desde la tabla deje sus
  archivos en `storage/` (visto en E-20).

## 2026-12-10 · E-20 · Permisos de los educandos
- Rama / commit: `feat/E-20-permisos-educandos`
- Qué se ha hecho: cada educando tiene cuatro permisos (grupos de WhatsApp, volver solo a casa, vehículo privado e
  imagen y vídeo). Al marcar como correcto un documento que los recoge (la ficha de inscripción, los cuatro; cada
  circular específica, el suyo; las dos de imagen, el mismo), se despliega debajo un panel en el que quien revisa
  indica Sí o No en cada uno, con el icono para abrir el documento. La tabla de educandos muestra una columna por
  permiso con ✓, ✗ o — (sin datos) y, al pasar el ratón, de qué documento sale y cuándo. La revisión de las fichas y
  la de las circulares de los eventos (E-22) usan ahora el mismo botón.
- Archivos creados o modificados: `server/dominio/PermisoEducando.php` (nuevo),
  `server/data/migraciones/2026-12-permisos-educandos.sql` (nuevo), `server/data/schema.sql`,
  `server/data/modelo.json`, `server/api/documentos.php`, `server/api/superapi.php`, `server/dominio/Educando.php`,
  `server/pruebas/pruebas.php`, `public/nucleo/documentos.js`, `public/nucleo/tabla.js`,
  `public/nucleo/asistencia-evento.js`, `public/estilo.css`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261210e`), `noteas.md`, `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`.
- Decisiones técnicas y motivo:
  - Un documento correcto no implica un «sí» (decisión del usuario): el servidor exige un `si` o un `no` para cada
    permiso del documento al marcarlo como correcto (400 si falta) y solo guarda los que recoge ese documento. «A
    corregir» y volver a entregar no los tocan. Revisión y permisos se guardan en una transacción.
  - Los permisos solo se ven en la tabla de educandos, no en la vista de asistencia (decisión del usuario). Se leen
    todos en una consulta, como los usuarios relacionados de E-27; los tutores solo reciben los de sus educandos.
  - El panel se despliega en la propia lista de documentos (no otra ventana encima del modal) y usa radios
    obligatorios: el navegador no deja guardar sin elegir. Sin valor previo no hay nada marcado.
  - Botón de revisión común `IngeriarDocumentos.crearBotonRevision`: antes había dos copias (fichas y E-22). Lo
    reutilizará E-21.
  - `modelo.json` regenerado; las tablas se dejan en orden alfabético, como estaban (el generador las ordena por la
    hora de creación, que no significa nada).
- Requisitos que cubre (RF/RNF): RF-02, RF-04, RNF-03, RNF-06.
- Cómo probarlo (pasos): aplicar `2026-12-permisos-educandos.sql`. Como tutor, entregar la ficha de inscripción. Como
  monitor, abrir la documentación del educando, pulsar «correcto» en la ficha, marcar Sí/No y guardar; al cerrar la
  ventana, la tabla de educandos muestra los cuatro permisos. Revisar después la autorización de WhatsApp con otro
  valor: solo cambia esa columna. Pruebas automáticas PED-01 a PED-11.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (gestión de educandos), 2.6 (RF-02 «Permisos y
  autorizaciones» y RF-04), modelo de datos (tabla nueva `educandos_permisos`), plan de pruebas.
- Pendiente o problemas: el borrado de un educando desde la tabla (`ruta=borrar`) borra sus filas pero deja sus
  archivos en `storage/` (ya pasaba antes de E-20; la prueba PED-11 los limpia ella misma). Se propone como encargo aparte.

## 2026-12-10 · E-15 (ajuste) · Quitar el filtro de ubicación del inventario
- Rama / commit: `feat/E-15-arbol-con-lineas`
- Qué se ha hecho: el botón «Todo el material» iba al revés: azul cuando ya se veía todo (y no servía) y gris cuando
  se podía usar. Ahora, sin filtro, sale desactivado y en gris; con una ubicación elegida, con el color de acción.
  Además, pulsar otra vez la ubicación seleccionada en el árbol quita el filtro (decisión del usuario: se mantiene
  el botón y se añade el clic).
- Archivos creados o modificados: `public/nucleo/inventario.js`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261210d`), `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: el nombre de la ubicación seleccionada lleva `aria-pressed="true"` y su `title` dice
  que quita el filtro, para que se descubra al pasar el ratón y lo anuncie el lector de pantalla.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): Inventario → Tabla. Sin filtro, «Todo el material» está desactivado. Pulsar una ubicación:
  el botón se activa; pulsarla otra vez o pulsar el botón vuelve a mostrar todo el material.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-10 · E-15 (ajuste) · El inventario se abre en la vista Tabla
- Rama / commit: `feat/E-15-arbol-con-lineas`
- Qué se ha hecho: la pestaña Inventario se abre en la vista Tabla en lugar del Plano, y el botón «Tabla» va antes
  que «Plano». Cambia la decisión de E-15, en la que el plano era la vista principal y la tabla la alternativa
  (decisión del usuario, 2026-12-10).
- Archivos creados o modificados: `public/nucleo/inventario.js`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261210c`), `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: la vista inicial es el valor de `this.vistaInventario` en el constructor
  (`"tabla"` o `"plano"`); no se guarda la última vista elegida, como hasta ahora.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): entrar en Inventario: se ve la tabla con el árbol de ubicaciones; «Plano» sigue funcionando.
- Impacto en la memoria (apartados que habría que revisar): la descripción del inventario si dice que se abre en el
  plano o que la tabla es la vista alternativa.
- Pendiente o problemas: ninguno.

## 2026-12-10 · E-15 (ajuste) · Árbol de ubicaciones con líneas de ruta de carpetas
- Rama / commit: `feat/E-15-arbol-con-lineas`
- Qué se ha hecho: en la vista Tabla del inventario, el árbol de ubicaciones solo se distinguía por la sangría.
  Ahora cada ubicación de dentro se une a la de arriba con líneas como una ruta de carpetas: ├ para las que tienen
  hermanas debajo, └ para la última y │ bajando hasta la siguiente hermana. El primer nivel va sin líneas.
- Archivos creados o modificados: `public/estilo.css` (sección del inventario), `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261210b`, luego `c`), `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: solo CSS, sin tocar `inventario.js`. Cada `li` interior dibuja con `::before` la
  línea vertical (salvo el último) y su `.nodo-ubicacion` dibuja el codo hasta el 50 % de su altura, así queda
  centrado aunque cambie la altura de la fila. Color: mezcla a partes iguales de `--color_borde` y
  `--color_secundario` (con solo el borde apenas se veían), así sigue al tema claro y al oscuro.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): Inventario → vista Tabla, con ubicaciones de dos o tres niveles; comprobar ├ y └ y que la
  línea vertical se corta en la última hermana.
- Impacto en la memoria (apartados que habría que revisar): ninguno (si hay captura del inventario, se puede renovar).
- Pendiente o problemas: ninguno.
## 2026-12-09 · E-27 (ajuste) · Educandos relacionados en la fila desplegable de los usuarios
- Rama / commit: `feat/E-27-educandos-de-usuario`
- Qué se ha hecho: la fila «▸ Datos» de cada usuario muestra, debajo del DNI y el domicilio, la lista
  «Educandos relacionados» con el nombre de cada educando y la relación (Madre, Padre, Tutor legal o «Sin indicar»).
  Los educandos dados de baja salen con la marca «(baja)». Es la lista inversa a la de los educandos.
- Archivos creados o modificados: `server/api/superapi.php`, `public/nucleo/tabla.js`, `public/estilo.css`,
  `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209ze`), `noteas.md`,
  `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: el servidor solo envía `educandos_vinculados` a quien tiene `usuarios.gestionar`,
  igual que el DNI y el domicilio (decisión del usuario). Una sola consulta preparada para todos los usuarios, sin
  consultas por fila. `crearListaRelacionados` recibe el título y el texto vacío y sirve para las dos tablas, con
  los mismos estilos.
- Requisitos que cubre (RF/RNF): RF-01 (gestión de usuarios), RNF-06.
- Cómo probarlo (pasos): entrar como administración, abrir Usuarios y pulsar «▸ Datos» en un tutor: salen sus
  educandos y la relación. Con un monitor (sin `usuarios.gestionar`) no aparece el botón.
- Impacto en la memoria (apartados que habría que revisar): ninguno nuevo (gestión de usuarios, si se describe la
  fila desplegable).
- Pendiente o problemas: no se han lanzado las pruebas automáticas (no había base de pruebas montada); se comprobó
  la consulta en solo lectura y la sintaxis de PHP y JS.

## 2026-12-09 · E-22 (ajuste) · El botón de ZIP se ve siempre, con el motivo si no se puede usar
- Rama / commit: `feat/E-22-zip-visible`
- Qué se ha hecho: el usuario no veía el botón porque solo aparecía si el evento llevaba circular, y desde que los
  datos del evento son los del tutor la vista ya no dice si la lleva. Ahora se ve siempre que se tenga
  `documentos.ver_todos`; si no se puede usar, sale desactivado y con el motivo al lado («Este evento no lleva
  circular» o «Nadie ha entregado todavía la circular»).
- Archivos creados o modificados: `public/nucleo/asistencia-evento.js`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261209zd`), `noteas.md`.
- Decisiones técnicas y motivo: sin circular, el tramo «asiste_entregada» cuenta a todos los que asisten, así que el
  botón se desactiva por no llevar circular antes de mirar el recuento.
- Requisitos que cubre (RF/RNF): RF-04, RNF-06.
- Cómo probarlo (pasos): abrir un evento sin circular y otro con circular; en el primero el botón sale desactivado
  con el motivo.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-22 (ajuste) · Un botón de ZIP que sigue a la gráfica, también para todas las secciones
- Rama / commit: `feat/E-22-zip-todas-secciones`
- Qué se ha hecho: el botón de descarga de circulares estaba dentro del detalle de cada sección y el usuario no lo
  encontraba. Ahora hay un solo botón en la cabecera, junto a «Exportar», que cambia como la tabla según la gráfica:
  con la vista general, «Descargar todas las circulares (ZIP)», con una carpeta por sección; con una sección abierta,
  «Descargar circulares de <sección> (ZIP)». Si el evento convoca a una sola sección, descarga la suya.
- Archivos creados o modificados: `server/api/archivo.php`, `public/nucleo/asistencia-evento.js`,
  `public/nucleo/dashboard.js` (se quita el gancho `accionesSeccion`), `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209zc`), `server/pruebas/pruebas.php`,
  `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo: `archivo.php?tipo=zip&evento=` sin `seccion` devuelve las circulares de todas las
  secciones convocadas, cada una en la carpeta con el nombre de su sección (`Tropa/Apellidos, Nombre.pdf`); con
  `seccion`, igual que antes. El botón se desactiva si en lo elegido nadie ha entregado la circular.
- Requisitos que cubre (RF/RNF): RF-04.
- Cómo probarlo (pasos): MAN-82 (actualizada). Prueba automática ZIP-04; con `php-zip` ya instalado, ZIP-02 a ZIP-04
  comprueban el contenido real del ZIP: 162 de 162.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (descarga de circulares por sección o de todo el evento).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Carga más rápida y dashboard sin parpadeo
- Rama / commit: `feat/E-27-rendimiento-carga`
- Qué se ha hecho: Educandos, el dashboard y la vista de asistencia de un evento tardaban en cargar. La causa estaba en
  el servidor: al calcular la sección de cada educando se hacían dos consultas por educando, una de ellas a
  `information_schema`. Ahora se hacen una vez por petición. Además, al cerrar la ventana de un pendiente desde el
  dashboard ya no parpadea ni vuelve arriba.
- Archivos creados o modificados: `server/api/superapi.php`, `public/nucleo/dashboard.js`, `public/codigo.js`,
  `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209zb`), `noteas.md`.
- Decisiones técnicas y motivo:
  - `tablaExiste()` y el catálogo de secciones de `seccionEducando()` se guardan en variables `static` durante la
    petición. Cada petición es un proceso nuevo de PHP, así que un cambio en el catálogo se ve en la siguiente.
  - Medido con los 100 educandos ficticios de `demo.sql`: educandos de 0,35 s a 0,02-0,04 s; vista de asistencia de
    0,30 s a 0,02 s; dashboard del tutor de 0,05 s a 0,02 s. Con más educandos la diferencia crece.
  - El parpadeo venía de que `render()` cambiaba todo el dashboard por «Cargando dashboard...» mientras esperaba los
    datos, y eso devolvía el scroll arriba. Con `render({recargar: true})` se deja el contenido hasta tener los datos
    nuevos, se cambia de una vez y se conserva el scroll.
- Requisitos que cubre (RF/RNF): RNF de rendimiento y usabilidad (RNF-06).
- Cómo probarlo (pasos): abrir Educandos, el dashboard y la vista de asistencia; como tutor, abrir un pendiente del
  dashboard con la página desplazada, cerrarlo y comprobar que no parpadea ni sube. Pruebas automáticas: 161 de 161.
- Impacto en la memoria (apartados que habría que revisar): ninguno (si se habla de rendimiento, este dato sirve).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-22 (ajuste) · Cabecera de la vista de asistencia como las demás vistas
- Rama / commit: `feat/E-22-cabecera-vista`
- Qué se ha hecho: el título de la vista de asistencia de un evento estaba pegado a los datos del evento. Ahora la
  cabecera usa `.cabecera-tabla`, como Educandos, Facturas o el dashboard: «← Volver al calendario» y el título a la
  izquierda, la exportación a la derecha y 20 px de separación con lo de debajo.
- Archivos creados o modificados: `public/nucleo/asistencia-evento.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209za`), `noteas.md`.
- Decisiones técnicas y motivo: se reutiliza la clase común en lugar de márgenes propios, para que todas las vistas
  tengan la misma separación; `.cabecera-asistencia-evento` solo deja que la exportación baje de línea si el nombre
  del evento es largo. Comprobado con una captura de Firefox headless con datos ficticios.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): abrir un evento desde el calendario como scouter.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-22 (ajuste) · Datos del evento como en la ventana del tutor
- Rama / commit: `feat/E-22-informacion-evento`
- Qué se ha hecho: la vista de asistencia de un evento muestra los datos del evento con el mismo bloque que ve el
  tutor al responder (responsable, fechas, lugar, municipio, provincia, comunidad, tipo y secciones convocadas) y,
  debajo, el plazo en el mismo aviso amarillo («Las familias pueden responder y entregar la circular hasta el…»).
- Archivos creados o modificados: `public/nucleo/calendario.js`, `public/nucleo/asistencia-evento.js`,
  `public/codigo.js`, `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html`
  (versión `?v=20261209z`), `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo: el bloque sale a un método `crearInformacionEvento(evento)` del calendario que usan
  las dos pantallas, en lugar de copiarlo. La vista recibe el evento del calendario (que ya trae responsable, tipo y
  convocatorias), así que no hace falta cambiar el servidor.
- Requisitos que cubre (RF/RNF): RF-03, RNF-06.
- Cómo probarlo (pasos): MAN-78 (los datos del evento se ven como en la ventana del tutor).
- Impacto en la memoria (apartados que habría que revisar): ninguno nuevo (capturas de la vista de asistencia).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-22 (parte 2) · Revisión de circulares y ZIP por sección
- Rama / commit: `feat/E-22-parte2-revision-zip`
- Qué se ha hecho: la circular de participación se revisa como la documentación (correcta / a corregir con
  observaciones). En la vista de asistencia de un evento la columna Circular dice «Falta», «Por revisar», «Correcta»
  o «A corregir» (con lo que hay que corregir) y cada fila tiene iconos para abrir, descargar y revisar la circular.
  El detalle de cada sección de la gráfica tiene «Descargar circulares (ZIP)». El tutor ve «Circular a corregir» con
  las observaciones en su dashboard y el resultado de la revisión en la ventana de asistencia; al volver a subirla,
  vuelve a «por revisar».
- Archivos creados o modificados: `server/data/migraciones/2026-12-revision-circulares.sql` (nuevo),
  `server/data/schema.sql`, `server/data/modelo.json`, `server/api/archivo.php`, `server/api/documentos.php`,
  `server/api/superapi.php`, `server/api/instalar.php`, `public/instalador.js`, `public/codigo.js`,
  `public/nucleo/asistencia-evento.js`, `public/nucleo/dashboard.js`, `public/nucleo/calendario.js`,
  `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209y`),
  `server/pruebas/pruebas.php`, `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - La revisión va en columnas nuevas de `educandos_asistencias` (`estado_circular`, `observaciones_circular`,
    `circular_revisada_por`, `circular_revisada_en`) y no en `documentos_educando`, porque cada circular es de un
    educando **y un evento** y esa tabla tiene clave única (educando, documento). Mismos estados y reglas que E-14.
  - La ruta es `documentos.php?accion=revisar_circular` con el permiso `documentos.revisar`; la validación del
    estado y de las observaciones se comparte con `revisar` (función `datosRevision`).
  - Al volver a subir la circular, el estado vuelve a «pendiente» y se borra el archivo anterior de `storage/` (antes
    se quedaba huérfano; con las correcciones pasará a menudo).
  - ZIP: `archivo.php?tipo=zip&evento=&seccion=` con el permiso `documentos.ver_todos`. Solo lleva las circulares
    entregadas de los educandos que asisten, cada una como «Apellidos, Nombre.ext»; las cabeceras
    `X-Circulares-Entregadas` y `X-Circulares-Faltan` dicen cuántas van y cuántas faltan, y la vista lo muestra.
    Queda en `registro_accesos` (recurso `circulares`). La sección se calcula igual que en la vista. Sin `php-zip`,
    501 con un mensaje claro; el instalador avisa.
  - Los iconos solo se pintan si el usuario tiene el permiso (la vista recibe `permisos`), pero el servidor lo vuelve
    a comprobar en cada petición. Tras revisar se actualiza solo la fila, para no perder el filtro ni el orden.
  - Las columnas de autorización de ausencia (E-21) y de permisos (E-20) pasan a esos encargos.
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos): aplicar la migración; como tutor, subir la circular de un evento; como scouter, abrir el
  evento en el calendario, pedir corrección con un texto, ver que la tabla dice «A corregir»; como tutor, ver el
  aviso en el dashboard y volver a subirla; como scouter, marcarla como correcta y descargar el ZIP de la sección.
  Pruebas automáticas REV-01 a REV-07 y ZIP-01 a ZIP-03; manuales MAN-81 y MAN-82.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (control de asistencia y gestión documental),
  2.6 (RF-03 y RF-04), modelo de datos (`educandos_asistencias`), requisitos del servidor (`php-zip`).
- Pendiente o problemas: `php-zip` no está instalado en este equipo, así que el ZIP no se ha podido descargar de
  verdad: la prueba ZIP-03 comprueba el 501 y, con la extensión instalada, el contenido del ZIP. Falta pasar MAN-82
  tras `sudo apt install php-zip` y reiniciar Apache. Hay que aplicar la migración en la base local.

## 2026-12-09 · E-27 (ajuste) · Estilos de impresión
- Rama / commit: `feat/E-27-estilos-impresion`
- Qué se ha hecho: «Imprimir» (y guardar como PDF desde el navegador) se ve bien en toda la aplicación: solo el
  contenido de la vista, en negro sobre blanco, sin menú, botones, buscadores ni sombras; tablas a todo el ancho con
  la cabecera legible y repetida en cada página; filas que no se parten; gráficas más pequeñas. Opción 1 de las
  propuestas al usuario (la 2, un informe propio para imprimir, queda por si hace falta).
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/tabla.js`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209x`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo:
  - Los navegadores no imprimen los fondos por defecto: la cabecera de las tablas (texto blanco sobre el color
    principal) salía en blanco sobre blanco. En impresión todo va en negro sobre blanco y los estados se distinguen sin
    color («Sin responder» en cursiva, «Falta» en negrita). Solo las muestras de color de las leyendas se imprimen con
    su color (`print-color-adjust: exact`).
  - La página fluye: `html`, `body`, `main` y `section` sin alturas fijas ni `overflow`, porque si no solo salía lo
    visible en pantalla.
  - Antes las tablas tenían `break-inside: avoid`, que impide partir una tabla larga entre páginas; ahora se evita
    partir cada fila y la cabecera (`thead`) se repite en cada página.
  - La flecha «↕» de las cabeceras ordenables va en su propio `span` (`.flecha-orden`) para ocultarla en papel.
  - Comprobado con una captura de Firefox en modo headless aplicando las reglas de impresión a una página de prueba
    con datos ficticios.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): en la vista de asistencia de un evento, en Educandos y en el dashboard, «Exportar como… →
  Imprimir» y ver la vista previa (MAN-80).
- Impacto en la memoria (apartados que habría que revisar): exportación e impresión.
- Pendiente o problemas: si para los tutores no basta, opción 2 (informe propio para imprimir).

## 2026-12-09 · E-22 (parte 1, ajuste) · Tabla con buscador y orden comunes, una sola sección y listas más claras
- Rama / commit: `feat/E-22-reutilizar-tabla`
- Qué se ha hecho:
  - La tabla de la vista de asistencia tiene el mismo buscador por columna y el mismo orden al pulsar las cabeceras
    que la tabla de educandos. El filtro de sección de la gráfica se suma al buscador.
  - Si el evento solo tiene una sección, la gráfica se abre directamente en el detalle de esa sección (sin
    «← Todas las secciones»). Vale también para el dashboard.
  - Detalle de una sección: arriba, un resumen con todos los estados y su número (los vacíos, atenuados); debajo, solo
    las listas de los estados que tienen a alguien, a todo el ancho y en tantas columnas como quepan. Antes, si nadie
    había respondido, una lista larguísima quedaba al lado de tres cajas con «Nadie».
  - Los datos del evento (fecha, lugar, circular, plazo) se descolocaban en la rejilla; cada etiqueta va ahora con su
    valor.
- Archivos creados o modificados: `public/nucleo/tabla.js`, `public/nucleo/asistencia-evento.js`,
  `public/nucleo/dashboard.js`, `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html`
  (versión `?v=20261209w`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Reutilizar en vez de duplicar (petición del usuario): nueva clase `IngeriarTablaComun` en `tabla.js` con
    `hacerOrdenable(tabla)`, `crearControlesFiltro(columnas)`, `filtrarFilas(tablas, columna, texto, filtroExtra)` y
    `ordenSeccion(codigo)`. `IngeriarTabla` pasa a usarlas (mismo comportamiento) y la vista de asistencia también.
  - Orden por sección: antes había una lista fija de secciones en el código; ahora la celda lleva en `data-orden` su
    posición en el catálogo de Configuración, así sirve para cualquier grupo. Las comparaciones usan
    `localeCompare(…, "es", {numeric: true})`, que ordena bien los números (id, importes).
  - La mano en las cabeceras sale de la clase `.th-ordenable`, que pone `hacerOrdenable`; antes dependía de estar en
    `.vista-tabla`.
  - Comprobado con capturas de Firefox en modo headless sobre una página de prueba con datos ficticios (una sección sin
    respuestas, varias secciones y la tabla de educandos ordenada por sección).
- Requisitos que cubre (RF/RNF): RF-03, RNF de usabilidad.
- Cómo probarlo (pasos): MAN-78 (ampliada) y, en Educandos, buscar y ordenar como antes (MAN-79).
- Impacto en la memoria (apartados que habría que revisar): interfaz (tablas reutilizables).
- Pendiente o problemas: la impresión de la vista no se veía bien; se resuelve en la entrada siguiente (estilos de
  impresión).

## 2026-12-09 · E-22 (parte 1, ajuste) · La vista de asistencia se abre al pulsar el evento
- Rama / commit: `feat/E-22-asistencia-al-pulsar`
- Qué se ha hecho: se quita el botón «Asistencia» del panel lateral del calendario. Para monitores y administración,
  pulsar un evento en el mes abre su vista de asistencia; «Editar» y «Borrar» se quedan en el panel lateral. El tutor
  sigue respondiendo al pulsar el evento, como antes.
- Archivos creados o modificados: `public/nucleo/calendario.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209v`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo: petición del usuario. `puedeVerAsistencia()` decide qué hace el clic: tutor →
  responder; con `asistencia.ver_todas` → vista de asistencia; si no, editar (por si un cargo edita eventos sin ver
  las asistencias). El texto que aparece al pasar el ratón lo indica. Se borra la clase `.boton-asistencia`.
- Requisitos que cubre (RF/RNF): RF-03, RNF de usabilidad.
- Cómo probarlo (pasos): como scouter, pulsar un evento del mes → vista de asistencia; «Editar» y «Borrar» en el
  panel lateral (MAN-78 actualizada).
- Impacto en la memoria (apartados que habría que revisar): ninguno nuevo.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-22 (parte 1) · Vista de asistencia de un evento
- Rama / commit: `feat/E-22-vista-asistencia-evento`
- Qué se ha hecho: E-22 se divide en dos partes (decisión del usuario). La parte 1 es una vista propia, como el
  calendario o el inventario, a la que monitores y administración llegan con el botón «Asistencia» de cada evento del
  calendario. Muestra las fechas, el lugar, si hay circular y la fecha límite para responder y entregar; la gráfica de
  asistencia del dashboard para ese evento; y una tabla con nombre, apellidos, sección, asistencia («Sí», «No», «Sin
  responder») y, si hay circular, «Entregada», «Falta» o «—» (no asiste). Al pulsar una sección en la gráfica se ve su
  detalle y la tabla se filtra a esa sección; «← Todas las secciones» la vuelve a mostrar entera. Se puede imprimir o
  exportar en HTML, CSV y JSON con el filtro aplicado. «← Volver al calendario» vuelve al mes que se estaba viendo.
- Archivos creados o modificados: `public/nucleo/asistencia-evento.js` (nuevo), `public/nucleo/dashboard.js`,
  `public/nucleo/calendario.js`, `public/nucleo/exportacion.js`, `public/codigo.js`, `public/index.html`,
  `public/estilo.css`, `server/api/superapi.php`, `server/pruebas/pruebas.php`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261209u`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Vista completa y no ventana: la exportación trabaja sobre la sección principal, cabe la gráfica con una tabla
    larga y deja sitio a los botones de ZIP de la parte 2.
  - Servidor: ruta `asistencia_evento&evento=` con `asistencia.ver_todas` (los tutores reciben 403, sin permiso
    nuevo). El recuento sale de una función común, `estadoAsistenciaEvento()`, que ahora usa también el bloque del
    sábado del dashboard: los dos dan siempre lo mismo (prueba ASI-05). Devuelve el plazo con
    `Evento::ventanaRespuestas` (E-18).
  - Cliente: la gráfica del dashboard se saca a `crearGraficaAsistencia(datos, alCambiarSeccion)` y la reutilizan el
    dashboard y la vista; `alCambiarSeccion` recibe la sección pulsada (o null) para filtrar la tabla.
  - Exportación: las filas filtradas se ocultan con estilo en línea y la exportación ya las omitía; el título de la
    tabla (`aria-label`) incluye la sección. Nueva clase `.no-exportar` para que los botones «Volver» no salgan en el
    HTML exportado ni al imprimir.
  - Sección de cada educando: la de hoy, como en el dashboard, para que los recuentos coincidan.
  - Sin estado de revisión de la circular (petición del usuario; va en la parte 2).
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RNF-03.
- Cómo probarlo (pasos): como scouter, Calendario → «Asistencia» en un evento (MAN-78): pulsar una sección, exportar
  en CSV (solo esa sección) e imprimir; como tutor no aparece el botón. Pruebas ASI-01 a ASI-05: 151/151.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (control de asistencia), 2.6 (RF-03), vistas de la
  aplicación y plan de pruebas.
- Pendiente o problemas: parte 2 de E-22 (ZIP, revisión de la circular, columnas de E-20 y E-21).

## 2026-12-09 · E-27 (ajuste) · Nombres en dos columnas en el detalle de las gráficas del dashboard
- Rama / commit: `feat/E-27-listas-dashboard`
- Qué se ha hecho: en el detalle de una sección de la gráfica de asistencia y documentación, los educandos de cada
  estado salen en dos columnas en lugar de una lista vertical, para aprovechar el ancho y desplazar menos.
- Archivos creados o modificados: `public/estilo.css`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261209t`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: la lista (`ul`) pasa a rejilla de dos columnas, sin viñetas (en la segunda columna se
  montaban sobre la primera); «Nadie» ocupa las dos. Cada tramo pide 280 px como mínimo (antes 180) para que quepan.
  Se mantiene el alto máximo con desplazamiento por si hay muchos nombres.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): Dashboard → pulsar una sección de la gráfica: cada estado muestra sus educandos en dos
  columnas.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-34 (ajuste) · Colores por defecto más vivos y muestra como la cabecera
- Rama / commit: `feat/E-34-ajuste-colores`
- Qué se ha hecho: los colores por defecto pasan a un rojo más fuerte (#d32f2f) y un azul claro más azul (#bbdefb), a
  petición del usuario. La muestra de Configuración, que era una tira suelta de 12 px y se veía rara, es ahora una
  cabecera en miniatura (fondo del color principal) con la franja abajo, como se verá arriba.
- Archivos creados o modificados: `server/api/superapi.php`, `server/data/config.php`, `public/nucleo/configuracion.js`,
  `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209s`),
  `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: los colores por defecto están en cuatro sitios (constante del servidor, `config.php`
  del repositorio, respaldo de `configuracion.js` y respaldo del CSS) y se cambian en todos. Solo afectan a las
  instalaciones que no han guardado colores propios.
- Requisitos que cubre (RF/RNF): RF-07, RNF de usabilidad.
- Cómo probarlo (pasos): sin colores guardados, la cabecera muestra rojo y azul claro; en Apariencia la muestra parece
  una cabecera pequeña (MAN-77).
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-34 · Colores de la pañoleta en la cabecera
- Rama / commit: `feat/E-34-colores-panoleta`
- Qué se ha hecho: el borde inferior de la cabecera es una franja de 6 px con los colores de la pañoleta del grupo en
  rayas diagonales intercaladas. En Configuración → Apariencia, «Colores de la pañoleta» tiene una muestra, un
  selector con «Quitar» por color y «+ Añadir color». Por defecto, rojo claro (#ef5350) y azul casi blanco (#e8f3fc).
- Archivos creados o modificados: `server/api/superapi.php`, `server/data/config.php`, `public/nucleo/configuracion.js`,
  `public/estilo.css`, `server/pruebas/pruebas.php`, `public/index.html`, `public/login.html`, `public/instalador.html`
  (versión `?v=20261209r`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Se guarda en la configuración del grupo (`colores_panoleta`, array) como el resto de la apariencia; si una
    instalación no lo tiene, el servidor devuelve los dos colores por defecto (`COLORES_PANOLETA_POR_DEFECTO`).
  - El servidor exige de 1 a 8 colores con formato `#rrggbb` (los pasa a minúsculas) y, si alguno no vale, rechaza la
    lista entera con 400: el valor acaba en una variable CSS, así que no se acepta texto libre.
  - La franja es un `header::after` con `repeating-linear-gradient(135deg, …)`: cada color ocupa 10 px y el patrón se
    repite, así sirve para cualquier número de colores. `configuracion.js` calcula el degradado y lo pone en la
    variable `--franjas-panoleta`; el CSS lleva los colores por defecto por si la variable no llega.
  - No se puede quitar el último color ni pasar de 8 (los botones se desactivan); la muestra se actualiza al momento.
- Requisitos que cubre (RF/RNF): RF-07, RNF de usabilidad.
- Cómo probarlo (pasos): Configuración → Apariencia: añadir un tercer color, cambiar uno, quitar otro y guardar; la
  cabecera cambia (MAN-77). Pruebas automáticas PAN-01 a PAN-03 (dejan `config.php` como estaba): 146/146.
- Impacto en la memoria (apartados que habría que revisar): configuración del grupo, interfaz (cabecera).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (corrección) · No se veían el título ni la × de las ventanas
- Rama / commit: `fix/E-27-cabecera-modales`
- Qué se ha hecho: tras la cabecera fija común, las ventanas no mostraban el título ni la × para cerrar.
- Archivos creados o modificados: `public/nucleo/utilidades.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209q`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: la cabecera se creaba como `<header>` y heredaba los estilos globales de `header`
  (barra superior de la aplicación): texto blanco sobre el fondo blanco de la ventana y `z-index` alto. Además, su
  `z-index` quedaba por encima de la ×. Ahora es un `div`, con color de texto explícito, y la × tiene `z-index:3`.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): abrir cualquier ventana (MAN-75): se ven el título y la ×, también al desplazar.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Cabecera fija en todas las ventanas
- Rama / commit: `feat/E-27-cabecera-modales`
- Qué se ha hecho: lo hecho en la ventana de documentación se aplica a todas las ventanas (formularios de las tablas,
  asistencia, facturas, subida de fotos, inventario y documentación): el título, y las pestañas si las hay, se quedan
  arriba y solo se desplaza el contenido. La × tampoco se va.
- Archivos creados o modificados: `public/nucleo/utilidades.js`, `public/nucleo/formulario.js`,
  `public/nucleo/calendario.js`, `public/nucleo/facturas.js`, `public/nucleo/galeria.js`, `public/nucleo/inventario.js`,
  `public/nucleo/tabla.js`, `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html`
  (versión `?v=20261209p`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Una sola estructura en vez de casos sueltos (petición del usuario): `utilidades.crearCabeceraModal(texto, ...extras)`
    crea `<div class="modal-cabecera">` (al principio era `<header>`; ver la corrección siguiente) con el `h2#modal-formulario-titulo` y los elementos fijos que se le pasen.
    Las seis ventanas que usan `#modal-formulario` lo usan en lugar de crear su título a mano.
  - CSS común: `.modal-dialogo` es una columna flex sin desplazamiento; `#contenedor-formulario` se desplaza; la cabecera
    es `position:sticky; top:0` con fondo y línea inferior. Se quitan las reglas con `:has()` que solo servían para la
    documentación. La barra «Guardar / Cancelar» de los formularios sigue pegada abajo (ya era `sticky`).
  - De paso, el título de la documentación no tenía el `id` que usa `aria-labelledby` de la ventana; ahora sí.
- Requisitos que cubre (RF/RNF): RNF de usabilidad y accesibilidad.
- Cómo probarlo (pasos): abrir un formulario largo (p. ej., Nuevo evento), la asistencia de un evento, el detalle de una
  factura, «Subir fotos», una ventana del inventario y la documentación de un educando, y desplazar: el título se queda
  arriba y la × siempre visible (MAN-75 ampliada).
- Impacto en la memoria (apartados que habría que revisar): interfaz (ventanas modales).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Cabecera fija en la documentación y pendientes del dashboard pulsables
- Rama / commit: `feat/E-27-documentacion-y-pendientes`
- Qué se ha hecho:
  - En la ventana de documentación del educando, el título y las pestañas quedan fijos arriba y solo se desplaza el
    panel de la pestaña abierta.
  - En el dashboard del tutor, cada pendiente («Confirmar asistencia» o «Falta la circular») es un botón que abre la
    ventana de asistencia de ese evento, donde se confirma y se sube la circular. Al cerrarla, el dashboard se recarga y
    desaparece lo ya resuelto.
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/dashboard.js`, `public/nucleo/formulario.js`,
  `public/codigo.js`, `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209o`),
  `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Documentación: la ventana pasa a columna flex sin desplazamiento propio y el panel (`role="tabpanel"`) tiene su
    propia barra. Se aplica con `:has(.pestanas-documentos)`, así no afecta a las demás ventanas que usan el mismo
    modal ni deja clases que limpiar. La × deja de irse con el desplazamiento.
  - Pendientes: el dashboard recibe un `alAbrirPendiente` desde `codigo.js`, que busca el evento y llama a
    `calendario.mostrarAsistencias()`; se reutiliza la ventana del calendario en vez de duplicarla. `formulario.cerrar()`
    admite un aviso de un solo uso (`alCerrar`) para recargar el dashboard. Las fichas son `button` (se pueden usar con
    teclado) con el mismo crecimiento al pasar el ratón que el resto de botones.
- Requisitos que cubre (RF/RNF): RF-02, RF-03, RNF de usabilidad.
- Cómo probarlo (pasos): abrir la documentación de un educando con muchas fichas y desplazar (MAN-75); como tutor,
  pulsar un pendiente del dashboard, confirmar o subir la circular y cerrar (MAN-76).
- Impacto en la memoria (apartados que habría que revisar): dashboard del tutor, documentación del educando.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-33 (corrección) · Responsables siempre apilados en las columnas de facturas
- Rama / commit: `fix/E-33-apilar-responsables`
- Qué se ha hecho: con pocos responsables, sus desplegables se repartían por la altura de la columna y, al abrir uno,
  los demás se movían. Ahora siempre se apilan arriba: el nombre no cambia de sitio al abrirlo y se puede volver a
  cerrar sin mover el ratón.
- Archivos creados o modificados: `public/estilo.css`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261209n`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: la columna es una rejilla con `min-height:200px`; con el `align-content` por defecto
  (`stretch`) las filas crecían para llenar ese alto. `align-content:start` las deja con su altura y arriba.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): Facturas como tesorería, en una columna con dos responsables: aparecen juntos arriba y
  abrir y cerrar uno no mueve su nombre.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-33 (ajuste) · Fondo de color en las columnas de facturas y responsables plegados
- Rama / commit: `feat/E-33-columnas-facturas`
- Qué se ha hecho: cada columna del tablero de facturas tiene un fondo teñido de su color (Pendientes gris,
  Revisadas ámbar, Pagadas verde), porque antes tenía el mismo color que el fondo de la página. Los desplegables de
  cada responsable empiezan plegados y siguen en orden alfabético.
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/facturas.js`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209m`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo: variable `--color-columna` por columna (la misma del borde superior) y fondo
  `color-mix(in srgb, var(--color-columna) 12%, var(--color_superficie))`, que se adapta solo al modo oscuro. Las
  tarjetas siguen en la superficie, así que destacan sobre el tinte. El bloque de tesorería del dashboard reutiliza
  las mismas columnas y también toma el color. El orden alfabético ya existía (`localeCompare` en español).
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): Facturas como tesorería: las tres columnas se distinguen del fondo y los responsables
  aparecen plegados, de la A a la Z.
- Impacto en la memoria (apartados que habría que revisar): facturas (tablero).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (corrección) · Columna «relacionados» de más en la tabla de educandos
- Rama / commit: `fix/E-27-columna-relacionados`
- Qué se ha hecho: la tabla de educandos mostraba una columna «relacionados» que no debía aparecer.
- Archivos creados o modificados: `public/nucleo/tabla.js`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión `?v=20261209l`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: la tabla saca sus columnas de los campos de cada registro. Al añadir `relacionados`
  a la respuesta (botón «▸ Datos» de los educandos) no se excluyó, igual que ya se hacía con `edad`. Ahora se excluye;
  los usuarios relacionados solo se ven en la fila desplegable. Tampoco salen en la exportación, que usa las columnas
  de la tabla.
- Requisitos que cubre (RF/RNF): RF-01.
- Cómo probarlo (pasos): como scouter, Educandos: no hay columna «relacionados» y «▸ Datos» sigue mostrando los
  usuarios relacionados.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-33 (ajuste) · Un desplegable por ronda y por responsable en las facturas
- Rama / commit: `feat/E-33-desplegables-facturas`
- Qué se ha hecho: en lugar de un único desplegable con todas las facturas anteriores, hay uno por ronda
  («Ronda 25-26 (87 facturas)»), de la más reciente a la más antigua, cada uno con su tablero. Dentro de cada
  columna, para quien ve las facturas de todos, cada responsable es un desplegable con su nombre, el número de
  facturas que tiene en esa columna y el importe.
- Archivos creados o modificados: `public/nucleo/facturas.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209k`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo:
  - «Por año» se entiende por ronda (septiembre a agosto), que es como ya se reparten las facturas en el tablero y en
    `storage/facturas/<ronda>/`.
  - Los grupos por responsable empiezan abiertos para que el tablero no aparezca vacío; se pliegan con un clic. El
    resumen lleva una flecha propia (▸/▾) porque con `display:flex` el marcador del navegador no siempre se ve.
    Arrastrar entre columnas sigue funcionando: se suelta sobre la columna, no sobre el grupo.
  - Las reglas de `.tabla-plegable summary` pasan a `> summary`: si no, el estilo de caja del desplegable de ronda
    se aplicaba también a los resúmenes de responsable que tiene dentro.
- Requisitos que cubre (RF/RNF): RF-05, RNF de usabilidad.
- Cómo probarlo (pasos): Facturas como tesorería: cada responsable se pliega y despliega y muestra «N facturas ·
  importe» en cada columna; abajo hay un desplegable por ronda anterior (MAN-73 actualizada).
- Impacto en la memoria (apartados que habría que revisar): facturas (tablero).
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Sin título «Educandos activos»
- Rama / commit: `feat/E-27-sin-caption`
- Qué se ha hecho: se quita el título (`caption`) «Educandos activos» de la tabla de educandos, y también el de la
  tabla de bajas, que ya estaba oculto porque el desplegable hace de título.
- Archivos creados o modificados: `public/nucleo/tabla.js`, `public/nucleo/exportacion.js`, `public/estilo.css`,
  `public/index.html`, `public/login.html`, `public/instalador.html` (versión `?v=20261209j`), `docs/ENCARGOS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo: petición del usuario. Cada tabla lleva su nombre en `aria-label`, así el lector de
  pantalla las sigue distinguiendo, y la exportación usa ese nombre para titular cada tabla (antes usaba el
  `caption`). Se borran las reglas CSS del `caption`.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): Educandos: la tabla de activos empieza directamente por la cabecera; exportar sigue
  titulando «Educandos activos» y, si está abierta, «Educandos dados de baja».
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-33 · Facturas por ronda y borrado de las facturas vencidas
- Rama / commit: `feat/E-33-facturas-por-ronda`
- Qué se ha hecho: el tablero de facturas muestra solo la ronda actual (el título lo indica: «Facturas · ronda
  26-27») y las facturas de rondas anteriores quedan debajo en un desplegable plegado con su propio tablero. Las
  facturas se borran con las rondas vencidas, desde Configuración → «Rondas vencidas».
- Archivos creados o modificados: `server/api/facturas.php`, `server/api/superapi.php`, `public/nucleo/facturas.js`,
  `public/nucleo/configuracion.js`, `public/estilo.css`, `server/pruebas/pruebas.php`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209i`), `docs/ENCARGOS.md`, `docs/PLAN-PRUEBAS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo:
  - Ronda de una factura = ronda de su fecha de compra (`carpetaFactura()`), la misma que decide su carpeta (E-17).
    `listar` añade `ronda` a cada factura y `ronda_actual` a la respuesta; el cliente separa las dos listas. No hace
    falta migración: la ronda se calcula.
  - Las tres columnas se filtran (decisión del usuario). Las facturas de rondas anteriores siguen pudiendo moverse de
    estado desde el desplegable, con los mismos botones y arrastre. El desplegable usa el estilo de «Educandos dados de
    baja», pero abierto mantiene su caja completa porque debajo hay un tablero, no una tabla.
  - Borrado dentro de `conservacion_rondas` (E-16) para no tener dos pantallas de conservación: las rondas candidatas
    incluyen ahora las de las facturas y las carpetas de `storage/facturas`; GET da el número de facturas por ronda y
    POST las borra en la misma transacción que las asistencias. Después de confirmar en la base se borran las imágenes
    (con `rutaEnAlmacen`, que no deja salir de `storage/facturas`) y la carpeta de la ronda. El registro de accesos
    incluye el número de facturas.
  - Se borran en cualquier estado (decisión del usuario), también pendientes y revisadas.
  - El plazo es el mismo `plazo_conservacion_anos` de la configuración (5 años); su texto de ayuda menciona ahora las
    facturas.
- Requisitos que cubre (RF/RNF): RF-05, RF-04, RNF-03.
- Cómo probarlo (pasos): Facturas → el tablero muestra las de la ronda 26-27 y abajo «Facturas de rondas anteriores
  (N)» con las de 25-26 (MAN-73); Configuración → «Rondas vencidas» muestra el número de facturas de cada ronda
  vencida (MAN-74). Pruebas automáticas FAC-14 y RON-06, y RON-02 ampliada: 143/143.
- Impacto en la memoria (apartados que habría que revisar): facturas (tablero), conservación de datos y rondas
  vencidas, plan de pruebas.
- Pendiente o problemas: confirmar con quien lleve las cuentas del grupo si 5 años basta para las facturas (el plazo
  legal puede ser 6, por el Código de Comercio). Si no, valdría un plazo propio para facturas en la configuración.

## 2026-12-09 · E-27 (ajuste) · Botón «Descargar imagen» de las facturas pagadas
- Rama / commit: `feat/E-27-boton-factura`
- Qué se ha hecho: en el detalle de una factura pagada, «Descargar imagen» ya no sale gigante.
- Archivos creados o modificados: `public/nucleo/facturas.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209h`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: el aviso «Las facturas pagadas no se pueden modificar» usaba `.sin-datos`
  (pensado para listas vacías, con 40 px de relleno) y, al estar en la misma fila flex, el botón se estiraba hasta su
  altura. El aviso tiene ahora su propia clase `.aviso-factura` y `.acciones-formulario` centra los elementos en
  vertical (`align-items:center`), así ningún botón se estira.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): Facturas → abrir una pagada con imagen: el botón tiene el tamaño normal y el aviso queda a
  su lado.
- Impacto en la memoria (apartados que habría que revisar): ninguno.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Botón de documentación con icono y usuarios relacionados en educandos
- Rama / commit: `feat/E-27-detalle-educandos`
- Qué se ha hecho: «Ver documentación» pasa a ser un botón pequeño con un icono de documento. Los educandos tienen,
  como los usuarios, un botón «▸ Datos» que despliega una fila con los usuarios relacionados y su relación
  (Madre, Padre, Tutor legal o «Sin indicar»). La fila queda preparada para añadir más datos, como los permisos.
- Archivos creados o modificados: `server/api/superapi.php`, `public/nucleo/tabla.js`,
  `public/nucleo/documentos.js`, `public/estilo.css`, `server/pruebas/pruebas.php`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209g`), `docs/PLAN-PRUEBAS.md`,
  `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Permisos en el servidor: la lista de educandos añade `relacionados` (nombre, apellidos y relación) solo si el
    usuario tiene `educandos.ver_todos` y `usuarios.ver` (scouters y administración). Los tutores no lo reciben y
    no ven el botón (decisión del usuario; se revisará con E-32). Una sola consulta para todos los educandos.
  - Botón de documentación: solo icono (decisión del usuario), dibujado en SVG con el mismo `icono()` de la vista
    de documentación, con `title` y `aria-label` («Ver documentación de …») para que se entienda con lector de
    pantalla.
  - `crearFilaDetalle()` pasa a recibir el contenido ya hecho, así usuarios (DNI y domicilio) y educandos
    (relacionados) comparten la misma fila desplegable y el mismo botón.
- Requisitos que cubre (RF/RNF): RF-01, RNF-03, RNF de usabilidad.
- Cómo probarlo (pasos): como scouter, Educandos → «▸ Datos» en un educando con tutores (MAN-71); como tutor, no
  aparece «▸ Datos» (MAN-72); el icono abre la documentación como antes. Prueba automática DOM-07: 141/141.
- Impacto en la memoria (apartados que habría que revisar): vista de educandos y tabla de permisos.
- Pendiente o problemas: decidir en E-32 si los tutores deberían ver a los otros tutores de sus hijos.

## 2026-12-09 · E-27 (ajuste) · Tablas de educandos activos y dados de baja con el mismo aspecto
- Rama / commit: `feat/E-27-tablas-educandos`
- Qué se ha hecho: el desplegable «Educandos dados de baja (N)» tiene ahora el mismo aspecto que el título de
  «Educandos activos» y, al abrirlo, se une a su tabla igual que ese título. Sigue plegándose.
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/tabla.js`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión `?v=20261209f`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: el `summary` usa el mismo relleno, peso, color de texto, borde y sombra que el
  `caption`. Plegado es una caja completa con sus cuatro esquinas; abierto pierde el borde inferior y las esquinas
  de abajo, recorta la sombra por abajo y la tabla pierde sus esquinas de arriba. El texto pasa de «Dados de baja»
  a «Educandos dados de baja», como su pareja. Se mantiene la flecha del `summary`, que indica que se pliega.
- Requisitos que cubre (RF/RNF): RNF de usabilidad.
- Cómo probarlo (pasos): en Educandos, con algún educando dado de baja, comparar los dos títulos; abrir y cerrar
  el de bajas (abierto se ve unido a la tabla, cerrado como una caja).
- Impacto en la memoria (apartados que habría que revisar): ninguno nuevo.
- Pendiente o problemas: ninguno.

## 2026-12-09 · E-27 (ajuste) · Botones de la cabecera y días del calendario
- Rama / commit: `feat/E-27-ajustes-botones`
- Qué se ha hecho: los botones «Configuración» y «Salir» de la cabecera crecen al pasar el ratón (`scale(1.05)`)
  y cambian de color como el resto de botones, en lugar de subir 1 px. Los días del calendario dejan de ser
  pulsables: sin hover, sin puntero y sin quedar remarcados al hacer clic.
- Archivos creados o modificados: `public/estilo.css`, `public/nucleo/calendario.js`, `public/index.html`, `public/login.html`,
  `public/instalador.html` (versión de los archivos, `?v=20261209e`), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Cabecera: mismo efecto que `.boton` (petición del usuario); con `prefers-reduced-motion` solo cambia el color.
  - El botón «Entrar» del acceso ya tenía la clase `.boton`, así que ya crecía; si no se veía era por la caché del
    navegador. Se sube la versión de los archivos (`?v=20261209d`) para que se recarguen.
  - Días del calendario: al pasar del día a uno de sus eventos el día perdía el borde de hover y parecía un parpadeo.
    Se quita el hover del día (decisión del usuario, a prueba).
  - Clic en un día: solo lo remarcaba (`cal-seleccionado`); la fecha seleccionada no se usaba en nada más, ni
    siquiera en «Nuevo evento». Se quitan el clic, la clase, `fechaSeleccionada` y `seleccionarFecha()`, y el
    puntero de `.cal-dia`. Los eventos siguen siendo botones pulsables.
- Requisitos que cubre (RF/RNF): RNF de usabilidad y accesibilidad.
- Cómo probarlo (pasos): pasar el ratón por «Configuración», «Salir» y «Entrar» (crecen y cambian de color); en
  el calendario, pasar el ratón por un día y por sus eventos (el día ya no cambia de borde ni muestra la
  mano) y hacer clic en un día (no se remarca); hacer clic en un evento sigue abriendo su detalle.
- Impacto en la memoria (apartados que habría que revisar): ninguno nuevo; el mismo apartado de accesibilidad.
- Pendiente o problemas: el usuario decide si el calendario queda mejor sin hover en los días.

## 2026-12-09 · E-27 (parte 1) · Accesibilidad gráfica: base común
- Rama / commit: `feat/E-27-accesibilidad-base`
- Qué se ha hecho: colores con significado y contraste AA, nuevo aspecto de los botones al pasar el ratón, foco
  visible con teclado, puntero solo en lo pulsable y hover en los eventos del calendario. De paso, el título
  «Educandos activos» vuelve a ir unido a su tabla.
- Archivos creados o modificados: `public/estilo.css`, `public/index.html`, `public/login.html`, `public/instalador.html`
  (versión de los archivos), `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - Variables en `:root`: `--color-peligro` (#c82333, 5,6:1 con blanco), `--color-exito` (#15803d, 5,0:1),
    `--color-info` (#2563eb, 5,2:1), `--color-aviso` (ámbar, con texto oscuro) y `--color-foco`. Antes, el verde de
    «Crear» daba 3,3:1 y el amarillo de «Editar» 1,9:1. `--color_exito` y `--color_peligro` apuntan a las nuevas para
    no tocar las reglas que ya las usan.
  - «Editar» pasa a azul de información (decisión del usuario), igual que «Descargar».
  - Botones al pasar el ratón: `transform: scale(1.05)` y `filter: brightness(0.88)` (decisión del usuario: crecer y
    cambiar de color). Se quita el `translateY` que desenfocaba el texto. Con `prefers-reduced-motion` solo cambia el
    color. Los botones desactivados no reaccionan y muestran `not-allowed`.
  - Foco: `:focus-visible` con anillo de 3 px en botones, enlaces, plegables, casillas y elementos con `tabindex`;
    en modo oscuro el anillo es más claro para mantener el contraste. Los campos de texto conservan su anillo propio.
  - Puntero: en todos los `button`, `summary`, `select` y etiquetas de casillas; las cabeceras de tabla solo en las
    tablas generales (que ordenan), no en asistencias ni en el dashboard; se quita la cruz de los sectores de gráfica
    que no se pueden pulsar.
  - Título de la tabla (`caption`): queda fuera del borde, las esquinas y la sombra de la tabla, así que se veía como
    una caja cuadrada suelta. Ahora tiene borde, esquinas superiores y sombra recortada por abajo, y la tabla
    (`:has(> caption)`) pierde sus esquinas de arriba.
  - Comprobado con capturas de Firefox sin ventana (claro y oscuro) cargando `estilo.css` y `tabla.js` reales.
- Requisitos que cubre (RF/RNF): RNF-06 (usabilidad y accesibilidad). Módulo Desarrollo de interfaces (RA4).
- Cómo probarlo (pasos): MAN-66 a MAN-70.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RNF de usabilidad y accesibilidad), cuando el usuario
  lo decida.
- Pendiente o problemas: el encargo sigue abierto. Falta la revisión vista por vista: por ejemplo, los textos en rojo
  o verde sobre fondo oscuro en modo oscuro, los estados de documentos y facturas y los avisos. Falta también el
  visto bueno del usuario al aspecto de los botones.

## 2026-12-09 · E-23 · Calendario con eventos multidía continuos
- Rama / commit: `feat/E-23-calendario-multidia`
- Qué se ha hecho: en la vista de mes, un evento de varios días se dibuja como una barra continua en cada semana
  (de miércoles a sábado, una barra; de jueves a martes, dos tramos). Cada evento va a la misma altura en todas sus
  semanas. Solo cambia el aspecto de la vista de mes.
- Archivos creados o modificados: `public/nucleo/calendario.js`, `public/estilo.css`, `public/index.html`,
  `public/login.html`, `public/instalador.html` (versión de los archivos), `server/data/demo.sql`, `docs/PLAN-PRUEBAS.md`,
  `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - La rejilla del mes pasa a una fila por semana (`.cal-semana`), con su propia rejilla de 7 columnas. Las casillas
    de los días ocupan todo el alto (`grid-row: 1 / -1`) y cada tramo de evento se coloca encima con
    `grid-column: inicio / span n` y `grid-row` según su carril. Así un tramo atraviesa el hueco entre días sin cortes.
  - Carriles: `calcularCarriles()` los reparte una vez para todo el mes (primero los que empiezan antes y, a igualdad,
    los más largos; cada uno en el carril libre más bajo en todos sus días). Por eso un evento mantiene su altura de
    una semana a otra, como pide el encargo, aunque en alguna semana quede un hueco encima.
  - Las filas de los carriles tienen alto fijo (`--alto-carril`) para que un mismo carril quede a la misma altura en
    todas las semanas.
  - Esquina recta en el lado por el que el tramo continúa (otra semana u otro mes), decisión del usuario.
  - Comprobado con capturas de Firefox sin ventana (escritorio y 420 px), cargando `calendario.js` y `estilo.css` reales
    con eventos de prueba.
- Requisitos que cubre (RF/RNF): RF-03 (eventos), RNF-06.
- Cómo probarlo (pasos): cargar `demo.sql` (añade cuatro eventos de varios días en enero de 2027) y seguir MAN-61 a MAN-65.
- Impacto en la memoria (apartados que habría que revisar): 2.5 (eventos), si se describe la vista de calendario.
- Pendiente o problemas: ninguno. Las pruebas automáticas no cubren la interfaz.

## 2026-12-09 · E-24 · Edad de los educandos y domicilio de los usuarios
- Rama / commit: `feat/E-24-edad-domicilio` (sale de `docs/decisiones-2026-12-09`, que aún no está fusionada).
- Qué se ha hecho: la tabla de educandos muestra la fecha de nacimiento como `12/03/2014 (12 años)`. Los usuarios
  tienen DNI, dirección, código postal, municipio y provincia, todos opcionales, en una fila desplegable («▸ Datos»).
  Cada vínculo usuario–educando guarda su relación (madre, padre o tutor legal, opcional). Los eventos tienen
  provincia. La fecha de nacimiento del educando pasa a ser obligatoria.
- Archivos creados o modificados: `server/data/migraciones/2026-12-edad-domicilio.sql` (nuevo), `server/data/schema.sql`,
  `server/data/modelo.json` (regenerado con `generar-modelo.php`), `server/data/demo.sql`, `server/data/secciones.php`,
  `server/api/superapi.php`, `server/dominio/Usuario.php`, `server/dominio/Evento.php`, `public/nucleo/tabla.js`,
  `public/nucleo/formulario.js`, `public/nucleo/exportacion.js`, `public/nucleo/calendario.js`, `public/estilo.css`,
  `public/index.html`, `public/login.html`, `public/instalador.html` (versión de los archivos), `server/pruebas/pruebas.php`,
  `server/pruebas/datos-ejemplo.php`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - La edad la calcula el servidor (`edadEnFecha()` en `secciones.php`) y llega como campo `edad`, igual que `seccion`:
    una sola regla, que se puede probar. Cambia el día del cumpleaños; quien nace el 29 de febrero cumple el 1 de marzo.
  - La fecha se ve como dd/mm/aaaa, pero la celda guarda `data-orden` con aaaa-mm-dd para ordenar bien la columna.
  - Privacidad (RNF-03): el DNI y el domicilio solo salen del servidor para quien tiene `usuarios.gestionar`. El
    monitor ve la lista de usuarios (para elegir responsables) sin esos datos.
  - DNI: 8 números y letra, o NIE (X, Y o Z, 7 números y letra), guardado en mayúsculas y único (la comprobación es
    previa, para dar un mensaje claro en lugar de un error de la base). No se comprueba la letra de control.
  - Fila desplegable: una fila `tr.fila-detalle` tras la del usuario. La ordenación y el buscador la mueven y ocultan
    con su fila. CSV y JSON no la incluyen; HTML e impresión incluyen solo las que estén abiertas. No había rastro
    en git de la «primera versión», así que es un diseño nuevo, aceptado por el usuario.
  - Selectores de relación unificados (petición del usuario): la lista de selección múltiple de educandos del
    formulario de usuarios pasa a filas con dos `select` (educando y relación) y «Quitar», como el responsable de
    un evento. El servidor acepta `{id, relacion}` y también el formato anterior (solo el id).
  - `relacion` admite solo madre, padre o tutor legal (sin valor «propio», decisión del usuario).
  - El servidor rechaza con 400 un educando sin fecha de nacimiento, en lugar del error 500 de la base.
  - El calendario mostraba `comunidad` con la etiqueta «Provincia»; ahora muestra las dos con su nombre.
- Requisitos que cubre (RF/RNF): RF-02 (edad y fecha de nacimiento), RF-01 (datos de usuario), RNF-03.
- Cómo probarlo (pasos):
  1. Ejecutar la migración en la base: `mysql ingeriar < server/data/migraciones/2026-12-edad-domicilio.sql` (la
     base local del usuario tenía 0 educandos sin fecha de nacimiento el 2026-12-09).
  2. Pruebas automáticas EDA-01 a EDA-03 y DOM-01 a DOM-06; manuales MAN-55 a MAN-60.
- Impacto en la memoria (apartados que habría que revisar): 2.6 RF-02 (edad) y RF-01 (datos del usuario), modelo de
  datos (usuarios, usuarios_educandos, eventos) y RF-03 (provincia del evento). El usuario decide cuándo.
- Pendiente o problemas: **sin la migración la aplicación falla** al abrir el formulario de un usuario (consulta
  `relacion`). La interfaz no se ha probado en el navegador: solo sintaxis y las pruebas por HTTP; quedan las
  manuales MAN-55 a MAN-60.

## 2026-12-09 · Decisiones del usuario sobre los encargos y encargos E-29 a E-32
- Rama / commit: `docs/decisiones-2026-12-09`
- Qué se ha hecho: solo documentación. Se anotan en `ENCARGOS.md` las decisiones del usuario sobre el informe de Claude
  Code (en E-20, E-21, E-22, E-24, E-26, E-27 y E-28), se añaden E-29 (comisiones), E-30 (dependencias del servidor)
  y E-31 (conexión con la aplicación de reuniones), se corrige la redacción de E-16 y se actualiza el orden.
- Archivos creados o modificados: `docs/ENCARGOS.md`, `docs/REGISTRO-CAMBIOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - E-16: las circulares van a la sección del propio educando, calculada con su fecha de nacimiento a la fecha del
    evento (`server/api/archivo.php`), no a «la sección del evento». Solo cambia la redacción.
  - Decisiones principales: `usuarios.DNI` y `usuarios.provincia` admiten NULL; `educandos.naz` pasa a NOT NULL;
    `provincia` en eventos y `relacion` en `usuarios_educandos` se adelantan a E-24; la circular de participación tendrá
    revisión (amplía E-22, con la interfaz de revisión de E-20); se instala `php-zip`; E-21 usa el plazo del evento;
    E-26 incluye `.ics`, facturas sin imágenes y CSV con BOM (el CSV ya lo lleva: el hallazgo del informe era
    un error de búsqueda).
  - Orden: E-24 → E-23 → E-20 → E-21 → E-28 → E-22 → E-26 → E-25 → E-19; E-30 cuanto antes; E-27, E-29 y E-31 sin fecha.
  - Al revisar el plan de E-24 el usuario cambia el encargo: los datos nuevos de usuario (DNI, dirección, código postal,
    municipio y provincia) y la relación con cada educando son opcionales; `relacion` solo admite madre, padre o tutor
    legal. Solo pasa a obligatoria la fecha de nacimiento del educando.
  - Nuevo encargo E-32, pedido por el usuario: revisar quién puede ver, editar, borrar y responder cada cosa (por
    ejemplo, el borrado de educandos dados de baja).
- Requisitos que cubre (RF/RNF): ninguno nuevo (planificación).
- Cómo probarlo (pasos): leer en `docs/ENCARGOS.md` las líneas «Decisiones del usuario (2026-12-09)» y E-29 a E-31.
- Impacto en la memoria (apartados que habría que revisar): el usuario decide más adelante; no se toca ahora.
- Pendiente o problemas: aunque `naz` sea NOT NULL, un educando puede quedar fuera de todas las secciones (por ejemplo,
  con 4 o 20 años a la fecha del evento), así que el error 409 de `archivo.php` sigue haciendo falta para ese caso.

## 2026-12-09 · Sincronización de encargos (E-20 a E-28)
- Rama / commit: `docs/sincronizacion-encargos`
- Qué se ha hecho: solo documentación. Se añaden a `ENCARGOS.md` los encargos E-20 a E-28 definidos en el chat del
  documento el 2026-11-23 (copiados sin cambios, estado pendiente), sus anotaciones sobre E-13, E-14, E-15, E-16 y E-19,
  y las observaciones de Claude Code pendientes de decisión. La cabecera recoge el orden nuevo: E-24 → E-23 → E-20 →
  E-21 → E-28 → E-22 → E-26 → E-25 → E-19; E-27 poco a poco; E-10 aparte.
- Archivos creados o modificados: `docs/ENCARGOS.md`, `docs/REGISTRO-CAMBIOS.md`, `noteas.md`.
- Decisiones técnicas y motivo:
  - E-19 deja de ser «no empezar todavía»: el usuario confirmó el 2026-11-23 que la PWA cuenta como desarrollo móvil.
    Pasa a pendiente, después de E-25. Sigue pendiente confirmar con el profesor que sirve para RA1 y RA2.
  - Se comprobó con `git grep` que en el código no hay nada de E-20 a E-28 (ni `educandos_permisos`,
    `ausencias_evento`, `codigo_postal`, `ZipArchive`, `.ics`, `manifest.json` ni service worker) ni de comisiones.
  - Hallazgos para los encargos (sin cambios de código):
    - La circular de participación (`educandos_asistencias.archivo_entrega`) no tiene estado de revisión; E-22 pide
      «pendiente / entregada / revisada».
    - La extensión `php-zip` no está instalada (ya se vio en E-12); E-22 depende de `ZipArchive`.
    - La sección del educando se deduce de `naz`, que admite NULL: sin fecha de nacimiento no hay edad (E-24) ni
      sección (E-21, E-22).
    - El calendario muestra `eventos.comunidad` con la etiqueta «Provincia» (`calendario.js:314`); afecta a E-28.
    - La configuración del grupo ya tiene `direccion`, `municipio` y `provincia` (para el campo «grupo scout» de E-28).
    - ~~El CSV se exporta sin BOM~~ (corregido: sí lo lleva, `exportacion.js` antepone `\ufeff`).
    - `relacion` (madre, padre o tutor legal) no cubre a un educando mayor con cuenta propia (nota de E-13).
- Requisitos que cubre (RF/RNF): ninguno nuevo (planificación).
- Cómo probarlo (pasos): leer `docs/ENCARGOS.md`, de E-19 a «Observaciones de Claude Code».
- Impacto en la memoria (apartados que habría que revisar): los que indica cada encargo; 2.6 RF-03 (provincia y
  localidad frente a municipio y comunidad), RF de exportación (E-26) y RNF de accesibilidad (E-27).
- Pendiente o problemas: las preguntas abiertas de cada encargo se resuelven con el usuario al empezarlo. La propuesta de
  comisiones no tiene encargo (sería E-29 cuando el usuario la confirme).

## 2026-12-09 · Revisión general de pruebas y documentación al día
- Rama / commit: sin rama (solo documentación; pendiente de que el usuario la confirme).
- Qué se ha hecho: a petición del usuario, se pasaron las tres baterías automáticas contra una base de pruebas: 131/131
  generales, 7/7 del instalador y 8/8 de copias. Se comprobó también a mano lo que ningún script cubre (sintaxis de
  todo el PHP y el JS, `logout.php`, acciones de `superapi.php` sin prueba propia y páginas estáticas). No apareció
  ningún fallo. Se recuperaron `CLAUDE.md` y `docs/`, que estaban borrados en la copia de trabajo, y se pusieron al día.
- Archivos creados o modificados: `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `docs/REGISTRO-CAMBIOS.md`, `noteas.md`.
  `CLAUDE.md` se recuperó sin cambios.
- Decisiones técnicas y motivo:
  - Las pruebas corrieron en una instancia de MySQL aparte (puerto 3399, datos temporales) para no tocar la base local
    del usuario. El instalador usó su propio servidor de PHP con una base vacía, y las copias se restauraron en otra.
  - En `PLAN-PRUEBAS.md` se arregló una tabla partida por una línea en blanco (las filas COP-01 a COP-04 salían fuera
    de la tabla). Además, los «Resultado anterior» de la batería general, que estaban bajo el instalador, se pasaron a su
    sitio.
  - Se anota el commit `61497e9` (2026-11-30), que no tenía entrada: solo quita de los comentarios de `database.php` y
    `ModeloDatos.php` las referencias a E-10 y E-11. No cambia el comportamiento.
- Requisitos que cubre (RF/RNF): todos (E-07, plan de pruebas).
- Cómo probarlo (pasos): ver «Cómo ejecutar las pruebas automáticas» en `docs/PLAN-PRUEBAS.md`.
- Impacto en la memoria (apartados que habría que revisar): resultados de las pruebas (los apartados de E-07: 3.9, 5.1, 5.2 y 5.7).
- Pendiente o problemas: llevar a `pruebas.php` las comprobaciones hechas a mano; la interfaz solo tiene pruebas manuales.

## 2026-11-23 · Educandos activos y dados de baja en tablas separadas
- Rama / commit: `feat/educandos-bajas-separadas`
- Qué se ha hecho: a petición del usuario, la vista de educandos muestra dos tablas: la de **activos**, sin la columna
  de fecha de baja, y la de **dados de baja**, con esa columna. La de bajas va dentro de un bloque plegable, empieza
  plegada y no aparece si no hay bajas. Si está plegada, no se exporta (ni en HTML, JSON o CSV ni al imprimir).
- Archivos creados o modificados: `public/nucleo/tabla.js`, `public/nucleo/exportacion.js`, `public/estilo.css`,
  `noteas.md`, `docs/REGISTRO-CAMBIOS.md`.
- Decisiones técnicas y motivo:
  - El reparto se hace en el cliente: el servidor ya devuelve `fecha_baja` y los permisos no cambian.
  - La construcción de una tabla pasa a un método `crearTabla`, que se usa una vez por tabla; el resto de vistas
    siguen con una sola tabla.
  - El plegado usa `<details>`/`<summary>` de HTML, sin JavaScript.
  - El buscador es común y filtra por nombre de columna, no por posición, porque las dos tablas no tienen las mismas
    columnas. Si la columna elegida no está en una tabla (fecha de baja en activos), esa tabla no muestra
    coincidencias mientras haya texto en la búsqueda.
  - Cada tabla lleva un `<caption>` («Educandos activos» / «Educandos dados de baja») que la exportación usa como
    título. En pantalla, el de bajas se oculta porque el resumen del plegable ya hace de título.
  - Se corrige de paso la exportación HTML: comprobaba las filas filtradas con `getComputedStyle` sobre una copia que
    no está en el documento, así que exportaba también las filas ocultas por la búsqueda.
- Requisitos que cubre (RF/RNF): RF-02 (gestión de educandos); mantiene lo hecho en E-06 (bajas).
- Cómo probarlo (pasos):
  1. Entrar con un usuario que vea educandos y dar de baja a uno (editar → fecha de baja).
  2. En Educandos: la primera tabla no tiene la columna «Fecha baja» ni al educando dado de baja; debajo aparece
     «Dados de baja (1)» plegado. Al abrirlo se ve la tabla con la fecha.
  3. Buscar por nombre: filtra en las dos tablas. Ordenar por columna funciona en cada tabla por separado.
  4. Con las bajas plegadas, exportar en CSV, JSON y HTML e imprimir: solo salen los activos. Desplegar y repetir:
     salen las dos tablas, cada una con su título.
- Impacto en la memoria (apartados que habría que revisar): descripción de la vista de educandos y de la exportación
  (capturas de pantalla si las hay).
- Pendiente o problemas: no se ha probado en el navegador desde este equipo; solo se ha comprobado la sintaxis de JS.

## 2026-11-18 · Encargo propuesto E-19 (PWA) y notas sobre resultados de aprendizaje
- Rama / commit: `docs/pwa-y-ra`
- Qué se ha hecho: solo documentación, a petición del usuario, para que el chat del documento lo conozca:
  - Nuevo encargo **E-19 · Aplicación instalable para el móvil (PWA)**, propuesto y **no iniciado** (el usuario
    decidirá cuándo), pensado para los RA1 y RA2 de Programación multimedia y dispositivos móviles.
  - Nuevo apartado «Resultados de aprendizaje: notas para la memoria» en `docs/ENCARGOS.md`: la galería existente para
    el RA3 de multimedia (con el riesgo de que se exija audio o vídeo), los RA4 y RA5 de juegos no se cubren (decisión
    del usuario) y las opciones con sockets para el RA3 de Programación de servicios y procesos, en estudio.
  - Los estados de los encargos E-01 a E-18 ya fusionados en `main` pasan de «hecho, pendiente de fusionar» a
    «fusionado».
- Archivos creados o modificados: `docs/ENCARGOS.md`, `docs/REGISTRO-CAMBIOS.md`.
- Decisiones técnicas y motivo: ninguna en el código.
- Requisitos que cubre (RF/RNF): —
- Cómo probarlo (pasos): —
- Impacto en la memoria (apartados que habría que revisar): justificación de resultados de aprendizaje; posible
  apartado de trabajo futuro (PWA).
- Pendiente o problemas: confirmar con el profesor que la PWA sirve para RA1 y RA2 y que la galería basta para RA3 de
  multimedia; decidir la opción de sockets.

## 2026-11-18 · Miniaturas: grupo de Web Workers y carga de lo visible
- Rama / commit: `feat/miniaturas-workers`
- Qué se ha hecho: a petición del usuario, las miniaturas se generan en segundo plano y varias a la vez sin parar la
  aplicación:
  - Un grupo fijo de Web Workers (2 a 4 según los núcleos del equipo) que se crean una vez y se reutilizan. Antes se
    creaba y destruía un worker por cada imagen (galería y facturas) y las circulares creaban uno por documento sin
    límite, todos a la vez.
  - Solo se generan las miniaturas que están a la vista o a punto de estarlo (`IntersectionObserver`, 400 px de
    margen): al abrir una vista con muchas imágenes salen primero las de arriba y las demás al desplazarse.
  - Las circulares de la documentación del educando usan la misma cola (en su pestaña, solo cuando se abre).
  - Al cambiar de vista se vacía la cola y se libera la memoria de las miniaturas anteriores; las imágenes se decodifican
    en segundo plano (`decoding="async"`).
- Archivos creados o modificados: `public/nucleo/utilidades.js` (`iniciarTrabajadores`, `encolarMiniatura`,
  `procesarCola`, `terminarTarea`, `mostrarMiniatura`, `vaciarColaMiniaturas`), `public/nucleo/documento-preview-worker.js`
  (mensajes con id), `public/nucleo/tabla.js` (`crearVistaPrevia` usa la cola), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: un grupo fijo evita el coste de crear un hilo por imagen y limita los hilos simultáneos;
  cada trabajador atiende una miniatura cada vez y pide la siguiente al terminar. Comprobado en Apache con el tablero
  de facturas (100 miniaturas): al abrir se generan 14 (las visibles) y al bajar, las de la nueva zona.
- Requisitos que cubre (RF/RNF): RNF-07 (rendimiento), RNF-06.
- Cómo probarlo (pasos): abrir Facturas o un evento de la galería con muchas fotos y desplazarse.
- Impacto en la memoria (apartados que habría que revisar): tecnologías (Web Workers y concurrencia en el cliente).
- Pendiente o problemas: el usuario cree que el uso de workers responde a algún resultado de aprendizaje; no está
  indicado en los encargos y queda por confirmar cuál.

## 2026-11-18 · Orden del menú de navegación configurable
- Rama / commit: `feat/orden-menu`
- Qué se ha hecho: a petición del usuario, el menú lateral sigue el orden Dashboard, Calendario, Galería, Educandos,
  Usuarios, Inventario, Facturas y Registro de accesos (la Galería no estaba en la lista del usuario; va detrás del
  Calendario y se puede mover). El orden se cambia en Configuración → «Menú de navegación» con flechas ↑ ↓, se guarda
  para todos los usuarios y se puede volver al orden por defecto. Lo que no esté en la lista (una pantalla o tabla
  nueva en el futuro) aparece al final hasta que se coloque.
- Archivos creados o modificados: `public/codigo.js` (`data-clave` en cada enlace, `ordenarMenu`, espera a la
  configuración antes de ordenar), `public/nucleo/configuracion.js` (`ORDEN_MENU_PREDETERMINADO`,
  `crearApartadoMenu`), `server/api/superapi.php` (`orden_menu` en la configuración, solo claves válidas y sin
  repetir), `public/estilo.css`, versión de los scripts, `noteas.md`, `docs/PLAN-PRUEBAS.md` (MAN-55).
- Decisiones técnicas y motivo: antes cada enlace fijo se anteponía al menú (`prepend`), así que el orden salía al revés
  del código y las tablas iban por orden alfabético. Ahora todos se añaden y una sola función los ordena con una lista;
  el orden por defecto está en un único sitio del código. Comprobado con una captura real y con el guardado en el
  entorno de pruebas.
- Requisitos que cubre (RF/RNF): RNF-06, RF-07.
- Cómo probarlo (pasos): MAN-55.
- Impacto en la memoria (apartados que habría que revisar): configuración y navegación.
- Pendiente o problemas: en la instalación local el orden no se puede guardar hasta que Apache tenga permiso de
  escritura sobre `server/data/config.php` (ver E-18).

## 2026-11-18 · Dashboard: detalle de una sección en el anillo del sábado
- Rama / commit: `feat/dashboard-anillo-seccion`
- Qué se ha hecho: a petición del usuario:
  - Se quita el efecto al pasar el ratón por las tarjetas de gráficas (borde y sombra de `.grafica-card:hover`).
  - En «Asistencias del sábado», al pulsar una sección (sus sectores del anillo o su nombre en la tabla, que es un
    botón para usarlo con teclado) la tarjeta muestra la sección ampliada: un anillo grande con sus tramos y, al lado,
    la lista de educandos de cada tramo (asiste y entregó, asiste sin circular, sin responder, no asiste), para saber a
    quién falta que conteste o entregue. «← Todas las secciones» vuelve a la vista general.
- Archivos creados o modificados: `server/api/superapi.php` (`asistencias_sabado.detalle` con los nombres por sección y
  tramo), `public/nucleo/graficas.js` (`crearAnilloAgrupado` con `alElegir`, nuevo `crearAnilloSimple`),
  `public/nucleo/dashboard.js` (`renderAsistenciasSabado`), `public/estilo.css`, versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: los nombres solo los recibe quien ya tiene `asistencia.ver_todas` (el mismo bloque).
  Las listas largas tienen un alto máximo con desplazamiento. Comprobado con capturas reales como monitora.
- Requisitos que cubre (RF/RNF): RF-07, RF-03, RNF-06.
- Cómo probarlo (pasos): entrar como `lucia.fernandez@monitores.ingeriar.test` (contraseña `Seeonee-2026`) y pulsar una
  sección en el anillo del sábado.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard del monitor).
- Pendiente o problemas: ninguno.

## 2026-11-18 · E-18 Configuración ampliada
- Rama / commit: `feat/E-18-configuracion`
- Qué se ha hecho: a petición del usuario:
  - **Guardado por apartado** (decisión del usuario): cada caja tiene su «Guardar» abajo a la derecha, «Cambios sin
    guardar» al modificar algo y confirmación al salir de Configuración (o cerrar la página) con cambios. Antes había un
    botón común para varias cajas y otros por fila o por columna. Cargos y permisos y Documentos base pasan a tener un
    solo Guardar. El servidor ya no pone a «no» las casillas que no llegan, así guardar un apartado no cambia los demás.
  - **Colores** de secciones y tipos de evento, editables, con los que ya usaba la aplicación como valor inicial. Se
    aplican a las filas de educandos, las fichas del tutor, el anillo del dashboard y el calendario (antes estaban fijos
    en el CSS y el dashboard tenía otros).
  - **Por tipo de evento**: horario propuesto al crear un evento y plazo de respuesta de las familias (días antes en que
    se abre y horas antes en que se cierra). Cada evento puede tener su plazo propio (decisión del usuario: valor base
    por tipo y modificable por evento). El servidor lo comprueba al responder y al subir la circular (409 con la fecha);
    el calendario indica hasta cuándo se puede responder y el dashboard del tutor solo muestra lo que tiene el plazo
    abierto, con su cierre.
  - **Seguridad de las cuentas**: longitud mínima de contraseña y cierre de sesión por inactividad.
  - **Instalación**: apartado con el enlace al instalador.
  - Arreglos visuales: la columna de permisos de «Cargos y permisos» va sobre fondo claro (el código pequeño no se leía
    sobre el granate) y parte líneas para que quepan los cargos; los botones «Añadir» de las listas tienen espacio; las
    listas tienen una fila de títulos alineada con las columnas.
  - Se quita «Permitir asistencia en eventos pasados»: se guardaba pero ningún código la usaba.
- Archivos creados o modificados: `server/data/schema.sql`, `server/data/semillas/catalogos.sql`,
  `server/data/migraciones/2026-11-configuracion-ampliada.sql` (nueva), `server/data/modelo.json` (regenerado),
  `server/instalacion/ModeloDatos.php` y `public/instalador.js` (tipo TIME), `server/dominio/Evento.php`
  (`ventanaRespuestas`, `motivoVentanaCerrada`), `server/api/superapi.php` (catálogos, configuración, asistencia del
  tutor, dashboard), `server/api/archivo.php`, `server/api/login.php`, `server/auth/permisos.php` (inactividad),
  `server/auth/contrasenas.php` (longitud configurable), `server/data/config.php`, `public/nucleo/configuracion.js`,
  `public/nucleo/documentos.js`, `public/nucleo/utilidades.js` (`crearAccionesGuardar`, `claseTipoEvento`, sesión
  caducada), `public/nucleo/formulario.js` (plazo y horario de eventos), `public/nucleo/calendario.js`,
  `public/nucleo/dashboard.js`, `public/codigo.js`, `public/login.js`, `public/estilo.css`, versión de los scripts,
  `server/pruebas/pruebas.php` (PLZ-01 a 04, CAT-01 a 03), `server/pruebas/datos-ejemplo.php`, `docs/PLAN-PRUEBAS.md`
  (también MAN-50 a 54), `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: el plazo de un evento se guarda como días y horas relativos al inicio (no como fechas),
  así se mueve solo si cambia la fecha del evento; NULL en el evento = el de su tipo; NULL en el tipo = siempre abierto
  y hasta que termina. Los colores se validan en el servidor (#rrggbb) antes de inyectarlos en un `<style>`. La acampada
  no propone hora de fin (dura varios días). El instalador admite el tipo TIME; INI-05 sigue comprobando que el
  asistente instala lo mismo que `schema.sql`.
- Requisitos que cubre (RF/RNF): RF-03, RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): pruebas automáticas (131 de 131 y 7 de 7 del instalador, en bases de pruebas) y MAN-50 a 54.
  Migración aplicada en la base local.
- Impacto en la memoria (apartados que habría que revisar): RF-03 (plazos de respuesta), RF-07 (configuración),
  RNF-03 (inactividad y contraseñas), capturas de Configuración.
- Pendiente o problemas: en la instalación local, Apache no puede escribir `server/data/config.php` (es del usuario
  del sistema), así que la configuración general no se guarda desde la aplicación hasta darle permiso. El despliegue
  local excluye ahora ese archivo para no sobrescribir la configuración guardada.

## 2026-11-18 · Dashboard del tutor: pendientes agrupados por evento
- Rama / commit: `feat/dashboard-pendientes-por-evento`
- Qué se ha hecho: a petición del usuario, «Pendientes de este mes» muestra una tarjeta por evento (nombre, día de la
  semana y fecha, y «Necesita circular» una sola vez si la lleva) y dentro una ficha por educando con su nombre, el
  color de su sección y lo que falta («Confirmar asistencia» o «Falta la circular»). Antes había una ficha suelta por
  educando y evento. Un evento con tres educandos o más ocupa dos columnas para que quepan en una fila.
- Archivos creados o modificados: `public/nucleo/dashboard.js` (`renderPendientesTutor`), `server/api/superapi.php`
  (el pendiente incluye también el nombre del educando), `public/estilo.css`, versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: la agrupación se hace en el cliente con un `Map` por `evento_id` (el servidor ya los
  envía ordenados por fecha). Dentro de una familia basta el nombre; el completo aparece al pasar el ratón.
  Comprobado con capturas (datos inventados con tres hijos) en pantalla ancha y en móvil, y con la respuesta real de
  Apache para una familia de ejemplo.
- Requisitos que cubre (RF/RNF): RF-07, RNF-06.
- Cómo probarlo (pasos): entrar como `ana.garcia@familias.ingeriar.test` (contraseña `Seeonee-2026`).
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard del tutor).
- Pendiente o problemas: ninguno.

## 2026-11-18 · Ventana de documentación del educando: pestañas e iconos
- Rama / commit: `feat/documentacion-educando-iconos`
- Qué se ha hecho: a petición del usuario:
  - No se podía bajar hasta el final de la ventana (las circulares quedaban cortadas). Causa: `.modal-dialogo` tenía
    `max-height: calc(100vh - 32px)` y además `margin-top: 5%`, así que su parte de abajo quedaba fuera de la pantalla.
    Ahora `max-height: 92vh` y `margin: 4vh auto`. Afecta a todas las ventanas modales.
  - La ventana tiene dos pestañas: «Fichas de inscripción (6/8)» y «Circulares de actividades (2)».
  - Cada ficha tenía hasta cinco botones con texto. Ahora (opción elegida por el usuario: botones de icono): resumen
    arriba, leyenda de iconos y filas con la misma rejilla: nombre (y «Opcional»), etiqueta de estado de color con su
    detalle (quién y cuándo revisó, observaciones) y botones de icono SVG (plantilla en blanco, ver, subir o sustituir,
    correcto, pedir corrección) con su nombre en `title` y `aria-label`. Cada icono tiene siempre su hueco para que
    queden en columna; el del estado actual va relleno. La familia solo ve los tres primeros.
- Archivos creados o modificados: `public/nucleo/documentos.js` (`crearBloqueInscripcion`, resumen, leyenda, `icono`,
  `enlaceIcono`, `crearEstado`, `crearBotonSubir`, `crearBotonRevisar`), `public/nucleo/tabla.js` (pestañas en
  `mostrarDocumentosEducando`), `public/estilo.css` (modal, pestañas, filas, iconos y etiquetas), versión de los
  scripts, `noteas.md`.
- Decisiones técnicas y motivo: iconos en SVG dibujados con `createElementNS` (se ven igual en todos los navegadores,
  sin archivos ni librerías). El número de columnas de iconos depende de los permisos y se pasa a CSS con la variable
  `--iconos-inscripcion`. Comprobado con capturas de la pantalla real como monitora y como familia.
- Requisitos que cubre (RF/RNF): RF-04, RNF-06.
- Cómo probarlo (pasos): Educandos → «Ver documentación» como `lucia.fernandez@monitores.ingeriar.test` y como
  `ana.garcia@familias.ingeriar.test` (contraseña `Seeonee-2026`).
- Impacto en la memoria (apartados que habría que revisar): capturas de la documentación del educando.
- Pendiente o problemas: «Pedir corrección» sigue pidiendo las observaciones con el cuadro del navegador (`prompt`).

## 2026-11-18 · Documentación técnica completa y datos de ejemplo
- Rama / commit: `feat/datos-ejemplo-y-documentacion`
- Qué se ha hecho: a petición del usuario:
  - `noteas.md` reescrito como documentación técnica para un desarrollador nuevo: qué es la aplicación, conceptos del
    dominio (ronda, sección, circular, ficha…), arquitectura, tecnologías y motivos, estructura de carpetas, Apache y
    despliegue, flujo de una petición, seguridad, cargos y tabla completa de permisos, base de datos (todas las
    tablas y relaciones), almacenamiento, referencia de la API, clases de dominio y funciones comunes, módulos del
    cliente, funcionalidades, estilos y criterios de interfaz, instalación y migraciones, copias, pruebas y datos de
    ejemplo y temas pendientes. Se corrigen datos antiguos (estados de factura, bloques del dashboard). El diario de
    cambios se conserva como §21.
  - `server/pruebas/datos-ejemplo.php`: carga por la API un conjunto completo de datos ficticios (8 monitores, uno
    también de tesorería; 19 familias con 26 educandos de todas las secciones, uno de baja reciente y otro vencido;
    eventos de la ronda anterior y actual; respuestas de asistencia, circulares, fichas entregadas y revisadas, una
    plantilla nueva, fotos, facturas en los tres estados e inventario). Se ejecutó en la instalación local.
  - `server/pruebas/dibujos.php`: dibujo de fotos y tiques sacado de `fotos-ejemplo.php` y un generador de PDF de una
    página para fichas, circulares y plantillas.
- Archivos creados o modificados: `noteas.md`, `server/pruebas/datos-ejemplo.php` (nuevo), `server/pruebas/dibujos.php`
  (nuevo), `server/pruebas/fotos-ejemplo.php`.
- Decisiones técnicas y motivo: los datos se cargan por la API con las cuentas de cada papel (administrador, monitores,
  familias), así pasan las mismas validaciones y permisos y los archivos los escribe Apache en sus carpetas (Claude
  Code no tiene permiso de escritura en `storage/` de Apache). Las circulares de eventos ya pasados de la ronda se
  entregan creando el evento con fecha futura y poniéndole después su fecha (las familias no pueden responder a
  eventos terminados). Todos los datos son ficticios, con dominios `.test`. Probado antes en la base de pruebas
  (también que no duplica al repetirlo).
- Requisitos que cubre (RF/RNF): RNF de documentación y mantenimiento; apoyo a las pruebas manuales.
- Cómo probarlo (pasos): entrar con `marta.rodriguez@monitores.ingeriar.test` o `ana.garcia@familias.ingeriar.test`
  (contraseña `Seeonee-2026`).
- Impacto en la memoria (apartados que habría que revisar): toda la memoria técnica puede apoyarse en `noteas.md`.
- Pendiente o problemas: la migración de fichas permanentes de la instalación local la tiene que ejecutar el usuario
  con `sudo -u www-data` (queda una ficha en la carpeta de la ronda).

## 2026-11-18 · E-17 Carpetas por ronda para la galería y las facturas
- Rama / commit: `feat/E-17-carpetas-galeria-facturas`
- Qué se ha hecho: a petición del usuario, los archivos de la galería y de las facturas dejan de estar todos en una
  carpeta:
  - Galería: `storage/galeria/<ronda>/<id>-<nombre-del-evento>/<aleatorio>.<ext>` (ronda de la fecha del evento).
  - Facturas: `storage/facturas/<ronda>/factura-<id>-<aleatorio>.<ext>` (ronda de la fecha de compra).
  - Al editar un evento (fecha o nombre) sus fotos se mueven a la carpeta nueva; al cambiar la fecha de compra de una
    factura, su imagen también. Al borrar se quitan las carpetas que quedan vacías.
  - Script `2026-11-carpetas-galeria-facturas.php` para mover los archivos que ya existen.
- Archivos creados o modificados: `server/data/almacenamiento.php` (nuevo: rutas, guardar, mover y borrar dentro de
  `storage/`), `server/api/galeria.php`, `server/api/facturas.php`, `server/api/superapi.php` (borrar y editar
  eventos), `server/pruebas/fotos-ejemplo.php`, `server/pruebas/pruebas.php` (GAL-10, GAL-11, FAC-13 y limpieza con
  rutas relativas), `server/data/migraciones/2026-11-carpetas-galeria-facturas.php` (nuevo), `docs/PLAN-PRUEBAS.md`,
  `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: decisiones del usuario: ronda › evento para la galería (sin el tipo, que puede cambiar),
  facturas por ronda (como el resto) y las fotos no se borran con las rondas vencidas. La carpeta del evento lleva el id
  delante para no chocar entre eventos con el mismo nombre. En la base de datos se guarda la ruta relativa y todas las
  rutas se comprueban con `realpath` dentro de `storage/<tipo>/` antes de leer, mover o borrar. Las funciones comunes
  lanzan excepciones en lugar de responder, para usarlas también desde los scripts.
- Requisitos que cubre (RF/RNF): RF-04, RF-05, RNF-03.
- Cómo probarlo (pasos): pruebas automáticas (124 de 124 en una base de pruebas). En la instalación local, mover los
  archivos existentes:
  `sudo -u www-data php /var/www/html/Ingeriar/server/data/migraciones/2026-11-carpetas-galeria-facturas.php --confirmar`.
- Impacto en la memoria (apartados que habría que revisar): estructura de `storage/`, galería (RF-04) y facturas (RF-05).
- Pendiente o problemas: ninguno.

## 2026-11-18 · Configuración: columnas alineadas y nombres de documentos más anchos
- Rama / commit: `feat/E-16-conservacion-rondas`
- Qué se ha hecho: a petición del usuario, en Configuración:
  - «Documentos base y plantillas»: cada fila tiene siempre las mismas cinco columnas (nombre, opciones, plantilla
    actual, archivo nuevo y guardar), aunque alguna quede vacía. El nombre ocupa el espacio libre y se lee entero;
    todos los «Guardar» quedan en la misma columna y con el mismo ancho. La circular (sin casillas) ya no desplaza la fila.
  - Casillas sueltas de los formularios («Modo oscuro», «Mostrar educandos sin sección», «Permitir asistencia en
    eventos pasados»): a la izquierda y a la altura de los demás campos. Los controles de una misma fila quedan
    alineados abajo aunque una etiqueta ocupe dos líneas.
  - «Listas de la aplicación»: «Activo» y «Quitar» siempre en las dos últimas columnas, pegados a la derecha y en la
    misma posición en todas las listas (antes cambiaban según la lista tuviera edades o no).
- Archivos creados o modificados: `public/nucleo/documentos.js` (celdas de cada fila), `public/estilo.css`
  (`.fila-plantilla`, `.celda-plantilla-*`, `.fila-catalogo`, `.caja-configuracion > .campo`), versión de los scripts,
  `noteas.md`.
- Decisiones técnicas y motivo: rejilla CSS con la misma plantilla de columnas en todas las filas (ancho fijo para los
  controles y `1fr` para el texto) en lugar de `flex-wrap`, que coloca cada elemento según el ancho de los anteriores.
  En pantallas estrechas las filas pasan a dos columnas y a una. Comprobado con capturas de la pantalla real de
  Configuración (administrador de demostración) a 1400 y 1100 px.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): entrar como administrador y abrir Configuración.
- Impacto en la memoria (apartados que habría que revisar): capturas de Configuración.
- Pendiente o problemas: en «Cargos y permisos» la cabecera de cada cargo es estrecha (el nombre «Administrador» se
  corta); no se ha cambiado.

## 2026-11-18 · E-16 Rondas vencidas y fichas permanentes
- Rama / commit: `feat/E-16-conservacion-rondas`
- Qué se ha hecho: a petición del usuario, se reorganizan los documentos para poder borrar rondas enteras:
  - Las fichas de inscripción se guardan en `storage/documentos/permanente/<educando>/`, fuera de las rondas.
  - Las circulares de actividades siguen en `<ronda>/<sección>/<educando>/`, pero con la ronda y la sección **del
    evento** (antes, las del día en que se subía: una circular subida en agosto para septiembre iba a la ronda anterior).
  - Configuración → «Rondas vencidas»: lista las rondas cuyo final (31 de agosto) es anterior al plazo de conservación,
    con sus archivos y respuestas, y al confirmar borra la carpeta de la ronda y las respuestas de asistencia de sus
    eventos (los eventos se quedan). Las fichas permanentes no se tocan.
  - Script `2026-11-fichas-permanentes.php` para mover las fichas ya entregadas a la carpeta permanente.
- Archivos creados o modificados: `server/api/superapi.php` (ruta `conservacion_rondas`), `server/api/documentos.php`
  (carpeta permanente), `server/api/archivo.php` (ronda y sección del evento), `server/api/comun.php`
  (`borrarCarpetaDentroDe`), `public/nucleo/configuracion.js` (bloque «Rondas vencidas»),
  `server/data/migraciones/2026-11-fichas-permanentes.php` (nuevo), `server/pruebas/pruebas.php` (RON-01 a RON-05,
  DOC-07, limpieza de circulares de eventos de prueba), `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: **cambia E-14** (las fichas iban en la carpeta de la ronda) y **amplía E-06** (solo se
  borraba lo de educandos dados de baja), por decisión del usuario. Decisiones del usuario: se mantiene la fecha de baja
  para borrar el educando y sus fichas permanentes 5 años después (no se conservan datos personales sin límite), y al
  borrar una ronda se borran también sus respuestas de asistencia. El plazo es el mismo `plazo_conservacion_anos`. El
  servidor recalcula qué rondas han vencido y solo borra esas; primero borra en la base de datos (transacción) y después
  los archivos, comprobando que cada ruta está dentro de `storage/documentos`. El borrado queda en `registro_accesos`.
  La migración se ejecuta con el usuario del servidor web porque `storage/` es suyo.
- Requisitos que cubre (RF/RNF): RF-04, RF-02, RNF-03.
- Cómo probarlo (pasos): pruebas automáticas (121 de 121 en una base de pruebas) y MAN-48, MAN-49. En la instalación
  local, mover las fichas existentes:
  `sudo -u www-data php /var/www/html/Ingeriar/server/data/migraciones/2026-11-fichas-permanentes.php --confirmar`.
- Impacto en la memoria (apartados que habría que revisar): RF-04 (documentación y conservación), protección de datos
  (plazos de conservación), estructura de `storage/`.
- Pendiente o problemas: las rondas se interpretan como años 2000 a 2099 (nombre de carpeta «AA-BB»).

## 2026-11-18 · Tablas: columna de acciones hasta el final de la fila
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, en la tabla de educandos (y en las demás tablas genéricas) los botones de
  acciones no llegaban al final de la fila y quitaban espacio al resto. La celda de acciones se alinea a la derecha, se
  centra en la fila y ocupa solo lo que necesitan sus botones.
- Archivos creados o modificados: `public/estilo.css` (`td.acciones`, `th.columna-acciones`), `public/nucleo/tabla.js`
  (clase de la cabecera «Acciones»), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: la causa era `display:flex` en la propia celda `td.acciones`: deja de ser una celda de
  tabla y no se estira con la fila. Se vuelve a `display:table-cell` con `width:1%` (la columna se ajusta a su
  contenido) y separación entre botones con margen. La clase `.acciones` fuera de tablas no cambia. Comprobado con
  capturas de una réplica de la tabla antes y después.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): abrir Educandos como monitor o administrador.
- Impacto en la memoria (apartados que habría que revisar): capturas de las tablas.
- Pendiente o problemas: ninguno.

## 2026-11-18 · Plano del inventario: botones de crear juntos a la derecha
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, «+ Ubicación» y «+ Material» van en un mismo contenedor, juntos y pegados a
  la derecha de la barra del plano (antes quedaban separados).
- Archivos creados o modificados: `public/nucleo/inventario.js`, `public/estilo.css` (`.botones-plano`), versión de los
  scripts, `noteas.md`.
- Decisiones técnicas y motivo: un `div` con `display:flex` y `margin-left:auto` dentro de la barra.
- Requisitos que cubre (RF/RNF): RNF-06.
- Cómo probarlo (pasos): abrir Inventario › Plano.
- Impacto en la memoria (apartados que habría que revisar): capturas del inventario.
- Pendiente o problemas: ninguno.

## 2026-11-18 · Plano del inventario: cada caja ocupa tantas columnas como sububicaciones
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, sustituye a «toda la fila» (entrada siguiente): una ubicación con dos
  sububicaciones ocupa dos columnas, con tres, tres, y así; nunca más de las que caben, para no desbordarse.
- Archivos creados o modificados: `public/nucleo/inventario.js` (`ajustarAnchos`, `data-columnas` en cada caja y
  recálculo al cambiar el tamaño de la ventana), `public/estilo.css` (fuera `.caja-ancha`), versión de los scripts,
  `noteas.md`.
- Decisiones técnicas y motivo: el número de columnas de la rejilla (`auto-fill`) depende del ancho de la pantalla y
  del panel, y CSS no permite limitar un `span` a las columnas que hay (si se pasa, crea columnas de más y se
  desborda). Por eso se lee con `getComputedStyle(...).gridTemplateColumns` después de pintar y se aplica
  `grid-column: span N`, primero en el plano y después dentro de cada caja. Comprobado con capturas a 1700 y 1000 px.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): con el inventario de ejemplo: Local y Trastero (tres sububicaciones) ocupan tres columnas;
  Zona A (dos estanterías) ocupa dos dentro del Trastero; al estrechar la ventana se ajustan sin desbordarse.
- Impacto en la memoria (apartados que habría que revisar): capturas del inventario.
- Pendiente o problemas: ninguno.

## 2026-11-18 · Plano del inventario: cajas anchas para ubicaciones con varias sububicaciones
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, con muchos datos había que bajar mucho para ver el plano. Ahora una ubicación
  con dos o más sububicaciones ocupa toda la fila (en el plano y dentro de otra caja) y sus sububicaciones se reparten
  a lo ancho. Las cajas pequeñas rellenan los huecos y cada caja mide solo lo que necesita.
- Archivos creados o modificados: `public/nucleo/inventario.js` (clase `caja-ancha`), `public/estilo.css`, versión de
  los scripts, `noteas.md`.
- Decisiones técnicas y motivo: se usa la fila entera (`grid-column: 1 / -1`) en lugar de un número fijo de columnas,
  porque el número de columnas depende del ancho de la pantalla y del panel (en las listas el plano es más estrecho):
  así no se desborda nunca. Con `grid-auto-flow: dense` el orden visual de las cajas puede no ser el alfabético.
- Requisitos que cubre (RF/RNF): RF-06, RNF-06.
- Cómo probarlo (pasos): con el inventario de ejemplo, abrir el plano: Local, Trastero y Armario de secciones ocupan
  toda la fila.
- Impacto en la memoria (apartados que habría que revisar): capturas del inventario.
- Pendiente o problemas: ninguno.

## 2026-11-18 · Inventario y listas de ejemplo
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, script que carga un inventario y listas de ejemplo para probar el plano y
  el reparto: 18 ubicaciones (Local con armario y baldas por sección, Trastero con zonas y estanterías, furgoneta, casa
  de colonias), 33 materiales repartidos en varias ubicaciones (dos sin existencias) y cinco listas (acampada de
  Tropa, excursión de Manada, travesía de Rutas con ubicaciones preferidas, actividad en el local y la plantilla
  «Campamento de verano (base)»), con material que falta y compras que no están en el inventario.
- Archivos creados o modificados: `server/pruebas/inventario-ejemplo.php` (nuevo), `noteas.md`.
- Decisiones técnicas y motivo: carga los datos por la API con un usuario que gestione el inventario, así pasan las
  mismas validaciones y el bloqueo de fichero y no hace falta permiso de escritura en `storage/`. No duplica lo que ya
  existe (se puede ejecutar varias veces). El reparto de las listas es el mismo que hace la aplicación. Solo datos
  ficticios.
- Requisitos que cubre (RF/RNF): RF-06 (apoyo a las pruebas manuales MAN-36 a MAN-47).
- Cómo probarlo (pasos): `php server/pruebas/inventario-ejemplo.php http://localhost/Ingeriar/public <correo> <contraseña> --confirmar`
  y abrir Inventario.
- Impacto en la memoria (apartados que habría que revisar): ninguno (herramienta de pruebas).
- Pendiente o problemas: ninguno.

## 2026-11-18 · E-15 Listas de material con reparto automático y compras calculadas
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, al hacer una lista solo se dice cuánto se necesita de cada cosa y la
  aplicación indica de dónde sacarlo y qué hay que comprar. El panel derecho tiene tres bloques:
  - «Lo que necesitamos»: se añade arrastrando una ficha del plano, con «→» o escribiendo el nombre en «+ Añadir»
    (sugiere los materiales del inventario; si no está, va a comprar). Cada fila solo tiene «Necesarios».
  - «Material que tenemos y dónde está» (calculado): «Lápices: 10 de 20 · Coger 6 de Trastero › Zona A, 4 de Local».
  - «Hay que comprar» (calculado): lo que falta porque no hay bastante y lo que no está en el inventario, con el motivo.
- Archivos creados o modificados: `public/nucleo/inventario.js` (`repartir`, `necesitar`, `crearAnadir`,
  `crearNecesidad`, `bloqueTenemos`, `bloqueComprar`; fuera la edición de cada toma y el asa ⠿),
  `server/api/inventario.php` (guarda `preferidas` en cada línea, solo ubicaciones que existen), `public/estilo.css`,
  versión de los scripts, `server/pruebas/pruebas.php` (INV-15), `docs/PLAN-PRUEBAS.md` (también MAN-45 a MAN-47),
  `docs/ENCARGOS.md`, `noteas.md`.
- Decisiones técnicas y motivo: **cambia la decisión de E-04** (reparto manual) por decisión del usuario. Orden del
  reparto elegido por el usuario: primero donde más hay (menos sitios a los que ir); se corrige arrastrando la ficha de
  la ubicación preferida, que pasa delante («elegida»); «Reparto automático» quita las preferencias. El reparto se hace
  en el cliente y el servidor sigue comprobando que no se coja de un sitio más de lo que hay (INV-08). Se recalcula al
  abrir una lista, así las listas antiguas se ajustan a las existencias actuales. El formato del JSON no cambia (solo se
  añade `preferidas`).
- Requisitos que cubre (RF/RNF): RF-06, RNF-03.
- Cómo probarlo (pasos): pruebas automáticas (116 de 116 en una base de pruebas) y MAN-45 a MAN-47.
- Impacto en la memoria (apartados que habría que revisar): RF-06 (listas de material: ya no se elige a mano de dónde
  coger; reparto automático).
- Pendiente o problemas: durante el trabajo, Claude Code ejecutó por error las pruebas automáticas contra la base de
  desarrollo local en lugar de la de pruebas (las variables de entorno no se aplicaron). La limpieza de las pruebas
  borró todos sus datos y se comprobó que no quedó nada; después se repitieron contra la base de pruebas.

## 2026-11-17 · E-15 Inventario visual con arrastrar y soltar
- Rama / commit: `feat/E-15-inventario-visual`
- Qué se ha hecho: a petición del usuario, el inventario es más interactivo:
  - «Material y ubicaciones» se ve como un plano: cada ubicación es una caja (sus sububicaciones van dentro) con una
    ficha por material y su cantidad. Selector «Plano / Tabla»; la tabla anterior se mantiene. Los materiales sin
    existencias salen en una caja «Sin existencias». La búsqueda resalta las fichas que coinciden.
  - Arrastrar una ficha a otra caja abre un cuadro con la cantidad (número y deslizador, por defecto todo) y la mueve;
    si el destino ya tenía ese material, se suma. Arrastrar el título de una caja a otra la convierte en sububicación;
    al fondo del plano, en ubicación principal. Botón «⇄» en cada ficha para hacerlo sin ratón.
  - Listas de material: el panel «Lo que hay» es el mismo plano, con lo que queda después de lo que ya coge la lista.
    Las fichas se arrastran a la derecha (o «→») y una toma se arrastra de vuelta (asa ⠿) para quitarla. El cuadro de
    cantidad sustituye al `prompt` del navegador.
- Archivos creados o modificados: `server/api/inventario.php` (acción `mover_material`), `public/nucleo/inventario.js`
  (plano, arrastrar y soltar, cuadro de cantidad), `public/estilo.css` (sección INVENTARIO), versión de los scripts,
  `server/pruebas/pruebas.php` (INV-11 a INV-14), `docs/PLAN-PRUEBAS.md` (también MAN-42 a MAN-45), `docs/ENCARGOS.md`,
  `noteas.md`.
- Decisiones técnicas y motivo: arrastrar y soltar nativo de HTML, sin librerías (como el tablero de facturas). Lo
  arrastrado se guarda en el objeto (`this.arrastre`) y cada caja decide si lo acepta; la más interior recoge el evento y
  soltar sobre la caja de origen no hace nada. El movimiento se hace en el servidor en una sola operación dentro del
  bloqueo del JSON, así dos movimientos simultáneos no dejan cantidades negativas. Mover una caja reutiliza
  `guardar_ubicacion`, que ya impedía meter una ubicación dentro de sí misma.
- Requisitos que cubre (RF/RNF): RF-06, RNF-03 (permiso `inventario.gestionar` en el servidor), RNF-06 (alternativa con
  teclado).
- Cómo probarlo (pasos): pruebas automáticas (115 de 115) y MAN-42 a MAN-45 como monitor.
- Impacto en la memoria (apartados que habría que revisar): RF-06 (inventario y listas), capturas de la interfaz.
- Pendiente o problemas: en pantallas táctiles el arrastre nativo de HTML no funciona; ahí se usan los botones «⇄» y «→».

## 2026-11-17 · Facturas: tablero agrupado por responsable
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, en el tablero de facturas, quien ve las facturas de todos (tesorería y
  administrador) las tiene agrupadas por persona en las tres columnas. Cada grupo empieza con un separador con el
  nombre del responsable, una línea y el número de facturas e importe de ese grupo; los grupos van por orden
  alfabético. El nombre del responsable se quita de la tarjeta porque ya está en el separador.
- Archivos creados o modificados: `public/nucleo/facturas.js` (`crearColumna`, `crearTarjeta`), `public/estilo.css`
  (`.separador-responsable`), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: solo es presentación; los datos y permisos no cambian (el servidor ya enviaba el
  responsable a quien tiene `facturas.ver_todas`). Arrastrar entre columnas sigue funcionando igual.
- Requisitos que cubre (RF/RNF): RF de facturas (E-05), RNF-03.
- Cómo probarlo (pasos): entrar como tesorería o administrador y abrir Facturas: las tarjetas aparecen bajo el nombre
  de cada persona; un monitor sin tesorería ve sus facturas sin separadores.
- Impacto en la memoria (apartados que habría que revisar): facturas (E-05).
- Pendiente o problemas: ninguno.

## 2026-11-17 · Dashboard: facturas pendientes de revisar y de pagar (tesorería)
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, el dashboard de tesorería muestra el bloque «Facturas» con dos columnas:
  «Pendientes de revisar» (estado `pendiente`) y «Pendientes de pagar» (estado `revisada`). Cada columna indica el
  número de facturas y el importe total, y lista las 8 más antiguas (concepto, importe, responsable, fecha de compra);
  si hay más, indica cuántas quedan en el apartado Facturas.
- Archivos creados o modificados: `server/api/superapi.php` (`tesoreria.por_revisar` y `tesoreria.por_pagar`),
  `public/nucleo/dashboard.js` (`renderFacturasTesoreria`, `formatearImporte`), `public/estilo.css`, versión de los
  scripts, `noteas.md`.
- Decisiones técnicas y motivo: el bloque depende del permiso `facturas.cambiar_estado` (comprobado en el servidor),
  igual que el resto de bloques del dashboard desde E-13; por eso también lo ve el administrador. Las columnas
  reutilizan los estilos del tablero de facturas (mismos colores por estado).
- Requisitos que cubre (RF/RNF): RF-07, RNF-03.
- Cómo probarlo (pasos): entrar con un usuario con el cargo de tesorería (o administrador): aparece el bloque; con un
  monitor o un tutor no aparece ni el servidor envía los datos.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard por cargo), facturas (E-05).
- Pendiente o problemas: los datos de demostración no tienen ningún usuario con el cargo de tesorería; se ha
  comprobado con el administrador.

## 2026-11-17 · Dashboard: mini calendario limitado al trimestre
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, el mini calendario del dashboard («Calendario del trimestre») solo incluye
  los eventos no terminados que empiezan antes de que acabe el trimestre natural en curso.
- Archivos creados o modificados: `server/api/superapi.php` (filtro de `mini_calendario`), `public/nucleo/dashboard.js`
  (título y texto vacío), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: se toma el trimestre natural (enero-marzo, abril-junio, julio-septiembre,
  octubre-diciembre); el filtro se hace en el servidor para no enviar eventos que no se muestran.
- Requisitos que cubre (RF/RNF): RF-07.
- Cómo probarlo (pasos): entrar como tutor: el calendario no muestra eventos posteriores al 31/12 (en noviembre).
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard del tutor).
- Pendiente o problemas: si se prefiere el trimestre de la ronda scout (sep–dic, ene–mar, abr–jun) hay que cambiarlo.

## 2026-11-17 · Dashboard del tutor: pendientes del mes y calendario
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, para los tutores:
  - Se quita la tarjeta de cumpleaños (el servidor ya no se los envía).
  - «Pendientes y calendario» se separa en dos bloques. «Pendientes de este mes»: una ficha por educando y evento del
    mes actual (que no haya terminado) en el que falta confirmar la asistencia (con «Necesita circular» si la lleva) o
    en el que va pero falta entregar la circular («Falta documentación»). Cada ficha muestra educando, evento y fecha y
    tiene el color de fondo de la sección del educando. «Calendario»: próximos eventos de sus secciones.
  - Solo aparecen eventos que convocan a la sección de cada educando (antes se contaban todos los eventos futuros).
- Archivos creados o modificados: `server/api/superapi.php` (`tutor.pendientes`, sin cumpleaños para el tutor; fuera los
  contadores anteriores), `public/nucleo/dashboard.js` (`renderPendientesTutor`, `renderCalendarioTutor`; fuera
  `renderPanelTutor`), `public/estilo.css` (fichas de pendientes; «Próximas actividades» reparte el ancho entre tres o
  cuatro tarjetas; fuera `.dashboard-pendientes`), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: las fichas reutilizan las clases `.fila-seccion-<código>` (los mismos colores que la
  tabla de educandos). Comprobado con capturas de Firefox sin ventana y con los datos del usuario a través de Apache.
- Requisitos que cubre (RF/RNF): RF-03, RF-07, RNF-03, RNF-06.
- Cómo probarlo (pasos): entrar como tutor con algún evento este mes con circular: aparecen sus fichas; responder la
  asistencia o subir la circular hace que desaparezcan.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard del tutor).
- Pendiente o problemas: una sección nueva del catálogo no tiene color de fondo en el CSS (su ficha sale sin color).

## 2026-11-17 · Dashboard: asistencias del sábado en un único anillo doble
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario (con cinco gráficas no se veía bien), las asistencias del sábado se muestran en un
  solo círculo: anillo interior con una porción por sección (proporcional a sus educandos convocados) y anillo exterior con
  los tramos de cada sección (asiste y entregó, asiste sin circular, sin responder, no asiste) en los tonos de su color.
  Al lado, una tabla con las cifras por sección y tramo y el total. Al pasar el ratón se ve la cifra y el porcentaje.
- Archivos creados o modificados: `public/nucleo/graficas.js` (nuevo `crearAnilloAgrupado`), `public/nucleo/dashboard.js`
  (`renderAsistenciasSabado`), `public/estilo.css` (`.anillo-agrupado`, `.tabla-grafica-agrupada`, `.muestra-color`;
  fuera `.graficas-secciones`), versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo: anillo doble (tipo «sunburst») para ver a la vez el peso de cada sección y su desglose;
  la tabla evita tener que adivinar cifras pequeñas. La tabla no usa el estilo general (cabecera de color) para no
  recargar el bloque. Comprobado con capturas de Firefox sin ventana.
- Requisitos que cubre (RF/RNF): RF-03, RF-07, RNF-06.
- Cómo probarlo (pasos): entrar como monitor y pasar el ratón por el anillo.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard), gráficas SVG.
- Pendiente o problemas: ninguno conocido.

## 2026-11-17 · Dashboard: solo las gráficas del sábado, más grandes
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, se quitan las demás gráficas del dashboard («Próximos eventos por tipo»,
  «Usuarios por cargo» y «Estado de próximas asistencias» del tutor) y las gráficas del sábado se colocan en una
  cuadrícula de dos columnas (una en pantallas de menos de 900 px) para que se vean más grandes.
- Archivos creados o modificados: `server/api/superapi.php` (ya no calcula ni envía `graficas`), `public/nucleo/dashboard.js`
  (sin `renderGraficas`), `public/estilo.css` (`.graficas-secciones` en dos columnas; fuera `.dashboard-graficas`),
  versión de los scripts, `noteas.md`.
- Requisitos que cubre (RF/RNF): RF-07, RNF-06.
- Cómo probarlo (pasos): entrar como monitor: solo aparecen las gráficas del sábado, dos por fila.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard).
- Pendiente o problemas: con cinco secciones la última queda sola en su fila.

## 2026-11-17 · Dashboard: asistencias del sábado en gráficas por sección
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, la tabla de asistencias del próximo sábado se sustituye por una gráfica de anillo
  por sección. Cada gráfica usa los tonos del color de su sección, de claro a oscuro: asiste y ha entregado la circular,
  asiste sin entregarla, no ha respondido y no asiste. Solo para el próximo evento de tipo sábado.
- Archivos creados o modificados: `server/api/superapi.php` (cuatro grupos por sección y si el sábado lleva circular),
  `public/nucleo/graficas.js` (parámetro opcional `colores`), `public/nucleo/dashboard.js` (`renderAsistenciasSabado`,
  `tonosSeccion`, `mezclarColor`, `ordenarSecciones`), `public/estilo.css`, versión de los scripts, `noteas.md`.
- Decisiones técnicas y motivo:
  - Los colores de sección en el CSS son pastel (fondos de tabla); para las gráficas se usa el mismo matiz más intenso y
    se sacan cuatro tonos mezclando con blanco y negro. Una sección nueva del catálogo usa el color del grupo.
  - Sin circular, «asiste y entregó» y «asiste sin circular» se juntan en «Asiste» (tres tramos).
  - Se comprobó el aspecto con una página de prueba y una captura de Firefox sin ventana.
- Requisitos que cubre (RF/RNF): RF-03, RF-07.
- Cómo probarlo (pasos): entrar como monitor o administrador: aparecen las gráficas de las secciones convocadas al próximo sábado.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (dashboard), gráficas SVG con paleta por sección.
- Pendiente o problemas: los colores base de las secciones están en `dashboard.js`; si se cambian en el CSS hay que cambiarlos también aquí.

## 2026-11-17 · Dashboard: bloque «Próximas actividades»
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, el bloque `dashboard-resumen` muestra el próximo sábado, la próxima acampada
  (con cuánto falta), el próximo evento que no es sábado ni acampada y los cumpleaños de la semana contada de domingo a
  sábado (nombre, edad que cumple y día). Antes: próximo evento, número de sábados del mes, próxima acampada y cumpleaños
  de los próximos siete días.
- Archivos creados o modificados: `server/api/superapi.php` (datos del resumen), `public/nucleo/dashboard.js`
  (`renderResumen`, `formatearDiaMes`), versión de los scripts en las páginas, `noteas.md`.
- Decisiones técnicas y motivo: el tutor solo ve los cumpleaños de sus educandos (antes veía los de todo el grupo);
  coherente con la indicación del usuario de que al tutor solo le aparezca lo de sus educandos.
- Requisitos que cubre (RF/RNF): RF-07, RNF-03.
- Cómo probarlo (pasos): entrar como monitor y como tutor y comparar los cumpleaños y los próximos eventos.
- Impacto en la memoria (apartados que habría que revisar): RF-07 (contenido del dashboard).
- Pendiente o problemas: los cumpleaños son solo de educandos (los usuarios no tienen fecha de nacimiento).

## 2026-11-17 · Dashboard sin indicadores
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: a petición del usuario, se quita la fila de indicadores del dashboard (`article.indicador`: usuarios,
  educandos, eventos próximos, documentos, gasto, mis facturas, asistencias…). El resto del dashboard (próximas actividades,
  tabla del sábado, panel del tutor y gráficas) queda como estaba.
- Archivos creados o modificados: `server/api/superapi.php` (ya no calcula ni envía `indicadores`; se quitan las consultas
  que solo servían para ellos), `public/nucleo/dashboard.js` (sin `renderIndicadores`), `public/estilo.css` (sin
  `.indicador` ni `.dashboard-indicadores`), versión de los scripts en las páginas, `noteas.md`.
- Requisitos que cubre (RF/RNF): RF-07.
- Cómo probarlo (pasos): entrar con cualquier cargo: el dashboard empieza por «Próximas actividades».
- Impacto en la memoria (apartados que habría que revisar): RF-07 (contenido del dashboard).
- Pendiente o problemas: el usuario seguirá revisando el dashboard.

## 2026-11-17 · Revisión del dashboard (deshecha) y versión en los scripts
- Rama / commit: `feat/dashboard`
- Qué se ha hecho: se implementó una revisión del dashboard propuesta por el usuario (próximas actividades por categorías,
  sábado por sección, cumpleaños, facturas para tesorería y bloque del tutor con calendario trimestral). Al verla, el
  usuario pidió deshacerla para replantearla: se ha revertido con `git revert` y **el dashboard vuelve a ser el anterior**.
  No hay que documentar esa revisión en la memoria.
- Se mantiene: las páginas cargan los scripts y `estilo.css` con `?v=<versión>` (hay que cambiarla al modificar JS o CSS),
  porque el navegador del usuario mezcló un `codigo.js` nuevo con un `dashboard.js` antiguo de la caché.
- Archivos creados o modificados (netos): `public/index.html`, `public/login.html`, `public/instalador.html`, `noteas.md`.
  En la base local del usuario se quitó la columna `usuarios.fecha_nacimiento` que había añadido la revisión.
- Requisitos que cubre (RF/RNF): RNF-02, RNF-05.
- Impacto en la memoria (apartados que habría que revisar): ninguno por el dashboard; despliegue (versión de los scripts).
- Pendiente o problemas: replantear el dashboard con el usuario.

## 2026-11-17 · E-11 · Instalador interactivo
- Rama / commit: `feat/E-11-instalador` (sale de `feat/E-12-copias`)
- Qué se ha hecho: `instalador.html` pasa a ser un asistente en cuatro pasos (base de datos, tablas, datos iniciales y
  administrador, revisión del SQL e instalación). Las tablas se editan sobre un modelo JSON (tipos, longitudes, ENUM, nulos,
  valores por defecto, claves, AUTO_INCREMENT, únicos, índices y claves foráneas con ON DELETE / ON UPDATE), que se puede
  descargar y volver a cargar, o se sube un `schema.sql` validado. Sustituye al formato de texto `modeloDeDatos.txt`.
- Archivos creados o modificados:
  - Nuevos: `server/instalacion/ModeloDatos.php`, `server/data/modelo.json`, `server/herramientas/generar-modelo.php`,
    `server/data/semillas/catalogos.sql`, `public/instalador.js`, `server/pruebas/pruebas-instalador.php`.
  - `server/api/instalar.php` (reescrito como API JSON), `public/instalador.html`, `public/estilo.css` (sección «INSTALADOR»),
    `server/pruebas/pruebas.php` (INS-01 e INS-02 con la API nueva), `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
  - Eliminado: `server/data/modeloDeDatos.txt`.
- Decisiones técnicas y motivo:
  - El SQL lo genera el servidor a partir del modelo validado (nombres con comillas invertidas, valores con `PDO::quote`):
    el cliente nunca envía SQL en el modo asistente. Las claves foráneas se crean al final con ALTER TABLE.
  - `modelo.json` se genera automáticamente desde una base creada con `schema.sql` (`generar-modelo.php`), en lugar de
    escribirlo a mano, para que el asistente y `schema.sql` no se desincronicen. La prueba INI-05 lo comprueba.
  - Se corrige lo detectado en E-09: el instalador ya crea las claves foráneas reales, carga los catálogos iniciales y
    `facturas.categoria` coincide con `schema.sql` (el modelo sale de él).
  - Subida de `schema.sql`: máximo 1 MB, UTF-8; se divide respetando cadenas y comentarios y se valida entero antes de
    ejecutar. Se admiten CREATE TABLE, INSERT (también INSERT … SELECT) y ALTER TABLE … ADD; se rechazan DROP, GRANT,
    REVOKE, LOAD, INTO OUTFILE/DUMPFILE, DELETE, UPDATE, TRUNCATE, procedimientos, etc. CREATE DATABASE y USE se ignoran
    para instalar siempre en la base configurada.
  - Transacciones: MySQL confirma cada CREATE TABLE y ALTER TABLE al momento (no se pueden deshacer); por eso se valida todo
    antes y, si una sentencia falla, se indica cuál. Los datos iniciales y el administrador sí van en una transacción.
  - Se mantiene el bloqueo de E-09 y se añade el token opcional `INGERIAR_TOKEN_INSTALACION`.
  - La contraseña de MySQL sigue viniendo de la configuración del servidor (E-10 sigue revertido provisionalmente).
- Requisitos que cubre (RF/RNF): RNF-05, RNF-06, RNF-03.
- Cómo probarlo (pasos):
  1. Crear una base vacía, apuntar a ella con `INGERIAR_DB_NAME` y abrir `instalador.html`: recorrer los cuatro pasos.
  2. Probar el modo «Subir schema.sql» con `server/data/schema.sql` y con un archivo que tenga `DROP TABLE` (se rechaza).
  3. `INGERIAR_DB_NAME=<base vacía> php server/pruebas/pruebas-instalador.php <url> --confirmar` → 7 de 7.
  Probado: 7 de 7 (incluida la equivalencia asistente = schema.sql) y 111 de 111 en la batería general.
- Impacto en la memoria (apartados que habría que revisar): 3.1, 3.5, 4.4 (indicados en el encargo); instalación y despliegue.
- Pendiente o problemas: la interfaz del asistente no se ha visto en un navegador desde aquí (MAN-40 y MAN-41). En la instalación
  local del usuario la aplicación ya está en uso, así que el instalador solo funciona con la sesión de administrador.

## 2026-11-17 · E-12 · Copia de seguridad de la base de datos y de storage
- Rama / commit: `feat/E-12-copias` (sale de `feat/E-04-inventario`)
- Qué se ha hecho: `server/copias/copia.php` (para cron) genera un zip con el volcado de MySQL y toda la carpeta `storage/`,
  con cifrado AES-256 opcional, permisos 0600, retención de las últimas N copias, bloqueo y registro de cada ejecución.
  `server/copias/restaurar.php` restaura una copia en una base vacía. En Configuración, «Copias de seguridad» lista y
  descarga las copias (con registro de accesos); la exportación JSON de `salida.php` se mantiene aparte.
- Archivos creados o modificados:
  - Nuevos: `server/copias/comun-copias.php`, `copia.php`, `restaurar.php`; `server/api/copias.php`, `public/api/copias.php`;
    `server/pruebas/pruebas-copias.php`; `copias/.htaccess`.
  - `public/nucleo/configuracion.js` y `public/estilo.css` (bloque de copias), `.gitignore` (`copias/*`),
    `server/pruebas/pruebas.php` (4 pruebas de la API), `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - **Diferencia con el encargo (aviso)**: el encargo pide cifrar el zip con AES. El cifrado AES nativo del formato zip
    requiere la extensión `php-zip` (ZipArchive), que no está instalada en el equipo del usuario. Se hace así: el zip se crea
    con `PharData` (incluido en PHP; se abre con cualquier programa) y, si hay clave, el zip completo se cifra con
    **AES-256-CBC por bloques de 1 MB + HMAC-SHA256** (cifrar y después autenticar) con claves derivadas por PBKDF2
    (200 000 vueltas). Resultado: `.zip.cifrado`, que se abre con `restaurar.php`. Si se instala `php-zip`, se podría
    cambiar a zip con AES nativo.
  - `mysqldump` y `mysql` se lanzan con `proc_open` sin pasar por la shell, y la contraseña va en un fichero de opciones
    temporal con permisos 0600 (no en la línea de órdenes).
  - Destino por defecto `copias/` en la raíz (fuera de `public/`, con `Require all denied` y en `.gitignore`), configurable con
    `INGERIAR_COPIAS_DESTINO`. Cron con el mismo usuario que Apache para que la web pueda leer copias con permisos 0600.
  - `restaurar.php` no restaura sobre una base con tablas ni sobre un `storage/` con archivos salvo `--sobrescribir`;
    con una clave incorrecta no toca nada (el HMAC se comprueba antes de descifrar).
  - La copia externa (Google Drive) queda como paso manual documentado en `noteas.md`.
- Requisitos que cubre (RF/RNF): RNF-04, RNF-03.
- Cómo probarlo (pasos):
  1. `php server/copias/copia.php` → aparece la copia en `copias/` y una línea en `copias/registro-copias.log`.
  2. Con `INGERIAR_COPIAS_CLAVE=...` → `.zip.cifrado`.
  3. Crear una base vacía y `php server/copias/restaurar.php <copia> --base=<base> --storage=/tmp/prueba --confirmar`.
  4. Configuración → «Copias de seguridad»: lista y descarga.
  5. `php server/pruebas/pruebas-copias.php --base-vacia=<base> --confirmar` → 8 de 8; `pruebas.php` → 111 de 111.
- Impacto en la memoria (apartados que habría que revisar): 2.6 (RNF-04), 3.5, 3.6, 4.4, 4.5 (indicados en el encargo);
  explicar el cifrado elegido y por qué no es el AES nativo del zip.
- Pendiente o problemas: programar la tarea con cron en el servidor del grupo y decidir la copia externa. En la instalación
  local del usuario el cron no está configurado (lo tiene que hacer con sudo).

## 2026-11-17 · E-04 · Inventario en JSON y listas de material
- Rama / commit: `feat/E-04-inventario` (sale de `feat/E-02-clases-dominio`)
- Qué se ha hecho: nueva vista «Inventario» (administrador y monitores) con dos pestañas. «Material y ubicaciones»: árbol
  libre de ubicaciones y materiales con su cantidad en cada una, buscador y filtro por ubicación. «Listas de material»: a la
  izquierda lo que hay y dónde, a la derecha lo que se lleva; se arrastra o se usa «→»; el monitor elige de qué ubicación coge
  cada cantidad; se calcula lo que hay que comprar; documento para imprimir; plantillas reutilizables con versiones.
- Archivos creados o modificados:
  - Nuevos: `server/dominio/AlmacenJson.php`, `server/api/inventario.php`, `public/api/inventario.php`, `public/nucleo/inventario.js`,
    `server/data/migraciones/2026-11-inventario.sql`, `storage/inventario/.gitkeep`.
  - `codigo.js`, `index.html`, `estilo.css` (sección «INVENTARIO»), `schema.sql` y `semillas/roles-permisos.sql`
    (permiso `inventario.gestionar`), `.gitignore`, `server/pruebas/pruebas.php` (10 pruebas), `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Base documental en JSON, como fija `CLAUDE.md` para el inventario (RA1 y RA5 de Acceso a datos): un documento para el
    inventario y otro para las listas. Las ubicaciones se guardan como lista plana con «padre» (árbol) para poder moverlas
    sin reescribir subárboles.
  - Concurrencia: `flock` compartido para leer y exclusivo para modificar, con la validación dentro del bloqueo; escritura
    atómica con fichero temporal y `rename`. Comprobado con diez escrituras simultáneas (INV-10).
  - Decisiones del usuario: la lista no descuenta del inventario; el monitor elige de dónde coge cada cantidad; lo que falta
    se apunta como compra; acceso para administradores y monitores (no tutores).
  - Cada línea guarda también el nombre del material para que una lista antigua se lea aunque el material se borre.
  - El documento se genera en una ventana aparte con su propio estilo de impresión (se puede guardar como PDF).
- Requisitos que cubre (RF/RNF): RF-06, RNF-03, RNF-06.
- Cómo probarlo (pasos):
  1. Ejecutar `2026-11-inventario.sql` (añade el permiso).
  2. Inventario → crear ubicaciones y material. Listas → nueva lista, pasar material, ajustar necesarios, añadir compras,
     «Documento para imprimir», «Guardar como plantilla» y «Usar para una salida».
  3. `php server/pruebas/pruebas.php <url> --confirmar` → 107 de 107.
- Impacto en la memoria (apartados que habría que revisar): RF-06, modelo de datos (documentos JSON), acceso a datos
  (base documental y bloqueo de ficheros), plan de pruebas.
- Pendiente o problemas:
  - La interfaz no se ha visto en un navegador desde aquí (MAN-36 a MAN-39).
  - En la instalación local del usuario `storage/` es accesible desde la web porque Apache sirve toda la carpeta del
    proyecto con `AllowOverride None` (anotado en E-10): habrá que corregirlo antes de usar datos reales.

## 2026-11-17 · E-02 · Capa de clases de dominio (mapeo objeto-relacional)
- Rama / commit: `feat/E-02-clases-dominio` (sale de `feat/E-14-documentacion`)
- Qué se ha hecho: nuevas clases en `server/dominio/`. `Modelo` es una clase abstracta que mapea filas de la base de datos
  a objetos y al revés (buscar, cargar con condición, guardar con INSERT o UPDATE, borrar y JSON). `Educando`, `Evento`,
  `Factura` y `Usuario` la heredan y reúnen las reglas que estaban repartidas por las API. Las API las usan y se eliminan
  las funciones repetidas (cinco copias de `responder()`, tres de «¿es su tutor?», tres del tamaño máximo).
- Archivos creados o modificados:
  - Nuevos: `server/dominio/Modelo.php`, `Educando.php`, `Evento.php`, `Factura.php`, `Usuario.php`; `server/api/comun.php`.
  - `server/api/superapi.php` (de 1512 a 1415 líneas), `facturas.php`, `archivo.php`, `documentos.php`, `galeria.php`,
    `server/servicios/salida.php`; `server/pruebas/pruebas.php` (4 pruebas de las clases); `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - **Mapeo hecho a mano, sin ORM** (Doctrine o Hibernate): el proyecto no usa dependencias externas y así se ve cómo
    funciona un ORM por dentro. Cada subclase declara su tabla y un mapa columna → propiedad (`COLUMNAS`); `Modelo` hace
    el resto. Es el patrón *Active Record* (el objeto sabe guardarse y borrarse).
  - Seguridad: consultas preparadas; los nombres de tabla y columna salen de constantes de la clase; `OCULTAS` impide
    que la contraseña llegue al JSON.
  - Las rutas genéricas de `superapi.php` (tablas y formularios automáticos) siguen trabajando con filas porque se adaptan
    a cualquier tabla; las clases se usan para las reglas de estas cuatro entidades. `Factura::listadoPara` devuelve filas
    porque incluye datos de otras tablas (nombres de usuarios).
  - Sin cambios de comportamiento: las 93 pruebas anteriores siguen superadas.
- Requisitos que cubre (RF/RNF): RF-02, RF-03, RF-05, RNF-05. Resultados de aprendizaje: Acceso a datos RA3 y RA6.
- Cómo probarlo (pasos): usar la aplicación como siempre (no debe cambiar nada). `php server/pruebas/pruebas.php <url> --confirmar`
  → 97 de 97.
- Impacto en la memoria (apartados que habría que revisar): arquitectura del servidor (nueva capa de dominio), acceso a datos
  (mapeo objeto-relacional y comparación con un ORM), mantenimiento (RNF-05).
- Pendiente o problemas: con la copia de la base del usuario anterior a cargar las plantillas, DOC-01 y DOC-14 fallan porque
  el catálogo apunta a `circular1.pdf`, que ya no está en el repositorio; no es un fallo del código (en su Apache funciona).

## 2026-11-17 · E-14 (cierre) · Fichas de la FEV y Configuración en cajas
- Rama / commit: `feat/E-14-documentacion` (commit propio después del de E-14)
- Qué se ha hecho:
  - Catálogo de documentos base con las fichas de la FEV que el usuario ha reunido: ficha de inscripción, fichas sanitarias
    (menor y mayor de edad), exclusión de responsabilidad, autorizaciones de ausencia, uso de imagen (menor y mayor),
    grupos de WhatsApp, viaje en vehículo privado y volver solo a casa. La circular de los eventos es la «Autorización de
    participación en actividades».
  - Configuración: cada apartado en su propia caja con el mismo estilo (datos del grupo, apariencia, usuarios, archivos,
    conservación, listas, cargos, documentos base, copia de seguridad y datos vencidos). El botón «Guardar configuración»
    queda fijo al pie y guarda las cajas del formulario general.
- Archivos creados o modificados: `server/data/semillas/documentos-base.sql`, `schema.sql`, `migraciones/2026-11-documentacion.sql`,
  `server/api/archivo.php`, `server/api/documentos.php`, `public/nucleo/configuracion.js`, `documentos.js`, `public/estilo.css`,
  `server/pruebas/pruebas.php`, `.gitignore`, `noteas.md`. Se elimina `storage/documentos/biblioteca/circular1.pdf` (era la hoja
  de inscripción de la FEV; la quitó el usuario) y se añade `biblioteca/.gitkeep`.
- Decisiones técnicas y motivo:
  - Decisión del usuario: todas las fichas activas; ya decidirá cuáles son obligatorias. Por ahora son obligatorias todas
    salvo las versiones «mayor de edad» (un menor no puede entregar las dos versiones).
  - Las plantillas no se versionan (`.gitignore`): son documentos de la FEV y cada grupo sube las suyas. Por eso el catálogo
    empieza sin archivos; mientras no se suba la circular de participación, su descarga responde 404 con un aviso.
  - Las pruebas DOC-01 y DOC-14 ya no modifican la circular real del grupo: comprueban 200 si tiene plantilla y 404 si no.
- Requisitos que cubre (RF/RNF): RF-04, RF-07, RNF-06.
- Cómo probarlo (pasos): Configuración → cada apartado en su caja y «Guardar configuración» al pie; «Documentos base y
  plantillas» con las 11 fichas. Como tutor, «Ver documentación» muestra todas. Pruebas: 93 de 93 con y sin plantilla de participación.
- Impacto en la memoria (apartados que habría que revisar): RF-04 (lista de fichas), interfaz de Configuración.
- Pendiente o problemas: decidir qué fichas son obligatorias; quizá algunas solo deban pedirse según la edad (menor o mayor).

## 2026-11-17 · E-14 · Documentación de inscripción
- Rama / commit: `feat/E-14-documentacion` (sale de `feat/E-05-facturas`)
- Qué se ha hecho: encargo nuevo propuesto por Claude Code y definido con el usuario. Las fichas básicas (ficha sanitaria,
  hoja de inscripción, exclusión de responsabilidad, autorización para ausentarse) se pueden descargar en blanco y entregar
  desde la ficha de cada educando; un monitor las revisa. El administrador sube y cambia las plantillas desde Configuración.
  La circular de participación de los eventos pasa a ser una entrada del mismo catálogo.
- Archivos creados o modificados:
  - Nuevos: `server/api/documentos.php`, `public/api/documentos.php`, `public/nucleo/documentos.js`,
    `server/data/semillas/documentos-base.sql`, `server/data/migraciones/2026-11-documentacion.sql`.
  - `server/api/archivo.php` (circular desde el catálogo), `superapi.php` (borrado de vencidos incluye estos documentos;
    indicadores del dashboard), `instalar.php` (carga la semilla de documentos), `tabla.js` (bloque en «Ver documentación»),
    `configuracion.js` (bloque de plantillas), `codigo.js`, `index.html`, `estilo.css`.
  - Datos: `schema.sql`, `modeloDeDatos.txt`, `semillas/roles-permisos.sql`, `migraciones/2026-11-roles.sql`
    (permisos `documentos.subir_propios` y `documentos.revisar`).
  - Se eliminan `storage/documentos/biblioteca/todas.pdf` y `todas si.pdf` (pruebas de una aplicación antigua, según el usuario);
    `.gitignore` deja fuera las plantillas que se suban.
  - `server/pruebas/pruebas.php` (14 pruebas nuevas), `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Decisiones del usuario: las fichas se entregan una sola vez (se pueden volver a subir para actualizar datos); un monitor
    las revisa (provisional, pendiente de consultarlo con el grupo); las plantillas las sube el administrador porque cada grupo
    usa las suyas.
  - Se guardan en la misma carpeta que las circulares (ronda / sección / educando) para que el borrado de datos vencidos
    (E-06) las elimine sin cambios. Una fila por educando y documento (`UNIQUE`): volver a subir sustituye el archivo.
  - `documentos.subir_propios` es un permiso «propio» del tutor y, como los otros dos, no lo tiene el administrador.
    El monitor puede entregar en nombre de una familia (por si la trae en papel).
  - Las plantillas en blanco no son datos personales: cualquier usuario con sesión las descarga. Los documentos entregados sí,
    y cada acceso se registra.
- Requisitos que cubre (RF/RNF): RF-04, RF-02, RNF-03.
- Cómo probarlo (pasos):
  1. Ejecutar `2026-11-documentacion.sql`.
  2. Como administrador: Configuración → «Documentos base y plantillas» → subir las plantillas de la FEV.
  3. Como tutor: Educandos → «Ver documentación» → descargar en blanco y subir. El dashboard muestra los pendientes.
  4. Como monitor: revisar o pedir corrección. `php server/pruebas/pruebas.php <url> --confirmar` → 93 de 93.
  Probado: 93 de 93 con base nueva y en una copia de la base del usuario con todas las migraciones; instalación desde cero
  con el catálogo de documentos cargado.
- Impacto en la memoria (apartados que habría que revisar): RF-04 (documentación), modelo de datos (`documentos_base`,
  `documentos_educando`), permisos (dos nuevos), interfaz (ficha del educando y Configuración). Es un encargo nuevo: el chat
  del documento debe decidir en qué apartados encaja.
- Pendiente o problemas:
  - La revisión por un monitor es provisional hasta que el usuario lo consulte con el grupo.
  - `circular1.pdf` es en realidad la hoja de inscripción de la FEV: hasta que se suba la circular de participación real
    desde Configuración, es la que se descarga en los eventos.
  - La interfaz nueva no se ha visto en un navegador desde aquí (MAN-33 a MAN-35).

## 2026-11-17 · Correcciones de interfaz (E-03 y E-05)
- Rama / commit: `feat/E-05-facturas` (commit propio después del de E-05)
- Qué se ha hecho: arreglos pedidos por el usuario al probar en el navegador.
  - Las miniaturas de la galería y de las facturas se quedaban en «Cargando…». Dos fallos: se encolaban antes de que
    la tarjeta estuviera en la página (la cola las descartaba) y el Web Worker recibía una ruta relativa que resolvía
    desde `nucleo/` (404). Ahora se procesan cuando la vista ya está montada y con la dirección completa.
  - Migas de la galería en fila y con el aspecto de la barra de filtros de las tablas (fondo del color del grupo,
    texto blanco). Usaban `<nav>` y heredaban los estilos del menú lateral (en columna y poco legibles).
  - Botón «Descargar» (galería, facturas, copia de seguridad) con aspecto de botón, en azul (`.boton-descargar`).
  - Campos de sí o no del formulario genérico (por ejemplo «circular» en eventos) con dos botones de radio en lugar
    de un desplegable.
- Archivos creados o modificados: `public/nucleo/utilidades.js`, `galeria.js`, `facturas.js`, `configuracion.js`,
  `formulario.js`, `public/estilo.css`.
- Decisiones técnicas y motivo: la corrección de la cola está en `utilidades.js`, que comparten galería y facturas.
- Requisitos que cubre (RF/RNF): RF-03, RF-04, RF-05, RNF-06.
- Cómo probarlo (pasos): Galería → abrir un evento: las miniaturas aparecen. Facturas: las tarjetas muestran la imagen.
  Crear o editar un evento: «Circular» con Sí / No.
- Impacto en la memoria (apartados que habría que revisar): interfaz (galería, facturas, formularios).
- Pendiente o problemas: ninguno conocido; comprobado por el usuario en el navegador antes de estas correcciones.

## 2026-11-17 · E-05 · Facturas en tablero
- Rama / commit: `feat/E-05-facturas` (sale de `feat/E-13-roles-permisos`)
- Qué se ha hecho: nueva vista «Facturas» con tres columnas (Pendientes, Revisadas, Pagadas), tarjetas con miniatura,
  detalle con la imagen grande, formulario para subir y editar, y cambio de estado con botones o arrastrando. Nueva API
  `api/facturas.php` con todas las reglas en el servidor. Estados nuevos y registro de quién cambia el estado.
- Archivos creados o modificados:
  - Nuevos: `server/api/facturas.php`, `public/api/facturas.php`, `public/nucleo/facturas.js`,
    `server/data/migraciones/2026-11-facturas-tablero.sql`, `server/data/migraciones/2026-11-claves-foraneas.sql`,
    `server/pruebas/fotos-ejemplo.php`.
  - `server/api/superapi.php`: la tabla de facturas pasa a solo lectura; se quitan `guardarImagenFactura` y las reglas
    de facturas de las rutas genéricas; el borrado de datos vencidos borra asistencias y vínculos explícitamente.
  - `public/nucleo/utilidades.js`: la cola de miniaturas de la galería se mueve aquí para reutilizarla
    (`encolarMiniatura`); `galeria.js` la usa. `formulario.js` y `tabla.js`: se quita el código de facturas que ya no se usa.
  - `codigo.js`, `index.html`, `estilo.css` (sección «FACTURAS»); `schema.sql`, `demo.sql`, `modeloDeDatos.txt`;
    `server/pruebas/pruebas.php`; `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Confirmado por el usuario: imagen obligatoria; una factura pagada no se edita ni se borra (409), ni siquiera el
    administrador; tesorería puede devolverla a revisada.
  - Monitor: edita o borra sus facturas solo en pendiente. `facturas.gestionar_todas` (administrador) edita las de
    cualquiera salvo pagadas y puede elegir el responsable.
  - API propia en lugar de las rutas genéricas: la imagen viaja en el mismo formulario y las reglas por estado no
    encajaban en la tabla genérica. Las rutas genéricas responden 400 para escribir facturas.
  - Migración de estados en tres pasos (ampliar ENUM, convertir, reducir) para que MySQL no rechace los valores.
    **En la base del usuario había 26 facturas `rechazada`** (datos de `demo.sql`), que pasan a `pendiente`.
  - `demo.sql`: las facturas se reparten entre monitores (antes había facturas de tutores) y usan categorías del catálogo.
  - **Fallo encontrado al probar con una copia de la base del usuario**: creada con el instalador antiguo, no tiene
    claves foráneas en las tablas originales, así que borrar no actúa en cascada. Se corrige de dos formas: el borrado de
    datos vencidos borra explícitamente lo dependiente, y `2026-11-claves-foraneas.sql` limpia huérfanos y crea las claves
    que falten (no cambia nada en una base creada con `schema.sql`).
- Requisitos que cubre (RF/RNF): RF-05, RF-01, RNF-03, RNF-06.
- Cómo probarlo (pasos):
  1. Ejecutar `2026-11-facturas-tablero.sql` y `2026-11-claves-foraneas.sql`; opcionalmente `php server/pruebas/fotos-ejemplo.php --confirmar`.
  2. Como monitor: Facturas → «+ Nueva factura» (sin imagen no deja guardar). Solo aparecen sus facturas.
  3. Como monitor con tesorería o administrador: mover facturas entre columnas; abrir una pagada: no se puede editar.
  4. `php server/pruebas/pruebas.php <url> --confirmar` → 79 de 79.
  Probado: 79 de 79 con `schema.sql` nuevo y en una copia de la base del usuario con todas las migraciones aplicadas.
- Impacto en la memoria (apartados que habría que revisar): 2.5, 2.6 (RF-05), 3.1, 3.4, 3.9 (indicados en el encargo);
  modelo de datos (estados de `facturas`, `estado_cambiado_por`, `estado_cambiado_en`); integridad referencial en bases antiguas.
- Pendiente o problemas:
  - El tablero no se ha visto en un navegador desde aquí (pruebas manuales MAN-29 a MAN-32).
  - Las fechas de la factura se guardan como fecha (la hora queda a 00:00).

## 2026-11-17 · E-13 · Roles y permisos (RBAC)
- Rama / commit: `feat/E-13-roles-permisos` (sale de `main` en `ae37f8f` más el commit de los encargos nuevos)
- Qué se ha hecho: los permisos pasan de estar escritos por rol en cada ruta a una tabla de permisos.
  Cada usuario tiene un cargo básico (administrador, monitor o tutor) y puede sumar cargos adicionales (tesorería
  y los que se creen). Todas las comprobaciones usan `tienePermiso()`. En Configuración hay una tabla para editar
  los permisos de cada cargo y crear cargos nuevos. El formulario de usuario permite elegir los cargos.
- Archivos creados o modificados:
  - Nuevos: `server/auth/permisos.php`, `server/data/semillas/roles-permisos.sql`,
    `server/data/migraciones/2026-11-roles.sql` y `2026-11-roles-retirar-columna.sql`.
  - Servidor: `superapi.php` (mapa `PERMISOS_TABLAS`, dashboard por permisos, ruta `roles`, cargos de usuarios,
    facturas propias, reglas contra el bloqueo), `login.php`, `archivo.php`, `galeria.php`, `salida.php`,
    `instalar.php`, `sesion.php` (se elimina `exigirRol`).
  - Datos: `schema.sql` (tablas nuevas, sin `usuarios.rol`), `demo.sql` (cargos en `usuarios_roles`; el usuario 2 es
    monitor con tesorería), `modeloDeDatos.txt`, `config.php` (sin `nombre_rol_*`).
  - Cliente: `utilidades.js` (`tienePermiso`, `nombreCargos`), `codigo.js`, `configuracion.js` (cargos y permisos),
    `formulario.js` (cargos del usuario y filtros de responsables), `tabla.js`, `calendario.js`, `dashboard.js`, `estilo.css`.
  - Pruebas y documentación: `server/pruebas/pruebas.php` (20 pruebas nuevas), `docs/PLAN-PRUEBAS.md`, `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Decisiones del usuario: cargos básicos excluyentes y cargos adicionales combinables con cualquiera (también con tutor)
    sin repetir permisos; el monitor gestiona educandos (alta, edición y baja) pero no asistencias, y solo el administrador
    borra educandos; el monitor ve solo sus facturas y tesorería las ve todas y cambia estados.
  - Permisos recargados de la base de datos en cada petición (una consulta) y guardados en la sesión: los cambios y las
    bajas de usuarios tienen efecto inmediato. Antes, un usuario borrado conservaba su sesión.
  - **Precisión sobre el encargo**: el administrador tiene todos los permisos **salvo** `educandos.ver_propios` y
    `asistencia.responder_propios`, que describen la relación de un tutor con «sus» educandos; con ellos el administrador
    vería el panel y el calendario de tutor.
  - Permisos añadidos a la lista del encargo, necesarios para conservar el comportamiento: `usuarios.ver`,
    `educandos.ver_todos`, `educandos.borrar`, `asistencia.gestionar`, `facturas.gestionar_todas` y `registro.ver`.
  - Contra el bloqueo: los permisos del administrador no se pueden editar, los cargos básicos no se desactivan y cualquier
    cambio de usuarios, cargos o conservación que dejaría a nadie con `roles.gestionar` se deshace (transacción).
  - Migración en dos pasos: el código funciona con y sin la columna `usuarios.rol` (mientras existe, se mantiene igual al
    cargo básico), así que se puede comprobar todo antes de borrarla.
  - Parte de E-05 adelantada en el servidor (facturas propias y quién cambia estados), por decisión del usuario.
  - Dashboard: el administrador ve ahora también el desglose del sábado (tiene `asistencia.ver_todas`); el monitor con
    tesorería ve el gasto total.
- Requisitos que cubre (RF/RNF): RF-01, RF-02, RF-05, RNF-03, RNF-05.
- Cómo probarlo (pasos):
  1. En la base existente: `2026-11-roles.sql`. Entrar con cada tipo de usuario: todo debe funcionar como antes, salvo
     que el monitor ya solo ve sus facturas y no tiene botón Borrar en educandos.
  2. `php server/pruebas/pruebas.php <url> --confirmar` → 69 de 69. Después, `2026-11-roles-retirar-columna.sql` y repetir.
  3. Configuración → «Cargos y permisos»: crear un cargo, darle permisos y asignárselo a un usuario.
  4. Pruebas manuales MAN-24 a MAN-28 de `docs/PLAN-PRUEBAS.md`.
  Probado: 69 de 69 en las tres bases (esquema anterior más migración 1, tras la migración 2, y `schema.sql` nuevo); el
  dashboard de cada tipo de usuario de `demo.sql`; instalación desde cero con el instalador y primer administrador.
- Impacto en la memoria (apartados que habría que revisar): 2.5, 2.6 (RF-01), 3.1, 3.4, 3.9 (indicados en el encargo);
  modelo de datos (cuatro tablas nuevas, sin `usuarios.rol`); descripción de roles; RF-05 (facturas propias).
- Pendiente o problemas:
  - La interfaz nueva (tabla de cargos, control de cargos del usuario) no se ha visto en un navegador desde aquí.
  - Un cargo adicional desactivado no aparece en el formulario de usuario: si se guarda el usuario, ese cargo se le quita.
  - La prueba del bloqueo por quedarse sin administradores es manual (MAN-26): con `demo.sql` hay diez administradores.

## 2026-11-17 · E-10 · Reversión: contraseña de desarrollo en el código
- Rama / commit: `feat/E-06-conservacion` (commit propio después del de E-06)
- Qué se ha hecho: `database.php` vuelve a usar la contraseña de desarrollo escrita en el código cuando Apache no define
  `INGERIAR_DB_PASSWORD`. Si la variable existe, tiene prioridad.
- Archivos creados o modificados: `server/data/database.php`, `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo: decisión del usuario para seguir entrando en su instalación local sin configurar
  Apache por ahora. Contradice la regla de `CLAUDE.md` de no subir credenciales; se avisó antes de hacerlo. La contraseña
  ya estaba en el historial público, así que no se expone nada nuevo.
- Requisitos que cubre (RF/RNF): ninguno; deja RNF-03 como estaba antes de E-10.
- Cómo probarlo (pasos): sin `SetEnv INGERIAR_DB_PASSWORD`, el login vuelve a funcionar.
- Impacto en la memoria (apartados que habría que revisar): si la memoria ya describía E-10, indicar que está pendiente.
- Pendiente o problemas: retomar E-10 (variable de entorno y contraseña nueva). Además, en la instalación local Apache
  sirve todo `/var/www/html` con `AllowOverride None`, así que `server/` y `storage/` de la copia son accesibles desde
  el navegador (comprobado). Hay que publicar solo `public/` antes de usar datos reales.

## 2026-11-17 · E-06 · Bajas, conservación y registro de accesos
- Rama / commit: `feat/E-06-conservacion` (sale de `feat/E-07-pruebas`)
- Qué se ha hecho: los educandos tienen `fecha_baja`; al darlos de baja salen de las vistas activas pero se conservan.
  Pasado el plazo de conservación (configurable, 5 años), el administrador los elimina definitivamente desde
  Configuración → «Datos vencidos», junto con sus archivos y, si lo marca, los tutores que se quedan sin educandos.
  Los accesos a documentación sensible quedan en `registro_accesos`, que no se puede modificar.
- Archivos creados o modificados:
  - Nuevos: `server/auth/registro.php`, `server/data/migraciones/2026-11-bajas-accesos.sql`.
  - `server/api/superapi.php`: filtro de bajas (dashboard, cumpleaños, asistencias, tabla del tutor, `tutorTieneEducando`),
    ruta `conservacion`, registro no modificable, plazo en la configuración.
  - `server/api/archivo.php`: tutor solo con educandos activos; registro de ver, previsualizar y subir entregas;
    función `responder()` (sin ella, una petición sin sesión acababa en error fatal en lugar de 401).
  - `server/servicios/salida.php`: registra la descarga de la copia. `server/api/galeria.php`: bajas según la fecha del evento.
  - `public/nucleo/configuracion.js` (plazo y bloque «Datos vencidos»), `public/nucleo/tabla.js` y `public/estilo.css` (filas de baja).
  - `server/data/schema.sql`, `modeloDeDatos.txt`, `config.php`; `server/pruebas/pruebas.php` (12 pruebas nuevas);
    `noteas.md`, `docs/PLAN-PRUEBAS.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - **Cambio de requisito acordado con el usuario**: el encargo decía «se eliminan los archivos»; ahora se elimina
    también el registro del educando al vencer el plazo (principio de limitación del plazo de conservación del RGPD),
    y se conserva mientras tanto (historial, posibles reclamaciones). El texto de E-06 en `ENCARGOS.md` está actualizado.
  - Borrado en dos pasos: lista previa y confirmación. El servidor recalcula lo vencido y descarta cualquier id que no lo esté.
    La base de datos se borra en una transacción y los archivos después del `commit`.
  - Tutores sin educandos: no se borran solos; el administrador los marca (decisión propuesta y aceptada).
  - El registro guarda identificadores, no nombres, para no conservar datos del educando tras borrarlo.
    No registra la galería (cada miniatura sería un acceso). Si falta la tabla, el acceso no se bloquea (se anota en el log de PHP).
- Requisitos que cubre (RF/RNF): RF-02, RF-04, RNF-03.
- Cómo probarlo (pasos):
  1. Ejecutar `server/data/migraciones/2026-11-bajas-accesos.sql` (o recargar `schema.sql`).
  2. Poner `fecha_baja` de hoy a un educando de un tutor: el tutor deja de verlo; el administrador lo ve en cursiva al final.
  3. Ponerle `fecha_baja` de hace 6 años: aparece en Configuración → «Datos vencidos»; al eliminar desaparecen él y sus entregas.
  4. Ver una entrega y abrir la tabla `registro_accesos`: aparece la fila; intentar borrarla → error.
  5. `php server/pruebas/pruebas.php <url> --confirmar`: 49 de 49 superadas (MySQL 8.4 y servidor integrado de PHP).
- Impacto en la memoria (apartados que habría que revisar): requisitos (texto de RF-02/RF-04 sobre conservación),
  modelo de datos (`fecha_baja`, `registro_accesos`), seguridad y protección de datos (RNF-03), plan de pruebas (3.9, 5.x).
- Pendiente o problemas:
  - El registro de accesos crece sin límite; podría necesitar su propio plazo de conservación.
  - No hay ningún aviso automático de que hay datos vencidos: hay que entrar en Configuración.
  - La interfaz nueva (bloque «Datos vencidos», filas de baja) no se ha visto en un navegador desde aquí.

## 2026-11-16 · E-07 · Plan de pruebas
- Rama / commit: `feat/E-07-pruebas` (sale de `feat/E-03-galeria`)
- Qué se ha hecho: `docs/PLAN-PRUEBAS.md` con 37 pruebas automáticas (autenticación, contraseñas, permisos por rol,
  copia de seguridad, instalador y galería), cada una con su requisito, resultado y fecha, y 20 pruebas manuales de
  la interfaz para marcar a mano. El script `server/pruebas/pruebas.php` repite las automáticas por HTTP.
- Archivos creados o modificados: nuevos `docs/PLAN-PRUEBAS.md` y `server/pruebas/pruebas.php`; `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Script PHP de línea de comandos en lugar de una página web: no queda expuesto en el servidor
    (está en `server/`, fuera del `DocumentRoot`, y además rechaza ejecutarse fuera de la terminal).
  - Prueba la aplicación de verdad por HTTP con cURL (una sesión por rol), no las funciones sueltas, para comprobar
    que los permisos se aplican en el servidor tal como los recibe un navegador.
  - Crea sus propios usuarios, educando y eventos y los borra al terminar (también si falla), así no depende de
    `demo.sql` ni deja datos. Exige `--confirmar` porque escribe en la base de datos.
  - El PNG de prueba se genera con `gzcompress` y `crc32`, sin la extensión gd.
- Requisitos que cubre (RF/RNF): RF-01 a RF-05 y RF-07 en las pruebas; RNF-03, RNF-04 y RNF-05.
- Cómo probarlo (pasos): ver «Cómo ejecutar las pruebas automáticas» en `docs/PLAN-PRUEBAS.md`.
  Resultado de hoy (MySQL 8.4 y servidor integrado de PHP): 37 de 37 superadas, sin datos residuales.
- Impacto en la memoria (apartados que habría que revisar): 3.9, 5.1, 5.2, 5.7 (indicados en el encargo).
- Pendiente o problemas:
  - Las pruebas manuales están en «Pendiente»: las tiene que hacer el usuario en el navegador.
  - No cubre aún E-02, E-04, E-05 ni E-06; habrá que añadir sus pruebas al terminarlos.
  - Las pruebas se han ejecutado con el servidor integrado de PHP, no con Apache: MAN-19 comprueba en Apache que `storage/` y `server/` no son accesibles.

## 2026-11-16 · E-03 · Galería de fotografías
- Rama / commit: `feat/E-03-galeria` (sale de `feat/E-09-instalador`)
- Qué se ha hecho: nueva vista «Galería» para todos los roles. Las fotos se asocian a un evento y se navegan
  por carpetas ronda → tipo de evento → evento → fotos, con miniaturas generadas por el Web Worker existente
  y un visor. Administrador y scouter suben (varias a la vez) y borran; el tutor solo ve las fotos de los
  eventos que convocan a las secciones de sus educandos. Las fotos solo se sirven a través de PHP.
- Archivos creados o modificados:
  - Nuevos: `server/api/galeria.php`, `public/api/galeria.php`, `public/nucleo/galeria.js`,
    `server/data/migraciones/2026-11-galeria.sql`, `.gitignore`.
  - `server/data/schema.sql` y `server/data/modeloDeDatos.txt`: tabla `galeria_fotos`.
  - `server/api/superapi.php`: `galeria_fotos` no aparece como entidad; al borrar un evento se borran sus archivos.
  - `public/codigo.js`, `public/index.html`: enlace «Galería». `public/estilo.css`: sección «GALERÍA».
  - `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Decisión del usuario: agrupar por ronda y tipo de evento. Las carpetas no se guardan; se calculan con la fecha
    (`rondaActual`, de septiembre a agosto) y el tipo del evento. Así los tipos nuevos crean su carpeta solos y
    las fotos se recolocan si se corrige un evento. Los tipos antiguos fuera del catálogo tienen su propia carpeta.
  - Archivos en `storage/galeria/` con nombre aleatorio y sin subcarpetas: el nombre original solo se guarda en la base de datos.
  - Visibilidad del tutor: sección de cada educando calculada con su edad en la fecha del evento
    (`seccionDeEducandoConCatalogo`), para que las fotos de rondas pasadas sigan correspondiendo a la sección de entonces.
    Un tutor sin educandos con sección no ve fotos. La misma regla se aplica al listar y al servir cada foto.
  - Tamaño máximo tomado de `tamano_maximo_archivos_mb` de la configuración; formatos JPEG, PNG y WebP comprobados
    con `finfo`; máximo 20 fotos por subida; si una no es válida, no se guarda ninguna.
  - Miniaturas con `documento-preview-worker.js` sin modificarlo, con una cola de 4 trabajadores simultáneos.
  - `.gitignore` nuevo: excluye fotos, facturas, entregas y logo subidos, para que nunca lleguen al repositorio público (CLAUDE.md).
- Requisitos que cubre (RF/RNF): RF-04, RNF-03 (y RNF-06 en el visor accesible con teclado).
- Cómo probarlo (pasos):
  1. Ejecutar `server/data/migraciones/2026-11-galeria.sql` (o recargar `schema.sql`).
  2. Como scouter: Galería → «Subir fotos» → elegir un evento y varias imágenes. Aparecen en «Ronda … / <tipo> / <evento>».
  3. Intentar subir un archivo de texto renombrado a `.jpg` → «no es una imagen JPEG, PNG o WebP».
  4. Como tutor: solo aparecen eventos que convocan a las secciones de sus educandos; no hay botón de subir.
     Con la sesión del tutor, abrir `api/galeria.php?accion=ver&id=<foto de otro evento>` → 403.
  5. Abrir una foto, pasar con las flechas, descargarla y (como scouter) borrarla.
  6. Pedir `/storage/galeria/<archivo>` desde el navegador → Apache lo deniega.
  Probado contra MySQL 8.4 con el servidor de PHP: subida (tutor 403, imagen falsa 415, evento inexistente 400,
  sin fotos 400, válidas 200), listado por rol, `ver` (sin sesión 401, tutor visible 200, tutor no visible 403,
  descarga como adjunto), borrado (tutor 403, scouter 200 y archivo eliminado) y borrado de evento con sus archivos.
- Impacto en la memoria (apartados que habría que revisar): 3.1, 3.4 (indicados en el encargo); diseño de la base de datos
  (tabla `galeria_fotos`); interfaz (nueva vista); instalación (migración, permisos de `storage/galeria/`, límites de subida de `php.ini`).
- Pendiente o problemas:
  - La interfaz (`galeria.js` y los estilos) no se ha probado en un navegador desde aquí: solo se ha comprobado la sintaxis.
    Hay que revisarla a mano, en especial el visor y el modo oscuro.
  - Con el servidor de PHP de pruebas, una ruta inexistente devuelve `index.html`; la protección de `storage/` depende
    de Apache (fuera del `DocumentRoot` y `Require all denied`).
  - Sin miniaturas en el servidor: cada miniatura descarga la foto completa. Con muchas fotos grandes podría ser lento (RNF-07).

## 2026-11-16 · E-09 · Proteger el instalador
- Rama / commit: `feat/E-09-instalador` (sale de `feat/E-08-salida`)
- Qué se ha hecho: el instalador solo funciona sin sesión en una instalación nueva (no existe la base de datos,
  no existe la tabla `usuarios` o está vacía). Si la aplicación ya está en uso, responde 403 sin tocar la base de
  datos, salvo a un administrador con la sesión iniciada. Al probarlo contra MySQL aparecieron dos fallos previos
  que impedían instalar `modeloDeDatos.txt`, y se han corregido.
- Archivos creados o modificados: `server/api/instalar.php`, `public/instalador.html`, `server/data/modeloDeDatos.txt`,
  `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Se usa «hay usuarios» como señal de instalación en uso: no necesita archivos de marca y coincide con la regla
    del administrador inicial de E-01. La comprobación se hace antes de leer el modelo.
  - La página `instalador.html` sigue visible (es HTML estático), pero no sirve de nada sin permiso: el control está en el servidor.
  - Fallo previo 1: el instalador añadía siempre `id … PRIMARY KEY`, lo que chocaba con los catálogos (`codigo` es la
    clave) y con `eventos_secciones` (clave compuesta). Ahora solo añade `id` si el modelo no declara clave primaria.
  - Fallo previo 2: en `modeloDeDatos.txt`, `DEFAULT 'pendiente'` estaba en una línea aparte y se leía como nombre de tabla.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-05.
- Cómo probarlo (pasos):
  1. Base de datos vacía: instalar con `modeloDeDatos.txt` → «Base de datos MySQL creada correctamente» (10 tablas).
  2. Repetir rellenando el administrador con `abcdefgh` → error de contraseña; con `scouts2026` → «Se ha creado el administrador».
  3. Sin sesión, volver a enviar el instalador → 403 «La aplicación ya está instalada…».
  4. Iniciar sesión como administrador y enviarlo → funciona y dice «Ya existen usuarios: no se ha creado el administrador».
  Probado así contra un MySQL 8.4 de pruebas con el servidor de PHP: los cuatro pasos dan el resultado esperado.
- Impacto en la memoria (apartados que habría que revisar): instalación y despliegue, seguridad (RNF-03).
- Pendiente o problemas (detectados, sin tocar):
  - El instalador no crea las claves foráneas: MySQL ignora `REFERENCES` escrito dentro de una columna. Con `schema.sql` sí se crean.
  - El instalador no inserta los valores iniciales de `tipos_evento`, `secciones` y `categorias_factura`; tras instalar
    con él, los catálogos quedan vacíos hasta rellenarlos desde la configuración. `modeloDeDatos.txt` también
    define `facturas.categoria` como `ENUM`, mientras que `schema.sql` usa `VARCHAR` con catálogo.

## 2026-11-16 · E-08 · Proteger la exportación completa
- Rama / commit: `feat/E-08-salida` (sale de `feat/E-10-credenciales`)
- Qué se ha hecho: `servicios/salida.php` pasa a ser una copia de seguridad en JSON solo para administradores.
  Antes cualquiera sin sesión podía descargar toda la base de datos. Se excluyen los hashes de contraseña y se
  añade un enlace de descarga en la pantalla de configuración. Se eliminó `servicios/entrada.php` (vacío y sin uso).
- Archivos creados o modificados: `server/servicios/salida.php`, `public/nucleo/configuracion.js`;
  eliminados `server/servicios/entrada.php` y `public/servicios/entrada.php`; `noteas.md`, `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Se mantiene el servicio en lugar de borrarlo porque sirve como copia de seguridad (RNF-04).
  - La sesión y el rol se comprueban antes de abrir la conexión con MySQL.
  - `Content-Disposition: attachment` con fecha en el nombre y `Cache-Control: no-store` para que el navegador
    descargue el archivo y no lo guarde en caché.
  - `entrada.php` se elimina: no tenía código y nada lo usaba. Una futura importación sería un encargo propio.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-04, RF-07.
- Cómo probarlo (pasos):
  1. Sin sesión, abrir `servicios/salida.php`: `{"error":"No autenticado"}` (401).
  2. Con un scouter o tutor: `No tienes permisos para esta operación` (403).
  3. Como administrador: Configuración → «Descargar copia (JSON)». Se descarga `ingeriar-copia-<fecha>.json` y en `usuarios` no aparece `contraseña`.
  4. `servicios/entrada.php` devuelve 404.
- Impacto en la memoria (apartados que habría que revisar): seguridad (RNF-03), copias de seguridad (RNF-04), configuración (RF-07).
- Pendiente o problemas: la copia no incluye los archivos de `storage/` (documentos, facturas, galería); habría que copiarlos aparte.
  Probado desde la terminal con sesiones simuladas: sin sesión 401, tutor y scouter 403, administrador pasa la comprobación.

## 2026-11-16 · E-10 · Credenciales fuera del repositorio
- Rama / commit: `feat/E-10-credenciales`
- Qué se ha hecho: `database.php` ya no tiene una contraseña de MySQL por defecto; solo la lee de
  `INGERIAR_DB_PASSWORD`. Si falta, se lanza el error de configuración que ya existía. Se ha revisado el
  repositorio en busca de otras claves o datos reales.
- Archivos creados o modificados: `server/data/database.php`, `noteas.md` (instalación y diario), `docs/ENCARGOS.md`.
- Decisiones técnicas y motivo:
  - Se mantienen los valores por defecto que no son secretos (host, puerto, nombre de base y usuario `ingeriar_app`).
  - La contraseña antigua sigue en el historial de git: no se reescribe el historial (afectaría a todos los clones);
    se documenta que cualquier servidor que la use debe cambiarla.
  - Revisión: no hay más credenciales. Los PDF de `storage/documentos/biblioteca/` son el impreso de inscripción
    en blanco (campos del formulario vacíos); `circular1.pdf` y `todas si.pdf` son idénticos. Los datos de `demo.sql` son ficticios.
- Requisitos que cubre (RF/RNF): RNF-03, RNF-05.
- Cómo probarlo (pasos):
  1. Con `SetEnv INGERIAR_DB_PASSWORD …` en el VirtualHost, la aplicación funciona igual que antes.
  2. Comentar esa línea y reiniciar Apache: el login muestra «No se pudo conectar con la base de datos…» y no se conecta con ninguna clave del código.
- Impacto en la memoria (apartados que habría que revisar): instalación y configuración del servidor, seguridad (RNF-03).
- Pendiente o problemas: si la instalación local dependía del valor por defecto, hay que añadir `SetEnv INGERIAR_DB_PASSWORD`
  al VirtualHost antes de fusionar, o la aplicación dejará de conectar.

## 2026-11-16 · E-01 · Contraseñas con password_hash
- Rama / commit: `feat/E-01-contrasenas`
- Qué se ha hecho: las contraseñas se guardan con `password_hash` y se comprueban con `password_verify`.
  Los usuarios con sha256 antiguo entran y su contraseña se reescribe en ese momento. Se exigen reglas
  mínimas (8 caracteres y al menos un número o carácter especial). El hash ya no se envía nunca al cliente.
  El instalador puede crear el primer administrador si no hay usuarios.
- Archivos creados o modificados:
  - Nuevo: `server/auth/contrasenas.php` (validar, cifrar, verificar y detectar hashes antiguos).
  - `server/api/login.php`: `password_verify`, migración sha256 → `password_hash`, tiempo constante si el email no existe.
  - `server/api/superapi.php`: alta y edición de `usuarios` cifran y validan la contraseña (vacía al editar = no cambiar);
    `tabla` no devuelve la columna `contraseña`; `columnas` la marca como `tipo_formulario: PASSWORD`.
  - `public/nucleo/formulario.js`: campo `type="password"` vacío, obligatorio solo al crear; los errores
    del servidor al guardar se muestran con `alert`.
  - `public/instalador.html` y `server/api/instalar.php`: datos opcionales del primer administrador.
  - `server/data/demo.sql`: 30 hashes bcrypt precalculados; contraseñas de prueba `ingeriar-<n>`.
  - `server/data/schema.sql`, `server/data/modeloDeDatos.txt`: comentario sobre el contenido de la columna.
  - `noteas.md`: apartado «Contraseñas» en el flujo de inicio, pasos de instalación y diario.
- Decisiones técnicas y motivo:
  - `PASSWORD_DEFAULT` (bcrypt hoy) con `password_needs_rehash`, para que un cambio futuro de algoritmo
    se aplique solo al iniciar sesión. La columna sigue en `VARCHAR(255)`, como recomienda PHP.
  - Un sha256 antiguo se reconoce por su forma (64 caracteres hexadecimales) y se compara con `hash_equals`.
  - Antes, el alta de usuarios guardaba la contraseña en claro y la ruta `tabla` enviaba el hash al
    administrador y al scouter (selector de responsable de facturas). Se corrige porque el criterio de
    aceptación exige que no quede ninguna contraseña en claro ni en sha256.
  - El administrador inicial solo se crea con la tabla `usuarios` vacía, porque el instalador no pide sesión.
  - Las contraseñas de prueba pasan de `demo-<n>` a `ingeriar-<n>` porque `demo-<n>` no cumple la longitud mínima.
  - Las longitudes se cuentan con `preg_match_all` para no depender de la extensión `mbstring`.
- Requisitos que cubre (RF/RNF): RNF-03 (y RF-01 en el alta de usuarios).
- Cómo probarlo (pasos):
  1. Recargar `schema.sql` y `demo.sql`. Entrar con `usuario1@ingeriar.test` / `ingeriar-1`: correcto. Con otra contraseña: «Email o contraseña incorrectos».
  2. Simular un usuario antiguo: ``UPDATE usuarios SET `contraseña` = SHA2('demo-2', 256) WHERE id = 2;``
     Entrar con `usuario2@ingeriar.test` / `demo-2`: entra. ``SELECT `contraseña` FROM usuarios WHERE id = 2;`` empieza ahora por `$2y$`.
  3. Como administrador, crear un usuario con `abcdefgh` (rechazado), con `abc1` (rechazado) y con `scouts2026` (aceptado). Comprobar en MySQL que se guarda `$2y$…`.
  4. Editar ese usuario dejando la contraseña vacía: la contraseña no cambia.
  5. Con la sesión iniciada, abrir `api/superapi.php?ruta=tabla&tabla=usuarios`: no aparece `contraseña`.
  6. Instalador: con usuarios existentes, rellenar el administrador → «Ya existen usuarios». En una base vacía → se crea y puede entrar.
  7. Comprobación general: ``SELECT COUNT(*) FROM usuarios WHERE `contraseña` NOT LIKE '$2y$%';`` debe ser 0 cuando todos hayan entrado al menos una vez.
- Impacto en la memoria (apartados que habría que revisar): 2.6, 3.1, 4.4, 5.2. Además, en los datos de prueba, las contraseñas son ahora `ingeriar-<n>`.
  El código de migración sha256 es temporal; `noteas.md` (apartado «Contraseñas») explica cuándo se puede retirar.
- Pendiente o problemas:
  - Los usuarios dados de alta con la versión anterior tienen la contraseña guardada en claro y no podrán entrar
    (no es ni sha256 ni `password_hash`). Un administrador debe asignarles una contraseña nueva desde la edición de usuarios.
  - Problemas de seguridad detectados fuera de este encargo (añadidos a `ENCARGOS.md` como E-08, E-09 y E-10, sin tocar el código):
    `servicios/salida.php` devuelve toda la base de datos sin pedir sesión; `api/instalar.php` no pide sesión;
    `database.php` contiene una contraseña de MySQL por defecto en el repositorio público.
  - No se ha probado contra MySQL desde este equipo: se ha comprobado la sintaxis de PHP y JS y la lógica de contraseñas con un script de 16 casos.
