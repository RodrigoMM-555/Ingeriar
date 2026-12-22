<?php

require_once __DIR__ . '/../idioma/idioma.php';

// Configuración del servidor (E-10): base de datos, copias de seguridad y token del instalador.
//
// Cada valor se busca, por este orden:
//   1. En la variable de entorno (terminal, cron) o en la que define Apache con SetEnv.
//   2. En server/data/credenciales.php, un fichero local que no se sube al repositorio
//      (.gitignore). La plantilla es credenciales.ejemplo.php.
//   3. En el valor por defecto que recibe la función.
// La contraseña de MySQL no tiene valor por defecto: el repositorio es público.

function variableEntorno(string $nombre, string $porDefecto = ''): string
{
    static $locales = null;

    $valor = getenv($nombre);
    if ($valor === false || $valor === '') {
        $valor = (string) ($_SERVER[$nombre] ?? '');
    }
    if ($valor !== '') {
        return $valor;
    }
    if ($locales === null) {
        $ruta = __DIR__ . '/credenciales.php';
        $locales = is_file($ruta) ? (array) require $ruta : [];
    }
    return (string) ($locales[$nombre] ?? $porDefecto);
}

// Contraseña de MySQL. Si no está configurada se corta con el mensaje que explica dónde ponerla.
function contrasenaBaseDatos(): string
{
    $contrasena = variableEntorno('INGERIAR_DB_PASSWORD');
    if ($contrasena === '') {
        throw new RuntimeException(texto('errores.base_datos.sin_contrasena'));
    }
    return $contrasena;
}
