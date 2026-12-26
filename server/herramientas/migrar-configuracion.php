<?php

// Pasa la configuración del grupo de una instalación anterior a E-55 a storage/ (E-55).
//
// Antes, lo que se guardaba en Configuración se escribía en server/data/config.php, dentro del
// código. Desde E-55 se guarda en storage/configuracion/config.json y config.php son los valores de
// fábrica. Este script copia el config.php modificado de la instalación a config.json.
//
// Uso, como el usuario de Apache (para que el fichero nuevo sea suyo):
//   sudo -u www-data php server/herramientas/migrar-configuracion.php
//       [--desde=<config.php antiguo>]   por defecto, server/data/config.php
//       [--storage=<carpeta storage>]    por defecto, storage/ del proyecto
//       [--sobrescribir]                 cambiar una configuración ya guardada en storage/
//
// Se puede repetir: si ya hay una configuración guardada en storage/ no la toca (salvo con
// --sobrescribir). Devuelve 0 si ha copiado o no había nada que hacer y 1 si hay un error.
// Cuándo lanzarlo: docs/DEPENDENCIAS.md, «Actualizar una instalación anterior a E-55».

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/configuracion.php';

$opciones = getopt('', ['desde:', 'storage:', 'sobrescribir']);
$desde = (string) ($opciones['desde'] ?? RUTA_CONFIGURACION_FABRICA);
$carpeta = isset($opciones['storage'])
    ? rtrim((string) $opciones['storage'], '/') . '/configuracion'
    : CARPETA_CONFIGURACION;
// Para los mensajes, la ruta sin «..» si la carpeta ya existe.
$destino = (realpath($carpeta) ?: $carpeta) . '/config.json';

$origen = is_file($desde) ? json_decode((string) file_get_contents($desde), true) : null;
if (!is_array($origen)) {
    fwrite(STDERR, "No se puede leer la configuración de {$desde} (no existe o no es un JSON válido).\n");
    exit(1);
}
if (is_file($destino) && !isset($opciones['sobrescribir'])) {
    echo "Ya hay una configuración guardada en {$destino}: no se cambia.\n"
        . "Para sustituirla por la de {$desde}, repite con --sobrescribir.\n";
    exit(0);
}

if (!guardarConfiguracion($origen, $carpeta, true)) {
    fwrite(STDERR, "No se pudo guardar {$destino}.\n"
        . "¿Lo estás lanzando como el usuario de Apache? (sudo -u www-data php …)\n");
    exit(1);
}
echo "Configuración copiada de {$desde} a {$destino} (" . count($origen) . " claves).\n";
if (realpath($desde) === realpath(RUTA_CONFIGURACION_FABRICA)) {
    echo "Comprueba en la aplicación que todo sigue igual y después deja server/data/config.php como en\n"
        . "el repositorio (valores de fábrica): git checkout server/data/config.php\n";
}
exit(0);
