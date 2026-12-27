<?php

require_once __DIR__ . '/Modelo.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../idioma/idioma.php';

// Educando (tabla educandos). Reúne las reglas que antes estaban repetidas en varias rutas:
// su sección, si sigue activo, si un usuario es su tutor y qué archivos tiene.
class Educando extends Modelo
{
    protected const TABLA = 'educandos';
    protected const COLUMNAS = [
        'nombre' => 'nombre',
        'apellidos' => 'apellidos',
        'DNI' => 'dni',
        'naz' => 'nacimiento',
        'fecha_baja' => 'fechaBaja',
    ];

    public string $nombre = '';
    public string $apellidos = '';
    public string $dni = '';
    public ?string $nacimiento = null;
    public ?string $fechaBaja = null;

    // Activo = no se ha dado de baja (E-06).
    public function estaActivo(): bool
    {
        return $this->fechaBaja === null;
    }

    // Sección según su edad al empezar la ronda de la fecha indicada (hoy por defecto).
    public function seccion(array $catalogoSecciones, ?DateTimeImmutable $fecha = null): ?string
    {
        return seccionDeEducandoConCatalogo($this->nacimiento, $catalogoSecciones, $fecha);
    }

    // Carpeta de sus archivos dentro de la ronda y la sección: «12-ana-garcia-lopez».
    public function carpeta(): string
    {
        return nombreCarpetaEducando((int) $this->id, $this->nombre, $this->apellidos);
    }

    // ¿Es este usuario tutor de este educando activo?
    public static function esTutorDe(PDO $db, int $usuarioId, int $educandoId): bool
    {
        $stmt = $db->prepare(
            'SELECT 1 FROM usuarios_educandos ue
             JOIN educandos e ON e.id = ue.id_educando
             WHERE ue.id_usuario = ? AND ue.id_educando = ? AND e.fecha_baja IS NULL'
        );
        $stmt->execute([$usuarioId, $educandoId]);
        return (bool) $stmt->fetchColumn();
    }

    // Educandos vinculados a un tutor (por defecto, solo los activos).
    public static function deTutor(PDO $db, int $usuarioId, bool $soloActivos = true): array
    {
        return static::donde(
            $db,
            '`id` IN (SELECT id_educando FROM usuarios_educandos WHERE id_usuario = ?)'
                . ($soloActivos ? ' AND `fecha_baja` IS NULL' : ''),
            [$usuarioId],
            '`naz` IS NULL, `naz` DESC, `apellidos`, `nombre`'
        );
    }

    // Dados de baja en o antes de la fecha límite: su plazo de conservación ha vencido.
    public static function vencidos(PDO $db, string $fechaLimite): array
    {
        return static::donde(
            $db,
            '`fecha_baja` IS NOT NULL AND `fecha_baja` <= ?',
            [$fechaLimite],
            '`fecha_baja`, `apellidos`, `nombre`'
        );
    }

    // Rutas (relativas a storage/documentos) de todos sus archivos: entregas de
    // circulares y documentación de inscripción (E-14).
    public function archivos(PDO $db): array
    {
        $stmt = $db->prepare(
            'SELECT archivo_entrega FROM educandos_asistencias
             WHERE id_educando = ? AND archivo_entrega IS NOT NULL'
        );
        $stmt->execute([$this->id]);
        $archivos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($db->query("SHOW TABLES LIKE 'documentos_educando'")->fetchColumn()) {
            $stmt = $db->prepare('SELECT archivo FROM documentos_educando WHERE id_educando = ?');
            $stmt->execute([$this->id]);
            $archivos = [...$archivos, ...$stmt->fetchAll(PDO::FETCH_COLUMN)];
        }
        // E-21: autorizaciones de ausencia de los eventos.
        if ($db->query("SHOW TABLES LIKE 'ausencias_evento'")->fetchColumn()) {
            $stmt = $db->prepare('SELECT archivo FROM ausencias_evento WHERE id_educando = ?');
            $stmt->execute([$this->id]);
            $archivos = [...$archivos, ...$stmt->fetchAll(PDO::FETCH_COLUMN)];
        }
        return $archivos;
    }

    // Borra el educando y todo lo que depende de él. Se borra explícitamente porque en
    // bases creadas con el instalador antiguo no hay claves foráneas en cascada.
    // Los archivos los borra quien llama, después de confirmar la transacción.
    public function borrarConDependencias(PDO $db): void
    {
        if ($db->query("SHOW TABLES LIKE 'documentos_educando'")->fetchColumn()) {
            $db->prepare('DELETE FROM documentos_educando WHERE id_educando = ?')->execute([$this->id]);
        }
        if ($db->query("SHOW TABLES LIKE 'ausencias_evento'")->fetchColumn()) {
            $db->prepare('DELETE FROM ausencias_evento WHERE id_educando = ?')->execute([$this->id]);
        }
        // E-20: sus permisos (WhatsApp, volver solo, vehículo e imagen).
        if ($db->query("SHOW TABLES LIKE 'educandos_permisos'")->fetchColumn()) {
            $db->prepare('DELETE FROM educandos_permisos WHERE id_educando = ?')->execute([$this->id]);
        }
        $db->prepare('DELETE FROM educandos_asistencias WHERE id_educando = ?')->execute([$this->id]);
        $db->prepare('DELETE FROM usuarios_educandos WHERE id_educando = ?')->execute([$this->id]);
        $this->borrar($db);
    }

