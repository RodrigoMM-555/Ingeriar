<?php

// Instalador interactivo (E-11). API JSON que usa public/instalador.js.
// Rutas (?accion=):
//   estado        GET   base configurada, si está en uso y si hace falta token
//   modelo        GET   modelo de Ingeriar (server/data/modelo.json)
//   vista_previa  POST  {modelo}                    SQL que se ejecutaría
//   instalar      POST  {modelo, semillas, administrador, token}
//   instalar_sql  POST  multipart: archivo schema.sql, semillas[], administrador[...], token
//
// Seguridad:
//   - Instalación en uso (hay usuarios): solo con una sesión con configuracion.gestionar (E-09).
//   - Si existe INGERIAR_TOKEN_INSTALACION, hay que escribirlo: no basta con llegar a la URL.
//   - En el asistente el SQL lo genera el servidor a partir del modelo validado.
//   - Un schema.sql subido solo puede tener CREATE TABLE, INSERT y ALTER TABLE … ADD.
//   - La contraseña de MySQL sigue viniendo de la configuración del servidor.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../instalacion/ModeloDatos.php';
require_once __DIR__ . '/../instalacion/Dependencias.php';

// E-36: el instalador no se traduce (decisión del usuario): siempre en castellano.
establecerIdioma('es');

// El nombre de cada semilla está en el fichero de idioma: instalador.semilla_<código> (E-36).
const SEMILLAS = [
    'catalogos' => ['archivo' => 'catalogos.sql', 'tabla' => 'categorias_factura'],
    'roles' => ['archivo' => 'roles-permisos.sql', 'tabla' => 'roles_permisos'],
    'documentos' => ['archivo' => 'documentos-base.sql', 'tabla' => 'documentos_base'],
    'reuniones' => ['archivo' => 'reuniones.sql', 'tabla' => 'reuniones_apartados'],
];

function nombreSemilla(string $codigo): string
{
    return texto('instalador.semilla_' . $codigo);
}
const TAMANO_MAXIMO_SQL = 1048576;

function nombreBase(): string
{
    $nombre = variableEntorno('INGERIAR_DB_NAME', 'ingeriar');
    return preg_match('/^[A-Za-z0-9_]+$/', $nombre) ? $nombre : 'ingeriar';
}

// Aplicación en uso = existe la tabla usuarios y tiene filas.
function instalacionEnUso(): bool
{
    try {
        $db = obtenerConexion();
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1049) {
            return false;
        }
        throw $error;
    }
    if (!$db->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn()) {
        return false;
    }
    return (int) $db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
}

function puedeReinstalar(): bool
{
    if (usuarioActual() === null) {
        return false;
    }
    try {
        $db = obtenerConexion();
        $permisos = cargarPermisosUsuario($db, (int) usuarioActual()['id']);
        // E-37 y E-52: el instalador no pasa por exigirUsuario(), así que se comprueban aquí la
        // política y la contraseña provisional.
        return in_array('configuracion.gestionar', $permisos['permisos'] ?? [], true)
            && !PoliticaPrivacidad::pendiente($db, (int) usuarioActual()['id'])
            && !ContrasenaUsuario::estado($db, (int) usuarioActual()['id'])['provisional'];
    } catch (Throwable $error) {
        return false;
    }
}

function tokenRequerido(): string
{
    return variableEntorno('INGERIAR_TOKEN_INSTALACION');
}

// Corta con 403 si no se puede instalar ahora.
function exigirAcceso(string $token): void
{
    // E-30: sin las dependencias obligatorias la aplicación no funcionaría después.
    if (Dependencias::faltaAlgoObligatorio()) {
        responder(['error' => texto('errores.instalador.dependencias')], 500);
    }
    if (instalacionEnUso() && !puedeReinstalar()) {
        responder(['error' => texto('errores.instalador.ya_instalada')], 403);
    }
    $requerido = tokenRequerido();
    if ($requerido !== '' && !hash_equals($requerido, $token)) {
        responder(['error' => texto('errores.instalador.token')], 403);
    }
}

