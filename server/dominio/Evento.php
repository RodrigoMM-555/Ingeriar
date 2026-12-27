<?php

require_once __DIR__ . '/Modelo.php';
require_once __DIR__ . '/Educando.php';
require_once __DIR__ . '/../idioma/idioma.php';

// Evento del calendario (tabla eventos) y sus convocatorias por sección (eventos_secciones).
class Evento extends Modelo
{
    protected const TABLA = 'eventos';
    protected const COLUMNAS = [
        'nombre' => 'nombre',
        'fecha_inicio' => 'fechaInicio',
        'fecha_fin' => 'fechaFin',
        'id_responsable' => 'idResponsable',
        'lugar' => 'lugar',
        'municipio' => 'municipio',
        'provincia' => 'provincia',
        'comunidad' => 'comunidad',
        'tipo' => 'tipo',
        'circular' => 'circular',
        'apertura_dias' => 'aperturaDias',
        'cierre_horas' => 'cierreHoras',
    ];

    public string $nombre = '';
    public string $fechaInicio = '';
    public string $fechaFin = '';
    public ?int $idResponsable = null;
    public ?string $lugar = null;
    public ?string $municipio = null;
    public ?string $provincia = null;
    public ?string $comunidad = null;
    public string $tipo = '';
    public bool $circular = false;
    public ?int $aperturaDias = null;
    public ?int $cierreHoras = null;

    // Secciones convocadas de todos los eventos: [id_evento => [sección, …]].
    // Una sola consulta en lugar de una por evento.
    public static function convocatoriasDeTodos(PDO $db): array
    {
        $convocatorias = [];
        foreach ($db->query('SELECT id_evento, seccion FROM eventos_secciones ORDER BY seccion') as $fila) {
            $convocatorias[(int) $fila['id_evento']][] = $fila['seccion'];
        }
        return $convocatorias;
    }

    // ¿Convoca a alguna de estas secciones? Un evento sin secciones convoca a todas.
    public static function convocaA(array $convocadas, array $secciones): bool
    {
        return !$convocadas || (bool) array_intersect($convocadas, $secciones);
    }

    // Plazo en que las familias pueden responder y entregar la circular (E-18). Usa los días y
    // horas del evento o, si no tiene, los de su tipo: se abre «apertura» días antes del
    // inicio (sin valor, siempre abierto) y se cierra «cierre» horas antes del inicio (sin
    // valor, cuando termina el evento). Devuelve null si el evento no existe.
    public static function ventanaRespuestas(PDO $db, int $eventoId): ?array
    {
        try {
            $stmt = $db->prepare(
                'SELECT e.fecha_inicio, e.fecha_fin,
                        COALESCE(e.apertura_dias, t.apertura_dias) AS apertura,
                        COALESCE(e.cierre_horas, t.cierre_horas) AS cierre
                 FROM eventos e LEFT JOIN tipos_evento t ON t.codigo = e.tipo
                 WHERE e.id = ?'
            );
            $stmt->execute([$eventoId]);
        } catch (PDOException) {
            // Base sin la migración de E-18: abierto hasta que termina.
            $stmt = $db->prepare('SELECT fecha_inicio, fecha_fin, NULL AS apertura, NULL AS cierre FROM eventos WHERE id = ?');
            $stmt->execute([$eventoId]);
        }
        $fila = $stmt->fetch();
        if (!$fila) {
            return null;
        }
        return self::calcularVentana($fila);
    }

    // E-93: ¿pueden responder ahora las familias? De todos los eventos, en una sola consulta: [id => bool].
    public static function respuestasAbiertas(PDO $db): array
    {
        $abiertas = [];
        foreach ($db->query(
            'SELECT e.id, e.fecha_inicio, e.fecha_fin,
                    COALESCE(e.apertura_dias, t.apertura_dias) AS apertura,
                    COALESCE(e.cierre_horas, t.cierre_horas) AS cierre
             FROM eventos e LEFT JOIN tipos_evento t ON t.codigo = e.tipo'
        ) as $fila) {
            $abiertas[(int) $fila['id']] = self::calcularVentana($fila)['abierta'];
        }
        return $abiertas;
    }

    private static function calcularVentana(array $fila): array
    {
        $inicio = new DateTimeImmutable($fila['fecha_inicio']);
        $desde = $fila['apertura'] === null ? null : $inicio->modify('-' . (int) $fila['apertura'] . ' days');
        $hasta = $fila['cierre'] === null
            ? new DateTimeImmutable($fila['fecha_fin'])
            : $inicio->modify('-' . (int) $fila['cierre'] . ' hours');
        $ahora = new DateTimeImmutable();
        return [
            'desde' => $desde,
            'hasta' => $hasta,
            'abierta' => ($desde === null || $ahora >= $desde) && $ahora <= $hasta,
        ];
    }

    // Mensaje para quien intenta responder fuera de plazo (o null si está abierto).
    public static function motivoVentanaCerrada(?array $ventana): ?string
    {
        if ($ventana === null) {
            return texto('errores.comun.evento_no_existe');
        }
        if ($ventana['abierta']) {
            return null;
        }
        $ahora = new DateTimeImmutable();
        return $ventana['desde'] !== null && $ahora < $ventana['desde']
            ? texto('errores.evento.se_abren', [
                'fecha' => $ventana['desde']->format('d/m/Y'),
                'hora' => $ventana['desde']->format('H:i'),
            ])
            : texto('errores.evento.plazo_terminado', [
                'fecha' => $ventana['hasta']->format('d/m/Y'),
                'hora' => $ventana['hasta']->format('H:i'),
            ]);
    }

    // Lo que se perdería al borrarlo (E-93): respuestas, circulares y autorizaciones de ausencia.
    // Sus fotos no cuentan: se quedan en la galería (E-41).
    public static function contenido(PDO $db, int $eventoId): array
    {
        $contar = function (string $sql) use ($db, $eventoId): int {
            $stmt = $db->prepare($sql);
            $stmt->execute([$eventoId]);
            return (int) $stmt->fetchColumn();
        };
        return [
            'respuestas' => $contar("SELECT COUNT(*) FROM educandos_asistencias WHERE id_evento = ? AND estado <> 'pendiente'"),
            'circulares' => $contar('SELECT COUNT(archivo_entrega) FROM educandos_asistencias WHERE id_evento = ?'),
            'ausencias' => $contar('SELECT COUNT(*) FROM ausencias_evento WHERE id_evento = ?'),
        ];
    }

    // Borra el evento con las respuestas, circulares y ausencias que tenga (E-93). En la base, todo
    // o nada; los archivos, después de confirmarlo. Devuelve cuántos archivos ha borrado.
    public static function eliminar(PDO $db, int $eventoId): int
    {
        $stmt = $db->prepare(
            'SELECT archivo_entrega FROM educandos_asistencias WHERE id_evento = ? AND archivo_entrega IS NOT NULL
             UNION SELECT archivo FROM ausencias_evento WHERE id_evento = ?'
        );
        $stmt->execute([$eventoId, $eventoId]);
        $archivos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $db->beginTransaction();
        try {
            // Explícito, porque en bases creadas con el instalador antiguo no hay borrado en cascada.
            foreach (['ausencias_evento', 'educandos_asistencias', 'eventos_secciones'] as $tabla) {
                $db->prepare("DELETE FROM {$tabla} WHERE id_evento = ?")->execute([$eventoId]);
            }
            $db->prepare('DELETE FROM eventos WHERE id = ?')->execute([$eventoId]);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return Educando::borrarArchivos($archivos);
    }
}
