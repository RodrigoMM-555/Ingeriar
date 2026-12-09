<?php

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../dominio/Educando.php';
require_once __DIR__ . '/../dominio/Evento.php';
require_once __DIR__ . '/../auth/registro.php';


$db = obtenerConexion();
$usuario = exigirUsuario($db);
$tipo = $_GET['tipo'] ?? '';
$eventoId = (int) ($_GET['evento'] ?? 0);
$educandoId = (int) ($_GET['educando'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!tienePermiso('asistencia.responder_propios')) {
        http_response_code(403);
        exit('Solo los tutores pueden subir entregas');
    }
    if (
        $tipo !== 'entrega' || $eventoId < 1 || $educandoId < 1
        || !Educando::esTutorDe($db, $usuario['id'], $educandoId)
    ) {
        http_response_code(400);
        exit('Datos de entrega no válidos');
    }
    $eventoStmt = $db->prepare('SELECT circular, fecha_inicio, fecha_fin FROM eventos WHERE id = ?');
    $eventoStmt->execute([$eventoId]);
    $evento = $eventoStmt->fetch();
    if (!$evento || !$evento['circular']) {
        http_response_code(409);
        exit('Este evento no requiere circular');
    }
    // E-18: solo dentro del plazo de respuesta del evento (o de su tipo).
    $motivo = Evento::motivoVentanaCerrada(Evento::ventanaRespuestas($db, $eventoId));
    if ($motivo !== null) {
        http_response_code(409);
        exit($motivo);
    }

    $archivo = $_FILES['archivo'] ?? null;
    if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        exit('No se ha recibido ningún archivo válido');
    }
    if ($archivo['size'] > 10 * 1024 * 1024) {
        http_response_code(413);
        exit('El archivo no puede superar los 10 MB');
    }

    $permitidos = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($permitidos[$mime])) {
        http_response_code(415);
        exit('Tipo de archivo no permitido');
    }

    $educandoStmt = $db->prepare(
        'SELECT nombre, apellidos, naz FROM educandos WHERE id = ?'
    );
    $educandoStmt->execute([$educandoId]);
    $educando = $educandoStmt->fetch();
    $secciones = $db->query(
        'SELECT codigo, edad_minima, edad_maxima FROM secciones
         WHERE activo = 1 ORDER BY orden, nombre'
    )->fetchAll();
    // E-16: la circular va a la ronda del evento (no a la del día en que se sube) y a la
    // sección que tendrá entonces, porque las rondas vencidas se borran enteras.
    $fechaEvento = new DateTimeImmutable($evento['fecha_inicio']);
    $seccion = $educando
        ? seccionDeEducandoConCatalogo(
            $educando['naz'] ?? null,
            $secciones,
            $fechaEvento
        )
        : null;
    if (!$educando || !$seccion) {
        http_response_code(409);
        exit('El educando no tiene una fecha de nacimiento válida para calcular su sección');
    }

    $nombreArchivo = bin2hex(random_bytes(16)) . '.' . $permitidos[$mime];
    $rutaRelativa = implode('/', [
        rondaActual($fechaEvento),
        $seccion,
        nombreCarpetaEducando($educandoId, $educando['nombre'], $educando['apellidos']),
        $nombreArchivo,
    ]);
    $directorio = __DIR__ . '/../../storage/documentos/' . dirname($rutaRelativa);
    if (!is_dir($directorio) && !mkdir($directorio, 0750, true)) {
        http_response_code(500);
        exit('No se pudo preparar el almacenamiento');
    }
    $destino = __DIR__ . '/../../storage/documentos/' . $rutaRelativa;
    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        http_response_code(500);
        exit('No se pudo guardar el archivo');
    }

    // E-22: si ya había una circular, el archivo anterior se borra al guardar la nueva.
    $anteriorStmt = $db->prepare(
        'SELECT archivo_entrega FROM educandos_asistencias WHERE id_educando = ? AND id_evento = ?'
    );
    $anteriorStmt->execute([$educandoId, $eventoId]);
    $anterior = $anteriorStmt->fetchColumn();

    $stmt = $db->prepare(
        "INSERT INTO educandos_asistencias
            (id_educando, id_evento, estado, archivo_entrega)
         VALUES (?, ?, 'si', ?)
         ON DUPLICATE KEY UPDATE archivo_entrega = VALUES(archivo_entrega),
            -- E-22: una circular nueva hay que volver a revisarla.
            estado_circular = 'pendiente', observaciones_circular = NULL,
            circular_revisada_por = NULL, circular_revisada_en = NULL"
    );
    $stmt->execute([$educandoId, $eventoId, $rutaRelativa]);
    $base = realpath(__DIR__ . '/../../storage/documentos');
    $rutaAnterior = $anterior && $base !== false ? realpath($base . '/' . ltrim($anterior, '/')) : false;
    if ($rutaAnterior && str_starts_with($rutaAnterior, $base . DIRECTORY_SEPARATOR)
        && is_file($rutaAnterior) && $rutaAnterior !== realpath($destino)) {
        unlink($rutaAnterior);
    }
    registrarAcceso($db, $usuario, 'subir', 'entrega', $educandoId, 'evento ' . $eventoId);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'nombre' => $rutaRelativa]);
    exit;
}

