<?php

// E-95: los errores de este archivo van en texto (comun.php).
const ERRORES_EN_TEXTO = true;

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../dominio/Educando.php';
require_once __DIR__ . '/../dominio/Evento.php';
require_once __DIR__ . '/../dominio/CircularEvento.php';
require_once __DIR__ . '/../dominio/ZipDocumentacion.php';
require_once __DIR__ . '/../auth/registro.php';

// Archivos de los eventos (circulares y, desde E-21, autorizaciones de ausencia).
// Rutas (?tipo=):
//   POST entrega             el tutor sube la circular de participación de su educando; E-87: o un
//                            monitor, si la familia la ha enviado por otro medio (también fuera de plazo)
//   POST ausencia            E-21: el tutor sube la autorización de ausencia en plazo (E-32: los
//                            monitores ya no la entregan en nombre de la familia)
//   POST zip_fichas          E-89: fichas de una sección o la carpeta de un educando
//   GET  circular            plantilla en blanco de la circular de participación; con
//                            &educando=, rellena con sus datos, los del evento y los del tutor (E-28)
//   GET  plantilla_ausencia  E-28: autorización de ausencia rellena para &educando= (en blanco
//                            se descarga desde documentos.php?accion=plantilla)
//   GET  entrega | preview   la circular entregada (o la imagen de su primera página)
//   GET  ausencia | preview_ausencia   lo mismo con la autorización de ausencia
//   POST zip                 E-88: documentación de los educandos de un evento (sustituye al de E-22)

const FORMATOS_ENTREGA = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];

function salirCon(int $codigo, string $mensaje): never
{
    http_response_code($codigo);
    exit($mensaje);
}

// Comprueba el archivo subido (tamaño y tipo real) y devuelve su extensión.
function extensionArchivoSubido(): string
{
    $archivo = $_FILES['archivo'] ?? null;
    if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
        salirCon(400, texto('errores.archivo.no_valido'));
    }
    $maximo = tamanoMaximoArchivos();
    if ($archivo['size'] > $maximo) {
        salirCon(413, texto('errores.comun.archivo_grande', ['n' => intdiv($maximo, 1024 * 1024)]));
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset(FORMATOS_ENTREGA[$mime])) {
        salirCon(415, texto('errores.archivo.tipo'));
    }
    return FORMATOS_ENTREGA[$mime];
}

// E-16: los archivos de un evento van a la ronda del evento (no a la del día en que se
// suben) y a la sección que tendrá entonces el educando, porque las rondas vencidas se
// borran enteras. Guarda el archivo subido con ese nombre y devuelve su ruta relativa.
function guardarEnCarpetaDelEvento(PDO $db, int $educandoId, string $fechaInicio, string $nombreArchivo): string
{
    $educandoStmt = $db->prepare('SELECT nombre, apellidos, naz FROM educandos WHERE id = ?');
    $educandoStmt->execute([$educandoId]);
    $educando = $educandoStmt->fetch();
    $secciones = $db->query(
        'SELECT codigo, edad_minima, edad_maxima FROM secciones
         WHERE activo = 1 ORDER BY orden, nombre'
    )->fetchAll();
    $fechaEvento = new DateTimeImmutable($fechaInicio);
    $seccion = $educando
        ? seccionDeEducandoConCatalogo($educando['naz'] ?? null, $secciones, $fechaEvento)
        : null;
    if (!$educando || !$seccion) {
        salirCon(409, texto('errores.archivo.sin_nacimiento'));
    }
    $rutaRelativa = implode('/', [
        rondaActual($fechaEvento),
        $seccion,
        nombreCarpetaEducando($educandoId, $educando['nombre'], $educando['apellidos']),
        $nombreArchivo,
    ]);
    $directorio = __DIR__ . '/../../storage/documentos/' . dirname($rutaRelativa);
    if (!is_dir($directorio) && !mkdir($directorio, 0750, true)) {
        salirCon(500, texto('errores.archivo.almacenamiento'));
    }
    if (!move_uploaded_file($_FILES['archivo']['tmp_name'], __DIR__ . '/../../storage/documentos/' . $rutaRelativa)) {
        salirCon(500, texto('errores.comun.archivo_no_guardado'));
    }
    return $rutaRelativa;
}

