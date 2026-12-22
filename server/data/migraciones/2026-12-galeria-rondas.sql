-- E-41 (parte 1): la galería se ordena por ronda. Se puede ejecutar más de una vez.
-- Cada foto pasa a guardar su ronda (año en que empieza) y su tipo de evento; el evento es
-- opcional (fotos de un tipo sin evento concreto) y aparece la carpeta «Drive» de cada
-- ronda, con subcarpetas (galeria_carpetas). Al borrar un evento, sus fotos se conservan.
-- No se mueve ningún archivo de storage/galeria/.

CREATE TABLE IF NOT EXISTS galeria_carpetas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ronda SMALLINT UNSIGNED NOT NULL,
    id_padre INT UNSIGNED NULL,
    nombre VARCHAR(100) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_galeria_carpetas_ronda (ronda),
    CONSTRAINT fk_galeria_carpeta_padre FOREIGN KEY (id_padre) REFERENCES galeria_carpetas(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- MySQL no tiene «ADD COLUMN IF NOT EXISTS»: cada cambio se prepara solo si hace falta.
SET @esquema = DATABASE();

-- 1. Columnas nuevas (la ronda empieza admitiendo NULL para poder rellenarla).
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = @esquema AND TABLE_NAME = 'galeria_fotos' AND COLUMN_NAME = 'ronda');
SET @sql = IF(@falta, 'ALTER TABLE galeria_fotos
    ADD COLUMN ronda SMALLINT UNSIGNED NULL AFTER id,
    ADD COLUMN tipo_evento VARCHAR(50) NULL AFTER ronda,
    ADD COLUMN id_carpeta INT UNSIGNED NULL AFTER id_evento', 'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

-- 2. Ronda y tipo de las fotos que ya existen, sacados de su evento (de septiembre a agosto).
UPDATE galeria_fotos g
    JOIN eventos e ON e.id = g.id_evento
    SET g.ronda = IF(MONTH(e.fecha_inicio) >= 9, YEAR(e.fecha_inicio), YEAR(e.fecha_inicio) - 1),
        g.tipo_evento = e.tipo
    WHERE g.ronda IS NULL;

ALTER TABLE galeria_fotos MODIFY ronda SMALLINT UNSIGNED NOT NULL;

-- 3. El evento pasa a ser opcional y, al borrarlo, la foto se queda (SET NULL en lugar de
--    CASCADE). Se quita la clave foránea antigua, con el nombre que le dio MySQL.
SET @antigua = (SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = @esquema AND TABLE_NAME = 'galeria_fotos'
                  AND COLUMN_NAME = 'id_evento' AND REFERENCED_TABLE_NAME = 'eventos'
                  AND CONSTRAINT_NAME <> 'fk_galeria_evento'
                LIMIT 1);
SET @sql = IF(@antigua IS NULL, 'DO 0', CONCAT('ALTER TABLE galeria_fotos DROP FOREIGN KEY `', @antigua, '`'));
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

ALTER TABLE galeria_fotos MODIFY id_evento INT UNSIGNED NULL;

SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = @esquema AND TABLE_NAME = 'galeria_fotos' AND CONSTRAINT_NAME = 'fk_galeria_evento');
SET @sql = IF(@falta, 'ALTER TABLE galeria_fotos ADD CONSTRAINT fk_galeria_evento FOREIGN KEY (id_evento)
    REFERENCES eventos(id) ON DELETE SET NULL ON UPDATE CASCADE', 'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

-- 4. Carpeta del Drive y el índice por ronda.
SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.TABLE_CONSTRAINTS
              WHERE TABLE_SCHEMA = @esquema AND TABLE_NAME = 'galeria_fotos' AND CONSTRAINT_NAME = 'fk_galeria_carpeta');
SET @sql = IF(@falta, 'ALTER TABLE galeria_fotos ADD CONSTRAINT fk_galeria_carpeta FOREIGN KEY (id_carpeta)
    REFERENCES galeria_carpetas(id) ON DELETE RESTRICT ON UPDATE CASCADE', 'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;

SET @falta = (SELECT COUNT(*) = 0 FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = @esquema AND TABLE_NAME = 'galeria_fotos' AND INDEX_NAME = 'idx_galeria_fotos_ronda');
SET @sql = IF(@falta, 'ALTER TABLE galeria_fotos ADD INDEX idx_galeria_fotos_ronda (ronda, tipo_evento)', 'DO 0');
PREPARE paso FROM @sql; EXECUTE paso; DEALLOCATE PREPARE paso;
