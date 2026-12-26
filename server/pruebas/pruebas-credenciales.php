<?php

// Pruebas de las credenciales del servidor (E-10): de dónde se lee la contraseña de MySQL.
// Desde E-30, también que la lista de dependencias (Dependencias.php) cubre lo que usa el código.
//
// Uso: php server/pruebas/pruebas-credenciales.php
//
// No necesita base de datos ni toca el proyecto: copia los ficheros que intervienen en una
// carpeta temporal y ejecuta cada caso en un proceso aparte, sin las variables INGERIAR_*
// de esta terminal. Así nunca lee ni escribe un server/data/credenciales.php de verdad.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

$raiz = realpath(__DIR__ . '/../..');
$copia = sys_get_temp_dir() . '/ingeriar-credenciales-' . bin2hex(random_bytes(4));
// E-55: idioma.php carga la configuración del grupo (configuracion.php y los valores de fábrica).
foreach (['server/data/variables.php', 'server/data/database.php', 'server/idioma/idioma.php',
        'server/data/configuracion.php', 'server/data/config.php',
        'server/data/credenciales.ejemplo.php', 'public/idiomas/es.json'] as $fichero) {
    if (!is_dir(dirname("{$copia}/{$fichero}"))) {
        mkdir(dirname("{$copia}/{$fichero}"), 0700, true);
    }
    copy("{$raiz}/{$fichero}", "{$copia}/{$fichero}");
}
$ficheroLocal = "{$copia}/server/data/credenciales.php";

