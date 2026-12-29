# Quién puede ver, crear, editar, borrar, entregar y revisar cada cosa (E-32)

Tabla sacada del código el 2026-12-17 (rama `feat/E-32-revision-permisos`, sobre `main` en `618d29a`), no de la
documentación, y actualizada con los cambios del paso 3 (marcados «E-32»). Recoge lo que comprueba el **servidor**;
la interfaz solo oculta botones y no cuenta.

- Cargos: **A** administrador · **M** monitor (`scouter`) · **T** tutor · **Ts** comisión Tesorería (E-29: cualquiera
  de sus cinco cargos adicionales, «Dinero en el banco», «Cuotas», «Dinero en efectivo», «Subvenciones» y
  «Merchandising»; se suma al básico; antes era el cargo `tesoreria`, que ya no existe). E-42: **comité** (`comite`) es un cargo básico con los mismos permisos que el tutor (desde E-54, más `informes.exportar`): donde pone T vale
  también para comité. A diferencia del tutor, comité puede sumar cargos adicionales. «Sesión» = cualquier usuario con la sesión iniciada.
- Los permisos de cada cargo salen de `server/data/semillas/roles-permisos.sql` (y `schema.sql`). Se pueden cambiar
  desde Configuración → «Cargos y permisos», salvo los del administrador.
- E-29: los permisos de un usuario son los de sus cargos activos más los de las comisiones activas de esos cargos
  (`comisiones_permisos`). Hoy solo da permisos la comisión Tesorería; Secretaría, Animación pedagógica e Intendencia,
  ninguno. Ningún cargo de comisión tiene permisos
  propios, salvo Actas (E-62: `reuniones.revisar_actas`).
- «Reglas» son las condiciones que no son permisos: «solo sus educandos», plazos, estados…
- Puntos de entrada: `superapi.php?ruta=` (abreviado `super`), `documentos.php`, `archivo.php`, `facturas.php`,
  `galeria.php`, `album.php` (E-41), `inventario.php`, `reuniones.php` (E-62), `copias.php`, `servicios/salida.php` e `instalar.php`.
- E-41: **V** = visita del álbum de fotos, sin cuenta, que entró con la contraseña del álbum.

## 0. Permisos por cargo (hoy)

| Permiso | A | M | T | Ts (comisión) |
|---|:-:|:-:|:-:|:-:|
| `usuarios.ver` | ✓ | ✓ | | |
| `usuarios.gestionar` | ✓ | | | |
| `educandos.ver_propios` | | | ✓ | |
| `educandos.ver_todos` | ✓ | ✓ | | |
| `educandos.gestionar` | ✓ | ✓ | | |
| `eventos.ver` | ✓ | ✓ | ✓ | |
| `eventos.gestionar` | ✓ | ✓ | | |
| `asistencia.responder_propios` | | | ✓ | |
| `asistencia.ver_todas` | ✓ | ✓ | | |
| `asistencia.gestionar` | ✓ | | | |
| `asistencia.corregir` (E-87) | ✓ | ✓ | | |
| `documentos.ver_todos` | ✓ | ✓ | | |
| `documentos.subir_propios` | | | ✓ | |
| `documentos.revisar` | ✓ | ✓ | | |
| `galeria.ver` | ✓ | ✓ | ✓ | |
| `galeria.subir` | ✓ | ✓ | | |
| `facturas.subir_propias` | ✓ | ✓ | | |
| `facturas.ver_todas` | ✓ | | | ✓ |
| `facturas.cambiar_estado` | ✓ | | | ✓ |
| `facturas.gestionar_todas` | ✓ | | | ✓ (E-32) |
| `inventario.gestionar` | ✓ | ✓ | | |
| `configuracion.gestionar` | ✓ | | | |
| `roles.gestionar` | ✓ | | | |
| `copia.descargar` | ✓ | | | |
| `conservacion.gestionar` | ✓ | | | |
| `registro.ver` | ✓ | | | |
| `informes.exportar` (E-54; también comité) | ✓ | ✓ | | |
| `reuniones.participar` (E-62; también comité) | ✓ | ✓ | | |
| `reuniones.ver_pedagogicos` (E-62) | ✓ | ✓ | | |
| `reuniones.gestionar` (E-62) | ✓ | ✓ | | |
| `reuniones.revisar_actas` (E-62; también el cargo Actas) | ✓ | | | |
| `reuniones.borrar` (E-75) | ✓ | | | |

El administrador tiene todos menos los tres «propios» (describen una relación, no una capacidad).

