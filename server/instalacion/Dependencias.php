<?php

// Dependencias del servidor (E-30): lo que el código usa de verdad, comprobado desde PHP.
// Lo usan el instalador (acción estado, para avisar de lo que falta) y
// server/herramientas/comprobar-servidor.php (lista de comprobación del primer arranque).
// La explicación de cada una y cómo instalarla está en docs/DEPENDENCIAS.md: si un encargo
// añade una dependencia, va en las dos partes.
class Dependencias
{
    // El código usa el tipo de retorno «never» (PHP 8.1). Probado con PHP 8.5.
    public const PHP_MINIMA = '8.1.0';

    // Extensión => [paquete de Ubuntu, obligatoria]. Las que vienen en php-common (fileinfo,
    // openssl, iconv, ctype, phar, zlib…) se comprueban igual: se pueden desactivar en php.ini.
    public const EXTENSIONES = [
        'pdo_mysql' => ['php-mysql', true],    // toda la base de datos
        'session' => ['php-common', true],     // inicio de sesión
        'json' => ['php-common', true],        // API, configuración e inventario
        'fileinfo' => ['php-common', true],    // tipo real de los archivos subidos
        'iconv' => ['php-common', true],       // nombres de carpeta y circulares en PDF
        'ctype' => ['php-common', true],       // lectura de los PDF de las circulares
        'openssl' => ['php-common', true],     // cifrado de las copias de seguridad
        'phar' => ['php-common', true],        // zip de las copias de seguridad
        'zlib' => ['php-common', true],        // compresión de las copias
        'zip' => ['php-zip', false],           // ZIP de circulares por sección (E-22)
        // E-53: avisos push (minishlink/web-push, con Composer). Sin ellas, todo lo demás funciona.
        'mbstring' => ['php-mbstring', false],
        'curl' => ['php-curl', false],
        'gmp' => ['php-gmp', false],           // opcional: acelera el cifrado de los avisos push
    ];

    // Programa externo => paquete de Ubuntu. Sin ellos la aplicación funciona,
    // pero esa función da un error claro.
    public const PROGRAMAS = [
        'pdftoppm' => 'poppler-utils',         // vista previa de los PDF entregados
        'mysqldump' => 'mysql-client',         // copias de seguridad (copia.php)
        'mysql' => 'mysql-client',             // restaurar una copia (restaurar.php)
    ];

    // Carpetas en las que escribe la aplicación (como el usuario de Apache). E-55: la
    // configuración del grupo se guarda en storage/configuracion/config.json; server/data/config.php
    // son los valores de fábrica y la aplicación ya no lo modifica.
    public const ESCRITURA = [
        'storage/galeria', 'storage/facturas', 'storage/configuracion', 'storage/inventario',
        'storage/documentos', 'storage/documentos/biblioteca', 'storage/reuniones',
    ];

    // Lo que falta: ['php' => versión si es antigua o null, 'php_minima', 'extensiones' =>
    // [[codigo, paquete, obligatoria]], 'programas' => [[codigo, paquete]], 'escritura' => [ruta]].
    public static function faltan(): array
    {
        $extensiones = [];
        foreach (self::EXTENSIONES as $codigo => [$paquete, $obligatoria]) {
            if (!extension_loaded($codigo)) {
                $extensiones[] = ['codigo' => $codigo, 'paquete' => $paquete, 'obligatoria' => $obligatoria];
            }
        }
        $programas = [];
        foreach (self::PROGRAMAS as $codigo => $paquete) {
            if (self::rutaPrograma($codigo) === null) {
                $programas[] = ['codigo' => $codigo, 'paquete' => $paquete];
            }
        }
        $raiz = dirname(__DIR__, 2);
        $escritura = array_values(array_filter(
            self::ESCRITURA,
            fn(string $ruta): bool => !is_writable($raiz . '/' . $ruta)
        ));
        return [
            'php' => version_compare(PHP_VERSION, self::PHP_MINIMA, '<') ? PHP_VERSION : null,
            'php_minima' => self::PHP_MINIMA,
            'extensiones' => $extensiones,
            'programas' => $programas,
            'escritura' => $escritura,
        ];
    }

    // ¿Falta algo sin lo que la aplicación no funciona (PHP antiguo o una extensión obligatoria)?
    public static function faltaAlgoObligatorio(?array $faltan = null): bool
    {
        $faltan ??= self::faltan();
        return $faltan['php'] !== null
            || array_filter($faltan['extensiones'], fn(array $extension): bool => $extension['obligatoria']) !== [];
    }

    // Busca el programa en el PATH, como hace proc_open() al lanzarlo. Devuelve su ruta o null.
    public static function rutaPrograma(string $nombre): ?string
    {
        $path = getenv('PATH') ?: '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin';
        foreach (explode(PATH_SEPARATOR, $path) as $carpeta) {
            $ruta = rtrim($carpeta, '/') . '/' . $nombre;
            if ($carpeta !== '' && is_file($ruta) && is_executable($ruta)) {
                return $ruta;
            }
        }
        return null;
    }
}
