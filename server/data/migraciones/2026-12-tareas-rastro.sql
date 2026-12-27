-- E-80: de qué tarea sale otra, al ponerla cuando se revisa la primera. Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e80_columna//
CREATE PROCEDURE e80_columna()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reuniones_tareas' AND COLUMN_NAME = 'id_anterior'
    ) THEN
        ALTER TABLE reuniones_tareas
            ADD COLUMN id_anterior INT UNSIGNED NULL,
            ADD FOREIGN KEY (id_anterior) REFERENCES reuniones_tareas(id)
                ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END//

DELIMITER ;

CALL e80_columna();
DROP PROCEDURE e80_columna;
