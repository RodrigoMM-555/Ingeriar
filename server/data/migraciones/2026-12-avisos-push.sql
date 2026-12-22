-- E-53: avisos push. Se puede ejecutar más de una vez.

-- Suscripción de cada dispositivo (navegador) de un usuario. La crea el navegador con
-- PushManager.subscribe() al activar las notificaciones en «Mis preferencias». endpoint es la
-- dirección del servicio de push (Google, Mozilla, Apple…); p256dh y auth, las claves con las que
-- se cifra cada aviso para ese dispositivo. huella (SHA-256 del endpoint) evita duplicados:
-- el endpoint es demasiado largo para un índice único.
CREATE TABLE IF NOT EXISTS suscripciones_push (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT UNSIGNED NOT NULL,
    endpoint VARCHAR(1000) NOT NULL,
    huella CHAR(64) NOT NULL,
    p256dh VARCHAR(255) NOT NULL,
    auth VARCHAR(255) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unica_huella_push (huella),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Avisos ya enviados por push a cada usuario (id estable de Avisos.php), para no repetirlos.
-- El envío borra los de más de 90 días.
CREATE TABLE IF NOT EXISTS avisos_enviados (
    id_usuario INT UNSIGNED NOT NULL,
    id_aviso VARCHAR(150) NOT NULL,
    enviado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_aviso),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
