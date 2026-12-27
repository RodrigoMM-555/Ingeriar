<?php

// Reglas de las reuniones (E-62 a E-67 y E-72). El SQL está en RepositorioReuniones y el dibujo del
// acta, en ActaPdf.

require_once __DIR__ . '/../data/configuracion.php';
require_once __DIR__ . '/../data/almacenamiento.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/ErrorReunion.php';
require_once __DIR__ . '/RepositorioReuniones.php';
require_once __DIR__ . '/Directo.php';

class ServicioReuniones
{
    private const MAXIMO_EXPLICACION = 5000;
    private const MAXIMO_RESPUESTA = 2000;
    private const MAXIMO_ACTA = 10000;
    // E-69: archivos y enlaces por punto, y opciones de una encuesta.
    private const MAXIMO_ADJUNTOS = 10;
    private const MAXIMO_OPCIONES = 10;
    // Tipo real del archivo → extensiones que puede llevar. La primera es la que se guarda.
    private const FORMATOS_ADJUNTO = [
        'application/pdf' => ['pdf'],
        'image/jpeg' => ['jpg', 'jpeg', 'jfif'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
    ];

    public function __construct(private RepositorioReuniones $repositorio, private array $usuario)
    {
        if (Directo::activo()) {
            $repositorio->alConfirmar = $this->avisarCambios(...);
        }
    }

    // Interruptor de Configuración, apagado de fábrica.
    public static function activas(): bool
    {
        return (leerConfiguracion()['reuniones_activas'] ?? false) === true;
    }

    private function puede(string $permiso): bool
    {
        return in_array($permiso, $this->usuario['permisos'], true);
    }

    private function verPedagogicos(): bool
    {
        return $this->puede('reuniones.ver_pedagogicos');
    }

    private function nombreUsuario(): string
    {
        return trim($this->usuario['nombre'] . ' ' . $this->usuario['apellidos']);
    }

    // ---------- Lectura ----------

    // La reunión pedida (en cualquier estado) o, sin id, la que está en curso o la más próxima.
    public function pantallaReunion(?int $id): array
    {
        $activas = $this->repositorio->reunionesActivas();
        $id ??= isset($activas[0]) ? (int) $activas[0]['id'] : null;
        $reunion = $id === null ? null
            : ($this->repositorio->reunion($id) ?? throw new ErrorReunion('no_existe', 404));
        $idReunion = $reunion['id'] ?? null;
        $ver = $this->verPedagogicos();
        $puntos = $idReunion === null ? [] : $this->repositorio->puntosDeReunion((int) $idReunion, $ver);
        $espera = $this->repositorio->puntosEnEspera($ver);
        // E-81: cada tarea por revisar es un punto más, en su propia lista.
        $deTareas = $this->repositorio->puntosDeTareas($idReunion === null ? null : (int) $idReunion, $ver);
        $todos = array_values(array_unique(array_column([...$puntos, ...$espera, ...$deTareas], 'id')));
        // Desde que empieza, las respuestas de sus puntos son las que había en ese momento.
        $empezada = $reunion !== null && $reunion['estado'] !== 'abierta';
        $filas = $this->repositorio->respuestas($empezada ? array_column($espera, 'id') : $todos, $ver);
        if ($empezada) {
            // Uno movido puede estar ahora en espera: allí, las suyas; aquí, las de esta reunión.
            $deReunion = $this->repositorio->respuestasAlEmpezar((int) $idReunion, $ver);
        }
        $recorridos = [];
        foreach ($this->repositorio->recorridos(array_values(array_unique(array_column([...$puntos, ...$espera], 'id'))), $ver) as $paso) {
            $recorridos[$paso['id_punto']][] = ['id' => $paso['id'], 'fecha' => $paso['fecha'],
                'estado' => $paso['estado'], 'movido' => (bool) $paso['movido']];
        }
        $asistencia = $idReunion === null ? [] : $this->repositorio->asistencia((int) $idReunion);
        $yo = $this->miPapel($reunion, $asistencia);
        $tareas = [];
        foreach ($this->repositorio->tareasDePuntos(array_values(array_unique(array_column([...$puntos, ...$espera], 'id'))), $ver) as $tarea) {
            $tareas[$tarea['id_punto']][] = $this->prepararTarea($tarea, $idReunion, $yo['puede_tareas']);
        }
        $adjuntos = [];
        foreach ($this->repositorio->adjuntosDePuntos($todos, $ver) as $adjunto) {
            $adjuntos[$adjunto['id_punto']][] = array_diff_key($adjunto, ['id_punto' => 0]);
        }
        $encuestas = $idReunion === null ? [] : $this->encuestasDe((int) $idReunion);
        $revisadas = array_column($this->repositorio->tareasPorRevisar($idReunion === null ? null : (int) $idReunion, $ver),
            null, 'id_punto_revision');
        // E-80: las que se han puesto en esta reunión al revisar otras van con la que se revisa.
        $dePunto = array_column($revisadas, 'id_punto_revision', 'id');
        foreach ($idReunion === null ? [] : $this->repositorio->tareasDeRevision((int) $idReunion, $ver) as $tarea) {
            if (isset($dePunto[$tarea['id_anterior']])) {
                $tareas[$dePunto[$tarea['id_anterior']]][] = $this->prepararTarea($tarea, $idReunion, $yo['puede_tareas']);
            }
        }
        $preparar = function (array $puntos, array $filas) use ($recorridos, $tareas, $adjuntos, $encuestas): array {
            $respuestas = $this->agruparRespuestas($filas);
            return array_map(fn($punto) => $this->prepararPunto($punto,
                $respuestas[$punto['id']] ?? [], $recorridos[$punto['id']] ?? [], $tareas[$punto['id']] ?? [],
                $adjuntos[$punto['id']] ?? [], $encuestas[$punto['id']] ?? []), $puntos);
        };
        return [
            'reunion' => $reunion === null ? null : [
                'id' => $reunion['id'], 'fecha' => $reunion['fecha'], 'lugar' => $reunion['lugar'],
                'estado' => $reunion['estado'], 'encargado' => $reunion['encargado'], 'version' => $this->version($reunion),
                // E-68: su ronda venció y solo queda el acta.
                'contenido_borrado' => (bool) $reunion['contenido_borrado'],
            ],
            // E-74: para pasar de una a otra con las flechas.
            'proxima' => isset($activas[0]) ? (int) $activas[0]['id'] : null,
        ] + $this->vecinas($idReunion === null ? null : (int) $idReunion, $activas !== []) + [
            // E-67: la última acta archivada, y las que esperan a quien las revisa.
            'acta' => $idReunion === null ? null : $this->repositorio->ultimaActa((int) $idReunion),
            'por_revisar' => $this->puede('reuniones.revisar_actas') ? $this->repositorio->reunionesPorRevisar() : [],
            'yo' => $yo,
            'otras' => array_values(array_filter($activas, fn($otra) => $otra['id'] !== $idReunion)),
            'asistencia' => array_map(fn($aviso) => [
                'nombre' => $aviso['nombre'],
                'ira' => $aviso['ira'] === null ? null : (bool) $aviso['ira'],
                'propio' => $this->esPropio($aviso['id_usuario']),
                'papel' => $aviso['papel'],
                'asistio' => (bool) $aviso['asistio'],
            ], $asistencia),
            'tareas' => array_map(fn($punto) => ['tarea' => $this->prepararTarea($revisadas[$punto['id']], $idReunion, $yo['puede_tareas']),
                    'tachado' => in_array($revisadas[$punto['id']]['resultado'], ['hecha', 'no_hace_falta'], true)] + $punto,
                $preparar(array_values(array_filter($deTareas, fn($punto) => isset($revisadas[$punto['id']]))), $deReunion ?? $filas)),
            'puntos' => $preparar($puntos, $deReunion ?? $filas),
            'espera' => $preparar($espera, $filas),
            'apartados' => $this->repositorio->apartados($idReunion === null ? null : (int) $idReunion),
            'comisiones' => $this->puede('reuniones.gestionar') ? $this->repositorio->comisiones() : [],
        ];
    }

    // La anterior y la siguiente por fecha, o null. Sin ninguna por celebrar, después de la última va
    // la pantalla sin reunión, con los puntos en espera: ['id' => null].
    private function vecinas(?int $id, bool $hayActivas): array
    {
        $lista = $this->repositorio->reuniones();
        if (!$hayActivas) {
            $lista[] = ['id' => null];
        }
        $sitio = array_search($id, array_column($lista, 'id'), true);
        return ['anterior' => $lista[$sitio - 1] ?? null, 'siguiente' => $lista[$sitio + 1] ?? null];
    }

    // La versión que cuenta para quien pregunta: la común no sube con lo pedagógico.
    private function version(array $reunion): int
    {
        return (int) $reunion[$this->verPedagogicos() ? 'version' : 'version_comun'];
    }

    // E-65: qué es y qué puede hacer quien pregunta en la reunión en curso.
    private function miPapel(?array $reunion, array $asistencia): array
    {
        $enCurso = ($reunion['estado'] ?? null) === 'en_curso';
        $papel = null;
        foreach ($asistencia as $fila) {
            if ($this->esPropio($fila['id_usuario'])) {
                $papel = $fila['papel'];
            }
        }
        $encargado = $enCurso && $this->esPropio($reunion['id_encargado']);
        $escribe = $enCurso && self::escribeActa($papel, $encargado, $asistencia);
        $revisa = $this->puede('reuniones.revisar_actas');
        return [
            'papel' => $papel,
            'encargado' => $encargado,
            'puede_acta' => $enCurso && $this->puedeTomarActa((int) $reunion['id'], $papel),
            // E-67: terminada, la corrige quien revisa las actas hasta que se archiva.
            'escribe_acta' => $escribe || ($revisa && ($reunion['estado'] ?? null) === 'por_revisar'),
            'puede_archivar' => $revisa && $this->verPedagogicos() && ($reunion['estado'] ?? null) === 'por_revisar',
            'puede_borrar' => $this->puede('reuniones.borrar') && in_array($reunion['estado'] ?? null, ['por_revisar', 'archivada'], true),
            'puede_reabrir' => $revisa && $this->verPedagogicos() && ($reunion['estado'] ?? null) === 'archivada'
                && !$reunion['contenido_borrado'],
            // E-66: crear tareas y revisarlas.
            'puede_tareas' => $encargado || $escribe,
            'participa' => $enCurso && ($encargado || in_array($papel, ['acta', 'participante'], true)),
        ];
    }

    // Quien tiene el permiso de las actas y, mientras nadie con él la esté tomando, un monitor.
    private function puedeTomarActa(int $idReunion, ?string $papel): bool
    {
        return $papel === 'acta' || $this->puede('reuniones.revisar_actas')
            || ($this->puede('reuniones.gestionar') && !$this->repositorio->actaCubierta($idReunion));
    }

    // Quien toma el acta o, si no la toma nadie, el encargado.
    // La misma regla, para todos a la vez, está en escriben().
    private static function escribeActa(?string $papel, bool $encargado, array $asistencia): bool
    {
        return $papel === 'acta' || ($encargado && !in_array('acta', array_column($asistencia, 'papel'), true));
    }

    // ---------- En directo (E-72) ----------

    // Pase para entrar en el servidor en directo. Ahí va lo que puede hacer: no lo decide él.
    public function directo(int $id): array
    {
        $reunion = $this->repositorio->reunion($id) ?? throw new ErrorReunion('no_existe', 404);
        if (!Directo::activo() || !in_array($reunion['estado'], ['abierta', 'en_curso'], true)) {
            return ['activo' => false];
        }
        return ['activo' => true, 'url' => Directo::url(), 'pase' => Directo::firmar('pase', [
            'usuario' => (int) $this->usuario['id'],
            'nombre' => $this->nombreUsuario(),
            'ver' => $this->verPedagogicos(),
        ] + $this->situacion($reunion))];
    }

    // Lo que tiene que saber el servidor en directo de una reunión.
    private function situacion(array $reunion): array
    {
        return [
            'reunion' => (int) $reunion['id'],
            'version' => (int) $reunion['version'],
            'version_comun' => (int) $reunion['version_comun'],
            'estado' => $reunion['estado'],
            'escriben' => $this->escriben($reunion),
        ];
    }

    // Identificadores de quienes pueden escribir el acta ahora.
    private function escriben(array $reunion): array
    {
        if ($reunion['estado'] !== 'en_curso') {
            return [];
        }
        $toman = array_filter($this->repositorio->asistencia((int) $reunion['id']), fn($fila) => $fila['papel'] === 'acta');
        $ids = $toman ? array_column($toman, 'id_usuario') : [$reunion['id_encargado']];
        return array_values(array_map('intval', array_filter($ids)));
    }

    // Después de confirmar: así, quien reciba el aviso ya puede leer lo nuevo.
    private function avisarCambios(array $cambios): void
    {
        foreach ($cambios as $id => $cambio) {
            $reunion = $this->repositorio->reunion($id);
            Directo::avisar(['tipo' => 'cambio'] + $cambio + ($reunion !== null ? $this->situacion($reunion)
                : ['reunion' => $id, 'version' => 0, 'version_comun' => 0, 'estado' => 'borrada', 'escriben' => []]));
        }
    }

    // Que el servidor en directo guarde ya lo último que se ha escrito, antes de algo que cambia
    // quién puede escribir.
    private function vaciarDirecto(int $id): void
    {
        Directo::avisar(['tipo' => 'vaciar', 'reunion' => $id], 5);
    }

    // Para el servidor en directo. Sin reunión, solo si el punto es pedagógico.
    public function puntoEnDirecto(int $id, ?int $idReunion): array
    {
        $ver = $this->verPedagogicos();
        $punto = ($idReunion === null ? $this->repositorio->punto($id, $ver) : $this->repositorio->puntoEnReunion($id, $idReunion, $ver))
            ?? throw new ErrorReunion('punto_no_existe', 404);
        return ['pedagogico' => (bool) $punto['pedagogico'],
            'acta' => $punto['acta'] ?? '', 'acta_revision' => (int) $punto['acta_revision'],
            'conclusion' => $punto['conclusion'] ?? '', 'conclusion_revision' => (int) $punto['conclusion_revision']];
    }

    private function agruparRespuestas(array $filas): array
    {
        $respuestas = [];
        foreach ($filas as $respuesta) {
            $respuestas[$respuesta['id_punto']][] = [
                'nombre' => $respuesta['nombre'],
                'texto' => $respuesta['texto'],
                'propia' => $this->esPropio($respuesta['id_usuario']),
            ];
        }
        return $respuestas;
    }

    // Lo que preguntan las pantallas cada pocos segundos: solo lee una fila.
    public function cambios(int $id): array
    {
        $reunion = $this->repositorio->reunion($id) ?? throw new ErrorReunion('no_existe', 404);
        return ['version' => $this->version($reunion), 'estado' => $reunion['estado']];
    }

    private function esPropio(?int $idUsuario): bool
    {
        return $idUsuario !== null && $idUsuario === (int) $this->usuario['id'];
    }

    private function prepararPunto(array $punto, array $respuestas, array $recorrido, array $tareas,
        array $adjuntos, array $encuestas): array
    {
        // El de una tarea sale de ella: no se edita, ni se mueve, ni se borra. Solo se le añaden archivos.
        $deTarea = $punto['id_tarea'] !== null;
        if ($deTarea) {
            $punto['movido'] = $punto['improvisado'] = false;
        }
        $punto['puede_adjuntar'] = $this->puedeEditar($punto);
        $punto['puede_editar'] = $punto['puede_adjuntar'] && !$deTarea;
        $punto['puede_borrar'] = $punto['puede_editar'] && !$tareas && !$encuestas && self::sePuedeBorrar($punto, $recorrido);
        $punto['tareas'] = $tareas;
        $punto['adjuntos'] = $adjuntos;
        $punto['encuestas'] = $encuestas;
        $punto['recorrido'] = $recorrido;
        $punto['puede_responder'] = self::sinEmpezar($punto);
        $punto['respuestas'] = $respuestas;
        foreach (['pedagogico', 'tachado', 'movido', 'improvisado'] as $campo) {
            $punto[$campo] = (bool) $punto[$campo];
        }
        unset($punto['id_autor'], $punto['estado_reunion'], $punto['id_encargado'], $punto['id_tarea']);
        return $punto;
    }

    // Antes de la reunión, su autor o quien las gestiona; en curso, su autor o el encargado.
    private function puedeEditar(array $punto): bool
    {
        $autor = $this->esPropio($punto['id_autor']);
        return self::sinEmpezar($punto)
            ? $autor || $this->puede('reuniones.gestionar')
            : $punto['estado_reunion'] === 'en_curso' && !$punto['movido'] && ($autor || $this->esPropio($punto['id_encargado']));
    }

    // Lo que ya ha estado en una reunión empezada no se borra, salvo uno improvisado en la que
    // está en curso y sin nada escrito.
    private static function sePuedeBorrar(array $punto, array $recorrido): bool
    {
        $empezadas = array_filter($recorrido, fn($paso) => $paso['estado'] !== 'abierta');
        return !$empezadas || (count($empezadas) === 1 && $punto['estado_reunion'] === 'en_curso'
            && $punto['improvisado'] && $punto['acta'] === null && $punto['conclusion'] === null);
    }

    // En espera o en una reunión que no ha empezado.
    private static function sinEmpezar(array $punto): bool
    {
        return in_array($punto['estado_reunion'], [null, 'abierta'], true);
    }

    public function calendario(): array
    {
        return $this->repositorio->reuniones();
    }

    // ---------- Archivos de Puntos y Actas (E-67) ----------

    private static function busqueda(mixed $texto): string
    {
        // Lo que no sea UTF-8 no se puede buscar.
        return is_string($texto) && preg_match('//u', $texto) ? substr(trim($texto), 0, 200) : '';
    }

    // Reuniones ya ordenadas, en grupos: [['ronda' => año en que empieza, 'reuniones' => […]], …].
    private static function porRondas(array $reuniones): array
    {
        $rondas = [];
        foreach ($reuniones as $reunion) {
            $rondas[anoDeRonda($reunion['fecha'])][] = $reunion;
        }
        return array_map(fn($ano, $suyas) => ['ronda' => $ano, 'reuniones' => $suyas], array_keys($rondas), $rondas);
    }

    public function archivoPuntos(mixed $busqueda): array
    {
        return self::porRondas($this->repositorio->reunionesConPuntos(self::busqueda($busqueda), $this->verPedagogicos()));
    }

    // ¿Toca la versión completa? Sin decir cuál, la de quien pregunta. null = no existe para quien pregunta: la
    // completa, si no ve lo pedagógico.
    private function esCompleta(mixed $version): ?bool
    {
        $completa = $version === null ? $this->verPedagogicos() : $version === 'monitores';
        return ($completa && !$this->verPedagogicos()) || !in_array($version, [null, 'monitores', 'comite'], true) ? null : $completa;
    }

    // E-77: la hoja de los puntos de una reunión, con la forma de contenidoActa(). Si ya ha empezado, tal como
    // estaban en ese momento.
    public function hojaPuntos(int $id, mixed $version): array
    {
        $completa = $this->esCompleta($version);
        $reunion = $this->repositorio->reunion($id);
        if ($completa === null || $reunion === null || $reunion['contenido_borrado']) {
            throw new ErrorReunion('no_existe', 404);
        }
        $empezada = $reunion['estado'] !== 'abierta';
        $puntos = $empezada ? $this->repositorio->puntosAlEmpezar($id, $completa) : $this->repositorio->puntosDeReunion($id, $completa);
        $respuestas = $this->agruparRespuestas($empezada ? $this->repositorio->respuestasAlEmpezar($id, $completa)
            : $this->repositorio->respuestas(array_column($puntos, 'id'), $completa));
        $apartados = [];
        foreach ($puntos as $punto) {
            $apartados[$punto['apartado_nombre'] ?? ''][] = self::puntoDeHoja($punto, [$punto['autor'],
                $punto['pedagogico'] ? texto('reuniones.pedagogico') : null], $respuestas[$punto['id']] ?? []);
        }
        $deTareas = $empezada ? $this->repositorio->puntosAlEmpezar($id, $completa, true) : $this->repositorio->puntosDeTareas($id, $completa);
        if (!$empezada) {
            $respuestas = $this->agruparRespuestas($this->repositorio->respuestas(array_column($deTareas, 'id'), $completa));
        }
        $revisadas = array_column($this->repositorio->tareasPorRevisar($id, $completa), null, 'id_punto_revision');
        $tareas = [];
        foreach ($deTareas as $punto) {
            if (isset($revisadas[$punto['id']])) {
                $tareas[] = self::puntoDeHoja($punto, [...self::detalleDeTarea($revisadas[$punto['id']]),
                    $punto['pedagogico'] ? texto('reuniones.pedagogico') : null], $respuestas[$punto['id']] ?? []);
            }
        }
        return self::hoja('reuniones.pdf_titulo_puntos', $reunion, [...$puntos, ...$deTareas], $completa, [], $apartados,
            [texto('reuniones.tareas_por_revisar'), $tareas]);
    }

    // Se crea al pedirlo y no se guarda.
    public function pdfPuntos(int $id, mixed $version): array
    {
        $hoja = $this->hojaPuntos($id, $version);
        self::cargarPdf();
        return ['contenido' => ActaPdf::crear($hoja),
            'nombre' => 'puntos-' . substr($this->repositorio->reunion($id)['fecha'], 0, 10) . '.pdf'];
    }

    private static function cargarPdf(): void
    {
        $libreria = dirname(__DIR__, 2) . '/vendor/setasign/fpdf/fpdf.php';
        if (!is_file($libreria)) {
            throw new ErrorReunion('sin_libreria_pdf', 503);
        }
        require_once $libreria;
        require_once __DIR__ . '/ActaPdf.php';
    }

    private static function paraQuien(array $tarea): string
    {
        return texto('reuniones.tarea_para', ['nombres' => implode(', ', array_column($tarea['para'], 'nombre'))]);
    }

    private static function detalleDeTarea(array $tarea): array
    {
        return [self::paraQuien($tarea), texto('reuniones.tarea_de', ['punto' => $tarea['punto_titulo']])];
    }

    // [título, detalle, bloques, pedagógico]. $mas: los bloques que van después de las respuestas.
    private static function puntoDeHoja(array $punto, array $detalle, array $respuestas, array $mas = []): array
    {
        $bloques = [[null, $punto['explicacion']], [texto('reuniones.respuestas'), implode("\n", array_map(
            fn($respuesta) => $respuesta['nombre'] . ': ' . $respuesta['texto'], $respuestas))], ...$mas];
        return [$punto['titulo'], implode(' · ', array_filter($detalle)),
            array_values(array_filter($bloques, fn($bloque) => (string) $bloque[1] !== '')), (bool) $punto['pedagogico']];
    }

    // Lo que se ve en la aplicación y se dibuja en el PDF. $tareas: [título del apartado, puntos], el primero si hay.
    private static function hoja(string $titulo, array $reunion, array $puntos, bool $completa, array $datos, array $apartados,
        array $tareas): array
    {
        $fecha = new DateTimeImmutable($reunion['fecha']);
        return [
            'grupo' => (string) (leerConfiguracion()['nombre_grupo'] ?? ''),
            'titulo' => texto($titulo, ['fecha' => $fecha->format('d/m/Y')]),
            'aviso' => $completa && array_filter($puntos, fn($punto) => $punto['pedagogico']) ? texto('reuniones.pdf_aviso') : null,
            'datos' => [[texto('reuniones.fecha_hora'), $fecha->format('d/m/Y, H:i')],
                [texto('reuniones.lugar'), $reunion['lugar'] ?? texto('reuniones.sin_lugar')], ...$datos],
            'apartados' => [...($tareas[1] ? [$tareas] : []), ...array_map(fn($nombre, $suyos) => [(string) $nombre === '' ? texto('reuniones.sin_apartado') : (string) $nombre, $suyos],
                array_keys($apartados), $apartados)],
        ];
    }

    public function archivoActas(mixed $busqueda): array
    {
        $reuniones = [];
        foreach ($this->repositorio->actas(self::busqueda($busqueda), $this->verPedagogicos()) as $fila) {
            $reuniones[$fila['id']] ??= ['id' => $fila['id'], 'fecha' => $fila['fecha'], 'lugar' => $fila['lugar'],
                'corrigiendo' => $fila['estado'] === 'por_revisar',
                'contenido_borrado' => (bool) $fila['contenido_borrado'], 'versiones' => []];
            $reuniones[$fila['id']]['versiones'][] = ['id' => $fila['acta'], 'numero' => $fila['numero'],
                'fecha' => $fila['archivada_en'], 'por' => $fila['archivada_por_nombre']];
        }
        $sinArchivar = $this->repositorio->reunionesPorRevisar();
        $revisa = $this->puede('reuniones.revisar_actas');
        // E-94: a quien no las revisa también se le dice que esas reuniones aún no tienen el acta archivada.
        return ['rondas' => self::porRondas(array_values($reuniones)),
            'por_revisar' => $revisa ? $sinArchivar : [], 'en_revision' => $revisa ? [] : $sinArchivar];
    }

    // Quien archiva da por bueno el acta completa: tiene que poder verla.
    private function exigirVerlaEntera(): void
    {
        if (!$this->verPedagogicos()) {
            throw new ErrorReunion('archivar_pedagogicos', 403);
        }
    }

    // Crea los dos PDF y cierra la reunión. Cada vez que se archiva es una versión nueva.
    public function archivarActa(int $id): void
    {
        $this->exigirVerlaEntera();
        self::cargarPdf();
        $creados = [];
        try {
            $this->repositorio->enTransaccion(function () use ($id, &$creados): void {
                $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
                if ($reunion['estado'] !== 'por_revisar') {
                    throw new ErrorReunion('no_por_revisar', 409);
                }
                $carpeta = rondaActual(new DateTimeImmutable($reunion['fecha']));
                // El acta es del grupo: va en su idioma, no en el de quien la archiva.
                establecerIdioma(idiomaGrupo());
                $contenidos = [];
                foreach ([true, false] as $completa) {
                    $contenido = $this->contenidoActa($reunion, $completa);
                    $contenidos[] = json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                    $creados[] = guardarContenidoEn('reuniones', $carpeta, 'acta-' . bin2hex(random_bytes(16)) . '.pdf',
                        ActaPdf::crear($contenido));
                }
                establecerIdioma(null);
                $this->repositorio->archivarActa($id, $this->nombreUsuario(), $creados, $contenidos);
                $this->repositorio->marcarCambio($id);
            });
        } catch (Throwable $error) {
            establecerIdioma(null);
            foreach ($creados as $archivo) {
                borrarDeAlmacen('reuniones', $archivo);
            }
            throw $error;
        }
    }

    public function reabrirActa(int $id): void
    {
        $this->exigirVerlaEntera();
        $this->repositorio->enTransaccion(function () use ($id): void {
            $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
            if ($reunion['estado'] !== 'archivada') {
                throw new ErrorReunion('no_archivada', 409);
            }
            // E-68: sin sus puntos, la versión nueva saldría vacía.
            if ($reunion['contenido_borrado']) {
                throw new ErrorReunion('contenido_borrado', 409);
            }
            $this->repositorio->reabrirActa($id);
            $this->repositorio->marcarCambio($id);
        });
    }

    // Archivo y nombre para descargar. Sin decir versión, la de quien pregunta. La completa, para quien no
    // ve lo pedagógico, no existe; y los dos archivos se llaman igual, para no decir que hay otro.
    public function archivoActa(int $id, mixed $version): array
    {
        $completa = $this->esCompleta($version);
        $acta = $this->repositorio->acta($id);
        $ruta = $acta === null || $completa === null
            ? null : rutaEnAlmacen('reuniones', $acta[$completa ? 'archivo_monitores' : 'archivo_comite']);
        return $ruta === null ? throw new ErrorReunion('acta_no_existe', 404)
            : ['ruta' => $ruta, 'nombre' => 'acta-' . substr($acta['fecha'], 0, 10) . '.pdf'];
    }

    // E-77: lo que dice un acta archivada, para verla en la aplicación. En las archivadas antes de E-77 no se
    // guardó: la última se puede volver a componer mientras la reunión siga cerrada y entera; si no, null.
    public function hojaActa(int $id, mixed $version): array
    {
        $completa = $this->esCompleta($version);
        $acta = $this->repositorio->acta($id);
        if ($completa === null || $acta === null) {
            throw new ErrorReunion('acta_no_existe', 404);
        }
        $guardado = $acta[$completa ? 'contenido_monitores' : 'contenido_comite'];
        if ($guardado !== null) {
            return ['hoja' => json_decode($guardado, true)];
        }
        $idReunion = (int) $acta['id_reunion'];
        $sirve = $acta['estado'] === 'archivada' && !$acta['contenido_borrado'] && (int) $this->repositorio->ultimaActa($idReunion) === $id;
        return ['hoja' => $sirve ? $this->contenidoActa($this->repositorio->reunion($idReunion), $completa) : null];
    }

    // Lo que sale en el acta. Con $completa = false todo se lee como si preguntara el comité: lo
    // pedagógico no llega hasta aquí.
    private function contenidoActa(array $reunion, bool $completa): array
    {
        $id = (int) $reunion['id'];
        $fecha = fn(string $valor, string $formato = 'd/m/Y') => (new DateTimeImmutable($valor))->format($formato);
        $limite = fn(?string $dia) => $dia === null ? texto('reuniones.limite_proxima') : texto('reuniones.limite_fecha', ['fecha' => $fecha($dia)]);
        $asistencia = $this->repositorio->asistencia($id);
        $nombres = fn(callable $filtro) => implode(', ', array_column(array_filter($asistencia, $filtro), 'nombre')) ?: texto('reuniones.pdf_nadie');
        $puntos = $this->repositorio->puntosDeReunion($id, $completa);
        $respuestas = $this->agruparRespuestas($this->repositorio->respuestasAlEmpezar($id, $completa));
        $creadas = [];
        foreach ($this->repositorio->tareasDePuntos(array_column($puntos, 'id'), $completa) as $tarea) {
            // Las que salen de una revisión van con ella (E-80).
            if ((int) $tarea['id_origen'] === $id && $tarea['id_anterior'] === null) {
                $creadas[$tarea['id_punto']][] = '- ' . $tarea['texto'] . ' (' . self::paraQuien($tarea) . ')';
            }
        }
        $revisadas = array_filter(array_column($this->repositorio->tareasPorRevisar($id, $completa), null, 'id_punto_revision'),
            fn($tarea) => $tarea['revision'] !== null);
        $deTareas = array_values(array_filter($this->repositorio->puntosDeTareas($id, $completa), fn($punto) => isset($revisadas[$punto['id']])));
        $dePunto = array_column($revisadas, 'id_punto_revision', 'id');
        foreach ($this->repositorio->tareasDeRevision($id, $completa) as $tarea) {
            if (isset($dePunto[$tarea['id_anterior']])) {
                $creadas[$dePunto[$tarea['id_anterior']]][] = '- ' . $tarea['texto'] . ' (' . self::paraQuien($tarea) . ')';
            }
        }
        $adjuntos = [];
        foreach ($this->repositorio->adjuntosDePuntos(array_column([...$puntos, ...$deTareas], 'id'), $completa) as $adjunto) {
            $adjuntos[$adjunto['id_punto']][] = '- ' . $adjunto['nombre'] . ($adjunto['enlace'] === null ? '' : ': ' . $adjunto['enlace']);
        }
        $encuestas = [];
        foreach ($this->repositorio->encuestas($id, $completa) as $encuesta) {
            $encuestas[$encuesta['id_punto']][] = self::encuestaDeActa($encuesta);
        }
        $bloques = fn(array $punto) => [
            [texto('reuniones.acta'), $punto['acta']],
            [texto('reuniones.conclusion'), $punto['conclusion']],
            [texto('reuniones.encuestas'), implode("\n", $encuestas[$punto['id']] ?? [])],
            [texto('reuniones.adjuntos'), implode("\n", $adjuntos[$punto['id']] ?? [])],
            [texto('reuniones.tareas'), implode("\n", $creadas[$punto['id']] ?? [])],
        ];
        $apartados = [];
        foreach ($puntos as $punto) {
            $detalle = [$punto['autor'], $punto['pedagogico'] ? texto('reuniones.pedagogico') : null,
                $punto['improvisado'] ? texto('reuniones.improvisado') : null, $punto['tachado'] ? texto('reuniones.tratado') : null,
                $punto['movido'] ? texto('reuniones.pdf_movido') : null];
            $apartados[$punto['apartado_nombre'] ?? ''][] = self::puntoDeHoja($punto, $detalle, $respuestas[$punto['id']] ?? [], $bloques($punto));
        }
        $tareas = [];
        foreach ($deTareas as $punto) {
            $tarea = $revisadas[$punto['id']];
            $tareas[] = self::puntoDeHoja($punto, [...self::detalleDeTarea($tarea), texto('reuniones.tarea_' . $tarea['resultado']),
                $tarea['resultado'] === 'pendiente' ? $limite($tarea['nueva_fecha']) : null,
                $punto['pedagogico'] ? texto('reuniones.pedagogico') : null],
                $respuestas[$punto['id']] ?? [], [[null, $tarea['nota']], ...$bloques($punto)]);
        }
        return self::hoja('reuniones.pdf_titulo', $reunion, [...$puntos, ...$deTareas], $completa, [
            [texto('reuniones.papel_encargado'), $reunion['encargado'] ?? texto('reuniones.pdf_nadie')],
            [texto('reuniones.pdf_toman_acta'), $nombres(fn($persona) => $persona['papel'] === 'acta')],
            [texto('reuniones.asistencia'), $nombres(fn($persona) => (bool) $persona['asistio'])],
        ], $apartados, [texto('reuniones.pdf_tareas'), $tareas]);
    }

    // ---------- Reuniones ----------

    // E-73: con qué empieza una reunión nueva. Con un día elegido en el calendario, ese a la hora
    // habitual; si no, el próximo día habitual en el que no haya ya una reunión.
    public function propuesta(mixed $dia): array
    {
        $configuracion = leerConfiguracion();
        $hora = (string) $configuracion['reuniones_hora'];
        $ahora = new DateTimeImmutable();
        $elegido = is_string($dia) ? DateTimeImmutable::createFromFormat('!Y-m-d', $dia) : false;
        if ($elegido && $elegido->format('Y-m-d') === $dia && $elegido >= $ahora->setTime(0, 0)) {
            $fecha = $dia . 'T' . $hora;
        } else {
            $ocupados = array_map(fn($reunion) => substr($reunion['fecha'], 0, 10), $this->repositorio->reuniones());
            $faltan = ((int) $configuracion['reuniones_dia'] - (int) $ahora->format('N') + 7) % 7;
            $candidato = $ahora->modify("+{$faltan} days")->setTime(...array_map('intval', explode(':', $hora)));
            while ($candidato <= $ahora || in_array($candidato->format('Y-m-d'), $ocupados, true)) {
                $candidato = $candidato->modify('+7 days');
            }
            $fecha = $candidato->format('Y-m-d\TH:i');
        }
        return ['fecha' => $fecha, 'lugar' => (string) $configuracion['reuniones_lugar'],
            'hay_espera' => $this->repositorio->puntosEnEspera($this->verPedagogicos()) !== []];
    }

    public function guardarReunion(?int $id, array $datos): int
    {
        $lugar = $this->textoOpcional($datos['lugar'] ?? null, 150, 'lugar');
        $fecha = is_string($datos['fecha'] ?? null)
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $datos['fecha']) : false;
        // Comparar con lo escrito descarta días que no existen (31 de febrero).
        if (!$fecha || $fecha->format('Y-m-d\TH:i') !== $datos['fecha']) {
            throw new ErrorReunion('fecha');
        }
        $texto = $fecha->format('Y-m-d H:i:s');
        return $this->repositorio->enTransaccion(function () use ($id, $fecha, $texto, $lugar): int {
            // Los puntos primero, como siempre: al cambiar las reuniones, las tareas pueden ir a otra.
            $this->repositorio->bloquearPuntos();
            $actual = $id === null ? null : $this->reunionAbierta($id);
            // Una reunión que ya ha pasado se puede editar sin cambiarle la fecha.
            if ($fecha < new DateTimeImmutable('today') && $texto !== ($actual['fecha'] ?? null)) {
                throw new ErrorReunion('fecha_pasada');
            }
            if ($id !== null) {
                $this->repositorio->editarReunion($id, $texto, $lugar);
                $this->repositorio->marcarCambioEnActivas();
                return $id;
            }
            $nueva = $this->repositorio->crearReunion($texto, $lugar, (int) $this->usuario['id'], $this->nombreUsuario());
            $this->repositorio->meterPuntosEnEspera($nueva);
            $this->repositorio->marcarCambioEnActivas();
            return $nueva;
        });
    }

