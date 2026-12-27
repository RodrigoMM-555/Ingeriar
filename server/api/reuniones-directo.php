<?php

// Lo que pide a PHP el servidor de reuniones en directo (E-72), server/directo/servidor.py. No usa
// sesión: cada petición va firmada (server/reuniones/Directo.php). Sin una firma válida, 403.
//   punto    {punto, reunion, ver}: si es pedagógico y, con reunión, su acta y su conclusión.
//            ver = si quien lo abre puede ver lo pedagógico; si no puede, 404
//   guardar  {punto, reunion, campo, texto, revision}: como guardar_texto_punto. Quien escribe ya
//            está comprobado: el servidor en directo solo admite a los que le dice PHP

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../idioma/idioma.php';
require_once __DIR__ . '/../reuniones/ServicioReuniones.php';

$datos = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? Directo::abrir('php', (string) file_get_contents('php://input')) : null;
if ($datos === null || !ServicioReuniones::activas()) {
    responder(['error' => texto('errores.comun.sin_permisos')], 403);
}
$ver = $datos['accion'] === 'guardar' || ($datos['ver'] ?? false) === true;
$servicio = new ServicioReuniones(new RepositorioReuniones(obtenerConexion()), ['id' => 0, 'nombre' => '', 'apellidos' => '',
    'permisos' => $ver ? ['reuniones.ver_pedagogicos'] : []]);
try {
    responder(match ($datos['accion']) {
        'punto' => $servicio->puntoEnDirecto((int) $datos['punto'], isset($datos['reunion']) ? (int) $datos['reunion'] : null),
        'guardar' => $servicio->guardarTexto((int) $datos['punto'], (int) $datos['reunion'], $datos['campo'], $datos['texto'],
            $datos['revision'], true),
    });
} catch (ErrorReunion $error) {
    responder(['error' => $error->getMessage()] + $error->datos, $error->getCode());
}
