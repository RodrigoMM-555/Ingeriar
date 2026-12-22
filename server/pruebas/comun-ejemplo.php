<?php

// Funciones comunes de los scripts de datos de ejemplo (datos-ejemplo.php y, desde E-43,
// reiniciar-ejemplo.php): un cliente HTTP con su propia sesión, archivos temporales para
// subir, DNI ficticios y la sección de un educando en una fecha.
// Los archivos temporales van a la carpeta $carpetaTemporal que crea el script que lo incluye.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/database.php';

// ---------- Cliente HTTP con su propia sesión ----------

class Cliente
{
    private string $cookies;

    public function __construct(private string $base)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'ingeriar-sesion');
    }

    public function __destruct()
    {
        if (is_file($this->cookies)) {
            unlink($this->cookies);
        }
    }

    public function peticion(string $ruta, array|string|null $cuerpo = null, bool $json = false, bool $obligatoria = true): array
    {
        $curl = curl_init($this->base . $ruta);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
        ]);
        if ($cuerpo !== null) {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $json ? json_encode($cuerpo) : $cuerpo);
            if ($json) {
                curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            }
        }
        $texto = (string) curl_exec($curl);
        $codigo = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $datos = json_decode($texto, true);
        if ($obligatoria && ($codigo !== 200 || (is_array($datos) && isset($datos['error'])))) {
            throw new RuntimeException("{$ruta} → {$codigo}: " . substr($texto, 0, 300));
        }
        return is_array($datos) ? $datos : ['codigo' => $codigo, 'texto' => $texto];
    }

    public function get(string $ruta): array
    {
        return $this->peticion($ruta);
    }

    public function json(string $ruta, array $datos, bool $obligatoria = true): array
    {
        return $this->peticion($ruta, $datos, true, $obligatoria);
    }

    public function formulario(string $ruta, array $campos, bool $obligatoria = true): array
    {
        return $this->peticion($ruta, $campos, false, $obligatoria);
    }

    public function entrar(string $correo, string $contrasena): self
    {
        $login = $this->json('/api/login.php', ['email' => $correo, 'contrasena' => $contrasena]);
        // E-52: las cuentas que se crean por la API nacen con la contraseña provisional. Las de
        // ejemplo no tienen que cambiarla: se quita la marca en la base de datos (la misma de
        // database.php, como reiniciar-ejemplo.php). Se borra la fila en lugar de marcarla como
        // definitiva para no cerrar la sesión que se acaba de abrir.
        if ($login['contrasena_provisional'] ?? false) {
            obtenerConexion()->prepare(
                'DELETE c FROM usuarios_contrasena c JOIN usuarios u ON u.id = c.id_usuario WHERE u.email = ?'
            )->execute([$correo]);
        }
        // E-37: si hay una política publicada, la cuenta de ejemplo la acepta al entrar.
        $privacidad = $this->get('/api/privacidad.php?accion=ver');
        if ($privacidad['pendiente'] ?? false) {
            $this->json('/api/privacidad.php?accion=aceptar', ['version' => $privacidad['politica']['version']]);
        }
        return $this;
    }
}

function archivo(string $nombre, string $contenido, string $tipo): CURLFile
{
    global $carpetaTemporal;
    $ruta = $carpetaTemporal . '/' . bin2hex(random_bytes(6)) . '-' . $nombre;
    file_put_contents($ruta, $contenido);
    return new CURLFile($ruta, $tipo, $nombre);
}

function sinAcentos(string $texto): string
{
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
    return trim((string) preg_replace('/[^a-z0-9]+/', '.', strtolower($texto)), '.');
}

// DNI ficticio con su letra de control correcta.
function dni(int $numero): string
{
    return sprintf('%08d', $numero) . 'TRWAGMYFPDXBNJZSQVHLCKE'[$numero % 23];
}

function fechaHora(DateTimeImmutable $dia, string $hora): string
{
    return $dia->format('Y-m-d') . ' ' . $hora . ':00';
}

// Sección de un educando en una fecha: edad al empezar esa ronda (1 de septiembre).
function seccionEn(string $nacimiento, DateTimeImmutable $fecha, array $secciones): ?string
{
    $inicio = (int) $fecha->format('n') >= 9 ? (int) $fecha->format('Y') : (int) $fecha->format('Y') - 1;
    $edad = (new DateTimeImmutable($nacimiento))->diff(new DateTimeImmutable($inicio . '-09-01'))->y;
    foreach ($secciones as $seccion) {
        if ($edad >= (int) $seccion['edad_minima'] && $edad <= (int) $seccion['edad_maxima']) {
            return $seccion['codigo'];
        }
    }
    return null;
}
