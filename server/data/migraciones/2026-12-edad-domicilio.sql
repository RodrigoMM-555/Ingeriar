-- E-24: edad de los educandos y domicilio de los usuarios. Añade también los datos que
-- necesitará E-28 (circulares prerrellenadas): provincia del evento y relación de cada
-- tutor con sus educandos. Todo lo nuevo admite NULL: los usuarios existentes no cambian.

-- Antes de migrar, comprobar cuántos educandos no tienen fecha de nacimiento: el paso 4
-- falla si hay alguno. Hay que ponérsela antes (editándolos desde la aplicación).
--   SELECT COUNT(*) FROM educandos WHERE naz IS NULL;

-- 1. Datos personales del usuario (opcionales). DNI en mayúsculas, como en educandos;
--    único, pero admite varios NULL.
ALTER TABLE usuarios
    ADD COLUMN DNI CHAR(9) NULL UNIQUE AFTER telefono,
    ADD COLUMN direccion VARCHAR(200) NULL AFTER DNI,
    ADD COLUMN codigo_postal CHAR(5) NULL AFTER direccion,
    ADD COLUMN municipio VARCHAR(100) NULL AFTER codigo_postal,
    ADD COLUMN provincia VARCHAR(100) NULL AFTER municipio;

-- 2. Provincia del evento (la memoria habla de «provincia y localidad»).
ALTER TABLE eventos
    ADD COLUMN provincia VARCHAR(100) NULL AFTER municipio;

-- 3. Relación del usuario con cada educando (opcional), para la casilla de la circular.
ALTER TABLE usuarios_educandos
    ADD COLUMN relacion ENUM('madre', 'padre', 'tutor_legal') NULL;

-- 4. La fecha de nacimiento pasa a ser obligatoria: con ella se calculan la edad y la sección.
ALTER TABLE educandos
    MODIFY COLUMN naz DATE NOT NULL;
