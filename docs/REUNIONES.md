# Reuniones en Ingeriar

Diseño del bloque «Reuniones» (borrador para revisar) · 2026-12-27 · Encargos: E-62 a E-71 de `ENCARGOS.md`.

Decisión del usuario (2026-12-27): lo planeado para Fogata, una aplicación aparte, se hace dentro de Ingeriar. Este documento
adapta sus requisitos (repositorio Fogata, rama `claude/project-thread-03eukj`) y manda sobre ellos.
Lo marcado con **(P)** es una propuesta de Claude que el usuario no ha confirmado.

## 1. Qué cambia respecto a Fogata

- Sobra: acceso con token, segunda aplicación instalable, otro dominio, la API de `/api/reuniones/` y copiar el diseño.
- Se mantiene: el código en un módulo separado y con capas, las tablas propias y el filtro de lo pedagógico en un solo sitio.
- Cambia: tres pantallas en el menú (antes Inicio, Reuniones y Reunión actual), los puntos en espera a la vista y la revisión de
  tareas dentro de la reunión.

## 2. Palabras

| Término | Significado |
|---|---|
| Apartado | Bloque de puntos: una comisión, Campamentos, Secciones, Otros… No es una sección (Colonia, Manada…) |
| Punto | Tema que se trata en la reunión |
| Punto en espera | Punto sin reunión: apuntado antes de que haya fecha, o aplazado |
| Punto pedagógico | Punto que solo ven los monitores |
| Encargado | Monitor que lleva una reunión concreta. Se elige al entrar y no es un cargo |
| Actas | Cargo (ya existe, comisión Secretaría) de quienes toman y revisan el acta |

## 3. Quién puede qué

| Permiso | Para qué | Administrador | Monitor | Comité | Actas |
|---|---|:-:|:-:|:-:|:-:|
| `reuniones.participar` | Ver, poner puntos, responder y votar | ✓ | ✓ | ✓ | |
| `reuniones.ver_pedagogicos` | Ver y escribir puntos pedagógicos | ✓ | ✓ | | |
| `reuniones.gestionar` | Crear reuniones, editar los apartados de cada una y ser encargado (los que salen siempre, en Configuración, E-75) | ✓ | ✓ | | |
| `reuniones.revisar_actas` | Revisar y archivar el acta | ✓ | | | ✓ |
| `reuniones.borrar` | Borrar reuniones pasadas con sus puntos, tareas y actas (E-75) | ✓ | | | |

- El tutor no tiene ninguno: ni ve el bloque ni pasa del servidor.
- Archivar exige además `reuniones.ver_pedagogicos`, porque el acta de monitores lo contiene todo.
- **Pedagógicos:** quien no tiene el permiso no recibe nada de ellos: título, respuestas, adjuntos, encuestas, tareas, avisos ni
  huecos en la numeración. Pedirlos por su identificador da 404, igual que si no existieran.

## 4. Las tres pantallas

Bloque «Reuniones» del menú, con su título, como los de las comisiones. No depende de ninguna comisión: es un grupo fijo. En el
móvil sale en «Más» (P).

### 4.1 Reunión

| Momento | Qué se ve |
|---|---|
| No hay reunión creada | «No hay ninguna reunión convocada», «Crear reunión» (monitores), los puntos en espera y las tareas por revisar |
| Creada | Fecha, hora, lugar, tareas por revisar y puntos por apartados. Se añaden puntos y se responde |
| En marcha | Lo mismo, para tachar, mover y escribir el acta |
| Terminada, sin revisar | Aviso «Acta por revisar» para Actas. Debajo, la siguiente reunión o los puntos en espera |

- Cualquiera con `reuniones.participar` apunta puntos en cualquier momento, haya o no reunión.
- Una reunión nueva propone el próximo día habitual libre, con la hora y el lugar habituales (Configuración, E-73). También se crea desde
  el calendario, eligiendo «Reunión de kraal» como tipo de evento.
