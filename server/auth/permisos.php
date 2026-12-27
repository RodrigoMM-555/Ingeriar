<?php

// Roles y permisos (E-13).
//
// Cada usuario tiene un cargo básico (administrador, monitor, tutor o comité) y puede tener
// cargos adicionales (cuotas, actas…). E-29: un cargo adicional puede pertenecer a una
// comisión, que da permisos a todos sus cargos. Los permisos de un usuario son la unión de
// los de sus cargos activos y los de las comisiones activas de esos cargos. Las rutas
// preguntan por permisos, nunca por el nombre del cargo ni de la comisión.
//
// En cada petición se vuelven a leer de la base de datos (una sola consulta) y se
// guardan en la sesión: así, quitar un permiso o borrar un usuario tiene efecto
// inmediato, sin esperar a que cierre la sesión.

require_once __DIR__ . '/sesion.php';
require_once __DIR__ . '/../data/configuracion.php';
require_once __DIR__ . '/../dominio/PoliticaPrivacidad.php';
require_once __DIR__ . '/../dominio/ContrasenaUsuario.php';

// E-29: permisos de cada usuario, con las columnas id_usuario y codigo_permiso: los de sus
// cargos activos y los de las comisiones activas de esos cargos. Es el único sitio donde se
// escribe esa unión; las consultas la usan como tabla derivada:
//   FROM (' . SQL_PERMISOS_USUARIOS . ') pu
// (no es una vista de MySQL porque el instalador no las admite en un schema.sql subido).
const SQL_PERMISOS_USUARIOS = 'SELECT ur.id_usuario, rp.codigo_permiso
    FROM usuarios_roles ur
    JOIN roles r ON r.codigo = ur.codigo_rol AND r.activo = 1
    JOIN roles_permisos rp ON rp.codigo_rol = r.codigo
    UNION
    SELECT ur.id_usuario, cp.codigo_permiso
    FROM usuarios_roles ur
    JOIN roles r ON r.codigo = ur.codigo_rol AND r.activo = 1
    JOIN comisiones c ON c.codigo = r.comision AND c.activo = 1
    JOIN comisiones_permisos cp ON cp.codigo_comision = c.codigo';

