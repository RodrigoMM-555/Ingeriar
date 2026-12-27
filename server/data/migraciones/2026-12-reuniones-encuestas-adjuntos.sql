-- E-69: encuestas y archivos adjuntos de las reuniones. Se puede ejecutar más de una vez.

-- E-69: archivos y enlaces de un punto; van con él aunque cambie de reunión. Tiene archivo (en
-- storage/reuniones/) o enlace, nunca los dos.
CREATE TABLE IF NOT EXISTS reuniones_adjuntos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    nombre VARCHAR(200) NOT NULL,
    archivo VARCHAR(255) NULL,
    enlace VARCHAR(1000) NULL,
    autor_nombre VARCHAR(255) NOT NULL,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- E-69: encuestas de un punto en una reunión.
CREATE TABLE IF NOT EXISTS reuniones_encuestas (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_punto INT UNSIGNED NOT NULL,
    id_reunion INT UNSIGNED NOT NULL,
    pregunta VARCHAR(300) NOT NULL,
    varias BOOLEAN NOT NULL DEFAULT FALSE,
    anonima BOOLEAN NOT NULL DEFAULT FALSE,
    cerrada BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (id_punto) REFERENCES reuniones_puntos(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- votos: solo en las anónimas, cuántos lleva la opción. En las demás se cuentan en reuniones_encuestas_votos.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_opciones (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_encuesta INT UNSIGNED NOT NULL,
    texto VARCHAR(150) NOT NULL,
    votos INT UNSIGNED NOT NULL DEFAULT 0,
    FOREIGN KEY (id_encuesta) REFERENCES reuniones_encuestas(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Quién ha votado ya, sin decir qué: es lo único que se guarda de una persona en una anónima.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_votantes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_encuesta INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    UNIQUE KEY unico_votante (id_encuesta, id_usuario),
    FOREIGN KEY (id_encuesta) REFERENCES reuniones_encuestas(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Qué ha votado cada persona. En las anónimas no se escribe nunca.
CREATE TABLE IF NOT EXISTS reuniones_encuestas_votos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_opcion INT UNSIGNED NOT NULL,
    id_usuario INT UNSIGNED NULL,
    usuario_nombre VARCHAR(255) NOT NULL,
    UNIQUE KEY unico_voto (id_opcion, id_usuario),
    FOREIGN KEY (id_opcion) REFERENCES reuniones_encuestas_opciones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;
