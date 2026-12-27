<?php

// Registro de accesos a documentación sensible (E-06): quién, qué y cuándo.
// No se guardan nombres de educandos en el detalle, solo identificadores, para que
// al borrar un educando vencido no quede rastro de sus datos en el registro.

// E-37: tiempo que se conserva cada anotación, con su IP (decisión del usuario, 2026-12-21).
// La política de privacidad lo dice con texto: si se cambia, hay que publicar otra versión.
const ANOS_REGISTRO_ACCESOS = 1;

// Borra las anotaciones que han pasado el plazo. Se llama al entrar y al anotar un acceso
// nuevo: así no hace falta programar una tarea en el servidor.
function borrarRegistroVencido(PDO $db): void
{
    try {
        $db->prepare('DELETE FROM registro_accesos WHERE fecha < DATE_SUB(NOW(), INTERVAL ? YEAR)')
            ->execute([ANOS_REGISTRO_ACCESOS]);
    } catch (Throwable $error) {
        error_log('Ingeriar: no se pudo vaciar el registro de accesos: ' . $error->getMessage());
    }
}

// E-93: el registro guarda solo identificadores; al enseñarlo se añaden los nombres actuales de las
// personas, los eventos y los documentos. De un evento borrado solo queda su número.
function registroConNombres(PDO $db, array $registros): array
{
    $nombres = fn(string $sql): array => $db->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);
    $usuarios = $nombres("SELECT id, CONCAT(nombre, ' ', apellidos) FROM usuarios");
    $educandos = $nombres("SELECT id, CONCAT(nombre, ' ', apellidos) FROM educandos");
    $eventos = $nombres('SELECT id, nombre FROM eventos');
    $documentos = $nombres('SELECT codigo, nombre FROM documentos_base');
    foreach ($registros as &$registro) {
        $registro['usuario_nombre'] = $usuarios[$registro['id_usuario']] ?? null;
        $registro['educando_nombre'] = $educandos[$registro['id_educando']] ?? null;
        $detalle = (string) $registro['detalle'];
        $registro['detalle_legible'] = $documentos[$detalle] ?? preg_replace_callback(
            '/\bevento (\d+)/',
            fn(array $partes): string => isset($eventos[$partes[1]]) ? '«' . $eventos[$partes[1]] . '»' : $partes[0],
            $detalle
        );
    }
    unset($registro);
    return $registros;
}

function registrarAcceso(
    PDO $db,
    array $usuario,
    string $accion,
    string $recurso,
    ?int $educandoId = null,
    ?string $detalle = null
): void {
    borrarRegistroVencido($db);
    try {
        $db->prepare(
            'INSERT INTO registro_accesos
                (id_usuario, usuario_email, accion, recurso, id_educando, detalle, ip)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            // E-41: las visitas del álbum no tienen usuario.
            isset($usuario['id']) ? (int) $usuario['id'] : null,
            (string) ($usuario['email'] ?? ''),
            $accion,
            $recurso,
            $educandoId,
            $detalle,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $error) {
        // Si falta la tabla (migración sin ejecutar) no se bloquea el acceso,
        // pero se deja constancia en el log de errores de PHP.
        error_log('Ingeriar: no se pudo registrar el acceso: ' . $error->getMessage());
    }
}