## 1. Usuarios

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver sus propios datos y permisos | `super` `usuario_actual` | Sesión | Todos | — |
| Ver la lista completa de usuarios | `super` `tabla`, `columnas` | `usuarios.gestionar` | A | El hash de la contraseña no sale nunca. |
| Ver la lista de posibles responsables | `super` `tabla`, `columnas` | `usuarios.ver` | M | E-32: solo los usuarios con `eventos.gestionar` o `facturas.subir_propias` (no las familias), y sin DNI, domicilio, email ni teléfono. Sirve para elegir el responsable de un evento. |
| Ver a las familias y al comité en «Usuarios» (E-87) | `super` `tabla` con `familias=1` | `usuarios.ver` | M | Solo ver. Con email, teléfono y educandos; sin DNI ni domicilio. El administrador ve a todos. |
| Ver la opción «Usuarios» del menú | `super` `entidades` | `usuarios.ver` o `usuarios.gestionar` | A, M | E-87: en el bloque «Aplicación», con el registro de accesos (solo A). |
| Ver los educandos vinculados de cada usuario | `super` `tabla` (fila «▸ Datos»), `educandos_usuario` | `usuarios.gestionar` | A | Incluye los dados de baja, marcados. |
| Crear y editar (incluidos cargos y educandos vinculados) | `super` `crear`, `editar` | `usuarios.gestionar` | A | Exactamente un cargo básico; un tutor sin cargos adicionales (E-42, 400: para eso está comité); E-29: tampoco un cargo de una comisión; contraseña obligatoria al crear y con la longitud mínima; DNI y código postal válidos y DNI no repetido; se rechaza si nadie quedaría con `roles.gestionar`. E-84: un monitor solo crea cuentas de tutor, con el alta con ficha (§7). |
| Borrar | `super` `borrar` | `usuarios.gestionar` | A | Se rechaza si nadie quedaría con `roles.gestionar`. E-32: sus facturas se conservan, en su estado, con su nombre («Juan Pérez (usuario borrado)»). |

## 2. Cargos y permisos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver cargos y permisos | `super` `roles` GET | `roles.gestionar` o `usuarios.gestionar` | A | — |
| Crear o editar un cargo y sus permisos | `super` `roles` POST | `roles.gestionar` | A | Los cargos nuevos son siempre adicionales; el administrador no se edita; los básicos no se desactivan; nadie se puede quedar sin `roles.gestionar`. E-29: un cargo adicional puede tener una comisión (que tiene que existir); un básico, no (400). |
| Ver las comisiones y sus permisos (E-29) | `super` `roles` GET | `roles.gestionar` o `usuarios.gestionar` | A | Llegan con los cargos. |
| Crear, renombrar, ordenar, activar o desactivar una comisión y fijar sus permisos (E-29) | `super` `comisiones` POST | `roles.gestionar` | A | Una comisión desactivada no da permisos, pero sus cargos siguen. Nadie se puede quedar sin `roles.gestionar` (400), tampoco al cambiar un cargo de comisión. |
| Borrar una comisión | — | No hay ruta | — | Solo se desactiva. |
| Borrar un cargo | — | No hay ruta | — | Solo se desactiva. (Ver observación 1.) |

## 3. Educandos activos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver todos | `super` `tabla` | `educandos.ver_todos` | A, M | Con `usuarios.ver`, también los usuarios relacionados, su relación y (E-32) su email y teléfono, en la fila «▸ Datos». |
| Ver los suyos | `super` `tabla` | `educandos.ver_propios` | T | Solo los vinculados en `usuarios_educandos` y activos; sin usuarios relacionados. |
| Ver los permisos del educando (E-20) | `super` `tabla` | El de ver | A, M, T | Los mismos educandos que ya ve. |
| Ver los cumpleaños de la semana | `super` `dashboard` | `educandos.ver_todos` | A, M | Al tutor no se le envían. |
| Crear y editar | `super` `crear`, `editar` | `educandos.gestionar` | A, M | La fecha de nacimiento es obligatoria y el DNI no se repite (E-59). El tutor no puede editar los datos de sus educandos. |
| Fijar los permisos del educando (E-20) | `documentos` `revisar` | `documentos.revisar` | A, M | Solo al marcar correcta la ficha que los recoge o en el alta con ficha (E-84, §7). |
| Dar de baja con el botón | `super` `borrar` | `educandos.gestionar` | A, M | E-38: la ruta no borra, pone la fecha de baja de hoy y conserva todos los datos. |
| Borrar | — | No hay ruta | Nadie | E-38: a uno activo se le da antes de baja (§4). |

