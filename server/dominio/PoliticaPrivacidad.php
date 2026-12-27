<?php

require_once __DIR__ . '/../idioma/idioma.php';
// ANOS_REGISTRO_ACCESOS: el plazo que explica la política es el que aplica el código.
require_once __DIR__ . '/../auth/registro.php';

// Política de privacidad (E-37).
//
// El borrador se compone con los textos de es.json (privacidad.politica.<apartado>) y los datos
// del grupo que están en Configuración. Al publicarlo se guarda el texto completo en
// politicas_privacidad y ya no cambia: así se sabe qué aceptó cada persona, y los datos reales
// del grupo no llegan al repositorio, que es público.
//
// Mientras no hay ninguna publicada, la aplicación funciona sin pedir nada.
class PoliticaPrivacidad
{
    // Apartados de la política, en orden.
    public const APARTADOS = [
        'responsable', 'cuentas', 'datos', 'finalidad', 'acceso', 'galeria', 'reuniones',
        'comunicacion', 'conservacion', 'derechos', 'permisos', 'cookies',
    ];

    // Datos del grupo que hacen falta para publicarla (campos de la configuración).
    public const CAMPOS = [
        'privacidad_responsable', 'privacidad_contacto_responsable',
        'privacidad_contacto_grupo', 'privacidad_alojamiento',
    ];

    // Datos de la configuración; los que no se han guardado nunca llevan una propuesta.
    public static function datos(array $configuracion): array
    {
        $datos = [];
        foreach (self::CAMPOS as $campo) {
            $datos[$campo] = trim((string) ($configuracion[$campo] ?? texto('privacidad.propuesta.' . $campo)));
        }
        return $datos;
    }

    // Datos obligatorios que están vacíos. El nombre del grupo tampoco puede ser el que trae la
    // configuración de fábrica («Nombre del grupo»).
    public static function datosQueFaltan(array $configuracion): array
    {
        $nombre = trim((string) ($configuracion['nombre_grupo'] ?? ''));
        $datos = ['nombre_grupo' => $nombre === textoCastellano('configuracion.nombre_grupo') ? '' : $nombre]
            + self::datos($configuracion);
        return array_keys(array_filter($datos, fn(string $valor): bool => $valor === ''));
    }

    // Texto del borrador: [['titulo' => …, 'texto' => …], …]. En el texto, cada línea es un
    // párrafo y las que empiezan por «- » son elementos de una lista.
    // E-36: siempre en el idioma del grupo, sea cual sea el de quien la revisa: lo publicado es
    // un solo texto, el que acepta cada persona. Si el grupo cambia de idioma, el borrador
    // cambia y hay que volver a publicarla.
    public static function borrador(array $configuracion): array
    {
        $anterior = $GLOBALS['ingeriarIdiomaFijado'] ?? null;
        establecerIdioma(idiomaGrupo());
        try {
            $anos = max(1, (int) ($configuracion['plazo_conservacion_anos'] ?? 5));
            $variables = self::datos($configuracion) + [
                'nombre_grupo' => trim((string) ($configuracion['nombre_grupo'] ?? '')),
                'plazo' => texto('privacidad.anos', ['n' => $anos]),
                'plazo_registro' => texto('privacidad.anos', ['n' => ANOS_REGISTRO_ACCESOS]),
            ];
            // E-68: el de las reuniones, solo si el grupo las usa.
            $apartados = array_filter(self::APARTADOS, fn(string $apartado): bool =>
                $apartado !== 'reuniones' || !empty($configuracion['reuniones_activas']));
            return array_map(fn(string $apartado): array => [
                'titulo' => texto("privacidad.politica.{$apartado}.titulo", $variables),
                'texto' => texto("privacidad.politica.{$apartado}.texto", $variables),
            ], array_values($apartados));
        } finally {
            establecerIdioma($anterior);
        }
    }

    // Identifica un borrador: al publicar se comprueba que es el mismo que se ha revisado.
    public static function huella(array $contenido): string
    {
        return hash('sha256', self::codificar($contenido));
    }

