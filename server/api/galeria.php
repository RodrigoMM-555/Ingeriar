<?php

// Galería de fotografías (E-03; reorganizada por rondas en E-41).
// Rutas (?accion=):
//   listar             GET   rondas → tipos de evento (fotos en franjas por evento) y carpeta Drive
//   ver                GET   una foto (&id=, &descargar=1 opcional)
//   opciones           GET   galeria.subir: rondas y tipos de evento para elegir el destino
//   eventos            GET   galeria.subir: eventos de una ronda (&ronda=2026)
//   subir              POST  galeria.subir: destino + fotos[] (y subcarpeta[] en el Drive)
//   borrar             POST  galeria.subir: id
//   mover              POST  galeria.subir: ids[] + destino
//   crear_carpeta      POST  galeria.subir: ronda, padre (opcional) y nombre
//   renombrar_carpeta  POST  galeria.subir: id y nombre
//   mover_carpeta      POST  galeria.subir: id y padre (vacío = raíz del Drive)
//   borrar_carpeta     POST  galeria.subir: id (solo si está vacía)
//
// Destino de una foto (subir y mover): «ronda» (año en que empieza) y
//   - destino=tipo, con «tipo» (código de tipos_evento) y «evento» (vacío = sin evento concreto), o
//   - destino=drive, con «carpeta» (vacía = la raíz del Drive de esa ronda).
// Con solo «evento» (como antes de E-41) la ronda y el tipo salen del evento.
//
// E-41: todos los que tienen galeria.ver ven la galería entera (decisión del usuario): las
// fotos sin evento y las del Drive no tienen sección con la que filtrar.
// E-41 (parte 2): sin cuenta, una visita del álbum (entró con su contraseña, auth/album.php)
// puede usar listar y ver (también descargar), y nada más.
// Las fotos se guardan en storage/galeria/ (almacenamiento.php) con nombre aleatorio y nunca
// se sirven directamente: todo pasa por este archivo.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../data/almacenamiento.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/album.php';

const FORMATOS_GALERIA = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
// Por petición: el cliente reparte las fotos en tandas de este tamaño.
const MAXIMO_FOTOS_POR_SUBIDA = 20;
const MAXIMO_FOTOS_POR_MOVIMIENTO = 500;
// Primera ronda que se puede elegir («Otra ronda anterior…»).
const PRIMERA_RONDA_GALERIA = 1950;
// Niveles de subcarpetas que se respetan al subir una carpeta entera al Drive.
const NIVELES_CARPETAS_DRIVE = 6;
const LONGITUD_NOMBRE_CARPETA = 100;

// Nombre visible de una ronda: «Ronda 2026-2027».
function nombreRonda(int $ano): string
{
    return texto('galeria.ronda', ['inicio' => $ano, 'fin' => $ano + 1]);
}

// La ronda más reciente que se puede elegir: la actual o la de un evento ya programado.
function rondaMaxima(PDO $db): int
{
    $actual = anoDeRonda(date('Y-m-d'));
    $ultimo = $db->query('SELECT MAX(fecha_inicio) FROM eventos')->fetchColumn();
    return $ultimo ? max($actual, anoDeRonda($ultimo)) : $actual;
}

// Rondas que se ofrecen al subir: de la más reciente a la más antigua que tenga datos.
function rondasDisponibles(PDO $db): array
{
    $maxima = rondaMaxima($db);
    $minima = anoDeRonda(date('Y-m-d'));
    $primerEvento = $db->query('SELECT MIN(fecha_inicio) FROM eventos')->fetchColumn();
    if ($primerEvento) {
        $minima = min($minima, anoDeRonda($primerEvento));
    }
    foreach (['galeria_fotos', 'galeria_carpetas'] as $tabla) {
        $primera = $db->query("SELECT MIN(ronda) FROM {$tabla}")->fetchColumn();
        if ($primera) {
            $minima = min($minima, (int) $primera);
        }
    }
    $rondas = [];
    for ($ano = $maxima; $ano >= $minima; $ano--) {
        $rondas[] = ['ano' => $ano, 'nombre' => nombreRonda($ano)];
    }
    return $rondas;
}