## 4. Educandos dados de baja

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver | `super` `tabla` | `educandos.ver_todos` | A, M | Salen al final de la misma tabla. El tutor deja de verlos. |
| Ver sus fichas, circulares y ausencias | `documentos`, `archivo` | `documentos.ver_todos` (o `documentos.revisar` para las fichas) | A, M | El tutor pierde el acceso: `Educando::esTutorDe` solo cuenta los activos (se deja así, decisión del usuario). |
| Ver las fotos de cuando estaban activos | `galeria` | `galeria.ver` | A, M, T | Desde E-41 todos ven toda la galería; la baja no cambia nada. |
| Editar o reactivar | `super` `editar`, `reactivar_educando` | `educandos.gestionar` | A, M | E-100: reactivar es su propia ruta; editar no cambia `fecha_baja`. |
| Entregar documentos o ausencias | `documentos` `subir`, `archivo` | — | Nadie | Se rechaza si el educando no está activo. |
| Borrar uno por la ruta genérica | `super` `borrar` | — | Nadie | E-38: 400, también para el administrador. |
| Borrar uno para siempre, sin esperar al plazo | `super` `eliminar_educando` | `conservacion.gestionar` | A | E-86: solo dado de baja y escribiendo su nombre, también si tiene actividad. Con sus archivos y, si se marcan, las cuentas que se quedan sin educandos y no tienen otro cargo. |
| Borrar los vencidos (con sus archivos) | `super` `conservacion` | `conservacion.gestionar` | A | Solo los dados de baja hace más de `plazo_conservacion_anos` (5 por defecto). Ofrece borrar también a los tutores que se quedarían sin educandos, si no tienen ningún otro cargo (E-42: también al comité sin cargos adicionales). |
| Borrar las fichas de educandos que ya no están en la base | `super` `conservacion_rondas` | `conservacion.gestionar` | A | E-38: con la ronda vencida de su archivo más reciente. |

## 5. Eventos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver el calendario | `super` `tabla` | `eventos.ver` | A, M, T | E-32: sin `educandos.ver_todos` (el tutor), solo los eventos que convocan alguna sección de sus educandos activos y los que son para todos, como en el dashboard. |
| Ver la opción «Eventos» del menú | `super` `entidades` | `eventos.gestionar` | A, M | — |
| Ver los catálogos inactivos (tipos, secciones…) | `super` `catalogos` GET | `eventos.gestionar` o `configuracion.gestionar` | A, M | El resto solo recibe los activos. |
| Crear y editar | `super` `crear`, `editar` | `eventos.gestionar` | A, M | El tipo es obligatorio y debe existir; solo convocatorias de secciones existentes. Cualquier monitor edita cualquier evento, también los pasados. |
| Borrar | `super` `borrar` | `eventos.gestionar` | A, M | E-93: borra también sus respuestas, circulares y ausencias, con sus archivos; antes avisa de cuántas son (`contenido_evento`, mismo permiso). Las fotos se quedan en la galería (E-41). Queda en el registro. |

## 6. Asistencias

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver y responder las de sus educandos | `super` `asistencia_tutor` | `asistencia.responder_propios` | T | Solo sus educandos activos y los eventos que convocan a su sección. Solo dentro del plazo del evento (E-18, 409 fuera). Responder «no» o «pendiente» quita la circular entregada. |
| Ver sus pendientes en el dashboard | `super` `dashboard` | `asistencia.responder_propios` | T | Eventos de este mes con el plazo abierto. |
| Ver todas (vista del evento y gráficas del dashboard) | `super` `asistencia_evento`, `dashboard` | `asistencia.ver_todas` | A, M | — |
| Ver la tabla `educandos_asistencias` | `super` `tabla` | `asistencia.ver_todas` | A, M | Aparece en el menú (el menú usa el permiso de lectura). |
| Crear, editar o borrar filas de la tabla | `super` `crear`, `editar`, `borrar` | `asistencia.gestionar` | A | Sin plazo y sin las reglas de la circular. |
| Borrar las de una ronda vencida | `super` `conservacion_rondas` | `conservacion.gestionar` | A | Ronda terminada hace más del plazo de conservación. |

