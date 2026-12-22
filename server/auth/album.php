<?php

// E-41 (parte 2): visitas del álbum de fotos. Desde la pantalla de acceso se entra a la galería
// con la contraseña del álbum (galeria_album), sin cuenta: así la ven también antiguos miembros.
// La visita solo puede ver y descargar fotos (galeria.php, listar y ver); no tiene cargos ni
// permisos. Va en la misma sesión de PHP que una cuenta, pero en su propia clave
// ($_SESSION['album']): no es un usuario y nada que pida exigirUsuario() la acepta.
//
// Se cierra al salir, por inactividad (los mismos minutos que una cuenta), al cerrar el álbum o
// al cambiar su contraseña: cada cambio sube «version» y la visita guarda con cuál entró.

require_once __DIR__ . '/sesion.php';

// Contraseñas mal escritas desde una misma IP antes de bloquearla, y durante cuánto tiempo
// (decisión del usuario: 5 intentos cada 15 minutos).
const INTENTOS_ALBUM = 5;
const MINUTOS_BLOQUEO_ALBUM = 15;

// Estado del álbum: ['activo' => bool, 'contrasena' => ?hash, 'version' => int, 'cambiada_en' => ?fecha].
// Sin la tabla (migración sin ejecutar) o sin contraseña, el álbum está cerrado.
function estadoAlbum(PDO $db): array
{
    $cerrado = ['activo' => false, 'contrasena' => null, 'version' => 0, 'cambiada_en' => null];
    try {
        $fila = $db->query('SELECT activo, contrasena_hash, version, cambiada_en FROM galeria_album WHERE id = 1')->fetch();
    } catch (PDOException) {
        return $cerrado;
    }
    if (!$fila) {
        return $cerrado;
    }
    return [
        'activo' => (bool) $fila['activo'] && $fila['contrasena_hash'] !== null,
        'contrasena' => $fila['contrasena_hash'],
        'version' => (int) $fila['version'],
        'cambiada_en' => $fila['cambiada_en'],
    ];
}

// Minutos sin actividad tras los que se cierra una sesión (E-18; 0 = sin límite).
function minutosInactividad(): int
{
    $configuracion = json_decode((string) @file_get_contents(__DIR__ . '/../data/config.php'), true);
    return max(0, (int) ($configuracion['sesion_inactividad_minutos'] ?? 0));
}

// ¿Hay una visita del álbum válida en esta sesión? Si ya no vale, se quita.
function visitaAlbumValida(PDO $db): bool
{
    $visita = $_SESSION['album'] ?? null;
    if (!is_array($visita)) {
        return false;
    }
    $album = estadoAlbum($db);
    $minutos = minutosInactividad();
    $inactiva = $minutos > 0 && time() - (int) ($visita['ultima'] ?? 0) > $minutos * 60;
    if (!$album['activo'] || (int) ($visita['version'] ?? -1) !== $album['version'] || $inactiva) {
        unset($_SESSION['album']);
        return false;
    }
    $_SESSION['album']['ultima'] = time();
    return true;
}

// Para las acciones que admiten visitas: sin visita válida, 401. «album_cerrado» le dice al
// cliente que vuelva a pedir la contraseña (y no que mande a la pantalla de acceso).
function exigirVisitaAlbum(PDO $db): void
{
    if (!visitaAlbumValida($db)) {
        responder(['error' => texto('errores.album.sin_visita'), 'album_cerrado' => true], 401);
    }
}

// Fallos recientes desde esta IP; los de hace más de un día se borran.
function intentosAlbum(PDO $db, string $ip): int
{
    $db->exec('DELETE FROM galeria_album_intentos WHERE fecha < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $stmt = $db->prepare(
        'SELECT COUNT(*) FROM galeria_album_intentos WHERE ip = ? AND fecha >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
    );
    $stmt->execute([$ip, MINUTOS_BLOQUEO_ALBUM]);
    return (int) $stmt->fetchColumn();
}

// Minutos que faltan para que esta IP pueda volver a intentarlo (al menos 1): hasta que caduque
// el quinto fallo más reciente, porque entonces ya no hay cinco en la ventana.
function minutosParaReintentar(PDO $db, string $ip): int
{
    $stmt = $db->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(fecha, INTERVAL ? MINUTE))
         FROM galeria_album_intentos
         WHERE ip = ? AND fecha >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
         ORDER BY fecha DESC'
    );
    $stmt->execute([MINUTOS_BLOQUEO_ALBUM, $ip, MINUTOS_BLOQUEO_ALBUM]);
    $segundos = $stmt->fetchAll(PDO::FETCH_COLUMN);
    return max(1, (int) ceil(((int) ($segundos[INTENTOS_ALBUM - 1] ?? end($segundos) ?: 60)) / 60));
}
