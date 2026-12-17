<?php

// Documentación de inscripción (E-14).
// Rutas (?accion=):
//   plantillas         GET   documentos base activos (todos con &todos=1 y configuracion.gestionar)
//   plantilla          GET   descarga la plantilla en blanco (&codigo=)
//   educando           GET   estado de la documentación de un educando (&id=)
//   ver                GET   abre un documento entregado (&id=)
//   subir              POST  entrega un documento (id_educando, codigo, archivo)
//   revisar            POST  un monitor lo marca revisado o a corregir (id, estado, observaciones)
//                            E-32: entregar (subir) es solo cosa del tutor del educando
//                            E-20: si el documento recoge permisos, al marcarlo correcto
//                            exige permisos[codigo] = si | no para cada uno
//   revisar_circular   POST  lo mismo con la circular de un evento (evento, educando, estado, observaciones)
//   revisar_ausencia   POST  E-21: lo mismo con la autorización de ausencia de un evento
//   guardar_plantilla  POST  el administrador crea o cambia un documento base y su plantilla
//
// Los documentos entregados se guardan con las circulares, en la carpeta del educando en
// la ronda (storage/documentos/<ronda>/<sección>/<educando>/), y las plantillas en
// storage/documentos/biblioteca/. Nada se sirve directamente: todo pasa por aquí.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../dominio/Educando.php';
require_once __DIR__ . '/../dominio/PermisoEducando.php';

const FORMATOS_DOCUMENTO = [
    'application/pdf' => 'pdf',
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
];

// Carpeta de las fichas permanentes de cada educando (E-16).
const CARPETA_PERMANENTE = 'permanente';

function baseDocumentos(): string
{
    return realpath(__DIR__ . '/../../storage/documentos');
}

// ¿Puede ver la documentación de este educando? Monitores y administración, o su tutor.
// E-32: el tutor se comprueba con educandos.ver_propios, igual en todas las rutas que leen
// lo de sus educandos (archivo.php, educando_documentos).
function puedeVerEducando(PDO $db, array $usuario, int $educandoId): bool
{
    return tieneAlgunPermiso(['documentos.ver_todos', 'documentos.revisar'])
        || (tienePermiso('educandos.ver_propios') && Educando::esTutorDe($db, $usuario['id'], $educandoId));
}

// ¿Puede entregar las fichas de este educando? E-32: solo su familia; los monitores ya no
// las entregan en su nombre (decisión del usuario, 2026-12-17).
function puedeEntregar(PDO $db, array $usuario, int $educandoId): bool
{
    return tienePermiso('documentos.subir_propios') && Educando::esTutorDe($db, $usuario['id'], $educandoId);
}

// Estado y observaciones de una revisión (documentos y circulares). «A corregir» exige
// observaciones; se guardan como máximo 255 caracteres (sin depender de mbstring).
function datosRevision(): array
{
    $estado = (string) ($_POST['estado'] ?? '');
    $observaciones = trim((string) ($_POST['observaciones'] ?? ''));
    if (!in_array($estado, ['revisado', 'corregir'], true)) {
        responder(['error' => texto('errores.comun.estado_no_valido')], 400);
    }
    if ($estado === 'corregir' && $observaciones === '') {
        responder(['error' => texto('errores.documentos.indica_correccion')], 400);
    }
    preg_match('/^.{0,255}/su', $observaciones, $recorte);
    return [$estado, $recorte[0] !== '' ? $recorte[0] : null];
}

