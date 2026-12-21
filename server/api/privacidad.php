<?php

// Política de privacidad (E-37). Rutas (?accion=):
//   ver           GET   la versión publicada; se puede leer sin iniciar sesión. Con sesión dice
//                       además si falta aceptarla. &version= pide una anterior (solo administrador)
//   aceptar       POST  {version}: el usuario de la sesión acepta la versión actual
// Con configuracion.gestionar:
//   estado        GET   versiones, quién falta por aceptarla y datos sin rellenar
//   vista_previa  GET   el borrador con los datos actuales, y su huella
//   publicar      POST  {huella, requiere_aceptacion}: publica el borrador que se ha revisado

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/../dominio/PoliticaPrivacidad.php';

function exigirPost(): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
    }
    $datos = json_decode((string) file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

function configuracionGrupo(): array
{
    $configuracion = json_decode((string) @file_get_contents(__DIR__ . '/../data/config.php'), true);
    return is_array($configuracion) ? $configuracion : [];
}

try {
    $db = obtenerConexion();
    $accion = $_GET['accion'] ?? '';

    switch ($accion) {
        case 'ver':
            $version = null;
            if (isset($_GET['version'])) {
                exigirUsuario($db);
                exigirPermiso('configuracion.gestionar');
                $version = (int) $_GET['version'];
            }
            $politica = PoliticaPrivacidad::publicada($db, $version);
            if ($version !== null && $politica === null) {
                responder(['error' => texto('errores.privacidad.no_existe')], 404);
            }
            $sesion = usuarioActual();
            responder([
                'politica' => $politica,
                'sesion' => $sesion !== null,
                'pendiente' => $sesion !== null && PoliticaPrivacidad::pendiente($db, (int) $sesion['id']),
            ]);

        case 'aceptar':
            $datos = exigirPost();
            // El usuario sale de la sesión, nunca de la petición: nadie acepta por otra persona.
            $usuario = exigirUsuario($db, false);
            $politica = PoliticaPrivacidad::publicada($db);
            if ($politica === null) {
                responder(['error' => texto('errores.privacidad.no_existe')], 404);
            }
            // Si se ha publicado otra versión mientras la leía, tiene que leer la nueva.
            if ((int) ($datos['version'] ?? 0) !== $politica['version']) {
                responder(['error' => texto('errores.privacidad.version_cambiada')], 409);
            }
            PoliticaPrivacidad::aceptar($db, (int) $usuario['id'], $politica['version']);
            responder(['ok' => true]);

        case 'estado':
            exigirUsuario($db);
            exigirPermiso('configuracion.gestionar');
            $configuracion = configuracionGrupo();
            $actual = PoliticaPrivacidad::publicada($db);
            responder([
                'versiones' => PoliticaPrivacidad::versiones($db),
                'pendientes' => PoliticaPrivacidad::usuariosPendientes($db),
                'faltan' => PoliticaPrivacidad::datosQueFaltan($configuracion),
                // El texto o los datos del grupo han cambiado desde la última publicación.
                'borrador_distinto' => $actual !== null
                    && $actual['contenido'] !== PoliticaPrivacidad::borrador($configuracion),
            ]);

        case 'vista_previa':
            exigirUsuario($db);
            exigirPermiso('configuracion.gestionar');
            $contenido = PoliticaPrivacidad::borrador(configuracionGrupo());
            responder(['contenido' => $contenido, 'huella' => PoliticaPrivacidad::huella($contenido)]);

        case 'publicar':
            $datos = exigirPost();
            $usuario = exigirUsuario($db);
            exigirPermiso('configuracion.gestionar');
            $configuracion = configuracionGrupo();
            if (PoliticaPrivacidad::datosQueFaltan($configuracion)) {
                responder(['error' => texto('errores.privacidad.faltan_datos')], 400);
            }
            $contenido = PoliticaPrivacidad::borrador($configuracion);
            if (!hash_equals(PoliticaPrivacidad::huella($contenido), (string) ($datos['huella'] ?? ''))) {
                responder(['error' => texto('errores.privacidad.borrador_cambiado')], 409);
            }
            $version = PoliticaPrivacidad::publicar(
                $db,
                $contenido,
                ($datos['requiere_aceptacion'] ?? true) !== false,
                (int) $usuario['id']
            );
            registrarAcceso($db, $usuario, 'publicar', 'politica_privacidad', null, 'version ' . $version);
            responder(['ok' => true, 'version' => $version]);

        default:
            responder(['error' => texto('errores.comun.accion_no_valida')], 400);
    }
} catch (PDOException $error) {
    error_log('Ingeriar: política de privacidad: ' . $error->getMessage());
    responder(['error' => texto('errores.privacidad.base_datos')], 500);
}
