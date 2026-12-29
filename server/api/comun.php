<?php

// Funciones comunes de las API (E-02): antes había una copia en cada archivo.

// E-36: texto() para los mensajes de error en el idioma del usuario.
require_once __DIR__ . '/../idioma/idioma.php';
require_once __DIR__ . '/../data/configuracion.php';

// Responde en JSON y termina la petición. También la usan sesion.php y permisos.php
// para los errores 401 y 403.
function responder($datos, int $estado = 200): never
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// E-95: un fallo que nadie ha previsto (la base caída, un error del código…). Antes salía un 500 sin
// contenido. El detalle va solo al registro del servidor, con un código que también ve el usuario.
function responderErrorServidor(Throwable $error): never
{
    $codigo = strtoupper(bin2hex(random_bytes(3)));
    error_log("Ingeriar: error {$codigo}: " . get_class($error) . ': ' . $error->getMessage()
        . ' en ' . $error->getFile() . ':' . $error->getLine());
    if (headers_sent()) {
        exit;
    }
    // Si se estaba preparando un archivo, lo que sale ya no es ese archivo.
    header_remove('Content-Length');
    header_remove('Content-Disposition');
    $mensaje = texto('errores.comun.servidor', ['codigo' => $codigo]);
    // archivo.php responde los errores en texto, no en JSON.
    if (defined('ERRORES_EN_TEXTO')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit($mensaje);
    }
    responder(['error' => $mensaje, 'error_servidor' => true, 'codigo' => $codigo], 500);
}

if (PHP_SAPI !== 'cli') {
    set_exception_handler('responderErrorServidor');
}

// Nombre no vacío, en UTF-8 válido y de $maximo caracteres como mucho (cargos y comisiones,
// E-29). Cuenta caracteres, no bytes, con iconv y no con mbstring: mbstring es opcional
// (server/instalacion/Dependencias.php) y sin ella mb_strlen() daba un error 500. iconv_strlen()
// con bytes que no son UTF-8 devuelve false y da un aviso, por eso se comprueba antes.
function nombreValido(string $nombre, int $maximo = 100): bool
{
    return $nombre !== '' && preg_match('//u', $nombre) === 1
        && iconv_strlen($nombre, 'UTF-8') <= $maximo;
}

// Tamaño máximo de un archivo subido, en bytes, según la configuración del grupo.
function tamanoMaximoArchivos(): int
{
    return max(1, (int) (leerConfiguracion()['tamano_maximo_archivos_mb'] ?? 10)) * 1024 * 1024;
}

// Borra una carpeta con todo su contenido, solo si está dentro de $base (E-16, rondas
// vencidas). Devuelve cuántos archivos ha borrado.
function borrarCarpetaDentroDe(string $carpeta, string $base): int
{
    $carpeta = realpath($carpeta);
    $base = realpath($base);
    if ($carpeta === false || $base === false || !is_dir($carpeta)
        || !str_starts_with($carpeta, $base . DIRECTORY_SEPARATOR)) {
        return 0;
    }
    $borrados = 0;
    $elementos = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($carpeta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($elementos as $elemento) {
        if ($elemento->isDir() && !$elemento->isLink()) {
            rmdir($elemento->getPathname());
        } elseif (unlink($elemento->getPathname())) {
            $borrados++;
        }
    }
    rmdir($carpeta);
    return $borrados;
}
