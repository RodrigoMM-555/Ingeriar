-- E-94: límite de intentos en la pantalla de acceso. Se puede ejecutar más de una vez.

-- E-94: intentos fallidos de acceso, para el límite (10 en 15 minutos por cuenta e IP). «cuenta» es un
-- resumen (SHA-256): nunca el correo escrito. Se borran al día siguiente, al acertar o al cambiar la contraseña.
CREATE TABLE IF NOT EXISTS login_intentos (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cuenta CHAR(64) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_login_intentos (cuenta, ip, fecha)
) ENGINE=InnoDB;