// Lee los cargos activos y los permisos de un usuario. Devuelve null si el usuario
// ya no existe. E-29: cada cargo trae su comisión (null si no tiene o está desactivada).
function cargarPermisosUsuario(PDO $db, int $usuarioId): ?array
{
    $stmt = $db->prepare(
        'SELECT u.id, u.nombre, u.apellidos, u.email,
                r.codigo AS rol, r.nombre AS nombre_rol, r.basico, r.orden,
                c.codigo AS comision, c.nombre AS nombre_comision, c.orden AS orden_comision
         FROM usuarios u
         LEFT JOIN usuarios_roles ur ON ur.id_usuario = u.id
         LEFT JOIN roles r ON r.codigo = ur.codigo_rol AND r.activo = 1
         LEFT JOIN comisiones c ON c.codigo = r.comision AND c.activo = 1
         WHERE u.id = ?'
    );
    $stmt->execute([$usuarioId]);
    $filas = $stmt->fetchAll();
    if (!$filas) {
        return null;
    }

    $roles = [];
    foreach ($filas as $fila) {
        if ($fila['rol'] !== null) {
            $roles[$fila['rol']] = [
                'codigo' => $fila['rol'],
                'nombre' => $fila['nombre_rol'],
                'basico' => (bool) $fila['basico'],
                'orden' => (int) $fila['orden'],
                'orden_comision' => $fila['comision'] === null ? 0 : (int) $fila['orden_comision'],
                'comision' => $fila['comision'] === null ? null
                    : ['codigo' => $fila['comision'], 'nombre' => $fila['nombre_comision']],
            ];
        }
    }
    $permisosStmt = $db->prepare(
        'SELECT DISTINCT pu.codigo_permiso FROM (' . SQL_PERMISOS_USUARIOS . ') pu WHERE pu.id_usuario = ?'
    );
    $permisosStmt->execute([$usuarioId]);
    $permisos = $permisosStmt->fetchAll(PDO::FETCH_COLUMN);
    sort($permisos);

    // Primero el cargo básico y después los adicionales: los de cada comisión juntos, en el
    // orden de las comisiones, y los que no tienen comisión al principio.
    uasort($roles, fn($a, $b) => [!$a['basico'], $a['orden_comision'], $a['orden']]
        <=> [!$b['basico'], $b['orden_comision'], $b['orden']]);
    $roles = array_values(array_map(
        fn($rol) => [
            'codigo' => $rol['codigo'],
            'nombre' => $rol['nombre'],
            'basico' => $rol['basico'],
            'comision' => $rol['comision'],
        ],
        $roles
    ));
    $basico = array_values(array_filter($roles, fn($rol) => $rol['basico']))[0]['codigo'] ?? null;

    $primera = $filas[0];
    // E-36 y E-82: idioma y tema elegidos (null = los del grupo). El idioma lo usa idiomaActual() en cada petición.
    $preferencias = $db->prepare('SELECT idioma, tema FROM usuarios_preferencias WHERE id_usuario = ?');
    $preferencias->execute([$usuarioId]);
    ['idioma' => $idiomaUsuario, 'tema' => $tema] = $preferencias->fetch(PDO::FETCH_ASSOC) ?: ['idioma' => null, 'tema' => null];
    return [
        'id' => (int) $primera['id'],
        'nombre' => $primera['nombre'],
        'apellidos' => $primera['apellidos'],
        'email' => $primera['email'],
        'rol_basico' => $basico,
        'roles' => $roles,
        'permisos' => $permisos,
        'idioma' => idiomaValido($idiomaUsuario) ? $idiomaUsuario : null,
        'tema' => $tema,
    ];
}

// Comprueba la sesión y recarga los permisos. Si el usuario ya no existe, cierra la sesión.
// E-52: si la contraseña se cambió después de entrar, también la cierra (401); si es
// provisional, corta con 403 hasta que la cambie. Solo api/cuenta.php pasa
// $exigirContrasena = false, para poder cambiarla.
// E-37: si hay una política de privacidad que no ha aceptado, corta con 403. Solo
// api/privacidad.php y api/cuenta.php pasan $exigirPolitica = false.
function exigirUsuario(PDO $db, bool $exigirPolitica = true, bool $exigirContrasena = true): array
{
    $sesion = exigirAutenticacion();
    // E-18: cierre de sesión tras X minutos sin actividad (0 = sin límite).
    $minutos = max(0, (int) (leerConfiguracion()['sesion_inactividad_minutos'] ?? 0));
    $ultima = (int) ($_SESSION['ultima_actividad'] ?? time());
    if ($minutos > 0 && time() - $ultima > $minutos * 60) {
        $_SESSION = [];
        session_destroy();
        responder(['error' => texto('errores.sesion.caducada'), 'sesion_caducada' => true], 401);
    }
    $_SESSION['ultima_actividad'] = time();
    $usuario = cargarPermisosUsuario($db, (int) $sesion['id']);
    if ($usuario === null) {
        $_SESSION = [];
        session_destroy();
        responder(['error' => texto('errores.comun.no_autenticado')], 401);
    }
    $contrasena = ContrasenaUsuario::estado($db, (int) $usuario['id']);
    if ($contrasena['cambiada_en'] !== null && $contrasena['cambiada_en'] > (int) ($_SESSION['inicio'] ?? 0)) {
        $_SESSION = [];
        session_destroy();
        responder(['error' => texto('errores.sesion.contrasena_cambiada'), 'contrasena_cambiada' => true], 401);
    }
    $_SESSION['usuario'] = $usuario;
    // La contraseña va antes que la política: hasta cambiarla no se puede hacer nada más.
    if ($exigirContrasena && $contrasena['provisional']) {
        responder(['error' => texto('errores.cuenta.provisional'), 'contrasena_pendiente' => true], 403);
    }
    if ($exigirPolitica && PoliticaPrivacidad::pendiente($db, (int) $usuario['id'])) {
        responder(['error' => texto('errores.privacidad.pendiente'), 'politica_pendiente' => true], 403);
    }
    return $usuario;
}