    public function anularReunion(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->repositorio->bloquearPuntos();
            $this->reunionAbierta($id);
            $this->repositorio->borrarReunion($id);
            $this->repositorio->marcarCambioEnActivas();
        });
    }

    // E-75: una reunión ya terminada, con todo lo suyo. No se puede deshacer: queda en el registro.
    public function borrarReunion(int $id): void
    {
        [$reunion, $archivos] = $this->repositorio->enTransaccion(function () use ($id): array {
            $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
            if (!in_array($reunion['estado'], ['por_revisar', 'archivada'], true)) {
                throw new ErrorReunion('no_terminada', 409);
            }
            $archivos = $this->repositorio->borrarTerminada($id);
            $this->repositorio->marcarCambioEnActivas();
            return [$reunion, $archivos];
        });
        foreach ($archivos as $archivo) {
            borrarDeAlmacen('reuniones', $archivo);
        }
        $this->repositorio->registrar($this->usuario, 'borrar', 'reunion del ' . $reunion['fecha']);
    }

    // La reunión, bloqueada, si existe y no ha empezado.
    private function reunionAbierta(int $id): array
    {
        $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
        if ($reunion['estado'] !== 'abierta') {
            throw new ErrorReunion('no_abierta', 409);
        }
        return $reunion;
    }

    // ---------- Apartados ----------

    // E-75: los que salen siempre se cambian desde Configuración; los de una reunión, desde ella.
    private function exigirApartados(?int $idReunion): void
    {
        if (!$this->puede($idReunion === null ? 'configuracion.gestionar' : 'reuniones.gestionar')) {
            throw new ErrorReunion('apartados_base', 403);
        }
    }

    public function apartadosBase(): array
    {
        return ['apartados' => $this->repositorio->apartados(null), 'comisiones' => $this->repositorio->comisiones()];
    }

    // Quita uno de los de siempre de una reunión que no ha empezado, o lo vuelve a poner. Sus puntos lo
    // conservan: mientras esté quitado, en esa reunión salen sin apartado.
    public function quitarApartado(int $id, int $idReunion, bool $quitar): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $idReunion, $quitar): void {
            $this->reunionAbierta($idReunion);
            $apartado = $this->repositorio->apartado($id);
            if ($apartado === null || $apartado['reunion'] !== null) {
                throw new ErrorReunion('apartado_no_existe', 404);
            }
            $this->repositorio->quitarApartado($id, $idReunion, $quitar);
            $this->repositorio->marcarCambio($idReunion);
        });
    }

    public function guardarApartado(?int $id, array $datos): int
    {
        $nombre = $this->textoObligatorio($datos['nombre'] ?? null, 100, 'apartado_nombre');
        $comision = $this->textoOpcional($datos['comision'] ?? null, 50, 'comision');
        if ($comision !== null && !$this->repositorio->existeComision($comision)) {
            throw new ErrorReunion('comision');
        }
        $idReunion = ControladorReuniones::id($datos, 'reunion');
        return $this->repositorio->enTransaccion(function () use ($id, $nombre, $comision, $idReunion): int {
            if ($id === null) {
                $this->exigirApartados($idReunion);
                if ($idReunion !== null) {
                    $this->reunionAbierta($idReunion);
                }
                $this->repositorio->marcarCambioEnActivas();
                return $this->repositorio->crearApartado($nombre, $comision, $idReunion);
            }
            // Un apartado no cambia de reunión: solo su nombre y su comisión.
            $this->apartadoEditable($id);
            $this->repositorio->conservarApartadoEnTerminadas($id);
            $this->repositorio->editarApartado($id, $nombre, $comision);
            $this->repositorio->marcarCambioEnActivas();
            return $id;
        });
    }

    public function ordenarApartados(array $ids): void
    {
        $this->repositorio->enTransaccion(function () use ($ids): void {
            $actuales = array_map('intval', array_column($this->repositorio->apartados(null), 'id'));
            $ids = array_map(fn($id) => is_scalar($id) ? (int) $id : 0, array_values($ids));
            $ordenados = $ids;
            sort($ordenados);
            sort($actuales);
            // Tiene que venir la lista entera: si otra persona la ha cambiado, se vuelve a cargar.
            if ($ordenados !== $actuales) {
                throw new ErrorReunion('apartados_cambiados', 409);
            }
            $this->repositorio->conservarApartadoEnTerminadas(null);
            foreach ($ids as $posicion => $id) {
                $this->repositorio->ordenarApartado($id, ($posicion + 1) * 10);
            }
            $this->repositorio->marcarCambioEnActivas();
        });
    }

    public function borrarApartado(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->apartadoEditable($id);
            $this->repositorio->conservarApartadoEnTerminadas($id);
            $this->repositorio->borrarApartado($id);
            $this->repositorio->marcarCambioEnActivas();
        });
    }

    // Los de una reunión solo se tocan mientras está abierta; los de siempre, con su permiso.
    private function apartadoEditable(int $id): void
    {
        $apartado = $this->repositorio->apartado($id) ?? throw new ErrorReunion('apartado_no_existe', 404);
        $this->exigirApartados($apartado['reunion'] === null ? null : (int) $apartado['reunion']);
        if ($apartado['reunion'] !== null) {
            $this->reunionAbierta((int) $apartado['reunion']);
        }
    }

    // ---------- Puntos ----------

    public function guardarPunto(?int $id, array $datos): int
    {
        $punto = [
            'titulo' => $this->textoObligatorio($datos['titulo'] ?? null, 150, 'titulo'),
            'explicacion' => $this->textoOpcional($datos['explicacion'] ?? null, self::MAXIMO_EXPLICACION, 'explicacion'),
            'apartado' => ControladorReuniones::id($datos, 'apartado'),
            'pedagogico' => ($datos['pedagogico'] ?? false) === true,
        ];
        $destino = ControladorReuniones::id($datos, 'reunion');
        $revision = $datos['revision'] ?? null;
        if ($punto['pedagogico'] && !$this->verPedagogicos()) {
            throw new ErrorReunion('pedagogico', 403);
        }
        return $this->repositorio->enTransaccion(function () use ($id, $punto, $destino, $revision): int {
            $actual = $id === null ? null : $this->puntoEditable($id);
            self::exigirSinTarea($actual);
            $antes = isset($actual['reunion']) ? (int) $actual['reunion'] : null;
            $enCurso = $this->destinoDePunto($destino, $antes, $actual['estado_reunion'] ?? null);
            if ($actual !== null) {
                // Otra persona lo ha cambiado mientras tanto: se devuelve lo suyo, sin guardar.
                if ($revision !== null && $revision !== (int) $actual['revision']) {
                    throw new ErrorReunion('punto_cambiado', 409, ['actual' => ['titulo' => $actual['titulo'],
                        'explicacion' => $actual['explicacion'], 'revision' => (int) $actual['revision']]]);
                }
                // Quitar lo de pedagógico enseñaría lo que ya se haya hablado de él.
                if ($actual['pedagogico'] && !$punto['pedagogico'] && $this->empezadas($id)) {
                    throw new ErrorReunion('pedagogico_tratado', 409);
                }
            }
            if ($punto['apartado'] !== null) {
                $apartado = $this->repositorio->apartado($punto['apartado'])
                    ?? throw new ErrorReunion('apartado_no_existe');
                if ($apartado['reunion'] !== null && (int) $apartado['reunion'] !== $destino) {
                    throw new ErrorReunion('apartado_de_otra');
                }
            }
            if ($actual === null) {
                $id = $this->repositorio->crearPunto($punto, (int) $this->usuario['id'], $this->nombreUsuario());
            } else {
                $this->repositorio->editarPunto($id, $punto);
            }
            $this->repositorio->recolocarPunto($id, $antes, $destino);
            if ($enCurso && $antes !== $destino) {
                $this->repositorio->copiarRespuestas($destino, $id);
            }
            $oculto = $punto['pedagogico'] && ($actual === null || $actual['pedagogico']);
            foreach (array_unique(array_filter([$antes, $destino])) as $idReunion) {
                $this->repositorio->marcarCambio($idReunion, $oculto, null,
                    $actual !== null && (bool) $actual['pedagogico'] !== $punto['pedagogico'] ? $id : null);
            }
            // Sus tareas pueden estar por revisar en otra reunión.
            if ($actual !== null && !$oculto && $this->repositorio->tareasDePuntos([$id], true)) {
                $this->repositorio->marcarCambioEnActivas();
            }
            return $id;
        });
    }

    // Comprueba que el punto puede ir (o quedarse) en $destino. Devuelve si está en curso: ahí
    // entran puntos improvisados, de quien participa, pero no se sacan (para eso está moverlos).
    private function destinoDePunto(?int $destino, ?int $antes, ?string $estadoAntes): bool
    {
        if ($estadoAntes === 'en_curso' && $destino !== $antes) {
            throw new ErrorReunion('punto_en_curso', 409);
        }
        if ($destino === null) {
            return false;
        }
        $reunion = $this->repositorio->reunion($destino, true) ?? throw new ErrorReunion('no_existe', 404);
        if ($reunion['estado'] === 'abierta') {
            return false;
        }
        if ($reunion['estado'] !== 'en_curso') {
            throw new ErrorReunion('no_abierta', 409);
        }
        if ($destino !== $antes && !$this->miPapel($reunion, $this->repositorio->asistencia($destino))['participa']) {
            throw new ErrorReunion('no_participas', 403);
        }
        return true;
    }

    // Reuniones ya empezadas por las que ha pasado un punto (el permiso ya está comprobado).
    private function empezadas(int $id): array
    {
        return array_filter($this->repositorio->recorridos([$id], true), fn($paso) => $paso['estado'] !== 'abierta');
    }

    public function borrarPunto(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $punto = $this->puntoEditable($id);
            self::exigirSinTarea($punto);
            if (!self::sePuedeBorrar($punto, $this->empezadas($id)) || $this->repositorio->tareasDePuntos([$id], true)
                || $this->repositorio->hayEncuestas($id)) {
                throw new ErrorReunion('punto_tratado', 409);
            }
            $this->repositorio->borrarPunto($id);
            if ($punto['reunion'] !== null) {
                $this->repositorio->marcarCambio((int) $punto['reunion'], (bool) $punto['pedagogico']);
            }
        });
    }

    // E-81: el punto en el que se revisa una tarea cambia con ella, no por su cuenta.
    private static function exigirSinTarea(?array $punto): void
    {
        if (($punto['id_tarea'] ?? null) !== null) {
            throw new ErrorReunion('punto_de_tarea', 409);
        }
    }

    // El punto, bloqueado, si quien pregunta puede verlo (404) y editarlo (403).
    private function puntoEditable(int $id): array
    {
        $this->repositorio->bloquearPunto($id);
        $punto = $this->repositorio->punto($id, $this->verPedagogicos()) ?? throw new ErrorReunion('punto_no_existe', 404);
        if (!$this->puedeEditar($punto)) {
            throw new ErrorReunion('punto_no_editable', 403);
        }
        return $punto;
    }

    // ---------- Respuestas y asistencia ----------

    // Una respuesta por persona y punto, mientras la reunión no haya empezado. Vacía, se quita.
    public function responderPunto(int $id, mixed $texto): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $texto): void {
            // Primero, si puede ver el punto: uno pedagógico responde igual que uno que no existe.
            $this->repositorio->bloquearPunto($id);
            $punto = $this->repositorio->punto($id, $this->verPedagogicos())
                ?? throw new ErrorReunion('punto_no_existe', 404);
            // Con la reunión bloqueada no puede empezar mientras se guarda.
            if ($punto['reunion'] !== null) {
                $this->reunionAbierta((int) $punto['reunion']);
            }
            $respuesta = $this->textoOpcional($texto, self::MAXIMO_RESPUESTA, 'respuesta');
            if ($respuesta === null) {
                $this->repositorio->borrarRespuesta($id, (int) $this->usuario['id']);
            } else {
                $this->repositorio->guardarRespuesta($id, (int) $this->usuario['id'], $this->nombreUsuario(), $respuesta);
            }
            if ($punto['reunion'] !== null) {
                $this->repositorio->marcarCambio((int) $punto['reunion'], (bool) $punto['pedagogico']);
            }
        });
    }

    public function avisarAsistencia(int $id, mixed $ira): void
    {
        if ($ira !== null && !is_bool($ira)) {
            throw new ErrorReunion('asistencia');
        }
        $this->repositorio->enTransaccion(function () use ($id, $ira): void {
            $this->reunionAbierta($id);
            if ($ira === null) {
                $this->repositorio->borrarAsistencia($id, (int) $this->usuario['id']);
            } else {
                $this->repositorio->guardarAsistencia($id, (int) $this->usuario['id'], $this->nombreUsuario(), $ira);
            }
            $this->repositorio->marcarCambio($id);
        });
    }

    // ---------- Reunión en curso (E-65) ----------

    // La reunión, bloqueada, si está en curso. Con $soloEncargado, solo si quien pregunta lo es.
    private function reunionEnCurso(int $id, bool $soloEncargado = false): array
    {
        $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
        if ($reunion['estado'] !== 'en_curso') {
            throw new ErrorReunion('no_en_curso', 409);
        }
        if ($soloEncargado && !$this->esPropio($reunion['id_encargado'])) {
            throw new ErrorReunion('solo_encargado', 403);
        }
        return $reunion;
    }

    // Solo una en curso a la vez. Quien la empieza es el encargado.
    public function iniciarReunion(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            // Los puntos primero, en el mismo orden que al guardarlos: así no se bloquean entre sí.
            $this->repositorio->bloquearPuntos();
            $this->reunionAbierta($id);
            if ($this->repositorio->hayOtraEnCurso($id)) {
                throw new ErrorReunion('otra_en_curso', 409);
            }
            $this->repositorio->iniciarReunion($id);
            $this->hacerEncargado($id);
            $this->repositorio->marcarCambioEnActivas();
        });
    }

    private function hacerEncargado(int $id): void
    {
        $this->repositorio->ponerEncargado($id, (int) $this->usuario['id'], $this->nombreUsuario());
        $this->repositorio->guardarPapel($id, (int) $this->usuario['id'], $this->nombreUsuario(), 'participante');
        $this->repositorio->marcarCambio($id);
    }

    // Elegir papel, o cambiarlo. Entrar cuenta como asistencia; para mirar no hace falta.
    public function entrar(int $id, mixed $papel, bool $relevar): void
    {
        if (!in_array($papel, ['encargado', 'acta', 'participante'], true)) {
            throw new ErrorReunion('papel');
        }
        $this->vaciarDirecto($id);
        $this->repositorio->enTransaccion(function () use ($id, $papel, $relevar): void {
            $reunion = $this->reunionEnCurso($id);
            $soyEncargado = $this->esPropio($reunion['id_encargado']);
            if ($papel === 'encargado') {
                if (!$this->puede('reuniones.gestionar')) {
                    throw new ErrorReunion('encargado_monitor', 403);
                }
                if ($reunion['id_encargado'] !== null && !$soyEncargado && !$relevar) {
                    throw new ErrorReunion('hay_encargado', 409);
                }
                $this->hacerEncargado($id);
                return;
            }
            $actual = $this->miPapel($reunion, $this->repositorio->asistencia($id))['papel'];
            if ($papel === 'acta' && !$this->puedeTomarActa($id, $actual)) {
                throw new ErrorReunion('acta_no_permitida', 403);
            }
            if ($soyEncargado) {
                $this->repositorio->ponerEncargado($id, null, null);
            }
            $this->repositorio->guardarPapel($id, (int) $this->usuario['id'], $this->nombreUsuario(), $papel);
            $this->repositorio->marcarCambio($id);
        });
    }

    public function personas(int $id): array
    {
        $this->repositorio->reunion($id) ?? throw new ErrorReunion('no_existe', 404);
        return array_map(fn($persona) => ['asistio' => (bool) $persona['asistio']] + $persona, $this->repositorio->personas($id));
    }

    public function corregirAsistencia(int $id, int $idUsuario, bool $asistio): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $idUsuario, $asistio): void {
            $this->reunionEnCurso($id, true);
            $nombres = array_column($this->repositorio->personas($id), 'nombre', 'id');
            $this->repositorio->corregirAsistencia($id, $idUsuario,
                $nombres[$idUsuario] ?? throw new ErrorReunion('persona'), $asistio);
            $this->repositorio->marcarCambio($id);
        });
    }

    // El punto como está en esa reunión en curso, bloqueado. Uno pedagógico, sin su permiso, da 404
    // antes que cualquier otra cosa.
    private function puntoEnCurso(int $id, int $idReunion): array
    {
        $this->repositorio->bloquearPunto($id);
        return $this->repositorio->puntoEnReunion($id, $idReunion, $this->verPedagogicos())
            ?? throw new ErrorReunion('punto_no_existe', 404);
    }

    public function tacharPunto(int $id, int $idReunion, bool $tachado): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $idReunion, $tachado): void {
            $punto = $this->puntoEnCurso($id, $idReunion);
            $this->reunionEnCurso($idReunion, true);
            self::exigirSinTarea($punto);
            if ($punto['movido']) {
                throw new ErrorReunion('punto_movido', 409);
            }
            $this->repositorio->tacharPunto($id, $idReunion, $tachado);
            $this->repositorio->marcarCambio($idReunion, (bool) $punto['pedagogico']);
        });
    }

    // A la próxima reunión o, si no hay, a la espera. Con $mover = false vuelve, si la otra no ha
    // empezado.
    public function moverPunto(int $id, int $idReunion, bool $mover): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $idReunion, $mover): void {
            $punto = $this->puntoEnCurso($id, $idReunion);
            $this->reunionEnCurso($idReunion, true);
            self::exigirSinTarea($punto);
            if ((bool) $punto['movido'] === $mover) {
                return;
            }
            $pedagogico = (bool) $punto['pedagogico'];
            if ($mover) {
                $this->sacarPunto($id, $idReunion, $this->repositorio->siguienteAbierta($idReunion), $pedagogico);
            } else {
                $donde = $this->repositorio->punto($id, true)['reunion'];
                if ($donde !== null) {
                    $this->reunionAbierta((int) $donde);
                    $this->repositorio->recolocarPunto($id, (int) $donde, null);
                    $this->repositorio->marcarCambio((int) $donde, $pedagogico);
                }
                $this->repositorio->devolverPunto($id, $idReunion);
            }
            $this->repositorio->marcarCambio($idReunion, $pedagogico);
        });
    }

    private function sacarPunto(int $id, int $idReunion, ?int $destino, bool $pedagogico): void
    {
        $this->repositorio->sacarPunto($id, $idReunion);
        $this->repositorio->recolocarPunto($id, null, $destino);
        if ($destino !== null) {
            $this->repositorio->marcarCambio($destino, $pedagogico);
        }
    }

    // Acta o conclusión de un punto. $revision: la del texto que se estaba cambiando. Si ya no es la
    // última, no se guarda y se devuelve lo que hay, para que se elija. $directo: lo pide el servidor
    // en directo, que ya ha comprobado quién escribe.
    public function guardarTexto(int $id, int $idReunion, mixed $campo, mixed $texto, mixed $revision, bool $directo = false): array
    {
        return $this->repositorio->enTransaccion(function () use ($id, $idReunion, $campo, $texto, $revision, $directo): array {
            $punto = $this->puntoEnCurso($id, $idReunion);
            $reunion = $this->reunionConActa($idReunion, $directo);
            if (!$directo && !$this->miPapel($reunion, $this->repositorio->asistencia($idReunion))['escribe_acta']) {
                throw new ErrorReunion('no_escribe_acta', 403);
            }
            if (!in_array($campo, ['acta', 'conclusion'], true)) {
                throw new ErrorReunion('texto_acta');
            }
            $texto = $this->textoOpcional($texto, self::MAXIMO_ACTA, 'texto_acta');
            $guardada = (int) $punto[$campo . '_revision'];
            if ($texto === $punto[$campo]) {
                return ['revision' => $guardada];
            }
            if ($revision !== $guardada) {
                throw new ErrorReunion('texto_cambiado', 409, ['actual' => ['texto' => $punto[$campo] ?? '', 'revision' => $guardada]]);
            }
            $this->repositorio->guardarTexto($id, $idReunion, $campo, $texto);
            $this->repositorio->marcarCambio($idReunion, (bool) $punto['pedagogico'], $directo ? [] : [$id, $campo]);
            return ['revision' => $guardada + 1];
        });
    }

    // La reunión, bloqueada, si se puede escribir su acta: en curso o, después, mientras se revisa. El
    // servidor en directo solo escribe en la que está en curso.
    private function reunionConActa(int $id, bool $directo): array
    {
        $reunion = $this->repositorio->reunion($id, true) ?? throw new ErrorReunion('no_existe', 404);
        if ($reunion['estado'] !== 'en_curso' && ($directo || $reunion['estado'] !== 'por_revisar')) {
            throw new ErrorReunion('no_en_curso', 409);
        }
        return $reunion;
    }

    // $mover: los puntos sin tachar pasan a la próxima reunión o a la espera.
    public function terminarReunion(int $id, bool $mover): void
    {
        $this->vaciarDirecto($id);
        $this->repositorio->enTransaccion(function () use ($id, $mover): void {
            $this->repositorio->bloquearPuntos();
            $this->reunionEnCurso($id, true);
            if ($mover) {
                $destino = $this->repositorio->siguienteAbierta($id);
                foreach ($this->repositorio->sinTachar($id) as $idPunto) {
                    $punto = $this->repositorio->punto((int) $idPunto, true);
                    $this->sacarPunto((int) $idPunto, $id, $destino, (bool) $punto['pedagogico']);
                }
            }
            // Las que ya estaban hechas quedan revisadas, aunque no se haya comentado nada. Y si se ha hablado de una
            // sin decir cómo está, sigue pendiente: así lo escrito se queda en esta reunión.
            foreach ($this->repositorio->tareasPorRevisar($id, true) as $tarea) {
                if ($tarea['revision'] === null && ($tarea['estado'] === 'hecha' || $this->repositorio->seHaTratado($tarea, $id))) {
                    $this->repositorio->revisarTarea((int) $tarea['id'], $id, $tarea['estado'] === 'hecha' ? 'hecha' : 'pendiente', null);
                }
            }
            $this->repositorio->terminarReunion($id);
            $this->repositorio->marcarCambio($id);
            $this->repositorio->marcarCambioEnActivas();
        });
    }

    // ---------- Tareas (E-66) ----------

    private function prepararTarea(array $tarea, ?int $idReunion, bool $puede): array
    {
        return [
            'id' => $tarea['id'],
            'texto' => $tarea['texto'],
            'para' => array_column($tarea['para'], 'nombre'),
            'personas' => array_values(array_filter(array_column($tarea['para'], 'id_usuario'))),
            'cargos' => array_values(array_filter(array_column($tarea['para'], 'codigo_rol'))),
            'fecha' => $tarea['fecha_limite'],
            'estado' => $tarea['estado'],
            'hecha_por' => $tarea['hecha_por_nombre'],
            'punto' => ['id' => $tarea['id_punto'], 'titulo' => $tarea['punto_titulo']],
            // Dónde se creó: la reunión y su acta, si ya está archivada (E-80).
            'origen' => $tarea['id_origen'] === null ? null
                : ['reunion' => $tarea['id_origen'], 'fecha' => $tarea['origen'], 'acta' => $tarea['acta_origen']],
            'anterior' => $tarea['id_anterior'],
            'tiene_historial' => $tarea['id_anterior'] !== null || $tarea['tiene_siguiente'] || $tarea['id_base'] !== $tarea['id_origen'],
            'revision' => $tarea['revision'] === null ? null : ['resultado' => $tarea['resultado'],
                'nota' => $tarea['nota'], 'fecha' => $tarea['nueva_fecha']],
            'puede_editar' => $puede && $idReunion !== null && (int) $tarea['id_origen'] === $idReunion && self::sinRevisar($tarea),
        ];
    }

    // Solo se cambia en la reunión en la que se ha creado.
    private static function sinRevisar(array $tarea): bool
    {
        return $tarea['estado_origen'] === 'en_curso' && $tarea['id_base'] === $tarea['id_origen'];
    }

    // La reunión, bloqueada, si está en curso y quien pregunta la lleva o toma el acta.
    private function reunionParaTareas(int $id): void
    {
        $reunion = $this->reunionEnCurso($id);
        if (!$this->miPapel($reunion, $this->repositorio->asistencia($id))['puede_tareas']) {
            throw new ErrorReunion('no_puede_tareas', 403);
        }
    }

    public function destinatarios(int $idPunto): array
    {
        $punto = $this->repositorio->punto($idPunto, $this->verPedagogicos()) ?? throw new ErrorReunion('punto_no_existe', 404);
        return $this->repositorio->destinatarios((bool) $punto['pedagogico']);
    }

    // E-80: de dónde viene una tarea y en qué ha acabado: ella, las que hay antes y las que salieron de ella, cada
    // una con las reuniones en las que se creó y se revisó. Todas son del mismo punto.
    public function historialTarea(int $id): array
    {
        $tarea = $this->repositorio->tarea($id, $this->verPedagogicos()) ?? throw new ErrorReunion('tarea_no_existe', 404);
        $todas = array_column($this->repositorio->tareasDePuntos([$tarea['id_punto']], true), null, 'id');
        $juntas = [$id => true];
        do {
            $antes = count($juntas);
            foreach ($todas as $otra) {
                if ($otra['id_anterior'] !== null && (isset($juntas[$otra['id']]) || isset($juntas[$otra['id_anterior']]))) {
                    $juntas[$otra['id']] = $juntas[$otra['id_anterior']] = true;
                }
            }
        } while (count($juntas) > $antes);
        $todas = array_intersect_key($todas, $juntas);
        $revisiones = [];
        foreach ($this->repositorio->revisionesDe(array_keys($todas)) as $fila) {
            $revisiones[$fila['id_tarea']][] = ['reunion' => ['reunion' => $fila['reunion'], 'fecha' => $fila['fecha'], 'acta' => $fila['acta']],
                'resultado' => $fila['resultado'], 'fecha' => $fila['fecha_limite'],
                'textos' => array_values(array_filter([$fila['nota'], $fila['texto_acta'], $fila['conclusion']]))];
        }
        return ['punto' => $tarea['punto_titulo'], 'tareas' => array_map(fn($una) => $this->prepararTarea($una, null, false)
            + ['revisiones' => $revisiones[$una['id']] ?? []], array_values($todas))];
    }

    // Una de las que se revisan en esta reunión, bloqueada, para quien la lleva o toma el acta.
    private function tareaQueSeRevisa(int $id, int $idReunion): array
    {
        $this->repositorio->bloquearPuntoDeTarea($id);
        $this->repositorio->tarea($id, $this->verPedagogicos()) ?? throw new ErrorReunion('tarea_no_existe', 404);
        $this->reunionParaTareas($idReunion);
        // Con la reunión ya bloqueada: qué tareas le tocan depende de su estado.
        $tarea = $this->repositorio->tarea($id, true, $idReunion);
        if ($tarea['revision'] === null && ($tarea['cerrada'] || $tarea['destino'] !== $idReunion)) {
            throw new ErrorReunion('tarea_de_otra', 409);
        }
        return $tarea;
    }

    // De un punto de la reunión en curso, también si ya se ha movido a otra. Si es el de una tarea que se está
    // revisando, sale de ella y es del punto original, aunque ese no se trate hoy.
    public function guardarTarea(?int $id, array $datos): int
    {
        $idReunion = (int) ControladorReuniones::id($datos, 'reunion');
        $idPunto = (int) ControladorReuniones::id($datos, 'punto');
        return $this->repositorio->enTransaccion(function () use ($id, $idReunion, $idPunto, $datos): int {
            $punto = $this->puntoEnCurso($idPunto, $idReunion);
            $this->reunionParaTareas($idReunion);
            $idAnterior = $punto['id_tarea'];
            if ($idAnterior !== null) {
                $idPunto = (int) $this->repositorio->tarea((int) $idAnterior, true)['id_punto'];
            }
            if ($id !== null) {
                $actual = $this->repositorio->tarea($id, true);
                if ($actual === null || (int) $actual['id_punto'] !== $idPunto || $actual['id_anterior'] !== $idAnterior) {
                    throw new ErrorReunion('tarea_no_existe', 404);
                }
                if ((int) $actual['id_origen'] !== $idReunion || !self::sinRevisar($actual)) {
                    throw new ErrorReunion('tarea_revisada', 409);
                }
            }
            $id = $this->repositorio->guardarTarea($id, $idPunto, $idReunion,
                $this->textoObligatorio($datos['texto'] ?? null, 500, 'tarea_texto'),
                $this->fechaLimite($datos['fecha'] ?? null),
                $this->elegirDestinatarios($datos, (bool) $punto['pedagogico']), $idAnterior);
            $this->repositorio->marcarCambioEnActivas((bool) $punto['pedagogico']);
            return $id;
        });
    }

    // Solo personas y cargos de los que se ofrecen, sin repetir, y al menos uno.
    private function elegirDestinatarios(array $datos, bool $pedagogico): array
    {
        $opciones = $this->repositorio->destinatarios($pedagogico);
        $para = [];
        foreach (['cargos' => 'cargo', 'personas' => 'usuario'] as $lista => $tipo) {
            $nombres = array_column($opciones[$lista], 'nombre', 'id');
            $elegidos = is_array($datos[$lista] ?? null) ? $datos[$lista] : [];
            foreach (array_unique(array_map(fn($valor) => is_scalar($valor) ? (string) $valor : '', $elegidos)) as $elegido) {
                $para[] = ['usuario' => null, 'cargo' => null,
                    'nombre' => $nombres[$elegido] ?? throw new ErrorReunion('tarea_para')];
                $para[array_key_last($para)][$tipo] = $elegido;
            }
        }
        return $para ?: throw new ErrorReunion('tarea_para');
    }

    // null = para la próxima reunión.
    private function fechaLimite(mixed $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $fecha = is_string($valor) ? DateTimeImmutable::createFromFormat('!Y-m-d', $valor) : false;
        if (!$fecha || $fecha->format('Y-m-d') !== $valor || $fecha < new DateTimeImmutable('today')) {
            throw new ErrorReunion('tarea_fecha');
        }
        return $valor;
    }

    public function borrarTarea(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->repositorio->bloquearPuntoDeTarea($id);
            $tarea = $this->repositorio->tarea($id, $this->verPedagogicos()) ?? throw new ErrorReunion('tarea_no_existe', 404);
            if (!self::sinRevisar($tarea)) {
                throw new ErrorReunion('tarea_revisada', 409);
            }
            $this->reunionParaTareas((int) $tarea['id_origen']);
            $this->repositorio->borrarTarea($id);
            $this->repositorio->marcarCambioEnActivas((bool) $tarea['pedagogico']);
        });
    }

    // En la reunión en curso. Se puede corregir hasta que termine.
    public function revisarTarea(int $id, int $idReunion, array $datos): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $idReunion, $datos): void {
            $tarea = $this->tareaQueSeRevisa($id, $idReunion);
            $resultado = $datos['resultado'] ?? null;
            if (!in_array($resultado, ['pendiente', 'hecha', 'no_hace_falta'], true)) {
                throw new ErrorReunion('tarea_resultado');
            }
            $this->repositorio->revisarTarea($id, $idReunion, $resultado,
                $resultado === 'pendiente' ? $this->fechaLimite($datos['fecha'] ?? null) : null);
            $this->repositorio->marcarCambioEnActivas((bool) $tarea['pedagogico']);
        });
    }

    // Quien la tiene, por su nombre o por su cargo: basta con uno. Hasta que se revise se puede deshacer.
    public function marcarTarea(int $id, bool $hecha): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $hecha): void {
            $this->repositorio->bloquearPuntoDeTarea($id);
            $tarea = $this->repositorio->tarea($id, $this->verPedagogicos(), null, (int) $this->usuario['id'])
                ?? throw new ErrorReunion('tarea_no_existe', 404);
            if ($tarea['cerrada']) {
                throw new ErrorReunion('tarea_revisada', 409);
            }
            if (($tarea['estado'] === 'hecha') !== $hecha) {
                $this->repositorio->marcarTarea($id, $hecha ? $this->nombreUsuario() : null);
                $this->repositorio->marcarCambioEnActivas((bool) $tarea['pedagogico']);
            }
        });
    }

    // Las pendientes de quien pregunta, para su inicio. reunion: la fecha de la que la revisará, si la hay.
    public function misTareas(): array
    {
        $fechas = array_column($this->repositorio->reunionesActivas(), 'fecha', 'id');
        return array_map(fn($tarea) => ['reunion' => $fechas[$tarea['destino']] ?? null] + $this->prepararTarea($tarea, null, false),
            $this->repositorio->tareasPendientesDe((int) $this->usuario['id'], $this->verPedagogicos()));
    }

    // ---------- Archivos y enlaces de un punto (E-69) ----------

    // Los pone y los quita quien puede editar el punto. $archivo: el de $_FILES, o null.
    public function subirAdjunto(int $idPunto, ?array $archivo, mixed $nombre): int
    {
        return $this->adjuntar($idPunto, function () use ($archivo, $nombre): array {
            $extension = self::validarArchivo($archivo);
            $original = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', basename((string) $archivo['name'])));
            preg_match('/^.{1,200}/su', $original, $recorte);
            $elegido = $this->textoOpcional($nombre, 200, 'adjunto_nombre') ?? $recorte[0] ?? 'archivo.' . $extension;
            return [$elegido, guardarSubidoEn('reuniones', rondaActual(), 'adjunto-' . bin2hex(random_bytes(16)) . '.' . $extension,
                $archivo['tmp_name']), null];
        });
    }

    public function guardarEnlace(int $idPunto, mixed $enlace, mixed $nombre): int
    {
        return $this->adjuntar($idPunto, function () use ($enlace, $nombre): array {
            $enlace = $this->textoObligatorio($enlace, 1000, 'enlace');
            // Solo páginas web: nada de «javascript:» ni de otros programas.
            if (!preg_match('#^https?://[^/\s@]+(/\S*|[?\#]\S*)?$#iu', $enlace)) {
                throw new ErrorReunion('enlace');
            }
            preg_match('/^.{1,200}/su', $enlace, $recorte);
            return [$this->textoOpcional($nombre, 200, 'adjunto_nombre') ?? $recorte[0], null, $enlace];
        });
    }

    // $crear: comprueba lo que se envía y devuelve [nombre, archivo guardado, enlace].
    private function adjuntar(int $idPunto, callable $crear): int
    {
        $archivo = null;
        try {
            return $this->repositorio->enTransaccion(function () use ($idPunto, $crear, &$archivo): int {
                $punto = $this->puntoEditable($idPunto);
                if (count($this->repositorio->adjuntosDePuntos([$idPunto], true)) >= self::MAXIMO_ADJUNTOS) {
                    throw new ErrorReunion('demasiados_adjuntos', 409, [], ['n' => self::MAXIMO_ADJUNTOS]);
                }
                [$nombre, $archivo, $enlace] = $crear();
                $id = $this->repositorio->crearAdjunto($idPunto, $nombre, $archivo, $enlace, $this->nombreUsuario());
                $this->avisarDePunto($punto);
                return $id;
            });
        } catch (Throwable $error) {
            if ($archivo !== null) {
                borrarDeAlmacen('reuniones', $archivo);
            }
            throw $error;
        }
    }

    private function avisarDePunto(array $punto): void
    {
        if ($punto['id_tarea'] !== null) {
            // Puede verse a la vez en la que se está celebrando y en la siguiente.
            $this->repositorio->marcarCambioEnActivas((bool) $punto['pedagogico']);
        } elseif ($punto['reunion'] !== null) {
            $this->repositorio->marcarCambio((int) $punto['reunion'], (bool) $punto['pedagogico']);
        }
    }

    // Por lo que es, no por cómo se llama. Y si el nombre dice otra cosa, tampoco. Devuelve la extensión.
    private static function validarArchivo(?array $archivo): string
    {
        $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new ErrorReunion('sin_archivo');
        }
        $maximo = tamanoMaximoArchivos();
        if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $archivo['size'] > $maximo) {
            throw new ErrorReunion('archivo_grande', 413, [], ['n' => intdiv($maximo, 1024 * 1024)]);
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
            throw new ErrorReunion('sin_archivo');
        }
        $extensiones = self::FORMATOS_ADJUNTO[(new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name'])] ?? [];
        $suya = strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
        if (!in_array($suya, $extensiones, true)) {
            throw new ErrorReunion('archivo_formato', 415);
        }
        return $extensiones[0];
    }

    // Ruta, tipo y nombre para enviarlo. Uno pedagógico, para quien no puede verlo, no existe.
    public function archivoAdjunto(int $id): array
    {
        $adjunto = $this->repositorio->adjunto($id, $this->verPedagogicos());
        $ruta = rutaEnAlmacen('reuniones', $adjunto['archivo'] ?? null);
        $tipo = $ruta === null ? null : (new finfo(FILEINFO_MIME_TYPE))->file($ruta);
        if (!isset(self::FORMATOS_ADJUNTO[$tipo])) {
            throw new ErrorReunion('adjunto_no_existe', 404);
        }
        $extensiones = self::FORMATOS_ADJUNTO[$tipo];
        $nombre = $adjunto['nombre'];
        if (!in_array(strtolower(pathinfo($nombre, PATHINFO_EXTENSION)), $extensiones, true)) {
            $nombre .= '.' . $extensiones[0];
        }
        return ['ruta' => $ruta, 'tipo' => $tipo, 'nombre' => $nombre, 'corto' => "adjunto-{$id}.{$extensiones[0]}"];
    }

    public function borrarAdjunto(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $adjunto = $this->repositorio->adjunto($id, $this->verPedagogicos()) ?? throw new ErrorReunion('adjunto_no_existe', 404);
            $punto = $this->puntoEditable((int) $adjunto['id_punto']);
            $this->repositorio->borrarAdjunto($adjunto);
            $this->avisarDePunto($punto);
        });
    }

    // ---------- Encuestas (E-69) ----------

    // Las de una reunión, por punto. De una anónima abierta solo se dice cuántos han votado: viendo cambiar el
    // resultado se sabría qué ha votado cada uno.
    private function encuestasDe(int $idReunion): array
    {
        $votadas = $this->repositorio->votadas($idReunion, (int) $this->usuario['id']);
        $porPunto = [];
        foreach ($this->repositorio->encuestas($idReunion, $this->verPedagogicos()) as $encuesta) {
            $oculto = $encuesta['anonima'] && !$encuesta['cerrada'];
            $porPunto[$encuesta['id_punto']][] = [
                'id' => $encuesta['id'],
                'pregunta' => $encuesta['pregunta'],
                'varias' => (bool) $encuesta['varias'],
                'anonima' => (bool) $encuesta['anonima'],
                'cerrada' => (bool) $encuesta['cerrada'],
                'votantes' => (int) $encuesta['votantes'],
                'he_votado' => in_array($encuesta['id'], $votadas, false),
                'opciones' => array_map(fn($opcion) => [
                    'id' => $opcion['id'],
                    'texto' => $opcion['texto'],
                    'votos' => $oculto ? null : $opcion['votos'],
                    'nombres' => array_column($opcion['personas'], 'nombre'),
                    'propia' => (bool) array_filter($opcion['personas'], fn($persona) => $this->esPropio($persona['id_usuario'])),
                ], array_values($encuesta['opciones'])),
            ];
        }
        return $porPunto;
    }

    private static function encuestaDeActa(array $encuesta): string
    {
        $lineas = [$encuesta['pregunta'] . ' (' . ($encuesta['anonima'] ? texto('reuniones.anonima') . ', ' : '')
            . texto('reuniones.n_votantes', ['n' => $encuesta['votantes']]) . ')'];
        foreach ($encuesta['opciones'] as $opcion) {
            $lineas[] = '- ' . $opcion['texto'] . ': ' . texto('reuniones.n_votos', ['n' => $opcion['votos']])
                . ($opcion['personas'] ? ' (' . implode(', ', array_column($opcion['personas'], 'nombre')) . ')' : '');
        }
        return implode("\n", $lineas);
    }

    // La lanza el encargado. No se puede editar: si está mal, se borra y se hace otra.
    public function crearEncuesta(array $datos): int
    {
        $idPunto = (int) ControladorReuniones::id($datos, 'punto');
        $idReunion = (int) ControladorReuniones::id($datos, 'reunion');
        return $this->repositorio->enTransaccion(function () use ($idPunto, $idReunion, $datos): int {
            $punto = $this->puntoEnCurso($idPunto, $idReunion);
            $this->reunionEnCurso($idReunion, true);
            if ($punto['movido'] && $punto['id_tarea'] === null) {
                throw new ErrorReunion('punto_movido', 409);
            }
            $pregunta = $this->textoObligatorio($datos['pregunta'] ?? null, 300, 'encuesta_pregunta');
            $opciones = array_map(fn($opcion) => $this->textoOpcional($opcion, 150, 'encuesta_opciones'),
                is_array($datos['opciones'] ?? null) ? array_values($datos['opciones']) : []);
            $opciones = array_values(array_unique(array_filter($opciones, fn($opcion) => $opcion !== null)));
            if (count($opciones) < 2 || count($opciones) > self::MAXIMO_OPCIONES) {
                throw new ErrorReunion('encuesta_opciones');
            }
            $id = $this->repositorio->crearEncuesta($idPunto, $idReunion, $pregunta, $opciones,
                ($datos['varias'] ?? false) === true, ($datos['anonima'] ?? false) === true);
            $this->repositorio->marcarCambio($idReunion, (bool) $punto['pedagogico']);
            return $id;
        });
    }

    // La encuesta, con su punto y su reunión bloqueados, si la reunión sigue en curso.
    private function encuestaEnCurso(int $id, bool $soloEncargado): array
    {
        $encuesta = $this->repositorio->encuesta($id, $this->verPedagogicos()) ?? throw new ErrorReunion('encuesta_no_existe', 404);
        $idReunion = (int) $encuesta['id_reunion'];
        $punto = $this->puntoEnCurso((int) $encuesta['id_punto'], $idReunion);
        $reunion = $this->reunionEnCurso($idReunion, $soloEncargado);
        // Otra vez, ya bloqueada: la han podido cerrar o borrar mientras tanto.
        $encuesta = $this->repositorio->encuesta($id, true) ?? throw new ErrorReunion('encuesta_no_existe', 404);
        return [$encuesta, $punto, $reunion];
    }

    // Quien participa en la reunión. En una anónima el voto no se cambia: no se guarda cuál era.
    public function votar(int $id, mixed $elegidas): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $elegidas): void {
            [$encuesta, $punto, $reunion] = $this->encuestaEnCurso($id, false);
            $idReunion = (int) $reunion['id'];
            if (!$this->miPapel($reunion, $this->repositorio->asistencia($idReunion))['participa']) {
                throw new ErrorReunion('no_participas_votar', 403);
            }
            if ($encuesta['cerrada']) {
                throw new ErrorReunion('encuesta_cerrada', 409);
            }
            if ($encuesta['anonima'] && in_array($id, array_map('intval', $this->repositorio->votadas($idReunion, (int) $this->usuario['id'])), true)) {
                throw new ErrorReunion('ya_votado', 409);
            }
            $lista = is_array($elegidas);
            $elegidas = array_values(array_unique(array_map(fn($opcion) => is_scalar($opcion) ? (int) $opcion : 0,
                is_array($elegidas) ? $elegidas : [])));
            // Sin ninguna se retira el voto, si se sabe cuál era.
            if ((!$elegidas && ($encuesta['anonima'] || !$lista)) || (!$encuesta['varias'] && count($elegidas) > 1) || array_diff($elegidas, array_keys($encuesta['opciones']))) {
                throw new ErrorReunion('voto');
            }
            $this->repositorio->votar($encuesta, $elegidas, (int) $this->usuario['id'], $this->nombreUsuario());
            $this->repositorio->marcarCambio($idReunion, (bool) $punto['pedagogico']);
        });
    }

    // Cerrada no se vuelve a abrir: ya se ha visto el resultado.
    public function cerrarEncuesta(int $id): void
    {
        $this->cambiarEncuesta($id, fn() => $this->repositorio->cerrarEncuesta($id));
    }

    public function borrarEncuesta(int $id): void
    {
        $this->cambiarEncuesta($id, fn() => $this->repositorio->borrarEncuesta($id));
    }

    private function cambiarEncuesta(int $id, callable $cambio): void
    {
        $this->repositorio->enTransaccion(function () use ($id, $cambio): void {
            [$encuesta, $punto] = $this->encuestaEnCurso($id, true);
            $cambio();
            $this->repositorio->marcarCambio((int) $encuesta['id_reunion'], (bool) $punto['pedagogico']);
        });
    }

    // ---------- Validación ----------

    private function textoObligatorio(mixed $valor, int $maximo, string $error): string
    {
        $texto = is_string($valor) ? trim($valor) : '';
        return nombreValido($texto, $maximo) ? $texto : throw new ErrorReunion($error);
    }

    private function textoOpcional(mixed $valor, int $maximo, string $error): ?string
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            return null;
        }
        return $this->textoObligatorio($valor, $maximo, $error);
    }
}