- Al crear una reunión entran solos los puntos en espera. Se puede tener más de una creada: «Reunión» enseña la más próxima (P).
- Con las flechas de los lados, o con el dedo, se pasa a las reuniones pasadas y futuras (E-74).
- Todos los puntos seguidos, uno debajo de otro, con un índice estrecho a la izquierda: título y quién lo ha puesto. En el móvil el
  índice va encima, plegado (E-75).

### 4.2 Puntos y 4.3 Actas

Archivos con el aspecto de la galería: ronda y, dentro, una tarjeta por reunión con su fecha.
- **Puntos:** los puntos tal como estaban al empezar la reunión.
- Las dos tienen buscador. La última ronda sale abierta y las demás, plegadas.
- **Actas:** las actas archivadas, en PDF. Archiva quien tiene el permiso de las actas y ve lo pedagógico. Una corrección crea una versión nueva y conserva la anterior (P).
- Cada persona ve su versión: la de monitores, completa, o la del comité, sin lo pedagógico y sin decir que falte algo.

## 5. Vida de una reunión

`abierta → en curso → por revisar → archivada`

- Papeles al entrar: encargado (solo uno a la vez; otro monitor puede relevarlo con un aviso), acta o participante. Para mirar no hace falta entrar (E-73).
- Toma el acta quien tenga el permiso de las actas (Actas y administrador). Mientras nadie con él la esté tomando puede hacerlo un
  monitor, y si no la toma nadie, la escribe el encargado.
- Entrar con la reunión en curso cuenta como asistencia. El encargado corrige la lista.
- Los puntos se **tachan** o se **mueven** a la próxima reunión; si no existe, a la espera. Al mover un punto conserva autor,
  apartado, respuestas y de qué reunión viene.
- Al terminar se avisa de los puntos sin tachar y se propone moverlos.
- Las respuestas previas se cambian hasta que empieza la reunión y salen en el acta.

## 6. Tareas y su revisión

- Salen de un punto y se asignan a personas o a cargos del grupo, los adicionales de cada comisión (E-75). Para un cargo, la ve quien lo tenga en cada momento.
- **Fecha límite:** «para la próxima reunión» (lo normal) o un día concreto.
- **Se revisan en la primera reunión que se celebre en su fecha o después.** Si vence el 10 y hay reunión el 14, sale el 14. Con
  «para la próxima reunión», en la siguiente a la que la creó. Si no hay reunión creada, esperan en la pantalla Reunión.
- Van en un apartado propio, el primero: «Tareas por revisar». Cada una dice qué, quién y de qué punto viene.
- Se pregunta qué tal ha ido, se escribe en su acta y se elige: **hecha**, **sigue pendiente** (próxima reunión u otra fecha) o
  **ya no hace falta**.
- Las que ya estén marcadas como hechas salen en una lista corta, para comentarlas (P). Al terminar la reunión quedan revisadas.
- Las crea y las revisa el encargado o quien toma el acta, con la reunión en curso (P).
- El resultado queda en el acta. Las de puntos pedagógicos no le llegan al comité, tampoco a través de un cargo.
- Las pendientes de cada persona salen en su inicio (web y móvil) y se pueden marcar como hechas allí.
- **Como puntos (E-81):** cada tarea por revisar es un punto, el primero de la reunión: se responde antes y tiene acta, conclusión, encuestas,
  archivos y tareas nuevas. En lugar de marcarlo como tratado se elige hecha, sigue pendiente o ya no hace falta. Si se ha hablado de ella sin
  elegir, sigue pendiente. Al volver a salir conserva las respuestas y los archivos; el acta empieza vacía.
- **Rastro (E-80):** cada tarea lleva al acta de la que sale. Al revisarla se puede poner otra que sigue a esa, del mismo punto. «Historial» enseña
  la cadena entera, con lo que se dijo en cada reunión.

## 6 bis. Archivos y encuestas (E-69)

- **Archivos y enlaces:** los pone y los quita quien puede editar el punto. PDF, JPG, PNG y WebP, con el tamaño máximo de Configuración;
  hasta 10 por punto. Van con él si cambia de reunión.
