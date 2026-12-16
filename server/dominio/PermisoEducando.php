<?php

require_once __DIR__ . '/../idioma/idioma.php';

// Permisos de cada educando (E-20): grupos de WhatsApp, volver solo a casa, viaje en vehículo
// privado y uso de imagen. Los anota a mano el monitor al marcar como correcto un documento
// que los recoge: un documento correcto no quiere decir que el permiso sea un «sí», porque la
// familia puede haber rellenado bien la circular y haber dicho que no. Vale la última revisión.
class PermisoEducando
{
    // Códigos de los permisos. El nombre corto (cabecera de la tabla de educandos y panel de
    // revisión) está en el fichero de idioma: permisos_educando.<código> (E-36).
    public const CODIGOS = ['whatsapp', 'volver_solo', 'vehiculo', 'imagen'];

    // [código => nombre corto] en el idioma del usuario.
    public static function nombres(): array
    {
        return array_combine(
            self::CODIGOS,
            array_map(fn(string $codigo) => texto('permisos_educando.' . $codigo), self::CODIGOS)
        );
    }

    // Permisos que recoge cada documento de inscripción. La ficha lleva las cuatro casillas;
    // cada circular específica, solo la suya. Las dos de imagen actualizan el mismo permiso.
    public const DE_DOCUMENTO = [
        'ficha_inscripcion' => ['whatsapp', 'volver_solo', 'vehiculo', 'imagen'],
        'autorizacion_whatsapp' => ['whatsapp'],
        'autorizacion_volver_solo' => ['volver_solo'],
        'autorizacion_vehiculo' => ['vehiculo'],
        'autorizacion_imagen_menor' => ['imagen'],
        'autorizacion_imagen_mayor' => ['imagen'],
    ];

    public static function delDocumento(string $codigoDocumento): array
    {
        return self::DE_DOCUMENTO[$codigoDocumento] ?? [];
    }

    // Permisos de todos los educandos en una sola consulta: [id_educando][codigo] = datos.
    // Sin la tabla (antes de la migración) no hay datos y todo sale «sin datos».
    public static function deTodos(PDO $db, ?int $educandoId = null): array
    {
        if (!$db->query("SHOW TABLES LIKE 'educandos_permisos'")->fetchColumn()) {
            return [];
        }
        $sql = 'SELECT p.id_educando, p.codigo_permiso, p.concedido, p.fecha, b.nombre AS documento
                FROM educandos_permisos p
                LEFT JOIN documentos_base b ON b.codigo = p.codigo_documento';
        $parametros = [];
        if ($educandoId !== null) {
            $sql .= ' WHERE p.id_educando = ?';
            $parametros[] = $educandoId;
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($parametros);
        $permisos = [];
        foreach ($stmt->fetchAll() as $fila) {
            $permisos[(int) $fila['id_educando']][$fila['codigo_permiso']] = [
                'concedido' => $fila['concedido'] === null ? null : (bool) $fila['concedido'],
                'documento' => $fila['documento'],
                'fecha' => $fila['fecha'],
            ];
        }
        return $permisos;
    }

    // Los cuatro permisos de un educando, con null en los que no tienen datos.
    public static function deEducando(PDO $db, int $educandoId): array
    {
        $guardados = self::deTodos($db, $educandoId)[$educandoId] ?? [];
        $permisos = [];
        foreach (self::CODIGOS as $codigo) {
            $permisos[$codigo] = $guardados[$codigo] ?? ['concedido' => null, 'documento' => null, 'fecha' => null];
        }
        return $permisos;
    }

    // Comprueba que llega un «si» o un «no» para cada permiso del documento y los devuelve
    // como booleanos. Lanza InvalidArgumentException si falta alguno o no es válido.
    public static function leerValores(string $codigoDocumento, array $recibidos): array
    {
        $valores = [];
        foreach (self::delDocumento($codigoDocumento) as $codigo) {
            $valor = $recibidos[$codigo] ?? '';
            if (!in_array($valor, ['si', 'no'], true)) {
                throw new InvalidArgumentException(
                    texto('errores.permisos_educando.indica', ['permiso' => self::nombres()[$codigo]])
                );
            }
            $valores[$codigo] = $valor === 'si';
        }
        return $valores;
    }

    // Guarda los valores de una revisión. Sustituyen a los anteriores (vale la última).
    public static function guardar(PDO $db, int $educandoId, string $codigoDocumento, array $valores, int $usuarioId): void
    {
        $stmt = $db->prepare(
            'INSERT INTO educandos_permisos
                 (id_educando, codigo_permiso, concedido, codigo_documento, fecha, actualizado_por)
             VALUES (?, ?, ?, ?, NOW(), ?)
             ON DUPLICATE KEY UPDATE concedido = VALUES(concedido),
                 codigo_documento = VALUES(codigo_documento), fecha = NOW(),
                 actualizado_por = VALUES(actualizado_por)'
        );
        foreach ($valores as $codigo => $concedido) {
            $stmt->execute([$educandoId, $codigo, $concedido ? 1 : 0, $codigoDocumento, $usuarioId]);
        }
    }
}