// Borra un archivo sustituido, si está dentro de storage/documentos y no es el nuevo.
function borrarArchivoAnterior(?string $anterior, string $nuevo): void
{
    $base = realpath(__DIR__ . '/../../storage/documentos');
    $rutaAnterior = $anterior && $base !== false ? realpath($base . '/' . ltrim($anterior, '/')) : false;
    if ($rutaAnterior && str_starts_with($rutaAnterior, $base . DIRECTORY_SEPARATOR)
        && is_file($rutaAnterior) && $rutaAnterior !== realpath($base . '/' . $nuevo)) {
        unlink($rutaAnterior);
    }
}

$db = obtenerConexion();
$usuario = exigirUsuario($db);
$tipo = $_GET['tipo'] ?? '';
$eventoId = (int) ($_GET['evento'] ?? 0);
$educandoId = (int) ($_GET['educando'] ?? 0);

// Comprueba lo común a las descargas en ZIP y devuelve la contraseña pedida ('' = sin ella).
function contrasenaZip(): string
{
    if (!tienePermiso('documentos.ver_todos')) {
        salirCon(403, texto('errores.archivo.descargar_documentacion'));
    }
    if (!class_exists('ZipArchive')) {
        salirCon(501, texto('errores.archivo.sin_zip'));
    }
    $contrasena = (string) ($_POST['contrasena'] ?? '');
    if ($contrasena !== '' && mb_strlen($contrasena) < 8) {
        salirCon(400, texto('errores.archivo.zip_contrasena'));
    }
    if ($contrasena !== '' && !ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
        salirCon(501, texto('errores.archivo.zip_sin_cifrado'));
    }
    return $contrasena;
}

// Crea el ZIP con lo reunido por ZipDocumentacion, lo deja en el registro y lo envía.
function enviarZip(PDO $db, array $usuario, array $reunido, string $contrasena, string $nombre, string $detalle, ?int $educandoId = null): never
{
    if (!$reunido['archivos']) {
        salirCon(404, texto('errores.archivo.zip_vacio'));
    }
    $temporal = ZipDocumentacion::crear($reunido, $contrasena);
    if ($temporal === null) {
        salirCon(500, texto('errores.archivo.zip_no_preparado'));
    }
    // Lleva datos de salud: el temporal se borra aunque se corte la descarga.
    register_shutdown_function(fn() => is_file($temporal) && unlink($temporal));
    $final = '; ' . count($reunido['archivos']) . ' archivos de ' . $reunido['educandos'] . ' educandos, '
        . ($contrasena !== '' ? 'con' : 'sin') . ' contraseña';
    registrarAcceso($db, $usuario, 'descargar', 'documentacion', $educandoId,
        mb_substr($detalle, 0, 250 - mb_strlen($final)) . $final);
    $limpio = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $nombre) ?: 'documentacion')), '-');
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize($temporal));
    header('Content-Disposition: attachment; filename="documentacion-' . $limpio . '.zip"');
    header('Cache-Control: private, no-store');
    header('X-Documentos-Educandos: ' . $reunido['educandos']);
    header('X-Documentos-Faltan: ' . count($reunido['faltan']));
    readfile($temporal);
    exit;
}

