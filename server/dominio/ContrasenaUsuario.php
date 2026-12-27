<?php

require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/intentos.php';

// Contraseña provisional y último cambio de contraseña de cada usuario (E-52).
//
// Tabla usuarios_contrasena, aparte de usuarios para que no salga en su formulario ni en las
// exportaciones. Sin fila, la contraseña es definitiva y nunca se ha cambiado desde E-52.
// - provisional: la puso el administrador (alta o cambio). Hasta cambiarla, exigirUsuario()
//   no deja hacer nada más.
// - cambiada_en: las sesiones iniciadas antes se cierran (así se cierran las demás sesiones
//   del usuario al cambiarla).
class ContrasenaUsuario
{
    // ['provisional' => bool, 'cambiada_en' => marca de tiempo Unix o null].
    public static function estado(PDO $db, int $usuarioId): array
    {
        try {
            // UNIX_TIMESTAMP() usa la misma zona horaria que NOW() al guardar: se compara bien
            // con time() de PHP aunque las dos zonas no coincidan.
            $stmt = $db->prepare(
                'SELECT provisional, UNIX_TIMESTAMP(cambiada_en) AS cambiada_en
                 FROM usuarios_contrasena WHERE id_usuario = ?'
            );
            $stmt->execute([$usuarioId]);
            $fila = $stmt->fetch();
        } catch (PDOException $error) {
            // Sin la tabla (migración sin ejecutar) nadie tiene contraseña provisional.
            if ($error->getCode() === '42S02') {
                return ['provisional' => false, 'cambiada_en' => null];
            }
            throw $error;
        }
        return [
            'provisional' => (bool) ($fila['provisional'] ?? false),
            'cambiada_en' => isset($fila['cambiada_en']) ? (int) $fila['cambiada_en'] : null,
        ];
    }

    // El administrador ha puesto la contraseña (alta o cambio): el usuario debe cambiarla al
    // entrar, y se cierran las sesiones que tuviera abiertas.
    public static function marcarProvisional(PDO $db, int $usuarioId): void
    {
        self::guardarEstado($db, $usuarioId, true);
    }

    // El usuario ha elegido su contraseña: deja de ser provisional y se cierran las demás
    // sesiones. Quien llama renueva la sesión actual para que no se cierre también.
    public static function marcarDefinitiva(PDO $db, int $usuarioId): void
    {
        self::guardarEstado($db, $usuarioId, false);
    }

    // El propio usuario cambia su contraseña: guarda el hash nuevo y la marca como definitiva.
    public static function cambiarPropia(PDO $db, int $usuarioId, string $nueva): void
    {
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE usuarios SET `contraseña` = ? WHERE id = ?')
                ->execute([cifrarContrasena($nueva), $usuarioId]);
            self::marcarDefinitiva($db, $usuarioId);
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }

    private static function guardarEstado(PDO $db, int $usuarioId, bool $provisional): void
    {
        $db->prepare(
            'INSERT INTO usuarios_contrasena (id_usuario, provisional, cambiada_en) VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE provisional = ?, cambiada_en = NOW()'
        )->execute([$usuarioId, $provisional ? 1 : 0, $provisional ? 1 : 0]);
        // E-94: con una contraseña nueva, quien estaba bloqueado puede entrar ya.
        olvidarIntentos($db, claveIntentos($usuarioId));
    }
}
