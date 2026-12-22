-- E-36 (parte 2): idioma elegido por cada usuario. Se puede ejecutar más de una vez.
-- Aparte de usuarios para que no salga en su formulario ni en las exportaciones (como
-- usuarios_contrasena). Sin fila o idioma NULL = el idioma del grupo (Configuración).
-- idioma es el nombre de un fichero de public/idiomas/ sin «.json» (es, va, en…).
CREATE TABLE IF NOT EXISTS usuarios_preferencias (
    id_usuario INT UNSIGNED PRIMARY KEY,
    idioma VARCHAR(10) NULL,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
