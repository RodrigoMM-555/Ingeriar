-- E-67: actas archivadas de las reuniones. Se puede ejecutar más de una vez.

-- E-67: actas archivadas. Cada corrección es una versión nueva y las anteriores se conservan. De cada
-- una hay dos PDF en storage/reuniones/: el completo y el del comité, sin lo pedagógico.
CREATE TABLE IF NOT EXISTS reuniones_actas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_reunion INT UNSIGNED NOT NULL,
    numero SMALLINT UNSIGNED NOT NULL,
    archivada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    archivada_por_nombre VARCHAR(255) NOT NULL,
    archivo_monitores VARCHAR(255) NOT NULL,
    archivo_comite VARCHAR(255) NOT NULL,
    UNIQUE KEY unica_version (id_reunion, numero),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
