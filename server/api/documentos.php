<?php

// Documentación de inscripción (E-14).
// Rutas (?accion=):
//   plantillas         GET   documentos base activos (todos con &todos=1 y configuracion.gestionar)
//   plantilla          GET   descarga la plantilla en blanco (&codigo=)
//   educando           GET   estado de la documentación de un educando (&id=)
//   ver                GET   abre un documento entregado (&id=); con &vista=1, su miniatura (E-101)
//   subir              POST  entrega un documento (id_educando, codigo, archivo)
//   revisar            POST  un monitor lo marca revisado o a corregir (id, estado, observaciones)
//                            E-32: entregar (subir) es solo cosa del tutor del educando
//                            E-20: si el documento recoge permisos, al marcarlo correcto
//                            exige permisos[codigo] = si | no para cada uno
//   revisar_circular   POST  lo mismo con la circular de un evento (evento, educando, estado, observaciones)
//   revisar_ausencia   POST  E-21: lo mismo con la autorización de ausencia de un evento
//   alta_leer          POST  E-84: lee la ficha de inscripción de un educando nuevo (archivo) y
//                            propone sus datos; no guarda nada. Con vista=1 (móvil, E-85),
//                            también sus páginas en imágenes
//   alta_comprobar     POST  E-84: qué educando y qué cuentas existen ya (datos, JSON)
//   alta_crear         POST  E-84: crea el educando, las cuentas de su familia y archiva la ficha
//                            (archivo y datos, JSON)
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
require_once __DIR__ . '/../dominio/AltaConFicha.php';
require_once __DIR__ . '/../dominio/VistaPrevia.php';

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

// Guarda el archivo recibido como ficha del educando y anota la entrega. Volver a entregar
// sustituye a la anterior y queda pendiente de revisión; en el alta con ficha (E-84) ya está
// «revisada», porque quien la confirma acaba de comprobarla.
// Devuelve la ruta nueva y la del archivo al que sustituye (o null), que borra quien llama.
function guardarFicha(PDO $db, Educando $educando, string $codigo, string $extension, int $usuarioId, bool $revisada = false): array
{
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
    $anteriorStmt = $db->prepare('SELECT archivo FROM documentos_educando WHERE id_educando = ? AND codigo_documento = ?');
    $anteriorStmt->execute([$educando->id, $codigo]);
    $anterior = $anteriorStmt->fetchColumn();
    try {
        $db->prepare(
            'INSERT INTO documentos_educando
                 (id_educando, codigo_documento, archivo, subido_por, estado, revisado_por, revisado_en)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE archivo = VALUES(archivo), subido_por = VALUES(subido_por),
                 fecha_subida = NOW(), estado = VALUES(estado), observaciones = NULL,
                 revisado_por = VALUES(revisado_por), revisado_en = VALUES(revisado_en)'
        )->execute([
            $educando->id, $codigo, $relativa, $usuarioId, $revisada ? 'revisado' : 'pendiente',
            $revisada ? $usuarioId : null, $revisada ? $db->query('SELECT NOW()')->fetchColumn() : null,
        ]);
    } catch (Throwable $error) {
        unlink($destino);
        throw $error;
    }
    return ['ruta' => $destino, 'anterior' => $anterior ? rutaSegura($anterior) : null];
}

// E-84: el alta con ficha crea cuentas (solo de tutor) y deja la ficha revisada. La hace quien
// gestiona educandos y revisa documentos: monitores y administración (decisión del usuario).
function exigirAltaConFicha(PDO $db): void
{
    exigirPermiso('educandos.gestionar');
    exigirPermiso('documentos.revisar');
    $documento = documentoBase($db, AltaConFicha::DOCUMENTO);
    if ($documento === null || !$documento['activo']) {
        responder(['error' => texto('errores.alta_ficha.sin_documento')], 400);
    }
}

function datosAlta(): array
{
    $datos = json_decode((string) ($_POST['datos'] ?? ''), true);
    if (!is_array($datos)) {
        responder(['error' => texto('errores.comun.datos_incorrectos')], 400);
    }
    return $datos;
}

