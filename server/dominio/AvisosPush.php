<?php

require_once __DIR__ . '/Avisos.php';
require_once __DIR__ . '/../data/variables.php';
require_once __DIR__ . '/../auth/permisos.php';

// Avisos push (E-53): los avisos de Avisos.php llegan al móvil aunque la aplicación esté cerrada.
//
// - El navegador se suscribe (PushManager.subscribe() con la clave pública VAPID) y manda aquí su
//   suscripción: la dirección de su servicio de push (Google, Mozilla, Apple…) y las claves con
//   las que hay que cifrar cada aviso para él. Se guarda en suscripciones_push.
// - server/push/enviar-avisos.php (cron) calcula los avisos de cada usuario suscrito y envía los
//   que no se le han enviado aún (avisos_enviados). El cifrado (RFC 8291) y la firma VAPID
//   (RFC 8292) los hace la librería minishlink/web-push, instalada con Composer (vendor/).
// - Sin la librería, sin sus extensiones o sin claves VAPID, disponible() es false: la aplicación
//   sigue con los avisos locales de E-19.
//
// El servidor solo envía a servicios de push conocidos (SERVICIOS): la dirección la manda el
// navegador y, si se aceptara cualquiera, se podría usar el servidor para hacer peticiones a
// otras máquinas.
class AvisosPush
{
    // Servicios de push de los navegadores: nombre exacto o terminación del nombre (con punto).
    public const SERVICIOS = [
        'fcm.googleapis.com',               // Chrome, Edge y Samsung Internet en Android
        'updates.push.services.mozilla.com', // Firefox
        '.push.apple.com',                  // Safari (macOS y iOS 16.4+, instalada)
        '.notify.windows.com',              // Edge en Windows
    ];

    // Días que se recuerda un aviso enviado.
    private const DIAS_ENVIADOS = 90;

    public static function rutaLibreria(): string
    {
        return dirname(__DIR__, 2) . '/vendor/autoload.php';
    }

    // ['publica', 'privada', 'contacto'] o null si faltan.
    public static function claves(): ?array
    {
        $claves = [
            'publica' => variableEntorno('INGERIAR_VAPID_PUBLICA'),
            'privada' => variableEntorno('INGERIAR_VAPID_PRIVADA'),
            'contacto' => variableEntorno('INGERIAR_VAPID_CONTACTO'),
        ];
        return in_array('', $claves, true) ? null : $claves;
    }

    // Motivo por el que no se pueden enviar avisos push (clave de texto) o null si se puede.
    public static function motivoNoDisponible(): ?string
    {
        if (!is_file(self::rutaLibreria())) {
            return 'errores.push.sin_libreria';
        }
        if (!extension_loaded('mbstring') || !extension_loaded('curl')) {
            return 'errores.push.sin_extensiones';
        }
        return self::claves() === null ? 'errores.push.sin_claves' : null;
    }

    public static function disponible(): bool
    {
        return self::motivoNoDisponible() === null;
    }

    public static function endpointValido(string $endpoint): bool
    {
        $partes = parse_url($endpoint);
        if (($partes['scheme'] ?? '') !== 'https' || empty($partes['host']) || isset($partes['user'])
            || isset($partes['port']) || strlen($endpoint) > 1000) {
            return false;
        }
        $servidor = strtolower($partes['host']);
        foreach (self::SERVICIOS as $servicio) {
            if (str_starts_with($servicio, '.') ? str_ends_with($servidor, $servicio) : $servidor === $servicio) {
                return true;
            }
        }
        return false;
    }

    // Guarda la suscripción de este dispositivo para el usuario (si el dispositivo estaba
    // suscrito con otra cuenta, pasa a esta). Los avisos que ya tiene se dan por enviados: al
    // activarlos no llega de golpe todo lo pendiente (igual que las notificaciones locales).
    // Devuelve la clave de texto del error o null.
    public static function suscribir(PDO $db, array $usuario, array $datos): ?string
    {
        $endpoint = (string) ($datos['endpoint'] ?? '');
        $p256dh = (string) ($datos['keys']['p256dh'] ?? '');
        $auth = (string) ($datos['keys']['auth'] ?? '');
        $base64url = '/^[A-Za-z0-9_-]+={0,2}$/';
        if (!self::endpointValido($endpoint) || !preg_match($base64url, $p256dh) || !preg_match($base64url, $auth)
            || strlen($p256dh) > 255 || strlen($auth) > 255) {
            return 'errores.push.suscripcion_no_valida';
        }
        $db->prepare(
            'INSERT INTO suscripciones_push (id_usuario, endpoint, huella, p256dh, auth) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id_usuario = ?, p256dh = ?, auth = ?, creada_en = NOW()'
        )->execute([(int) $usuario['id'], $endpoint, hash('sha256', $endpoint), $p256dh, $auth,
            (int) $usuario['id'], $p256dh, $auth]);
        $avisos = (new Avisos($db, (int) $usuario['id'], $usuario['permisos'] ?? []))->calcular();
        self::marcarEnviados($db, (int) $usuario['id'], array_column($avisos, 'id'));
        return null;
    }

