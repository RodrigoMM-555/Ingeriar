-- E-82: tema claro u oscuro elegido por cada usuario. Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e82_columna//
CREATE PROCEDURE e82_columna()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios_preferencias' AND COLUMN_NAME = 'tema'
    ) THEN
        ALTER TABLE usuarios_preferencias ADD COLUMN tema ENUM('claro', 'oscuro', 'dispositivo') NULL;
    END IF;
END//

DELIMITER ;

CALL e82_columna();
DROP PROCEDURE e82_columna;