function tiposEvento(PDO $db): array
{
    $tipos = [];
    foreach ($db->query('SELECT codigo, nombre, orden, activo FROM tipos_evento ORDER BY orden, nombre') as $tipo) {
        $tipos[$tipo['codigo']] = $tipo;
    }
    return $tipos;
}

function buscarFoto(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, archivo, nombre_original, ronda, tipo_evento, id_evento, id_carpeta
                          FROM galeria_fotos WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function buscarCarpeta(PDO $db, int $id): ?array
{
    $stmt = $db->prepare('SELECT id, ronda, id_padre, nombre FROM galeria_carpetas WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// Ruta física de una foto, comprobando que no sale de storage/galeria/.
function rutaFoto(string $archivo): ?string
{
    return rutaEnAlmacen('galeria', $archivo);
}

// Nombre original apto para mostrar y para la cabecera de descarga.
function limpiarNombreOriginal(string $nombre): string
{
    $nombre = basename(str_replace('\\', '/', $nombre));
    $nombre = preg_replace('/[\x00-\x1F\x7F"]/u', '', $nombre) ?? '';
    $nombre = trim($nombre);
    return $nombre === '' ? 'foto' : recortarTexto($nombre, 200);
}

// Nombre de una carpeta del Drive: sin barras ni caracteres de control; '' si no vale.
function limpiarNombreCarpeta(string $nombre): string
{
    $nombre = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '', $nombre) ?? '';
    $nombre = trim($nombre);
    if ($nombre === '.' || $nombre === '..') {
        return '';
    }
    return recortarTexto($nombre, LONGITUD_NOMBRE_CARPETA);
}

// Recorta una cadena UTF-8 sin depender de la extensión mbstring.
function recortarTexto(string $texto, int $maximo): string
{
    preg_match_all('/./su', $texto, $caracteres);
    return implode('', array_slice($caracteres[0], 0, $maximo));
}

// Convierte $_FILES['fotos'] (subida múltiple) en una lista de archivos. Cada uno lleva su
// subcarpeta (subcarpeta[] con el mismo índice), la ruta relativa al subir una carpeta entera.
function archivosSubidos(): array
{
    $fotos = $_FILES['fotos'] ?? null;
    if (!$fotos || !is_array($fotos['name'] ?? null)) {
        return [];
    }
    $subcarpetas = is_array($_POST['subcarpeta'] ?? null) ? $_POST['subcarpeta'] : [];
    $lista = [];
    foreach (array_keys($fotos['name']) as $indice) {
        if ($fotos['error'][$indice] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $lista[] = [
            'name' => (string) $fotos['name'][$indice],
            'tmp_name' => (string) $fotos['tmp_name'][$indice],
            'error' => (int) $fotos['error'][$indice],
            'size' => (int) $fotos['size'][$indice],
            'subcarpeta' => is_string($subcarpetas[$indice] ?? null) ? $subcarpetas[$indice] : '',
        ];
    }
    return $lista;
}

// Comprueba el destino de una foto (ver la cabecera). Devuelve
// ['ronda' => int, 'tipo' => ?string, 'evento' => ?array, 'carpeta' => ?int] o responde 400.
function leerDestino(PDO $db, array $datos): array
{
    $eventoId = (int) ($datos['evento'] ?? 0);
    $destino = (string) ($datos['destino'] ?? ($eventoId ? 'tipo' : ''));
    $evento = null;
    if ($eventoId) {
        $stmt = $db->prepare('SELECT id, nombre, fecha_inicio, tipo FROM eventos WHERE id = ?');
        $stmt->execute([$eventoId]);
        $evento = $stmt->fetch() ?: null;
        if ($evento === null || $destino !== 'tipo') {
            responder(['error' => texto('errores.galeria.evento_no_valido')], 400);
        }
    }

    $ronda = isset($datos['ronda']) && $datos['ronda'] !== '' ? (int) $datos['ronda']
        : ($evento ? anoDeRonda($evento['fecha_inicio']) : 0);
    if ($ronda < PRIMERA_RONDA_GALERIA || $ronda > rondaMaxima($db)) {
        responder(['error' => texto('errores.galeria.ronda_no_valida')], 400);
    }

    if ($destino === 'tipo') {
        $tipo = (string) ($datos['tipo'] ?? ($evento['tipo'] ?? ''));
        if (!isset(tiposEvento($db)[$tipo]) && !($evento && $evento['tipo'] === $tipo)) {
            responder(['error' => texto('errores.galeria.tipo_no_valido')], 400);
        }
        // El evento tiene que ser de la ronda y del tipo elegidos.
        if ($evento && ($evento['tipo'] !== $tipo || anoDeRonda($evento['fecha_inicio']) !== $ronda)) {
            responder(['error' => texto('errores.galeria.evento_no_valido')], 400);
        }
        return ['ronda' => $ronda, 'tipo' => $tipo, 'evento' => $evento, 'carpeta' => null];
    }
    if ($destino === 'drive') {
        $carpetaId = (int) ($datos['carpeta'] ?? 0);
        if ($carpetaId) {
            $carpeta = buscarCarpeta($db, $carpetaId);
            if ($carpeta === null || (int) $carpeta['ronda'] !== $ronda) {
                responder(['error' => texto('errores.galeria.carpeta_no_valida')], 400);
            }
        }
        return ['ronda' => $ronda, 'tipo' => null, 'evento' => null, 'carpeta' => $carpetaId ?: null];
    }
    responder(['error' => texto('errores.galeria.destino_no_valido')], 400);
}

// Carpeta del disco que corresponde a un destino.
function carpetaDeDestino(array $destino): string
{
    if ($destino['evento']) {
        $evento = $destino['evento'];
        return carpetaGaleriaEvento((int) $evento['id'], $evento['nombre'], $evento['fecha_inicio']);
    }
    return $destino['tipo'] !== null
        ? carpetaGaleriaTipo($destino['ronda'], $destino['tipo'])
        : carpetaGaleriaDrive($destino['ronda']);
}

// Subcarpeta de una carpeta del Drive con ese nombre; si no existe, se crea.
function buscarOCrearCarpeta(PDO $db, int $ronda, ?int $padre, string $nombre): int
{
    $stmt = $db->prepare('SELECT id FROM galeria_carpetas WHERE ronda = ? AND id_padre <=> ? AND nombre = ?');
    $stmt->execute([$ronda, $padre, $nombre]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int) $id;
    }
    $db->prepare('INSERT INTO galeria_carpetas (ronda, id_padre, nombre) VALUES (?, ?, ?)')
        ->execute([$ronda, $padre, $nombre]);
    return (int) $db->lastInsertId();
}

// Pasa «Campamento/Día 1» a la lista de nombres de carpeta, limpios y con un máximo de niveles.
function nivelesSubcarpeta(string $ruta): array
{
    $niveles = array_values(array_filter(array_map('limpiarNombreCarpeta',
        explode('/', str_replace('\\', '/', $ruta))), fn($nombre) => $nombre !== ''));
    return array_slice($niveles, 0, NIVELES_CARPETAS_DRIVE);
}

// ¿Hay ya otra carpeta con ese nombre en el mismo sitio?
function carpetaRepetida(PDO $db, int $ronda, ?int $padre, string $nombre, int $excepto = 0): bool
{
    $stmt = $db->prepare('SELECT 1 FROM galeria_carpetas WHERE ronda = ? AND id_padre <=> ? AND nombre = ? AND id <> ?');
    $stmt->execute([$ronda, $padre, $nombre, $excepto]);
    return (bool) $stmt->fetchColumn();
}

// Nombre de carpeta enviado en la petición, o 400 si no vale.
function nombreCarpetaPedido(): string
{
    $nombre = limpiarNombreCarpeta((string) ($_POST['nombre'] ?? ''));
    if ($nombre === '') {
        responder(['error' => texto('errores.galeria.carpeta_nombre', ['n' => LONGITUD_NOMBRE_CARPETA])], 400);
    }
    return $nombre;
}

// Carpeta madre enviada en la petición (vacía = raíz), de la misma ronda; o 400.
function padrePedido(PDO $db, int $ronda): ?int
{
    $padreId = (int) ($_POST['padre'] ?? 0);
    if (!$padreId) {
        return null;
    }
    $padre = buscarCarpeta($db, $padreId);
    if ($padre === null || (int) $padre['ronda'] !== $ronda) {
        responder(['error' => texto('errores.galeria.carpeta_no_valida')], 400);
    }
    return $padreId;
}

// Árbol de carpetas del Drive de una ronda, con sus fotos: [{id, nombre, carpetas, fotos}].
function arbolCarpetas(array $carpetas, ?int $padre): array
{
    $hijas = array_values(array_filter($carpetas, fn($carpeta) => $carpeta['id_padre'] === $padre));
    usort($hijas, fn($a, $b) => strnatcasecmp($a['nombre'], $b['nombre']));
    return array_map(fn($carpeta) => [
        'id' => $carpeta['id'],
        'nombre' => $carpeta['nombre'],
        'carpetas' => arbolCarpetas($carpetas, $carpeta['id']),
        'fotos' => $carpeta['fotos'],
    ], $hijas);
}

function exigirPost(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
    }
    exigirPermiso('galeria.subir');
}

$db = obtenerConexion();
$accion = $_GET['accion'] ?? '';
if (usuarioActual() === null && isset($_SESSION['album']) && in_array($accion, ['listar', 'ver'], true)) {
    // Visita del álbum: solo mirar.
    exigirVisitaAlbum($db);
    $usuario = null;
    $puedeEditar = false;
} else {
    $usuario = exigirUsuario($db);
    exigirPermiso('galeria.ver');
    $puedeEditar = tienePermiso('galeria.subir');
}

switch ($accion) {
    case 'listar':
        $tipos = tiposEvento($db);
        $carpetas = [];
        foreach ($db->query('SELECT id, ronda, id_padre, nombre FROM galeria_carpetas') as $fila) {
            $carpetas[(int) $fila['id']] = [
                'id' => (int) $fila['id'],
                'ronda' => (int) $fila['ronda'],
                'id_padre' => $fila['id_padre'] === null ? null : (int) $fila['id_padre'],
                'nombre' => $fila['nombre'],
                'fotos' => [],
            ];
        }
        $rondas = [];
        $ronda = function (int $ano) use (&$rondas): void {
            $rondas[$ano] ??= ['ano' => $ano, 'codigo' => codigoDeRonda($ano), 'nombre' => nombreRonda($ano),
                'tipos' => [], 'drive' => ['fotos' => []]];
        };
        foreach ($carpetas as $carpeta) {
            $ronda($carpeta['ronda']);
        }

        $fotos = $db->query(
            'SELECT g.id, g.nombre_original, g.ronda, g.tipo_evento, g.id_evento, g.id_carpeta,
                    e.nombre AS evento, e.fecha_inicio
             FROM galeria_fotos g
             LEFT JOIN eventos e ON e.id = g.id_evento
             ORDER BY e.fecha_inicio DESC, g.id'
        )->fetchAll();
        foreach ($fotos as $foto) {
            $ano = (int) $foto['ronda'];
            $ronda($ano);
            $datosFoto = ['id' => (int) $foto['id'], 'nombre' => $foto['nombre_original']];
            if ($foto['tipo_evento'] === null) {
                $carpetaId = $foto['id_carpeta'] === null ? null : (int) $foto['id_carpeta'];
                if ($carpetaId !== null && isset($carpetas[$carpetaId])) {
                    $carpetas[$carpetaId]['fotos'][] = $datosFoto;
                } else {
                    $rondas[$ano]['drive']['fotos'][] = $datosFoto;
                }
                continue;
            }
            $codigo = (string) $foto['tipo_evento'];
            // Los tipos que no están en el catálogo (datos antiguos) tienen su propia carpeta.
            $rondas[$ano]['tipos'][$codigo] ??= [
                'codigo' => $codigo,
                'nombre' => $tipos[$codigo]['nombre'] ?? ucfirst($codigo),
                'orden' => (int) ($tipos[$codigo]['orden'] ?? PHP_INT_MAX),
                'grupos' => [],
            ];
            // Una franja por evento; «sin evento concreto» (clave 0) va al final.
            $clave = (int) ($foto['id_evento'] ?? 0);
            $rondas[$ano]['tipos'][$codigo]['grupos'][$clave] ??= [
                'evento' => $clave ? [
                    'id' => $clave,
                    'nombre' => $foto['evento'],
                    'fecha_inicio' => $foto['fecha_inicio'],
                ] : null,
                'fotos' => [],
            ];
            $rondas[$ano]['tipos'][$codigo]['grupos'][$clave]['fotos'][] = $datosFoto;
        }

        // Rondas de la más reciente a la más antigua; tipos en el orden del catálogo.
        krsort($rondas);
        $resultado = [];
        foreach ($rondas as $ano => $datosRonda) {
            $carpetasRonda = array_filter($carpetas, fn($carpeta) => $carpeta['ronda'] === $ano);
            $datosRonda['drive']['carpetas'] = arbolCarpetas($carpetasRonda, null);
            if (!$datosRonda['drive']['carpetas'] && !$datosRonda['drive']['fotos']) {
                $datosRonda['drive'] = null;
            }
            $lista = array_values($datosRonda['tipos']);
            usort($lista, fn($a, $b) => [$a['orden'], $a['nombre']] <=> [$b['orden'], $b['nombre']]);
            foreach ($lista as &$tipo) {
                $sinEvento = $tipo['grupos'][0] ?? null;
                unset($tipo['grupos'][0], $tipo['orden']);
                $tipo['grupos'] = array_values($tipo['grupos']);
                if ($sinEvento) {
                    $tipo['grupos'][] = $sinEvento;
                }
            }
            unset($tipo);
            $datosRonda['tipos'] = $lista;
            $resultado[] = $datosRonda;
        }

        responder([
            'puede_editar' => $puedeEditar,
            'rondas' => $resultado,
        ]);

    case 'ver':
        $foto = buscarFoto($db, (int) ($_GET['id'] ?? 0));
        if ($foto === null) {
            responder(['error' => texto('errores.galeria.no_existe')], 404);
        }
        $ruta = rutaFoto($foto['archivo']);
        if ($ruta === null) {
            responder(['error' => texto('errores.galeria.sin_archivo')], 404);
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if (!isset(FORMATOS_GALERIA[$mime])) {
            responder(['error' => texto('errores.galeria.no_imagen')], 415);
        }
        $disposicion = !empty($_GET['descargar']) ? 'attachment' : 'inline';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: ' . $disposicion . '; filename="'
            . limpiarNombreOriginal($foto['nombre_original']) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($ruta);
        exit;

    case 'opciones':
        exigirPermiso('galeria.subir');
        responder([
            'rondas' => rondasDisponibles($db),
            'primera_ronda' => PRIMERA_RONDA_GALERIA,
            'tipos' => array_map(fn($tipo) => ['codigo' => $tipo['codigo'], 'nombre' => $tipo['nombre']],
                array_values(tiposEvento($db))),
            'maximo_por_subida' => MAXIMO_FOTOS_POR_SUBIDA,
        ]);

    case 'eventos':
        exigirPermiso('galeria.subir');
        $ano = (int) ($_GET['ronda'] ?? 0);
        $stmt = $db->prepare(
            'SELECT id, nombre, fecha_inicio, tipo FROM eventos
             WHERE fecha_inicio >= ? AND fecha_inicio < ? ORDER BY fecha_inicio DESC'
        );
        $stmt->execute([$ano . '-09-01', ($ano + 1) . '-09-01']);
        responder(['eventos' => array_map(fn($evento) => [
            'id' => (int) $evento['id'],
            'nombre' => $evento['nombre'],
            'fecha_inicio' => $evento['fecha_inicio'],
            'tipo' => $evento['tipo'],
        ], $stmt->fetchAll())]);

    case 'subir':
        exigirPost();
        $destino = leerDestino($db, $_POST);

        $archivos = archivosSubidos();
        if (!$archivos) {
            responder(['error' => texto('errores.galeria.ninguna_foto')], 400);
        }
        if (count($archivos) > MAXIMO_FOTOS_POR_SUBIDA) {
            responder(['error' => texto('errores.galeria.maximo_fotos', ['n' => MAXIMO_FOTOS_POR_SUBIDA])], 400);
        }

        // Primero se validan todas; si una falla, no se guarda ninguna.
        $maximo = tamanoMaximoArchivos();
        $tipoReal = new finfo(FILEINFO_MIME_TYPE);
        foreach ($archivos as &$archivo) {
            $nombre = limpiarNombreOriginal($archivo['name']);
            if (in_array($archivo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                || $archivo['size'] > $maximo) {
                responder(['error' => texto('errores.galeria.foto_grande', [
                    'nombre' => $nombre,
                    'n' => intdiv($maximo, 1024 * 1024),
                ])], 413);
            }
            if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
                responder(['error' => texto('errores.galeria.foto_no_recibida', ['nombre' => $nombre])], 400);
            }
            $mime = $tipoReal->file($archivo['tmp_name']);
            if (!isset(FORMATOS_GALERIA[$mime])) {
                responder(['error' => texto('errores.galeria.foto_tipo', ['nombre' => $nombre])], 415);
            }
            $archivo['nombre_limpio'] = $nombre;
            $archivo['extension'] = FORMATOS_GALERIA[$mime];
            // Las subcarpetas solo tienen sentido en el Drive.
            $archivo['niveles'] = $destino['tipo'] === null ? nivelesSubcarpeta($archivo['subcarpeta']) : [];
        }
        unset($archivo);

        $carpetaDisco = carpetaDeDestino($destino);
        $insertar = $db->prepare(
            'INSERT INTO galeria_fotos (ronda, tipo_evento, id_evento, id_carpeta, archivo, nombre_original, id_usuario)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $guardadas = 0;
        foreach ($archivos as $archivo) {
            // Subcarpetas del Drive de la ruta de la foto (se crean si no existen).
            $carpetaId = $destino['carpeta'];
            foreach ($archivo['niveles'] as $nivel) {
                $carpetaId = buscarOCrearCarpeta($db, $destino['ronda'], $carpetaId, $nivel);
            }
            // Nombre aleatorio: evita colisiones y que el nombre original llegue al disco.
            $nombreDisco = bin2hex(random_bytes(16)) . '.' . $archivo['extension'];
            try {
                $relativa = guardarSubidoEn('galeria', $carpetaDisco, $nombreDisco, $archivo['tmp_name']);
            } catch (RuntimeException) {
                responder(['error' => texto('errores.galeria.foto_no_guardada', [
                    'nombre' => $archivo['nombre_limpio'],
                    'n' => $guardadas,
                ])], 500);
            }
            try {
                $insertar->execute([
                    $destino['ronda'], $destino['tipo'], $destino['evento']['id'] ?? null, $carpetaId,
                    $relativa, $archivo['nombre_limpio'], $usuario['id'],
                ]);
            } catch (Throwable $error) {
                borrarDeAlmacen('galeria', $relativa);
                throw $error;
            }
            $guardadas++;
        }
        responder(['ok' => true, 'subidas' => $guardadas]);

    case 'borrar':
        exigirPost();
        $foto = buscarFoto($db, (int) ($_POST['id'] ?? 0));
        if ($foto === null) {
            responder(['error' => texto('errores.galeria.no_existe')], 404);
        }
        $db->prepare('DELETE FROM galeria_fotos WHERE id = ?')->execute([$foto['id']]);
        borrarDeAlmacen('galeria', $foto['archivo']);
        responder(['ok' => true]);

    case 'mover':
        exigirPost();
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
        if (!$ids) {
            responder(['error' => texto('errores.galeria.ninguna_elegida')], 400);
        }
        if (count($ids) > MAXIMO_FOTOS_POR_MOVIMIENTO) {
            responder(['error' => texto('errores.galeria.maximo_mover', ['n' => MAXIMO_FOTOS_POR_MOVIMIENTO])], 400);
        }
        $destino = leerDestino($db, $_POST);
        $fotos = [];
        foreach ($ids as $id) {
            $foto = buscarFoto($db, $id);
            if ($foto === null) {
                responder(['error' => texto('errores.galeria.no_existe')], 404);
            }
            $fotos[] = $foto;
        }
        $carpetaDisco = carpetaDeDestino($destino);
        $actualizar = $db->prepare(
            'UPDATE galeria_fotos SET ronda = ?, tipo_evento = ?, id_evento = ?, id_carpeta = ?, archivo = ? WHERE id = ?'
        );
        foreach ($fotos as $foto) {
            // El archivo pasa a la carpeta del disco del destino (E-17).
            try {
                $archivo = recolocarEnAlmacen('galeria', $foto['archivo'], $carpetaDisco);
            } catch (RuntimeException $error) {
                responder(['error' => $error->getMessage()], 500);
            }
            $actualizar->execute([
                $destino['ronda'], $destino['tipo'], $destino['evento']['id'] ?? null, $destino['carpeta'],
                $archivo, $foto['id'],
            ]);
        }
        responder(['ok' => true, 'movidas' => count($fotos)]);

    case 'crear_carpeta':
        exigirPost();
        $ano = (int) ($_POST['ronda'] ?? 0);
        if ($ano < PRIMERA_RONDA_GALERIA || $ano > rondaMaxima($db)) {
            responder(['error' => texto('errores.galeria.ronda_no_valida')], 400);
        }
        $padre = padrePedido($db, $ano);
        $nombre = nombreCarpetaPedido();
        if (carpetaRepetida($db, $ano, $padre, $nombre)) {
            responder(['error' => texto('errores.galeria.carpeta_repetida', ['nombre' => $nombre])], 409);
        }
        $db->prepare('INSERT INTO galeria_carpetas (ronda, id_padre, nombre) VALUES (?, ?, ?)')
            ->execute([$ano, $padre, $nombre]);
        responder(['ok' => true, 'id' => (int) $db->lastInsertId()]);

    case 'renombrar_carpeta':
        exigirPost();
        $carpeta = buscarCarpeta($db, (int) ($_POST['id'] ?? 0));
        if ($carpeta === null) {
            responder(['error' => texto('errores.galeria.carpeta_no_valida')], 404);
        }
        $nombre = nombreCarpetaPedido();
        $padre = $carpeta['id_padre'] === null ? null : (int) $carpeta['id_padre'];
        if (carpetaRepetida($db, (int) $carpeta['ronda'], $padre, $nombre, (int) $carpeta['id'])) {
            responder(['error' => texto('errores.galeria.carpeta_repetida', ['nombre' => $nombre])], 409);
        }
        $db->prepare('UPDATE galeria_carpetas SET nombre = ? WHERE id = ?')->execute([$nombre, $carpeta['id']]);
        responder(['ok' => true]);

    case 'mover_carpeta':
        exigirPost();
        $carpeta = buscarCarpeta($db, (int) ($_POST['id'] ?? 0));
        if ($carpeta === null) {
            responder(['error' => texto('errores.galeria.carpeta_no_valida')], 404);
        }
        $padre = padrePedido($db, (int) $carpeta['ronda']);
        // No puede ir dentro de sí misma ni de una de sus subcarpetas.
        for ($paso = $padre; $paso !== null; $paso = buscarCarpeta($db, $paso)['id_padre'] ?? null) {
            $paso = (int) $paso;
            if ($paso === (int) $carpeta['id']) {
                responder(['error' => texto('errores.galeria.carpeta_dentro_de_si')], 400);
            }
        }
        if (carpetaRepetida($db, (int) $carpeta['ronda'], $padre, $carpeta['nombre'], (int) $carpeta['id'])) {
            responder(['error' => texto('errores.galeria.carpeta_repetida', ['nombre' => $carpeta['nombre']])], 409);
        }
        $db->prepare('UPDATE galeria_carpetas SET id_padre = ? WHERE id = ?')->execute([$padre, $carpeta['id']]);
        responder(['ok' => true]);

    case 'borrar_carpeta':
        exigirPost();
        $carpeta = buscarCarpeta($db, (int) ($_POST['id'] ?? 0));
        if ($carpeta === null) {
            responder(['error' => texto('errores.galeria.carpeta_no_valida')], 404);
        }
        $ocupada = $db->prepare('SELECT (SELECT COUNT(*) FROM galeria_carpetas WHERE id_padre = ?)
                                      + (SELECT COUNT(*) FROM galeria_fotos WHERE id_carpeta = ?)');
        $ocupada->execute([$carpeta['id'], $carpeta['id']]);
        if ((int) $ocupada->fetchColumn() > 0) {
            responder(['error' => texto('errores.galeria.carpeta_no_vacia')], 409);
        }
        $db->prepare('DELETE FROM galeria_carpetas WHERE id = ?')->execute([$carpeta['id']]);
        responder(['ok' => true]);

    default:
        responder(['error' => texto('errores.comun.accion_no_valida')], 400);
}
