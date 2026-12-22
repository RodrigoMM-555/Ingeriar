<?php

// Lista de comprobación del servidor (E-30). Dice qué falta para que Ingeriar funcione.
//
// Uso, como el usuario de Apache (así se comprueban sus permisos de escritura y su PATH):
//   sudo -u www-data php server/herramientas/comprobar-servidor.php
// Las credenciales de MySQL se leen igual que en la aplicación (variables de entorno o
// server/data/credenciales.php). Devuelve 0 si no falta nada obligatorio y 1 si falta algo.
// Qué es cada cosa y cómo instalarla: docs/DEPENDENCIAS.md.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../instalacion/Dependencias.php';
require_once __DIR__ . '/../data/variables.php';

$errores = 0;
$linea = function (bool $bien, string $texto, bool $obligatoria = true) use (&$errores): void {
    echo ($bien ? '  OK     ' : ($obligatoria ? '  FALTA  ' : '  AVISO  ')) . $texto . "\n";
    if (!$bien && $obligatoria) {
        $errores++;
    }
};

echo "PHP\n";
$linea(version_compare(PHP_VERSION, Dependencias::PHP_MINIMA, '>='),
    'PHP ' . PHP_VERSION . ' (mínima ' . Dependencias::PHP_MINIMA . ')');

echo "\nExtensiones de PHP\n";
foreach (Dependencias::EXTENSIONES as $codigo => [$paquete, $obligatoria]) {
    $linea(extension_loaded($codigo), "{$codigo} (paquete {$paquete})" . ($obligatoria ? '' : ', opcional'), $obligatoria);
}
// Solo para las pruebas automáticas (server/pruebas/pruebas.php hace las peticiones con cURL).
$linea(extension_loaded('curl'), 'curl (paquete php-curl), solo para las pruebas automáticas', false);

echo "\nProgramas externos\n";
foreach (Dependencias::PROGRAMAS as $codigo => $paquete) {
    $ruta = Dependencias::rutaPrograma($codigo);
    $linea($ruta !== null, "{$codigo} (paquete {$paquete})" . ($ruta ? ": {$ruta}" : ''), false);
}

echo "\nPermisos de escritura (usuario " . (function_exists('posix_getpwuid')
    ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user()) . ")\n";
$raiz = dirname(__DIR__, 2);
foreach (Dependencias::ESCRITURA as $ruta) {
    $linea(is_writable($raiz . '/' . $ruta), $ruta);
}

echo "\nBase de datos\n";
if (variableEntorno('INGERIAR_DB_PASSWORD') === '') {
    $linea(false, 'Contraseña de MySQL: en server/data/credenciales.php o en INGERIAR_DB_PASSWORD (Apache, con SetEnv)');
} elseif (!extension_loaded('pdo_mysql')) {
    $linea(false, 'Conexión con MySQL: falta pdo_mysql');
} else {
    require_once __DIR__ . '/../data/database.php';
    try {
        $db = obtenerConexion();
        $datos = $db->query('SELECT VERSION() AS version, CURRENT_USER() AS usuario, DATABASE() AS base')->fetch();
        $linea(true, "Conexión con {$datos['base']} como {$datos['usuario']} (MySQL {$datos['version']})");
        $linea(!str_starts_with((string) $datos['usuario'], 'root@'), 'No se conecta como root');
        $linea(version_compare((string) $datos['version'], '8.0', '>='), 'MySQL 8.0 o posterior');
        $linea((bool) $db->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn(),
            'Esquema instalado (si no, abre instalador.html)', false);
    } catch (Throwable $error) {
        $linea(false, 'Conexión con MySQL: ' . $error->getMessage());
    }
}

echo "\nCopias de seguridad\n";
$linea(variableEntorno('INGERIAR_COPIAS_CLAVE') !== '',
    'INGERIAR_COPIAS_CLAVE definida (sin ella las copias, con datos de menores, no se cifran)', false);

echo "\n" . match (true) {
    $errores === 0 => "No falta nada obligatorio.\n",
    $errores === 1 => "Falta 1 cosa obligatoria.\n",
    default => "Faltan {$errores} cosas obligatorias.\n",
};
exit($errores === 0 ? 0 : 1);