    // Lo que se perdería al borrarlo (E-86): número de fichas, respuestas a eventos, circulares
    // y autorizaciones de ausencia.
    public function contenido(PDO $db): array
    {
        $contar = function (string $sql) use ($db): int {
            $stmt = $db->prepare($sql);
            $stmt->execute([$this->id]);
            return (int) $stmt->fetchColumn();
        };
        return [
            'fichas' => $contar('SELECT COUNT(*) FROM documentos_educando WHERE id_educando = ?'),
            'asistencias' => $contar('SELECT COUNT(*) FROM educandos_asistencias WHERE id_educando = ?'),
            'circulares' => $contar('SELECT COUNT(archivo_entrega) FROM educandos_asistencias WHERE id_educando = ?'),
            'ausencias' => $contar('SELECT COUNT(*) FROM ausencias_evento WHERE id_educando = ?'),
        ];
    }

    // Tutores que se quedarían sin ningún educando al borrar estos. Solo los que no tienen
    // ningún otro cargo: tutores y, desde E-42, comité sin cargos adicionales (quien lleva
    // tesorería, por ejemplo, sigue haciendo falta).
    public static function tutoresSinOtros(PDO $db, array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $db->prepare(
            "SELECT u.id, u.nombre, u.apellidos, u.email
             FROM usuarios u
             WHERE EXISTS (SELECT 1 FROM usuarios_roles ur
                           WHERE ur.id_usuario = u.id AND ur.codigo_rol IN ('tutor', 'comite'))
               AND NOT EXISTS (SELECT 1 FROM usuarios_roles ur
                               WHERE ur.id_usuario = u.id AND ur.codigo_rol NOT IN ('tutor', 'comite'))
               AND EXISTS (SELECT 1 FROM usuarios_educandos ue
                           WHERE ue.id_usuario = u.id AND ue.id_educando IN ({$marcas}))
               AND NOT EXISTS (SELECT 1 FROM usuarios_educandos ue
                               WHERE ue.id_usuario = u.id AND ue.id_educando NOT IN ({$marcas}))
             ORDER BY u.apellidos, u.nombre"
        );
        $stmt->execute([...$ids, ...$ids]);
        return $stmt->fetchAll();
    }

    // Borra para siempre estos educandos con todo lo suyo y las cuentas de los tutores elegidos
    // que se queden sin ninguno (E-06 y E-86). En la base, todo o nada; los archivos, después de
    // confirmarlo. Devuelve cuántos archivos ha borrado.
    public static function eliminar(PDO $db, array $educandos, array $tutores): int
    {
        $archivos = [];
        foreach ($educandos as $educando) {
            $archivos = [...$archivos, ...$educando->archivos($db)];
        }
        $db->beginTransaction();
        try {
            foreach ($educandos as $educando) {
                $educando->borrarConDependencias($db);
            }
            $borrarTutor = $db->prepare(
                "DELETE FROM usuarios WHERE id = ?
                 AND NOT EXISTS (SELECT 1 FROM usuarios_educandos WHERE id_usuario = ?)
                 AND NOT EXISTS (SELECT 1 FROM usuarios_roles
                                 WHERE id_usuario = usuarios.id AND codigo_rol NOT IN ('tutor', 'comite'))"
            );
            foreach ($tutores as $tutorId) {
                $borrarTutor->execute([$tutorId, $tutorId]);
            }
            if (usuariosQueGestionanRoles($db) === 0) {
                throw new RuntimeException(texto('errores.conservacion.sin_gestor'));
            }
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return self::borrarArchivos($archivos);
    }

    // Borra estos archivos (rutas relativas a storage/documentos) y las carpetas que quedan vacías.
    // E-93: también los de un evento borrado.
    public static function borrarArchivos(array $archivos): int
    {
        $base = realpath(__DIR__ . '/../../storage/documentos');
        $borrados = 0;
        foreach ($archivos as $archivo) {
            $ruta = $base !== false ? realpath($base . '/' . ltrim((string) $archivo, '/')) : false;
            if ($ruta && is_file($ruta) && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) && unlink($ruta)) {
                $borrados++;
                // Se quitan las carpetas que quedan vacías (educando, sección y ronda).
                $carpeta = dirname($ruta);
                while ($carpeta !== $base && str_starts_with($carpeta, $base . DIRECTORY_SEPARATOR)
                    && count(scandir($carpeta)) === 2) {
                    rmdir($carpeta);
                    $carpeta = dirname($carpeta);
                }
            }
        }
        return $borrados;
    }
}
