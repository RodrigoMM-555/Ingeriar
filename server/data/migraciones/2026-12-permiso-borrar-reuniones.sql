-- E-75: permiso para borrar reuniones pasadas con sus puntos y sus actas. De fábrica solo lo tiene el
-- administrador; se cambia en Configuración → «Cargos y permisos». Se puede ejecutar más de una vez.

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('reuniones.borrar', 'Borrar reuniones pasadas con sus puntos, sus tareas y sus actas');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('administrador', 'reuniones.borrar');
