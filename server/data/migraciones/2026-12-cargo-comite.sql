-- E-42: cargo básico «comité», para las familias que están en el comité del grupo.
-- Se puede ejecutar más de una vez.
-- Comité tiene los mismos permisos que un tutor y, a diferencia de él, puede sumar cargos
-- adicionales. Desde E-42 un tutor no puede tener cargos adicionales (validarRolesUsuario).

-- 1. El cargo nuevo.
INSERT IGNORE INTO roles (codigo, nombre, basico, activo, orden) VALUES
    ('comite', 'Comité', TRUE, TRUE, 35);

-- 2. Los mismos permisos que tenga ahora el tutor (por si se cambiaron en Configuración).
INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso)
    SELECT 'comite', codigo_permiso FROM roles_permisos WHERE codigo_rol = 'tutor';

-- 3. Los tutores que ya tienen algún cargo adicional pasan a comité, para que ninguno quede en
--    un estado que ya no se permite. Se conservan sus cargos adicionales.
INSERT IGNORE INTO usuarios_roles (id_usuario, codigo_rol)
    SELECT ur.id_usuario, 'comite'
    FROM usuarios_roles ur
    WHERE ur.codigo_rol = 'tutor'
      AND EXISTS (SELECT 1 FROM usuarios_roles otro
                  JOIN roles r ON r.codigo = otro.codigo_rol AND r.basico = 0
                  WHERE otro.id_usuario = ur.id_usuario);

DELETE ur FROM usuarios_roles ur
    JOIN usuarios_roles comite ON comite.id_usuario = ur.id_usuario AND comite.codigo_rol = 'comite'
    WHERE ur.codigo_rol = 'tutor';
