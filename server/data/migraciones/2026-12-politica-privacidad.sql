-- E-37: política de privacidad por versiones y constancia de quién la ha aceptado.
-- Se puede ejecutar más de una vez.

-- Cada versión publicada guarda su texto completo (JSON) y no se modifica: así se sabe qué
-- aceptó cada persona. El id es el número de versión.
CREATE TABLE IF NOT EXISTS politicas_privacidad (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    contenido TEXT NOT NULL,
    requiere_aceptacion BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_publicacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publicada_por INT UNSIGNED NULL,
    FOREIGN KEY (publicada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS politicas_aceptaciones (
    id_usuario INT UNSIGNED NOT NULL,
    id_politica INT UNSIGNED NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_usuario, id_politica),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_politica) REFERENCES politicas_privacidad(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;
