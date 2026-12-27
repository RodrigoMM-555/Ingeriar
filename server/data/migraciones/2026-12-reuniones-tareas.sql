-- E-66: tareas de las reuniones y su revisión. Se puede ejecutar más de una vez.

-- E-66: tareas que salen de un punto. id_base es la última reunión en la que se ha hablado de ella (en
-- la que se creó o la última en la que se revisó): se revisa en la siguiente, en fecha_limite o
-- después (NULL = en la próxima). cerrada = ya no se vuelve a revisar.
CREATE TABLE IF NOT EXISTS reuniones_tareas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_origen INT UNSIGNED NULL,
    id_base INT UNSIGNED NULL,
    texto VARCHAR(500) NOT NULL,
    fecha_limite DATE NULL,
    estado ENUM('pendiente', 'hecha', 'no_hace_falta') NOT NULL DEFAULT 'pendiente',
    cerrada BOOLEAN NOT NULL DEFAULT FALSE,
    -- Quien la marcó como hecha antes de revisarla.
    hecha_por_nombre VARCHAR(255) NULL,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_origen) REFERENCES reuniones(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (id_base) REFERENCES reuniones(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-66: para quién es: una fila por persona o por cargo. La de un cargo es de quien lo tenga en cada
-- momento. El nombre se conserva si se borran.
CREATE TABLE IF NOT EXISTS reuniones_tareas_para (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_tarea INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    codigo_rol VARCHAR(50) NULL,
    nombre VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_tarea) REFERENCES reuniones_tareas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    FOREIGN KEY (codigo_rol) REFERENCES roles(codigo)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-66: qué se dijo de una tarea en cada reunión en la que se revisó. Sale en su acta.
CREATE TABLE IF NOT EXISTS reuniones_tareas_revisiones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_tarea INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    resultado ENUM('pendiente', 'hecha', 'no_hace_falta') NOT NULL,
    nota TEXT NULL,
    fecha_limite DATE NULL,
    UNIQUE KEY unica_revision (id_tarea, id_reunion),
    FOREIGN KEY (id_tarea) REFERENCES reuniones_tareas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
