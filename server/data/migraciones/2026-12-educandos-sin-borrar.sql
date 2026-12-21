-- E-38: los educandos ya no se borran desde su tabla, solo se dan de baja (educandos.gestionar).
-- El borrado definitivo es el de los datos vencidos (conservacion.gestionar), así que el permiso
-- educandos.borrar deja de usarse. Se puede ejecutar más de una vez.
DELETE FROM roles_permisos WHERE codigo_permiso = 'educandos.borrar';
DELETE FROM permisos WHERE codigo = 'educandos.borrar';
