-- E-41 (parte 2): álbum de fotos con contraseña desde la pantalla de acceso. Se puede
-- ejecutar más de una vez. El álbum empieza cerrado y sin contraseña: la pone el administrador
-- en Configuración.

-- E-41 (parte 2): álbum de fotos con contraseña. Una sola fila (id = 1): si está abierto, la
-- contraseña (password_hash; NULL = sin poner) y «version», que sube al cambiarla o al cerrar el
-- álbum y deja fuera a las visitas que entraron antes (server/auth/album.php).
CREATE TABLE IF NOT EXISTS galeria_album (
    id TINYINT UNSIGNED PRIMARY KEY,
    activo BOOLEAN NOT NULL DEFAULT FALSE,
    contrasena_hash VARCHAR(255) NULL,
    version INT UNSIGNED NOT NULL DEFAULT 0,
    cambiada_en DATETIME NULL,
    cambiada_por INT UNSIGNED NULL,
    FOREIGN KEY (cambiada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-41 (parte 2): contraseñas del álbum mal escritas, por IP, para el límite de intentos
-- (5 en 15 minutos). Se borran al día siguiente o al acertar.
CREATE TABLE IF NOT EXISTS galeria_album_intentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_album_intentos (ip, fecha)
) ENGINE=InnoDB;
