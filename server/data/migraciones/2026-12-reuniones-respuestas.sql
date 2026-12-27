-- E-64: respuestas a los puntos y aviso de asistencia. Se puede ejecutar más de una vez.

-- E-64: respuesta de cada persona a un punto, antes de la reunión (una por persona). Va con el
-- punto aunque cambie de reunión. Un usuario borrado deja su respuesta con su nombre.
CREATE TABLE IF NOT EXISTS reuniones_respuestas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    texto TEXT NOT NULL,
    UNIQUE KEY unica_respuesta (id_punto, id_usuario),
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-64: quién ha avisado de si irá a una reunión. Sin fila, no ha dicho nada.
CREATE TABLE IF NOT EXISTS reuniones_asistencia (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_reunion INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    ira BOOLEAN NOT NULL,
    UNIQUE KEY unica_asistencia (id_reunion, id_usuario),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
