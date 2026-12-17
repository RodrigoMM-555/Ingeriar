-- E-32: revisión de permisos (decisiones del usuario del 2026-12-17).
--   1. Las facturas no dependen del usuario: al borrarlo se guarda su nombre en la factura
--      (responsable_nombre) y responsable_id queda a NULL. Antes, ON DELETE RESTRICT impedía
--      borrar a un usuario con facturas.
--   2. Tesorería ve, edita y cambia el estado de todas las facturas (facturas.gestionar_todas).
--   3. Los monitores ya no entregan documentos en nombre de las familias: cambia la
--      descripción de documentos.revisar.
-- Se puede ejecutar más de una vez.

-- 1. Facturas sin dueño.
DELIMITER //

DROP PROCEDURE IF EXISTS e32_facturas_sin_dueno//
CREATE PROCEDURE e32_facturas_sin_dueno()
BEGIN
    DECLARE clave VARCHAR(64);
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'facturas' AND COLUMN_NAME = 'responsable_nombre'
    ) THEN
        ALTER TABLE facturas ADD COLUMN responsable_nombre VARCHAR(255) NULL AFTER responsable_id;
    END IF;
    -- La clave foránea puede tener otro nombre en bases antiguas: se busca por la columna.
    SELECT CONSTRAINT_NAME INTO clave FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'facturas'
      AND COLUMN_NAME = 'responsable_id' AND REFERENCED_TABLE_NAME IS NOT NULL
    LIMIT 1;
    IF clave IS NOT NULL THEN
        SET @sentencia = CONCAT('ALTER TABLE facturas DROP FOREIGN KEY `', clave, '`');
        PREPARE ejecutar FROM @sentencia;
        EXECUTE ejecutar;
        DEALLOCATE PREPARE ejecutar;
    END IF;
    ALTER TABLE facturas MODIFY COLUMN responsable_id INT UNSIGNED NULL;
    ALTER TABLE facturas ADD CONSTRAINT fk_facturas_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE;
END//

DELIMITER ;

CALL e32_facturas_sin_dueno();
DROP PROCEDURE e32_facturas_sin_dueno;

-- 2. Tesorería gestiona todas las facturas.
UPDATE permisos SET descripcion = 'Editar y borrar las facturas de todos'
WHERE codigo = 'facturas.gestionar_todas';
INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('tesoreria', 'facturas.gestionar_todas');

-- 3. El monitor revisa, pero no entrega por las familias.
UPDATE permisos SET descripcion = 'Revisar la documentación de inscripción, las circulares y las autorizaciones de ausencia'
WHERE codigo = 'documentos.revisar';
