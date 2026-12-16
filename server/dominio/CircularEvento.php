<?php

require_once __DIR__ . '/CircularPdf.php';

// Circular de un evento prerrellenada para un educando (E-28): reúne los datos del evento, del
// educando y de su tutor y los coloca en los campos de la plantilla según su archivo de
// correspondencia (server/data/plantillas/<código>.campos.json).
class CircularEvento
{
    // Datos que se pueden poner en la circular: ['evento.nombre' => '…', …]. Los que faltan
    // quedan vacíos. El tutor es quien descarga si es tutor del educando; si no (un monitor),
    // el primer tutor vinculado al educando (decisión del usuario, 2026-12-16).
    public static function datos(PDO $db, int $eventoId, int $educandoId, int $usuarioId): array
    {
        $fecha = fn(?string $valor): string => $valor ? date('d/m/Y', strtotime($valor)) : '';
        $nombreCompleto = fn(?array $fila): string => $fila ? trim($fila['nombre'] . ' ' . $fila['apellidos']) : '';

        $stmt = $db->prepare(
            'SELECT e.nombre, e.fecha_inicio, e.fecha_fin, e.lugar, e.municipio, e.provincia,
                    u.nombre AS responsable_nombre, u.apellidos AS responsable_apellidos
             FROM eventos e LEFT JOIN usuarios u ON u.id = e.id_responsable
             WHERE e.id = ?'
        );
        $stmt->execute([$eventoId]);
        $evento = $stmt->fetch() ?: [];

        $stmt = $db->prepare('SELECT nombre, apellidos, DNI, naz FROM educandos WHERE id = ?');
        $stmt->execute([$educandoId]);
        $educando = $stmt->fetch() ?: null;

        // Primero quien descarga (si es su tutor) y, si no, el vínculo más antiguo.
        $stmt = $db->prepare(
            'SELECT u.nombre, u.apellidos, u.DNI, u.direccion, u.municipio, u.provincia, ue.relacion
             FROM usuarios_educandos ue JOIN usuarios u ON u.id = ue.id_usuario
             WHERE ue.id_educando = ?
             ORDER BY ue.id_usuario = ? DESC, ue.id
             LIMIT 1'
        );
        $stmt->execute([$educandoId, $usuarioId]);
        $tutor = $stmt->fetch() ?: null;

        // Un educando mayor de edad se autoriza a sí mismo con la circular de menores: tiene su
        // propia cuenta vinculada a su ficha, sin relación, y firma como si fuera su tutor. Su
        // nombre y su DNI se toman de la ficha, que siempre los tiene. La edad se cuenta el día
        // en que empieza el evento.
        if ($tutor && $educando && $tutor['relacion'] === null && $educando['naz']) {
            $diaEvento = new DateTime(substr((string) ($evento['fecha_inicio'] ?? 'now'), 0, 10) ?: 'now');
            if ((new DateTime($educando['naz']))->diff($diaEvento)->y >= 18) {
                $tutor['nombre'] = $educando['nombre'];
                $tutor['apellidos'] = $educando['apellidos'];
                $tutor['DNI'] = $educando['DNI'];
            }
        }

        $configuracion = json_decode((string) @file_get_contents(__DIR__ . '/../data/config.php'), true) ?: [];

        return [
            'evento.nombre' => (string) ($evento['nombre'] ?? ''),
            'evento.fecha_inicio' => $fecha($evento['fecha_inicio'] ?? null),
            'evento.fecha_fin' => $fecha($evento['fecha_fin'] ?? null),
            'evento.lugar' => (string) ($evento['lugar'] ?? ''),
            'evento.municipio' => (string) ($evento['municipio'] ?? ''),
            'evento.provincia' => (string) ($evento['provincia'] ?? ''),
            'evento.responsable' => trim(($evento['responsable_nombre'] ?? '') . ' ' . ($evento['responsable_apellidos'] ?? '')),
            'grupo.nombre' => (string) ($configuracion['nombre_grupo'] ?? ''),
            'educando.nombre_completo' => $nombreCompleto($educando),
            'educando.dni' => (string) ($educando['DNI'] ?? ''),
            'educando.fecha_nacimiento' => $fecha($educando['naz'] ?? null),
            'tutor.nombre_completo' => $nombreCompleto($tutor),
            'tutor.dni' => (string) ($tutor['DNI'] ?? ''),
            'tutor.direccion' => (string) ($tutor['direccion'] ?? ''),
            'tutor.municipio' => (string) ($tutor['municipio'] ?? ''),
            'tutor.provincia' => (string) ($tutor['provincia'] ?? ''),
            'tutor.relacion' => (string) ($tutor['relacion'] ?? ''),
        ];
    }

    // Correspondencia de una plantilla: [campo del PDF => dato], o [] si no tiene archivo.
    public static function correspondencia(string $codigo): array
    {
        if (!preg_match('/^[a-z0-9_]+$/', $codigo)) {
            return [];
        }
        $ruta = __DIR__ . '/../data/plantillas/' . $codigo . '.campos.json';
        $contenido = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
        return is_array($contenido['campos'] ?? null) ? $contenido['campos'] : [];
    }

    // Valores para CircularPdf::rellenar(): texto en los campos de texto y true en las casillas
    // («dato=valor») cuyo dato vale eso.
    public static function valores(array $correspondencia, array $datos): array
    {
        $valores = [];
        foreach ($correspondencia as $campo => $dato) {
            if (str_contains((string) $dato, '=')) {
                [$clave, $esperado] = explode('=', (string) $dato, 2);
                $valores[(string) $campo] = ($datos[$clave] ?? '') === $esperado;
            } else {
                $valores[(string) $campo] = (string) ($datos[$dato] ?? '');
            }
        }
        return $valores;
    }

    // La plantilla rellena. Los campos de la correspondencia que el PDF no tiene se anotan en
    // el registro de errores de PHP (la plantilla ha cambiado) y no impiden la descarga.
    public static function rellenar(string $pdf, string $codigo, array $datos): string
    {
        $relleno = CircularPdf::rellenar($pdf, self::valores(self::correspondencia($codigo), $datos));
        if (CircularPdf::$camposNoEncontrados) {
            error_log('Ingeriar: la plantilla «' . $codigo . '» no tiene los campos '
                . implode(', ', CircularPdf::$camposNoEncontrados));
        }
        return $relleno;
    }
}
