<?php

require_once __DIR__ . '/Evento.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../reuniones/ServicioReuniones.php';
require_once __DIR__ . '/../idioma/idioma.php';

// Avisos de cada usuario (E-19): lo que tiene pendiente o lo que le conviene saber, calculado
// en el momento a partir de los datos (no se guardan). Los muestra la aplicación y, si se
// permite, como notificación del dispositivo; E-53 los enviará también como avisos push desde
// el servidor, con esta misma clase.
//
// Cada aviso tiene un id estable (tipo y lo que lo provoca): el cliente lo usa para no notificar
// dos veces lo mismo. Los textos nombran el evento o el documento, nunca al educando: así se
// pueden mostrar en la pantalla bloqueada del teléfono sin enseñar datos de menores.
//
// Tipos y a quién llegan (por permiso, comprobado aquí):
// - plazo_abierto       familias: se puede responder a un evento y falta alguna respuesta.
// - plazo_cierra        familias: el plazo cierra en menos de un día y falta alguna respuesta.
// - falta_circular      familias: evento cercano con circular, asiste y no la ha entregado.
// - documento_corregir  familias: un monitor ha pedido corregir una circular, una autorización
//                       de ausencia o un documento de inscripción.
// - evento_sin_respuestas  responsable del evento: el plazo cierra pronto y faltan respuestas.
// - facturas_revisar    tesorería: hay facturas pendientes de revisar.
// - factura_pagada      quien sube facturas: una suya se ha pagado hace poco.
// - reunion_nueva       reuniones: hay una convocada y no ha dicho si irá.
// - reunion_proxima     reuniones: empieza en menos de un día.
// - tarea_nueva         reuniones: tiene una tarea pendiente.
// - tarea_vence         reuniones: una tarea suya vence pronto, o ya ha vencido.
// - acta_disponible     reuniones: se ha archivado un acta hace poco.
// Los de reuniones (E-71) no salen con el apartado apagado. No dicen de qué trata la tarea ni el
// punto: se ven en la pantalla bloqueada, y pueden ser pedagógicos o nombrar a un educando.
//
// Cada usuario elige en «Mis preferencias» cuáles quiere (tabla usuarios_avisos; sin fila,
// activado).
class Avisos
{
    public const PERMISOS = [
        'plazo_abierto' => 'asistencia.responder_propios',
        'plazo_cierra' => 'asistencia.responder_propios',
        'falta_circular' => 'asistencia.responder_propios',
        'documento_corregir' => 'asistencia.responder_propios',
        'evento_sin_respuestas' => 'asistencia.ver_todas',
        'facturas_revisar' => 'facturas.cambiar_estado',
        'factura_pagada' => 'facturas.subir_propias',
        'reunion_nueva' => 'reuniones.participar',
        'reunion_proxima' => 'reuniones.participar',
        'tarea_nueva' => 'reuniones.participar',
        'tarea_vence' => 'reuniones.participar',
        'acta_disponible' => 'reuniones.participar',
    ];

    // Solo los eventos que empiezan en estos días: con un plazo siempre abierto, avisar de
    // todo el año no sirve de nada.
    private const DIAS_EVENTOS = 30;
    // «Evento cercano» para la circular que falta.
    private const DIAS_CIRCULAR = 7;
    // Horas antes del cierre del plazo para avisar a la familia y al responsable.
    private const HORAS_CIERRE_FAMILIA = 24;
    private const HORAS_CIERRE_RESPONSABLE = 48;
    // Días que se sigue avisando de una factura pagada.
    private const DIAS_FACTURA_PAGADA = 14;
    // E-71: horas antes de una reunión, y de que venza una tarea, y días que se avisa de un acta.
    private const HORAS_REUNION = 24;
    private const HORAS_TAREA = 48;
    private const DIAS_ACTA = 14;

    private DateTimeImmutable $ahora;

    public function __construct(
        private PDO $db,
        private int $usuarioId,
        private array $permisos,
        ?DateTimeImmutable $ahora = null
    ) {
        $this->ahora = $ahora ?? new DateTimeImmutable();
    }

