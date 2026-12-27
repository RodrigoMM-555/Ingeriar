<?php

// Álbum de fotos con contraseña (E-41, parte 2). Rutas (?accion=):
//   estado         GET   sin sesión: si el álbum está abierto y a quién escribir, si esta sesión ya es una visita
//                        y si hay una cuenta iniciada (que entra a la galería sin contraseña)
//   entrar         POST  {contrasena, acepto}: abre una visita. 5 fallos en 15 minutos desde la
//                        misma IP → 429. «acepto» es la casilla del aviso (obligatoria)
//   salir          POST  cierra la visita (no la cuenta, si la hay)
// Con configuracion.gestionar:
//   configuracion  GET   si está abierto, si tiene contraseña y cuándo se cambió
//   guardar        POST  {activo, contrasena}: abre o cierra el álbum y, si llega, cambia la
//                        contraseña. Cerrarlo o cambiarla deja fuera a las visitas que había
//
// La contraseña se guarda con password_hash en la base de datos (galeria_album), nunca en la
// configuración del grupo, que es un JSON en storage/ (E-55). Qué puede hacer una visita: server/auth/album.php.

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/registro.php';
require_once __DIR__ . '/../auth/album.php';

function datosPost(): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        responder(['error' => texto('errores.comun.metodo_no_permitido')], 405);
    }
    $datos = json_decode((string) file_get_contents('php://input'), true);
    return is_array($datos) ? $datos : [];
}

try {
    $db = obtenerConexion();
    $accion = $_GET['accion'] ?? '';

    switch ($accion) {
        case 'estado':
            $abierto = estadoAlbum($db)['activo'];
            responder([
                'abierto' => $abierto,
                // E-94: el mismo que sale en la política de privacidad, que también se lee sin cuenta.
                'contacto' => $abierto ? trim((string) (leerConfiguracion()['privacidad_contacto_grupo'] ?? '')) : '',
                'dentro' => visitaAlbumValida($db),
                'cuenta' => usuarioActual() !== null,
            ]);

        case 'entrar':
            $datos = datosPost();
            // Con una cuenta iniciada no hace falta la contraseña: va a la galería de la aplicación.
            if (usuarioActual() !== null) {
                responder(['ok' => true, 'cuenta' => true]);
            }
            $album = estadoAlbum($db);
            if (!$album['activo']) {
                responder(['error' => texto('errores.album.cerrado')], 403);
            }
            $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
            // El bloqueo va antes de mirar la contraseña: bloqueada, ni la buena entra.
            if (intentosAlbum($db, $ip) >= INTENTOS_ALBUM) {
                responder(['error' => texto('errores.album.bloqueado', ['n' => minutosParaReintentar($db, $ip)])], 429);
            }
            if (($datos['acepto'] ?? false) !== true) {
                responder(['error' => texto('errores.album.aceptar_aviso')], 400);
            }
            $contrasena = (string) ($datos['contrasena'] ?? '');
            if ($contrasena === '' || !password_verify($contrasena, (string) $album['contrasena'])) {
                $db->prepare('INSERT INTO galeria_album_intentos (ip) VALUES (?)')->execute([$ip]);
                responder(['error' => texto('errores.album.incorrecta')], 401);
            }
            $db->prepare('DELETE FROM galeria_album_intentos WHERE ip = ?')->execute([$ip]);
            session_regenerate_id(true);
            $_SESSION['album'] = ['version' => $album['version'], 'ultima' => time()];
            registrarAcceso($db, ['id' => null, 'email' => ''], 'entrar', 'album');
            responder(['ok' => true]);

        case 'salir':
            datosPost();
            unset($_SESSION['album']);
            responder(['ok' => true]);

        case 'configuracion':
            exigirUsuario($db);
            exigirPermiso('configuracion.gestionar');
            $album = estadoAlbum($db);
            responder([
                'activo' => $album['activo'],
                'tiene_contrasena' => $album['contrasena'] !== null,
                'cambiada_en' => $album['cambiada_en'],
            ]);

        case 'guardar':
            $datos = datosPost();
            $usuario = exigirUsuario($db);
            exigirPermiso('configuracion.gestionar');
            $anterior = estadoAlbum($db);
            $activo = ($datos['activo'] ?? false) === true;
            $contrasena = (string) ($datos['contrasena'] ?? '');
            if ($contrasena !== '') {
                $error = validarContrasena($contrasena);
                if ($error !== null) {
                    responder(['error' => $error], 400);
                }
            }
            if ($activo && $contrasena === '' && $anterior['contrasena'] === null) {
                responder(['error' => texto('errores.album.sin_contrasena')], 400);
            }
            // Cerrarlo o cambiar la contraseña deja fuera a las visitas de antes.
            $expulsar = $contrasena !== '' || !$activo;
            $db->exec('INSERT IGNORE INTO galeria_album (id) VALUES (1)');
            if ($contrasena !== '') {
                $db->prepare('UPDATE galeria_album SET activo = ?, contrasena_hash = ?, version = version + 1,
                                     cambiada_en = NOW(), cambiada_por = ? WHERE id = 1')
                    ->execute([$activo ? 1 : 0, cifrarContrasena($contrasena), (int) $usuario['id']]);
            } else {
                $db->prepare('UPDATE galeria_album SET activo = ?, version = version + ? WHERE id = 1')
                    ->execute([$activo ? 1 : 0, $expulsar ? 1 : 0]);
            }
            if ($contrasena !== '') {
                registrarAcceso($db, $usuario, 'cambiar_contrasena', 'album');
            }
            if ($activo !== $anterior['activo']) {
                registrarAcceso($db, $usuario, $activo ? 'abrir' : 'cerrar', 'album');
            }
            responder(['ok' => true]);

        default:
            responder(['error' => texto('errores.comun.accion_no_valida')], 400);
    }
} catch (PDOException $error) {
    error_log('Ingeriar: álbum: ' . $error->getMessage());
    responder(['error' => texto('errores.album.base_datos')], 500);
}
