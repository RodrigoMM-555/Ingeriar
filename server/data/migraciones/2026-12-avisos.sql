-- E-19: qué avisos quiere recibir cada usuario. Se puede ejecutar más de una vez.
-- Sin fila = activado: solo se guarda lo que el usuario cambia en «Mis preferencias».
-- tipo es uno de Avisos::PERMISOS (server/dominio/Avisos.php).
CREATE TABLE IF NOT EXISTS usuarios_avisos (
    id_usuario INT UNSIGNED NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (id_usuario, tipo),
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
