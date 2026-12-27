<?php

// Reglas de las reuniones (E-62 a E-64). El SQL está en RepositorioReuniones. Los archivos de
// Puntos y Actas están vacíos hasta E-67.

require_once __DIR__ . '/../data/configuracion.php';
require_once __DIR__ . '/ErrorReunion.php';
require_once __DIR__ . '/RepositorioReuniones.php';

class ServicioReuniones
{
    private const MAXIMO_EXPLICACION = 5000;
    private const MAXIMO_RESPUESTA = 2000;

    public function __construct(private RepositorioReuniones $repositorio, private array $usuario)
    {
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

    // La reunión pedida (en cualquier estado) o, sin id, la abierta más próxima.
    public function pantallaReunion(?int $id): array
    {
        $abiertas = $this->repositorio->reunionesAbiertas();
        $reunion = $id === null ? ($abiertas[0] ?? null) : $this->repositorio->reunion($id);
        if ($id !== null && $reunion === null) {
            throw new ErrorReunion('no_existe', 404);
        }
        $idReunion = $reunion['id'] ?? null;
        $ver = $this->verPedagogicos();
        $puntos = $idReunion === null ? [] : $this->repositorio->puntosDeReunion((int) $idReunion, $ver);
        $espera = $this->repositorio->puntosEnEspera($ver);
        $respuestas = [];
        foreach ($this->repositorio->respuestas(array_column([...$puntos, ...$espera], 'id'), $ver) as $respuesta) {
            $respuestas[$respuesta['id_punto']][] = [
                'nombre' => $respuesta['nombre'],
                'texto' => $respuesta['texto'],
                'propia' => $this->esPropio($respuesta['id_usuario']),
            ];
        }
        $preparar = fn(array $punto) => $this->prepararPunto($punto, $respuestas[$punto['id']] ?? []);
        return [
            'reunion' => $reunion,
            'otras' => array_values(array_filter($abiertas, fn($otra) => $otra['id'] !== $idReunion)),
            'asistencia' => $idReunion === null ? [] : array_map(fn($aviso) => [
                'nombre' => $aviso['nombre'],
                'ira' => (bool) $aviso['ira'],
                'propio' => $this->esPropio($aviso['id_usuario']),
            ], $this->repositorio->asistencia((int) $idReunion)),
            'puntos' => array_map($preparar, $puntos),
            'espera' => array_map($preparar, $espera),
            'apartados' => $this->repositorio->apartados($idReunion === null ? null : (int) $idReunion),
            'comisiones' => $this->puede('reuniones.gestionar') ? $this->repositorio->comisiones() : [],
        ];
    }

    private function esPropio(?int $idUsuario): bool
    {
        return $idUsuario !== null && $idUsuario === (int) $this->usuario['id'];
    }

    private function prepararPunto(array $punto, array $respuestas): array
    {
        $punto['puede_editar'] = $this->puedeEditar($punto);
        $punto['puede_responder'] = self::sinEmpezar($punto);
        $punto['respuestas'] = $respuestas;
        $punto['pedagogico'] = (bool) $punto['pedagogico'];
        unset($punto['id_autor'], $punto['estado_reunion']);
        return $punto;
    }

    // Su autor o quien gestiona las reuniones, mientras la reunión no haya empezado.
    private function puedeEditar(array $punto): bool
    {
        return self::sinEmpezar($punto)
            && ($this->puede('reuniones.gestionar') || (int) $punto['id_autor'] === (int) $this->usuario['id']);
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
                return $this->repositorio->crearApartado($nombre, $comision, $idReunion);
            }
            // Un apartado no cambia de reunión: solo su nombre y su comisión.
            $this->apartadoEditable($id);
            $this->repositorio->conservarApartadoEnTerminadas($id);
            $this->repositorio->editarApartado($id, $nombre, $comision);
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
        });
    }

    public function borrarApartado(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->apartadoEditable($id);
            $this->repositorio->conservarApartadoEnTerminadas($id);
            $this->repositorio->borrarApartado($id);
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
        if ($punto['pedagogico'] && !$this->verPedagogicos()) {
            throw new ErrorReunion('pedagogico', 403);
        }
        return $this->repositorio->enTransaccion(function () use ($id, $punto, $destino): int {
            $actual = $id === null ? null : $this->puntoEditable($id);
            if ($destino !== null) {
                $this->reunionAbierta($destino);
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
            $antes = $actual['reunion'] ?? null;
            $this->repositorio->recolocarPunto($id, $antes === null ? null : (int) $antes, $destino);
            return $id;
        });
    }

    public function borrarPunto(int $id): void
    {
        $this->repositorio->enTransaccion(function () use ($id): void {
            $this->puntoEditable($id);
            $this->repositorio->borrarPunto($id);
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
