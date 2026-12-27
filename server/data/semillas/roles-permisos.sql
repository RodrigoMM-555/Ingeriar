-- Roles y permisos iniciales (E-13). Se puede ejecutar varias veces (INSERT IGNORE).
-- Lo usan el instalador y la migración 2026-11-roles.sql; schema.sql incluye lo mismo.
-- Cargos básicos (basico = TRUE): todo usuario tiene exactamente uno.
-- Cargos adicionales (basico = FALSE): se suman al básico y solo añaden permisos nuevos.

-- E-29: comisiones del grupo. Agrupan cargos adicionales y pueden dar permisos a todos ellos.
INSERT IGNORE INTO comisiones (codigo, nombre, activo, orden) VALUES
    ('secretaria', 'Secretaría', TRUE, 10),
    ('tesoreria', 'Tesorería', TRUE, 20),
    ('animacion_pedagogica', 'Animación pedagógica', TRUE, 30),
    ('intendencia', 'Intendencia', TRUE, 40);

INSERT IGNORE INTO roles (codigo, nombre, basico, activo, orden, comision) VALUES
    ('administrador', 'Administrador', TRUE, TRUE, 10, NULL),
    ('scouter', 'Monitor', TRUE, TRUE, 20, NULL),
    ('tutor', 'Tutor', TRUE, TRUE, 30, NULL),
    -- E-42: familias del comité del grupo. Mismos permisos que un tutor; a diferencia del tutor,
    -- puede sumar cargos adicionales (por ejemplo, los de tesorería).
    ('comite', 'Comité', TRUE, TRUE, 35, NULL),
    -- E-29: cargos adicionales de cada comisión. No dan permisos propios: los de tesorería
    -- los da la comisión (comisiones_permisos) a todos sus cargos.
    ('lista_espera', 'Lista de espera', FALSE, TRUE, 100, 'secretaria'),
    ('actas', 'Actas', FALSE, TRUE, 110, 'secretaria'),
    ('rri', 'RRI', FALSE, TRUE, 120, 'secretaria'),
    ('documentacion_cudu', 'Documentación y CUDU', FALSE, TRUE, 130, 'secretaria'),
    ('comunicacion_drive', 'Comunicación y Drive', FALSE, TRUE, 140, 'secretaria'),
    ('correos', 'Correos', FALSE, TRUE, 150, 'secretaria'),
    ('dinero_banco', 'Dinero en el banco', FALSE, TRUE, 200, 'tesoreria'),
    ('cuotas', 'Cuotas', FALSE, TRUE, 210, 'tesoreria'),
    ('dinero_efectivo', 'Dinero en efectivo', FALSE, TRUE, 220, 'tesoreria'),
    ('subvenciones', 'Subvenciones', FALSE, TRUE, 230, 'tesoreria'),
    ('merchandising', 'Merchandising', FALSE, TRUE, 240, 'tesoreria'),
    ('creequip', 'Creequip', FALSE, TRUE, 300, 'animacion_pedagogica'),
    ('entorno_seguro', 'Entorno Seguro', FALSE, TRUE, 310, 'animacion_pedagogica'),
    ('actividades_pedagogicas', 'Actividades pedagógicas', FALSE, TRUE, 320, 'animacion_pedagogica'),
    ('participacion_infantil', 'Participación infantil', FALSE, TRUE, 330, 'animacion_pedagogica'),
    ('formacion_interna', 'Formación interna', FALSE, TRUE, 340, 'animacion_pedagogica'),
    ('accion_social', 'Acción social', FALSE, TRUE, 350, 'animacion_pedagogica'),
    ('biblioteca', 'Biblioteca', FALSE, TRUE, 360, 'animacion_pedagogica'),
    ('material_compras', 'Gestión de material y compras', FALSE, TRUE, 400, 'intendencia'),
    ('guias_verdes', 'Guías verdes', FALSE, TRUE, 410, 'intendencia');