## 7. Documentación de inscripción (fichas)

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver los documentos activos y descargar la plantilla en blanco | `documentos` `plantillas`, `plantilla` | Sesión | Todos | — |
| Ver también los inactivos | `documentos` `plantillas&todos=1` | `configuracion.gestionar` | A | — |
| Crear o cambiar un documento y su plantilla | `documentos` `guardar_plantilla` | `configuracion.gestionar` | A | La circular de participación no se desactiva. |
| Ver el estado y abrir las fichas de un educando | `documentos` `educando`, `ver` | `documentos.ver_todos` o `documentos.revisar`, o `educandos.ver_propios` y ser su tutor | A, M; T (los suyos) | Cada apertura queda en el registro de accesos, y cada miniatura (`ver` con `vista=1`, E-101). La ficha sanitaria no tiene miniatura para nadie. |
| Entregar una ficha | `documentos` `subir` | `documentos.subir_propios` y ser su tutor | T (los suyos) | E-32: el monitor ya no la entrega en nombre de la familia. Educando activo, documento de inscripción activo, tipo real con `finfo`. Volver a entregar la deja pendiente. Queda en el registro. |
| Alta con ficha (E-84) | `documentos` `alta_leer`, `alta_comprobar`, `alta_crear` | `educandos.gestionar` y `documentos.revisar` | A, M | Decisión del usuario (2026-12-27). Crea el educando y las cuentas de su familia, solo con el cargo de tutor y contraseña provisional; o vincula las que coinciden en DNI, email o teléfono, de las que solo se enseña el nombre. La ficha queda revisada: excepción a E-32 solo para el alta. Queda en el registro. |
| Revisar (correcta o a corregir) | `documentos` `revisar` | `documentos.revisar` | A, M | «A corregir» exige observaciones; «correcta» exige los permisos de E-20 si el documento los recoge. |
| Borrar | — | No hay ruta | — | Se sustituye al volver a entregarla; se borra con el educando por conservación. |

## 8. Circulares de evento y autorizaciones de ausencia

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Descargar la circular en blanco | `archivo` `circular` sin educando | Sesión | Todos | El evento debe llevar circular. |
| Descargar la circular o la ausencia rellenas (E-28) | `archivo` `circular`, `plantilla_ausencia` con educando | `documentos.ver_todos`, o `educandos.ver_propios` y ser su tutor | A, M; T (los suyos) | Queda en el registro. |
| Entregar la circular | `archivo` POST `entrega` | `asistencia.responder_propios` y ser su tutor | T | El evento lleva circular y está en plazo. Una nueva la deja pendiente de revisar. |
| Corregir la respuesta de un educando y adjuntar su circular (E-87) | `super` `asistencia_corregir`, `archivo` POST `entrega` | `asistencia.corregir` | A, M | Sin plazo; educando activo y convocado; la circular, solo si asiste. Queda en el registro. |
| Entregar la autorización de ausencia | `archivo` POST `ausencia` | `asistencia.responder_propios` y ser su tutor | T | E-32: el monitor ya no la entrega por la familia. Educando activo que asiste («sí»), solo en plazo. |
| Ver una circular o ausencia entregada | `archivo` `entrega`, `preview`, `ausencia`, `preview_ausencia` | `documentos.ver_todos`, o `educandos.ver_propios` y ser su tutor | A, M; T (los suyos) | Queda en el registro. |
| Ver el historial de documentos de un educando | `super` `educando_documentos` | `documentos.ver_todos`, o `educandos.ver_propios` y ser su tutor | A, M; T (los suyos) | — |
| Revisar una circular o una ausencia | `documentos` `revisar_circular`, `revisar_ausencia` | `documentos.revisar` | A, M | La circular, solo si el educando asiste. |
| Descargar en un ZIP la documentación de un evento (E-88) | `archivo` POST `zip` | `documentos.ver_todos` | A, M | Circular, ficha de inscripción y ficha sanitaria; por defecto, solo de quien asiste. Contraseña opcional. Queda en el registro. |
| Sección Documentación y sus ZIP (E-89) | `documentos` `carpetas`, `archivo` POST `zip_fichas` | `documentos.ver_todos` | A, M | Los ZIP de sección, solo con educandos activos. Los dados de baja, en su carpeta, solo para ver y descargar (E-99). Los pendientes, solo con `documentos.revisar`. Ver una ficha y cada ZIP quedan en el registro. |
| Borrar | — | No hay ruta | — | Se sustituyen al volver a entregarlas; se borran por ronda (`conservacion.gestionar`, A). |

