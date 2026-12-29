<?php

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../data/almacenamiento.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../dominio/Educando.php';
require_once __DIR__ . '/../dominio/VistaPrevia.php';
require_once __DIR__ . '/../dominio/Evento.php';
require_once __DIR__ . '/../dominio/Usuario.php';
require_once __DIR__ . '/../dominio/PermisoEducando.php';
require_once __DIR__ . '/../dominio/ContrasenaUsuario.php';
require_once __DIR__ . '/../dominio/Avisos.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/../reuniones/ServicioReuniones.php';

// E-34: colores de la pañoleta del grupo si la configuración aún no los tiene.
const COLORES_PANOLETA_POR_DEFECTO = ['#d32f2f', '#bbdefb'];

$db = obtenerConexion();
$ruta = $_GET['ruta'] ?? '';

// Rendimiento (2026-12-09): la respuesta se guarda durante la petición. Antes se consultaba
// information_schema (lento) una vez por educando al calcular su sección.
function tablaExiste(PDO $db, string $tabla): bool
{
    static $existentes = [];
    if (!array_key_exists($tabla, $existentes)) {
        $stmt = $db->prepare(
            'SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
        );
        $stmt->execute([$tabla]);
        $existentes[$tabla] = (bool) $stmt->fetchColumn();
    }
    return $existentes[$tabla];
}
// Usuario con sus cargos y permisos recargados de la base de datos (E-13).
$usuario = exigirUsuario($db);


function identificadorValido(string $identificador): bool
{
    return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identificador) === 1;
}

function comprobarTabla(PDO $db, string $tabla): void
{
    if (!identificadorValido($tabla)) {
        responder(['error' => texto('errores.comun.tabla_no_valida')]);
    }

    $stmt = $db->prepare(
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$tabla]);
    if (!$stmt->fetchColumn()) {
        responder(['error' => texto('errores.comun.tabla_no_existe')]);
    }
}

function catalogos(PDO $db, bool $soloActivos = false): array
{
    $filtro = $soloActivos ? ' WHERE activo = 1' : '';
    // E-18: color, horario y plazo de respuesta. Sin la migración, se devuelven vacíos.
    $migrada = (bool) $db->query("SHOW COLUMNS FROM tipos_evento LIKE 'color'")->fetchColumn();
    $tipos = $db->query(
        'SELECT codigo, nombre, ' . ($migrada
            ? "color, TIME_FORMAT(hora_inicio, '%H:%i') AS hora_inicio, TIME_FORMAT(hora_fin, '%H:%i') AS hora_fin, apertura_dias, cierre_horas"
            : 'NULL AS color, NULL AS hora_inicio, NULL AS hora_fin, NULL AS apertura_dias, NULL AS cierre_horas')
        . ', activo, orden FROM tipos_evento' . $filtro . ' ORDER BY orden, nombre'
    )->fetchAll();
    $secciones = $db->query(
        'SELECT codigo, nombre, ' . ($migrada ? 'color' : 'NULL AS color')
        . ', edad_minima, edad_maxima, activo, orden FROM secciones' . $filtro . ' ORDER BY orden, nombre'
    )->fetchAll();
    $categoriasFactura = $db->query(
        'SELECT codigo, nombre, activo, orden FROM categorias_factura' .
        $filtro . ' ORDER BY orden, nombre'
    )->fetchAll();
    return [
        'tipos_evento' => $tipos,
        'secciones' => $secciones,
        'categorias_factura' => $categoriasFactura
    ];
}

// El catálogo de secciones se lee una sola vez por petición (antes, una vez por educando).
function seccionEducando(PDO $db, ?string $nacimiento): ?string
{
    static $secciones = null;
    if ($secciones === null) {
        try {
            $secciones = tablaExiste($db, 'secciones')
                ? $db->query(
                    'SELECT codigo, edad_minima, edad_maxima FROM secciones
                     WHERE activo = 1 ORDER BY orden, nombre'
                )->fetchAll()
                : false;
        } catch (PDOException) {
            $secciones = false;
        }
    }
    return $secciones === false
        ? seccionDeEducando($nacimiento)
        : seccionDeEducandoConCatalogo($nacimiento, $secciones);
}

// E-21: ¿se ofrece la autorización de ausencia? Solo si existe la tabla y el documento por
// actividad está activo en el catálogo (el administrador puede desactivarlo).
function ausenciaDisponible(PDO $db): bool
{
    return tablaExiste($db, 'ausencias_evento') && (bool) $db->query(
        "SELECT activo FROM documentos_base WHERE codigo = 'autorizacion_ausencia' AND tipo = 'actividad'"
    )->fetchColumn();
}

// E-21: autorizaciones de ausencia de un evento: [id_educando] = estado y observaciones.
function ausenciasDeEvento(PDO $db, int $eventoId): array
{
    if (!tablaExiste($db, 'ausencias_evento')) {
        return [];
    }
    $stmt = $db->prepare('SELECT id_educando, estado, observaciones FROM ausencias_evento WHERE id_evento = ?');
    $stmt->execute([$eventoId]);
    $ausencias = [];
    foreach ($stmt->fetchAll() as $fila) {
        $ausencias[(int) $fila['id_educando']] = $fila;
    }
    return $ausencias;
}

// Estado de la asistencia de un evento (dashboard y vista de asistencia del evento, E-22):
// para cada educando activo de las secciones convocadas, su respuesta y, si el evento lleva
// circular, si la ha entregado. Devuelve el recuento por sección y tramo (para la gráfica),
// los nombres de cada tramo y una fila por educando (para la tabla).
function estadoAsistenciaEvento(PDO $db, array $evento, array $convocatorias): array
{
    $conCircular = (bool) $evento['circular'];
    $educandos = $db->query(
        'SELECT id, nombre, apellidos, naz FROM educandos WHERE fecha_baja IS NULL
         ORDER BY apellidos, nombre'
    )->fetchAll();
    $respuestas = [];
    $stmt = $db->prepare(
        'SELECT id_educando, estado, archivo_entrega, estado_circular, observaciones_circular
         FROM educandos_asistencias WHERE id_evento = ?'
    );
    $stmt->execute([$evento['id']]);
    foreach ($stmt->fetchAll() as $respuesta) {
        $respuestas[(int) $respuesta['id_educando']] = $respuesta;
    }
    $ausencias = ausenciasDeEvento($db, (int) $evento['id']);
    $secciones = [];
    $detalle = [];
    $filas = [];
    foreach ($educandos as $educando) {
        $seccion = seccionEducando($db, $educando['naz'] ?? null) ?: 'sin_seccion';
        if ($convocatorias && !in_array($seccion, $convocatorias, true)) {
            continue;
        }
        $respuesta = $respuestas[(int) $educando['id']] ?? null;
        $estado = $respuesta['estado'] ?? 'pendiente';
        $entregada = $conCircular && $estado === 'si' ? (bool) $respuesta['archivo_entrega'] : null;
        // Tramos (2026-11-17): asiste y ha entregado la circular, asiste sin entregarla, no ha
        // respondido y no asiste. Sin circular, todos los que asisten cuentan como «asiste_entregada».
        $grupo = match (true) {
            $estado === 'no' => 'no',
            $estado === 'si' && $entregada === false => 'asiste_sin_circular',
            $estado === 'si' => 'asiste_entregada',
            default => 'pendiente',
        };
        $secciones[$seccion] ??= ['asiste_entregada' => 0, 'asiste_sin_circular' => 0, 'pendiente' => 0, 'no' => 0];
        $secciones[$seccion][$grupo]++;
        $detalle[$seccion][$grupo][] = trim($educando['nombre'] . ' ' . $educando['apellidos']);
        // E-22 (parte 2): estado de la circular para la tabla: null (no hace falta),
        // falta, pendiente (por revisar), revisado o corregir.
        $circular = match (true) {
            $entregada === null => null,
            $entregada === false => 'falta',
            default => $respuesta['estado_circular'],
        };
        $filas[] = [
            'id' => (int) $educando['id'],
            'nombre' => $educando['nombre'],
            'apellidos' => $educando['apellidos'],
            'seccion' => $seccion,
            'asistencia' => $estado,
            'circular_entregada' => $entregada,
            'circular' => $circular,
            'observaciones_circular' => $circular === 'corregir' ? $respuesta['observaciones_circular'] : null,
            // E-21: autorización de ausencia (opcional): null si no asiste o no la ha entregado.
            // Si deja de asistir se conserva, pero no se muestra.
            'ausencia' => $estado === 'si' ? ($ausencias[(int) $educando['id']]['estado'] ?? null) : null,
            'observaciones_ausencia' => $estado === 'si' && ($ausencias[(int) $educando['id']]['estado'] ?? '') === 'corregir'
                ? $ausencias[(int) $educando['id']]['observaciones'] : null,
        ];
    }
    return ['secciones' => $secciones, 'detalle' => $detalle, 'educandos' => $filas];
}