- **Encuestas:** las lanza y las cierra el encargado, con la reunión en curso. Vota quien participa en ella. De una o varias opciones.
  El voto se envía al marcar; en las anónimas se confirma antes (E-78).
  - Con nombres: se ve quién vota, y cada uno puede cambiar su voto hasta que se cierra.
  - Anónima: se guarda quién ha votado y, aparte, cuántos votos lleva cada opción. El voto no se cambia y el resultado sale al cerrarla.
  - Al terminar la reunión se cierran todas. No se vuelven a abrir.
- El resultado y la lista de archivos salen en el acta. Lo de un punto pedagógico, solo en la de monitores.
- Límite del anonimato: quien administre el servidor podría deducir un voto con los registros internos de MySQL, y si todos votan lo
  mismo se sabe lo que ha votado cada uno.

## 7. Cómo se programa

- `public/api/reuniones.php` como entrada y `server/reuniones/` con tres capas: controlador (petición y respuesta), servicio (reglas y
  transacciones) y repositorio (SQL con consultas preparadas). Cada acción declara su permiso; sin él, se rechaza.
- El filtro de lo pedagógico está en los repositorios: todo método que lea puntos, o algo que cuelgue de ellos, recibe quién pregunta.
- La sesión es la de Ingeriar. Cliente: capa de datos en `public/nucleo/datos/reuniones.js`, vista de ordenador en
  `public/nucleo/` y pantallas del móvil en `public/movil/`.
- Tablas con el prefijo `reuniones_`. `puntos` va separada de `pasos` (cada paso de un punto por una reunión), así moverlo no lo duplica.
  Los usuarios se enlazan por `id` y se guarda también su nombre, para que las actas lo conserven si se borra la cuenta.
- **Una reunión no se guarda como evento:** un evento sin secciones es para todos y lo verían las familias. El calendario la muestra
  aparte, solo a quien puede verla.
- **En directo (E-72):** `server/directo/servidor.py` reparte por WebSocket los cambios y lo que se escribe.
  - Se entra con un pase firmado por PHP (HMAC, 60 segundos para usarlo; hay que renovarlo antes de 10 minutos) que dice quién es, qué ve y quién escribe.
  - PHP avisa por un puerto interno después de guardar cada cambio. A quien no ve lo pedagógico no le llega ni que ha habido un cambio.
  - El acta y la conclusión viajan como operaciones (dejar, insertar, borrar). Si dos llegan a la vez, cada una se adapta a la otra
    (transformación de operaciones: `texto.py` y `operacionesTexto.js`). El servidor en directo pide a PHP que guarde 1,5 segundos después.
  - Tras un corte, el navegador pide solo los cambios que se ha perdido y vuelve a poner los suyos encima.
- **Sin directo**, la pantalla pregunta cada 3 segundos si algo ha cambiado (cada 15 si la reunión no ha empezado). Título, explicación,
  acta y conclusión llevan revisión: si dos personas cambian lo mismo, se enseñan los dos textos y no se pierde ninguno.
- **Sin conexión (E-71):** se puede leer la próxima reunión, y lo escrito en el acta se queda en el dispositivo hasta que se envía. Ver `PWA.md`,
  apartados 2.2.1 y 2.3 (avisos).
- **Interruptor** «Reuniones» en Configuración, apagado de fábrica: sin él no hay menú y el servidor rechaza las rutas. Permite
  fusionar por partes sin que el grupo vea algo a medias, y dejarlo fuera si no da tiempo.

## 8. Por decidir

1. ~~Cuánto tiempo se guardan las reuniones.~~ Decidido el 2026-12-27: lo mismo que las rondas (E-68). **Sigue pendiente el plazo de las
   actas**: por ahora no se borran.
2. ~~PDF: generador propio en PHP o una librería.~~ Decidido el 2026-12-27: en el servidor, con la librería FPDF (E-67).
3. Si el nombre visible es «Reuniones» o «Fogata».
4. Si hacen falta el cronómetro y el turno de palabra (E-70).
5. ~~Si un voto anónimo puede no cambiarse una vez enviado.~~ Hecho así en E-69 el 2026-12-27: es lo que permite no guardar quién votó qué.