// Ejecuta un trozo de PHP con database.php cargado y solo las variables de $entorno.
function ejecutarCaso(string $codigo, array $entorno = []): string
{
    global $copia;
    $entornoLimpio = array_filter(getenv(), fn($nombre) => !str_starts_with($nombre, 'INGERIAR_'), ARRAY_FILTER_USE_KEY);
    $script = "require '{$copia}/server/data/database.php';\n"
        . "try { {$codigo} } catch (RuntimeException \$error) { echo 'ERROR: ', \$error->getMessage(); }";
    $proceso = proc_open([PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias,
        null, $entorno + $entornoLimpio);
    $salida = stream_get_contents($tuberias[1]) . stream_get_contents($tuberias[2]);
    fclose($tuberias[1]);
    fclose($tuberias[2]);
    proc_close($proceso);
    return trim($salida);
}

function escribirFicheroLocal(array $valores): void
{
    global $ficheroLocal;
    file_put_contents($ficheroLocal, "<?php\nreturn " . var_export($valores, true) . ";\n");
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

$sinContrasena = 'ERROR: ' . json_decode(file_get_contents("{$raiz}/public/idiomas/es.json"), true)
    ['errores']['base_datos']['sin_contrasena'];

try {
    prueba('CRE-01', 'Sin variable ni credenciales.php no se conecta y explica dónde configurar la contraseña', function () use ($sinContrasena) {
        $salida = ejecutarCaso('obtenerConexion(); echo "conectada";');
        return $salida === $sinContrasena ?: "salida: {$salida}";
    });

    prueba('CRE-02', 'La contraseña se toma de la variable de entorno', function () {
        $salida = ejecutarCaso('echo contrasenaBaseDatos();', ['INGERIAR_DB_PASSWORD' => 'desde-entorno']);
        return $salida === 'desde-entorno' ?: "salida: {$salida}";
    });

    prueba('CRE-03', 'Sin variable, los datos se toman de credenciales.php', function () {
        escribirFicheroLocal(['INGERIAR_DB_PASSWORD' => 'desde-fichero', 'INGERIAR_DB_NAME' => 'base_local']);
        $salida = ejecutarCaso('echo contrasenaBaseDatos(), " ", variableEntorno("INGERIAR_DB_NAME", "ingeriar");');
        return $salida === 'desde-fichero base_local' ?: "salida: {$salida}";
    });

    prueba('CRE-04', 'La variable de entorno manda sobre credenciales.php y lo que falta usa el valor por defecto', function () {
        escribirFicheroLocal(['INGERIAR_DB_PASSWORD' => 'desde-fichero']);
        $salida = ejecutarCaso('echo contrasenaBaseDatos(), " ", variableEntorno("INGERIAR_DB_NAME", "ingeriar");',
            ['INGERIAR_DB_PASSWORD' => 'desde-entorno']);
        return $salida === 'desde-entorno ingeriar' ?: "salida: {$salida}";
    });

    prueba('CRE-05', 'La plantilla credenciales.ejemplo.php se puede copiar tal cual y trae todas las claves de la base', function () {
        global $copia, $ficheroLocal;
        copy("{$copia}/server/data/credenciales.ejemplo.php", $ficheroLocal);
        $valores = require $ficheroLocal;
        $faltan = array_diff(['INGERIAR_DB_HOST', 'INGERIAR_DB_PORT', 'INGERIAR_DB_NAME', 'INGERIAR_DB_USER',
            'INGERIAR_DB_PASSWORD'], array_keys($valores));
        return $faltan === [] ?: 'faltan: ' . implode(', ', $faltan);
    });

    prueba('CRE-06', 'Ninguna contraseña de MySQL escrita en el código del servidor', function () use ($raiz) {
        $encontrados = [];
        $ficheros = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/server", FilesystemIterator::SKIP_DOTS));
        foreach ($ficheros as $fichero) {
            $ruta = $fichero->getPathname();
            if ($fichero->getExtension() !== 'php' || str_ends_with($ruta, '/credenciales.php')
                    || str_ends_with($ruta, '/credenciales.ejemplo.php')) {
                continue;
            }
            // Una lectura de INGERIAR_DB_PASSWORD con un valor por defecto escrito al lado.
            if (preg_match("/INGERIAR_DB_PASSWORD['\"]\s*,\s*['\"][^'\"]+['\"]/", file_get_contents($ruta))) {
                $encontrados[] = substr($ruta, strlen($raiz) + 1);
            }
        }
        return $encontrados === [] ?: 'en: ' . implode(', ', $encontrados);
    });

    // E-30: la lista de dependencias coincide con lo que el código usa.
    prueba('DEP-01', 'Cada extensión de PHP que usa el código está en Dependencias::EXTENSIONES', function () use ($raiz) {
        require_once "{$raiz}/server/instalacion/Dependencias.php";
        // Funciones o clases que delatan cada extensión, buscadas en server/ (sin las pruebas).
        $pistas = ['pdo_mysql' => 'new PDO(', 'fileinfo' => 'finfo', 'zip' => 'ZipArchive', 'phar' => 'PharData',
            'openssl' => 'openssl_', 'iconv' => 'iconv(', 'ctype' => 'ctype_', 'session' => 'session_start',
            'json' => 'json_encode', 'curl' => 'curl_init(', 'mbstring' => 'mb_', 'gd' => 'imagecreate',
            'intl' => 'Normalizer::', 'sodium' => 'sodium_'];
        $codigo = '';
        $ficheros = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/server", FilesystemIterator::SKIP_DOTS));
        foreach ($ficheros as $fichero) {
            if ($fichero->getExtension() === 'php' && !str_contains($fichero->getPathname(), '/server/pruebas/')) {
                $codigo .= file_get_contents($fichero->getPathname());
            }
        }
        $faltan = array_keys(array_filter($pistas, fn($pista, $extension) => str_contains($codigo, $pista)
            && !isset(Dependencias::EXTENSIONES[$extension]), ARRAY_FILTER_USE_BOTH));
        return $faltan === [] ?: 'usadas y no listadas: ' . implode(', ', $faltan);
    });

    prueba('DEP-02', 'Cada programa externo que lanza el código está en Dependencias::PROGRAMAS', function () use ($raiz) {
        $lanzados = [];
        foreach (['server/api/archivo.php', 'server/copias/copia.php', 'server/copias/restaurar.php'] as $ruta) {
            // proc_open() y ejecutar() reciben la orden como array: el primer elemento es el programa.
            preg_match_all("/\\[\\s*'([a-z0-9_-]+)',/", file_get_contents("{$raiz}/{$ruta}"), $coincidencias);
            $lanzados = [...$lanzados, ...array_intersect($coincidencias[1], ['pdftoppm', 'mysqldump', 'mysql', 'zip', 'gzip', 'tar', 'convert'])];
        }
        $faltan = array_diff(array_unique($lanzados), array_keys(Dependencias::PROGRAMAS));
        return $lanzados !== [] && $faltan === [] ?: 'lanzados: ' . implode(', ', $lanzados) . '; sin listar: ' . implode(', ', $faltan);
    });

    // E-29: mbstring es opcional (solo la usa la librería de los avisos push), pero superapi.php
    // usaba mb_strlen() y sin ella guardar un cargo o una comisión daba un 500. DEP-01 no lo veía
    // porque mbstring sí está en la lista. Se miran los tokens de PHP y no el texto, para que un
    // comentario que nombre mb_strlen() no cuente.
    prueba('DEP-03', 'El código propio no llama a funciones mb_, y nombreValido() cuenta caracteres sin mbstring y rechaza lo que no es UTF-8', function () use ($raiz) {
        $usos = [];
        foreach (['server', 'public'] as $carpeta) {
            $ficheros = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$raiz}/{$carpeta}", FilesystemIterator::SKIP_DOTS));
            foreach ($ficheros as $fichero) {
                $ruta = $fichero->getPathname();
                if ($fichero->getExtension() !== 'php' || str_contains($ruta, '/server/pruebas/')) {
                    continue;
                }
                $tokens = array_values(array_filter(token_get_all(file_get_contents($ruta)),
                    fn($token) => !is_array($token) || !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
                foreach ($tokens as $indice => $token) {
                    if (is_array($token) && $token[0] === T_STRING && str_starts_with(strtolower($token[1]), 'mb_')
                        && ($tokens[$indice + 1] ?? null) === '(') {
                        $usos[] = substr($ruta, strlen($raiz) + 1) . ':' . $token[2] . ' ' . $token[1];
                    }
                }
            }
        }
        // Un PHP sin las extensiones del php.ini y solo con iconv (obligatoria): como un servidor sin php-mbstring.
        $orden = [PHP_BINARY, '-n', '-d', 'extension=iconv', '-r', 'require $argv[1]; echo json_encode([function_exists("mb_strlen"),
            nombreValido(str_repeat("ñ", 100)), nombreValido(str_repeat("ñ", 101)), nombreValido(""), nombreValido("\xC3\x28"),
            nombreValido("Tesorería", 9), nombreValido("Tesorería", 8)]);', "{$raiz}/server/api/comun.php"];
        $proceso = proc_open($orden, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
        $salida = stream_get_contents($tuberias[1]) . stream_get_contents($tuberias[2]);
        proc_close($proceso);
        return $usos === [] && trim($salida) === '[false,true,false,false,false,true,false]'
            ?: json_encode(['usos' => $usos, 'nombreValido' => trim($salida)], JSON_UNESCAPED_UNICODE);
    });
} finally {
    $ficheros = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($copia, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($ficheros as $fichero) {
        $fichero->isDir() ? rmdir($fichero->getPathname()) : unlink($fichero->getPathname());
    }
    rmdir($copia);
}

$superadas = count(array_filter($resultados));
echo "\n{$superadas} de " . count($resultados) . " superadas\n";
exit($superadas === count($resultados) ? 0 : 1);