// E-88: documentación de los educandos de un evento en un ZIP, para llevarla a la actividad:
// circular, ficha de inscripción y ficha sanitaria. Va por POST para que la contraseña no quede en
// la dirección ni en los registros de Apache. Campos: seccion (vacía = todas), documentos
// (separados por comas), todos (1 = también quien no asiste) y contrasena (opcional).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tipo === 'zip') {
    $contrasena = contrasenaZip();
    $eventoStmt = $db->prepare('SELECT id, nombre, circular FROM eventos WHERE id = ?');
    $eventoStmt->execute([$eventoId]);
    $evento = $eventoStmt->fetch();
    if (!$evento) {
        salirCon(404, texto('errores.comun.evento_no_encontrado'));
    }
    $documentos = array_values(array_intersect(
        ZipDocumentacion::DOCUMENTOS,
        explode(',', (string) ($_POST['documentos'] ?? ''))
    ));
    if (!$documentos) {
        salirCon(400, texto('errores.archivo.zip_sin_documentos'));
    }
    $seccion = (string) ($_POST['seccion'] ?? '');
    enviarZip($db, $usuario,
        ZipDocumentacion::reunir($db, $evento, $seccion, $documentos, ($_POST['todos'] ?? '') === '1'),
        $contrasena, $evento['nombre'] . ' ' . $seccion,
        'evento ' . $eventoId . ', ' . ($seccion !== '' ? 'sección ' . mb_substr($seccion, 0, 50) : 'todas las secciones')
            . ': ' . implode(', ', $documentos));
}

// E-89: desde la sección Documentación. Con &educando=, su carpeta entera (fichas y actividades);
// sin él, las fichas pedidas en «documentos» (códigos de documentos_base) de una sección o de todas.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tipo === 'zip_fichas') {
    $contrasena = contrasenaZip();
    $codigos = [];
    foreach ($db->query("SELECT codigo, nombre, obligatorio FROM documentos_base
        WHERE tipo = 'inscripcion' AND activo = 1 ORDER BY orden, nombre") as $documento) {
        $codigos[$documento['codigo']] = ['nombre' => $documento['nombre'], 'obligatorio' => (bool) $documento['obligatorio']];
    }
    if ($educandoId > 0) {
        // E-99: también la de uno dado de baja. Los ZIP de las secciones siguen sin ellos.
        $stmt = $db->prepare('SELECT id, nombre, apellidos FROM educandos WHERE id = ?');
        $stmt->execute([$educandoId]);
        $educando = $stmt->fetch() ?: salirCon(404, texto('errores.archivo.educando_no_encontrado'));
        enviarZip($db, $usuario, ZipDocumentacion::reunirEducando($db, $educando, $codigos), $contrasena,
            $educando['nombre'] . ' ' . $educando['apellidos'], 'carpeta de un educando', $educandoId);
    }
    $codigos = array_intersect_key($codigos, array_flip(explode(',', (string) ($_POST['documentos'] ?? ''))));
    if (!$codigos) {
        salirCon(400, texto('errores.archivo.zip_sin_documentos'));
    }
    $seccion = (string) ($_POST['seccion'] ?? '');
    enviarZip($db, $usuario, ZipDocumentacion::reunirFichas($db, $seccion, $codigos), $contrasena,
        (count($codigos) === 1 ? reset($codigos)['nombre'] : 'fichas') . ' ' . $seccion,
        ($seccion !== '' ? 'sección ' . mb_substr($seccion, 0, 50) : 'todas las secciones') . ': ' . implode(', ', array_keys($codigos)));
}

