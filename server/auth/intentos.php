<?php

// E-94: límite de intentos en la pantalla de acceso (login.php). Se cuentan por cuenta e IP a la vez: así, quien
// falla con la cuenta de otra persona no la deja sin entrar desde su casa, y una familia que comparte
// conexión no se bloquea entera.

const INTENTOS_LOGIN = 10;
const MINUTOS_BLOQUEO_LOGIN = 15;

// Con qué se cuentan los fallos. Si la cuenta existe, por su id: MySQL da por iguales correos escritos con otras
// mayúsculas o tildes, y contar lo escrito dejaría saltarse el límite. Va resumido: en ese campo se puede escribir
// cualquier cosa, hasta una contraseña por error.
function claveIntentos(?int $idUsuario, string $email = ''): string
{
    return hash('sha256', $idUsuario !== null ? 'usuario:' . $idUsuario : 'email:' . strtolower($email));
}

// Minutos que faltan para poder probar otra vez, o 0 si no está bloqueada. Sin la tabla (migración sin
// ejecutar) no hay límite: es mejor que dejar a todo el mundo fuera.
function minutosBloqueoLogin(PDO $db, string $clave, string $ip): int
{
    try {
        $db->exec('DELETE FROM login_intentos WHERE fecha < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        $stmt = $db->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(fecha, INTERVAL ? MINUTE))
             FROM login_intentos
             WHERE cuenta = ? AND ip = ? AND fecha > DATE_SUB(NOW(), INTERVAL ? MINUTE)
             ORDER BY fecha DESC'
        );
        $stmt->execute([MINUTOS_BLOQUEO_LOGIN, $clave, $ip, MINUTOS_BLOQUEO_LOGIN]);
        $segundos = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $error) {
        if ($error->getCode() === '42S02') {
            return 0;
        }
        throw $error;
    }
    // Se abre cuando caduca el décimo fallo más reciente.
    return count($segundos) < INTENTOS_LOGIN ? 0 : max(1, (int) ceil((int) $segundos[INTENTOS_LOGIN - 1] / 60));
}

function anotarIntentoFallido(PDO $db, string $clave, string $ip): void
{
    cambiarIntentos($db, 'INSERT INTO login_intentos (cuenta, ip) VALUES (?, ?)', [$clave, $ip]);
}

// Al entrar, los de esa IP; sin IP (contraseña nueva), todos los de la cuenta.
function olvidarIntentos(PDO $db, string $clave, ?string $ip = null): void
{
    $ip === null
        ? cambiarIntentos($db, 'DELETE FROM login_intentos WHERE cuenta = ?', [$clave])
        : cambiarIntentos($db, 'DELETE FROM login_intentos WHERE cuenta = ? AND ip = ?', [$clave, $ip]);
}

function cambiarIntentos(PDO $db, string $sql, array $valores): void
{
    try {
        $db->prepare($sql)->execute($valores);
    } catch (PDOException $error) {
        if ($error->getCode() !== '42S02') {
            throw $error;
        }
    }
}