// Conexión a la base configurada, creándola si no existe.
function conexionInstalacion(): PDO
{
    $db = obtenerConexion(false);
    $base = nombreBase();
    $db->exec('CREATE DATABASE IF NOT EXISTS `' . $base . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $db->exec('USE `' . $base . '`');
    return $db;
}

function validarAdministrador(array $datos): ?array
{
    $administrador = [
        'nombre' => trim((string) ($datos['nombre'] ?? '')),
        'apellidos' => trim((string) ($datos['apellidos'] ?? '')),
        'email' => trim((string) ($datos['email'] ?? '')),
        'telefono' => trim((string) ($datos['telefono'] ?? '')),
        'contrasena' => (string) ($datos['contrasena'] ?? ''),
    ];
    if (implode('', $administrador) === '') {
        return null;
    }
    if (in_array('', $administrador, true)) {
        throw new InvalidArgumentException(texto('errores.instalador.administrador_campos'));
    }
    if (filter_var($administrador['email'], FILTER_VALIDATE_EMAIL) === false) {
        throw new InvalidArgumentException(texto('errores.instalador.administrador_email'));
    }
    $error = validarContrasena($administrador['contrasena']);
    if ($error !== null) {
        throw new InvalidArgumentException($error);
    }
    return $administrador;
}

// Ejecuta las semillas elegidas y crea el administrador (si no hay usuarios).
// Devuelve los mensajes para el resumen.
function datosIniciales(PDO $db, array $semillas, ?array $administrador): array
{
    $mensajes = [];
    $db->beginTransaction();
    try {
        foreach ($semillas as $codigo) {
            if (!isset(SEMILLAS[$codigo])) {
                continue;
            }
            $semilla = SEMILLAS[$codigo];
            if (!$db->query("SHOW TABLES LIKE " . $db->quote($semilla['tabla']))->fetchColumn()) {
                throw new InvalidArgumentException(texto('errores.instalador.falta_tabla_semilla', [
                    'nombre' => nombreSemilla($codigo),
                    'tabla' => $semilla['tabla'],
                ]));
            }
            foreach (ModeloDatos::dividirSentencias(file_get_contents(__DIR__ . '/../data/semillas/' . $semilla['archivo'])) as $sentencia) {
                $db->exec($sentencia);
            }
            $mensajes[] = texto('instalador.cargados', ['nombre' => nombreSemilla($codigo)]);
        }
        if ($administrador !== null) {
            if (!$db->query("SHOW TABLES LIKE 'usuarios_roles'")->fetchColumn()
                || !$db->query("SELECT 1 FROM roles WHERE codigo = 'administrador'")->fetchColumn()) {
                throw new InvalidArgumentException(texto('errores.instalador.faltan_cargos'));
            }
            if ((int) $db->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0) {
                $mensajes[] = texto('instalador.ya_hay_usuarios');
            } else {
                $db->prepare('INSERT INTO usuarios (nombre, apellidos, email, telefono, `contraseña`) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$administrador['nombre'], $administrador['apellidos'], $administrador['email'],
                        $administrador['telefono'], cifrarContrasena($administrador['contrasena'])]);
                $db->prepare("INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES (?, 'administrador')")
                    ->execute([(int) $db->lastInsertId()]);
                $mensajes[] = texto('instalador.administrador_creado', ['email' => $administrador['email']]);
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
    return $mensajes;
}

// Ejecuta las sentencias una a una. MySQL confirma cada CREATE/ALTER al momento (no se
// pueden deshacer con una transacción), así que si una falla se informa de cuál.
function ejecutarSentencias(PDO $db, array $sentencias): void
{
    foreach ($sentencias as $numero => $sentencia) {
        try {
            $db->exec($sentencia);
        } catch (PDOException $error) {
            throw new RuntimeException(texto('errores.instalador.sentencia_fallida', [
                'n' => $numero + 1,
                'detalle' => $error->getMessage(),
            ]));
        }
    }
}

$accion = $_GET['accion'] ?? '';
$esJson = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
$datos = $esJson ? (json_decode(file_get_contents('php://input'), true) ?? []) : $_POST;

try {
    switch ($accion) {
        case 'estado':
            $semillas = array_map(fn($codigo) => ['codigo' => $codigo, 'nombre' => nombreSemilla($codigo)],
                array_keys(SEMILLAS));
            // E-30: dependencias del servidor que faltan (Dependencias.php). Sin pdo_mysql no se
            // puede ni mirar la base: se avisa y no se deja instalar.
            if (!extension_loaded('pdo_mysql')) {
                responder([
                    'base' => nombreBase(), 'en_uso' => false, 'puede_instalar' => false,
                    'token_requerido' => tokenRequerido() !== '', 'dependencias' => Dependencias::faltan(),
                    'semillas' => $semillas,
                ]);
            }
            $enUso = instalacionEnUso();
            $puedeInstalar = !$enUso || puedeReinstalar();
            responder([
                'base' => nombreBase(),
                'en_uso' => $enUso,
                'puede_instalar' => $puedeInstalar,
                'token_requerido' => tokenRequerido() !== '',
                // Solo a quien puede instalar: el resto no necesita saber qué le falta al servidor.
                'dependencias' => $puedeInstalar ? Dependencias::faltan() : null,
                'semillas' => $semillas,
            ]);

        case 'modelo':
            exigirAcceso((string) ($_GET['token'] ?? ''));
            responder(json_decode(file_get_contents(__DIR__ . '/../data/modelo.json'), true));

        case 'vista_previa':
            exigirAcceso((string) ($datos['token'] ?? ''));
            $modelo = ModeloDatos::validar((array) ($datos['modelo'] ?? []));
            $sentencias = ModeloDatos::generarSql(obtenerConexion(false), $modelo);
            responder(['sql' => implode(";\n\n", $sentencias) . ";\n", 'sentencias' => count($sentencias)]);

        case 'instalar':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            exigirAcceso((string) ($datos['token'] ?? ''));
            $modelo = ModeloDatos::validar((array) ($datos['modelo'] ?? []));
            $administrador = validarAdministrador((array) ($datos['administrador'] ?? []));
            $db = conexionInstalacion();
            $sentencias = ModeloDatos::generarSql($db, $modelo);
            ejecutarSentencias($db, $sentencias);
            $mensajes = datosIniciales($db, (array) ($datos['semillas'] ?? []), $administrador);
            responder(['ok' => true, 'mensajes' => [
                texto('instalador.resultado_asistente', [
                    'base' => nombreBase(),
                    'tablas' => texto('instalador.n_tablas', ['n' => count($modelo['tablas'])]),
                    'foraneas' => texto('instalador.n_foraneas', ['n' => count($sentencias) - count($modelo['tablas'])]),
                ]),
                ...$mensajes,
            ]]);

        case 'instalar_sql':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
            }
            exigirAcceso((string) ($datos['token'] ?? ''));
            $archivo = $_FILES['archivo'] ?? null;
            if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
                responder(['error' => texto('errores.instalador.sin_archivo')], 400);
            }
            if ($archivo['size'] > TAMANO_MAXIMO_SQL) {
                responder(['error' => texto('errores.instalador.archivo_grande')], 413);
            }
            $sql = (string) file_get_contents($archivo['tmp_name']);
            if (!esUtf8Valido($sql)) {
                responder(['error' => texto('errores.instalador.utf8')], 400);
            }
            // Se valida el archivo entero antes de ejecutar nada.
            $sentencias = [];
            $omitidas = 0;
            foreach (ModeloDatos::dividirSentencias($sql) as $sentencia) {
                if (ModeloDatos::clasificarSentencia($sentencia) === 'ejecutar') {
                    $sentencias[] = $sentencia;
                } else {
                    $omitidas++;
                }
            }
            if (!$sentencias) {
                responder(['error' => texto('errores.instalador.sin_sentencias')], 400);
            }
            $administrador = validarAdministrador((array) ($datos['administrador'] ?? []));
            $db = conexionInstalacion();
            ejecutarSentencias($db, $sentencias);
            $mensajes = datosIniciales($db, (array) ($datos['semillas'] ?? []), $administrador);
            responder(['ok' => true, 'mensajes' => [
                texto($omitidas ? 'instalador.resultado_archivo_omitidas' : 'instalador.resultado_archivo', [
                    'sentencias' => texto('instalador.n_sentencias', ['n' => count($sentencias)]),
                    'base' => nombreBase(),
                    'omitidas' => $omitidas,
                ]),
                ...$mensajes,
            ]]);

        default:
            responder(['error' => texto('errores.comun.accion_no_valida')], 400);
    }
} catch (InvalidArgumentException $error) {
    responder(['error' => $error->getMessage()], 400);
} catch (Throwable $error) {
    if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1698) {
        responder(['error' => texto('errores.instalador.mysql_root')], 500);
    }
    responder(['error' => $error->getMessage()], 500);
}

// Comprueba UTF-8 sin depender de la extensión mbstring.
function esUtf8Valido(string $texto): bool
{
    return preg_match('//u', $texto) === 1;
}