## 9. Galería

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver y descargar fotos | `galeria` `listar`, `ver`, `opciones`, `eventos` | `galeria.ver` | A, M, T | E-41 (decisión del usuario): todas las fotos de todas las rondas. Antes un tutor solo veía las de los eventos que convocaban la sección de sus educandos. |
| Subir fotos | `galeria` `subir` | `galeria.subir` | A, M | Como máximo 20 por petición (el cliente sube en tandas); tipo real con `finfo`. Ronda, tipo, evento y carpeta se comprueban en el servidor (`leerDestino`): el evento tiene que ser de esa ronda y ese tipo. |
| Ver y descargar fotos sin cuenta (E-41) | `galeria` `listar`, `ver` | contraseña del álbum | V | Solo con el álbum abierto y tras marcar el aviso. Nada más de la aplicación: el resto de rutas responde 401. Queda fuera al cambiar la contraseña, cerrar el álbum o por inactividad. |
| Entrar al álbum | `album` `entrar` | — | Cualquiera | 5 contraseñas mal en 15 minutos desde una IP → 429. Con cuenta entra sin contraseña. Cada entrada queda en el registro de accesos, sin usuario y con la IP. |
| Abrir o cerrar el álbum y cambiar su contraseña | `album` `configuracion`, `guardar` | `configuracion.gestionar` | A | La contraseña cumple la política de las cuentas y se guarda con `password_hash`; nunca se devuelve. Las tablas `galeria_album` y `galeria_album_intentos` no se pueden leer ni escribir por `super`. |
| Mover fotos | `galeria` `mover` | `galeria.subir` | A, M | Hasta 500 a la vez; el archivo cambia de carpeta en el disco. |
| Crear, renombrar, mover y borrar carpetas del Drive | `galeria` `crear_carpeta`, `renombrar_carpeta`, `mover_carpeta`, `borrar_carpeta` | `galeria.subir` | A, M | Nombre único en su sitio (409); no dentro de sí misma (400); solo se borra vacía (409). |
| Borrar fotos | `galeria` `borrar` | `galeria.subir` | A, M | Cualquier foto, no solo las suyas. Desde E-41 no se borran al borrar el evento: se quedan «sin evento concreto». |

## 10. Facturas

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Entrar en Facturas | `facturas` (todas las acciones) | `facturas.subir_propias` o `facturas.ver_todas` | A, M, Ts | — |
| Ver la lista y las imágenes | `facturas` `listar`, `imagen`; `super` `tabla` | El de entrar | A, M, Ts | Sin `facturas.ver_todas`, solo las propias (responsable). |
| Crear | `facturas` `crear` | `facturas.subir_propias` o `facturas.gestionar_todas` | A, M, Ts | La imagen es obligatoria y empieza pendiente. Con `gestionar_todas` se elige el responsable entre quienes tienen `subir_propias`. E-32: el responsable siempre tiene que tener `subir_propias` (un comité con tesorería no puede ponerla a su nombre, 400). |
| Editar y borrar | `facturas` `editar`, `borrar` | Depende del estado | A, Ts (cualquiera pendiente); M (las suyas pendientes) | E-32: solo pendientes, para todos (revisada, 403; pagada, 409). Para corregir una revisada, tesorería la devuelve antes a pendiente. Con `gestionar_todas`, cualquiera; si no, solo las propias con `subir_propias`. |
| Ver y gestionar las de usuarios borrados | `facturas` | Como las demás | A, Ts | E-32: conservan el nombre del responsable («… (usuario borrado)») y su estado, en cualquier estado. Solo las edita quien tiene `gestionar_todas`, y su responsable no se puede cambiar (400). |
| Cambiar el estado (revisar, pagar, devolver) | `facturas` `estado`; dashboard | `facturas.cambiar_estado` | A, Ts | También en sus propias facturas. |
| Crear, editar o borrar desde la API genérica | `super` `crear`, `editar`, `borrar` | — | Nadie | 400: las facturas solo se escriben desde su vista. |
| Borrar las de una ronda vencida | `super` `conservacion_rondas` | `conservacion.gestionar` | A | En cualquier estado, con sus imágenes. |

## 11. Inventario y listas de material

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver, crear, editar, mover y borrar ubicaciones, material y listas; copiar listas | `inventario` (todas las acciones) | `inventario.gestionar` | A, M | No hay permiso de solo lectura; el tutor no ve el inventario. |

