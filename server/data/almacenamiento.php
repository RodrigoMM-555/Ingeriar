<?php

// Carpetas de los archivos subidos de la galería y las facturas (E-17), y de las actas (E-67).
//
//   storage/galeria/<ronda>/<id>-<nombre-del-evento>/<aleatorio>.<ext>
//   storage/galeria/<ronda>/sin-evento-<tipo>/<aleatorio>.<ext>     (E-41: tipo sin evento)
//   storage/galeria/<ronda>/drive/<aleatorio>.<ext>                 (E-41: carpeta Drive)
//   storage/facturas/<ronda>/factura-<id>-<aleatorio>.<ext>
//   storage/reuniones/<ronda>/acta-<aleatorio>.pdf
//
// La ronda de una foto es la de la fecha de inicio de su evento; la de una factura, la de
// su fecha de compra. En la base de datos se guarda la ruta relativa a storage/<tipo>/.
// Si cambian la fecha o el nombre del evento, o la fecha de compra, el archivo se mueve a
// su carpeta nueva (recolocarFotosEvento, recolocarImagenFactura).
// Las funciones lanzan RuntimeException si falla el disco: así las usan igual la API y los
// scripts de línea de comandos.

require_once __DIR__ . '/secciones.php';
require_once __DIR__ . '/../idioma/idioma.php';

const TIPOS_ALMACEN = ['galeria', 'facturas', 'reuniones'];

function baseAlmacen(string $tipo): string
{
    if (!in_array($tipo, TIPOS_ALMACEN, true)) {
        throw new InvalidArgumentException(texto('errores.almacenamiento.tipo_desconocido', ['tipo' => $tipo]));
    }
    $directorio = __DIR__ . '/../../storage/' . $tipo;
    if (!is_dir($directorio) && !mkdir($directorio, 0770, true)) {
        throw new RuntimeException(texto('errores.almacenamiento.carpeta_tipo', ['tipo' => $tipo]));
    }
    return realpath($directorio);
}

// Ruta física de un archivo, solo si existe y está dentro de storage/<tipo>/.
function rutaEnAlmacen(string $tipo, ?string $relativa): ?string
{
    if (!$relativa) {
        return null;
    }
    $base = baseAlmacen($tipo);
    $ruta = realpath($base . DIRECTORY_SEPARATOR . ltrim($relativa, '/'));
    if ($ruta === false || !is_file($ruta) || !str_starts_with($ruta, $base . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $ruta;
}

// «45-acampada-de-otono»: id delante (no se repite) y nombre sin acentos ni símbolos.
function carpetaConNombre(int $id, string $nombre): string
{
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nombre) ?: $nombre;
    $texto = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($texto)), '-');
    return $id . ($texto !== '' ? '-' . substr($texto, 0, 60) : '');
}

function carpetaGaleriaEvento(int $id, string $nombre, string $fechaInicio): string
{
    return rondaActual(new DateTimeImmutable($fechaInicio)) . '/' . carpetaConNombre($id, $nombre);
}

// E-41: año en que empieza la ronda de una fecha (2026 = ronda 2026-2027, de septiembre a agosto).
function anoDeRonda(string $fecha): int
{
    $momento = new DateTimeImmutable($fecha);
    $ano = (int) $momento->format('Y');
    return (int) $momento->format('n') >= 9 ? $ano : $ano - 1;
}

// «26-27»: el código de la carpeta de una ronda, a partir del año en que empieza.
function codigoDeRonda(int $ano): string
{
    return sprintf('%02d-%02d', $ano % 100, ($ano + 1) % 100);
}

// E-41: carpeta de las fotos de un tipo de evento sin evento concreto, y la del Drive.
// Las subcarpetas del Drive solo están en la base de datos: en el disco van todas juntas.
function carpetaGaleriaTipo(int $ronda, string $tipo): string
{
    // El tipo es un código del catálogo (sabado, acampada…): solo se dejan letras, cifras y guiones.
    return codigoDeRonda($ronda) . '/sin-evento-' . (preg_replace('/[^a-z0-9_-]/', '', strtolower($tipo)) ?: 'tipo');
}

function carpetaGaleriaDrive(int $ronda): string
{
    return codigoDeRonda($ronda) . '/drive';
}

function carpetaFactura(string $fechaCompra): string
{
    return rondaActual(new DateTimeImmutable($fechaCompra));
}

// Guarda un archivo recién subido en storage/<tipo>/<carpeta>/<nombre> y devuelve la ruta relativa.
function guardarSubidoEn(string $tipo, string $carpeta, string $nombre, string $temporal): string
{
    $directorio = baseAlmacen($tipo) . DIRECTORY_SEPARATOR . $carpeta;
    if (!is_dir($directorio) && !mkdir($directorio, 0770, true)) {
        throw new RuntimeException(texto('errores.almacenamiento.carpeta', ['carpeta' => $carpeta]));
    }
    if (!move_uploaded_file($temporal, $directorio . DIRECTORY_SEPARATOR . $nombre)) {
        throw new RuntimeException(texto('errores.comun.archivo_no_guardado'));
    }
    return $carpeta . '/' . $nombre;
}