    // Tipos que puede recibir este usuario según sus permisos.
    public function tiposPosibles(): array
    {
        $conReuniones = ServicioReuniones::activas();
        return array_keys(array_filter(self::PERMISOS, fn(string $permiso) => in_array($permiso, $this->permisos, true)
            && ($conReuniones || $permiso !== 'reuniones.participar')));
    }

    // [tipo => activado] de los tipos posibles.
    public function preferencias(): array
    {
        $desactivados = [];
        try {
            $stmt = $this->db->prepare('SELECT tipo FROM usuarios_avisos WHERE id_usuario = ? AND activo = FALSE');
            $stmt->execute([$this->usuarioId]);
            $desactivados = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $error) {
            // Sin la tabla (migración sin ejecutar): todos activados.
            if ($error->getCode() !== '42S02') {
                throw $error;
            }
        }
        $preferencias = [];
        foreach ($this->tiposPosibles() as $tipo) {
            $preferencias[$tipo] = !in_array($tipo, $desactivados, true);
        }
        return $preferencias;
    }

    // Guarda la elección: [tipo => bool]. Los tipos que no puede recibir se ignoran.
    public function guardarPreferencias(array $elegidos): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO usuarios_avisos (id_usuario, tipo, activo) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE activo = ?'
        );
        foreach ($this->tiposPosibles() as $tipo) {
            $activo = (bool) ($elegidos[$tipo] ?? true);
            $stmt->execute([$this->usuarioId, $tipo, (int) $activo, (int) $activo]);
        }
    }

    // Avisos de los tipos activados, del más urgente (fecha más próxima) al menos.
    // Cada uno: id, tipo, titulo, texto, fecha (Y-m-d H:i:s o null), evento (id o null) y
    // destino (la vista que lo resuelve: agenda, educandos, facturas, reunion, actas o tareas).
    // Los de reuniones llevan también reunion (id).
    public function calcular(): array
    {
        $activos = array_keys(array_filter($this->preferencias()));
        $avisos = [];
        if (array_intersect($activos, ['plazo_abierto', 'plazo_cierra', 'falta_circular'])) {
            $avisos = array_merge($avisos, $this->avisosRespuestas($activos));
        }
        if (in_array('documento_corregir', $activos, true)) {
            $avisos = array_merge($avisos, $this->avisosCorregir());
        }
        if (in_array('evento_sin_respuestas', $activos, true)) {
            $avisos = array_merge($avisos, $this->avisosResponsable());
        }
        if (in_array('facturas_revisar', $activos, true)) {
            $avisos = array_merge($avisos, $this->avisosFacturasRevisar());
        }
        if (in_array('factura_pagada', $activos, true)) {
            $avisos = array_merge($avisos, $this->avisosFacturasPagadas());
        }
        if (array_intersect($activos, ['reunion_nueva', 'reunion_proxima', 'tarea_nueva', 'tarea_vence', 'acta_disponible'])) {
            $avisos = array_merge($avisos, $this->avisosReuniones($activos));
        }
        usort($avisos, fn(array $a, array $b) => [$a['fecha'] === null, $a['fecha']] <=> [$b['fecha'] === null, $b['fecha']]);
        return $avisos;
    }

    // ---------- Familias ----------

    // Eventos próximos con el plazo abierto, cada uno con los educandos del usuario que convoca
    // (id => estado y circular entregada).
    private function eventosAbiertosDeFamilia(): array
    {
        $educandos = $this->db->prepare(
            'SELECT educ.id, educ.naz FROM usuarios_educandos ue
             JOIN educandos educ ON educ.id = ue.id_educando
             WHERE ue.id_usuario = ? AND educ.fecha_baja IS NULL'
        );
        $educandos->execute([$this->usuarioId]);
        $secciones = [];
        foreach ($educandos->fetchAll() as $educando) {
            $secciones[(int) $educando['id']] = $this->seccion($educando['naz']);
        }
        if (!$secciones) {
            return [];
        }
        $eventos = [];
        $respuestas = $this->db->prepare(
            'SELECT id_educando, estado, archivo_entrega FROM educandos_asistencias WHERE id_evento = ?'
        );
        foreach ($this->eventosProximos() as $evento) {
            $ventana = Evento::ventanaRespuestas($this->db, (int) $evento['id']);
            if (!$ventana || !$ventana['abierta']) {
                continue;
            }
            $convocados = array_filter($secciones,
                fn(?string $seccion) => Evento::convocaA($evento['secciones'], [$seccion]));
            if (!$convocados) {
                continue;
            }
            $respuestas->execute([$evento['id']]);
            $porEducando = [];
            foreach ($respuestas->fetchAll() as $fila) {
                $porEducando[(int) $fila['id_educando']] = $fila;
            }
            $evento['hasta'] = $ventana['hasta'];
            $evento['educandos'] = [];
            foreach (array_keys($convocados) as $id) {
                $evento['educandos'][$id] = [
                    'estado' => $porEducando[$id]['estado'] ?? 'pendiente',
                    'entregada' => !empty($porEducando[$id]['archivo_entrega']),
                ];
            }
            $eventos[] = $evento;
        }
        return $eventos;
    }

    private function avisosRespuestas(array $activos): array
    {
        $avisos = [];
        $limiteCircular = $this->ahora->modify('+' . self::DIAS_CIRCULAR . ' days');
        foreach ($this->eventosAbiertosDeFamilia() as $evento) {
            $sinResponder = count(array_filter($evento['educandos'], fn(array $e) => $e['estado'] === 'pendiente'));
            $hasta = $evento['hasta'];
            if ($sinResponder) {
                $cierra = $hasta <= $this->ahora->modify('+' . self::HORAS_CIERRE_FAMILIA . ' hours');
                $tipo = $cierra ? 'plazo_cierra' : 'plazo_abierto';
                if (in_array($tipo, $activos, true)) {
                    $avisos[] = $this->aviso($tipo, $tipo . ':' . $evento['id'], [
                        'evento' => $evento['nombre'],
                        'n' => $sinResponder,
                        'fecha' => $this->fechaTexto($hasta),
                    ], $hasta, (int) $evento['id'], 'agenda');
                }
            }
            $sinCircular = count(array_filter($evento['educandos'], fn(array $e) => $e['estado'] === 'si' && !$e['entregada']));
            if ($evento['circular'] && $sinCircular && in_array('falta_circular', $activos, true)
                && new DateTimeImmutable($evento['fecha_inicio']) <= $limiteCircular) {
                $avisos[] = $this->aviso('falta_circular', 'falta_circular:' . $evento['id'], [
                    'evento' => $evento['nombre'],
                    'n' => $sinCircular,
                    'fecha' => $this->fechaTexto($hasta),
                ], $hasta, (int) $evento['id'], 'agenda');
            }
        }
        return $avisos;
    }

    // Circulares, autorizaciones de ausencia (de eventos que no han terminado) y documentos de
    // inscripción que un monitor ha marcado «a corregir».
    private function avisosCorregir(): array
    {
        $avisos = [];
        $circulares = $this->db->prepare(
            "SELECT e.id, e.nombre, e.fecha_inicio, ea.id_educando
             FROM educandos_asistencias ea
             JOIN eventos e ON e.id = ea.id_evento
             JOIN usuarios_educandos ue ON ue.id_educando = ea.id_educando AND ue.id_usuario = ?
             WHERE ea.estado_circular = 'corregir' AND ea.archivo_entrega IS NOT NULL AND e.fecha_fin > ?"
        );
        $circulares->execute([$this->usuarioId, $this->ahora->format('Y-m-d H:i:s')]);
        foreach ($circulares->fetchAll() as $fila) {
            $avisos[] = $this->aviso('documento_corregir', "documento_corregir:circular:{$fila['id']}:{$fila['id_educando']}", [
                'documento' => texto('avisos.documento_circular'),
                'evento' => $fila['nombre'],
            ], new DateTimeImmutable($fila['fecha_inicio']), (int) $fila['id'], 'agenda', 'texto_evento');
        }
        try {
            $ausencias = $this->db->prepare(
                "SELECT e.id, e.nombre, e.fecha_inicio, a.id_educando
                 FROM ausencias_evento a
                 JOIN eventos e ON e.id = a.id_evento
                 JOIN usuarios_educandos ue ON ue.id_educando = a.id_educando AND ue.id_usuario = ?
                 WHERE a.estado = 'corregir' AND e.fecha_fin > ?"
            );
            $ausencias->execute([$this->usuarioId, $this->ahora->format('Y-m-d H:i:s')]);
            foreach ($ausencias->fetchAll() as $fila) {
                $avisos[] = $this->aviso('documento_corregir', "documento_corregir:ausencia:{$fila['id']}:{$fila['id_educando']}", [
                    'documento' => texto('avisos.documento_ausencia'),
                    'evento' => $fila['nombre'],
                ], new DateTimeImmutable($fila['fecha_inicio']), (int) $fila['id'], 'agenda', 'texto_evento');
            }
        } catch (PDOException $error) {
            if ($error->getCode() !== '42S02') {
                throw $error;
            }
        }
        $documentos = $this->db->prepare(
            "SELECT d.id_educando, d.codigo_documento, b.nombre, d.revisado_en
             FROM documentos_educando d
             JOIN documentos_base b ON b.codigo = d.codigo_documento
             JOIN usuarios_educandos ue ON ue.id_educando = d.id_educando AND ue.id_usuario = ?
             JOIN educandos educ ON educ.id = d.id_educando AND educ.fecha_baja IS NULL
             WHERE d.estado = 'corregir'"
        );
        $documentos->execute([$this->usuarioId]);
        foreach ($documentos->fetchAll() as $fila) {
            $avisos[] = $this->aviso('documento_corregir',
                "documento_corregir:inscripcion:{$fila['id_educando']}:{$fila['codigo_documento']}",
                ['documento' => $fila['nombre']], null, null, 'educandos');
        }
        return $avisos;
    }

    // ---------- Monitores y tesorería ----------

    // Eventos de los que es responsable con el plazo a punto de cerrar y familias sin responder.
    private function avisosResponsable(): array
    {
        $avisos = [];
        $limite = $this->ahora->modify('+' . self::HORAS_CIERRE_RESPONSABLE . ' hours');
        $educandos = null;
        $respuestas = $this->db->prepare(
            "SELECT id_educando FROM educandos_asistencias WHERE id_evento = ? AND estado IN ('si', 'no')"
        );
        foreach ($this->eventosProximos($this->usuarioId) as $evento) {
            $ventana = Evento::ventanaRespuestas($this->db, (int) $evento['id']);
            if (!$ventana || !$ventana['abierta'] || $ventana['hasta'] > $limite) {
                continue;
            }
            if ($educandos === null) {
                $educandos = [];
                foreach ($this->db->query('SELECT id, naz FROM educandos WHERE fecha_baja IS NULL') as $fila) {
                    $educandos[(int) $fila['id']] = $this->seccion($fila['naz']);
                }
            }
            $respuestas->execute([$evento['id']]);
            $respondidos = array_flip(array_map('intval', $respuestas->fetchAll(PDO::FETCH_COLUMN)));
            $faltan = 0;
            foreach ($educandos as $id => $seccion) {
                if (!isset($respondidos[$id]) && Evento::convocaA($evento['secciones'], [$seccion])) {
                    $faltan++;
                }
            }
            if ($faltan) {
                $avisos[] = $this->aviso('evento_sin_respuestas', 'evento_sin_respuestas:' . $evento['id'], [
                    'evento' => $evento['nombre'],
                    'n' => $faltan,
                    'fecha' => $this->fechaTexto($ventana['hasta']),
                ], $ventana['hasta'], (int) $evento['id'], 'agenda');
            }
        }
        return $avisos;
    }

    // Un solo aviso con cuántas hay. El id lleva la última: cambia (y se vuelve a notificar)
    // cuando llega una nueva.
    private function avisosFacturasRevisar(): array
    {
        $fila = $this->db->query(
            "SELECT COUNT(*) AS n, MAX(id) AS ultima FROM facturas WHERE estado = 'pendiente'"
        )->fetch();
        $cuantas = (int) ($fila['n'] ?? 0);
        return $cuantas ? [$this->aviso('facturas_revisar', 'facturas_revisar:' . $fila['ultima'],
            ['n' => $cuantas], null, null, 'facturas')] : [];
    }

    private function avisosFacturasPagadas(): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, concepto, precio, estado_cambiado_en FROM facturas
             WHERE responsable_id = ? AND estado = 'pagada' AND estado_cambiado_en >= ?"
        );
        $stmt->execute([$this->usuarioId,
            $this->ahora->modify('-' . self::DIAS_FACTURA_PAGADA . ' days')->format('Y-m-d H:i:s')]);
        $avisos = [];
        foreach ($stmt->fetchAll() as $fila) {
            $concepto = trim((string) $fila['concepto']);
            // iconv y no mbstring: es la extensión que pide el servidor (docs/DEPENDENCIAS.md).
            if (iconv_strlen($concepto, 'UTF-8') > 60) {
                $concepto = iconv_substr($concepto, 0, 57, 'UTF-8') . '…';
            }
            $avisos[] = $this->aviso('factura_pagada', 'factura_pagada:' . $fila['id'], [
                'concepto' => $concepto,
                'importe' => importeTexto((float) $fila['precio']),
            ], null, null, 'facturas');
        }
        return $avisos;
    }

    // ---------- Reuniones (E-71) ----------

    private function avisosReuniones(array $activos): array
    {
        $repositorio = new RepositorioReuniones($this->db);
        $avisos = [];
        $poner = function (string $tipo, string $id, array $variables, ?string $fecha, string $destino, ?int $reunion,
            string $claveTexto = 'texto') use (&$avisos, $activos): void {
            if (in_array($tipo, $activos, true)) {
                $avisos[] = $this->aviso($tipo, $tipo . ':' . $id, $variables, $fecha === null ? null : new DateTimeImmutable($fecha),
                    null, $destino, $claveTexto) + ['reunion' => $reunion];
            }
        };
        $dentroDe = fn(int $horas) => $this->ahora->modify("+{$horas} hours")->format('Y-m-d H:i:s');
        $dia = fn(string $fecha) => (new DateTimeImmutable($fecha))->format('d/m');
        // Si se cambia la fecha, el id cambia y se vuelve a avisar.
        foreach ($repositorio->porCelebrar($this->usuarioId, $this->ahora->format('Y-m-d H:i:s')) as $reunion) {
            $id = $reunion['id'] . ':' . (new DateTimeImmutable($reunion['fecha']))->format('YmdHi');
            $variables = ['fecha' => $this->fechaTexto(new DateTimeImmutable($reunion['fecha'])), 'lugar' => (string) $reunion['lugar']];
            $clave = $reunion['lugar'] === null ? 'texto' : 'texto_lugar';
            if ($reunion['fecha'] <= $dentroDe(self::HORAS_REUNION)) {
                // Quien ha dicho que no va no necesita que se lo recuerden.
                if ($reunion['ira'] !== 0) {
                    $poner('reunion_proxima', $id, $variables, $reunion['fecha'], 'reunion', (int) $reunion['id'], $clave);
                }
            } elseif ($reunion['ira'] === null) {
                $poner('reunion_nueva', $id, $variables, $reunion['fecha'], 'reunion', (int) $reunion['id'], $clave);
            }
        }
        $verPedagogicos = in_array('reuniones.ver_pedagogicos', $this->permisos, true);
        $hoy = $this->ahora->format('Y-m-d');
        $fechas = array_column($repositorio->reunionesActivas(), 'fecha', 'id');
        foreach ($repositorio->tareasPendientesDe($this->usuarioId, $verPedagogicos) as $tarea) {
            // Sin fecha, es para la próxima reunión.
            $vence = $tarea['fecha_limite'] ?? (isset($fechas[$tarea['destino']]) ? substr($fechas[$tarea['destino']], 0, 10) : null);
            if ($vence !== null && $vence <= substr($dentroDe(self::HORAS_TAREA), 0, 10)) {
                $poner('tarea_vence', $tarea['id'] . ':' . $vence, ['fecha' => $dia($vence)], $vence, 'tareas', null,
                    $vence < $hoy ? 'texto_vencida' : 'texto');
            } else {
                $poner('tarea_nueva', (string) $tarea['id'], ['fecha' => $vence === null ? '' : $dia($vence)], $vence, 'tareas', null,
                    $vence === null ? 'texto_proxima' : 'texto');
            }
        }
        foreach ($repositorio->actasDesde($this->ahora->modify('-' . self::DIAS_ACTA . ' days')->format('Y-m-d H:i:s')) as $acta) {
            $poner('acta_disponible', (string) $acta['id'], ['fecha' => $dia($acta['fecha'])], null, 'actas', (int) $acta['id_reunion']);
        }
        return $avisos;
    }

    // ---------- Comunes ----------

    // Eventos que no han terminado y empiezan en los próximos días (de un responsable, si se
    // indica), con sus secciones convocadas.
    private function eventosProximos(?int $responsable = null): array
    {
        $sql = 'SELECT id, nombre, fecha_inicio, fecha_fin, circular FROM eventos
                WHERE fecha_fin > ? AND fecha_inicio <= ?';
        $valores = [
            $this->ahora->format('Y-m-d H:i:s'),
            $this->ahora->modify('+' . self::DIAS_EVENTOS . ' days')->format('Y-m-d H:i:s'),
        ];
        if ($responsable !== null) {
            $sql .= ' AND id_responsable = ?';
            $valores[] = $responsable;
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY fecha_inicio');
        $stmt->execute($valores);
        $eventos = $stmt->fetchAll();
        if (!$eventos) {
            return [];
        }
        $convocatorias = Evento::convocatoriasDeTodos($this->db);
        foreach ($eventos as &$evento) {
            $evento['secciones'] = $convocatorias[(int) $evento['id']] ?? [];
            $evento['circular'] = (bool) $evento['circular'];
        }
        return $eventos;
    }

    private function seccion(?string $nacimiento): ?string
    {
        static $catalogo = null;
        if ($catalogo === null) {
            try {
                $catalogo = $this->db->query(
                    'SELECT codigo, edad_minima, edad_maxima FROM secciones WHERE activo = 1 ORDER BY orden, nombre'
                )->fetchAll();
            } catch (PDOException) {
                $catalogo = false;
            }
        }
        return $catalogo === false
            ? seccionDeEducando($nacimiento, $this->ahora)
            : seccionDeEducandoConCatalogo($nacimiento, $catalogo, $this->ahora);
    }

    private function fechaTexto(DateTimeImmutable $fecha): string
    {
        return texto('avisos.fecha', ['fecha' => $fecha->format('d/m'), 'hora' => $fecha->format('H:i')]);
    }

    // Textos en avisos.<tipo>.titulo y avisos.<tipo>.<claveTexto>.
    private function aviso(string $tipo, string $id, array $variables, ?DateTimeImmutable $fecha,
        ?int $evento, string $destino, string $claveTexto = 'texto'): array
    {
        return [
            'id' => $id,
            'tipo' => $tipo,
            'titulo' => texto("avisos.{$tipo}.titulo", $variables),
            'texto' => texto("avisos.{$tipo}.{$claveTexto}", $variables),
            'fecha' => $fecha?->format('Y-m-d H:i:s'),
            'evento' => $evento,
            'destino' => $destino,
        ];
    }
}
