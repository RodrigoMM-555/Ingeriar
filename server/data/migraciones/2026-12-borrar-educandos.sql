-- E-86: «conservacion.gestionar» permite también borrar para siempre a un educando dado de baja sin
-- esperar al plazo. No cambia quién lo tiene, solo su descripción. Se puede ejecutar más de una vez.

UPDATE permisos SET descripcion = 'Borrar para siempre a educandos dados de baja y los datos vencidos'
WHERE codigo = 'conservacion.gestionar';
