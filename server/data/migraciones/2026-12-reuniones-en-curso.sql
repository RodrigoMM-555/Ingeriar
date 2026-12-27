-- E-65: reuniones en curso: encargado, papeles, asistencia, puntos tachados y movidos, y acta.
-- Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e65_columna//
CREATE PROCEDURE e65_columna(tabla VARCHAR(64), columna VARCHAR(64), definicion VARCHAR(200))
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = tabla AND COLUMN_NAME = columna
    ) THEN
        SET @e65 = CONCAT('ALTER TABLE ', tabla, ' ADD COLUMN ', columna, ' ', definicion);
        PREPARE sentencia FROM @e65;
        EXECUTE sentencia;
        DEALLOCATE PREPARE sentencia;
    END IF;
END//

DROP PROCEDURE IF EXISTS e65_clave//
CREATE PROCEDURE e65_clave()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reuniones'
          AND COLUMN_NAME = 'id_encargado' AND REFERENCED_TABLE_NAME = 'usuarios'
    ) THEN
        ALTER TABLE reuniones ADD FOREIGN KEY (id_encargado) REFERENCES usuarios(id)
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END//

DELIMITER ;

CALL e65_columna('reuniones', 'iniciada_en', 'DATETIME NULL');
CALL e65_columna('reuniones', 'terminada_en', 'DATETIME NULL');
CALL e65_columna('reuniones', 'id_encargado', 'INT UNSIGNED NULL');
CALL e65_columna('reuniones', 'encargado_nombre', 'VARCHAR(255) NULL');
CALL e65_columna('reuniones', 'version', 'INT UNSIGNED NOT NULL DEFAULT 1');
CALL e65_columna('reuniones', 'version_comun', 'INT UNSIGNED NOT NULL DEFAULT 1');
CALL e65_columna('reuniones_puntos', 'revision', 'INT UNSIGNED NOT NULL DEFAULT 0');
CALL e65_columna('reuniones_pasos', 'tachado', 'BOOLEAN NOT NULL DEFAULT FALSE');
CALL e65_columna('reuniones_pasos', 'movido', 'BOOLEAN NOT NULL DEFAULT FALSE');
CALL e65_columna('reuniones_pasos', 'acta', 'TEXT NULL');
CALL e65_columna('reuniones_pasos', 'acta_revision', 'INT UNSIGNED NOT NULL DEFAULT 0');
CALL e65_columna('reuniones_pasos', 'conclusion', 'TEXT NULL');
CALL e65_columna('reuniones_pasos', 'conclusion_revision', 'INT UNSIGNED NOT NULL DEFAULT 0');
CALL e65_columna('reuniones_pasos', 'inicio_titulo', 'VARCHAR(150) NULL');
CALL e65_columna('reuniones_pasos', 'inicio_explicacion', 'TEXT NULL');
CALL e65_columna('reuniones_pasos', 'inicio_apartado', 'VARCHAR(100) NULL');
CALL e65_columna('reuniones_pasos', 'final_titulo', 'VARCHAR(150) NULL');
CALL e65_columna('reuniones_pasos', 'final_explicacion', 'TEXT NULL');
CALL e65_columna('reuniones_asistencia', 'papel', 'ENUM(''acta'', ''participante'', ''mirando'') NULL');
CALL e65_columna('reuniones_asistencia', 'asistio', 'BOOLEAN NOT NULL DEFAULT FALSE');
CALL e65_clave();
DROP PROCEDURE e65_columna;
DROP PROCEDURE e65_clave;

ALTER TABLE reuniones_asistencia MODIFY ira BOOLEAN NULL;

-- E-65: las respuestas de cada punto tal como estaban al empezar la reunión: son las que salen
-- en ella y en su acta, aunque el punto se mueva a otra y allí se cambien.
CREATE TABLE IF NOT EXISTS reuniones_respuestas_inicio (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    texto TEXT NOT NULL,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
