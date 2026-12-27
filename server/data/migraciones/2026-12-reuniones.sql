-- E-63: tablas de las reuniones y apartados predeterminados. Se puede ejecutar más de una vez.

-- E-63: reuniones. Solo se leen y escriben desde server/reuniones/ (api/reuniones.php).
-- Se guarda también el nombre de las personas, para conservarlo si se borra su cuenta.
CREATE TABLE IF NOT EXISTS reuniones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    fecha DATETIME NOT NULL,
    lugar VARCHAR(150) NULL,
    estado ENUM('abierta', 'en_curso', 'por_revisar', 'archivada') NOT NULL DEFAULT 'abierta',
    creada_por INT UNSIGNED NULL,
    creada_por_nombre VARCHAR(255) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reuniones_estado (estado, fecha),
    FOREIGN KEY (creada_por) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: apartados en los que se agrupan los puntos. id_reunion NULL = predeterminado (sale en
-- todas las reuniones); si no, es solo de esa reunión.
CREATE TABLE IF NOT EXISTS reuniones_apartados (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    comision VARCHAR(50) NULL,
    id_reunion INT UNSIGNED NULL,
    orden SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (comision) REFERENCES comisiones(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: puntos. Sin ninguna fila en reuniones_pasos, el punto está en espera. Los pedagógicos
-- solo los ve quien tiene reuniones.ver_pedagogicos.
CREATE TABLE IF NOT EXISTS reuniones_puntos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(150) NOT NULL,
    explicacion TEXT NULL,
    id_apartado INT UNSIGNED NULL,
    pedagogico BOOLEAN NOT NULL DEFAULT FALSE,
    id_autor INT UNSIGNED NULL,
    autor_nombre VARCHAR(255) NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_apartado) REFERENCES reuniones_apartados(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_autor) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: paso de un punto por una reunión. El nombre y el orden del apartado se copian aquí
-- cuando se cambia un apartado que usa una reunión ya terminada, para no alterarla.
CREATE TABLE IF NOT EXISTS reuniones_pasos (
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    apartado_nombre VARCHAR(100) NULL,
    apartado_orden SMALLINT UNSIGNED NULL,
    PRIMARY KEY (id_punto, id_reunion),
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-63: apartados predeterminados de las reuniones, solo si no hay ninguno. La comisión se
-- enlaza si existe.
INSERT INTO reuniones_apartados (nombre, comision, orden)
SELECT d.nombre, c.codigo, d.orden
FROM (
    SELECT 'Secretaría' AS nombre, 'secretaria' AS comision, 10 AS orden
    UNION ALL SELECT 'Tesorería', 'tesoreria', 20
    UNION ALL SELECT 'Animación pedagógica', 'animacion_pedagogica', 30
    UNION ALL SELECT 'Intendencia', 'intendencia', 40
    UNION ALL SELECT 'Campamentos', NULL, 50
    UNION ALL SELECT 'Secciones', NULL, 60
    UNION ALL SELECT 'Otros', NULL, 70
) d
LEFT JOIN comisiones c ON c.codigo = d.comision
WHERE NOT EXISTS (SELECT 1 FROM reuniones_apartados)
ORDER BY d.orden;