## 12. Configuración y catálogos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Leer la configuración y el logo | `super` `configuracion`, `configuracion_logo` GET | Sesión | Todos | Incluye el nombre del grupo, los colores y los plazos. |
| Guardar la configuración y el logo | `super` `configuracion` POST | `configuracion.gestionar` | A | — |
| Ver los catálogos activos | `super` `catalogos` GET | Sesión | Todos | Los inactivos, ver §5. |
| Guardar los catálogos | `super` `catalogos` POST | `configuracion.gestionar` | A | — |
| Leer, crear, editar y borrar cualquier tabla que no esté en `PERMISOS_TABLAS` | `super` `tabla`, `crear`, `editar`, `borrar` | `configuracion.gestionar` | A | Tablas: `roles`, `permisos`, `roles_permisos`, `usuarios_roles`, `comisiones`, `comisiones_permisos` (E-29), `secciones`, `tipos_evento`, `categorias_factura`, `eventos_secciones`, `documentos_base`, `documentos_educando`, `educandos_permisos`, `ausencias_evento`, `galeria_fotos` y `galeria_carpetas`. No salen en el menú, pero la API las acepta (observación 1). |
| Reinstalar (instalación con usuarios) | `instalar` | `configuracion.gestionar` | A | Y el token `INGERIAR_TOKEN_INSTALACION` si está definido. Sin usuarios, el instalador no pide sesión. |

## 13. Copias de seguridad y exportación

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Listar y descargar las copias | `copias` `listar`, `descargar` | `copia.descargar` | A | Solo nombres de copia válidos. La descarga queda en el registro. |
| Exportación completa en JSON | `servicios/salida.php` | `copia.descargar` | A | Sin los hashes de las contraseñas. Queda en el registro. |
| Exportar e imprimir los listados de las pantallas (E-54) | Cliente (`IngeriarExportacion`), sin llamada al servidor | `informes.exportar` | A, M, comité | El permiso solo decide si se ven los controles: el informe se genera en el navegador con los datos que el usuario ya ve, que el servidor filtra por sus permisos. Las tablas genéricas piden además `configuracion.gestionar`, menos la de educandos, que pide `educandos.ver_todos` (E-96). El calendario lo exporta cualquiera que lo vea, sin este permiso (E-96). La lista de material del inventario se sigue imprimiendo con `inventario.gestionar`. |
| Crear y restaurar copias | `server/copias/copia.php`, `restaurar.php` | Solo por consola (`PHP_SAPI = cli`) | — | No hay acceso web. |

## 14. Registro de accesos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Consultar | `super` `tabla` | `registro.ver` | A | — |
| Escribir | Solo el servidor (`registrarAcceso`) | — | — | Se registran: abrir y entregar fichas; entregar circulares y ausencias; descargar circulares rellenas, entregas, ausencias y ZIP; descargar copias y la exportación; borrados de conservación. |
| Editar o borrar | `super` `editar`, `borrar` | — | Nadie | 403 con su propio mensaje. El servidor borra solo lo que tiene más de un año (E-37). |

## 15. Política de privacidad (E-37)

Con una versión pendiente de aceptar, todas las rutas de este documento responden 403, sea cual sea el cargo.

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Leer la versión publicada | `privacidad` `ver` | Ninguno | Todos, también sin sesión | — |
| Aceptarla | `privacidad` `aceptar` | Sesión | Todos | Solo en nombre propio y solo la versión actual (409 si ha cambiado). |
| Leer versiones anteriores, el borrador y quién falta | `privacidad` `ver&version=`, `vista_previa`, `estado` | `configuracion.gestionar` | A | — |
| Publicar una versión | `privacidad` `publicar` | `configuracion.gestionar` | A | Con todos los datos del grupo y el borrador que se ha revisado. Queda en el registro. |
| Modificar o borrar versiones y aceptaciones | `super` `crear`, `editar`, `borrar` | — | Nadie | 403. |

## Decisiones del paso 2 (usuario, 2026-12-17)

Las observaciones del paso 1 y lo que se decidió. Lo aplicado está en la tabla, marcado «E-32».

