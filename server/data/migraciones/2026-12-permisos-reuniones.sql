-- E-62: permisos de las reuniones. El tutor no tiene ninguno. «Actas» es el primer cargo
-- adicional con un permiso propio: revisar y archivar las actas.
-- Se pueden cambiar después en Configuración → «Cargos y permisos».
-- Se puede ejecutar más de una vez. El cargo «actas» puede no existir si el grupo lo borró.

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('reuniones.participar', 'Ver las reuniones, poner puntos, responder y votar'),
    ('reuniones.ver_pedagogicos', 'Ver y escribir los puntos pedagógicos de las reuniones'),
    ('reuniones.gestionar', 'Crear reuniones, editar sus apartados y ser encargado'),
    ('reuniones.revisar_actas', 'Revisar y archivar las actas de las reuniones');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso)
SELECT 'administrador', codigo FROM permisos WHERE codigo LIKE 'reuniones.%';

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('scouter', 'reuniones.participar'),
    ('scouter', 'reuniones.ver_pedagogicos'),
    ('scouter', 'reuniones.gestionar'),
    ('comite', 'reuniones.participar');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso)
SELECT codigo, 'reuniones.revisar_actas' FROM roles WHERE codigo = 'actas';