    private static function codificar(array $contenido): string
    {
        return json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    // La última versión publicada o la que se pida; null si no existe.
    public static function publicada(PDO $db, ?int $version = null): ?array
    {
        try {
            $stmt = $db->prepare('SELECT id, contenido, requiere_aceptacion, fecha_publicacion
                FROM politicas_privacidad ' . ($version === null ? '' : 'WHERE id = ? ') . 'ORDER BY id DESC LIMIT 1');
            $stmt->execute($version === null ? [] : [$version]);
        } catch (PDOException $error) {
            return self::siFaltaLaTabla($error, null);
        }
        $fila = $stmt->fetch();
        return $fila ? [
            'version' => (int) $fila['id'],
            'fecha' => $fila['fecha_publicacion'],
            'requiere_aceptacion' => (bool) $fila['requiere_aceptacion'],
            'contenido' => json_decode($fila['contenido'], true) ?? [],
        ] : null;
    }

    // ¿Tiene el usuario que aceptar la política? Sí, si hay una versión que exige aceptación y
    // no ha aceptado ni esa ni ninguna posterior.
    public static function pendiente(PDO $db, int $usuarioId): bool
    {
        try {
            $stmt = $db->prepare(
                'SELECT 1 FROM politicas_privacidad p
                 WHERE p.requiere_aceptacion = 1
                   AND NOT EXISTS (SELECT 1 FROM politicas_aceptaciones a
                                   WHERE a.id_usuario = ? AND a.id_politica >= p.id)
                 LIMIT 1'
            );
            $stmt->execute([$usuarioId]);
        } catch (PDOException $error) {
            return self::siFaltaLaTabla($error, false);
        }
        return (bool) $stmt->fetchColumn();
    }

    // Sin la tabla (antes de la migración) no hay política publicada. Cualquier otro error de
    // la base de datos sí corta la petición: no se puede dar por aceptada.
    private static function siFaltaLaTabla(PDOException $error, mixed $valor): mixed
    {
        if ($error->getCode() === '42S02') {
            return $valor;
        }
        throw $error;
    }

    public static function aceptar(PDO $db, int $usuarioId, int $version): void
    {
        // Si ya la había aceptado, se conserva la primera fecha.
        $db->prepare('INSERT IGNORE INTO politicas_aceptaciones (id_usuario, id_politica) VALUES (?, ?)')
            ->execute([$usuarioId, $version]);
    }

    // Publica el contenido y devuelve su número de versión. La primera siempre exige aceptación.
    public static function publicar(PDO $db, array $contenido, bool $requiereAceptacion, int $usuarioId): int
    {
        $requiere = $requiereAceptacion || self::publicada($db) === null;
        $db->prepare('INSERT INTO politicas_privacidad (contenido, requiere_aceptacion, publicada_por) VALUES (?, ?, ?)')
            ->execute([self::codificar($contenido), (int) $requiere, $usuarioId]);
        return (int) $db->lastInsertId();
    }

    // Versiones publicadas, de la más nueva a la más antigua, con cuántas personas aceptaron cada una.
    public static function versiones(PDO $db): array
    {
        return array_map(fn(array $fila): array => [
            'version' => (int) $fila['id'],
            'fecha' => $fila['fecha_publicacion'],
            'requiere_aceptacion' => (bool) $fila['requiere_aceptacion'],
            'aceptaciones' => (int) $fila['aceptaciones'],
        ], $db->query(
            'SELECT p.id, p.fecha_publicacion, p.requiere_aceptacion, COUNT(a.id_usuario) AS aceptaciones
             FROM politicas_privacidad p
             LEFT JOIN politicas_aceptaciones a ON a.id_politica = p.id
             GROUP BY p.id, p.fecha_publicacion, p.requiere_aceptacion
             ORDER BY p.id DESC'
        )->fetchAll());
    }

    // Usuarios que todavía no la han aceptado (la misma regla que pendiente()).
    public static function usuariosPendientes(PDO $db): array
    {
        return $db->query(
            'SELECT u.nombre, u.apellidos, u.email FROM usuarios u
             WHERE EXISTS (SELECT 1 FROM politicas_privacidad p
                           WHERE p.requiere_aceptacion = 1
                             AND NOT EXISTS (SELECT 1 FROM politicas_aceptaciones a
                                             WHERE a.id_usuario = u.id AND a.id_politica >= p.id))
             ORDER BY u.apellidos, u.nombre'
        )->fetchAll();
    }
}
