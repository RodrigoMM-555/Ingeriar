-- E-63: apartados predeterminados de las reuniones, solo si no hay ninguno. La comisión se
-- enlaza si existe.
INSERT INTO reuniones_apartados (nombre, comision, orden)
SELECT d.nombre, c.codigo, d.orden
FROM (
    SELECT 'Secretaría' AS nombre, 'secretaria' AS comision, 10 AS orden
    UNION ALL SELECT 'Tesorería', 'tesoreria', 20
    UNION ALL SELECT 'Animación pedagógica', 'animacion_pedagogica', 30
    UNION ALL SELECT 'Intendencia', 'intendencia', 40
    UNION ALL SELECT 'Campamentos', NULL, 50
    UNION ALL SELECT 'Secciones', NULL, 60
    UNION ALL SELECT 'Otros', NULL, 70
) d
LEFT JOIN comisiones c ON c.codigo = d.comision
WHERE NOT EXISTS (SELECT 1 FROM reuniones_apartados)
ORDER BY d.orden;