| # | Observación | Decisión |
|---|---|---|
| 1 | `configuracion.gestionar` puede escribir `roles_permisos` y `usuarios_roles` por la API genérica y saltarse `roles.gestionar`. | Se deja así: `configuracion.gestionar` solo lo tiene el administrador y no lo tendrá otro cargo. |
| 2 | Borrar un educando o un evento desde la tabla deja sus archivos en `storage/`. | Los educandos no se borran desde la tabla: solo se dan de baja y el administrador los borra desde Configuración con todos sus documentos. **Hecho en E-38.** Los archivos de las circulares y ausencias de un **evento** borrado también se borran. **Hecho en E-93.** |
| 3 | El tutor se comprobaba con permisos distintos según la ruta. | **Hecho:** para ver lo de sus educandos, siempre `educandos.ver_propios` y ser su tutor. Para entregar, fichas con `documentos.subir_propios`; circulares y ausencias con `asistencia.responder_propios`. |
| 4 | El monitor puede reactivar a un dado de baja. | Se deja así. |
| 5 | El monitor no entregaba la circular, pero sí la ficha y la ausencia. | **Hecho:** el monitor no entrega nada en nombre de las familias (ni fichas ni ausencias). Cambia lo decidido en E-14 y E-21. |
| 6 | Cualquier monitor edita cualquier evento y cualquier foto. | Se deja así (eventos, educandos y fotos). Más adelante quizá un cargo adicional para editar educandos. |
| 7 | (E-87: en «Usuarios» vuelve a ver a las familias, sin DNI ni domicilio.) El monitor recibía el email y el teléfono de todos los usuarios. | **Hecho:** la lista de usuarios, sin `usuarios.gestionar`, solo trae a los posibles responsables y sin datos de contacto. El email y el teléfono de las familias salen en «▸ Datos» de cada educando. |
| 8 | El tutor recibía todos los eventos del calendario. | **Hecho:** solo los de las secciones de sus educandos y los que son para todos. |
| 9 | El tutor pierde el acceso a los documentos al darse de baja su educando, pero ve las fotos. | Se deja así. La galería se replanteará como álbum histórico (encargo propuesto **E-41**). |
| 10 | Borrar a un usuario con facturas fallaba. | **Hecho:** las facturas se conservan con su nombre y estado. Tesorería pasa a tener `facturas.gestionar_todas`: ve, edita y cambia el estado de todas (como el administrador). Ajuste posterior: nadie edita ni borra una factura revisada o pagada, y a las de usuarios borrados no se les cambia el responsable. |
| 11 | No hay inventario de solo lectura. | Se deja así: lo ven y modifican todos los monitores. |
| 12 | Quién borra educandos. | Ver 2 (E-38). Desde E-86, el administrador puede borrar a uno de baja sin esperar al plazo. |

