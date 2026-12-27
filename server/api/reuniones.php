<?php

// Reuniones (E-62). Punto de entrada del módulo server/reuniones/: comprueba la sesión y deja
// la petición en manos del controlador, que tiene la lista de acciones y sus permisos.
// Diseño: docs/REUNIONES.md.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../reuniones/ControladorReuniones.php';

$db = obtenerConexion();
$usuario = exigirUsuario($db);
(new ControladorReuniones(new ServicioReuniones(new RepositorioReuniones($db), $usuario)))
    ->atender((string) ($_GET['accion'] ?? ''));