// Guarda un archivo creado por la aplicación y devuelve su ruta relativa.
function guardarContenidoEn(string $tipo, string $carpeta, string $nombre, string $contenido): string
{
    $directorio = baseAlmacen($tipo) . DIRECTORY_SEPARATOR . $carpeta;
    if (!is_dir($directorio) && !mkdir($directorio, 0770, true)) {
        throw new RuntimeException(texto('errores.almacenamiento.carpeta', ['carpeta' => $carpeta]));
    }
    if (file_put_contents($directorio . DIRECTORY_SEPARATOR . $nombre, $contenido, LOCK_EX) !== strlen($contenido)) {
        throw new RuntimeException(texto('errores.comun.archivo_no_guardado'));
    }
    return $carpeta . '/' . $nombre;
}

// Quita la carpeta y las de encima mientras estén vacías (sin salir de storage/<tipo>/).
function quitarCarpetasVacias(string $tipo, string $carpeta): void
{
    $base = baseAlmacen($tipo);
    while ($carpeta !== $base && str_starts_with($carpeta, $base . DIRECTORY_SEPARATOR)
        && is_dir($carpeta) && count(scandir($carpeta)) === 2) {
        rmdir($carpeta);
        $carpeta = dirname($carpeta);
    }
}

function borrarDeAlmacen(string $tipo, ?string $relativa): bool
{
    $ruta = rutaEnAlmacen($tipo, $relativa);
    if ($ruta === null || !unlink($ruta)) {
        return false;
    }
    quitarCarpetasVacias($tipo, dirname($ruta));
    return true;
}

// Mueve un archivo a la carpeta que le corresponde. Devuelve su ruta relativa nueva (la
// misma si ya estaba bien o si el archivo no existe).
function recolocarEnAlmacen(string $tipo, string $relativa, string $carpeta): string
{
    $nueva = $carpeta . '/' . basename($relativa);
    $origen = rutaEnAlmacen($tipo, $relativa);
    if ($nueva === $relativa || $origen === null) {
        return $relativa;
    }
    $destino = baseAlmacen($tipo) . DIRECTORY_SEPARATOR . $nueva;
    if (!is_dir(dirname($destino)) && !mkdir(dirname($destino), 0770, true)) {
        throw new RuntimeException(texto('errores.almacenamiento.carpeta', ['carpeta' => $carpeta]));
    }
    if (!rename($origen, $destino)) {
        throw new RuntimeException(texto('errores.almacenamiento.no_movido', ['archivo' => $relativa]));
    }
    quitarCarpetasVacias($tipo, dirname($origen));
    return $nueva;
}

// Pone las fotos de un evento en su carpeta (tras cambiar su fecha o su nombre).
// E-41: también les pone la ronda y el tipo del evento, por si han cambiado.
// Devuelve cuántas se han movido.
function recolocarFotosEvento(PDO $db, int $eventoId): int
{
    if (!$db->query("SHOW TABLES LIKE 'galeria_fotos'")->fetchColumn()) {
        return 0;
    }
    $stmt = $db->prepare('SELECT id, nombre, fecha_inicio, tipo FROM eventos WHERE id = ?');
    $stmt->execute([$eventoId]);
    $evento = $stmt->fetch();
    if (!$evento) {
        return 0;
    }
    $db->prepare('UPDATE galeria_fotos SET ronda = ?, tipo_evento = ? WHERE id_evento = ?')
        ->execute([anoDeRonda($evento['fecha_inicio']), $evento['tipo'], $eventoId]);
    $carpeta = carpetaGaleriaEvento((int) $evento['id'], $evento['nombre'], $evento['fecha_inicio']);
    $fotos = $db->prepare('SELECT id, archivo FROM galeria_fotos WHERE id_evento = ?');
    $fotos->execute([$eventoId]);
    $actualizar = $db->prepare('UPDATE galeria_fotos SET archivo = ? WHERE id = ?');
    $movidas = 0;
    foreach ($fotos->fetchAll() as $foto) {
        $nueva = recolocarEnAlmacen('galeria', $foto['archivo'], $carpeta);
        if ($nueva !== $foto['archivo']) {
            $actualizar->execute([$nueva, $foto['id']]);
            $movidas++;
        }
    }
    return $movidas;
}

// Pone la imagen de una factura en la carpeta de la ronda de su fecha de compra.
function recolocarImagenFactura(PDO $db, int $facturaId): bool
{
    $stmt = $db->prepare('SELECT imagen_factura, fecha_compra FROM facturas WHERE id = ?');
    $stmt->execute([$facturaId]);
    $factura = $stmt->fetch();
    if (!$factura || !$factura['imagen_factura']) {
        return false;
    }
    $nueva = recolocarEnAlmacen('facturas', $factura['imagen_factura'], carpetaFactura($factura['fecha_compra']));
    if ($nueva === $factura['imagen_factura']) {
        return false;
    }
    $db->prepare('UPDATE facturas SET imagen_factura = ? WHERE id = ?')->execute([$nueva, $facturaId]);
    return true;
}
