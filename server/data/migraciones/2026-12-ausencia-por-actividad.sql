-- E-21: el catálogo de documentos queda en dos grupos: fichas permanentes («inscripcion») y
-- documentos por actividad («actividad»), que se entregan en cada evento: la circular de
-- participación (código «participacion», antes con su propio tipo) y la autorización de
-- ausencia (antes, por error, ficha permanente). Sus entregas antiguas como ficha se conservan.
-- Primero se amplía el ENUM, después se cambian las filas y al final se quita el valor viejo.
ALTER TABLE documentos_base
    MODIFY tipo ENUM('participacion', 'inscripcion', 'actividad') NOT NULL DEFAULT 'inscripcion';
UPDATE documentos_base SET tipo = 'actividad' WHERE tipo = 'participacion';
UPDATE documentos_base SET tipo = 'actividad', obligatorio = FALSE WHERE codigo = 'autorizacion_ausencia';
ALTER TABLE documentos_base
    MODIFY tipo ENUM('inscripcion', 'actividad') NOT NULL DEFAULT 'inscripcion';

-- E-21: autorización para ausentarse de una actividad. Se entrega por evento y educando
-- (opcional, solo si asiste), junto a su circular de participación, y se revisa con el
-- mismo flujo que documentos_educando. Se borra con la ronda vencida (E-16).
CREATE TABLE IF NOT EXISTS ausencias_evento (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_evento INT UNSIGNED NOT NULL,
    id_educando INT UNSIGNED NOT NULL,
    archivo VARCHAR(255) NOT NULL,
    subido_por INT UNSIGNED NULL,
    fecha_subida DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('pendiente', 'revisado', 'corregir') NOT NULL DEFAULT 'pendiente',
    observaciones VARCHAR(255) NULL,
    revisado_por INT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    UNIQUE KEY unica_ausencia_evento (id_evento, id_educando),
    FOREIGN KEY (id_evento) REFERENCES eventos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (subido_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (revisado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
