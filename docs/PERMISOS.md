# Quién puede ver, crear, editar, borrar, entregar y revisar cada cosa (E-32)

Tabla sacada del código el 2026-12-17 (rama `feat/E-32-revision-permisos`, sobre `main` en `618d29a`), no de la
documentación. Recoge lo que comprueba el **servidor**; la interfaz solo oculta botones y no cuenta.

- Cargos: **A** administrador · **M** monitor (`scouter`) · **T** tutor · **Ts** tesorería (cargo adicional, se suma
  al básico). «Sesión» = cualquier usuario con la sesión iniciada.
- Los permisos de cada cargo salen de `server/data/semillas/roles-permisos.sql` (y `schema.sql`). Se pueden cambiar
  desde Configuración → «Cargos y permisos», salvo los del administrador.
- «Reglas» son las condiciones que no son permisos: «solo sus educandos», plazos, estados…
- Puntos de entrada: `superapi.php?ruta=` (abreviado `super`), `documentos.php`, `archivo.php`, `facturas.php`,
  `galeria.php`, `inventario.php`, `copias.php`, `servicios/salida.php` e `instalar.php`.

## 0. Permisos por cargo (hoy)

| Permiso | A | M | T | Ts |
|---|:-:|:-:|:-:|:-:|
| `usuarios.ver` | ✓ | ✓ | | |
| `usuarios.gestionar` | ✓ | | | |
| `educandos.ver_propios` | | | ✓ | |
| `educandos.ver_todos` | ✓ | ✓ | | |
| `educandos.gestionar` | ✓ | ✓ | | |
| `educandos.borrar` | ✓ | | | |
| `eventos.ver` | ✓ | ✓ | ✓ | |
| `eventos.gestionar` | ✓ | ✓ | | |
| `asistencia.responder_propios` | | | ✓ | |
| `asistencia.ver_todas` | ✓ | ✓ | | |
| `asistencia.gestionar` | ✓ | | | |
| `documentos.ver_todos` | ✓ | ✓ | | |
| `documentos.subir_propios` | | | ✓ | |
| `documentos.revisar` | ✓ | ✓ | | |
| `galeria.ver` | ✓ | ✓ | ✓ | |
| `galeria.subir` | ✓ | ✓ | | |
| `facturas.subir_propias` | ✓ | ✓ | | |
| `facturas.ver_todas` | ✓ | | | ✓ |
| `facturas.cambiar_estado` | ✓ | | | ✓ |
| `facturas.gestionar_todas` | ✓ | | | |
| `inventario.gestionar` | ✓ | ✓ | | |
| `configuracion.gestionar` | ✓ | | | |
| `roles.gestionar` | ✓ | | | |
| `copia.descargar` | ✓ | | | |
| `conservacion.gestionar` | ✓ | | | |
| `registro.ver` | ✓ | | | |

El administrador tiene todos menos los tres «propios» (describen una relación, no una capacidad).

## 1. Usuarios

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver sus propios datos y permisos | `super` `usuario_actual` | Sesión | Todos | — |
| Ver la lista de usuarios | `super` `tabla`, `columnas` | `usuarios.ver` o `usuarios.gestionar` | A, M | Sin `usuarios.gestionar` se quitan DNI, dirección, código postal, municipio y provincia; nombre, email y teléfono sí se ven. El hash de la contraseña no sale nunca. |
| Ver la opción «Usuarios» del menú | `super` `entidades` | `usuarios.gestionar` | A | El monitor recibe la lista, pero no tiene la opción en el menú. |
| Ver los educandos vinculados de cada usuario | `super` `tabla` (fila «▸ Datos»), `educandos_usuario` | `usuarios.gestionar` | A | Incluye los dados de baja, marcados. |
| Crear y editar (incluidos cargos y educandos vinculados) | `super` `crear`, `editar` | `usuarios.gestionar` | A | Exactamente un cargo básico; contraseña obligatoria al crear y con la longitud mínima; DNI y código postal válidos y DNI no repetido; se rechaza si nadie quedaría con `roles.gestionar`. |
| Borrar | `super` `borrar` | `usuarios.gestionar` | A | Se rechaza si nadie quedaría con `roles.gestionar`. Si el usuario es responsable de alguna factura, la base de datos lo impide (`ON DELETE RESTRICT`) y sale un error genérico. |

## 2. Cargos y permisos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver cargos y permisos | `super` `roles` GET | `roles.gestionar` o `usuarios.gestionar` | A | — |
| Crear o editar un cargo y sus permisos | `super` `roles` POST | `roles.gestionar` | A | Los cargos nuevos son siempre adicionales; el administrador no se edita; los básicos no se desactivan; nadie se puede quedar sin `roles.gestionar`. |
| Borrar un cargo | — | No hay ruta | — | Solo se desactiva. (Ver observación 1.) |

