<?php

// Plantilla de server/data/credenciales.php (E-10).
//
// Copia este fichero como credenciales.php en la misma carpeta y pon los valores de tu servidor.
// credenciales.php está en .gitignore: nunca se sube al repositorio, que es público.
// Si Apache (SetEnv) o la terminal definen la misma variable, manda la variable.
// Las claves que no hagan falta se pueden borrar: se usan los valores por defecto.

return [
    'INGERIAR_DB_HOST' => 'localhost',
    'INGERIAR_DB_PORT' => '3306',
    'INGERIAR_DB_NAME' => 'ingeriar',
    'INGERIAR_DB_USER' => 'ingeriar_app',
    'INGERIAR_DB_PASSWORD' => 'cambia-esta-contraseña',
    // Opcionales
    // 'INGERIAR_TOKEN_INSTALACION' => '',
    // 'INGERIAR_COPIAS_CLAVE' => '',
    // 'INGERIAR_COPIAS_DESTINO' => '/ruta/copias',
    // 'INGERIAR_COPIAS_RETENER' => '10',
    // E-53: claves VAPID de los avisos push. Se generan una vez con
    // php server/herramientas/generar-claves-vapid.php (cambiarlas anula las suscripciones).
    // 'INGERIAR_VAPID_PUBLICA' => '',
    // 'INGERIAR_VAPID_PRIVADA' => '',
    // 'INGERIAR_VAPID_CONTACTO' => 'mailto:correo-del-grupo@example.org',
    // E-72: reuniones en directo (server/directo/servidor.py, con las mismas variables).
    // 'INGERIAR_DIRECTO_CLAVE' => 'una-clave-larga-al-azar',
    // 'INGERIAR_DIRECTO_AVISOS' => '127.0.0.1:8766',
    // 'INGERIAR_DIRECTO_URL' => 'ws://localhost:8765',
];
