<?php

require_once __DIR__ . '/variables.php';

// Conexión con MySQL. Los datos se leen con variableEntorno() (variables.php): entorno,
// SetEnv de Apache o server/data/credenciales.php. Nunca se conecta como root.
function obtenerConexion(bool $incluirBase = true): PDO
{
    $host = variableEntorno('INGERIAR_DB_HOST', 'localhost');
    $puerto = variableEntorno('INGERIAR_DB_PORT', '3306');
    $nombre = variableEntorno('INGERIAR_DB_NAME', 'ingeriar');
    $usuario = variableEntorno('INGERIAR_DB_USER', 'ingeriar_app');
    $contrasena = contrasenaBaseDatos();

    $dsn = "mysql:host={$host};port={$puerto};"
        . ($incluirBase ? "dbname={$nombre};" : '')
        . 'charset=utf8mb4';
    return new PDO($dsn, $usuario, $contrasena, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