// E-21: autorización para ausentarse de la actividad. Opcional y solo si el educando
// asiste. La entrega su tutor dentro del plazo del evento (E-18). Va junto a la circular.
// E-32: los monitores ya no la entregan en nombre de la familia (decisión del usuario).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tipo === 'ausencia') {
    $esTutor = tienePermiso('asistencia.responder_propios') && Educando::esTutorDe($db, $usuario['id'], $educandoId);
    if (!$esTutor) {
        salirCon(403, texto('errores.archivo.ausencia_tus_educandos'));
    }
    $educando = Educando::buscar($db, $educandoId);
    if ($eventoId < 1 || $educando === null || !$educando->estaActivo()) {
        salirCon(400, texto('errores.archivo.entrega_no_valida'));
    }
    $disponible = $db->query(
        "SELECT activo FROM documentos_base WHERE codigo = 'autorizacion_ausencia' AND tipo = 'actividad'"
    )->fetchColumn();
    if (!$disponible) {
        salirCon(409, texto('errores.archivo.sin_ausencias'));
    }
    $eventoStmt = $db->prepare(
        "SELECT e.fecha_inicio, COALESCE(a.estado, 'pendiente') AS asistencia
         FROM eventos e
         LEFT JOIN educandos_asistencias a ON a.id_evento = e.id AND a.id_educando = ?
         WHERE e.id = ?"
    );
    $eventoStmt->execute([$educandoId, $eventoId]);
    $evento = $eventoStmt->fetch();
    if (!$evento) {
        salirCon(404, texto('errores.comun.evento_no_encontrado'));
    }
    if ($evento['asistencia'] !== 'si') {
        salirCon(409, texto('errores.archivo.ausencia_si_asiste'));
    }
    $motivo = Evento::motivoVentanaCerrada(Evento::ventanaRespuestas($db, $eventoId));
    if ($motivo !== null) {
        salirCon(409, $motivo);
    }
    $extension = extensionArchivoSubido();
    $rutaRelativa = guardarEnCarpetaDelEvento(
        $db, $educandoId, $evento['fecha_inicio'],
        'ausencia-evento-' . $eventoId . '-' . bin2hex(random_bytes(12)) . '.' . $extension
    );
    $anteriorStmt = $db->prepare('SELECT archivo FROM ausencias_evento WHERE id_evento = ? AND id_educando = ?');
    $anteriorStmt->execute([$eventoId, $educandoId]);
    $anterior = $anteriorStmt->fetchColumn();
    // Volver a entregarla la deja pendiente de revisar.
    $db->prepare(
        "INSERT INTO ausencias_evento (id_evento, id_educando, archivo, subido_por, estado)
         VALUES (?, ?, ?, ?, 'pendiente')
         ON DUPLICATE KEY UPDATE archivo = VALUES(archivo), subido_por = VALUES(subido_por),
             fecha_subida = NOW(), estado = 'pendiente', observaciones = NULL,
             revisado_por = NULL, revisado_en = NULL"
    )->execute([$eventoId, $educandoId, $rutaRelativa, $usuario['id']]);
    borrarArchivoAnterior($anterior ?: null, $rutaRelativa);
    registrarAcceso($db, $usuario, 'subir', 'ausencia', $educandoId, 'evento ' . $eventoId);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // E-87: con asistencia.corregir se adjunta en nombre de la familia, sin plazo.
    $corrige = tienePermiso('asistencia.corregir');
    if (!$corrige && !tienePermiso('asistencia.responder_propios')) {
        http_response_code(403);
        exit(texto('errores.archivo.solo_tutores'));
    }
    if (
        $tipo !== 'entrega' || $eventoId < 1 || $educandoId < 1
        || !($corrige
            ? Educando::buscar($db, $educandoId)?->estaActivo()
            : Educando::esTutorDe($db, $usuario['id'], $educandoId))
    ) {
        http_response_code(400);
        exit(texto('errores.archivo.entrega_no_valida'));
    }
    $eventoStmt = $db->prepare('SELECT circular, fecha_inicio, fecha_fin FROM eventos WHERE id = ?');
    $eventoStmt->execute([$eventoId]);
    $evento = $eventoStmt->fetch();
    if (!$evento || !$evento['circular']) {
        http_response_code(409);
        exit(texto('errores.archivo.sin_circular_evento'));
    }
    // E-18: solo dentro del plazo de respuesta del evento (o de su tipo).
    $motivo = $corrige ? null : Evento::motivoVentanaCerrada(Evento::ventanaRespuestas($db, $eventoId));
    if ($motivo !== null) {
        http_response_code(409);
        exit($motivo);
    }
    if ($corrige) {
        $asiste = $db->prepare("SELECT 1 FROM educandos_asistencias WHERE id_educando = ? AND id_evento = ? AND estado = 'si'");
        $asiste->execute([$educandoId, $eventoId]);
        if (!$asiste->fetchColumn()) {
            salirCon(409, texto('errores.archivo.entrega_si_confirma'));
        }
    }

    $extension = extensionArchivoSubido();
    $rutaRelativa = guardarEnCarpetaDelEvento(
        $db, $educandoId, $evento['fecha_inicio'], bin2hex(random_bytes(16)) . '.' . $extension
    );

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
    borrarArchivoAnterior($anterior ?: null, $rutaRelativa);
    registrarAcceso($db, $usuario, 'subir', 'entrega', $educandoId,
        'evento ' . $eventoId . ($corrige ? ', en nombre de la familia' : ''));
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'nombre' => $rutaRelativa]);
    exit;
}

