<?php

// Ejecuta una migración .sql desde las pruebas (E-29). Las migraciones con procedimientos
// cambian el delimitador con «DELIMITER //», que solo entiende el cliente mysql: aquí se
// respeta para no partir el procedimiento por sus «;». Se saltan las líneas de comentario.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

function ejecutarMigracionSql(PDO $db, string $ruta): void
{
    $delimitador = ';';
    $actual = '';
    foreach (preg_split('/\R/', (string) file_get_contents($ruta)) as $linea) {
        if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $linea, $coincidencia)) {
            $delimitador = $coincidencia[1];
            continue;
        }
        if (preg_match('/^\s*--/', $linea)) {
            continue;
        }
        $actual .= $linea . "\n";
        if (str_ends_with(rtrim($linea), $delimitador)) {
            $sentencia = trim(substr(rtrim($actual), 0, -strlen($delimitador)));
            if ($sentencia !== '') {
                $db->exec($sentencia);
            }
            $actual = '';
        }
    }
    if (trim($actual) !== '') {
        $db->exec(trim($actual));
    }
}