## 3. Educandos activos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver todos | `super` `tabla` | `educandos.ver_todos` | A, M | Con `usuarios.ver`, también los usuarios relacionados y su relación. |
| Ver los suyos | `super` `tabla` | `educandos.ver_propios` | T | Solo los vinculados en `usuarios_educandos` y activos; sin usuarios relacionados. |
| Ver los permisos del educando (E-20) | `super` `tabla` | El de ver | A, M, T | Los mismos educandos que ya ve. |
| Ver los cumpleaños de la semana | `super` `dashboard` | `educandos.ver_todos` | A, M | Al tutor no se le envían. |
| Crear y editar (incluido dar de baja con `fecha_baja`) | `super` `crear`, `editar` | `educandos.gestionar` | A, M | La fecha de nacimiento es obligatoria. El tutor no puede editar los datos de sus educandos. |
| Fijar los permisos del educando (E-20) | `documentos` `revisar` | `documentos.revisar` | A, M | Solo al marcar correcta la ficha que los recoge. |
| Borrar | `super` `borrar` | `educandos.borrar` | A | Borra la fila; las tablas relacionadas se borran en cascada, pero **los archivos se quedan en `storage/`** (ver observación 2). |

## 4. Educandos dados de baja

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver | `super` `tabla` | `educandos.ver_todos` | A, M | Salen al final de la misma tabla. El tutor deja de verlos. |
| Ver sus fichas, circulares y ausencias | `documentos`, `archivo` | `documentos.ver_todos` (o `documentos.revisar` para las fichas) | A, M | El tutor pierde el acceso: `Educando::esTutorDe` solo cuenta los activos. |
| Ver las fotos de cuando estaban activos | `galeria` | `galeria.ver` | A, M, T | El tutor sigue viendo los eventos anteriores a la baja. |
| Editar o reactivar (vaciar `fecha_baja`) | `super` `editar` | `educandos.gestionar` | A, M | Sin regla propia: el monitor puede reactivarlos. |
| Entregar documentos o ausencias | `documentos` `subir`, `archivo` | — | Nadie | Se rechaza si el educando no está activo. |
| Borrar uno | `super` `borrar` | `educandos.borrar` | A | Como en educandos activos (deja los archivos). |
| Borrar los vencidos (con sus archivos) | `super` `conservacion` | `conservacion.gestionar` | A | Solo los dados de baja hace más de `plazo_conservacion_anos` (5 por defecto). Ofrece borrar también a los tutores que se quedarían sin educandos, si no tienen ningún otro cargo. |

## 5. Eventos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver el calendario | `super` `tabla` | `eventos.ver` | A, M, T | La tabla devuelve **todos** los eventos también al tutor; solo el dashboard le filtra los que convocan a la sección de sus educandos. |
| Ver la opción «Eventos» del menú | `super` `entidades` | `eventos.gestionar` | A, M | — |
| Ver los catálogos inactivos (tipos, secciones…) | `super` `catalogos` GET | `eventos.gestionar` o `configuracion.gestionar` | A, M | El resto solo recibe los activos. |
| Crear y editar | `super` `crear`, `editar` | `eventos.gestionar` | A, M | El tipo es obligatorio y debe existir; solo convocatorias de secciones existentes. Cualquier monitor edita cualquier evento, también los pasados. |
| Borrar | `super` `borrar` | `eventos.gestionar` | A, M | Borra sus fotos (filas y archivos). Las asistencias, circulares y ausencias se borran en cascada en la base de datos, pero **sus archivos se quedan** (observación 2). |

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
| Ver el estado y abrir las fichas de un educando | `documentos` `educando`, `ver` | `documentos.ver_todos` o `documentos.revisar`, o `documentos.subir_propios` y ser su tutor | A, M; T (los suyos) | Cada apertura queda en el registro de accesos. |
| Entregar una ficha | `documentos` `subir` | `documentos.revisar`, o `documentos.subir_propios` y ser su tutor | A, M (en nombre de la familia); T (los suyos) | Educando activo, documento de inscripción activo, tipo real con `finfo`. Volver a entregar la deja pendiente. Queda en el registro. |
| Revisar (correcta o a corregir) | `documentos` `revisar` | `documentos.revisar` | A, M | «A corregir» exige observaciones; «correcta» exige los permisos de E-20 si el documento los recoge. |
| Borrar | — | No hay ruta | — | Se sustituye al volver a entregarla; se borra con el educando por conservación. |

