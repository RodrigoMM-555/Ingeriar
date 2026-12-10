-- E-20: permisos de cada educando. Los anota el monitor al marcar como correcto un documento
-- que los recoge (la ficha de inscripción o la circular específica de cada permiso). Vale la
-- última revisión. concedido NULL: sin datos.
CREATE TABLE IF NOT EXISTS educandos_permisos (
    id_educando INT UNSIGNED NOT NULL,
    codigo_permiso ENUM('whatsapp', 'volver_solo', 'vehiculo', 'imagen') NOT NULL,
    concedido BOOLEAN NULL,
    codigo_documento VARCHAR(50) NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_por INT UNSIGNED NULL,
    PRIMARY KEY (id_educando, codigo_permiso),
    FOREIGN KEY (id_educando) REFERENCES educandos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (codigo_documento) REFERENCES documentos_base(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