if ($eventoId < 1) {
    http_response_code(400);
    exit(texto('errores.tutor.evento_no_valido'));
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
    exit(texto('errores.comun.evento_no_encontrado'));
}

if ($tipo === 'circular' || $tipo === 'plantilla_ausencia') {
    $esCircular = $tipo === 'circular';
    if ($esCircular && !$registro['circular']) {
        http_response_code(404);
        exit(texto('errores.archivo.evento_sin_circular_corto'));
    }
    // E-14: la circular de participación y la autorización de ausencia son plantillas del
    // catálogo documentos_base.
    $nombre = null;
    try {
        $plantillaStmt = $db->prepare(
            "SELECT archivo_plantilla FROM documentos_base
             WHERE codigo = ? AND activo = 1 AND archivo_plantilla IS NOT NULL"
        );
        $plantillaStmt->execute([$esCircular ? 'participacion' : 'autorizacion_ausencia']);
        $plantilla = $plantillaStmt->fetchColumn();
        if ($plantilla) {
            $nombre = 'biblioteca/' . basename($plantilla);
        }
    } catch (PDOException $error) {
        // Base anterior a E-14: falta ejecutar la migración de documentación.
    }
    if ($nombre === null) {
        http_response_code(404);
        exit(texto($esCircular ? 'errores.archivo.sin_circular_grupo' : 'errores.archivo.sin_ausencias'));
    }
    // E-28: el documento relleno lleva datos personales: solo lo descarga el tutor de ese
    // educando o quien ve toda la documentación. La autorización de ausencia por esta ruta
    // siempre sale rellena, así que necesita el educando.
    if ($educandoId > 0 || !$esCircular) {
        $existe = $db->prepare('SELECT 1 FROM educandos WHERE id = ?');
        $existe->execute([$educandoId]);
        if (!$existe->fetchColumn()) {
            salirCon(404, texto('errores.archivo.educando_no_encontrado'));
        }
        if (!tienePermiso('documentos.ver_todos')
            && !(tienePermiso('educandos.ver_propios')
                && Educando::esTutorDe($db, $usuario['id'], $educandoId))) {
            salirCon(403, texto('errores.comun.sin_permisos_documento'));
        }
    }
    $ruta = $baseDocumentos !== false
        ? realpath($baseDocumentos . '/' . $nombre)
        : false;
} elseif ($tipo === 'entrega' || $tipo === 'preview') {
    if ($registro['estado'] !== 'si') {
        http_response_code(409);
        exit(texto('errores.archivo.entrega_si_confirma'));
    }
    // Ver todas las entregas, o solo las de sus educandos si es su tutor.
    if (!tienePermiso('documentos.ver_todos')
        && !(tienePermiso('educandos.ver_propios')
            && Educando::esTutorDe($db, $usuario['id'], $educandoId))) {
        http_response_code(403);
        exit(texto('errores.comun.sin_permisos_documento'));
    }
    $nombre = $registro['archivo_entrega'];
    $ruta = $baseDocumentos !== false
        ? realpath($baseDocumentos . '/' . ltrim((string) $nombre, '/'))
        : false;
} elseif ($tipo === 'ausencia' || $tipo === 'preview_ausencia') {
    // E-21: la autorización de ausencia. Mismos permisos que la circular entregada.
    if (!tienePermiso('documentos.ver_todos')
        && !(tienePermiso('educandos.ver_propios')
            && Educando::esTutorDe($db, $usuario['id'], $educandoId))) {
        salirCon(403, texto('errores.comun.sin_permisos_documento'));
    }
    $ausenciaStmt = $db->prepare('SELECT archivo FROM ausencias_evento WHERE id_evento = ? AND id_educando = ?');
    $ausenciaStmt->execute([$eventoId, $educandoId]);
    $nombre = $ausenciaStmt->fetchColumn() ?: null;
    $ruta = $baseDocumentos !== false && $nombre
        ? realpath($baseDocumentos . '/' . ltrim((string) $nombre, '/'))
        : false;
} else {
    http_response_code(400);
    exit(texto('errores.archivo.tipo_no_valido'));
}

