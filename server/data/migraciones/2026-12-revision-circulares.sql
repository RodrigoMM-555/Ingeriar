-- E-22 (parte 2): revisión de las circulares entregadas, con el mismo modelo que la
-- documentación de los educandos (E-14). Solo tiene sentido cuando hay archivo_entrega;
-- al volver a subir la circular, el estado vuelve a «pendiente».
ALTER TABLE educandos_asistencias
    ADD COLUMN estado_circular ENUM('pendiente', 'revisado', 'corregir') NOT NULL DEFAULT 'pendiente'
        AFTER archivo_entrega,
    ADD COLUMN observaciones_circular VARCHAR(255) NULL AFTER estado_circular,
    ADD COLUMN circular_revisada_por INT UNSIGNED NULL AFTER observaciones_circular,
    ADD COLUMN circular_revisada_en DATETIME NULL AFTER circular_revisada_por,
    ADD CONSTRAINT fk_asistencia_circular_revisor FOREIGN KEY (circular_revisada_por)
        REFERENCES usuarios(id) ON DELETE SET NULL ON UPDATE CASCADE;
