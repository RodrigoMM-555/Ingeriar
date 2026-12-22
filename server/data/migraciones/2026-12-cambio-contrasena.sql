-- E-52: contraseña provisional y fecha del último cambio de contraseña de cada usuario.
-- Se puede ejecutar más de una vez. No marca a nadie: los usuarios que ya existen siguen
-- entrando como hasta ahora (decisión del usuario, 2026-12-22).

-- Va aparte de usuarios porque esa tabla se muestra, se edita y se exporta columna a columna:
-- así estos datos internos no aparecen en el formulario ni en las exportaciones.
-- Sin fila = la contraseña no es provisional y nunca se ha cambiado desde E-52.
CREATE TABLE IF NOT EXISTS usuarios_contrasena (
    id_usuario INT UNSIGNED PRIMARY KEY,
    -- La puso el administrador (alta o cambio): hay que cambiarla al entrar.
    provisional BOOLEAN NOT NULL DEFAULT FALSE,
    -- Las sesiones iniciadas antes de esta fecha se cierran.
    cambiada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_usuario) REFERENCES usuarios(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
