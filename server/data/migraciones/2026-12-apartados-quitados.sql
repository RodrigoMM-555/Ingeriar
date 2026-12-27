-- E-75: apartados que salen siempre, quitados de una reunión concreta. Se puede ejecutar más de una vez.

CREATE TABLE IF NOT EXISTS reuniones_apartados_quitados (
    id_reunion INT UNSIGNED NOT NULL,
    id_apartado INT UNSIGNED NOT NULL,
    PRIMARY KEY (id_reunion, id_apartado),
    FOREIGN KEY (id_reunion) REFERENCES reuniones(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (id_apartado) REFERENCES reuniones_apartados(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
