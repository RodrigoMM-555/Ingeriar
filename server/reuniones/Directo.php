<?php

// Reuniones en directo (E-72): lo que PHP habla con el servidor de WebSockets
// (server/directo/servidor.py). PHP decide y guarda; el otro solo reparte.
//
// Todo va firmado con INGERIAR_DIRECTO_CLAVE: «datos.firma», con los datos en JSON y base64 y la
// hora dentro. $uso distingue los tres tipos de mensaje: pase (para entrar), aviso (algo ha
// cambiado) y php (lo que pide el servidor en directo). Sin la clave no hay directo y las pantallas
// preguntan cada 3 segundos, como en E-65.

require_once __DIR__ . '/../data/variables.php';

class Directo
{
    private const CADUCIDAD = 60;

    private static function clave(): string
    {
        return variableEntorno('INGERIAR_DIRECTO_CLAVE');
    }

    public static function activo(): bool
    {
        return self::clave() !== '';
    }

    // Dirección del WebSocket, si no es la de siempre (/directo en el mismo dominio).
    public static function url(): ?string
    {
        return variableEntorno('INGERIAR_DIRECTO_URL') ?: null;
    }

    public static function firmar(string $uso, array $datos): string
    {
        $cuerpo = base64_encode(json_encode($datos + ['hora' => time()], JSON_THROW_ON_ERROR));
        return $cuerpo . '.' . hash_hmac('sha256', $uso . "\n" . $cuerpo, self::clave());
    }

    // El contenido, o null si no lo ha firmado quien tiene la clave o ha caducado.
    public static function abrir(string $uso, string $sobre): ?array
    {
        $partes = explode('.', $sobre);
        if (!self::activo() || count($partes) !== 2
            || !hash_equals(hash_hmac('sha256', $uso . "\n" . $partes[0], self::clave()), $partes[1])) {
            return null;
        }
        $datos = json_decode((string) base64_decode($partes[0], true), true);
        return is_array($datos) && abs(time() - (int) ($datos['hora'] ?? 0)) <= self::CADUCIDAD ? $datos : null;
    }

    // Un aviso que no llega no es un error: las pantallas también preguntan de vez en cuando.
    // $espera: segundos hasta que conteste, que es cuando ha terminado de tratarlo.
    public static function avisar(array $aviso, float $espera = 0.5): void
    {
        if (!self::activo()) {
            return;
        }
        $conexion = @stream_socket_client('tcp://' . variableEntorno('INGERIAR_DIRECTO_AVISOS', 'directo:8766'), $codigo, $error, 0.5);
        if ($conexion === false) {
            return;
        }
        stream_set_timeout($conexion, (int) $espera, (int) (fmod($espera, 1) * 1000000));
        @fwrite($conexion, self::firmar('aviso', $aviso) . "\n");
        @fgets($conexion, 16);
        fclose($conexion);
    }
}
