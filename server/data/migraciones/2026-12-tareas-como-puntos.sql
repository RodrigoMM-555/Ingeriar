-- E-81: cada tarea se revisa en un punto propio, que pasa por las reuniones como los demás. Crea los de las
-- tareas que ya había. Se puede ejecutar más de una vez.

DELIMITER //

DROP PROCEDURE IF EXISTS e81_columna//
CREATE PROCEDURE e81_columna()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reuniones_tareas' AND COLUMN_NAME = 'id_punto_revision'
    ) THEN
        ALTER TABLE reuniones_tareas
            ADD COLUMN id_punto_revision INT UNSIGNED NULL,
            ADD UNIQUE KEY unico_punto_revision (id_punto_revision),
            ADD FOREIGN KEY (id_punto_revision) REFERENCES reuniones_puntos(id)
                ON DELETE SET NULL ON UPDATE CASCADE;
    END IF;
END//

-- Una a una: hace falta saber qué punto se ha creado para cada tarea.
DROP PROCEDURE IF EXISTS e81_puntos//
CREATE PROCEDURE e81_puntos()
BEGIN
    DECLARE tarea INT UNSIGNED;
    DECLARE fin BOOLEAN DEFAULT FALSE;
    DECLARE sin_punto CURSOR FOR SELECT t.id FROM reuniones_tareas t
        WHERE t.id_punto_revision IS NULL
            AND (t.cerrada = 0 OR EXISTS (SELECT 1 FROM reuniones_tareas_revisiones rv WHERE rv.id_tarea = t.id));
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET fin = TRUE;
    OPEN sin_punto;
    una: LOOP
        FETCH sin_punto INTO tarea;
        IF fin THEN
            LEAVE una;
        END IF;
        INSERT INTO reuniones_puntos (titulo, pedagogico, autor_nombre)
            SELECT t.texto, p.pedagogico, '' FROM reuniones_tareas t JOIN reuniones_puntos p ON p.id = t.id_punto WHERE t.id = tarea;
        UPDATE reuniones_tareas SET id_punto_revision = LAST_INSERT_ID() WHERE id = tarea;
    END LOOP;
    CLOSE sin_punto;
END//

DELIMITER ;

-- El título de esos puntos es el texto de la tarea.
ALTER TABLE reuniones_puntos MODIFY titulo VARCHAR(500) NOT NULL;
ALTER TABLE reuniones_pasos MODIFY inicio_titulo VARCHAR(500) NULL, MODIFY final_titulo VARCHAR(500) NULL;

CALL e81_columna();
CALL e81_puntos();
DROP PROCEDURE e81_columna;
DROP PROCEDURE e81_puntos;

-- Las reuniones en las que ya se han revisado y, si siguen pendientes, en la que toca ahora.
INSERT IGNORE INTO reuniones_pasos (id_punto, id_reunion, movido)
    SELECT t.id_punto_revision, rv.id_reunion, NOT (t.cerrada = 1 AND t.id_base <=> rv.id_reunion)
    FROM reuniones_tareas_revisiones rv JOIN reuniones_tareas t ON t.id = rv.id_tarea
    WHERE t.id_punto_revision IS NOT NULL;

INSERT IGNORE INTO reuniones_pasos (id_punto, id_reunion)
    SELECT destinos.punto, destinos.reunion FROM (
        SELECT t.id_punto_revision AS punto, (SELECT r.id FROM reuniones r
            WHERE r.estado IN ('abierta', 'en_curso')
                AND (t.id_base IS NULL OR (r.id <> t.id_base AND r.fecha >= (SELECT b.fecha FROM reuniones b WHERE b.id = t.id_base)))
                AND (t.fecha_limite IS NULL OR DATE(r.fecha) >= t.fecha_limite)
            ORDER BY r.estado = 'abierta', r.fecha, r.id LIMIT 1) AS reunion
        FROM reuniones_tareas t WHERE t.cerrada = 0
    ) destinos WHERE destinos.punto IS NOT NULL AND destinos.reunion IS NOT NULL;