## Reuniones (E-62)

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Encender o apagar Reuniones | `super` `configuracion` | `configuracion.gestionar` | A | Apagado de fábrica. Apagado, `reuniones.php` responde 403 a todos y el menú no trae el bloque. |
| Ver Reunión, Puntos y Actas, y las reuniones en el calendario | `reuniones.php` `reunion`, `calendario`, `puntos`, `actas` | `reuniones.participar` | A, M, comité | Una acción que no declara permiso se rechaza (403). Sin `reuniones.ver_pedagogicos` no llega nada de los puntos pedagógicos. |
| Crear, editar y anular reuniones (E-63) | `reuniones.php` `guardar_reunion`, `anular_reunion` | `reuniones.gestionar` | A, M | Editar y anular, solo antes de que empiece (409). |
| Fecha y lugar de una reunión nueva (E-73) | `reuniones.php` `propuesta` | `reuniones.gestionar` | A, M | El día, la hora y el lugar habituales se cambian en Configuración (`configuracion.gestionar`). |
| Ver, crear, editar, ordenar y borrar los apartados que salen siempre (E-75) | `reuniones.php` `apartados_base`, `guardar_apartado`, `ordenar_apartados`, `borrar_apartado` | `configuracion.gestionar` | A | No altera las reuniones terminadas. |
| Crear, editar y borrar los apartados de una reunión, y quitar de ella uno de los que salen siempre (E-75) | `reuniones.php` `guardar_apartado`, `borrar_apartado`, `quitar_apartado` | `reuniones.gestionar` | A, M | Solo antes de que empiece. |
| Crear puntos (E-63) | `reuniones.php` `guardar_punto` | `reuniones.participar` | A, M, comité | Pedagógicos, solo con `reuniones.ver_pedagogicos` (403). |
| Editar y borrar puntos (E-63) | `reuniones.php` `guardar_punto`, `borrar_punto` | `reuniones.participar` | A, M, comité | Su autor o quien tiene `reuniones.gestionar`, antes de que empiece la reunión. Uno pedagógico, sin su permiso, da 404. |
| Responder a un punto (E-64) | `reuniones.php` `responder_punto` | `reuniones.participar` | A, M, comité | Solo la respuesta propia y antes de que empiece la reunión (409). Uno pedagógico, sin su permiso, da 404. |
| Avisar de si se irá (E-64) | `reuniones.php` `avisar_asistencia` | `reuniones.participar` | A, M, comité | Solo el aviso propio y antes de que empiece. Lo ven todos los que participan. |
| Saber si la reunión ha cambiado (E-65) | `reuniones.php` `cambios` | `reuniones.participar` | A, M, comité | La versión que recibe quien no ve lo pedagógico no sube con esos cambios. |
| Empezar una reunión (E-65) | `reuniones.php` `iniciar_reunion` | `reuniones.gestionar` | A, M | Solo una en curso a la vez (409). |
| Entrar y elegir papel (E-65) | `reuniones.php` `entrar` | `reuniones.participar` | A, M, comité | Encargado: `reuniones.gestionar`; relevar a otro hay que pedirlo (409). Acta: `reuniones.revisar_actas` o, si nadie con él la toma, `reuniones.gestionar`. |
| Tachar y mover puntos, corregir la asistencia y terminar (E-65) | `reuniones.php` `tachar_punto`, `mover_punto`, `corregir_asistencia`, `terminar_reunion` | `reuniones.gestionar` | A, M | Solo el encargado de esa reunión (403). |
| Ver quién puede participar (E-65) | `reuniones.php` `personas` | `reuniones.gestionar` | A, M | Solo nombre y asistencia. |
| Escribir el acta (E-65) | `reuniones.php` `guardar_texto_punto` | `reuniones.participar` | A, M, comité | Solo quien toma el acta o, si no la toma nadie, el encargado. Con una revisión vieja no se guarda (409). |
| Entrar en el directo (E-72) | `reuniones.php` `directo` | `reuniones.participar` | A, M, comité | Da un pase firmado con lo que esa persona puede ver y hacer. Quien deja de tomar el acta deja de poder escribir al momento. |
| Leer y guardar textos desde el servidor en directo (E-72) | `reuniones-directo.php` | Firma con `INGERIAR_DIRECTO_CLAVE` | Ninguno: solo el servidor en directo | Sin firma o con una de hace más de 60 segundos, 403. |
| Añadir puntos a la reunión en curso (E-65) | `reuniones.php` `guardar_punto` | `reuniones.participar` | A, M, comité | Quien ha entrado en la reunión (403). Editarlos: su autor o el encargado. |
| Crear, editar y borrar tareas, y ver a quién se le pueden dar (E-66) | `reuniones.php` `guardar_tarea`, `borrar_tarea`, `destinatarios` | `reuniones.participar` | A, M, comité | El encargado o quien toma el acta, en la reunión en la que se crean (403, 409). Las de un punto pedagógico, solo para quien puede verlo. `destinatarios` da nombres y cargos, sin datos de contacto. |
| Revisar tareas (E-66) | `reuniones.php` `revisar_tarea` | `reuniones.participar` | A, M, comité | El encargado o quien toma el acta, en la reunión en curso en la que tocan (403, 409). |
| Ver el historial de una tarea (E-80) | `reuniones.php` `historial_tarea` | `reuniones.participar` | A, M, comité | La de un punto pedagógico, solo con `reuniones.ver_pedagogicos` (404). |
| Ver las tareas propias y marcarlas como hechas (E-66) | `reuniones.php` `mis_tareas`, `marcar_tarea` | `reuniones.participar` | A, M, comité | Solo quien la tiene, por su nombre o por su cargo; las demás, y las pedagógicas sin su permiso, dan 404. |
| Archivos de Puntos y Actas (E-67) | `reuniones.php` `puntos`, `actas` | `reuniones.participar` | A, M, comité | Lo pedagógico no sale, ni se cuenta, ni se encuentra al buscar sin `reuniones.ver_pedagogicos`. |
| Ver el PDF de un acta (E-67) | `reuniones.php` `acta` | `reuniones.participar` | A, M, comité | La versión completa, solo con `reuniones.ver_pedagogicos`; si no, 404. |
| Ver un acta o los puntos de una reunión, y el PDF de los puntos (E-77) | `reuniones.php` `hoja_acta`, `hoja_puntos`, `pdf_puntos` | `reuniones.participar` | A, M, comité | La versión completa, solo con `reuniones.ver_pedagogicos` (404). |
| Corregir el acta de una reunión terminada (E-67) | `reuniones.php` `guardar_texto_punto` | `reuniones.revisar_actas` | A, Actas | Mientras está por revisar; archivada, 409. |
| Archivar un acta y reabrirla (E-67) | `reuniones.php` `archivar_acta`, `reabrir_acta` | `reuniones.revisar_actas` | A, Actas | Además hace falta `reuniones.ver_pedagogicos` (403). |
| Borrar una reunión pasada con sus puntos, tareas y actas (E-75) | `reuniones.php` `borrar_reunion` | `reuniones.borrar` | A | Solo terminadas (409). Queda en el registro de accesos. |
| Borrar el contenido de las reuniones de una ronda vencida (E-68) | `super` `conservacion_rondas` | `conservacion.gestionar` | A | Las actas archivadas se conservan. Sin acta archivada, la reunión no se toca. |
