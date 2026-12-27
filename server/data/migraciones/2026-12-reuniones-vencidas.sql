-- E-68: reuniones de rondas vencidas de las que solo queda el acta. Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e68_columna//
CREATE PROCEDURE e68_columna()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reuniones' AND COLUMN_NAME = 'contenido_borrado'
    ) THEN
        ALTER TABLE reuniones ADD COLUMN contenido_borrado BOOLEAN NOT NULL DEFAULT FALSE;
    END IF;
END//

DELIMITER ;

CALL e68_columna();
DROP PROCEDURE e68_columna;
