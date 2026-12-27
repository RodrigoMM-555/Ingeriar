<?php

// Pruebas del instalador interactivo (E-11), incluida la de aceptación: instalar con el
// asistente deja el mismo esquema y los mismos datos iniciales que subir schema.sql.
//
// Hace falta un servidor web de la aplicación configurado con una base de datos VACÍA
// (INGERIAR_DB_NAME) y las mismas variables de entorno en esta terminal:
//   INGERIAR_DB_NAME=<base vacía> INGERIAR_DB_PASSWORD=... \
//     php server/pruebas/pruebas-instalador.php http://localhost:8098 --confirmar
// Al terminar, la base se deja vacía otra vez.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../instalacion/ModeloDatos.php';
require_once __DIR__ . '/migracion-sql.php';

$base = rtrim((string) ($argv[1] ?? ''), '/');
if ($base === '' || !in_array('--confirmar', $argv, true)) {
    fwrite(STDERR, "Uso: INGERIAR_DB_NAME=<base vacía> php server/pruebas/pruebas-instalador.php <url> --confirmar\n");
    exit(2);
}

$resultados = [];
function prueba(string $id, string $descripcion, callable $comprobacion): void
{
    global $resultados;
    try {
        $detalle = $comprobacion();
        $superada = $detalle === true;
        $mensaje = is_string($detalle) ? $detalle : '';
    } catch (Throwable $error) {
        $superada = false;
        $mensaje = $error->getMessage();
    }
    $resultados[] = $superada;
    echo ($superada ? '  OK     ' : '  FALLO  ') . "{$id}  {$descripcion}" . ($superada ? '' : "  → {$mensaje}") . "\n";
}

function http(string $url, ?array $json = null, ?array $multipart = null, ?string $cookies = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    if ($cookies !== null) {
        curl_setopt_array($curl, [CURLOPT_COOKIEFILE => $cookies, CURLOPT_COOKIEJAR => $cookies]);
    }
    if ($json !== null) {
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($json),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
    } elseif ($multipart !== null) {
        curl_setopt_array($curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $multipart]);
    }
    $texto = (string) curl_exec($curl);
    $codigo = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    return ['codigo' => $codigo, 'json' => json_decode($texto, true), 'texto' => $texto];
}

function vaciarBase(PDO $db): void
{
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
        $db->exec('DROP TABLE `' . $tabla . '`');
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
}

// Foto de la base: estructura (modelo) y filas de las tablas de datos iniciales.
function fotoBase(PDO $db): array
{
    $modelo = ModeloDatos::validar(ModeloDatos::desdeBase($db));
    $tablas = array_column($modelo['tablas'], null, 'nombre');
    ksort($tablas);
    foreach ($tablas as &$tabla) {
        usort($tabla['foraneas'], fn($a, $b) => strcmp($a['columna'], $b['columna']));
        sort($tabla['unicos']);
    }
    unset($tabla);
    $datos = [];
    foreach (['tipos_evento', 'secciones', 'categorias_factura', 'comisiones', 'roles', 'permisos', 'roles_permisos',
                 'comisiones_permisos', 'documentos_base', 'reuniones_apartados'] as $tabla) {
        $filas = $db->query('SELECT * FROM `' . $tabla . '`')->fetchAll(PDO::FETCH_ASSOC);
        sort($filas);
        $datos[$tabla] = $filas;
    }
    return ['estructura' => $tablas, 'datos' => $datos];
}

