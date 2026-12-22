<?php

// Genera las claves VAPID de los avisos push (E-53): una vez por instalación. Escribe las líneas
// que hay que copiar en server/data/credenciales.php. Cambiarlas después anula todas las
// suscripciones (cada usuario tendría que volver a activar las notificaciones).
//
//   php server/herramientas/generar-claves-vapid.php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

$libreria = __DIR__ . '/../../vendor/autoload.php';
if (!is_file($libreria)) {
    fwrite(STDERR, "Falta la librería: ejecuta «composer install» en la raíz del proyecto.\n");
    exit(2);
}
require_once $libreria;

$claves = \Minishlink\WebPush\VAPID::createVapidKeys();
echo "Copia estas líneas en server/data/credenciales.php (y pon el correo del grupo):\n\n";
echo "    'INGERIAR_VAPID_PUBLICA' => '{$claves['publicKey']}',\n";
echo "    'INGERIAR_VAPID_PRIVADA' => '{$claves['privateKey']}',\n";
echo "    'INGERIAR_VAPID_CONTACTO' => 'mailto:correo-del-grupo@example.org',\n";