// Comprueba el archivo subido (tipo real y tamaño) y devuelve su extensión.
function validarArchivo(string $campo, array $formatos): string
{
    $archivo = $_FILES[$campo] ?? null;
    if (!$archivo || $archivo['error'] === UPLOAD_ERR_NO_FILE) {
        responder(['error' => texto('errores.comun.ningun_archivo')], 400);
    }
    $maximo = tamanoMaximoArchivos();
    if (in_array($archivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $archivo['size'] > $maximo) {
        responder(['error' => texto('errores.comun.archivo_grande', ['n' => intdiv($maximo, 1024 * 1024)])], 413);
    }
    if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
        responder(['error' => texto('errores.comun.archivo_no_recibido')], 400);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
    if (!isset($formatos[$mime])) {
        responder(['error' => texto('errores.documentos.formato')], 415);
    }
    return $formatos[$mime];
}

// Ruta física de un archivo dentro de storage/documentos, o null si no existe o sale de ella.
function rutaSegura(?string $relativa): ?string
{
    if (!$relativa) {
        return null;
    }
    $base = baseDocumentos();
    $ruta = realpath($base . '/' . ltrim($relativa, '/'));
    if ($ruta === false || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $ruta;
}

function servirArchivo(string $ruta, string $nombre, bool $descargar): never
{
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($ruta));
    header('Content-Disposition: ' . ($descargar ? 'attachment' : 'inline') . '; filename="' . $nombre . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($ruta);
    exit;
}

function documentoBase(PDO $db, string $codigo): ?array
{
    $stmt = $db->prepare('SELECT * FROM documentos_base WHERE codigo = ?');
    $stmt->execute([$codigo]);
    return $stmt->fetch() ?: null;
}

$db = obtenerConexion();
$usuario = exigirUsuario($db);
$accion = $_GET['accion'] ?? '';
if (in_array($accion, ['subir', 'revisar', 'revisar_circular', 'revisar_ausencia', 'guardar_plantilla'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
}

switch ($accion) {
    case 'plantillas':
        $todos = !empty($_GET['todos']) && tienePermiso('configuracion.gestionar');
        $documentos = $db->query(
            'SELECT codigo, nombre, tipo, obligatorio, activo, orden,
                    archivo_plantilla IS NOT NULL AS tiene_plantilla
             FROM documentos_base' . ($todos ? '' : ' WHERE activo = 1') . '
             ORDER BY tipo = \'actividad\', orden, nombre'
        )->fetchAll();
        foreach ($documentos as &$documento) {
            foreach (['obligatorio', 'activo', 'tiene_plantilla'] as $campo) {
                $documento[$campo] = (bool) $documento[$campo];
            }
            $documento['orden'] = (int) $documento['orden'];
        }
        unset($documento);
        responder($documentos);

    case 'plantilla':
        // Las plantillas están en blanco: cualquier usuario con sesión puede descargarlas.
        $documento = documentoBase($db, (string) ($_GET['codigo'] ?? ''));
        $ruta = $documento ? rutaSegura('biblioteca/' . basename((string) $documento['archivo_plantilla'])) : null;
        if ($documento === null || !$documento['activo'] || $ruta === null) {
            responder(['error' => texto('errores.documentos.sin_plantilla')], 404);
        }
        $extension = pathinfo($ruta, PATHINFO_EXTENSION);
        servirArchivo($ruta, $documento['codigo'] . '.' . $extension, true);

    case 'educando':
        $educandoId = (int) ($_GET['id'] ?? 0);
        if (!puedeVerEducando($db, $usuario, $educandoId)) {
            responder(['error' => texto('errores.documentos.sin_permisos_educando')], 403);
        }
        $stmt = $db->prepare(
            "SELECT b.codigo, b.nombre, b.obligatorio, b.archivo_plantilla IS NOT NULL AS tiene_plantilla,
                    d.id, d.fecha_subida, d.estado, d.observaciones, d.revisado_en,
                    CONCAT(s.nombre, ' ', s.apellidos) AS subido_por_nombre,
                    CONCAT(r.nombre, ' ', r.apellidos) AS revisado_por_nombre
             FROM documentos_base b
             LEFT JOIN documentos_educando d ON d.codigo_documento = b.codigo AND d.id_educando = ?
             LEFT JOIN usuarios s ON s.id = d.subido_por
             LEFT JOIN usuarios r ON r.id = d.revisado_por
             WHERE b.tipo = 'inscripcion' AND b.activo = 1
             ORDER BY b.orden, b.nombre"
        );
        $stmt->execute([$educandoId]);
        // E-20: valor actual de los permisos, para rellenar el panel al revisar.
        $permisosEducando = PermisoEducando::deEducando($db, $educandoId);
        $documentos = [];
        foreach ($stmt->fetchAll() as $fila) {
            $documentos[] = [
                'codigo' => $fila['codigo'],
                'nombre' => $fila['nombre'],
                'obligatorio' => (bool) $fila['obligatorio'],
                'tiene_plantilla' => (bool) $fila['tiene_plantilla'],
                // Permisos que recoge este documento y su valor actual (puede venir de otro).
                'permisos' => array_map(fn($codigo) => [
                    'codigo' => $codigo,
                    'nombre' => PermisoEducando::nombres()[$codigo],
                    'concedido' => $permisosEducando[$codigo]['concedido'],
                ], PermisoEducando::delDocumento($fila['codigo'])),
                'entrega' => $fila['id'] === null ? null : [
                    'id' => (int) $fila['id'],
                    'fecha_subida' => $fila['fecha_subida'],
                    'subido_por' => $fila['subido_por_nombre'],
                    'estado' => $fila['estado'],
                    'observaciones' => $fila['observaciones'],
                    'revisado_por' => $fila['revisado_por_nombre'],
                    'revisado_en' => $fila['revisado_en'],
                ],
            ];
        }
        responder([
            'documentos' => $documentos,
            'puede_subir' => puedeEntregar($db, $usuario, $educandoId),
            'puede_revisar' => tienePermiso('documentos.revisar'),
        ]);

    case 'ver':
        $stmt = $db->prepare('SELECT * FROM documentos_educando WHERE id = ?');
        $stmt->execute([(int) ($_GET['id'] ?? 0)]);
        $entrega = $stmt->fetch();
        if (!$entrega || !puedeVerEducando($db, $usuario, (int) $entrega['id_educando'])) {
            responder(['error' => texto('errores.comun.sin_permisos_documento')], 403);
        }
        $ruta = rutaSegura($entrega['archivo']);
        if ($ruta === null) {
            responder(['error' => texto('errores.comun.archivo_no_encontrado')], 404);
        }
        // Documentación personal del educando: cada acceso queda registrado.
        registrarAcceso($db, $usuario, 'ver', 'documento_inscripcion', (int) $entrega['id_educando'], $entrega['codigo_documento']);
        servirArchivo($ruta, $entrega['codigo_documento'] . '.' . pathinfo($ruta, PATHINFO_EXTENSION), !empty($_GET['descargar']));

    case 'subir':
        $educandoId = (int) ($_POST['id_educando'] ?? 0);
        $codigo = (string) ($_POST['codigo'] ?? '');
        if (!puedeEntregar($db, $usuario, $educandoId)) {
            responder(['error' => texto('errores.documentos.solo_tus_educandos')], 403);
        }
        $documento = documentoBase($db, $codigo);
        if ($documento === null || $documento['tipo'] !== 'inscripcion' || !$documento['activo']) {
            responder(['error' => texto('errores.documentos.no_valido')], 400);
        }
        $educando = Educando::buscar($db, $educandoId);
        if ($educando === null || !$educando->estaActivo()) {
            responder(['error' => texto('errores.documentos.educando_baja')], 400);
        }
        $extension = validarArchivo('archivo', FORMATOS_DOCUMENTO);

        // E-16: las fichas son permanentes y van fuera de las rondas, en una carpeta por
        // educando. Así se puede borrar una ronda entera (circulares) sin perderlas.
        $relativa = implode('/', [
            CARPETA_PERMANENTE,
            $educando->carpeta(),
            'inscripcion-' . $codigo . '-' . bin2hex(random_bytes(12)) . '.' . $extension,
        ]);
        $destino = baseDocumentos() . '/' . $relativa;
        if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0770, true)) {
            responder(['error' => texto('errores.documentos.carpeta_educando')], 500);
        }
        if (!move_uploaded_file($_FILES['archivo']['tmp_name'], $destino)) {
            responder(['error' => texto('errores.comun.archivo_no_guardado')], 500);
        }

        // Volver a entregar sustituye al anterior y queda pendiente de revisión.
        $anteriorStmt = $db->prepare('SELECT archivo FROM documentos_educando WHERE id_educando = ? AND codigo_documento = ?');
        $anteriorStmt->execute([$educandoId, $codigo]);
        $anterior = $anteriorStmt->fetchColumn();
        $db->prepare(
            "INSERT INTO documentos_educando (id_educando, codigo_documento, archivo, subido_por, estado)
             VALUES (?, ?, ?, ?, 'pendiente')
             ON DUPLICATE KEY UPDATE archivo = VALUES(archivo), subido_por = VALUES(subido_por),
                 fecha_subida = NOW(), estado = 'pendiente', observaciones = NULL,
                 revisado_por = NULL, revisado_en = NULL"
        )->execute([$educandoId, $codigo, $relativa, $usuario['id']]);
        $rutaAnterior = $anterior ? rutaSegura($anterior) : null;
        if ($rutaAnterior !== null) {
            unlink($rutaAnterior);
        }
        registrarAcceso($db, $usuario, 'subir', 'documento_inscripcion', $educandoId, $codigo);
        responder(['ok' => true]);

    case 'revisar':
        exigirPermiso('documentos.revisar');
        [$estado, $observaciones] = datosRevision();
        $entregaStmt = $db->prepare('SELECT id_educando, codigo_documento FROM documentos_educando WHERE id = ?');
        $entregaStmt->execute([(int) ($_POST['id'] ?? 0)]);
        $entrega = $entregaStmt->fetch();
        if (!$entrega) {
            responder(['error' => texto('errores.documentos.no_existe')], 404);
        }
        // E-20: un documento correcto no quiere decir que la familia conceda el permiso: quien
        // revisa indica lo que ha marcado. «A corregir» no cambia los permisos.
        $permisos = [];
        if ($estado === 'revisado') {
            try {
                $permisos = PermisoEducando::leerValores(
                    $entrega['codigo_documento'],
                    is_array($_POST['permisos'] ?? null) ? $_POST['permisos'] : []
                );
            } catch (InvalidArgumentException $error) {
                responder(['error' => $error->getMessage()], 400);
            }
        }
        $db->beginTransaction();
        $db->prepare(
            'UPDATE documentos_educando
             SET estado = ?, observaciones = ?, revisado_por = ?, revisado_en = NOW()
             WHERE id = ?'
        )->execute([$estado, $observaciones, $usuario['id'], (int) $_POST['id']]);
        PermisoEducando::guardar($db, (int) $entrega['id_educando'], $entrega['codigo_documento'], $permisos, (int) $usuario['id']);
        $db->commit();
        responder(['ok' => true]);

    case 'revisar_circular':
        // E-22 (parte 2): la circular entregada para un evento se revisa igual que un documento.
        exigirPermiso('documentos.revisar');
        [$estado, $observaciones] = datosRevision();
        $stmt = $db->prepare(
            "UPDATE educandos_asistencias
             SET estado_circular = ?, observaciones_circular = ?,
                 circular_revisada_por = ?, circular_revisada_en = NOW()
             WHERE id_evento = ? AND id_educando = ? AND estado = 'si'
               AND archivo_entrega IS NOT NULL"
        );
        $stmt->execute([
            $estado, $observaciones, $usuario['id'],
            (int) ($_POST['evento'] ?? 0), (int) ($_POST['educando'] ?? 0),
        ]);
        if ($stmt->rowCount() === 0) {
            responder(['error' => texto('errores.documentos.sin_circular')], 404);
        }
        responder(['ok' => true]);

    case 'revisar_ausencia':
        // E-21: la autorización de ausencia de un evento se revisa igual que la circular.
        exigirPermiso('documentos.revisar');
        [$estado, $observaciones] = datosRevision();
        $stmt = $db->prepare(
            'UPDATE ausencias_evento
             SET estado = ?, observaciones = ?, revisado_por = ?, revisado_en = NOW()
             WHERE id_evento = ? AND id_educando = ?'
        );
        $stmt->execute([
            $estado, $observaciones, $usuario['id'],
            (int) ($_POST['evento'] ?? 0), (int) ($_POST['educando'] ?? 0),
        ]);
        if ($stmt->rowCount() === 0) {
            $existe = $db->prepare('SELECT 1 FROM ausencias_evento WHERE id_evento = ? AND id_educando = ?');
            $existe->execute([(int) ($_POST['evento'] ?? 0), (int) ($_POST['educando'] ?? 0)]);
            if (!$existe->fetchColumn()) {
                responder(['error' => texto('errores.documentos.sin_ausencia')], 404);
            }
        }
        responder(['ok' => true]);

    case 'guardar_plantilla':
        exigirPermiso('configuracion.gestionar');
        $codigo = trim((string) ($_POST['codigo'] ?? ''));
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        if (preg_match('/^[a-z][a-z0-9_]{1,49}$/', $codigo) !== 1 || $nombre === '') {
            responder(['error' => texto('errores.documentos.codigo_nombre')], 400);
        }
        $actual = documentoBase($db, $codigo);
        $obligatorio = filter_var($_POST['obligatorio'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $activo = filter_var($_POST['activo'] ?? true, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        $orden = max(0, min(65535, (int) ($_POST['orden'] ?? 100)));
        // E-21: la circular de participación se reconoce por su código (su tipo ahora es
        // «actividad», como la autorización de ausencia). Los documentos por actividad no son
        // obligatorios: se conserva su valor.
        if ($codigo === 'participacion' && !$activo) {
            responder(['error' => texto('errores.documentos.circular_fija')], 400);
        }
        if ($actual && $actual['tipo'] === 'actividad') {
            $obligatorio = (int) $actual['obligatorio'];
        }
        $nuevoArchivo = null;
        if (isset($_FILES['plantilla']) && $_FILES['plantilla']['error'] !== UPLOAD_ERR_NO_FILE) {
            $extension = validarArchivo('plantilla', FORMATOS_DOCUMENTO);
            $nuevoArchivo = $codigo . '-' . bin2hex(random_bytes(8)) . '.' . $extension;
            if (!move_uploaded_file($_FILES['plantilla']['tmp_name'], baseDocumentos() . '/biblioteca/' . $nuevoArchivo)) {
                responder(['error' => texto('errores.documentos.plantilla_no_guardada')], 500);
            }
        }
        if ($actual === null) {
            $db->prepare(
                "INSERT INTO documentos_base (codigo, nombre, tipo, archivo_plantilla, obligatorio, activo, orden)
                 VALUES (?, ?, 'inscripcion', ?, ?, ?, ?)"
            )->execute([$codigo, $nombre, $nuevoArchivo, $obligatorio, $activo, $orden]);
        } else {
            $db->prepare(
                'UPDATE documentos_base SET nombre = ?, obligatorio = ?, activo = ?, orden = ?,
                     archivo_plantilla = COALESCE(?, archivo_plantilla)
                 WHERE codigo = ?'
            )->execute([$nombre, $obligatorio, $activo, $orden, $nuevoArchivo, $codigo]);
            // La plantilla anterior se borra.
            $anterior = $nuevoArchivo ? rutaSegura('biblioteca/' . basename((string) $actual['archivo_plantilla'])) : null;
            if ($anterior !== null) {
                unlink($anterior);
            }
        }
        responder(['ok' => true]);

    default:
        responder(['error' => texto('errores.comun.accion_no_valida')], 400);
}
