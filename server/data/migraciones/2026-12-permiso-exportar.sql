-- E-54: permiso para exportar e imprimir los listados de las pantallas.
-- Lo tienen el administrador, el monitor y comité; el tutor no (decisión del usuario,
-- 2026-12-22). Tesorería no lo necesita: es un cargo adicional y se suma al básico.
-- Se puede cambiar después en Configuración → «Cargos y permisos».
-- Se puede ejecutar más de una vez.

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('informes.exportar', 'Exportar e imprimir los listados de las pantallas');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('administrador', 'informes.exportar'),
    ('scouter', 'informes.exportar'),
    ('comite', 'informes.exportar');