INSERT IGNORE INTO permisos (codigo, descripcion) VALUES
    ('usuarios.ver', 'Ver a las familias y al comité, y elegir responsables'),
    ('usuarios.gestionar', 'Crear, editar y borrar usuarios y asignar cargos'),
    ('educandos.ver_propios', 'Ver solo los educandos vinculados'),
    ('educandos.ver_todos', 'Ver todos los educandos'),
    ('educandos.gestionar', 'Crear y editar educandos, incluida la baja'),
    ('eventos.ver', 'Ver el calendario de eventos'),
    ('eventos.gestionar', 'Crear, editar y borrar eventos'),
    ('asistencia.responder_propios', 'Responder asistencias y subir entregas de sus educandos'),
    ('asistencia.ver_todas', 'Ver las asistencias de todos los educandos'),
    ('asistencia.gestionar', 'Editar directamente la tabla de asistencias'),
    ('asistencia.corregir', 'Corregir la asistencia de un educando y adjuntar su circular en nombre de la familia'),
    ('documentos.ver_todos', 'Ver la documentación entregada de cualquier educando'),
    ('galeria.ver', 'Ver la galería de fotos'),
    ('galeria.subir', 'Subir y borrar fotos de la galería'),
    ('facturas.subir_propias', 'Subir y gestionar sus propias facturas'),
    ('facturas.ver_todas', 'Ver las facturas de todos'),
    ('facturas.cambiar_estado', 'Cambiar el estado de cualquier factura'),
    ('facturas.gestionar_todas', 'Editar y borrar las facturas de todos'),
    ('configuracion.gestionar', 'Cambiar la configuración del grupo y los catálogos'),
    ('roles.gestionar', 'Crear cargos y editar sus permisos'),
    ('copia.descargar', 'Descargar copias de seguridad'),
    ('conservacion.gestionar', 'Borrar para siempre a educandos dados de baja y los datos vencidos'),
    ('registro.ver', 'Consultar el registro de accesos'),
    ('documentos.subir_propios', 'Entregar la documentación de inscripción de sus educandos'),
    ('documentos.revisar', 'Revisar la documentación de inscripción, las circulares y las autorizaciones de ausencia'),
    ('inventario.gestionar', 'Gestionar el inventario de material y las listas de material'),
    -- E-54: los tutores no exportan.
    ('informes.exportar', 'Exportar e imprimir los listados de las pantallas'),
    -- E-62: reuniones. El tutor no tiene ninguno.
    ('reuniones.participar', 'Ver las reuniones, poner puntos, responder y votar'),
    ('reuniones.ver_pedagogicos', 'Ver y escribir los puntos pedagógicos de las reuniones'),
    ('reuniones.gestionar', 'Crear reuniones, editar sus apartados y ser encargado'),
    ('reuniones.revisar_actas', 'Revisar y archivar las actas de las reuniones'),
    ('reuniones.borrar', 'Borrar reuniones pasadas con sus puntos, sus tareas y sus actas');

-- El administrador tiene todos los permisos salvo los de tutor («sus» educandos), que
-- describen una relación y no una capacidad: con ellos vería el panel de tutor.
INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso)
SELECT 'administrador', codigo FROM permisos
WHERE codigo NOT IN ('educandos.ver_propios', 'asistencia.responder_propios', 'documentos.subir_propios');

INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES
    ('scouter', 'usuarios.ver'),
    ('scouter', 'educandos.ver_todos'),
    ('scouter', 'educandos.gestionar'),
    ('scouter', 'eventos.ver'),
    ('scouter', 'eventos.gestionar'),
    ('scouter', 'asistencia.ver_todas'),
    ('scouter', 'asistencia.corregir'),
    ('scouter', 'documentos.ver_todos'),
    ('scouter', 'galeria.ver'),
    ('scouter', 'galeria.subir'),
    ('scouter', 'facturas.subir_propias'),
    ('scouter', 'documentos.revisar'),
    ('scouter', 'inventario.gestionar'),
    ('scouter', 'informes.exportar'),
    ('tutor', 'educandos.ver_propios'),
    ('tutor', 'eventos.ver'),
    ('tutor', 'asistencia.responder_propios'),
    ('tutor', 'galeria.ver'),
    ('tutor', 'documentos.subir_propios'),
    ('comite', 'educandos.ver_propios'),
    ('comite', 'eventos.ver'),
    ('comite', 'asistencia.responder_propios'),
    ('comite', 'galeria.ver'),
    ('comite', 'documentos.subir_propios'),
    ('comite', 'informes.exportar'),
    ('scouter', 'reuniones.participar'),
    ('scouter', 'reuniones.ver_pedagogicos'),
    ('scouter', 'reuniones.gestionar'),
    ('comite', 'reuniones.participar'),
    ('actas', 'reuniones.revisar_actas');

-- E-29: la comisión Tesorería ve, edita y cambia el estado de todas las facturas (E-32).
-- Lo tiene cualquiera con un cargo de la comisión. Las demás comisiones no dan permisos.
INSERT IGNORE INTO comisiones_permisos (codigo_comision, codigo_permiso) VALUES
    ('tesoreria', 'facturas.ver_todas'),
    ('tesoreria', 'facturas.cambiar_estado'),
    ('tesoreria', 'facturas.gestionar_todas');