$db = obtenerConexion();
$usuario = exigirUsuario($db);
$accion = $_GET['accion'] ?? '';
if (in_array($accion, ['subir', 'revisar', 'revisar_circular', 'revisar_ausencia', 'guardar_plantilla',
    'alta_leer', 'alta_comprobar', 'alta_crear'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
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

    case 'carpetas':
        // E-89: sección Documentación. Secciones con sus educandos activos y cuántas fichas
        // obligatorias han entregado. Los archivos se piden al abrir cada educando.
        // E-99: cuántos documentos tiene cada uno por revisar (solo para quien puede revisarlos)
        // y, aparte, los educandos dados de baja.
        exigirPermiso('documentos.ver_todos');
        $fichas = $db->query(
            "SELECT codigo, nombre, obligatorio FROM documentos_base
             WHERE tipo = 'inscripcion' AND activo = 1 ORDER BY orden, nombre"
        )->fetchAll();
        $obligatorias = count(array_filter($fichas, fn($ficha) => (bool) $ficha['obligatorio']));
        $entregadas = $db->query(
            "SELECT d.id_educando, COUNT(*) FROM documentos_educando d
             JOIN documentos_base b ON b.codigo = d.codigo_documento
             WHERE b.tipo = 'inscripcion' AND b.activo = 1 AND b.obligatorio = 1
             GROUP BY d.id_educando"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $porRevisar = !tienePermiso('documentos.revisar') ? [] : $db->query(
            "SELECT id_educando, COUNT(*) FROM (
                 SELECT d.id_educando FROM documentos_educando d
                 JOIN documentos_base b ON b.codigo = d.codigo_documento
                 WHERE b.tipo = 'inscripcion' AND b.activo = 1 AND d.estado = 'pendiente'
                 UNION ALL
                 SELECT id_educando FROM educandos_asistencias
                 WHERE estado = 'si' AND archivo_entrega IS NOT NULL AND estado_circular = 'pendiente'
                 UNION ALL
                 SELECT id_educando FROM ausencias_evento WHERE estado = 'pendiente'
             ) pendientes GROUP BY id_educando"
        )->fetchAll(PDO::FETCH_KEY_PAIR);
        $catalogo = $db->query(
            'SELECT codigo, nombre, edad_minima, edad_maxima FROM secciones WHERE activo = 1 ORDER BY orden, nombre'
        )->fetchAll();
        $carpetas = [];
        foreach ([...array_column($catalogo, 'nombre', 'codigo'), 'sin_seccion' => texto('asistencia.sin_seccion')] as $codigo => $nombre) {
            $carpetas[$codigo] = ['codigo' => (string) $codigo, 'nombre' => $nombre, 'educandos' => []];
        }
        foreach ($db->query('SELECT id, nombre, apellidos, naz FROM educandos WHERE fecha_baja IS NULL
            ORDER BY apellidos, nombre') as $educando) {
            $carpetas[seccionDeEducandoConCatalogo($educando['naz'], $catalogo) ?: 'sin_seccion']['educandos'][] = [
                'id' => (int) $educando['id'],
                'nombre' => $educando['nombre'],
                'apellidos' => $educando['apellidos'],
                'entregadas' => (int) ($entregadas[$educando['id']] ?? 0),
                'por_revisar' => (int) ($porRevisar[$educando['id']] ?? 0),
            ];
        }
        responder([
            'secciones' => array_values(array_filter($carpetas, fn($carpeta) => $carpeta['educandos'] !== [])),
            'bajas' => array_map(
                fn($educando) => ['id' => (int) $educando['id']] + $educando,
                $db->query('SELECT id, nombre, apellidos, fecha_baja FROM educandos WHERE fecha_baja IS NOT NULL
                    ORDER BY apellidos, nombre')->fetchAll()
            ),
            'obligatorias' => $obligatorias,
            'fichas' => array_map(fn($ficha) => ['codigo' => $ficha['codigo'], 'nombre' => $ficha['nombre']], $fichas),
        ]);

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
                    d.id, d.archivo, d.fecha_subida, d.estado, d.observaciones, d.revisado_en,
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
                    'vista' => VistaPrevia::deFicha($fila['codigo'], $fila['archivo']),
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
        // E-101: miniatura para las listas. La de la ficha sanitaria no se da, tampoco pidiéndola a mano.
        if (!empty($_GET['vista'])) {
            if (!VistaPrevia::deFicha($entrega['codigo_documento'], $entrega['archivo'])) {
                responder(['error' => texto('errores.documentos.sin_vista_previa')], 403);
            }
            registrarAcceso($db, $usuario, 'previsualizar', 'documento_inscripcion', (int) $entrega['id_educando'], $entrega['codigo_documento']);
            if ((new finfo(FILEINFO_MIME_TYPE))->file($ruta) !== 'application/pdf') {
                servirArchivo($ruta, $entrega['codigo_documento'] . '.' . pathinfo($ruta, PATHINFO_EXTENSION), false);
            }
            $imagen = VistaPrevia::primeraPagina($ruta);
            if ($imagen === null) {
                responder(['error' => texto('errores.archivo.previsualizacion_no_generada')], 500);
            }
            header('Content-Type: image/png');
            header('Cache-Control: private, no-store');
            exit($imagen);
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

        $anterior = guardarFicha($db, $educando, $codigo, $extension, (int) $usuario['id'])['anterior'];
        if ($anterior !== null) {
            unlink($anterior);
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

    case 'alta_leer':
        exigirAltaConFicha($db);
        $extension = validarArchivo('archivo', FORMATOS_DOCUMENTO);
        $propuesta = AltaConFicha::leer(
            $extension === 'pdf' ? (string) file_get_contents($_FILES['archivo']['tmp_name']) : ''
        );
        // E-85: el móvil pide además la ficha en imágenes, porque muchos no enseñan un PDF
        // dentro de la página. Van en la misma respuesta: no hay que subirla otra vez.
        $paginas = $extension === 'pdf' && !empty($_POST['vista'])
            ? AltaConFicha::paginas($_FILES['archivo']['tmp_name'])
            : [];
        responder($propuesta + ['existentes' => AltaConFicha::comprobar($db, $propuesta), 'paginas' => $paginas]);

    case 'alta_comprobar':
        exigirAltaConFicha($db);
        responder(AltaConFicha::comprobar($db, datosAlta()));

    case 'alta_crear':
        exigirAltaConFicha($db);
        $extension = validarArchivo('archivo', FORMATOS_DOCUMENTO);
        $datos = datosAlta();
        $ficha = null;
        // Todo o nada: si algo falla no quedan ni el educando, ni las cuentas, ni el archivo.
        $db->beginTransaction();
        try {
            $alta = AltaConFicha::crear($db, $datos, (int) $usuario['id']);
            $ficha = guardarFicha($db, $alta['educando'], AltaConFicha::DOCUMENTO, $extension, (int) $usuario['id'], true);
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($ficha !== null) {
                unlink($ficha['ruta']);
            }
            if ($error instanceof InvalidArgumentException) {
                responder(['error' => $error->getMessage()], 400);
            }
            // Otra persona ha creado a la vez el mismo educando o la misma cuenta.
            if ($error instanceof PDOException && $error->getCode() === '23000') {
                responder(['error' => texto('errores.alta_ficha.a_la_vez')], 409);
            }
            throw $error;
        }
        if ($ficha['anterior'] !== null) {
            unlink($ficha['anterior']);
        }
        registrarAcceso($db, $usuario, 'alta_con_ficha', 'documento_inscripcion', (int) $alta['educando']->id,
            count($alta['cuentas']) . ' cuentas nuevas, ' . count($alta['vinculadas']) . ' vinculadas');
        // Las contraseñas provisionales solo salen en esta respuesta: después solo queda su hash.
        header('Cache-Control: private, no-store');
        responder([
            'ok' => true,
            'educando' => trim($alta['educando']->nombre . ' ' . $alta['educando']->apellidos),
            'cuentas' => $alta['cuentas'],
            'vinculadas' => $alta['vinculadas'],
        ]);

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
