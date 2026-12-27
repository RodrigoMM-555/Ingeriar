<?php

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/../auth/intentos.php';
require_once __DIR__ . '/../idioma/idioma.php';

function responderLogin(array $datos, int $estado = 200): never
{
    http_response_code($estado);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderLogin(['error' => texto('errores.comun.metodo_no_permitido')], 405);
}

$datos = json_decode(file_get_contents('php://input'), true);
$email = trim((string) ($datos['email'] ?? ''));
$contrasena = (string) ($datos['contrasena'] ?? '');

if ($email === '' || $contrasena === '') {
    responderLogin(['error' => texto('errores.login.obligatorios')], 400);
}

try {
    $db = obtenerConexion();
    $stmt = $db->prepare(
        'SELECT id, nombre, apellidos, email, `contraseña`
         FROM usuarios WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();
    // E-94: el bloqueo va antes de mirar la contraseña: bloqueada, ni la buena entra. Dice lo mismo exista o no la cuenta.
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $clave = claveIntentos($usuario ? (int) $usuario['id'] : null, $email);
    $minutos = minutosBloqueoLogin($db, $clave, $ip);
} catch (Throwable $error) {
    responderLogin(['error' => texto('errores.login.base_datos')], 500);
}

if ($minutos > 0) {
    responderLogin(['error' => texto('errores.login.bloqueado', ['n' => $minutos])], 429);
}

if (!$usuario) {
    // Se calcula un hash igualmente para que la respuesta tarde lo mismo
    // tanto si el email existe como si no.
    password_verify($contrasena, HASH_COMPARACION_VACIA);
    anotarIntentoFallido($db, $clave, $ip);
    responderLogin(['error' => texto('errores.login.incorrectos')], 401);
}

$guardada = (string) $usuario['contraseña'];
if (!verificarContrasena($contrasena, $guardada)) {
    anotarIntentoFallido($db, $clave, $ip);
    responderLogin(['error' => texto('errores.login.incorrectos')], 401);
}

olvidarIntentos($db, $clave, $ip);

// Migración transparente: si la contraseña estaba en sha256 (versiones anteriores)
// o con un algoritmo antiguo, se reescribe con password_hash al entrar.
if (contrasenaNecesitaActualizarse($guardada)) {
    try {
        $db->prepare('UPDATE usuarios SET `contraseña` = ? WHERE id = ?')
            ->execute([cifrarContrasena($contrasena), (int) $usuario['id']]);
    } catch (Throwable $error) {
        // Si no se puede actualizar, el usuario entra igualmente y se reintenta en el próximo acceso.
    }
}

// E-37: el registro de accesos se conserva un año.
borrarRegistroVencido($db);

session_regenerate_id(true);
$_SESSION['ultima_actividad'] = time();
// E-52: hora de entrada. Si la contraseña cambia después, esta sesión se cierra.
$_SESSION['inicio'] = time();
// Cargos y permisos del usuario (E-13). Se recargan en cada petición posterior.
$_SESSION['usuario'] = cargarPermisosUsuario($db, (int) $usuario['id']);

// E-52: con una contraseña provisional, el cliente va directamente a cambiarla.
responderLogin([
    'usuario' => $_SESSION['usuario'],
    'contrasena_provisional' => ContrasenaUsuario::estado($db, (int) $usuario['id'])['provisional'],
]);