## 8. Circulares de evento y autorizaciones de ausencia

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Descargar la circular en blanco | `archivo` `circular` sin educando | Sesión | Todos | El evento debe llevar circular. |
| Descargar la circular o la ausencia rellenas (E-28) | `archivo` `circular`, `plantilla_ausencia` con educando | `documentos.ver_todos`, o `asistencia.responder_propios` y ser su tutor | A, M; T (los suyos) | Queda en el registro. |
| Entregar la circular | `archivo` POST `entrega` | `asistencia.responder_propios` y ser su tutor | T | El evento lleva circular y está en plazo. Una nueva la deja pendiente de revisar. **El monitor no puede entregarla por la familia** (observación 5). |
| Entregar la autorización de ausencia | `archivo` POST `ausencia` | `documentos.revisar`, o `asistencia.responder_propios` y ser su tutor | A, M; T (los suyos) | Educando activo que asiste («sí»). El tutor, solo en plazo; el monitor, también fuera de plazo. |
| Ver una circular o ausencia entregada | `archivo` `entrega`, `preview`, `ausencia`, `preview_ausencia` | `documentos.ver_todos`, o `asistencia.responder_propios` y ser su tutor | A, M; T (los suyos) | Queda en el registro. |
| Ver el historial de documentos de un educando | `super` `educando_documentos` | `documentos.ver_todos`, o `asistencia.responder_propios` y ser su tutor | A, M; T (los suyos) | — |
| Revisar una circular o una ausencia | `documentos` `revisar_circular`, `revisar_ausencia` | `documentos.revisar` | A, M | La circular, solo si el educando asiste. |
| Descargar el ZIP de circulares de un evento o una sección | `archivo` `zip` | `documentos.ver_todos` | A, M | Queda en el registro. |
| Borrar | — | No hay ruta | — | Se sustituyen al volver a entregarlas; se borran por ronda (`conservacion.gestionar`, A). |

## 9. Galería

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Ver y descargar fotos | `galeria` `listar`, `ver` | `galeria.ver` | A, M, T | Con `educandos.ver_todos`, todas. Si no, solo las de eventos que convocaban la sección de sus educandos en la fecha del evento. |
| Subir fotos | `galeria` `subir` | `galeria.subir` | A, M | Como máximo 20 por subida; tipo real con `finfo`. |
| Borrar fotos | `galeria` `borrar` | `galeria.subir` | A, M | Cualquier foto, no solo las suyas. También se borran al borrar el evento. |

## 10. Facturas

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Entrar en Facturas | `facturas` (todas las acciones) | `facturas.subir_propias` o `facturas.ver_todas` | A, M, Ts | — |
| Ver la lista y las imágenes | `facturas` `listar`, `imagen`; `super` `tabla` | El de entrar | A, M, Ts | Sin `facturas.ver_todas`, solo las propias (responsable). |
| Crear | `facturas` `crear` | `facturas.subir_propias` o `facturas.gestionar_todas` | A, M | La imagen es obligatoria y empieza pendiente. Con `gestionar_todas` se elige el responsable entre quienes tienen `subir_propias`. Un tutor con tesorería no puede crear. |
| Editar y borrar | `facturas` `editar`, `borrar` | Depende del estado | A (cualquiera no pagada); M (las suyas pendientes) | Pagada: nadie (409). Con `gestionar_todas`: cualquiera no pagada. Si no, solo las propias, con `subir_propias` y pendientes. |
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
| Leer la configuración y el logo | `super` `configuracion`, `configuracion_logo` GET | Sesión | Todos | Incluye los datos del grupo (CIF, coordinador, correo, teléfono, dirección), colores, plazos y formatos. |
| Guardar la configuración y el logo | `super` `configuracion` POST | `configuracion.gestionar` | A | — |
| Ver los catálogos activos | `super` `catalogos` GET | Sesión | Todos | Los inactivos, ver §5. |
| Guardar los catálogos | `super` `catalogos` POST | `configuracion.gestionar` | A | — |
| Leer, crear, editar y borrar cualquier tabla que no esté en `PERMISOS_TABLAS` | `super` `tabla`, `crear`, `editar`, `borrar` | `configuracion.gestionar` | A | Tablas: `roles`, `permisos`, `roles_permisos`, `usuarios_roles`, `secciones`, `tipos_evento`, `categorias_factura`, `eventos_secciones`, `documentos_base`, `documentos_educando`, `educandos_permisos`, `ausencias_evento` y `galeria_fotos`. No salen en el menú, pero la API las acepta (observación 1). |
| Reinstalar (instalación con usuarios) | `instalar` | `configuracion.gestionar` | A | Y el token `INGERIAR_TOKEN_INSTALACION` si está definido. Sin usuarios, el instalador no pide sesión. |