    // Quita la suscripción de este dispositivo (solo si es de este usuario).
    public static function anular(PDO $db, int $usuarioId, string $endpoint): void
    {
        $db->prepare('DELETE FROM suscripciones_push WHERE huella = ? AND id_usuario = ?')
            ->execute([hash('sha256', $endpoint), $usuarioId]);
    }

    // Envía a cada usuario suscrito sus avisos nuevos. $enviar(suscripción, carga JSON) devuelve
    // 'ok', 'caducada' (el servicio de push ya no la conoce: se borra) o 'error' (se reintenta
    // en la siguiente ejecución). Devuelve un resumen con lo que ha hecho.
    public static function enviarPendientes(PDO $db, callable $enviar): array
    {
        $resumen = ['usuarios' => 0, 'avisos' => 0, 'envios' => 0, 'caducadas' => 0, 'errores' => 0];
        $db->prepare('DELETE FROM avisos_enviados WHERE enviado_en < DATE_SUB(NOW(), INTERVAL ? DAY)')
            ->execute([self::DIAS_ENVIADOS]);
        $suscripciones = [];
        foreach ($db->query('SELECT id, id_usuario, endpoint, p256dh, auth FROM suscripciones_push ORDER BY id') as $fila) {
            $suscripciones[(int) $fila['id_usuario']][] = $fila;
        }
        $enviadosDe = $db->prepare('SELECT id_aviso FROM avisos_enviados WHERE id_usuario = ?');
        $borrar = $db->prepare('DELETE FROM suscripciones_push WHERE id = ?');
        foreach ($suscripciones as $usuarioId => $dispositivos) {
            $usuario = cargarPermisosUsuario($db, $usuarioId);
            if ($usuario === null) {
                continue;
            }
            $resumen['usuarios']++;
            // E-36: los textos del aviso, en el idioma de ese usuario (o el del grupo).
            establecerIdioma($usuario['idioma'] ?? null);
            $enviadosDe->execute([$usuarioId]);
            $enviados = array_flip($enviadosDe->fetchAll(PDO::FETCH_COLUMN));
            $nuevos = array_filter((new Avisos($db, $usuarioId, $usuario['permisos'] ?? []))->calcular(),
                fn(array $aviso) => !isset($enviados[$aviso['id']]));
            $hechos = [];
            foreach ($nuevos as $aviso) {
                $resumen['avisos']++;
                $carga = json_encode(self::carga($aviso), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $llegado = false;
                foreach ($dispositivos as $clave => $dispositivo) {
                    $resultado = $enviar($dispositivo, $carga);
                    if ($resultado === 'ok') {
                        $resumen['envios']++;
                        $llegado = true;
                    } elseif ($resultado === 'caducada') {
                        $resumen['caducadas']++;
                        $borrar->execute([$dispositivo['id']]);
                        unset($dispositivos[$clave]);
                    } else {
                        $resumen['errores']++;
                    }
                }
                // Si no ha llegado a ningún dispositivo por un error, se vuelve a intentar.
                if ($llegado || !$dispositivos) {
                    $hechos[] = $aviso['id'];
                }
            }
            self::marcarEnviados($db, $usuarioId, $hechos);
        }
        establecerIdioma(null);
        return $resumen;
    }

    // Lo que recibe el service worker (public/sw.js, evento push).
    public static function carga(array $aviso): array
    {
        return ['id' => $aviso['id'], 'titulo' => $aviso['titulo'], 'texto' => $aviso['texto'], 'url' => 'index.html'];
    }

    // Envío real con la librería: la función que necesita enviarPendientes().
    public static function enviador(): callable
    {
        require_once self::rutaLibreria();
        $claves = self::claves();
        $webPush = new \Minishlink\WebPush\WebPush([
            'VAPID' => [
                'subject' => $claves['contacto'],
                'publicKey' => $claves['publica'],
                'privateKey' => $claves['privada'],
            ],
        ], ['TTL' => 86400]);
        return function (array $dispositivo, string $carga) use ($webPush): string {
            $informe = $webPush->sendOneNotification(\Minishlink\WebPush\Subscription::create([
                'endpoint' => $dispositivo['endpoint'],
                'keys' => ['p256dh' => $dispositivo['p256dh'], 'auth' => $dispositivo['auth']],
                // Cifrado del estándar (RFC 8291); la librería usaría por defecto el borrador antiguo.
                'contentEncoding' => 'aes128gcm',
            ]), $carga);
            if ($informe->isSuccess()) {
                return 'ok';
            }
            if ($informe->isSubscriptionExpired()) {
                return 'caducada';
            }
            error_log('Ingeriar: aviso push no enviado: ' . $informe->getReason());
            return 'error';
        };
    }

    private static function marcarEnviados(PDO $db, int $usuarioId, array $ids): void
    {
        $insertar = $db->prepare('INSERT IGNORE INTO avisos_enviados (id_usuario, id_aviso) VALUES (?, ?)');
        foreach ($ids as $id) {
            $insertar->execute([$usuarioId, $id]);
        }
    }
}
