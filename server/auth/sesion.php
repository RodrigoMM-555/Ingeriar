<?php

// E-36: texto() para los mensajes de error.
require_once __DIR__ . '/../idioma/idioma.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function usuarioActual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function exigirAutenticacion(): array
{
    $usuario = usuarioActual();
    if ($usuario === null) {
        responder(['error' => texto('errores.comun.no_autenticado')], 401);
    }
    return $usuario;
}

// Las comprobaciones de permisos están en permisos.php (exigirUsuario, exigirPermiso).
