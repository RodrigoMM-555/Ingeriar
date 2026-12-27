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
    //   puntos, actas      GET   {buscar?}: archivos, por rondas (E-67)
    //   propuesta          GET   {dia?}: fecha y lugar con los que empieza una reunión nueva (E-73)
    //   guardar_reunion    POST  {id?, fecha, lugar}; al crearla entran los puntos en espera
    //   anular_reunion     POST  {id}: sus puntos vuelven a la espera
    //   guardar_apartado   POST  {id?, nombre, comision, reunion}; reunion null = predeterminado
    //   apartados_base     GET   los predeterminados y las comisiones, para Configuración (E-75)
    //   quitar_apartado    POST  {id, reunion, quitar}: un predeterminado, solo en esa reunión (E-75)
    //   ordenar_apartados  POST  {ids}: los predeterminados, en su orden nuevo
    //   borrar_apartado    POST  {id}: sus puntos se quedan sin apartado
    //   guardar_punto      POST  {id?, titulo, explicacion, apartado, pedagogico, reunion};
    //                            reunion null = en espera
    //   borrar_punto       POST  {id}
    //   responder_punto    POST  {id, texto}: la respuesta propia; vacía, se quita
    //   avisar_asistencia  POST  {id, ira}: true, false o null (sin decir nada)
    // E-65, con la reunión en curso (en las de un punto, id es el punto y reunion, la reunión):
    //   cambios              GET   {id}: versión y estado, para saber si hay que volver a cargar
    //   directo              GET   {id}: pase para el servidor en directo (E-72), si lo hay
    //   personas             GET   {id}: quién puede participar y si ha asistido
    //   iniciar_reunion      POST  {id}: quien la empieza es el encargado
    //   terminar_reunion     POST  {id, mover}: mover = los puntos sin tachar pasan a la próxima
    //   entrar               POST  {id, papel, relevar}: encargado, acta o participante
    //   corregir_asistencia  POST  {id, usuario, asistio}
    //   tachar_punto         POST  {id, reunion, tachado}
    //   mover_punto          POST  {id, reunion, mover}: a la próxima o a la espera; false, lo devuelve
    //   guardar_texto_punto  POST  {id, reunion, campo, texto, revision}: campo = acta o conclusion
    // E-66, tareas:
    //   destinatarios        GET   {punto}: personas y cargos a los que se les puede dar una tarea suya
    //   guardar_tarea        POST  {id?, punto o anterior, reunion, texto, personas, cargos, fecha}; sin fecha, para
    //                              la próxima reunión
    //   borrar_tarea         POST  {id}
    //   revisar_tarea        POST  {id, reunion, resultado, nota, fecha}: pendiente, hecha o no_hace_falta
    //   marcar_tarea         POST  {id, hecha}: quien la tiene
    //   historial_tarea      GET   {id}: de dónde viene y en qué ha acabado (E-80)
    //   mis_tareas           GET   las pendientes de quien pregunta
    // E-69, archivos y enlaces de un punto, y encuestas:
    //   adjunto              GET   {id, descargar?}: el archivo
    //   subir_adjunto        POST  formulario {punto, nombre?, archivo}
    //   guardar_enlace       POST  {punto, nombre?, enlace}
    //   borrar_adjunto       POST  {id}
    //   crear_encuesta       POST  {punto, reunion, pregunta, opciones, varias, anonima}
    //   votar                POST  {id, opciones}: identificadores
    //   cerrar_encuesta, borrar_encuesta  POST  {id}
    // E-67, archivos:
    //   hoja_puntos          GET   {id, version?}: los puntos de una reunión, con aspecto de acta (E-77)
    //   pdf_puntos           GET   {id, version?, descargar?}: lo mismo en PDF, creado al pedirlo
    //   hoja_acta            GET   {id, version?}: lo que dice un acta; null si solo está en PDF
    //   acta                 GET   {id, version?, descargar?}: el PDF; version = monitores o comite
    //   archivar_acta        POST  {id}: la reunión; crea los PDF
    //   reabrir_acta         POST  {id}: para corregirla; al archivarla otra vez es otra versión
    //   borrar_reunion       POST  {id}: una terminada, con sus puntos, tareas y actas (E-75)
    public const ACCIONES = [
        'reunion' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'calendario' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'puntos' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'actas' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'hoja_puntos' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'pdf_puntos' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'hoja_acta' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'acta' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'archivar_acta' => ['metodo' => 'POST', 'permisos' => ['reuniones.revisar_actas']],
        'reabrir_acta' => ['metodo' => 'POST', 'permisos' => ['reuniones.revisar_actas']],
        'borrar_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.borrar']],
        'propuesta' => ['metodo' => 'GET', 'permisos' => ['reuniones.gestionar']],
        'guardar_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'anular_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        // Cuál de los dos hace falta depende del apartado: lo comprueba el servicio.
        'guardar_apartado' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar', 'configuracion.gestionar']],
        'borrar_apartado' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar', 'configuracion.gestionar']],
        'apartados_base' => ['metodo' => 'GET', 'permisos' => ['configuracion.gestionar']],
        'ordenar_apartados' => ['metodo' => 'POST', 'permisos' => ['configuracion.gestionar']],
        'quitar_apartado' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'guardar_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'borrar_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'responder_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'avisar_asistencia' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'cambios' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'directo' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'personas' => ['metodo' => 'GET', 'permisos' => ['reuniones.gestionar']],
        'iniciar_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'terminar_reunion' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'entrar' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'corregir_asistencia' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'tachar_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'mover_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'guardar_texto_punto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'destinatarios' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'guardar_tarea' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'borrar_tarea' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'revisar_tarea' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'marcar_tarea' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'historial_tarea' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'mis_tareas' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'adjunto' => ['metodo' => 'GET', 'permisos' => ['reuniones.participar']],
        'subir_adjunto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'guardar_enlace' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'borrar_adjunto' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'crear_encuesta' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'votar' => ['metodo' => 'POST', 'permisos' => ['reuniones.participar']],
        'cerrar_encuesta' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
        'borrar_encuesta' => ['metodo' => 'POST', 'permisos' => ['reuniones.gestionar']],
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
        if ($accion === 'subir_adjunto') {
            // Con un archivo mayor que post_max_size, PHP lo deja todo vacío.
            if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > tamanoMaximoArchivos()) {
                responder(['error' => texto('errores.reuniones.archivo_grande', ['n' => intdiv(tamanoMaximoArchivos(), 1024 * 1024)])], 413);
            }
            $datos = $_POST;
        }
        try {
            responder(match ($accion) {
                'reunion' => $this->servicio->pantallaReunion(self::id($datos, 'id')),
                'calendario' => ['reuniones' => $this->servicio->calendario()],
                'puntos' => ['rondas' => $this->servicio->archivoPuntos($datos['buscar'] ?? null)],
                'actas' => $this->servicio->archivoActas($datos['buscar'] ?? null),
                'hoja_puntos' => ['hoja' => $this->servicio->hojaPuntos((int) self::id($datos, 'id'), $datos['version'] ?? null)],
                'pdf_puntos' => $this->enviarPdf($this->servicio->pdfPuntos((int) self::id($datos, 'id'), $datos['version'] ?? null),
                    !empty($datos['descargar'])),
                'hoja_acta' => $this->servicio->hojaActa((int) self::id($datos, 'id'), $datos['version'] ?? null),
                'acta' => $this->enviarPdf($this->servicio->archivoActa((int) self::id($datos, 'id'), $datos['version'] ?? null),
                    !empty($datos['descargar'])),
                'archivar_acta' => $this->hecho(fn() => $this->servicio->archivarActa((int) self::id($datos, 'id'))),
                'reabrir_acta' => $this->hecho(fn() => $this->servicio->reabrirActa((int) self::id($datos, 'id'))),
                'borrar_reunion' => $this->hecho(fn() => $this->servicio->borrarReunion((int) self::id($datos, 'id'))),
                'propuesta' => $this->servicio->propuesta($datos['dia'] ?? null),
                'guardar_reunion' => ['id' => $this->servicio->guardarReunion(self::id($datos, 'id'), $datos)],
                'anular_reunion' => $this->hecho(fn() => $this->servicio->anularReunion((int) self::id($datos, 'id'))),
                'guardar_apartado' => ['id' => $this->servicio->guardarApartado(self::id($datos, 'id'), $datos)],
                'apartados_base' => $this->servicio->apartadosBase(),
                'quitar_apartado' => $this->hecho(fn() => $this->servicio->quitarApartado(
                    (int) self::id($datos, 'id'), (int) self::id($datos, 'reunion'), ($datos['quitar'] ?? true) !== false)),
                'ordenar_apartados' => $this->hecho(fn() => $this->servicio->ordenarApartados((array) ($datos['ids'] ?? []))),
                'borrar_apartado' => $this->hecho(fn() => $this->servicio->borrarApartado((int) self::id($datos, 'id'))),
                'guardar_punto' => ['id' => $this->servicio->guardarPunto(self::id($datos, 'id'), $datos)],
                'borrar_punto' => $this->hecho(fn() => $this->servicio->borrarPunto((int) self::id($datos, 'id'))),
                'responder_punto' => $this->hecho(fn() => $this->servicio->responderPunto(
                    (int) self::id($datos, 'id'), $datos['texto'] ?? null)),
                'avisar_asistencia' => $this->hecho(fn() => $this->servicio->avisarAsistencia(
                    (int) self::id($datos, 'id'), $datos['ira'] ?? null)),
                'cambios' => $this->servicio->cambios((int) self::id($datos, 'id')),
                'directo' => $this->servicio->directo((int) self::id($datos, 'id')),
                'personas' => ['personas' => $this->servicio->personas((int) self::id($datos, 'id'))],
                'iniciar_reunion' => $this->hecho(fn() => $this->servicio->iniciarReunion((int) self::id($datos, 'id'))),
                'terminar_reunion' => $this->hecho(fn() => $this->servicio->terminarReunion(
                    (int) self::id($datos, 'id'), ($datos['mover'] ?? true) !== false)),
                'entrar' => $this->hecho(fn() => $this->servicio->entrar(
                    (int) self::id($datos, 'id'), $datos['papel'] ?? null, ($datos['relevar'] ?? false) === true)),
                'corregir_asistencia' => $this->hecho(fn() => $this->servicio->corregirAsistencia(
                    (int) self::id($datos, 'id'), (int) self::id($datos, 'usuario'), ($datos['asistio'] ?? false) === true)),
                'tachar_punto' => $this->hecho(fn() => $this->servicio->tacharPunto(
                    (int) self::id($datos, 'id'), (int) self::id($datos, 'reunion'), ($datos['tachado'] ?? true) !== false)),
                'mover_punto' => $this->hecho(fn() => $this->servicio->moverPunto(
                    (int) self::id($datos, 'id'), (int) self::id($datos, 'reunion'), ($datos['mover'] ?? true) !== false)),
                'guardar_texto_punto' => $this->servicio->guardarTexto((int) self::id($datos, 'id'),
                    (int) self::id($datos, 'reunion'), $datos['campo'] ?? null, $datos['texto'] ?? null, $datos['revision'] ?? null),
                'destinatarios' => $this->servicio->destinatarios((int) self::id($datos, 'punto')),
                'guardar_tarea' => ['id' => $this->servicio->guardarTarea(self::id($datos, 'id'), $datos)],
                'borrar_tarea' => $this->hecho(fn() => $this->servicio->borrarTarea((int) self::id($datos, 'id'))),
                'revisar_tarea' => $this->hecho(fn() => $this->servicio->revisarTarea(
                    (int) self::id($datos, 'id'), (int) self::id($datos, 'reunion'), $datos)),
                'marcar_tarea' => $this->hecho(fn() => $this->servicio->marcarTarea(
                    (int) self::id($datos, 'id'), ($datos['hecha'] ?? true) !== false)),
                'historial_tarea' => $this->servicio->historialTarea((int) self::id($datos, 'id')),
                'mis_tareas' => ['tareas' => $this->servicio->misTareas()],
                'adjunto' => $this->enviarAdjunto($this->servicio->archivoAdjunto((int) self::id($datos, 'id')), !empty($datos['descargar'])),
                'subir_adjunto' => ['id' => $this->servicio->subirAdjunto((int) self::id($datos, 'punto'),
                    is_string($_FILES['archivo']['name'] ?? null) ? $_FILES['archivo'] : null, $datos['nombre'] ?? null)],
                'guardar_enlace' => ['id' => $this->servicio->guardarEnlace((int) self::id($datos, 'punto'),
                    $datos['enlace'] ?? null, $datos['nombre'] ?? null)],
                'borrar_adjunto' => $this->hecho(fn() => $this->servicio->borrarAdjunto((int) self::id($datos, 'id'))),
                'crear_encuesta' => ['id' => $this->servicio->crearEncuesta($datos)],
                'votar' => $this->hecho(fn() => $this->servicio->votar((int) self::id($datos, 'id'), $datos['opciones'] ?? null)),
                'cerrar_encuesta' => $this->hecho(fn() => $this->servicio->cerrarEncuesta((int) self::id($datos, 'id'))),
                'borrar_encuesta' => $this->hecho(fn() => $this->servicio->borrarEncuesta((int) self::id($datos, 'id'))),
            });
        } catch (ErrorReunion $error) {
            responder(['error' => $error->getMessage()] + $error->datos, $error->getCode());
        }
    }

    // $archivo: nombre y ruta (de archivoActa) o contenido (de pdfPuntos).
    private function enviarPdf(array $archivo, bool $descargar): never
    {
        header('Content-Type: application/pdf');
        header('Content-Length: ' . (isset($archivo['ruta']) ? filesize($archivo['ruta']) : strlen($archivo['contenido'])));
        header('Content-Disposition: ' . ($descargar ? 'attachment' : 'inline') . '; filename="' . $archivo['nombre'] . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        if (isset($archivo['ruta'])) {
            readfile($archivo['ruta']);
        } else {
            echo $archivo['contenido'];
        }
        exit;
    }

    private function enviarAdjunto(array $archivo, bool $descargar): never
    {
        header('Content-Type: ' . $archivo['tipo']);
        header('Content-Length: ' . filesize($archivo['ruta']));
        header('Content-Disposition: ' . ($descargar ? 'attachment' : 'inline') . '; filename="' . $archivo['corto']
            . "\"; filename*=UTF-8''" . rawurlencode($archivo['nombre']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($archivo['ruta']);
        exit;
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
