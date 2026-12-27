<?php

// Controlador de las reuniones (E-62): petición, permiso y respuesta. Las reglas están en
// ServicioReuniones y el SQL, en RepositorioReuniones.

require_once __DIR__ . '/ServicioReuniones.php';

class ControladorReuniones
{
    // Cada acción declara su método HTTP y los permisos que la abren (basta con uno). Lo que no
    // esté aquí, o esté sin permisos, se rechaza con 403. Es pública para que la prueba de lo
    // pedagógico recorra todas las acciones, también las que se añadan.
    //   reunion            GET   {id?}: la pedida o la próxima, con sus puntos, los que están en
    //                            espera, los apartados y las otras reuniones abiertas
    //   calendario         GET   fecha y lugar de todas las reuniones
    //   puntos, actas      GET   archivos, por rondas
    //   guardar_reunion    POST  {id?, fecha, lugar}; al crearla entran los puntos en espera
    //   anular_reunion     POST  {id}: sus puntos vuelven a la espera
    //   guardar_apartado   POST  {id?, nombre, comision, reunion}; reunion null = predeterminado
    //   ordenar_apartados  POST  {ids}: los predeterminados, en su orden nuevo
    //   borrar_apartado    POST  {id}: sus puntos se quedan sin apartado
    //   guardar_punto      POST  {id?, titulo, explicacion, apartado, pedagogico, reunion};
    //                            reunion null = en espera
    //   borrar_punto       POST  {id}
    //   responder_punto    POST  {id, texto}: la respuesta propia; vacía, se quita
    //   avisar_asistencia  POST  {id, ira}: true, false o null (sin decir nada)
    public const ACCIONES = [
        'reunion' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'calendario' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'puntos' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'actas' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'guardar_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'anular_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'guardar_apartado' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'ordenar_apartados' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'borrar_apartado' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'guardar_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'borrar_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'responder_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'avisar_asistencia' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
    ];

    public function __construct(private ServicioReuniones $servicio)
    {
    }

    public function atender(string $accion): never
    {
        // Con el interruptor de Configuración apagado no responde a nadie, tampoco al administrador.
        if (!ServicioReuniones::activas()) {
            responder(['error' => texto('errores.reuniones.desactivadas')], 403);
        }
        $definicion = self::ACCIONES[$accion] ?? [];
        exigirPermiso(...($definicion['permisos'] ?? []));
        if ($_SERVER['REQUEST_METHOD'] !== $definicion['metodo']) {
            responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
        }
        $datos = $definicion['metodo'] === 'POST'
            ? json_decode((string) file_get_contents('php://input'), true)
            : $_GET;
        $datos = is_array($datos) ? $datos : [];
        try {
            responder(match ($accion) {
                'reunion' => $this->servicio->pantallaReunion(self::id($datos, 'id')),
                'calendario' => ['reuniones' => $this->servicio->calendario()],
                'puntos' => ['rondas' => $this->servicio->archivoPuntos()],
                'actas' => ['rondas' => $this->servicio->archivoActas()],
                'guardar_reunion' => ['id' => $this->servicio->guardarReunion(self::id($datos, 'id'), $datos)],
                'anular_reunion' => $this->hecho(fn() => $this->servicio->anularReunion((int) self::id($datos, 'id'))),
                'guardar_apartado' => ['id' => $this->servicio->guardarApartado(self::id($datos, 'id'), $datos)],
                'ordenar_apartados' => $this->hecho(fn() => $this->servicio->ordenarApartados((array) ($datos['ids'] ?? []))),
                'borrar_apartado' => $this->hecho(fn() => $this->servicio->borrarApartado((int) self::id($datos, 'id'))),
                'guardar_punto' => ['id' => $this->servicio->guardarPunto(self::id($datos, 'id'), $datos)],
                'borrar_punto' => $this->hecho(fn() => $this->servicio->borrarPunto((int) self::id($datos, 'id'))),
                'responder_punto' => $this->hecho(fn() => $this->servicio->responderPunto(
                    (int) self::id($datos, 'id'), $datos['texto'] ?? null)),
                'avisar_asistencia' => $this->hecho(fn() => $this->servicio->avisarAsistencia(
                    (int) self::id($datos, 'id'), $datos['ira'] ?? null)),
            });
        } catch (ErrorReunion $error) {
            responder(['error' => $error->getMessage()], $error->getCode());
        }
    }

    private function hecho(callable $operacion): array
    {
        $operacion();
        return ['ok' => true];
    }

    // Identificador opcional: null si no viene; 0 (que no existe) si no es un número válido.
    public static function id(array $datos, string $campo): ?int
    {
        $valor = $datos[$campo] ?? null;
        if ($valor === null || $valor === '') {
            return null;
        }
        return filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }
}
