<?php

// Cuenta del usuario de la sesión (E-52). Rutas (?accion=):
//   estado              GET   si la contraseña es provisional y la longitud mínima
//   cambiar_contrasena  POST  {actual, nueva, repetida}
//   avisos              GET   tipos de aviso que puede recibir y si los tiene activados (E-19)
//   guardar_avisos      POST  {preferencias: {tipo: bool}}
//   push_estado         GET   si el servidor envía avisos push y su clave pública VAPID (E-53)
//   push_suscribir      POST  suscripción del navegador: {endpoint, keys: {p256dh, auth}}
//   push_anular         POST  {endpoint}: este dispositivo deja de recibirlos
//   idioma              GET   idioma elegido (null = el del grupo), el del grupo y los que hay (E-36)
//   guardar_idioma      POST  {idioma: "va"} o {idioma: null} para volver al del grupo
//   guardar_tema        POST  {tema: "claro", "oscuro", "dispositivo" o null, el del grupo} (E-82)
//
// El usuario sale siempre de la sesión, nunca de la petición: nadie cambia la contraseña de
// otro por aquí (eso es la tabla de usuarios, con usuarios.gestionar). Estas rutas se pueden
// usar con la contraseña provisional y con la política de privacidad sin aceptar, salvo las
// de los avisos. El idioma también: así se puede leer la política en el propio idioma.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/../dominio/ContrasenaUsuario.php';
require_once __DIR__ . '/../dominio/Avisos.php';
require_once __DIR__ . '/../dominio/AvisosPush.php';

try {
    $db = obtenerConexion();
    $usuario = exigirUsuario($db, false, false);
    $accion = $_GET['accion'] ?? '';

    switch ($accion) {
        case 'estado':
            responder([
                'provisional' => ContrasenaUsuario::estado($db, (int) $usuario['id'])['provisional'],
                'longitud_minima' => longitudMinimaContrasena(),
            ]);

        case 'cambiar_contrasena':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            $datos = json_decode((string) file_get_contents('php://input'), true);
            $datos = is_array($datos) ? $datos : [];
            $actual = (string) ($datos['actual'] ?? '');
            $nueva = (string) ($datos['nueva'] ?? '');
            $repetida = (string) ($datos['repetida'] ?? '');
            if ($actual === '' || $nueva === '' || $repetida === '') {
                responder(['error' => texto('errores.cuenta.obligatorios')], 400);
            }
            $guardada = $db->prepare('SELECT `contraseña` FROM usuarios WHERE id = ?');
            $guardada->execute([(int) $usuario['id']]);
            // 400 y no 401: un 401 haría que el cliente diera la sesión por cerrada.
            if (!verificarContrasena($actual, (string) $guardada->fetchColumn())) {
                responder(['error' => texto('errores.cuenta.actual_incorrecta')], 400);
            }
            if ($nueva !== $repetida) {
                responder(['error' => texto('errores.cuenta.no_coinciden')], 400);
            }
            $errorContrasena = validarContrasena($nueva);
            if ($errorContrasena !== null) {
                responder(['error' => $errorContrasena], 400);
            }
            if ($nueva === $actual) {
                responder(['error' => texto('errores.cuenta.igual_que_actual')], 400);
            }
            ContrasenaUsuario::cambiarPropia($db, (int) $usuario['id'], $nueva);
            // Las demás sesiones del usuario se cierran (empezaron antes del cambio); esta se
            // renueva y sigue abierta.
            session_regenerate_id(true);
            $_SESSION['inicio'] = time();
            registrarAcceso($db, $usuario, 'cambiar_contrasena', 'cuenta', null, 'propia');
            responder(['ok' => true]);

        // E-19: qué avisos quiere recibir. Necesitan la cuenta al día (contraseña y política).
        case 'avisos':
        case 'guardar_avisos':
            $usuario = exigirUsuario($db);
            $avisos = new Avisos($db, (int) $usuario['id'], $usuario['permisos'] ?? []);
            if ($accion === 'guardar_avisos') {
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
                }
                $datos = json_decode((string) file_get_contents('php://input'), true);
                $elegidos = is_array($datos['preferencias'] ?? null) ? $datos['preferencias'] : [];
                $avisos->guardarPreferencias(array_map(fn($valor) => $valor === true, $elegidos));
            }
            responder(['preferencias' => $avisos->preferencias()]);

        // E-53: avisos push de este dispositivo. El usuario sale de la sesión, nunca de la petición.
        case 'push_estado':
            exigirUsuario($db);
            $disponible = AvisosPush::disponible();
            responder([
                'disponible' => $disponible,
                'clave_publica' => $disponible ? AvisosPush::claves()['publica'] : null,
            ]);

        case 'push_suscribir':
        case 'push_anular':
            $usuario = exigirUsuario($db);
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            $datos = json_decode((string) file_get_contents('php://input'), true);
            $datos = is_array($datos) ? $datos : [];
            if ($accion === 'push_anular') {
                AvisosPush::anular($db, (int) $usuario['id'], (string) ($datos['endpoint'] ?? ''));
                responder(['ok' => true]);
            }
            $motivo = AvisosPush::motivoNoDisponible();
            if ($motivo !== null) {
                responder(['error' => texto($motivo)], 503);
            }
            $error = AvisosPush::suscribir($db, $usuario, $datos);
            if ($error !== null) {
                responder(['error' => texto($error)], 400);
            }
            responder(['ok' => true]);

        // E-36: idioma de la cuenta. Solo el propio: el id sale de la sesión.
        case 'idioma':
            responder([
                'idioma' => $usuario['idioma'] ?? null,
                'grupo' => idiomaGrupo(),
                'disponibles' => idiomasDisponibles(),
            ]);

        case 'guardar_idioma':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            $datos = json_decode((string) file_get_contents('php://input'), true);
            $elegido = is_array($datos) ? ($datos['idioma'] ?? null) : null;
            if ($elegido !== null && !idiomaValido($elegido)) {
                responder(['error' => texto('errores.cuenta.idioma_no_valido')], 400);
            }
            $guardar = $db->prepare(
                'INSERT INTO usuarios_preferencias (id_usuario, idioma) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE idioma = ?'
            );
            $guardar->execute([(int) $usuario['id'], $elegido, $elegido]);
            // La respuesta ya sale en el idioma nuevo.
            $_SESSION['usuario']['idioma'] = $elegido;
            responder(['ok' => true, 'idioma' => $elegido]);

        // E-82: tema de la cuenta. Solo el propio, como el idioma.
        case 'guardar_tema':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            $datos = json_decode((string) file_get_contents('php://input'), true);
            $elegido = is_array($datos) ? ($datos['tema'] ?? null) : null;
            if (!in_array($elegido, [null, 'claro', 'oscuro', 'dispositivo'], true)) {
                responder(['error' => texto('errores.cuenta.tema_no_valido')], 400);
            }
            $db->prepare(
                'INSERT INTO usuarios_preferencias (id_usuario, tema) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE tema = VALUES(tema)'
            )->execute([(int) $usuario['id'], $elegido]);
            $_SESSION['usuario']['tema'] = $elegido;
            responder(['ok' => true, 'tema' => $elegido]);

        default:
            responder(['error' => texto('errores.comun.accion_no_valida')], 400);
    }
} catch (PDOException $error) {
    error_log('Ingeriar: cuenta: ' . $error->getMessage());
    responder(['error' => texto('errores.cuenta.base_datos')], 500);
}