function obtenerColumnas(PDO $db, string $tabla): array
{
    comprobarTabla($db, $tabla);
    $stmt = $db->prepare(
        'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, COLUMN_KEY, IS_NULLABLE,
                COLUMN_DEFAULT, ORDINAL_POSITION
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         ORDER BY ORDINAL_POSITION'
    );
    $stmt->execute([$tabla]);
    $columnas = [];

    foreach ($stmt->fetchAll() as $fila) {
        $opciones = [];
        if (str_starts_with(strtolower($fila['COLUMN_TYPE']), 'enum(')) {
            preg_match_all("/'((?:''|[^'])*)'/", $fila['COLUMN_TYPE'], $valores);
            $opciones = array_map(
                fn(string $valor): string => str_replace("''", "'", $valor),
                $valores[1]
            );
        }
        if ($tabla === 'eventos' && $fila['COLUMN_NAME'] === 'tipo'
            && tablaExiste($db, 'tipos_evento')) {
            $opciones = $db->query(
                'SELECT codigo FROM tipos_evento WHERE activo = 1
                 ORDER BY orden, nombre'
            )->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($tabla === 'facturas' && $fila['COLUMN_NAME'] === 'categoria'
            && tablaExiste($db, 'categorias_factura')) {
            $opciones = $db->query(
                'SELECT codigo FROM categorias_factura WHERE activo = 1
                 ORDER BY orden, nombre'
            )->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($tabla === 'facturas' && $fila['COLUMN_NAME'] === 'estado') {
            $opciones = ['pendiente', 'revisada', 'pagada'];
        }

        $relacion = null;
        $relacionStmt = $db->prepare(
            'SELECT REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL'
        );
        $relacionStmt->execute([$tabla, $fila['COLUMN_NAME']]);
        $referencia = $relacionStmt->fetch();
        if ($referencia) {
            $relacion = [
                'tabla' => $referencia['REFERENCED_TABLE_NAME'],
                'campo_valor' => $referencia['REFERENCED_COLUMN_NAME'],
            ];
        }
        if (!$relacion) {
            $relacionesConvencionales = [
                'facturas.responsable_id' => ['tabla' => 'usuarios', 'campo_valor' => 'id'],
                'eventos.id_responsable' => ['tabla' => 'usuarios', 'campo_valor' => 'id'],
                'usuarios_educandos.id_usuario' => ['tabla' => 'usuarios', 'campo_valor' => 'id'],
                'usuarios_educandos.id_educando' => ['tabla' => 'educandos', 'campo_valor' => 'id'],
            ];
            $relacion = $relacionesConvencionales[$tabla . '.' . $fila['COLUMN_NAME']]
                ?? null;
        }

        // La contraseña nunca se envía al cliente: el formulario la trata como
        // un campo de contraseña vacío y la tabla no la muestra.
        $esContrasena = $tabla === 'usuarios' && $fila['COLUMN_NAME'] === 'contraseña';

        $columnas[] = [
            'name' => $fila['COLUMN_NAME'],
            'type' => strtoupper($fila['DATA_TYPE']),
            'pk' => $fila['COLUMN_KEY'] === 'PRI' ? 1 : 0,
            'tipo_formulario' => $esContrasena
                ? 'PASSWORD'
                : ($opciones
                ? 'ENUM'
                : (strtolower($fila['COLUMN_TYPE']) === 'tinyint(1)'
                    ? 'BOOLEAN'
                    : strtoupper($fila['DATA_TYPE']))),
            'required' => $fila['IS_NULLABLE'] === 'NO',
            'defaultValue' => $esContrasena ? null : $fila['COLUMN_DEFAULT'],
            'options' => $opciones,
            'relation' => $relacion,
        ];
    }
    return $columnas;
}

// Permisos necesarios para cada tabla de la API genérica (E-13). Basta con uno de la lista.
// «menu»: permisos para que la tabla aparezca en el menú (si no se indica, los de lectura).
// «borrado»: permisos para borrar (si no se indica, los de escritura).
// Las tablas que no están aquí solo las maneja quien tiene configuracion.gestionar.
const PERMISOS_TABLAS = [
    'usuarios' => [
        'lectura' => ['usuarios.ver', 'usuarios.gestionar'],
        'escritura' => ['usuarios.gestionar'],
        // E-87: el monitor entra a ver a las familias y al comité (parámetro familias=1).
        'menu' => ['usuarios.ver', 'usuarios.gestionar'],
    ],
    'usuarios_educandos' => [
        'lectura' => ['usuarios.gestionar'],
        'escritura' => ['usuarios.gestionar'],
    ],
    'educandos' => [
        'lectura' => ['educandos.ver_todos', 'educandos.ver_propios'],
        'escritura' => ['educandos.gestionar'],
    ],
    'eventos' => [
        'lectura' => ['eventos.ver'],
        'escritura' => ['eventos.gestionar'],
        'menu' => ['eventos.gestionar'],
    ],
    'educandos_asistencias' => [
        'lectura' => ['asistencia.ver_todas'],
        'escritura' => ['asistencia.gestionar'],
    ],
    // Las facturas se escriben solo desde api/facturas.php (E-05); aquí, solo lectura.
    'facturas' => [
        'lectura' => ['facturas.ver_todas', 'facturas.subir_propias'],
        'escritura' => [],
        'menu' => [],
    ],
    // El registro de accesos solo lo escribe el servidor: nadie lo edita ni lo borra.
    'registro_accesos' => [
        'lectura' => ['registro.ver'],
        'escritura' => [],
    ],
    // E-37: la política publicada y sus aceptaciones no se modifican nunca desde aquí; se
    // escriben solo en api/privacidad.php.
    'politicas_privacidad' => [
        'lectura' => ['configuracion.gestionar'],
        'escritura' => [],
    ],
    'politicas_aceptaciones' => [
        'lectura' => ['configuracion.gestionar'],
        'escritura' => [],
    ],
    // E-41 (parte 2): el álbum guarda el hash de su contraseña. Solo se maneja desde api/album.php.
    'galeria_album' => [
        'lectura' => [],
        'escritura' => [],
    ],
    'galeria_album_intentos' => [
        'lectura' => [],
        'escritura' => [],
    ],
    // E-94: solo los usa api/login.php.
    'login_intentos' => ['lectura' => [], 'escritura' => []],
    // E-63: las reuniones solo se manejan desde api/reuniones.php, que filtra lo pedagógico.
    'reuniones' => ['lectura' => [], 'escritura' => []],
    'reuniones_apartados' => ['lectura' => [], 'escritura' => []],
    'reuniones_apartados_quitados' => ['lectura' => [], 'escritura' => []],
    'reuniones_puntos' => ['lectura' => [], 'escritura' => []],
    'reuniones_pasos' => ['lectura' => [], 'escritura' => []],
    'reuniones_respuestas' => ['lectura' => [], 'escritura' => []],
    'reuniones_asistencia' => ['lectura' => [], 'escritura' => []],
    'reuniones_respuestas_inicio' => ['lectura' => [], 'escritura' => []],
    'reuniones_tareas' => ['lectura' => [], 'escritura' => []],
    'reuniones_tareas_para' => ['lectura' => [], 'escritura' => []],
    'reuniones_tareas_revisiones' => ['lectura' => [], 'escritura' => []],
    'reuniones_actas' => ['lectura' => [], 'escritura' => []],
    'reuniones_adjuntos' => ['lectura' => [], 'escritura' => []],
    'reuniones_encuestas' => ['lectura' => [], 'escritura' => []],
    'reuniones_encuestas_opciones' => ['lectura' => [], 'escritura' => []],
    'reuniones_encuestas_votantes' => ['lectura' => [], 'escritura' => []],
    'reuniones_encuestas_votos' => ['lectura' => [], 'escritura' => []],
];

function permisosTabla(string $tabla, string $operacion): array
{
    $definicion = PERMISOS_TABLAS[$tabla] ?? null;
    if ($definicion === null) {
        return ['configuracion.gestionar'];
    }
    return $definicion[$operacion]
        ?? ($operacion === 'borrado' ? $definicion['escritura'] : $definicion['lectura']);
}

// E-29 (parte 2): comisión de cada entrada del menú si el grupo no ha guardado otra
// (decisión del usuario, 2026-12-24; Documentación, E-90). El resto, sin comisión.
const COMISIONES_MENU_POR_DEFECTO = ['documentacion' => 'secretaria', 'facturas' => 'tesoreria', 'inventario' => 'intendencia'];

// E-29 (parte 2): permisos que dan acceso a las vistas del menú que no son tablas (los mismos
// que mira codigo.js al crear sus enlaces). null = las ve todo el mundo.
const PERMISOS_VISTAS_MENU = [
    'dashboard' => null,
    'calendario' => null,
    'galeria' => null,
    'inventario' => ['inventario.gestionar'],
    'facturas' => ['facturas.subir_propias', 'facturas.ver_todas'],
    // E-89
    'documentacion' => ['documentos.ver_todos'],
];

// E-62: bloque fijo «Reuniones» del menú. No es de ninguna comisión. Su código empieza por «_»,
// que no admiten los de las comisiones, para que no puedan coincidir.
const GRUPO_MENU_REUNIONES = '_reuniones';
const ENTRADAS_MENU_REUNIONES = ['reunion', 'puntos', 'actas'];

// E-87: bloque fijo «Aplicación», el último del menú: lo que es de la aplicación y no del día a
// día del grupo. Sus entradas tampoco pueden estar en una comisión.
const GRUPO_MENU_APLICACION = '_aplicacion';
const ENTRADAS_MENU_APLICACION = ['usuarios', 'registro_accesos'];

// E-29 (parte 2): ¿ve el cargo «tutor» esta entrada del menú? Solo las que no ve se pueden
// agrupar en una comisión (decisión del usuario: las comisiones son cosa de monitores y comité).
// El tutor no puede tener cargos adicionales (E-42), así que bastan los permisos de su cargo.
function entradaMenuVisibleParaTutor(PDO $db, string $clave): bool
{
    static $permisosTutor = null;
    if ($permisosTutor === null) {
        $permisosTutor = $db->query(
            "SELECT rp.codigo_permiso FROM roles_permisos rp
             JOIN roles r ON r.codigo = rp.codigo_rol AND r.activo = 1
             WHERE rp.codigo_rol = 'tutor'"
        )->fetchAll(PDO::FETCH_COLUMN);
    }
    $permisos = array_key_exists($clave, PERMISOS_VISTAS_MENU)
        ? PERMISOS_VISTAS_MENU[$clave]
        : permisosTabla($clave, 'menu');
    return $permisos === null || array_intersect($permisos, $permisosTutor) !== [];
}

// E-29 (parte 2): comisión de cada entrada del menú (la guardada o, si no hay, la de por defecto).
function comisionesMenu(array $configuracion): array
{
    $guardadas = $configuracion['comisiones_menu'] ?? null;
    // E-87: una asignación antigua de Usuarios o del registro a una comisión ya no cuenta.
    return array_diff_key(
        is_array($guardadas) ? $guardadas : COMISIONES_MENU_POR_DEFECTO,
        array_flip(ENTRADAS_MENU_APLICACION)
    );
}

// E-91: orden de los bloques del menú: el guardado en Configuración y, sin él, las comisiones en su
// orden, Reuniones y Aplicación. Un bloque que no esté en lo guardado (una comisión nueva) se pone
// detrás del que lo precede en ese orden. $comisiones: códigos de todas, en su orden.
function ordenGruposMenu(array $configuracion, array $comisiones): array
{
    $naturales = [...$comisiones, GRUPO_MENU_REUNIONES, GRUPO_MENU_APLICACION];
    $guardados = $configuracion['orden_grupos_menu'] ?? [];
    $orden = array_values(array_intersect(is_array($guardados) ? $guardados : [], $naturales));
    foreach ($naturales as $indice => $codigo) {
        if (!in_array($codigo, $orden, true)) {
            $anterior = $indice > 0 ? array_search($naturales[$indice - 1], $orden, true) : false;
            array_splice($orden, $anterior === false ? 0 : $anterior + 1, 0, [$codigo]);
        }
    }
    return $orden;
}

function exigirPermisoTabla(array $usuario, string $tabla, string $operacion): void
{
    if (!tieneAlgunPermiso(permisosTabla($tabla, $operacion))) {
        responder(['error' => $tabla === 'registro_accesos' && $operacion !== 'lectura'
            ? texto('errores.registro.no_modificable')
            : texto('errores.comun.sin_permisos')], 403);
    }
}

// E-95: la base rechaza un dato que ha escrito el usuario (repetido, demasiado largo, no válido o en
// uso): se le dice cuál, con el nombre de la columna en «campo». Lo demás es un error del servidor.
// Se mira el rechazo y no se pregunta antes: dos personas pueden guardar lo mismo a la vez.
function responderDatoRechazado(PDO $db, PDOException $error): never
{
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $clave = match ((int) ($error->errorInfo[1] ?? 0)) {
        1062 => 'dato_repetido',
        1406 => 'dato_largo',
        1048, 1264, 1292, 1366 => 'dato_no_valido',
        1451 => 'dato_en_uso',
        default => throw $error,
    };
    // «…for key 'usuarios.email'» o «…for column 'telefono' at row 1».
    $campo = preg_match("/(?:for key '(?:\\w+\\.)?|column '|Column ')([^'.]+)'/u", $error->getMessage(), $partes) === 1
        ? $partes[1] : null;
    if ($clave === 'dato_repetido' && in_array($campo, ['email', 'telefono'], true)) {
        $clave = $campo . '_repetido';
    }
    responder(['error' => texto('errores.tablas.' . $clave), 'campo' => $campo], 400);
}

switch ($ruta) {
    case 'usuario_actual':
        responder(['usuario' => $usuario]);

    // E-19: avisos del usuario (los tipos que le permiten sus permisos y tiene activados).
    case 'avisos':
        responder(['avisos' => (new Avisos($db, (int) $usuario['id'], $usuario['permisos'] ?? []))->calcular()]);

    case 'dashboard':
        $consultar = function (string $sql, array $parametros = []) use ($db): array {
            $stmt = $db->prepare($sql);
            $stmt->execute($parametros);
            return $stmt->fetch() ?: [];
        };
        $consultarTodos = function (string $sql, array $parametros = []) use ($db): array {
            $stmt = $db->prepare($sql);
            $stmt->execute($parametros);
            return $stmt->fetchAll();
        };

        $datos = [
            'rol' => $usuario['rol_basico'],
        ];
        $eventosDashboard = $consultarTodos(
            "SELECT id, nombre, fecha_inicio, fecha_fin, tipo, lugar, circular
             FROM eventos
             WHERE fecha_fin >= NOW()
             ORDER BY fecha_inicio"
        );
        $convocatoriasDashboard = tablaExiste($db, 'eventos_secciones')
            ? Evento::convocatoriasDeTodos($db)
            : [];
        // Quien no ve todos los educandos (el tutor) solo ve lo que afecta a los suyos.
        $soloPropios = !tienePermiso('educandos.ver_todos');
        $seccionesUsuario = [];
        if ($soloPropios) {
            foreach (Educando::deTutor($db, $usuario['id']) as $educando) {
                $seccion = seccionEducando($db, $educando->nacimiento);
                if ($seccion) {
                    $seccionesUsuario[] = $seccion;
                }
            }
        }
        $eventoConvoca = function (array $evento) use (
            $soloPropios, $seccionesUsuario, $convocatoriasDashboard
        ): bool {
            return !$soloPropios || Evento::convocaA(
                $convocatoriasDashboard[(int) $evento['id']] ?? [],
                $seccionesUsuario
            );
        };
        $eventosVisibles = array_values(array_filter(
            $eventosDashboard,
            $eventoConvoca
        ));
        // Resumen (2026-11-17): próximo sábado, próxima acampada, próximo evento de otro
        // tipo y cumpleaños de la semana (de domingo a sábado).
        $sabadosProximos = array_values(array_filter(
            $eventosVisibles,
            fn($evento): bool => $evento['tipo'] === 'sabado'
        ));
        $esAcampada = fn(array $evento): bool => in_array(
            strtolower($evento['tipo']),
            ['campamento', 'acampada'],
            true
        );
        $acampadas = array_values(array_filter($eventosVisibles, $esAcampada));
        $otros = array_values(array_filter(
            $eventosVisibles,
            fn($evento): bool => $evento['tipo'] !== 'sabado' && !$esAcampada($evento)
        ));

        // Semana de domingo a sábado: date('w') es 0 el domingo.
        $domingo = (new DateTimeImmutable('today'))->modify('-' . date('w') . ' days');
        $diasSemana = [];
        for ($dia = 0; $dia < 7; $dia++) {
            $fecha = $domingo->modify("+{$dia} days");
            $diasSemana[$fecha->format('m-d')] = $fecha;
        }
        // Los cumpleaños no se muestran a los tutores (decisión del usuario, 2026-11-17):
        // para ellos se envía null y la tarjeta no aparece.
        $educandosCumple = $soloPropios ? [] : $consultarTodos(
            'SELECT nombre, apellidos, naz FROM educandos WHERE naz IS NOT NULL AND fecha_baja IS NULL'
        );
        $cumples = [];
        foreach ($educandosCumple as $educando) {
            $nacimiento = new DateTimeImmutable($educando['naz']);
            $dia = $diasSemana[$nacimiento->format('m-d')] ?? null;
            if ($dia) {
                $cumples[] = [
                    'nombre' => $educando['nombre'] . ' ' . $educando['apellidos'],
                    'fecha' => $dia->format('Y-m-d'),
                    'edad' => (int) $dia->format('Y') - (int) $nacimiento->format('Y'),
                ];
            }
        }
        usort($cumples, fn($a, $b) => strcmp($a['fecha'], $b['fecha']));
        if ($soloPropios) {
            $cumples = null;
        }
        $datos['resumen'] = [
            'proximo_sabado' => $sabadosProximos[0] ?? null,
            'proxima_acampada' => $acampadas[0] ?? null,
            'proximo_otro' => $otros[0] ?? null,
            'cumpleanos' => $cumples,
            'semana_desde' => $domingo->format('Y-m-d'),
            'semana_hasta' => $domingo->modify('+6 days')->format('Y-m-d'),
        ];
        // Mini calendario: los eventos de los próximos tres meses. E-93: contados desde hoy; antes
        // eran los del trimestre natural y sus últimos días salía vacío.
        $finCalendario = (new DateTimeImmutable('today'))->modify('+3 months')->format('Y-m-d');
        $datos['mini_calendario'] = array_map(
            fn($evento): array => [
                'fecha' => substr($evento['fecha_inicio'], 0, 10),
                'nombre' => $evento['nombre'],
                // E-50: el cliente pinta la franja con el color del tipo
                'tipo' => $evento['tipo'],
            ],
            array_values(array_filter(
                $eventosVisibles,
                fn($evento): bool => substr($evento['fecha_inicio'], 0, 10) <= $finCalendario
            ))
        );
        // Bloques del dashboard según los permisos (E-13). Con varios cargos se suman los
        // bloques de cada uno.
        if (tienePermiso('asistencia.ver_todas')) {
            // E-39: asistencia de los cinco próximos eventos de cualquier tipo (antes, solo
            // del próximo sábado). El cliente pasa de uno a otro con las flechas.
            $datos['asistencias_eventos'] = array_map(function (array $evento) use ($db, $convocatoriasDashboard): array {
                $evento['circular'] = (bool) $evento['circular'];
                // Misma cuenta que la vista de asistencia del evento (E-22).
                $estado = estadoAsistenciaEvento($db, $evento, $convocatoriasDashboard[(int) $evento['id']] ?? []);
                return [
                    'evento' => $evento,
                    'secciones' => $estado['secciones'],
                    // Nombres de cada tramo por sección, para la vista ampliada de una sección.
                    'detalle' => $estado['detalle'],
                ];
            }, array_slice($eventosVisibles, 0, 5));
        }

        if (tienePermiso('asistencia.responder_propios')) {
            // Pendientes del tutor (2026-11-17): eventos con el plazo de respuesta abierto, de la
            // sección de cada uno de sus educandos, en los que falta confirmar la asistencia o, si
            // va, falta entregar la circular o hay que corregir algo (E-22, con las observaciones
            // del monitor). E-93: sin límite de mes (antes, solo los del mes en curso), y también
            // las autorizaciones de ausencia y las fichas de inscripción por corregir.
            $pendientes = [];
            $ventanas = [];
            foreach (Educando::deTutor($db, $usuario['id']) as $educando) {
                $seccion = seccionEducando($db, $educando->nacimiento);
                if (!$seccion) {
                    continue;
                }
                $respuestas = [];
                foreach ($consultarTodos(
                    'SELECT id_evento, estado, archivo_entrega, estado_circular, observaciones_circular
                     FROM educandos_asistencias WHERE id_educando = ?',
                    [$educando->id]
                ) as $respuesta) {
                    $respuestas[(int) $respuesta['id_evento']] = $respuesta;
                }
                $ausenciasEducando = [];
                foreach ($consultarTodos(
                    "SELECT id_evento, observaciones FROM ausencias_evento WHERE id_educando = ? AND estado = 'corregir'",
                    [$educando->id]
                ) as $ausencia) {
                    $ausenciasEducando[(int) $ausencia['id_evento']] = $ausencia;
                }
                foreach ($eventosDashboard as $evento) {
                    // Solo los eventos que convocan a la sección de este educando y que tienen
                    // abierto el plazo de respuesta (E-18).
                    if (!Evento::convocaA($convocatoriasDashboard[(int) $evento['id']] ?? [], [$seccion])) {
                        continue;
                    }
                    $ventanas[(int) $evento['id']] ??= Evento::ventanaRespuestas($db, (int) $evento['id']);
                    $ventana = $ventanas[(int) $evento['id']];
                    if (!($ventana['abierta'] ?? false)) {
                        continue;
                    }
                    $respuesta = $respuestas[(int) $evento['id']] ?? null;
                    $estado = $respuesta['estado'] ?? 'pendiente';
                    $circular = (bool) $evento['circular'];
                    $ausencia = $estado === 'si' ? ($ausenciasEducando[(int) $evento['id']] ?? null) : null;
                    // Cada motivo, con las observaciones del monitor si las hay.
                    $motivos = [];
                    if ($estado === 'pendiente') {
                        $motivos['confirmar'] = null;
                    } elseif ($estado === 'si' && $circular && !$respuesta['archivo_entrega']) {
                        $motivos['documentacion'] = null;
                    } elseif ($estado === 'si' && $circular && $respuesta['estado_circular'] === 'corregir') {
                        $motivos['corregir'] = $respuesta['observaciones_circular'];
                    }
                    if ($ausencia !== null) {
                        $motivos['corregir_ausencia'] = $ausencia['observaciones'];
                    }
                    foreach ($motivos as $motivo => $observaciones) {
                        $pendientes[] = [
                            'motivo' => $motivo,
                            'circular' => $circular,
                            'observaciones' => $observaciones,
                            'educando' => trim($educando->nombre . ' ' . $educando->apellidos),
                            'nombre' => $educando->nombre,
                            'seccion' => $seccion,
                            'evento_id' => (int) $evento['id'],
                            'evento' => $evento['nombre'],
                            // E-50: para la franja del color del tipo de evento.
                            'tipo' => $evento['tipo'],
                            'fecha' => $evento['fecha_inicio'],
                            'cierra' => $ventana['hasta']->format('Y-m-d H:i:s'),
                        ];
                    }
                }
            }
            usort($pendientes, fn($a, $b) => [$a['fecha'], $a['educando']] <=> [$b['fecha'], $b['educando']]);
            // Las fichas no tienen plazo: van detrás. Solo el nombre del documento, nunca su contenido.
            foreach ($consultarTodos(
                "SELECT d.id_educando, d.observaciones, b.nombre AS documento, educ.nombre, educ.apellidos, educ.naz
                 FROM documentos_educando d
                 JOIN documentos_base b ON b.codigo = d.codigo_documento
                 JOIN usuarios_educandos ue ON ue.id_educando = d.id_educando AND ue.id_usuario = ?
                 JOIN educandos educ ON educ.id = d.id_educando AND educ.fecha_baja IS NULL
                 WHERE d.estado = 'corregir'
                 ORDER BY educ.apellidos, educ.nombre, b.nombre",
                [$usuario['id']]
            ) as $ficha) {
                $pendientes[] = [
                    'motivo' => 'corregir_ficha',
                    'documento' => $ficha['documento'],
                    'observaciones' => $ficha['observaciones'],
                    'educando_id' => (int) $ficha['id_educando'],
                    'educando' => trim($ficha['nombre'] . ' ' . $ficha['apellidos']),
                    'nombre' => $ficha['nombre'],
                    'apellidos' => $ficha['apellidos'],
                    'seccion' => seccionEducando($db, $ficha['naz']),
                ];
            }
            $datos['tutor'] = ['pendientes' => $pendientes];
        }

        // Tesorería: facturas por revisar (pendiente) y por pagar (revisada). Lo ve quien
        // puede cambiar el estado de las facturas.
        if (tienePermiso('facturas.cambiar_estado')) {
            $facturasAbiertas = $consultarTodos(
                "SELECT f.id, f.concepto, f.precio, f.fecha_compra, f.estado,
                        COALESCE(CONCAT(u.nombre, ' ', u.apellidos), f.responsable_nombre) AS responsable
                 FROM facturas f
                 LEFT JOIN usuarios u ON u.id = f.responsable_id
                 WHERE f.estado IN ('pendiente', 'revisada')
                 ORDER BY f.fecha_compra, f.id"
            );
            $porEstado = fn(string $estado): array => array_values(array_map(
                fn($factura): array => [
                    'id' => (int) $factura['id'],
                    'concepto' => $factura['concepto'],
                    'precio' => (float) $factura['precio'],
                    'fecha_compra' => $factura['fecha_compra'],
                    'responsable' => $factura['responsable'],
                ],
                array_filter($facturasAbiertas, fn($factura): bool => $factura['estado'] === $estado)
            ));
            $datos['tesoreria'] = [
                'por_revisar' => $porEstado('pendiente'),
                'por_pagar' => $porEstado('revisada'),
            ];
        }

        responder($datos);

    case 'asistencia_tutor':
        if (!tienePermiso('asistencia.responder_propios')) {
            responder(['error' => texto('errores.tutor.solo_tutores')], 403);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $eventoId = (int) ($_GET['evento'] ?? 0);
            if ($eventoId < 1) {
                responder(['error' => texto('errores.tutor.evento_no_valido')], 400);
            }
            $stmt = $db->prepare(
                "SELECT e.id, e.nombre, e.circular,
                        educ.id AS educando_id,
                        educ.nombre, educ.apellidos, educ.naz,
                        COALESCE(ea.estado, 'pendiente') AS estado,
                        ea.archivo_entrega, ea.estado_circular, ea.observaciones_circular
                 FROM usuarios_educandos ue
                 JOIN educandos educ ON educ.id = ue.id_educando
                 JOIN eventos e ON e.id = ?
                 LEFT JOIN educandos_asistencias ea
                    ON ea.id_evento = e.id AND ea.id_educando = educ.id
                 WHERE ue.id_usuario = ? AND educ.fecha_baja IS NULL
                 ORDER BY educ.naz IS NULL, educ.naz DESC,
                          educ.apellidos, educ.nombre"
            );
            $stmt->execute([$eventoId, $usuario['id']]);
            $asistencias = $stmt->fetchAll();
            $seccionesEvento = [];
            if (tablaExiste($db, 'eventos_secciones')) {
                $seccionesStmt = $db->prepare(
                    'SELECT seccion FROM eventos_secciones WHERE id_evento = ?'
                );
                $seccionesStmt->execute([$eventoId]);
                $seccionesEvento = $seccionesStmt->fetchAll(PDO::FETCH_COLUMN);
            }
            // Plazo de respuesta, para que el calendario lo muestre y bloquee fuera de él.
            $ventana = Evento::ventanaRespuestas($db, $eventoId);
            // E-21: autorización de ausencia de cada educando (opcional, solo si asiste).
            $ausencias = ausenciasDeEvento($db, $eventoId);
            $conAusencia = ausenciaDisponible($db);
            $asistenciasFiltradas = [];
            foreach ($asistencias as $asistencia) {
                $ausencia = $ausencias[(int) $asistencia['educando_id']] ?? null;
                $asistencia['ausencia_disponible'] = $conAusencia;
                $asistencia['estado_ausencia'] = $ausencia['estado'] ?? null;
                $asistencia['observaciones_ausencia'] = $ausencia['observaciones'] ?? null;
                $asistencia['respuestas_abiertas'] = (bool) ($ventana['abierta'] ?? false);
                $asistencia['respuestas_desde'] = $ventana['desde']?->format('Y-m-d H:i:s');
                $asistencia['respuestas_hasta'] = $ventana['hasta']?->format('Y-m-d H:i:s');
                $asistencia['seccion'] = seccionEducando($db, $asistencia['naz']);
                if (
                    !$seccionesEvento
                    || in_array($asistencia['seccion'], $seccionesEvento, true)
                ) {
                    $asistenciasFiltradas[] = $asistencia;
                }
            }
            responder($asistenciasFiltradas);
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $datos = json_decode(file_get_contents('php://input'), true);
            $eventoId = (int) ($datos['evento'] ?? 0);
            $educandoId = (int) ($datos['educando'] ?? 0);
            $estado = $datos['estado'] ?? '';
            if (
                $eventoId < 1 || $educandoId < 1
                || !in_array($estado, ['pendiente', 'si', 'no'], true)
                || !Educando::esTutorDe($db, $usuario['id'], $educandoId)
            ) {
                responder(['error' => texto('errores.tutor.asistencia_no_valida')], 400);
            }
            // E-18: solo dentro del plazo de respuesta del evento (o de su tipo).
            $motivo = Evento::motivoVentanaCerrada(Evento::ventanaRespuestas($db, $eventoId));
            if ($motivo !== null) {
                responder(['error' => $motivo], 409);
            }
            if ($estado === 'si') {
                $stmt = $db->prepare(
                    'INSERT INTO educandos_asistencias
                        (id_educando, id_evento, estado)
                     VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE estado = VALUES(estado)'
                );
                $stmt->execute([$educandoId, $eventoId, $estado]);
            } else {
                $stmt = $db->prepare(
                    'INSERT INTO educandos_asistencias
                        (id_educando, id_evento, estado, archivo_entrega)
                     VALUES (?, ?, ?, NULL)
                     ON DUPLICATE KEY UPDATE estado = VALUES(estado),
                        archivo_entrega = NULL'
                );
                $stmt->execute([$educandoId, $eventoId, $estado]);
            }
            responder(['ok' => true]);
        }
        responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);

    case 'educando_documentos':
        $educandoId = (int) ($_GET['educando'] ?? 0);
        // E-32: el tutor, con el mismo permiso en todas las rutas que leen lo de sus educandos.
        $puedeConsultar = tienePermiso('documentos.ver_todos')
            || (tienePermiso('educandos.ver_propios')
                && Educando::esTutorDe($db, $usuario['id'], $educandoId));
        if ($educandoId < 1 || !$puedeConsultar) {
            responder(['error' => texto('errores.tutor.educando_no_valido')], 403);
        }
        $stmt = $db->prepare(
            "SELECT e.id AS evento_id, e.nombre AS evento, e.fecha_inicio,
                    e.fecha_fin, ea.archivo_entrega, ea.estado_circular AS estado,
                    ea.observaciones_circular AS observaciones, ea.estado = 'si' AS asiste
             FROM educandos_asistencias ea
             JOIN eventos e ON e.id = ea.id_evento
             WHERE ea.id_educando = ? AND ea.archivo_entrega IS NOT NULL
             ORDER BY e.fecha_inicio DESC"
        );
        $stmt->execute([$educandoId]);
        $documentos = array_map(fn($fila) => ['asiste' => (bool) $fila['asiste'], 'tipo' => 'circular',
            'vista' => $fila['asiste'] && VistaPrevia::disponible($fila['archivo_entrega'])] + $fila, $stmt->fetchAll());
        // E-21: también sus autorizaciones de ausencia, para tener el historial junto.
        if (tablaExiste($db, 'ausencias_evento')) {
            $stmt = $db->prepare(
                "SELECT e.id AS evento_id, e.nombre AS evento, e.fecha_inicio, e.fecha_fin, a.estado, a.observaciones, a.archivo
                 FROM ausencias_evento a
                 JOIN eventos e ON e.id = a.id_evento
                 WHERE a.id_educando = ?"
            );
            $stmt->execute([$educandoId]);
            foreach ($stmt->fetchAll() as $fila) {
                $archivo = $fila['archivo'];
                unset($fila['archivo']);
                $documentos[] = $fila + ['tipo' => 'ausencia', 'vista' => VistaPrevia::disponible($archivo)];
            }
            usort($documentos, fn($a, $b) => [$b['fecha_inicio'], $a['tipo']] <=> [$a['fecha_inicio'], $b['tipo']]);
        }
        // E-99: la ronda de cada actividad, para agruparlas en Documentación.
        responder(array_map(
            fn($documento) => $documento + ['ronda' => rondaActual(new DateTimeImmutable($documento['fecha_inicio']))],
            $documentos
        ));

    case 'catalogos':
        if (!tablaExiste($db, 'tipos_evento')
            || !tablaExiste($db, 'secciones')
            || !tablaExiste($db, 'categorias_factura')) {
            responder(['error' => texto('errores.catalogos.faltan')], 500);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            // Quien no gestiona eventos ni configuración (el tutor) solo ve los activos.
            responder(catalogos($db, !tieneAlgunPermiso(['eventos.gestionar', 'configuracion.gestionar'])));
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST'
            || !tienePermiso('configuracion.gestionar')) {
            responder(['error' => texto('errores.catalogos.sin_permisos')], 403);
        }
        $recibida = json_decode(file_get_contents('php://input'), true);
        if (!is_array($recibida)
            || !isset($recibida['tipos_evento'], $recibida['secciones'],
                $recibida['categorias_factura'])
            || !is_array($recibida['tipos_evento'])
            || !is_array($recibida['secciones'])
            || !is_array($recibida['categorias_factura'])) {
            responder(['error' => texto('errores.catalogos.no_validos')], 400);
        }
        $validarCodigo = static function ($codigo): string {
            $codigo = trim((string) $codigo);
            if ($codigo === '' || strlen($codigo) > 50
                || preg_match('/^[\p{L}][\p{L}\p{N}_ -]*$/u', $codigo) !== 1) {
                responder(['error' => texto('errores.catalogos.codigo_no_valido')], 400);
            }
            return $codigo;
        };
        // E-18: color #rrggbb, hora HH:MM y números de días u horas (vacío = sin valor).
        $validarColor = static function ($valor): ?string {
            $valor = trim((string) ($valor ?? ''));
            if ($valor === '') {
                return null;
            }
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $valor) !== 1) {
                responder(['error' => texto('errores.catalogos.color')], 400);
            }
            return strtolower($valor);
        };
        $validarHora = static function ($valor): ?string {
            $valor = trim((string) ($valor ?? ''));
            if ($valor === '') {
                return null;
            }
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($valor, 0, 5)) !== 1) {
                responder(['error' => texto('errores.catalogos.hora')], 400);
            }
            return substr($valor, 0, 5);
        };
        // $campo: clave del nombre de la columna en el fichero de idioma (la misma que
        // muestra Configuración), para nombrarla en el mensaje de error.
        $validarNumero = static function ($valor, int $maximo, string $campo): ?int {
            if ($valor === null || trim((string) $valor) === '') {
                return null;
            }
            $numero = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $maximo]]);
            if ($numero === false) {
                responder(['error' => texto('errores.catalogos.numero', [
                    'campo' => texto($campo),
                    'maximo' => $maximo,
                ])], 400);
            }
            return $numero;
        };
        $guardarCatalogo = static function (
            PDO $db,
            string $tabla,
            array $elementos
        ) use ($validarCodigo, $validarColor, $validarHora, $validarNumero): void {
            $codigos = [];
            foreach ($elementos as $indice => $elemento) {
                if (!is_array($elemento)) {
                    responder(['error' => texto('errores.catalogos.elemento_no_valido', [
                        'catalogo' => texto('configuracion.' . $tabla),
                    ])], 400);
                }
                $codigo = $validarCodigo($elemento['codigo'] ?? '');
                if (isset($codigos[$codigo])) {
                    responder(['error' => texto('errores.catalogos.codigos_repetidos', [
                        'catalogo' => texto('configuracion.' . $tabla),
                    ])], 400);
                }
                $codigos[$codigo] = true;
                $nombre = trim((string) ($elemento['nombre'] ?? ''));
                if ($nombre === '' || strlen($nombre) > 100) {
                    responder(['error' => texto('errores.catalogos.nombre_no_valido')], 400);
                }
                $activo = !empty($elemento['activo']) ? 1 : 0;
                $orden = max(0, (int) ($elemento['orden'] ?? $indice));
                if ($tabla === 'categorias_factura') {
                    $stmt = $db->prepare(
                        'INSERT INTO categorias_factura
                         (codigo, nombre, activo, orden) VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE nombre = VALUES(nombre),
                         activo = VALUES(activo), orden = VALUES(orden)'
                    );
                    $stmt->execute([$codigo, $nombre, $activo, $orden]);
                } elseif ($tabla === 'tipos_evento') {
                    $stmt = $db->prepare(
                        'INSERT INTO tipos_evento
                         (codigo, nombre, color, hora_inicio, hora_fin, apertura_dias, cierre_horas, activo, orden)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), color = VALUES(color),
                         hora_inicio = VALUES(hora_inicio), hora_fin = VALUES(hora_fin),
                         apertura_dias = VALUES(apertura_dias), cierre_horas = VALUES(cierre_horas),
                         activo = VALUES(activo), orden = VALUES(orden)'
                    );
                    $stmt->execute([
                        $codigo, $nombre, $validarColor($elemento['color'] ?? null),
                        $validarHora($elemento['hora_inicio'] ?? null), $validarHora($elemento['hora_fin'] ?? null),
                        $validarNumero($elemento['apertura_dias'] ?? null, 365, 'configuracion.columna_apertura_dias'),
                        $validarNumero($elemento['cierre_horas'] ?? null, 720, 'configuracion.columna_cierre_horas'),
                        $activo, $orden,
                    ]);
                } else {
                    $minima = $elemento['edad_minima'] === '' ||
                        $elemento['edad_minima'] === null
                        ? null : max(0, min(120, (int) $elemento['edad_minima']));
                    $maxima = $elemento['edad_maxima'] === '' ||
                        $elemento['edad_maxima'] === null
                        ? null : max(0, min(120, (int) $elemento['edad_maxima']));
                    if ($minima !== null && $maxima !== null && $minima > $maxima) {
                        responder(['error' => texto('errores.catalogos.edades')], 400);
                    }
                    $stmt = $db->prepare(
                        'INSERT INTO secciones
                         (codigo, nombre, color, edad_minima, edad_maxima, activo, orden)
                         VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE nombre = VALUES(nombre),
                         color = VALUES(color),
                         edad_minima = VALUES(edad_minima),
                         edad_maxima = VALUES(edad_maxima),
                         activo = VALUES(activo), orden = VALUES(orden)'
                    );
                    $stmt->execute([
                        $codigo, $nombre, $validarColor($elemento['color'] ?? null),
                        $minima, $maxima, $activo, $orden
                    ]);
                }
            }
        };
        $db->beginTransaction();
        try {
            $guardarCatalogo($db, 'tipos_evento', $recibida['tipos_evento']);
            $guardarCatalogo($db, 'secciones', $recibida['secciones']);
            $guardarCatalogo($db, 'categorias_factura', $recibida['categorias_factura']);
            $db->commit();
        } catch (PDOException $error) {
            $db->rollBack();
            responder(['error' => texto('errores.catalogos.no_guardados')], 500);
        }
        responder(['ok' => true, 'catalogos' => catalogos($db)]);

    case 'configuracion_logo':
    case 'configuracion':
        // E-55: lo guardado está en storage/configuracion/config.json y los valores de fábrica en
        // server/data/config.php (server/data/configuracion.php).
        if ($_SERVER['REQUEST_METHOD'] === 'GET'
            && $ruta === 'configuracion_logo') {
            $configuracion = leerConfiguracion();
            $archivo = $configuracion['logo_archivo'] ?? '';
            $rutaLogo = __DIR__ . '/../../storage/configuracion/' . basename($archivo);
            if (!$archivo || !is_file($rutaLogo)) {
                responder(['error' => texto('errores.configuracion.sin_logo')], 404);
            }
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($rutaLogo);
            header('Content-Type: ' . $mime);
            readfile($rutaLogo);
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $configuracion = leerConfiguracion();
            if (is_array($configuracion)
                && !isset($configuracion['nombres_tipos_evento'])) {
                $configuracion['nombres_tipos_evento'] = [
                    'reunión de familias' => 'Reunión de familias',
                    'sabado' => 'Sábado',
                    'festival' => 'Festival',
                    'excursion' => 'Excursión',
                    'acampada' => 'Acampada',
                    'otro' => 'Otro'
                ];
            }
            // Valores por defecto de las opciones añadidas en E-18.
            if (is_array($configuracion)) {
                $configuracion += ['contrasena_longitud_minima' => 8, 'sesion_inactividad_minutos' => 0];
                // E-34: colores de la pañoleta por defecto (rojo claro y azul casi blanco).
                $configuracion += ['colores_panoleta' => COLORES_PANOLETA_POR_DEFECTO];
                // E-37: datos de la política de privacidad, con una propuesta si no se han guardado.
                $configuracion = array_merge($configuracion, PoliticaPrivacidad::datos($configuracion));
                // E-36: idioma por defecto del grupo y los que se pueden elegir (uno por fichero).
                $configuracion['idioma'] = idiomaGrupo();
                $configuracion['idiomas_disponibles'] = idiomasDisponibles();
            }
            if (is_array($configuracion) && tablaExiste($db, 'tipos_evento')
                && tablaExiste($db, 'secciones')
                && tablaExiste($db, 'categorias_factura')) {
                $configuracion['catalogos'] = catalogos($db);
            }
            // E-29 (parte 2): grupos del menú por comisión, solo con las comisiones activas y en
            // su orden. Cada usuario ve después solo las entradas que le permiten sus cargos.
            if (is_array($configuracion) && tablaExiste($db, 'comisiones')) {
                $asignadas = comisionesMenu($configuracion);
                $comisiones = $db->query('SELECT codigo, nombre, activo FROM comisiones ORDER BY orden, nombre')->fetchAll();
                $configuracion['grupos_menu'] = [];
                foreach ($comisiones as $comision) {
                    $entradas = array_keys(array_filter($asignadas, fn($codigo) => $codigo === $comision['codigo']));
                    if ($comision['activo'] && $entradas) {
                        $configuracion['grupos_menu'][] = [
                            'codigo' => $comision['codigo'],
                            'nombre' => $comision['nombre'],
                            'entradas' => $entradas,
                        ];
                    }
                }
                // Para el editor del orden del menú: la asignación entera, todas las comisiones y
                // las entradas que ve el tutor (esas no pueden tener comisión).
                if (tienePermiso('configuracion.gestionar')) {
                    $configuracion['comisiones_menu'] = (object) $asignadas;
                    $configuracion['comisiones_disponibles'] = array_map(fn($comision) => [
                        'codigo' => $comision['codigo'],
                        'nombre' => $comision['nombre'],
                        'activo' => (bool) $comision['activo'],
                    ], $comisiones);
                    $tablas = $db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')
                        ->fetchAll(PDO::FETCH_COLUMN);
                    $configuracion['entradas_menu_tutor'] = array_values(array_filter(
                        array_unique([...array_keys(PERMISOS_VISTAS_MENU), ...$tablas]),
                        fn($clave) => entradaMenuVisibleParaTutor($db, $clave)
                    ));
                } else {
                    unset($configuracion['comisiones_menu']);
                }
            }
            // E-62: con el interruptor encendido y permiso, el bloque «Reuniones».
            // El cliente solo crea sus enlaces si recibe este grupo.
            if (is_array($configuracion) && ServicioReuniones::activas() && tienePermiso('reuniones.participar')) {
                $configuracion['grupos_menu'][] = [
                    'codigo' => GRUPO_MENU_REUNIONES,
                    'nombre' => texto('menu.reuniones'),
                    'entradas' => ENTRADAS_MENU_REUNIONES,
                ];
            }
            // E-87: el bloque «Aplicación», para quien ve alguna de sus entradas.
            if (is_array($configuracion) && array_filter(ENTRADAS_MENU_APLICACION,
                fn($clave) => tieneAlgunPermiso(permisosTabla($clave, 'menu')))) {
                $configuracion['grupos_menu'][] = [
                    'codigo' => GRUPO_MENU_APLICACION,
                    'nombre' => texto('menu.aplicacion'),
                    'entradas' => ENTRADAS_MENU_APLICACION,
                ];
            }
            // E-91: los bloques, en el orden elegido. El editor recibe el orden entero, también con
            // los bloques que ahora no salen.
            if (is_array($configuracion) && isset($configuracion['grupos_menu'], $comisiones)) {
                $ordenGrupos = ordenGruposMenu($configuracion, array_column($comisiones, 'codigo'));
                usort($configuracion['grupos_menu'], fn($a, $b) =>
                    array_search($a['codigo'], $ordenGrupos, true) <=> array_search($b['codigo'], $ordenGrupos, true));
                unset($configuracion['orden_grupos_menu']);
                if (tienePermiso('configuracion.gestionar')) {
                    $configuracion['orden_grupos_menu'] = $ordenGrupos;
                }
            }
            responder(is_array($configuracion)
                ? $configuracion
                : ['error' => texto('errores.configuracion.no_valida')]);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            exigirPermiso('configuracion.gestionar');
            $recibida = isset($_POST['configuracion'])
                ? json_decode($_POST['configuracion'], true)
                : json_decode(file_get_contents('php://input'), true);
            if (!is_array($recibida)) {
                responder(['error' => texto('errores.configuracion.no_valida')]);
            }
            $actual = leerConfiguracion();
            $configuracion = $actual;
            $camposTexto = [
                'nombre_grupo', 'color', 'color_secundario',
                // E-37: datos del grupo que aparecen en la política de privacidad.
                ...PoliticaPrivacidad::CAMPOS
            ];
            foreach ($camposTexto as $campo) {
                if (array_key_exists($campo, $recibida)) {
                    $configuracion[$campo] = trim((string) $recibida[$campo]);
                }
            }
            $tiposValidos = [
                'reunión de familias', 'sabado', 'festival', 'excursion',
                'acampada', 'otro'
            ];
            if (isset($recibida['nombres_tipos_evento'])
                && is_array($recibida['nombres_tipos_evento'])) {
                $nombres = [];
                foreach ($tiposValidos as $tipo) {
                    $nombre = trim((string) (
                        $recibida['nombres_tipos_evento'][$tipo] ?? $tipo
                    ));
                    $nombres[$tipo] = $nombre !== '' ? $nombre : $tipo;
                }
                $configuracion['nombres_tipos_evento'] = $nombres;
            }
            // Cada apartado de Configuración se guarda por separado (E-18): solo se cambian
            // los campos que llegan; el resto se conserva.
            foreach (['modo_oscuro', 'reuniones_activas'] as $campo) {
                if (array_key_exists($campo, $recibida)) {
                    $configuracion[$campo] = filter_var($recibida[$campo], FILTER_VALIDATE_BOOLEAN);
                }
            }
            // E-73: día (1 = lunes … 7 = domingo), hora y lugar que se proponen al crear una reunión.
            if (array_key_exists('reuniones_dia', $recibida)) {
                $dia = filter_var($recibida['reuniones_dia'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 7]]);
                if ($dia === false) {
                    responder(['error' => texto('errores.configuracion.no_valida')], 400);
                }
                $configuracion['reuniones_dia'] = $dia;
            }
            if (array_key_exists('reuniones_hora', $recibida)) {
                if (!is_string($recibida['reuniones_hora']) || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $recibida['reuniones_hora']) !== 1) {
                    responder(['error' => texto('errores.catalogos.hora')], 400);
                }
                $configuracion['reuniones_hora'] = $recibida['reuniones_hora'];
            }
            if (array_key_exists('reuniones_lugar', $recibida)) {
                $lugar = is_string($recibida['reuniones_lugar']) ? trim($recibida['reuniones_lugar']) : null;
                if ($lugar === null || (int) iconv_strlen($lugar, 'UTF-8') > 150) {
                    responder(['error' => texto('errores.reuniones.lugar')], 400);
                }
                $configuracion['reuniones_lugar'] = $lugar;
            }
            // Orden del menú lateral: claves de vistas y tablas (minúsculas y guion bajo).
            if (isset($recibida['orden_menu'])) {
                $orden = array_values(array_unique(array_filter(
                    array_map('strval', (array) $recibida['orden_menu']),
                    fn(string $clave): bool => preg_match('/^[a-z][a-z0-9_]{0,49}$/', $clave) === 1
                )));
                $configuracion['orden_menu'] = array_slice($orden, 0, 50);
            }
            // E-91: orden de los bloques del menú (códigos de comisión, Reuniones y Aplicación). Vacío =
            // el de las comisiones. Lo que no existe se descarta.
            if (array_key_exists('orden_grupos_menu', $recibida)) {
                if (!is_array($recibida['orden_grupos_menu'])) {
                    responder(['error' => texto('errores.configuracion.no_valida')], 400);
                }
                $configuracion['orden_grupos_menu'] = array_values(array_unique(array_intersect(
                    array_filter($recibida['orden_grupos_menu'], 'is_string'),
                    [...$db->query('SELECT codigo FROM comisiones')->fetchAll(PDO::FETCH_COLUMN),
                        GRUPO_MENU_REUNIONES, GRUPO_MENU_APLICACION]
                )));
            }
            // E-29 (parte 2): comisión de cada entrada del menú ({clave: código}; vacío = sin
            // comisión). Solo las entradas que no ve el tutor y solo comisiones que existen.
            if (array_key_exists('comisiones_menu', $recibida)) {
                if (!is_array($recibida['comisiones_menu'])) {
                    responder(['error' => texto('errores.configuracion.no_valida')], 400);
                }
                $existentes = $db->query('SELECT codigo FROM comisiones')->fetchAll(PDO::FETCH_COLUMN);
                $asignadas = [];
                foreach ($recibida['comisiones_menu'] as $clave => $codigo) {
                    $clave = (string) $clave;
                    if ($codigo !== null && !is_string($codigo)) {
                        responder(['error' => texto('errores.configuracion.no_valida')], 400);
                    }
                    $codigo = trim($codigo ?? '');
                    if ($codigo === '') {
                        continue;
                    }
                    // E-62 y E-87: las entradas de Reuniones y de Aplicación tienen su propio bloque.
                    if (preg_match('/^[a-z][a-z0-9_]{0,49}$/', $clave) !== 1
                        || in_array($clave, [...ENTRADAS_MENU_REUNIONES, ...ENTRADAS_MENU_APLICACION], true)) {
                        responder(['error' => texto('errores.configuracion.no_valida')], 400);
                    }
                    if (!in_array($codigo, $existentes, true)) {
                        responder(['error' => texto('errores.configuracion.comision_menu_no_existe')], 400);
                    }
                    if (entradaMenuVisibleParaTutor($db, $clave)) {
                        // Nombre visible: el de la vista (menu.*) o el de la tabla (tablas.*).
                        $nombre = array_key_exists($clave, PERMISOS_VISTAS_MENU)
                            ? texto('menu.' . $clave) : texto('tablas.' . $clave);
                        responder(['error' => texto('errores.configuracion.comision_menu_tutor', [
                            'entrada' => str_contains($nombre, '.') ? $clave : $nombre,
                        ])], 400);
                    }
                    $asignadas[$clave] = $codigo;
                }
                $configuracion['comisiones_menu'] = (object) array_slice($asignadas, 0, 50, true);
            }
            // E-34: colores de la pañoleta, de 1 a 8, cada uno #rrggbb. Se rechaza la lista
            // entera si alguno no es válido (se aplican como variable CSS en la cabecera).
            if (array_key_exists('colores_panoleta', $recibida)) {
                $colores = $recibida['colores_panoleta'];
                if (!is_array($colores) || count($colores) < 1 || count($colores) > 8) {
                    responder(['error' => texto('errores.configuracion.panoleta_numero')], 400);
                }
                $validos = [];
                foreach (array_values($colores) as $color) {
                    if (!is_string($color) || preg_match('/^#[0-9a-fA-F]{6}$/', $color) !== 1) {
                        responder(['error' => texto('errores.configuracion.panoleta_color')], 400);
                    }
                    $validos[] = strtolower($color);
                }
                $configuracion['colores_panoleta'] = $validos;
            }
            // E-36: idioma por defecto del grupo; solo uno que tenga su fichero.
            if (array_key_exists('idioma', $recibida)) {
                if (!idiomaValido($recibida['idioma'])) {
                    responder(['error' => texto('errores.configuracion.idioma_no_valido')], 400);
                }
                $configuracion['idioma'] = $recibida['idioma'];
            }
            if (isset($recibida['contrasena_longitud_minima'])) {
                $configuracion['contrasena_longitud_minima'] = max(
                    6,
                    min(64, (int) $recibida['contrasena_longitud_minima'])
                );
            }
            if (isset($recibida['sesion_inactividad_minutos'])) {
                $configuracion['sesion_inactividad_minutos'] = max(
                    0,
                    min(1440, (int) $recibida['sesion_inactividad_minutos'])
                );
            }
            if (isset($recibida['plazo_conservacion_anos'])) {
                $configuracion['plazo_conservacion_anos'] = max(
                    1,
                    min(30, (int) $recibida['plazo_conservacion_anos'])
                );
            }
            if (isset($recibida['tamano_maximo_archivos_mb'])) {
                $configuracion['tamano_maximo_archivos_mb'] = max(
                    1,
                    min(50, (int) $recibida['tamano_maximo_archivos_mb'])
                );
            }
            $logo = $_FILES['logo'] ?? null;
            if ($logo && $logo['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($logo['error'] !== UPLOAD_ERR_OK || $logo['size'] > 5 * 1024 * 1024) {
                    responder(['error' => texto('errores.configuracion.logo_no_valido')], 400);
                }
                $permitidos = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($logo['tmp_name']);
                if (!isset($permitidos[$mime])) {
                    responder(['error' => texto('errores.configuracion.logo_tipo')], 415);
                }
                $directorio = __DIR__ . '/../../storage/configuracion';
                if (!is_dir($directorio) && !mkdir($directorio, 0750, true)) {
                    responder(['error' => texto('errores.configuracion.logo_carpeta')], 500);
                }
                $nombre = 'logo-' . bin2hex(random_bytes(12))
                    . '.' . $permitidos[$mime];
                if (!move_uploaded_file($logo['tmp_name'], $directorio . '/' . $nombre)) {
                    responder(['error' => texto('errores.configuracion.logo_no_guardado')], 500);
                }
                $configuracion['logo_archivo'] = $nombre;
            }
            // E-55: solo se guardan las claves que han cambiado, sobre lo guardado en ese momento:
            // si otra persona guarda otro apartado a la vez, no se pierde lo suyo.
            $cambios = array_filter(
                $configuracion,
                fn($valor, $clave) => !array_key_exists($clave, $actual) || $actual[$clave] !== $valor,
                ARRAY_FILTER_USE_BOTH
            );
            if (!guardarConfiguracion($cambios)) {
                responder(['error' => texto('errores.configuracion.no_guardada')]);
            }
            responder(['ok' => true]);
        }
        responder(['error' => texto('errores.comun.metodo_no_permitido')]);

    case 'conservacion':
        // E-06: educandos dados de baja cuyo plazo de conservación ha vencido.
        // GET lista lo que se borraría; POST lo borra (archivos y registro).
        exigirPermiso('conservacion.gestionar');
        $plazo = max(1, (int) (leerConfiguracion()['plazo_conservacion_anos'] ?? 5));
        $limite = (new DateTimeImmutable('today'))->modify("-{$plazo} years")->format('Y-m-d');
        $vencidos = [];
        foreach (Educando::vencidos($db, $limite) as $educando) {
            $vencidos[$educando->id] = $educando;
        }
        $idsVencidos = array_keys($vencidos);

        // Tutores cuyos educandos están todos vencidos: se quedarían sin ninguno.
        $tutoresSinEducandos = Educando::tutoresSinOtros($db, $idsVencidos);

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            responder([
                'plazo_anos' => $plazo,
                'fecha_limite' => $limite,
                'educandos' => array_values(array_map(fn(Educando $educando) => [
                    'id' => $educando->id,
                    'nombre' => $educando->nombre,
                    'apellidos' => $educando->apellidos,
                    'fecha_baja' => $educando->fechaBaja,
                    'archivos' => count($educando->archivos($db)),
                ], $vencidos)),
                'tutores_sin_educandos' => $tutoresSinEducandos,
            ]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }

        $datos = json_decode(file_get_contents('php://input'), true);
        // Solo se borra lo que el servidor confirma como vencido, aunque el cliente envíe otros ids.
        $borrarEducandos = array_values(array_intersect(
            $idsVencidos,
            array_map('intval', (array) ($datos['educandos'] ?? []))
        ));
        $borrarTutores = array_values(array_intersect(
            array_map('intval', array_column($tutoresSinEducandos, 'id')),
            array_map('intval', (array) ($datos['tutores'] ?? []))
        ));
        if (!$borrarEducandos && !$borrarTutores) {
            responder(['error' => texto('errores.conservacion.nada_seleccionado')], 400);
        }

        try {
            $archivosBorrados = Educando::eliminar(
                $db,
                array_map(fn(int $educandoId) => $vencidos[$educandoId], $borrarEducandos),
                $borrarTutores
            );
        } catch (Throwable $error) {
            responder(['error' => texto('errores.comun.borrado_incompleto', ['detalle' => $error->getMessage()])], 500);
        }
        registrarAcceso(
            $db,
            $usuario,
            'eliminar',
            'datos_vencidos',
            null,
            count($borrarEducandos) . ' educandos, ' . count($borrarTutores)
                . ' tutores, ' . $archivosBorrados . ' archivos'
        );
        responder([
            'ok' => true,
            'educandos' => count($borrarEducandos),
            'tutores' => count($borrarTutores),
            'archivos' => $archivosBorrados,
        ]);

    case 'reactivar_educando':
        // E-100: vuelve a los activos con todo lo que tenía. Lo hace quien puede darlo de baja.
        exigirPermiso('educandos.gestionar');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        $educando = Educando::buscar($db, (int) ($_POST['id'] ?? 0));
        if ($educando === null) {
            responder(['error' => texto('errores.conservacion.educando_no_existe')], 404);
        }
        if ($educando->estaActivo()) {
            responder(['error' => texto('errores.conservacion.educando_ya_activo')], 400);
        }
        $db->prepare('UPDATE educandos SET fecha_baja = NULL WHERE id = ?')->execute([$educando->id]);
        responder(['ok' => true]);

    case 'eliminar_educando':
        // E-86: borrado definitivo de un educando de baja sin esperar al plazo, sobre todo para
        // corregir altas equivocadas. GET dice qué se perdería; POST lo borra. Decisión del
        // usuario (2026-12-27): también si tiene actividad, con un aviso más fuerte.
        exigirPermiso('conservacion.gestionar');
        $datos = $_SERVER['REQUEST_METHOD'] === 'POST'
            ? (array) json_decode(file_get_contents('php://input'), true)
            : $_GET;
        $educando = Educando::buscar($db, (int) ($datos['id'] ?? 0));
        if ($educando === null) {
            responder(['error' => texto('errores.conservacion.educando_no_existe')], 404);
        }
        // Dos pasos: a uno activo hay que darlo antes de baja.
        if ($educando->estaActivo()) {
            responder(['error' => texto('errores.conservacion.educando_activo')], 400);
        }
        $tutores = Educando::tutoresSinOtros($db, [$educando->id]);
        $contenido = $educando->contenido($db);
        $nombre = trim($educando->nombre . ' ' . $educando->apellidos);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['nombre' => $nombre, 'contenido' => $contenido, 'tutores_sin_educandos' => $tutores]);
        }
        // El nombre escrito al confirmar evita borrar a otro por un id equivocado.
        if (trim((string) ($datos['nombre'] ?? '')) !== $nombre) {
            responder(['error' => texto('errores.conservacion.nombre_distinto')], 400);
        }
        $borrarTutores = array_values(array_intersect(
            array_map('intval', array_column($tutores, 'id')),
            array_map('intval', (array) ($datos['tutores'] ?? []))
        ));
        try {
            $archivosBorrados = Educando::eliminar($db, [$educando], $borrarTutores);
        } catch (Throwable $error) {
            responder(['error' => texto('errores.comun.borrado_incompleto', ['detalle' => $error->getMessage()])], 500);
        }
        // Sin su nombre: del educando borrado no queda ningún dato personal en el registro.
        registrarAcceso($db, $usuario, 'eliminar', 'educando', null, 'educando ' . (int) $datos['id'] . ', '
            . ($contenido['asistencias'] + $contenido['ausencias'] > 0 ? 'con' : 'sin') . ' actividad, '
            . count($borrarTutores) . ' tutores, ' . $archivosBorrados . ' archivos');
        responder(['ok' => true, 'tutores' => count($borrarTutores), 'archivos' => $archivosBorrados]);

    case 'conservacion_rondas':
        // E-16: rondas cuyo plazo de conservación ha pasado, contado desde el final de la
        // ronda (31 de agosto). Se borran su carpeta (circulares de todos los educandos) y
        // las respuestas de asistencia de sus eventos. Las fichas permanentes están en
        // storage/documentos/permanente y no se tocan (se borran con el educando, E-06), salvo
        // las de educandos que ya no están en la base: van con la ronda de su último archivo (E-38).
        // E-33: también todas las facturas de la ronda (por su fecha de compra), en cualquier
        // estado, y sus imágenes de storage/facturas/<ronda>/ (decisión del usuario).
        // E-68: y el contenido de sus reuniones (puntos, respuestas, asistencia y tareas). Las actas
        // archivadas se conservan, por decisión del grupo; una reunión sin acta no se toca.
        // GET lista lo que se borraría; POST lo borra.
        exigirPermiso('conservacion.gestionar');
        $reuniones = new RepositorioReuniones($db);
        $plazo = max(1, (int) (leerConfiguracion()['plazo_conservacion_anos'] ?? 5));
        $baseDocumentos = __DIR__ . '/../../storage/documentos';
        $baseFacturas = baseAlmacen('facturas');
        $hoy = new DateTimeImmutable('today');
        // «26-27» → del 2026-09-01 al 2027-08-31.
        $limitesRonda = function (string $ronda): array {
            $inicio = 2000 + (int) substr($ronda, 0, 2);
            return [sprintf('%04d-09-01', $inicio), sprintf('%04d-08-31', $inicio + 1)];
        };
        $esVencida = fn(string $ronda): bool =>
            (new DateTimeImmutable($limitesRonda($ronda)[1]))->modify("+{$plazo} years") < $hoy;

        // Rondas candidatas: las carpetas que hay y las de los eventos con respuestas.
        $rondas = [];
        foreach (is_dir($baseDocumentos) ? scandir($baseDocumentos) : [] as $nombre) {
            if (preg_match('/^\d{2}-\d{2}$/', $nombre) && is_dir($baseDocumentos . '/' . $nombre)) {
                $rondas[$nombre] = true;
            }
        }
        foreach ($db->query('SELECT DISTINCT e.fecha_inicio FROM eventos e
                             JOIN educandos_asistencias a ON a.id_evento = e.id') as $fila) {
            $rondas[rondaActual(new DateTimeImmutable($fila['fecha_inicio']))] = true;
        }
        // E-33: las rondas de las facturas y las carpetas de storage/facturas.
        foreach ($db->query('SELECT DISTINCT fecha_compra FROM facturas') as $fila) {
            $rondas[carpetaFactura($fila['fecha_compra'])] = true;
        }
        foreach (scandir($baseFacturas) as $nombre) {
            if (preg_match('/^\d{2}-\d{2}$/', $nombre) && is_dir($baseFacturas . '/' . $nombre)) {
                $rondas[$nombre] = true;
            }
        }
        foreach ($reuniones->fechasConContenido() as $fecha) {
            $rondas[rondaActual(new DateTimeImmutable($fecha))] = true;
        }
        // E-38: carpetas de fichas sin educando: [ronda => [['carpeta' => …, 'archivos' => n], …]].
        $sinEducando = function () use ($db, $baseDocumentos): array {
            $base = $baseDocumentos . '/permanente';
            $existe = $db->prepare('SELECT 1 FROM educandos WHERE id = ?');
            $carpetas = [];
            foreach (is_dir($base) ? scandir($base) : [] as $nombre) {
                // «12-ana-garcia»: delante va el id. Lo que no tiene ese formato no se toca.
                if (!preg_match('/^(\d+)(-|$)/', $nombre, $partes) || !is_dir($base . '/' . $nombre)) {
                    continue;
                }
                $existe->execute([$partes[1]]);
                if ($existe->fetchColumn()) {
                    continue;
                }
                $archivos = 0;
                $ultimo = 0;
                foreach (new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($base . '/' . $nombre, FilesystemIterator::SKIP_DOTS)
                ) as $elemento) {
                    if ($elemento->isFile()) {
                        $archivos++;
                        $ultimo = max($ultimo, $elemento->getMTime());
                    }
                }
                // Sin archivos no hay fecha de entrega: no se puede saber en qué ronda vence.
                if ($archivos > 0) {
                    $ronda = rondaActual(new DateTimeImmutable(date('Y-m-d', $ultimo)));
                    $carpetas[$ronda][] = ['carpeta' => $nombre, 'archivos' => $archivos];
                }
            }
            return $carpetas;
        };
        $fichasSinEducando = $sinEducando();
        foreach (array_keys($fichasSinEducando) as $ronda) {
            $rondas[$ronda] = true;
        }
        $rondasVencidas = array_values(array_filter(array_keys($rondas), $esVencida));
        sort($rondasVencidas);

        $asistenciasRonda = function (string $ronda) use ($db, $limitesRonda): array {
            [$desde, $hasta] = $limitesRonda($ronda);
            $stmt = $db->prepare(
                'SELECT a.id_educando, a.id_evento, a.archivo_entrega
                 FROM educandos_asistencias a
                 JOIN eventos e ON e.id = a.id_evento
                 WHERE e.fecha_inicio >= ? AND e.fecha_inicio < ?'
            );
            $stmt->execute([$desde, (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d')]);
            return $stmt->fetchAll();
        };
        $facturasRonda = function (string $ronda) use ($db, $limitesRonda): array {
            [$desde, $hasta] = $limitesRonda($ronda);
            $stmt = $db->prepare(
                'SELECT id, imagen_factura FROM facturas WHERE fecha_compra >= ? AND fecha_compra <= ?'
            );
            $stmt->execute([$desde, $hasta]);
            return $stmt->fetchAll();
        };
        $reunionesRonda = function (string $ronda) use ($reuniones, $limitesRonda): array {
            [$desde, $hasta] = $limitesRonda($ronda);
            return $reuniones->vencidas($desde, (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d'));
        };
        $archivosEnCarpeta = function (string $carpeta): int {
            if (!is_dir($carpeta)) {
                return 0;
            }
            $total = 0;
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS)
            ) as $elemento) {
                $total += $elemento->isFile() ? 1 : 0;
            }
            return $total;
        };

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            responder([
                'plazo_anos' => $plazo,
                'rondas' => array_map(function (string $ronda) use ($limitesRonda, $asistenciasRonda, $facturasRonda, $reunionesRonda, $archivosEnCarpeta, $baseDocumentos, $fichasSinEducando) {
                    [$desde, $hasta] = $limitesRonda($ronda);
                    $suyas = $reunionesRonda($ronda);
                    return [
                        'ronda' => $ronda,
                        'desde' => $desde,
                        'hasta' => $hasta,
                        'asistencias' => count($asistenciasRonda($ronda)),
                        'archivos' => $archivosEnCarpeta($baseDocumentos . '/' . $ronda),
                        'facturas' => count($facturasRonda($ronda)),
                        'reuniones' => count($suyas['borrar']),
                        'reuniones_sin_acta' => $suyas['sin_acta'],
                        'sin_educando' => $fichasSinEducando[$ronda] ?? [],
                    ];
                }, $rondasVencidas),
            ]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }

        $datos = json_decode(file_get_contents('php://input'), true);
        // Solo se borra lo que el servidor confirma como vencido, aunque el cliente pida otra cosa.
        $borrarRondas = array_values(array_intersect(
            $rondasVencidas,
            array_map('strval', (array) ($datos['rondas'] ?? []))
        ));
        if (!$borrarRondas) {
            responder(['error' => texto('errores.conservacion.ninguna_ronda')], 400);
        }

        $archivosSueltos = [];
        $imagenesFacturas = [];
        $asistenciasBorradas = 0;
        $facturasBorradas = 0;
        $reunionesBorradas = 0;
        $db->beginTransaction();
        try {
            $borrarAsistencia = $db->prepare(
                'DELETE FROM educandos_asistencias WHERE id_educando = ? AND id_evento = ?'
            );
            foreach ($borrarRondas as $ronda) {
                foreach ($asistenciasRonda($ronda) as $asistencia) {
                    if ($asistencia['archivo_entrega']) {
                        $archivosSueltos[] = $asistencia['archivo_entrega'];
                    }
                    $borrarAsistencia->execute([$asistencia['id_educando'], $asistencia['id_evento']]);
                    $asistenciasBorradas += $borrarAsistencia->rowCount();
                }
            }
            // E-21: las autorizaciones de ausencia de los eventos de la ronda (sus archivos
            // están en la carpeta de la ronda; los que no, se borran como sueltos).
            if (tablaExiste($db, 'ausencias_evento')) {
                $ausenciasStmt = $db->prepare(
                    'SELECT a.id, a.archivo FROM ausencias_evento a
                     JOIN eventos e ON e.id = a.id_evento
                     WHERE e.fecha_inicio >= ? AND e.fecha_inicio < ?'
                );
                $borrarAusencia = $db->prepare('DELETE FROM ausencias_evento WHERE id = ?');
                foreach ($borrarRondas as $ronda) {
                    [$desde, $hasta] = $limitesRonda($ronda);
                    $ausenciasStmt->execute([$desde, (new DateTimeImmutable($hasta))->modify('+1 day')->format('Y-m-d')]);
                    foreach ($ausenciasStmt->fetchAll() as $ausencia) {
                        $archivosSueltos[] = $ausencia['archivo'];
                        $borrarAusencia->execute([$ausencia['id']]);
                    }
                }
            }
            // E-33: facturas de la ronda, en cualquier estado.
            $borrarFactura = $db->prepare('DELETE FROM facturas WHERE id = ?');
            foreach ($borrarRondas as $ronda) {
                foreach ($facturasRonda($ronda) as $factura) {
                    if ($factura['imagen_factura']) {
                        $imagenesFacturas[] = $factura['imagen_factura'];
                    }
                    $borrarFactura->execute([$factura['id']]);
                    $facturasBorradas += $borrarFactura->rowCount();
                }
            }
            foreach ($borrarRondas as $ronda) {
                foreach ($reunionesRonda($ronda)['borrar'] as $idReunion) {
                    $reuniones->borrarContenido($idReunion);
                    $reunionesBorradas++;
                }
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            responder(['error' => texto('errores.comun.borrado_incompleto', ['detalle' => $error->getMessage()])], 500);
        }

        // Los adjuntos de las reuniones (E-69), igual que los demás archivos: después de confirmar.
        $reuniones->borrarArchivosSobrantes();
        // Los archivos se borran después de confirmar el borrado en la base de datos: primero
        // las carpetas de las rondas y después las circulares que estuvieran en otra carpeta.
        $archivosBorrados = 0;
        foreach ($borrarRondas as $ronda) {
            $archivosBorrados += borrarCarpetaDentroDe($baseDocumentos . '/' . $ronda, $baseDocumentos);
        }
        $base = realpath($baseDocumentos);
        foreach ($archivosSueltos as $archivo) {
            $ruta = $base !== false ? realpath($base . '/' . ltrim((string) $archivo, '/')) : false;
            if ($ruta && is_file($ruta) && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) && unlink($ruta)) {
                $archivosBorrados++;
            }
        }
        // E-33: imágenes de las facturas (las que no estaban en la carpeta de su ronda,
        // primero; rutaEnAlmacen comprueba que no salen de storage/facturas) y la carpeta.
        foreach ($imagenesFacturas as $imagen) {
            $ruta = rutaEnAlmacen('facturas', $imagen);
            if ($ruta && unlink($ruta)) {
                $archivosBorrados++;
            }
        }
        foreach ($borrarRondas as $ronda) {
            $archivosBorrados += borrarCarpetaDentroDe($baseFacturas . '/' . $ronda, $baseFacturas);
        }
        // E-38: fichas sin educando. Se vuelven a buscar ahora, justo antes de borrarlas.
        $idsSinEducando = [];
        $carpetasSinEducando = $sinEducando();
        foreach ($borrarRondas as $ronda) {
            foreach ($carpetasSinEducando[$ronda] ?? [] as $ficha) {
                $archivosBorrados += borrarCarpetaDentroDe(
                    $baseDocumentos . '/permanente/' . $ficha['carpeta'],
                    $baseDocumentos . '/permanente'
                );
                // En el registro solo va el identificador, nunca el nombre.
                $idsSinEducando[] = (int) $ficha['carpeta'];
            }
        }
        registrarAcceso(
            $db,
            $usuario,
            'eliminar',
            'rondas_vencidas',
            null,
            // El detalle es solo texto ASCII y cabe en 255 caracteres.
            substr('rondas ' . implode(', ', $borrarRondas) . ': ' . $asistenciasBorradas
                . ' asistencias, ' . $facturasBorradas . ' facturas, ' . $reunionesBorradas . ' reuniones, ' . $archivosBorrados . ' archivos'
                . ($idsSinEducando ? ', fichas sin educando: ' . implode(', ', $idsSinEducando) : ''), 0, 255)
        );
        responder([
            'ok' => true,
            'rondas' => $borrarRondas,
            'asistencias' => $asistenciasBorradas,
            'facturas' => $facturasBorradas,
            'reuniones' => $reunionesBorradas,
            'archivos' => $archivosBorrados,
            'sin_educando' => count($idsSinEducando),
        ]);

    case 'roles':
        // E-13: cargos y permisos. GET: lista (también para el formulario de usuarios).
        // POST: crear o editar un cargo y sus permisos (roles.gestionar).
        // E-29: el GET trae también las comisiones y sus permisos, y cada cargo su comisión.
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            exigirPermiso('roles.gestionar', 'usuarios.gestionar');
            $roles = $db->query(
                'SELECT codigo, nombre, basico, activo, orden, comision FROM roles ORDER BY basico DESC, orden, nombre'
            )->fetchAll();
            $permisosPorRol = [];
            foreach ($db->query('SELECT codigo_rol, codigo_permiso FROM roles_permisos') as $fila) {
                $permisosPorRol[$fila['codigo_rol']][] = $fila['codigo_permiso'];
            }
            foreach ($roles as &$rol) {
                $rol['basico'] = (bool) $rol['basico'];
                $rol['activo'] = (bool) $rol['activo'];
                $rol['orden'] = (int) $rol['orden'];
                $rol['permisos'] = $permisosPorRol[$rol['codigo']] ?? [];
            }
            unset($rol);
            $comisiones = $db->query('SELECT codigo, nombre, activo, orden FROM comisiones ORDER BY orden, nombre')->fetchAll();
            $permisosPorComision = [];
            foreach ($db->query('SELECT codigo_comision, codigo_permiso FROM comisiones_permisos') as $fila) {
                $permisosPorComision[$fila['codigo_comision']][] = $fila['codigo_permiso'];
            }
            foreach ($comisiones as &$comision) {
                $comision['activo'] = (bool) $comision['activo'];
                $comision['orden'] = (int) $comision['orden'];
                $comision['permisos'] = $permisosPorComision[$comision['codigo']] ?? [];
            }
            unset($comision);
            responder([
                'roles' => $roles,
                'comisiones' => $comisiones,
                'permisos' => $db->query('SELECT codigo, descripcion FROM permisos ORDER BY codigo')->fetchAll(),
            ]);
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        exigirPermiso('roles.gestionar');
        $datos = json_decode(file_get_contents('php://input'), true);
        $codigo = trim((string) ($datos['codigo'] ?? ''));
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $activo = filter_var($datos['activo'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $orden = max(0, min(65535, (int) ($datos['orden'] ?? 100)));
        $permisosRol = array_values(array_unique(array_map('strval', (array) ($datos['permisos'] ?? []))));
        if (preg_match('/^[a-z][a-z0-9_]{1,49}$/', $codigo) !== 1) {
            responder(['error' => texto('errores.cargos.codigo_no_valido')], 400);
        }
        if (!nombreValido($nombre)) {
            responder(['error' => texto('errores.cargos.sin_nombre')], 400);
        }
        $actualStmt = $db->prepare('SELECT basico, comision FROM roles WHERE codigo = ?');
        $actualStmt->execute([$codigo]);
        $actual = $actualStmt->fetch();
        $basicoActual = $actual === false ? false : $actual['basico'];
        $esBasico = $basicoActual !== false && (bool) $basicoActual;
        // E-29: comisión del cargo (vacía = sin comisión). Si no se envía, se conserva la que tenga.
        $comisionRol = array_key_exists('comision', (array) $datos)
            ? trim((string) ($datos['comision'] ?? ''))
            : (string) ($actual['comision'] ?? '');
        $comisionRol = $comisionRol === '' ? null : $comisionRol;
        if ($codigo === 'administrador') {
            // Evitar el bloqueo: el administrador conserva siempre sus permisos y no se desactiva.
            responder(['error' => texto('errores.cargos.administrador_fijo')], 400);
        }
        if ($esBasico && !$activo) {
            responder(['error' => texto('errores.cargos.basicos_activos')], 400);
        }
        if ($comisionRol !== null) {
            if ($esBasico) {
                responder(['error' => texto('errores.cargos.basico_sin_comision')], 400);
            }
            $existeComision = $db->prepare('SELECT 1 FROM comisiones WHERE codigo = ?');
            $existeComision->execute([$comisionRol]);
            if (!$existeComision->fetchColumn()) {
                responder(['error' => texto('errores.cargos.comision_no_existe')], 400);
            }
        }
        if ($permisosRol) {
            $marcas = implode(',', array_fill(0, count($permisosRol), '?'));
            $existentes = $db->prepare("SELECT COUNT(*) FROM permisos WHERE codigo IN ({$marcas})");
            $existentes->execute($permisosRol);
            if ((int) $existentes->fetchColumn() !== count($permisosRol)) {
                responder(['error' => texto('errores.cargos.permiso_no_existe')], 400);
            }
        }

        $db->beginTransaction();
        if ($basicoActual === false) {
            // Los cargos nuevos son siempre adicionales: los básicos son fijos.
            $db->prepare('INSERT INTO roles (codigo, nombre, basico, activo, orden, comision) VALUES (?, ?, 0, ?, ?, ?)')
                ->execute([$codigo, $nombre, $activo ? 1 : 0, $orden, $comisionRol]);
        } else {
            $db->prepare('UPDATE roles SET nombre = ?, activo = ?, orden = ?, comision = ? WHERE codigo = ?')
                ->execute([$nombre, $activo ? 1 : 0, $orden, $comisionRol, $codigo]);
        }
        $db->prepare('DELETE FROM roles_permisos WHERE codigo_rol = ?')->execute([$codigo]);
        $insertarPermiso = $db->prepare('INSERT INTO roles_permisos (codigo_rol, codigo_permiso) VALUES (?, ?)');
        foreach ($permisosRol as $permiso) {
            $insertarPermiso->execute([$codigo, $permiso]);
        }
        if (usuariosQueGestionanRoles($db) === 0) {
            $db->rollBack();
            responder(['error' => texto('errores.cargos.sin_gestor')], 400);
        }
        $db->commit();
        responder(['ok' => true]);

    case 'comisiones':
        // E-29: crear o editar una comisión y los permisos que da a todos sus cargos
        // (roles.gestionar, porque da permisos). La lista llega con GET ruta=roles. Las
        // comisiones no se borran: se desactivan, y una desactivada deja de dar permisos.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        exigirPermiso('roles.gestionar');
        $datos = (array) json_decode(file_get_contents('php://input'), true);
        $codigo = trim((string) ($datos['codigo'] ?? ''));
        $nombre = trim((string) ($datos['nombre'] ?? ''));
        $activo = filter_var($datos['activo'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $orden = max(0, min(65535, (int) ($datos['orden'] ?? 100)));
        $permisosComision = array_values(array_unique(array_map('strval', (array) ($datos['permisos'] ?? []))));
        if (preg_match('/^[a-z][a-z0-9_]{1,49}$/', $codigo) !== 1) {
            responder(['error' => texto('errores.comisiones.codigo_no_valido')], 400);
        }
        if (!nombreValido($nombre)) {
            responder(['error' => texto('errores.comisiones.sin_nombre')], 400);
        }
        if ($permisosComision) {
            $marcas = implode(',', array_fill(0, count($permisosComision), '?'));
            $existentes = $db->prepare("SELECT COUNT(*) FROM permisos WHERE codigo IN ({$marcas})");
            $existentes->execute($permisosComision);
            if ((int) $existentes->fetchColumn() !== count($permisosComision)) {
                responder(['error' => texto('errores.cargos.permiso_no_existe')], 400);
            }
        }
        $db->beginTransaction();
        $db->prepare(
            'INSERT INTO comisiones (codigo, nombre, activo, orden) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), activo = VALUES(activo), orden = VALUES(orden)'
        )->execute([$codigo, $nombre, $activo ? 1 : 0, $orden]);
        $db->prepare('DELETE FROM comisiones_permisos WHERE codigo_comision = ?')->execute([$codigo]);
        $insertarPermiso = $db->prepare(
            'INSERT INTO comisiones_permisos (codigo_comision, codigo_permiso) VALUES (?, ?)'
        );
        foreach ($permisosComision as $permiso) {
            $insertarPermiso->execute([$codigo, $permiso]);
        }
        // Quitarle un permiso o desactivarla tampoco puede dejar a nadie con roles.gestionar.
        if (usuariosQueGestionanRoles($db) === 0) {
            $db->rollBack();
            responder(['error' => texto('errores.cargos.sin_gestor')], 400);
        }
        $db->commit();
        responder(['ok' => true]);

    case 'entidades':
        // Tablas del menú según los permisos (E-13).
        $entidades = $db->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME NOT IN (
                   'eventos_secciones',
                   'tipos_evento',
                   'secciones',
                   'categorias_factura',
                   'galeria_fotos',
                   'galeria_carpetas',
                   'galeria_album',
                   'galeria_album_intentos',
                   'login_intentos',
                   'roles',
                   'permisos',
                   'usuarios_roles',
                   'roles_permisos',
                   'comisiones',
                   'comisiones_permisos',
                   'documentos_base',
                   'documentos_educando',
                   'educandos_permisos',
                   'ausencias_evento',
                   'politicas_privacidad',
                   'politicas_aceptaciones',
                   'usuarios_contrasena',
                   'usuarios_avisos',
                   'usuarios_preferencias',
                   'suscripciones_push',
                   'avisos_enviados'
               )
             ORDER BY TABLE_NAME"
        )->fetchAll(PDO::FETCH_COLUMN);
        responder(array_values(array_filter(
            $entidades,
            fn(string $tabla): bool => tieneAlgunPermiso(permisosTabla($tabla, 'menu'))
        )));

    case 'tabla':
        $tabla = $_GET['tabla'] ?? '';
        if ($tabla === '') {
            responder(['error' => texto('errores.comun.sin_tabla')]);
        }
        exigirPermisoTabla($usuario, $tabla, 'lectura');
        $columnas = obtenerColumnas($db, $tabla);
        $clavePrimaria = null;
        foreach ($columnas as $columna) {
            if ($columna['pk']) {
                $clavePrimaria = $columna['name'];
                break;
            }
        }
        $sql = $tabla === 'facturas'
            ? 'SELECT f.*, COALESCE(CONCAT(u.nombre, \' \', u.apellidos), f.responsable_nombre) AS responsable_nombre
               FROM facturas f
               LEFT JOIN usuarios u ON u.id = f.responsable_id'
            : ($tabla === 'eventos'
                ? 'SELECT e.*, CONCAT(u.nombre, \' \', u.apellidos)
                       AS responsable_nombre
                   FROM eventos e
                   LEFT JOIN usuarios u ON u.id = e.id_responsable'
                : 'SELECT * FROM `' . str_replace('`', '``', $tabla) . '`');
        $parametros = [];
        if ($tabla === 'educandos' && !tienePermiso('educandos.ver_todos')) {
            $sql .= ' WHERE fecha_baja IS NULL
                      AND id IN (SELECT id_educando FROM usuarios_educandos WHERE id_usuario = ?)';
            $parametros[] = $usuario['id'];
        }
        if ($tabla === 'facturas' && !tienePermiso('facturas.ver_todas')) {
            // Sin facturas.ver_todas cada uno ve solo las suyas.
            $sql .= ' WHERE f.responsable_id = ?';
            $parametros[] = $usuario['id'];
        }
        if ($tabla === 'educandos') {
            // Primero los activos; los dados de baja quedan al final.
            $sql .= ' ORDER BY fecha_baja IS NOT NULL, naz IS NULL, naz DESC, apellidos, nombre';
        }
        if ($tabla === 'registro_accesos') {
            $sql .= ' ORDER BY fecha DESC, id DESC';
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($parametros);
        $registros = $stmt->fetchAll();
        if ($tabla === 'registro_accesos') {
            $registros = registroConNombres($db, $registros);
        }
        if ($tabla === 'usuarios') {
            // Se quita el hash de la contraseña: no debe salir nunca del servidor.
            // La columna antigua «rol» (hasta la segunda migración de E-13) tampoco se muestra:
            // los cargos se añaden desde usuarios_roles.
            // E-24: el DNI y el domicilio solo los ve quien gestiona usuarios; el monitor
            // ve la lista para elegir responsables y no los necesita.
            // E-32: tampoco el email ni el teléfono, y solo recibe a los posibles responsables
            // (quien puede llevar eventos o tener facturas), no a las familias.
            // E-87: con familias=1 (la pantalla «Usuarios» del monitor) recibe en su lugar a los
            // tutores y al comité, con su email y su teléfono. Solo para verlos.
            $gestionaUsuarios = tienePermiso('usuarios.gestionar');
            $soloFamilias = !$gestionaUsuarios && ($_GET['familias'] ?? '') === '1';
            $cargos = Usuario::cargosDeTodos($db);
            $ocultas = match (true) {
                $gestionaUsuarios => [],
                $soloFamilias => Usuario::DATOS_PERSONALES,
                default => [...Usuario::DATOS_PERSONALES, ...Usuario::DATOS_CONTACTO],
            };
            if ($soloFamilias) {
                $registros = array_values(array_filter(
                    $registros,
                    fn($registro) => in_array($cargos[(int) $registro['id']]['basico'] ?? null, Usuario::CARGOS_FAMILIAS, true)
                ));
            } elseif (!$gestionaUsuarios) {
                $responsables = array_flip(Usuario::posiblesResponsables($db));
                $registros = array_values(array_filter(
                    $registros,
                    fn($registro) => isset($responsables[(int) $registro['id']])
                ));
            }
            $columnas = array_values(array_filter(
                $columnas,
                fn($columna) => $columna['tipo_formulario'] !== 'PASSWORD' && $columna['name'] !== 'rol'
                    && !in_array($columna['name'], $ocultas, true)
            ));
            // E-27: educandos relacionados con cada usuario y su relación, para la fila desplegable.
            // Para quien gestiona usuarios y, desde E-87, en la lista de familias del monitor. Se incluyen los
            // dados de baja, marcados (decisión del usuario, 2026-12-09).
            $vinculados = null;
            if ($gestionaUsuarios || $soloFamilias) {
                $vinculados = [];
                $stmt = $db->query(
                    'SELECT ue.id_usuario, e.nombre, e.apellidos, ue.relacion, e.fecha_baja
                     FROM usuarios_educandos ue
                     JOIN educandos e ON e.id = ue.id_educando
                     ORDER BY e.apellidos, e.nombre'
                );
                foreach ($stmt->fetchAll() as $fila) {
                    $vinculados[$fila['id_usuario']][] = [
                        'nombre' => $fila['nombre'] . ' ' . $fila['apellidos'],
                        'relacion' => $fila['relacion'],
                        'baja' => $fila['fecha_baja'] !== null,
                    ];
                }
            }
            foreach ($registros as &$registro) {
                unset($registro['contraseña'], $registro['rol']);
                foreach ($ocultas as $oculta) {
                    unset($registro[$oculta]);
                }
                $id = (int) $registro['id'];
                $registro['cargos'] = implode(' · ', $cargos[$id]['nombres'] ?? []);
                $registro['roles_codigos'] = $cargos[$id]['codigos'] ?? [];
                $registro['rol_basico'] = $cargos[$id]['basico'] ?? null;
                $registro['puede_tener_facturas'] = usuarioTienePermiso($db, $id, 'facturas.subir_propias');
                if ($vinculados !== null) {
                    $registro['educandos_vinculados'] = $vinculados[$id] ?? [];
                }
            }
            unset($registro);
        }
        if ($tabla === 'eventos' && tablaExiste($db, 'eventos_secciones')) {
            $seccionesPorEvento = Evento::convocatoriasDeTodos($db);
            foreach ($registros as &$registro) {
                $registro['convocatorias'] =
                    $seccionesPorEvento[$registro['id']] ?? [];
            }
            unset($registro);
            // E-93: a las familias, si aún pueden responder: el botón es «+ Asistencia» o «Ver asistencia».
            if (tienePermiso('asistencia.responder_propios')) {
                $abiertas = Evento::respuestasAbiertas($db);
                foreach ($registros as &$registro) {
                    $registro['respuestas_abiertas'] = $abiertas[(int) $registro['id']] ?? false;
                }
                unset($registro);
            }
            // E-32: quien no ve todos los educandos (el tutor) solo recibe los eventos que
            // convocan alguna sección de sus educandos activos, y los que son para todos. Es
            // el mismo criterio que el dashboard.
            if (!tienePermiso('educandos.ver_todos')) {
                $seccionesTutor = [];
                foreach (Educando::deTutor($db, $usuario['id']) as $educando) {
                    $seccion = seccionEducando($db, $educando->nacimiento);
                    if ($seccion) {
                        $seccionesTutor[] = $seccion;
                    }
                }
                $registros = array_values(array_filter(
                    $registros,
                    fn($registro) => Evento::convocaA($registro['convocatorias'], $seccionesTutor)
                ));
            }
        }
        if ($tabla === 'educandos') {
            // Usuarios relacionados con cada educando y su relación, para la fila desplegable.
            // Solo para quien ve todos los educandos y la lista de usuarios (scouters y
            // administración); los tutores no los reciben (decisión del usuario, 2026-12-09).
            $relacionados = null;
            if (tienePermiso('educandos.ver_todos') && tienePermiso('usuarios.ver')) {
                $relacionados = [];
                // E-32: con su email y teléfono, para contactar con la familia desde aquí (los
                // monitores ya no los reciben en la lista de usuarios).
                $stmt = $db->query(
                    'SELECT ue.id_educando, u.nombre, u.apellidos, u.email, u.telefono, ue.relacion
                     FROM usuarios_educandos ue
                     JOIN usuarios u ON u.id = ue.id_usuario
                     ORDER BY u.apellidos, u.nombre'
                );
                foreach ($stmt->fetchAll() as $fila) {
                    $relacionados[$fila['id_educando']][] = [
                        'nombre' => $fila['nombre'] . ' ' . $fila['apellidos'],
                        'relacion' => $fila['relacion'],
                        'email' => $fila['email'],
                        'telefono' => $fila['telefono'],
                    ];
                }
            }
            // E-20: permisos de todos los educandos en una sola consulta. Los ve quien ya ve la
            // tabla (los tutores, los de sus educandos, que son los únicos que reciben).
            $permisos = PermisoEducando::deTodos($db);
            foreach ($registros as &$registro) {
                $registro['seccion'] = seccionEducando($db, $registro['naz'] ?? null);
                $registro['permisos'] = $permisos[$registro['id']] ?? (object) [];
                // E-24: años cumplidos hoy, para mostrarlos junto a la fecha de nacimiento.
                $registro['edad'] = edadEnFecha($registro['naz'] ?? null);
                if ($relacionados !== null) {
                    $registro['relacionados'] = $relacionados[$registro['id']] ?? [];
                }
            }
            unset($registro);
        }
        responder([
            'tabla' => $tabla,
            'columnas' => $columnas,
            'registros' => $registros,
            'primaryKey' => $clavePrimaria,
        ] + ($tabla === 'educandos' ? ['permisos_educando' => PermisoEducando::nombres()] : []));

    case 'columnas':
        $tabla = $_GET['tabla'] ?? '';
        exigirPermisoTabla($usuario, $tabla, 'lectura');
        if ($tabla === '') {
            responder(['error' => texto('errores.comun.sin_tabla')]);
        }
        $columnas = obtenerColumnas($db, $tabla);
        if ($tabla === 'usuarios') {
            // Los cargos se eligen con un control propio, no con la columna antigua.
            // E-32: sin usuarios.gestionar, tampoco los datos personales ni los de contacto.
            $ocultas = tienePermiso('usuarios.gestionar')
                ? ['rol']
                : ['rol', ...Usuario::DATOS_PERSONALES, ...Usuario::DATOS_CONTACTO];
            $columnas = array_values(array_filter($columnas, fn($columna) => !in_array($columna['name'], $ocultas, true)));
        }
        responder($columnas);

    case 'asistencia_evento':
        // E-22 (parte 1): estado de la asistencia de un evento para monitores y administración:
        // datos del evento, plazo para responder (E-18), recuento por sección para la gráfica y
        // una fila por educando convocado. Los tutores no tienen asistencia.ver_todas → 403.
        exigirPermiso('asistencia.ver_todas');
        $eventoId = (int) ($_GET['evento'] ?? 0);
        $stmt = $db->prepare(
            'SELECT id, nombre, fecha_inicio, fecha_fin, lugar, circular FROM eventos WHERE id = ?'
        );
        $stmt->execute([$eventoId]);
        $evento = $stmt->fetch();
        if (!$evento) {
            responder(['error' => texto('errores.comun.evento_no_existe')], 404);
        }
        $evento['circular'] = (bool) $evento['circular'];
        $convocatorias = tablaExiste($db, 'eventos_secciones')
            ? (Evento::convocatoriasDeTodos($db)[$eventoId] ?? [])
            : [];
        $ventana = Evento::ventanaRespuestas($db, $eventoId);
        responder([
            'evento' => $evento,
            'convocatorias' => $convocatorias,
            'plazo' => [
                'desde' => $ventana['desde']?->format('Y-m-d H:i:s'),
                'hasta' => $ventana['hasta']->format('Y-m-d H:i:s'),
                'abierto' => $ventana['abierta'],
            ],
            // E-22 (parte 2): qué puede hacer con las circulares (la vista solo pinta los
            // iconos; archivo.php y documentos.php vuelven a comprobarlo).
            'permisos' => [
                'ver_circulares' => tienePermiso('documentos.ver_todos'),
                'revisar_circulares' => tienePermiso('documentos.revisar'),
                // E-32: el monitor ya no entrega la autorización de ausencia por la familia.
                // E-87: sí corrige la respuesta y adjunta la circular que llega por otro medio.
                'corregir' => tienePermiso('asistencia.corregir'),
            ],
            'ausencia_disponible' => ausenciaDisponible($db),
        ] + estadoAsistenciaEvento($db, $evento, $convocatorias));

    case 'asistencia_corregir':
        // E-87: un monitor corrige la respuesta de un educando cuando la familia avisa por otro
        // medio (correo, teléfono), también fuera de plazo. Queda en el registro de accesos.
        exigirPermiso('asistencia.corregir');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        $datos = (array) json_decode(file_get_contents('php://input'), true);
        $eventoId = (int) ($datos['evento'] ?? 0);
        $educando = Educando::buscar($db, (int) ($datos['educando'] ?? 0));
        $estado = $datos['estado'] ?? '';
        $stmt = $db->prepare('SELECT 1 FROM eventos WHERE id = ?');
        $stmt->execute([$eventoId]);
        if (!$stmt->fetchColumn() || $educando === null || !$educando->estaActivo()
            || !in_array($estado, ['pendiente', 'si', 'no'], true)
            || !Evento::convocaA(Evento::convocatoriasDeTodos($db)[$eventoId] ?? [],
                array_filter([seccionEducando($db, $educando->nacimiento)]))) {
            responder(['error' => texto('errores.tutor.asistencia_no_valida')], 400);
        }
        $stmt = $db->prepare('SELECT estado FROM educandos_asistencias WHERE id_evento = ? AND id_educando = ?');
        $stmt->execute([$eventoId, $educando->id]);
        $anterior = $stmt->fetchColumn() ?: 'pendiente';
        if ($anterior !== $estado) {
            // La circular ya entregada no se toca: deja de verse si no asiste y vuelve si se corrige.
            $db->prepare(
                'INSERT INTO educandos_asistencias (id_educando, id_evento, estado) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE estado = VALUES(estado)'
            )->execute([$educando->id, $eventoId, $estado]);
            registrarAcceso($db, $usuario, 'corregir', 'asistencia', $educando->id,
                "evento {$eventoId}: {$anterior} → {$estado}");
        }
        responder(['ok' => true]);

    case 'educandos_usuario':
        exigirPermiso('usuarios.gestionar');
        $usuarioId = (int) ($_GET['usuario'] ?? 0);
        $stmt = $db->prepare(
            'SELECT e.id, e.nombre, e.apellidos, ue.relacion
             FROM educandos e
             JOIN usuarios_educandos ue ON ue.id_educando = e.id
             WHERE ue.id_usuario = ?
             ORDER BY e.naz IS NULL, e.naz, e.apellidos, e.nombre'
        );
        $stmt->execute([$usuarioId]);
        responder($stmt->fetchAll());

    case 'crear':
    case 'editar':
        $tabla = $_POST['tabla'] ?? '';
        $datos = json_decode($_POST['datos'] ?? '{}', true);
        if ($tabla === '' || !is_array($datos)) {
            responder(['error' => texto('errores.comun.datos_incorrectos')]);
        }
        if ($tabla === 'facturas') {
            responder(['error' => texto('errores.comun.facturas_en_su_vista')], 400);
        }
        exigirPermisoTabla($usuario, $tabla, 'escritura');
        if ($tabla === 'eventos' && !tablaExiste($db, 'eventos_secciones')) {
            responder([
                'error' => texto('errores.comun.falta_migracion', ['tabla' => 'eventos_secciones'])
            ], 500);
        }
        // Educandos del usuario: [id_educando => relación o null]. E-24: cada uno llega como
        // {id, relacion}; se sigue aceptando solo el id (relación sin indicar).
        $educandosRelacionados = [];
        if ($tabla === 'usuarios') {
            foreach ((array) ($datos['educandos_relacionados'] ?? []) as $vinculo) {
                $idEducando = filter_var(is_array($vinculo) ? ($vinculo['id'] ?? null) : $vinculo, FILTER_VALIDATE_INT);
                if ($idEducando === false) {
                    continue;
                }
                $relacion = is_array($vinculo) ? ($vinculo['relacion'] ?? null) : null;
                $relacion = $relacion === '' ? null : $relacion;
                if ($relacion !== null && !in_array($relacion, Usuario::RELACIONES, true)) {
                    responder(['error' => texto('errores.tablas.relacion_no_valida')], 400);
                }
                $educandosRelacionados[$idEducando] = $relacion;
            }
        }
        $convocatorias = $tabla === 'eventos'
            ? ($datos['convocatorias'] ?? [])
            : [];
        // Cargos del usuario (E-13): null si no se envían al editar (se conservan).
        $rolesUsuario = $tabla === 'usuarios' && isset($datos['roles']) && is_array($datos['roles'])
            ? array_values(array_unique(array_map('strval', $datos['roles'])))
            : null;
        unset($datos['educandos_relacionados']);
        unset($datos['convocatorias']);
        unset($datos['roles']);
        $columnas = obtenerColumnas($db, $tabla);
        $permitidas = array_column(array_filter($columnas, fn($columna) => !$columna['pk']), 'name');
        $datosValidos = array_intersect_key($datos, array_flip($permitidas));
        // E-100: la baja no se escribe a mano: se da y se quita con sus rutas (borrar y reactivar_educando).
        if ($tabla === 'educandos') {
            unset($datosValidos['fecha_baja']);
        }
        if ($tabla === 'eventos') {
            if (!isset($datosValidos['tipo'])
                || !is_string($datosValidos['tipo'])) {
                responder(['error' => texto('errores.tablas.tipo_evento_obligatorio'), 'campo' => 'tipo'], 400);
            }
            $tipoStmt = $db->prepare(
                'SELECT 1 FROM tipos_evento WHERE codigo = ?'
            );
            $tipoStmt->execute([$datosValidos['tipo']]);
            if (!$tipoStmt->fetchColumn()) {
                responder(['error' => texto('errores.tablas.tipo_evento_no_existe'), 'campo' => 'tipo'], 400);
            }
            if (array_key_exists('circular', $datosValidos)) {
                $datosValidos['circular'] = filter_var(
                    $datosValidos['circular'],
                    FILTER_VALIDATE_BOOLEAN
                ) ? 1 : 0;
            }
        }
        foreach ($columnas as $columna) {
            if (
                $columna['tipo_formulario'] === 'BOOLEAN'
                && array_key_exists($columna['name'], $datosValidos)
            ) {
                $datosValidos[$columna['name']] = in_array(
                    strtolower((string) $datosValidos[$columna['name']]),
                    ['1', 'true', 'si', 'sí', 'yes'],
                    true
                ) ? 1 : 0;
            }
        }
        // E-24: la fecha de nacimiento es obligatoria (con ella se calculan la edad y la sección).
        if ($tabla === 'educandos' && ($ruta === 'crear' || array_key_exists('naz', $datosValidos))
            && trim((string) ($datosValidos['naz'] ?? '')) === '') {
            responder(['error' => texto('errores.tablas.nacimiento_obligatorio'), 'campo' => 'naz'], 400);
        }
        // E-59: sin esto, el DNI repetido lo rechaza la base (UNIQUE) y sale un error 500.
        if ($tabla === 'educandos' && array_key_exists('DNI', $datosValidos)) {
            $datosValidos['DNI'] = trim((string) $datosValidos['DNI']);
            $dniStmt = $db->prepare('SELECT 1 FROM educandos WHERE DNI = ? AND id <> ?');
            $dniStmt->execute([$datosValidos['DNI'], $ruta === 'editar' ? (int) ($_POST['id'] ?? 0) : 0]);
            if ($dniStmt->fetchColumn()) {
                responder(['error' => texto('errores.tablas.dni_educando_repetido'), 'campo' => 'DNI'], 400);
            }
        }
        if ($tabla === 'usuarios') {
            // La contraseña se guarda siempre con password_hash. Al editar, si llega
            // vacía se conserva la actual; al crear es obligatoria.
            $contrasena = (string) ($datosValidos['contraseña'] ?? '');
            unset($datosValidos['contraseña']);
            if ($contrasena === '' && $ruta === 'crear') {
                responder(['error' => texto('errores.tablas.contrasena_obligatoria'), 'campo' => 'contraseña'], 400);
            }
            if ($contrasena !== '') {
                $errorContrasena = validarContrasena($contrasena);
                if ($errorContrasena !== null) {
                    responder(['error' => $errorContrasena, 'campo' => 'contraseña'], 400);
                }
                $datosValidos['contraseña'] = cifrarContrasena($contrasena);
            }
            unset($datosValidos['rol']);
            // E-95: con un espacio detrás, el mismo correo o teléfono contaría como otro distinto.
            foreach (Usuario::DATOS_CONTACTO as $campo) {
                if (isset($datosValidos[$campo])) {
                    $datosValidos[$campo] = trim((string) $datosValidos[$campo]);
                }
            }
            // E-24: DNI y domicilio son opcionales; si llegan, se limpian y se comprueban.
            foreach (Usuario::DATOS_PERSONALES as $campo) {
                if (array_key_exists($campo, $datosValidos)) {
                    $valor = trim((string) ($datosValidos[$campo] ?? ''));
                    $datosValidos[$campo] = $valor === '' ? null : $valor;
                }
            }
            if (isset($datosValidos['DNI'])) {
                $datosValidos['DNI'] = strtoupper($datosValidos['DNI']);
                if (!preg_match('/^([0-9]{8}|[XYZ][0-9]{7})[A-Z]$/', $datosValidos['DNI'])) {
                    responder(['error' => texto('errores.tablas.dni_no_valido'), 'campo' => 'DNI'], 400);
                }
                $dniStmt = $db->prepare('SELECT 1 FROM usuarios WHERE DNI = ? AND id <> ?');
                $dniStmt->execute([$datosValidos['DNI'], $ruta === 'editar' ? (int) ($_POST['id'] ?? 0) : 0]);
                if ($dniStmt->fetchColumn()) {
                    responder(['error' => texto('errores.tablas.dni_repetido'), 'campo' => 'DNI'], 400);
                }
            }
            if (isset($datosValidos['codigo_postal']) && !preg_match('/^[0-9]{5}$/', $datosValidos['codigo_postal'])) {
                responder(['error' => texto('errores.tablas.codigo_postal'), 'campo' => 'codigo_postal'], 400);
            }
            if ($rolesUsuario === null && $ruta === 'crear') {
                responder(['error' => texto('errores.cargos.sin_basico')], 400);
            }
            if ($rolesUsuario !== null) {
                $errorRoles = validarRolesUsuario($db, $rolesUsuario);
                if ($errorRoles !== null) {
                    responder(['error' => $errorRoles], 400);
                }
                // Mientras exista la columna antigua usuarios.rol (hasta la segunda
                // migración) se mantiene igual que el cargo básico.
                if (existeColumnaRolAntigua($db)) {
                    $basicoStmt = $db->prepare(
                        'SELECT codigo FROM roles WHERE basico = 1 AND codigo IN ('
                        . implode(',', array_fill(0, count($rolesUsuario), '?')) . ')'
                    );
                    $basicoStmt->execute($rolesUsuario);
                    $datosValidos['rol'] = $basicoStmt->fetchColumn();
                }
            }
        }
        // Todo el guardado va en una transacción: si algo falla (cargos que dejarían
        // el sistema sin administrador…), no queda a medias.
        $db->beginTransaction();

        if ($ruta === 'crear') {
            $nombres = array_keys($datosValidos);
            $sql = 'INSERT INTO `' . str_replace('`', '``', $tabla) . '` (`'
                . implode('`,`', array_map(fn($nombre) => str_replace('`', '``', $nombre), $nombres))
                . '`) VALUES (' . implode(',', array_fill(0, count($nombres), '?')) . ')';
            try {
                $db->prepare($sql)->execute(array_values($datosValidos));
            } catch (PDOException $error) {
                responderDatoRechazado($db, $error);
            }
            $registroId = (int) $db->lastInsertId();
        } else {
            $id = $_POST['id'] ?? '';
            $pk = array_values(array_filter($columnas, fn($columna) => $columna['pk']))[0]['name'] ?? 'id';
            $cambios = array_map(
                fn($nombre) => '`' . str_replace('`', '``', $nombre) . '` = ?',
                array_keys($datosValidos)
            );
            $sql = 'UPDATE `' . str_replace('`', '``', $tabla) . '` SET '
                . implode(',', $cambios) . ' WHERE `' . $pk . '` = ?';
            try {
                $db->prepare($sql)->execute([...array_values($datosValidos), $id]);
            } catch (PDOException $error) {
                responderDatoRechazado($db, $error);
            }
            $registroId = (int) $id;
        }
        if ($tabla === 'usuarios') {
            $usuarioGuardado = Usuario::buscar($db, $registroId);
            $usuarioGuardado->asignarEducandos($db, $educandosRelacionados);
            if ($rolesUsuario !== null) {
                $usuarioGuardado->asignarCargos($db, $rolesUsuario);
            }
            if (usuariosQueGestionanRoles($db) === 0) {
                $db->rollBack();
                responder(['error' => texto('errores.cargos.sin_gestor')], 400);
            }
            // E-52: la contraseña que pone el administrador es provisional (hay que cambiarla
            // al entrar) y cierra las sesiones abiertas de ese usuario. Si se cambia la suya
            // desde aquí, la ha elegido él: es definitiva y solo se cierran sus otras sesiones.
            $contrasenaPropia = $registroId === (int) $usuario['id'];
            if ($contrasena !== '') {
                $contrasenaPropia
                    ? ContrasenaUsuario::marcarDefinitiva($db, $registroId)
                    : ContrasenaUsuario::marcarProvisional($db, $registroId);
            }
        }
        if ($tabla === 'eventos') {
            $seccionesValidas = $db->query(
                'SELECT codigo FROM secciones'
            )->fetchAll(PDO::FETCH_COLUMN);
            $convocatorias = array_values(array_intersect(
                $seccionesValidas,
                array_unique(array_map('strval', is_array($convocatorias)
                    ? $convocatorias : []))
            ));
            $db->prepare('DELETE FROM eventos_secciones WHERE id_evento = ?')
                ->execute([$registroId]);
            $seccionStmt = $db->prepare(
                'INSERT INTO eventos_secciones (id_evento, seccion) VALUES (?, ?)'
            );
            foreach ($convocatorias as $seccion) {
                $seccionStmt->execute([$registroId, $seccion]);
            }
        }
        $db->commit();
        if ($tabla === 'usuarios' && $contrasena !== '' && $ruta === 'editar') {
            if ($contrasenaPropia) {
                session_regenerate_id(true);
                $_SESSION['inicio'] = time();
            }
            registrarAcceso($db, $usuario, 'cambiar_contrasena', 'cuenta', null,
                $contrasenaPropia ? 'propia' : 'usuario ' . $registroId);
        }
        // E-17: si han cambiado la fecha o el nombre del evento, sus fotos van a su carpeta nueva.
        if ($tabla === 'eventos') {
            recolocarFotosEvento($db, $registroId);
        }
        responder(['ok' => true]);

    case 'contenido_evento':
        // E-93: qué se perdería al borrar un evento, para avisar antes.
        exigirPermisoTabla($usuario, 'eventos', 'borrado');
        responder(Evento::contenido($db, (int) ($_GET['id'] ?? 0)));

    case 'borrar':
        $tabla = $_POST['tabla'] ?? '';
        $id = $_POST['id'] ?? '';
        if ($tabla === 'facturas') {
            responder(['error' => texto('errores.comun.facturas_en_su_vista')], 400);
        }
        exigirPermisoTabla($usuario, $tabla, 'borrado');
        $columnas = obtenerColumnas($db, $tabla);
        $pk = array_values(array_filter($columnas, fn($columna) => $columna['pk']))[0]['name'] ?? 'id';
        // E-38: un educando nunca se borra aquí: se da de baja. El borrado definitivo, con sus
        // archivos, es el de los datos vencidos (ruta conservacion) o, uno a uno, el del
        // administrador (ruta eliminar_educando, E-86).
        if ($tabla === 'educandos') {
            $educando = Educando::buscar($db, (int) $id);
            if ($educando === null) {
                responder(['error' => texto('errores.conservacion.educando_no_existe')], 404);
            }
            if (!$educando->estaActivo()) {
                responder(['error' => texto('errores.conservacion.educando_ya_de_baja')], 400);
            }
            $db->prepare('UPDATE educandos SET fecha_baja = ? WHERE id = ? AND fecha_baja IS NULL')
                ->execute([date('Y-m-d'), $educando->id]);
            responder(['ok' => true]);
        }
        // E-41: al borrar un evento, sus fotos se conservan (la clave foránea pone id_evento a
        // NULL): quedan como «sin evento concreto» de su tipo y su ronda, y sus archivos no se tocan.
        // E-93: sus circulares y autorizaciones de ausencia sí se borran del disco.
        if ($tabla === 'eventos') {
            $contenido = Evento::contenido($db, (int) $id);
            try {
                $archivosBorrados = Evento::eliminar($db, (int) $id);
            } catch (Throwable $error) {
                responder(['error' => texto('errores.comun.borrado_incompleto', ['detalle' => $error->getMessage()])], 500);
            }
            registrarAcceso($db, $usuario, 'eliminar', 'evento', null, 'evento ' . (int) $id . ', '
                . $contenido['respuestas'] . ' respuestas, ' . $contenido['circulares'] . ' circulares, '
                . $contenido['ausencias'] . ' ausencias, ' . $archivosBorrados . ' archivos');
            responder(['ok' => true, 'archivos' => $archivosBorrados]);
        }
        $sql = 'DELETE FROM `' . str_replace('`', '``', $tabla) . '` WHERE `' . $pk . '` = ?';
        $db->beginTransaction();
        if ($tabla === 'usuarios') {
            // E-32: sus facturas se quedan, con su nombre (antes impedían borrarlo).
            Usuario::conservarFacturas($db, (int) $id);
        }
        try {
            $db->prepare($sql)->execute([$id]);
        } catch (PDOException $error) {
            responderDatoRechazado($db, $error);
        }
        if ($tabla === 'usuarios' && usuariosQueGestionanRoles($db) === 0) {
            $db->rollBack();
            responder(['error' => texto('errores.cargos.sin_gestor_borrar')], 400);
        }
        $db->commit();
        responder(['ok' => true]);

    default:
        responder(['error' => texto('errores.comun.ruta_no_encontrada')]);
}