$db = obtenerConexion();
$schema = tempnam(sys_get_temp_dir(), 'schema-');
$peligroso = tempnam(sys_get_temp_dir(), 'peligroso-');
echo "Pruebas del instalador contra {$base} (base «" . $db->query('SELECT DATABASE()')->fetchColumn() . "»)\n\n";
try {
    if ($db->query('SHOW TABLES')->fetchColumn()) {
        throw new RuntimeException('La base de datos no está vacía');
    }
    $foto = null;

    prueba('INI-01', 'En una base vacía el instalador está disponible sin sesión', function () use ($base) {
        $estado = http($base . '/api/instalar.php?accion=estado')['json'] ?? [];
        return ($estado['puede_instalar'] ?? false) && !($estado['en_uso'] ?? true) ?: json_encode($estado);
    });
    prueba('INI-08', 'El estado dice qué dependencias del servidor faltan, con su paquete (E-30)', function () use ($base) {
        $dependencias = (http($base . '/api/instalar.php?accion=estado')['json'] ?? [])['dependencias'] ?? null;
        $claves = ['php', 'php_minima', 'extensiones', 'programas', 'escritura'];
        return is_array($dependencias) && array_diff($claves, array_keys($dependencias)) === []
            && $dependencias['php'] === null ?: json_encode($dependencias);
    });
    prueba('INI-02', 'Un schema.sql con DROP, GRANT o INTO OUTFILE se rechaza sin ejecutar nada', function () use ($base, $peligroso, $db) {
        $codigos = [];
        foreach (["CREATE TABLE a (id INT PRIMARY KEY);\nDROP TABLE usuarios;",
                     "GRANT ALL ON *.* TO 'x'@'%';",
                     "CREATE TABLE b (id INT PRIMARY KEY);\nSELECT * FROM usuarios INTO OUTFILE '/tmp/x';"] as $sql) {
            file_put_contents($peligroso, $sql);
            $codigos[] = http($base . '/api/instalar.php?accion=instalar_sql', null,
                ['archivo' => new CURLFile($peligroso, 'text/plain', 'schema.sql')])['codigo'];
        }
        $tablas = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        return $codigos === [400, 400, 400] && !$tablas ?: 'códigos ' . implode(',', $codigos) . ', tablas ' . implode(',', $tablas);
    });
    prueba('INI-03', 'Un modelo con errores se rechaza con un mensaje claro', function () use ($base) {
        $respuesta = http($base . '/api/instalar.php?accion=vista_previa', ['modelo' => ['tablas' => [[
            'nombre' => 'prueba', 'clave_primaria' => ['id'], 'columnas' => [['nombre' => 'id', 'tipo' => 'INT']],
            'foraneas' => [['columna' => 'id', 'tabla' => 'no_existe', 'referencia' => 'id']],
        ]]]]);
        return $respuesta['codigo'] === 400 && str_contains($respuesta['json']['error'] ?? '', 'no_existe') ?: $respuesta['texto'];
    });
    prueba('INI-04', 'Instalar subiendo schema.sql crea el esquema completo', function () use ($base, $schema, $db, &$foto) {
        copy(__DIR__ . '/../data/schema.sql', $schema);
        $respuesta = http($base . '/api/instalar.php?accion=instalar_sql', null,
            ['archivo' => new CURLFile($schema, 'text/plain', 'schema.sql')]);
        if ($respuesta['codigo'] !== 200) {
            return $respuesta['texto'];
        }
        $foto = fotoBase($db);
        return count($foto['estructura']) >= 18 && count($foto['datos']['roles']) >= 4 ?: 'tablas ' . count($foto['estructura']);
    });
    prueba('INI-05', 'Instalar con el asistente deja el mismo esquema y datos que schema.sql (aceptación)', function () use ($base, $db, &$foto) {
        vaciarBase($db);
        $modelo = http($base . '/api/instalar.php?accion=modelo')['json'];
        $respuesta = http($base . '/api/instalar.php?accion=instalar', [
            'modelo' => $modelo, 'semillas' => ['catalogos', 'roles', 'documentos', 'reuniones'],
            'administrador' => ['nombre' => 'Ana', 'apellidos' => 'Instaladora', 'email' => 'admin@instalador.test',
                'telefono' => '600000000', 'contrasena' => 'instalar-2026'],
        ]);
        if ($respuesta['codigo'] !== 200) {
            return $respuesta['texto'];
        }
        $asistente = fotoBase($db);
        if ($asistente['estructura'] !== $foto['estructura']) {
            foreach ($foto['estructura'] as $nombre => $tabla) {
                if ($tabla !== ($asistente['estructura'][$nombre] ?? null)) {
                    return "la tabla «{$nombre}» es distinta";
                }
            }
            return 'distinto número de tablas';
        }
        foreach ($foto['datos'] as $tabla => $filas) {
            if ($filas !== $asistente['datos'][$tabla]) {
                return "los datos iniciales de «{$tabla}» son distintos";
            }
        }
        return true;
    });
    prueba('INI-06', 'El primer administrador entra con su cargo y sus permisos', function () use ($base) {
        $cookies = tempnam(sys_get_temp_dir(), 'cookies-');
        $login = http($base . '/api/login.php', ['email' => 'admin@instalador.test', 'contrasena' => 'instalar-2026'], null, $cookies);
        $usuario = http($base . '/api/superapi.php?ruta=usuario_actual', null, null, $cookies)['json']['usuario'] ?? [];
        unlink($cookies);
        return $login['codigo'] === 200 && in_array('roles.gestionar', $usuario['permisos'] ?? [], true)
            && ($usuario['roles'][0]['codigo'] ?? '') === 'administrador' ?: $login['texto'];
    });
    prueba('INI-07', 'Con la aplicación en uso, el instalador responde 403 sin sesión', function () use ($base) {
        $estado = http($base . '/api/instalar.php?accion=estado')['json'] ?? [];
        $instalar = http($base . '/api/instalar.php?accion=instalar', ['modelo' => ['tablas' => []]])['codigo'];
        // E-30: a quien no puede instalar no se le dice qué le falta al servidor.
        return ($estado['en_uso'] ?? false) && !($estado['puede_instalar'] ?? true) && $instalar === 403
            && array_key_exists('dependencias', $estado) && $estado['dependencias'] === null
            ?: json_encode($estado) . " instalar {$instalar}";
    });
    // E-29: una base con el esquema anterior (el cargo «tesoreria», sin comisiones) y la
    // migración 2026-12-comisiones.sql dejan lo mismo que una instalación nueva.
    prueba('INI-09', 'Migrar a las comisiones desde el esquema anterior deja la misma estructura y datos que instalar de cero (E-29)', function () use ($base, $schema, $db) {
        vaciarBase($db);
        $respuesta = http($base . '/api/instalar.php?accion=instalar_sql', null,
            ['archivo' => new CURLFile($schema, 'text/plain', 'schema.sql')]);
        if ($respuesta['codigo'] !== 200) {
            return $respuesta['texto'];
        }
        $nueva = fotoBase($db);
        // Vuelta al esquema anterior a E-29, también sin los permisos de E-62 ni las tablas de E-63.
        $db->exec('DROP TABLE reuniones_encuestas_votos, reuniones_encuestas_votantes, reuniones_encuestas_opciones, reuniones_encuestas, reuniones_adjuntos, reuniones_actas, reuniones_tareas_revisiones, reuniones_tareas_para, reuniones_tareas, reuniones_respuestas_inicio, reuniones_respuestas, reuniones_asistencia, reuniones_pasos, reuniones_puntos, reuniones_apartados_quitados, reuniones_apartados, reuniones');
        $db->exec("DELETE FROM roles_permisos WHERE codigo_permiso LIKE 'reuniones.%'");
        $db->exec("DELETE FROM permisos WHERE codigo LIKE 'reuniones.%'");
        $clave = $db->query("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
                               AND COLUMN_NAME = 'comision' AND REFERENCED_TABLE_NAME IS NOT NULL")->fetchColumn();
        $db->exec('ALTER TABLE roles DROP FOREIGN KEY `' . $clave . '`');
        $db->exec("DELETE FROM roles WHERE comision IS NOT NULL");
        $db->exec('ALTER TABLE roles DROP COLUMN comision');
        $db->exec('DROP TABLE comisiones_permisos');
        $db->exec('DROP TABLE comisiones');
        $db->exec("INSERT INTO roles (codigo, nombre, basico, activo, orden) VALUES ('tesoreria', 'Tesorería', FALSE, TRUE, 40)");
        $db->exec("INSERT INTO roles_permisos (codigo_rol, codigo_permiso) VALUES ('tesoreria', 'facturas.ver_todas'),
                   ('tesoreria', 'facturas.cambiar_estado'), ('tesoreria', 'facturas.gestionar_todas')");
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-comisiones.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-permisos-reuniones.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-respuestas.sql');
        // E-65: dos veces, porque se puede repetir.
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-en-curso.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-en-curso.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-tareas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-tareas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-actas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-actas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-permiso-borrar-reuniones.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-permiso-borrar-reuniones.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-apartados-quitados.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-apartados-quitados.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-vencidas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-vencidas.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-actas-contenido.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-actas-contenido.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-encuestas-adjuntos.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-reuniones-encuestas-adjuntos.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tareas-rastro.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tareas-rastro.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tareas-como-puntos.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tareas-como-puntos.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tema-usuarios.sql');
        ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tema-usuarios.sql');
        $migrada = fotoBase($db);
        foreach ($nueva['estructura'] as $nombre => $tabla) {
            if ($tabla !== ($migrada['estructura'][$nombre] ?? null)) {
                return "la tabla «{$nombre}» es distinta";
            }
        }
        if (count($nueva['estructura']) !== count($migrada['estructura'])) {
            return 'distinto número de tablas';
        }
        foreach ($nueva['datos'] as $tabla => $filas) {
            if ($filas !== $migrada['datos'][$tabla]) {
                return "los datos de «{$tabla}» son distintos";
            }
        }
        return true;
    });
} finally {
    vaciarBase($db);
    unlink($schema);
    unlink($peligroso);
}

$superadas = count(array_filter($resultados));
echo "\n{$superadas} de " . count($resultados) . " pruebas superadas.\n";
exit($superadas === count($resultados) ? 0 : 1);