// ¿Tiene el usuario de la sesión este permiso?
function tienePermiso(string $codigo): bool
{
    return in_array($codigo, $_SESSION['usuario']['permisos'] ?? [], true);
}

// ¿Tiene al menos uno de estos permisos?
function tieneAlgunPermiso(array $codigos): bool
{
    foreach ($codigos as $codigo) {
        if (tienePermiso($codigo)) {
            return true;
        }
    }
    return false;
}

// Corta la petición con 403 si no tiene ninguno de los permisos indicados.
function exigirPermiso(string ...$codigos): void
{
    if (!tieneAlgunPermiso($codigos)) {
        responder(['error' => texto('errores.comun.sin_permisos')], 403);
    }
}

// ¿Tiene otro usuario (no el de la sesión) un permiso? Por ejemplo, para comprobar que
// el responsable de una factura puede tener facturas.
function usuarioTienePermiso(PDO $db, int $usuarioId, string $codigo): bool
{
    $stmt = $db->prepare(
        'SELECT 1 FROM (' . SQL_PERMISOS_USUARIOS . ') pu
         WHERE pu.id_usuario = ? AND pu.codigo_permiso = ?
         LIMIT 1'
    );
    $stmt->execute([$usuarioId, $codigo]);
    return (bool) $stmt->fetchColumn();
}

// Número de usuarios que pueden gestionar roles. Nunca debe quedar en cero:
// sería imposible volver a dar permisos a nadie. E-29: cuenta también los permisos que dan
// las comisiones.
function usuariosQueGestionanRoles(PDO $db): int
{
    return (int) $db->query(
        'SELECT COUNT(DISTINCT pu.id_usuario)
         FROM (' . SQL_PERMISOS_USUARIOS . ") pu
         WHERE pu.codigo_permiso = 'roles.gestionar'"
    )->fetchColumn();
}

// Comprueba la lista de cargos de un usuario: deben existir y estar activos, y debe
// haber exactamente un cargo básico. E-42: el tutor (el usuario normal) no puede tener
// cargos adicionales (tampoco los de una comisión, E-29); las familias con un cargo del
// grupo usan el básico «comité».
// Devuelve el mensaje de error o null.
function validarRolesUsuario(PDO $db, array $codigos): ?string
{
    $codigos = array_values(array_unique(array_map('strval', $codigos)));
    if (!$codigos) {
        return texto('errores.cargos.sin_basico');
    }
    $marcas = implode(',', array_fill(0, count($codigos), '?'));
    $stmt = $db->prepare("SELECT codigo, basico FROM roles WHERE activo = 1 AND codigo IN ({$marcas})");
    $stmt->execute($codigos);
    $encontrados = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($encontrados) !== count($codigos)) {
        return texto('errores.cargos.no_existe');
    }
    $basicos = count(array_filter($encontrados, fn($basico) => (bool) $basico));
    if ($basicos !== 1) {
        return texto('errores.cargos.un_basico');
    }
    if (isset($encontrados['tutor']) && count($encontrados) > 1) {
        return texto('errores.cargos.tutor_sin_adicionales');
    }
    return null;
}

// ¿Existe todavía la columna antigua usuarios.rol? (hasta ejecutar la segunda migración)
function existeColumnaRolAntigua(PDO $db): bool
{
    static $existe = null;
    if ($existe === null) {
        $stmt = $db->query(
            "SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol'"
        );
        $existe = (bool) $stmt->fetchColumn();
    }
    return $existe;
}
