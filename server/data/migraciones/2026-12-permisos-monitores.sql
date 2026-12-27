-- E-87: los monitores corrigen la asistencia y ven a las familias. Permiso nuevo «asistencia.corregir»,
-- para administrador y monitor (se cambia en Configuración → «Cargos y permisos»), y descripción
-- de «usuarios.ver», que ahora abre también la pantalla «Usuarios». Se puede ejecutar más de una vez.

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('asistencia.corregir', 'Corregir la asistencia de un educando y adjuntar su circular en nombre de la familia');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('administrador', 'asistencia.corregir'),
    ('scouter', 'asistencia.corregir');

UPDATE permisos SET descripcion = 'Ver a las familias y al comité, y elegir responsables'
WHERE codigo = 'usuarios.ver';
