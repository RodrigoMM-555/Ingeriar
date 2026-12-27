<?php

// Reglas de las reuniones (E-62 a E-65 y E-72). El SQL está en RepositorioReuniones. Los archivos de
// Puntos y Actas están vacíos hasta E-67.

require_once __DIR__ . '/../data/configuracion.php';
require_once __DIR__ . '/ErrorReunion.php';
require_once __DIR__ . '/RepositorioReuniones.php';
require_once __DIR__ . '/Directo.php';

class ServicioReuniones
{
    private const MAXIMO_EXPLICACION = 5000;
    private const MAXIMO_RESPUESTA = 2000;
    private const MAXIMO_ACTA = 10000;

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
        // Desde que empieza, las respuestas de sus puntos son las que había en ese momento.
        $empezada = $reunion !== null && $reunion['estado'] !== 'abierta';
        $filas = $this->repositorio->respuestas(array_column($empezada ? $espera : [...$puntos, ...$espera], 'id'), $ver);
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
        $preparar = function (array $puntos, array $filas) use ($recorridos): array {
            $respuestas = $this->agruparRespuestas($filas);
            return array_map(fn($punto) => $this->prepararPunto($punto,
                $respuestas[$punto['id']] ?? [], $recorridos[$punto['id']] ?? []), $puntos);
        };
        return [
            'reunion' => $reunion === null ? null : [
                'id' => $reunion['id'], 'fecha' => $reunion['fecha'], 'lugar' => $reunion['lugar'],
                'estado' => $reunion['estado'], 'encargado' => $reunion['encargado'], 'version' => $this->version($reunion),
            ],
            // E-74: para pasar de una a otra con las flechas.
            'proxima' => isset($activas[0]) ? (int) $activas[0]['id'] : null,
        ] + $this->vecinas($idReunion === null ? null : (int) $idReunion, $activas !== []) + [
            'yo' => $yo,
            'otras' => array_values(array_filter($activas, fn($otra) => $otra['id'] !== $idReunion)),
            'asistencia' => array_map(fn($aviso) => [
                'nombre' => $aviso['nombre'],
                'ira' => $aviso['ira'] === null ? null : (bool) $aviso['ira'],
                'propio' => $this->esPropio($aviso['id_usuario']),
                'papel' => $aviso['papel'],
                'asistio' => (bool) $aviso['asistio'],
            ], $asistencia),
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
        return [
            'papel' => $papel,
            'encargado' => $encargado,
            'puede_acta' => $enCurso && $this->puedeTomarActa((int) $reunion['id'], $papel),
            'escribe_acta' => $enCurso && self::escribeActa($papel, $encargado, $asistencia),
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

    private function prepararPunto(array $punto, array $respuestas, array $recorrido): array
    {
        $punto['puede_editar'] = $this->puedeEditar($punto);
        $punto['puede_borrar'] = $punto['puede_editar'] && self::sePuedeBorrar($punto, $recorrido);
        $punto['recorrido'] = $recorrido;
        $punto['puede_responder'] = self::sinEmpezar($punto);
        $punto['respuestas'] = $respuestas;
        foreach (['pedagogico', 'tachado', 'movido', 'improvisado'] as $campo) {
            $punto[$campo] = (bool) $punto[$campo];
        }
        unset($punto['id_autor'], $punto['estado_reunion'], $punto['id_encargado']);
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

    public function archivoPuntos(): array
    {
        return [];
    }

    public function archivoActas(): array
    {
        return [];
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
            $actual = $id === null ? null : $this->reunionAbierta($id);
            // Una reunión que ya ha pasado se puede editar sin cambiarle la fecha.
            if ($fecha < new DateTimeImmutable('today') && $texto !== ($actual['fecha'] ?? null)) {
                throw new ErrorReunion('fecha_pasada');
            }
            if ($id !== null) {
                $this->repositorio->editarReunion($id, $texto, $lugar);
                $this->repositorio->marcarCambio($id);
                return $id;
            }
            $nueva = $this->repositorio->crearReunion($texto, $lugar, (int) $this->usuario['id'], $this->nombreUsuario());
            $this->repositorio->meterPuntosEnEspera($nueva);
            return $nueva;
        });
    }

    public function anularReunion(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->reunionAbierta($id);
            $this->repositorio->borrarReunion($id);
        });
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

    // Los de una reunión solo se tocan mientras está abierta.
    private function apartadoEditable(int $id): void
    {
        $apartado = $this->repositorio->apartado($id) ?? throw new ErrorReunion('apartado_no_existe', 404);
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
            if (!self::sePuedeBorrar($punto, $this->empezadas($id))) {
                throw new ErrorReunion('punto_tratado', 409);
            }
            $this->repositorio->borrarPunto($id);
            if ($punto['reunion'] !== null) {
                $this->repositorio->marcarCambio((int) $punto['reunion'], (bool) $punto['pedagogico']);
            }
        });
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
            $reunion = $this->reunionEnCurso($idReunion);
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
            $this->repositorio->terminarReunion($id);
            $this->repositorio->marcarCambio($id);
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