if ($eventoId < 1) {
    http_response_code(400);
    exit('Evento no válido');
}

// E-22 (parte 2): las circulares entregadas de un evento en un ZIP, con el nombre de cada
// educando. Con &seccion=<código>, solo las de esa sección; sin sección, las de todas las
// secciones convocadas, en una carpeta por sección. Las cabeceras X-Circulares-* dicen
// cuántas van y cuántas faltan (educandos que asisten sin haberla entregado).
if ($tipo === 'zip') {
    if (!tienePermiso('documentos.ver_todos')) {
        http_response_code(403);
        exit('No tienes permisos para descargar las circulares');
    }
    if (!class_exists('ZipArchive')) {
        http_response_code(501);
        exit('El servidor no tiene la extensión zip de PHP (php-zip). Pide al administrador que la instale.');
    }
    $seccionPedida = (string) ($_GET['seccion'] ?? '');
    $eventoStmt = $db->prepare('SELECT nombre, circular FROM eventos WHERE id = ?');
    $eventoStmt->execute([$eventoId]);
    $evento = $eventoStmt->fetch();
    if (!$evento || !$evento['circular']) {
        http_response_code(404);
        exit('El evento no existe o no lleva circular');
    }
    // Misma sección que en la vista de asistencia (catálogo activo, edad de hoy).
    $secciones = $db->query(
        'SELECT codigo, nombre, edad_minima, edad_maxima FROM secciones WHERE activo = 1 ORDER BY orden, nombre'
    )->fetchAll();
    $nombresSeccion = array_column($secciones, 'nombre', 'codigo') + ['sin_seccion' => 'Sin sección'];
    $convocadas = Evento::convocatoriasDeTodos($db)[$eventoId] ?? [];
    $stmt = $db->prepare(
        "SELECT e.id, e.nombre, e.apellidos, e.naz, ea.archivo_entrega
         FROM educandos e
         JOIN educandos_asistencias ea ON ea.id_educando = e.id AND ea.id_evento = ? AND ea.estado = 'si'
         WHERE e.fecha_baja IS NULL
         ORDER BY e.apellidos, e.nombre"
    );
    $stmt->execute([$eventoId]);
    $base = realpath(__DIR__ . '/../../storage/documentos');
    $limpiar = fn(string $texto): string => trim(preg_replace('/[^\p{L}\p{N} .,_-]+/u', '', $texto));
    $archivos = [];
    $faltan = 0;
    foreach ($stmt->fetchAll() as $fila) {
        $seccion = seccionDeEducandoConCatalogo($fila['naz'], $secciones) ?: 'sin_seccion';
        if ($seccionPedida !== '' ? $seccion !== $seccionPedida : !Evento::convocaA($convocadas, [$seccion])) {
            continue;
        }
        $ruta = $fila['archivo_entrega'] && $base !== false
            ? realpath($base . '/' . ltrim($fila['archivo_entrega'], '/'))
            : false;
        if ($ruta === false || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
            $faltan++;
            continue;
        }
        // «Apellidos, Nombre.pdf», solo con letras, números, espacios y signos sencillos; con
        // todas las secciones, dentro de la carpeta de la suya.
        $nombre = $limpiar($fila['apellidos'] . ', ' . $fila['nombre']);
        $nombre = ($nombre !== '' ? $nombre : 'educando-' . $fila['id']);
        if ($seccionPedida === '') {
            $nombre = ($limpiar($nombresSeccion[$seccion] ?? $seccion) ?: $seccion) . '/' . $nombre;
        }
        $extension = pathinfo($ruta, PATHINFO_EXTENSION);
        if (isset($archivos[$nombre . '.' . $extension])) {
            $nombre .= ' (' . $fila['id'] . ')';
        }
        $archivos[$nombre . '.' . $extension] = $ruta;
    }
    if (!$archivos) {
        http_response_code(404);
        exit('No hay circulares entregadas' . ($seccionPedida !== '' ? ' en esta sección' : '')
            . ($faltan ? " (faltan $faltan)" : ''));
    }
    $temporal = tempnam(sys_get_temp_dir(), 'ingeriar-zip-');
    $zip = new ZipArchive();
    if ($temporal === false || $zip->open($temporal, ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        exit('No se pudo preparar el ZIP');
    }
    foreach ($archivos as $nombre => $ruta) {
        $zip->addFile($ruta, $nombre);
    }
    $zip->close();
    registrarAcceso($db, $usuario, 'descargar', 'circulares', null,
        'evento ' . $eventoId . ', ' . ($seccionPedida !== '' ? 'sección ' . $seccionPedida : 'todas las secciones')
        . ': ' . count($archivos) . ' circulares');
    $nombreZip = 'circulares-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $evento['nombre']) ?: 'evento')), '-')
        . ($seccionPedida !== '' ? '-' . preg_replace('/[^a-z0-9_]/', '', $seccionPedida) : '') . '.zip';
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($temporal));
    header('Content-Disposition: attachment; filename="' . $nombreZip . '"');
    header('X-Circulares-Entregadas: ' . count($archivos));
    header('X-Circulares-Faltan: ' . $faltan);
    readfile($temporal);
    unlink($temporal);
    exit;
}