## 13. Copias de seguridad y exportación

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Listar y descargar las copias | `copias` `listar`, `descargar` | `copia.descargar` | A | Solo nombres de copia válidos. La descarga queda en el registro. |
| Exportación completa en JSON | `servicios/salida.php` | `copia.descargar` | A | Sin los hashes de las contraseñas. Queda en el registro. |
| Crear y restaurar copias | `server/copias/copia.php`, `restaurar.php` | Solo por consola (`PHP_SAPI = cli`) | — | No hay acceso web. |

## 14. Registro de accesos

| Acción | Dónde | Permiso | Cargos | Reglas |
|---|---|---|---|---|
| Consultar | `super` `tabla` | `registro.ver` | A | — |
| Escribir | Solo el servidor (`registrarAcceso`) | — | — | Se registran: abrir y entregar fichas; entregar circulares y ausencias; descargar circulares rellenas, entregas, ausencias y ZIP; descargar copias y la exportación; borrados de conservación. |
| Editar o borrar | `super` `editar`, `borrar` | — | Nadie | 403 con su propio mensaje. |

## Observaciones para el paso 2 (a decidir por el usuario)

Son lo que llama la atención al juntar todo. Ninguna se ha cambiado.

1. **`configuracion.gestionar` da acceso de escritura a tablas sensibles por la API genérica.** Con ese permiso se
   pueden borrar o editar directamente `roles_permisos`, `usuarios_roles` o `documentos_educando` con
   `super?ruta=borrar`. Así se salta `roles.gestionar` y la protección para no quedarse sin administrador. Ejemplo:
   borrar en `roles_permisos` con `id=administrador` quita todos los permisos al administrador. Hoy solo lo tiene el
   administrador, pero un cargo nuevo con `configuracion.gestionar` lo heredaría. Propuesta: añadir estas tablas a
   `PERMISOS_TABLAS` sin escritura (como `registro_accesos`), o como mínimo las de cargos y documentos.
2. **Borrar un educando o un evento desde la tabla deja sus archivos en `storage/`.** La cascada borra las filas
   (fichas, circulares, ausencias), pero los archivos quedan huérfanos y ya no se pueden encontrar ni borrar desde la
   aplicación. La conservación sí los borra (`borrarConDependencias` y `archivos`). Va unido a E-38 (borrado de
   educandos solo desde Configuración).
3. **El tutor se comprueba con permisos distintos según la ruta.** Las fichas usan `documentos.subir_propios`; las
   circulares, las ausencias y el historial usan `asistencia.responder_propios`. Con los cargos actuales da igual,
   pero un cargo con solo uno de los dos tendría un acceso a medias.
4. **El monitor puede reactivar a un dado de baja** (vaciar `fecha_baja`) y editarlo como uno activo. ¿Debe
   reactivarlo solo el administrador, o con otro permiso?
5. **El monitor no puede entregar la circular en nombre de la familia**, pero sí la ficha y la autorización de
   ausencia (también fuera de plazo). ¿Se le permite, como en las otras dos?
6. **Cualquier monitor edita o borra cualquier evento** (también los pasados) **y cualquier foto** de la galería.
   ¿Basta así, o se limita al responsable del evento o a quien subió la foto?
7. **El monitor ve el email y el teléfono de todos los usuarios**, también de las familias (`usuarios.ver`, para
   elegir responsables). Enlaza con E-37 (privacidad).
8. **El tutor recibe todos los eventos del calendario**, también los que no convocan a sus educandos (el dashboard
   sí los filtra). ¿Se filtran también en el calendario?
9. **Al dejar de estar activo, el tutor pierde el acceso** a las fichas, circulares y ausencias de su educando, pero
   sigue viendo las fotos de entonces. ¿Es lo que se quiere?
10. **Borrar a un usuario con facturas falla con un error genérico** de la base de datos (`ON DELETE RESTRICT`).
    Habría que avisar con un mensaje claro o impedirlo antes.
11. **No hay permiso de solo lectura del inventario** (p. ej., para que un tutor vea las listas de material de un
    campamento). ¿Hace falta?
12. **Borrar educandos** (la pregunta inicial del encargo): hoy uno a uno solo con `educandos.borrar` (A) y en bloque
    por conservación (A, a los 5 años). E-38 propone que solo se borren desde Configuración.
