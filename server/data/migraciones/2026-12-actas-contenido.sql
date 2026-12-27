-- E-77: lo que dice cada acta archivada, para verla en la aplicación igual que en su PDF. Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e77_columna//
CREATE PROCEDURE e77_columna()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reuniones_actas' AND COLUMN_NAME = 'contenido_comite'
    ) THEN
        ALTER TABLE reuniones_actas
            ADD COLUMN contenido_monitores MEDIUMTEXT NULL,
            ADD COLUMN contenido_comite MEDIUMTEXT NULL;
    END IF;
END//

DELIMITER ;

CALL e77_columna();
DROP PROCEDURE e77_columna;
