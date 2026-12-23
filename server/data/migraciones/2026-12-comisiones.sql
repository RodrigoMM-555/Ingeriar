-- E-29 (parte 1): comisiones y cargos de cada comisión.
--   1. Crea las comisiones, la columna roles.comision y los cargos de cada comisión.
--   2. Copia a la comisión Tesorería los permisos que tenga el cargo «tesoreria» en ese
--      momento (por si se cambiaron en Configuración).
--   3. Da los cinco cargos de tesorería a quien tenga hoy «tesoreria», para que nadie pierda
--      el acceso a las facturas. Después el administrador quita los que no correspondan.
--   4. Borra el cargo «tesoreria» (con sus filas de usuarios_roles y roles_permisos).
-- Los demás cargos adicionales que ya existan se quedan sin comisión y con sus permisos.
-- Se puede ejecutar más de una vez: en la segunda ya no hay nadie con «tesoreria», así que no
-- se devuelve ningún cargo que el administrador haya quitado.

-- 1. Comisiones, columna y cargos.
CREATE TABLE IF NOT EXISTS comisiones (
    codigo VARCHAR(50) PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS comisiones_permisos (
    codigo_comision VARCHAR(50) NOT NULL,
    codigo_permiso VARCHAR(60) NOT NULL,
    PRIMARY KEY (codigo_comision, codigo_permiso),
    FOREIGN KEY (codigo_comision) REFERENCES comisiones(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_permiso) REFERENCES permisos(codigo)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

DELIMITER //

DROP PROCEDURE IF EXISTS e29_columna_comision//
CREATE PROCEDURE e29_columna_comision()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles' AND COLUMN_NAME = 'comision'
    ) THEN
        ALTER TABLE roles ADD COLUMN comision VARCHAR(50) NULL AFTER orden;
    END IF;
    -- Sin nombre, como en schema.sql, para que las dos bases queden iguales.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
          AND COLUMN_NAME = 'comision' AND REFERENCED_TABLE_NAME = 'comisiones'
    ) THEN
        ALTER TABLE roles ADD FOREIGN KEY (comision) REFERENCES comisiones(codigo)
            ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END//

DELIMITER ;

CALL e29_columna_comision();
DROP PROCEDURE e29_columna_comision;

INSERT IGNORE INTO comisiones (codigo, nombre, activo, orden) VALUES
    ('secretaria', 'Secretaría', TRUE, 10),
    ('tesoreria', 'Tesorería', TRUE, 20),
    ('animacion_pedagogica', 'Animación pedagógica', TRUE, 30),
    ('intendencia', 'Intendencia', TRUE, 40);

INSERT IGNORE INTO roles (codigo, nombre, basico, activo, orden, comision) VALUES
    ('lista_espera', 'Lista de espera', FALSE, TRUE, 100, 'secretaria'),
    ('actas', 'Actas', FALSE, TRUE, 110, 'secretaria'),
    ('rri', 'RRI', FALSE, TRUE, 120, 'secretaria'),
    ('documentacion_cudu', 'Documentación y CUDU', FALSE, TRUE, 130, 'secretaria'),
    ('comunicacion_drive', 'Comunicación y Drive', FALSE, TRUE, 140, 'secretaria'),
    ('correos', 'Correos', FALSE, TRUE, 150, 'secretaria'),
    ('dinero_banco', 'Dinero en el banco', FALSE, TRUE, 200, 'tesoreria'),
    ('cuotas', 'Cuotas', FALSE, TRUE, 210, 'tesoreria'),
    ('dinero_efectivo', 'Dinero en efectivo', FALSE, TRUE, 220, 'tesoreria'),
    ('subvenciones', 'Subvenciones', FALSE, TRUE, 230, 'tesoreria'),
    ('merchandising', 'Merchandising', FALSE, TRUE, 240, 'tesoreria'),
    ('creequip', 'Creequip', FALSE, TRUE, 300, 'animacion_pedagogica'),
    ('entorno_seguro', 'Entorno Seguro', FALSE, TRUE, 310, 'animacion_pedagogica'),
    ('actividades_pedagogicas', 'Actividades pedagógicas', FALSE, TRUE, 320, 'animacion_pedagogica'),
    ('participacion_infantil', 'Participación infantil', FALSE, TRUE, 330, 'animacion_pedagogica'),
    ('formacion_interna', 'Formación interna', FALSE, TRUE, 340, 'animacion_pedagogica'),
    ('accion_social', 'Acción social', FALSE, TRUE, 350, 'animacion_pedagogica'),
    ('biblioteca', 'Biblioteca', FALSE, TRUE, 360, 'animacion_pedagogica'),
    ('material_compras', 'Gestión de material y compras', FALSE, TRUE, 400, 'intendencia'),
    ('guias_verdes', 'Guías verdes', FALSE, TRUE, 410, 'intendencia');

-- 2. Los permisos del cargo «tesoreria», tal como estén ahora, pasan a la comisión.
INSERT IGNORE INTO comisiones_permisos (codigo_comision, codigo_permiso)
    SELECT 'tesoreria', codigo_permiso FROM roles_permisos WHERE codigo_rol = 'tesoreria';

-- 3. Quien tenía «tesoreria» recibe los cinco cargos de la comisión.
INSERT IGNORE INTO usuarios_roles (id_usuario, codigo_rol)
    SELECT ur.id_usuario, r.codigo
    FROM usuarios_roles ur
    JOIN roles r ON r.codigo IN ('dinero_banco', 'cuotas', 'dinero_efectivo', 'subvenciones', 'merchandising')
    WHERE ur.codigo_rol = 'tesoreria';

-- 4. El cargo antiguo desaparece (ON DELETE CASCADE borra sus asignaciones y sus permisos).
DELETE FROM roles WHERE codigo = 'tesoreria' AND basico = FALSE;