$baseDocumentos ??= realpath(__DIR__ . '/../../storage/documentos');
if (
    !$nombre || $ruta === false || !is_file($ruta)
    || $baseDocumentos === false
    || !str_starts_with($ruta, $baseDocumentos . DIRECTORY_SEPARATOR)
) {
    http_response_code(404);
    exit(texto('errores.archivo.no_existe'));
}

// E-28: circular o autorización de ausencia rellenas. Se generan al momento y no se guardan;
// cada descarga queda registrada. Si la plantilla no es un PDF con campos, sale en blanco.
if (($tipo === 'circular' && $educandoId > 0) || $tipo === 'plantilla_ausencia') {
    $contenido = (string) file_get_contents($ruta);
    if (mime_content_type($ruta) === 'application/pdf') {
        $contenido = CircularEvento::rellenar(
            $contenido,
            $tipo === 'circular' ? 'participacion' : 'autorizacion_ausencia',
            CircularEvento::datos($db, $eventoId, $educandoId, (int) $usuario['id'])
        );
    }
    $recurso = $tipo === 'circular' ? 'circular' : 'ausencia';
    registrarAcceso($db, $usuario, 'descargar', $recurso, $educandoId, 'evento ' . $eventoId);
    header('Content-Type: ' . (mime_content_type($ruta) ?: 'application/octet-stream'));
    header('Content-Length: ' . strlen($contenido));
    header('Content-Disposition: inline; filename="' . $recurso . '-evento-' . $eventoId . '.'
        . (pathinfo($ruta, PATHINFO_EXTENSION) ?: 'pdf') . '"');
    header('Cache-Control: no-store');
    echo $contenido;
    exit;
}

// Las entregas son documentación personal del educando: cada acceso queda registrado.
$esVistaPrevia = $tipo === 'preview' || $tipo === 'preview_ausencia';
if ($tipo !== 'circular' && $tipo !== 'plantilla_ausencia') {
    registrarAcceso(
        $db,
        $usuario,
        $esVistaPrevia ? 'previsualizar' : 'ver',
        $tipo === 'entrega' || $tipo === 'preview' ? 'entrega' : 'ausencia',
        $educandoId,
        'evento ' . $eventoId
    );
}

$mime = mime_content_type($ruta) ?: 'application/octet-stream';
if ($esVistaPrevia && $mime === 'application/pdf') {
    $prefijo = tempnam(sys_get_temp_dir(), 'ingeriar-preview-');
    if ($prefijo === false) {
        http_response_code(500);
        exit(texto('errores.archivo.previsualizacion_no_preparada'));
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
        exit(texto('errores.archivo.previsualizacion_no_generada'));
    }
    stream_get_contents($tuberias[1]);
    $error = stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    $codigo = proc_close($proceso);
    $vista = $prefijo . '.png';
    if ($codigo !== 0 || !is_file($vista)) {
        http_response_code(500);
        exit(texto('errores.archivo.pdf_pagina', ['detalle' => trim($error)]));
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
