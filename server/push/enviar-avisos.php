<?php

// Envío de los avisos push (E-53). Pensado para programarlo con cron como el usuario de Apache,
// por ejemplo cada 15 minutos (ver docs/DEPENDENCIAS.md):
//
//   */15 * * * *  php /ruta/ingeriar/server/push/enviar-avisos.php
//
// Calcula los avisos de cada usuario con algún dispositivo suscrito (Avisos.php) y le envía los
// que aún no le ha enviado. Con --probar=<email> envía solo un aviso de prueba a los
// dispositivos de ese usuario, para comprobar que llegan.
// Las claves VAPID y la base de datos se leen igual que en la aplicación (credenciales.php o
// variables de entorno).

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../dominio/AvisosPush.php';

$motivo = AvisosPush::motivoNoDisponible();
if ($motivo !== null) {
    fwrite(STDERR, texto($motivo) . "\n");
    exit(2);
}

// No dos envíos a la vez (si uno tarda más que el intervalo del cron).
$bloqueo = fopen(sys_get_temp_dir() . '/ingeriar-avisos-push.bloqueo', 'c');
if (!flock($bloqueo, LOCK_EX | LOCK_NB)) {
    echo "Ya hay otro envío en marcha.\n";
    exit(3);
}

$db = obtenerConexion();
$enviar = AvisosPush::enviador();

$probar = null;
foreach (array_slice($argv, 1) as $argumento) {
    if (str_starts_with($argumento, '--probar=')) {
        $probar = substr($argumento, strlen('--probar='));
    }
}

if ($probar !== null) {
    $stmt = $db->prepare(
        'SELECT s.id, s.endpoint, s.p256dh, s.auth, p.idioma FROM suscripciones_push s
         JOIN usuarios u ON u.id = s.id_usuario
         LEFT JOIN usuarios_preferencias p ON p.id_usuario = u.id
         WHERE u.email = ?'
    );
    $stmt->execute([$probar]);
    $dispositivos = $stmt->fetchAll();
    if (!$dispositivos) {
        echo "Ese usuario no tiene ningún dispositivo suscrito.\n";
        exit(1);
    }
    // E-36: en el idioma de ese usuario (o el del grupo).
    establecerIdioma($dispositivos[0]['idioma'] ?? null);
    $carga = json_encode(AvisosPush::carga([
        'id' => 'prueba:' . time(),
        'titulo' => texto('avisos.prueba.titulo'),
        'texto' => texto('avisos.prueba.texto'),
    ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    foreach ($dispositivos as $dispositivo) {
        echo 'Dispositivo ' . $dispositivo['id'] . ': ' . $enviar($dispositivo, $carga) . "\n";
    }
    exit(0);
}

$resumen = AvisosPush::enviarPendientes($db, $enviar);
echo date('Y-m-d H:i:s') . " usuarios {$resumen['usuarios']}, avisos nuevos {$resumen['avisos']}, "
    . "envíos {$resumen['envios']}, suscripciones caducadas {$resumen['caducadas']}, errores {$resumen['errores']}\n";
exit($resumen['errores'] ? 1 : 0);