$stmt = $db->prepare(
    "SELECT e.circular, ea.archivo_entrega,
            COALESCE(ea.estado, 'pendiente') AS estado
     FROM eventos e
     LEFT JOIN educandos_asistencias ea
       ON ea.id_evento = e.id AND ea.id_educando = ?
     WHERE e.id = ?"
);
$stmt->execute([$educandoId ?: null, $eventoId]);
$registro = $stmt->fetch();
$baseDocumentos = realpath(__DIR__ . '/../../storage/documentos');

if (!$registro) {
    http_response_code(404);
    exit('No se encontró el evento');
}

if ($tipo === 'circular') {
    if (!$registro['circular']) {
        http_response_code(404);
        exit('Este evento no tiene circular');
    }
    // E-14: la circular de participación es la plantilla del catálogo documentos_base.
    $nombre = null;
    try {
        $plantilla = $db->query(
            "SELECT archivo_plantilla FROM documentos_base
             WHERE tipo = 'participacion' AND activo = 1 AND archivo_plantilla IS NOT NULL
             ORDER BY orden LIMIT 1"
        )->fetchColumn();
        if ($plantilla) {
            $nombre = 'biblioteca/' . basename($plantilla);
        }
    } catch (PDOException $error) {
        // Base anterior a E-14: falta ejecutar la migración de documentación.
    }
    if ($nombre === null) {
        http_response_code(404);
        exit('El grupo todavía no ha subido la circular de participación (Configuración → Documentos base)');
    }
    $ruta = $baseDocumentos !== false
        ? realpath($baseDocumentos . '/' . $nombre)
        : false;
} elseif ($tipo === 'entrega' || $tipo === 'preview') {
    if ($registro['estado'] !== 'si') {
        http_response_code(409);
        exit('La entrega solo está disponible cuando se confirma la asistencia');
    }
    // Ver todas las entregas, o solo las de sus educandos si es su tutor.
    if (!tienePermiso('documentos.ver_todos')
        && !(tienePermiso('asistencia.responder_propios')
            && Educando::esTutorDe($db, $usuario['id'], $educandoId))) {
        http_response_code(403);
        exit('No tienes permisos para este documento');
    }
    $nombre = $registro['archivo_entrega'];
    $ruta = $baseDocumentos !== false
        ? realpath($baseDocumentos . '/' . ltrim((string) $nombre, '/'))
        : false;
} else {
    http_response_code(400);
    exit('Tipo de archivo no válido');
}

$baseDocumentos ??= realpath(__DIR__ . '/../../storage/documentos');
if (
    !$nombre || $ruta === false || !is_file($ruta)
    || $baseDocumentos === false
    || !str_starts_with($ruta, $baseDocumentos . DIRECTORY_SEPARATOR)
) {
    http_response_code(404);
    exit('No existe el archivo solicitado');
}

// Las entregas son documentación personal del educando: cada acceso queda registrado.
if ($tipo === 'entrega' || $tipo === 'preview') {
    registrarAcceso(
        $db,
        $usuario,
        $tipo === 'entrega' ? 'ver' : 'previsualizar',
        'entrega',
        $educandoId,
        'evento ' . $eventoId
    );
}

$mime = mime_content_type($ruta) ?: 'application/octet-stream';
if ($tipo === 'preview' && $mime === 'application/pdf') {
    $prefijo = tempnam(sys_get_temp_dir(), 'ingeriar-preview-');
    if ($prefijo === false) {
        http_response_code(500);
        exit('No se pudo preparar la previsualización');
    }
    unlink($prefijo);
    $proceso = proc_open(
        [
            'pdftoppm', '-f', '1', '-l', '1', '-png', '-singlefile',
            '-scale-to', '500', $ruta, $prefijo
        ],
        [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $tuberias
    );
    if (!is_resource($proceso)) {
        http_response_code(500);
        exit('No se pudo generar la previsualización');
    }
    stream_get_contents($tuberias[1]);
    $error = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    $vista = $prefijo . '.png';
    if ($codigo !== 0 || !is_file($vista)) {
        http_response_code(500);
        exit('No se pudo generar la primera página del PDF: ' . trim($error));
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($vista));
    readfile($vista);
    unlink($vista);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($ruta));
header('Content-Disposition: inline; filename="' . basename($nombre) . '"');
readfile($ruta);
