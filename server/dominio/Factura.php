<?php

require_once __DIR__ . '/Modelo.php';
require_once __DIR__ . '/../idioma/idioma.php';
require_once __DIR__ . '/../auth/permisos.php';

// Factura (tabla facturas, E-05) con sus reglas: quién la ve, quién la edita y el
// cambio de estado pendiente → revisada → pagada.
class Factura extends Modelo
{
    public const ESTADOS = ['pendiente', 'revisada', 'pagada'];

    protected const TABLA = 'facturas';
    protected const COLUMNAS = [
        'responsable_id' => 'responsableId',
        'numero_fact' => 'numero',
        'CIF_prov' => 'cifProveedor',
        'fecha_emision' => 'fechaEmision',
        'fecha_compra' => 'fechaCompra',
        'concepto' => 'concepto',
        'precio' => 'precio',
        'categoria' => 'categoria',
        'estado' => 'estado',
        'imagen_factura' => 'imagen',
        'estado_cambiado_por' => 'estadoCambiadoPor',
        'estado_cambiado_en' => 'estadoCambiadoEn',
    ];

    // E-32: null si su responsable se ha borrado (su nombre queda en responsable_nombre).
    public ?int $responsableId = null;
    public int $numero = 0;
    public string $cifProveedor = '';
    public string $fechaEmision = '';
    public string $fechaCompra = '';
    public string $concepto = '';
    public string $precio = '0.00';
    public string $categoria = '';
    public string $estado = 'pendiente';
    public ?string $imagen = null;
    public ?int $estadoCambiadoPor = null;
    public ?string $estadoCambiadoEn = null;

    public function esDe(array $usuario): bool
    {
        return $this->responsableId !== null && $this->responsableId === (int) $usuario['id'];
    }

    // La ve su responsable o quien tiene facturas.ver_todas.
    public function puedeVerla(array $usuario): bool
    {
        return tienePermiso('facturas.ver_todas') || $this->esDe($usuario);
    }

    // ¿Se pueden cambiar los datos o borrarla? Devuelve null si sí, o el motivo.
    // E-32 (ajuste del usuario): solo mientras está pendiente, para todos; pagada, nadie. Si hay
    // que corregir una revisada, tesorería la devuelve antes a pendiente. Con
    // facturas.gestionar_todas (administración y tesorería) cualquiera, también las de usuarios
    // borrados; si no, solo la propia.
    public function motivoNoEditable(array $usuario): ?string
    {
        if ($this->estado === 'pagada') {
            return texto('errores.facturas.pagada');
        }
        if ($this->estado !== 'pendiente') {
            return texto('errores.facturas.solo_pendientes');
        }
        if (tienePermiso('facturas.gestionar_todas')) {
            return null;
        }
        if (!$this->esDe($usuario) || !tienePermiso('facturas.subir_propias')) {
            return texto('errores.facturas.solo_propias');
        }
        return null;
    }

    // Cambia el estado y anota quién y cuándo. El permiso lo comprueba quien llama.
    public function cambiarEstado(PDO $db, string $estado, int $usuarioId): void
    {
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new InvalidArgumentException(texto('errores.comun.estado_no_valido'));
        }
        $this->estado = $estado;
        $this->estadoCambiadoPor = $usuarioId;
        $this->estadoCambiadoEn = date('Y-m-d H:i:s');
        $this->guardar($db);
    }

    // Facturas visibles para el usuario, con el nombre del responsable y de quien cambió
    // el estado (por eso devuelve filas y no objetos: incluye datos de otras tablas).
    public static function listadoPara(PDO $db, array $usuario): array
    {
        $sql = "SELECT f.id, f.numero_fact, f.CIF_prov, f.fecha_emision, f.fecha_compra,
                       f.concepto, f.precio, f.categoria, f.estado, f.responsable_id,
                       f.imagen_factura IS NOT NULL AS tiene_imagen, f.estado_cambiado_en,
                       COALESCE(CONCAT(u.nombre, ' ', u.apellidos), f.responsable_nombre) AS responsable_nombre,
                       f.responsable_id IS NULL AS responsable_borrado,
                       CONCAT(c.nombre, ' ', c.apellidos) AS estado_cambiado_por_nombre
                FROM facturas f
                LEFT JOIN usuarios u ON u.id = f.responsable_id
                LEFT JOIN usuarios c ON c.id = f.estado_cambiado_por";
        $parametros = [];
        if (!tienePermiso('facturas.ver_todas')) {
            $sql .= ' WHERE f.responsable_id = ?';
            $parametros[] = $usuario['id'];
        }
        $stmt = $db->prepare($sql . ' ORDER BY f.fecha_compra DESC, f.id DESC');
        $stmt->execute($parametros);
        $filas = $stmt->fetchAll();
        foreach ($filas as &$fila) {
            $factura = static::desdeFila($fila);
            $fila['tiene_imagen'] = (bool) $fila['tiene_imagen'];
            // E-32: la factura de un usuario borrado conserva su nombre y lo dice.
            $fila['responsable_borrado'] = (bool) $fila['responsable_borrado'];
            if ($fila['responsable_borrado']) {
                $fila['responsable_nombre'] = texto('facturas.usuario_borrado', [
                    'nombre' => $fila['responsable_nombre'] ?? '—',
                ]);
            }
            $fila['propia'] = $factura->esDe($usuario);
            $fila['editable'] = $factura->motivoNoEditable($usuario) === null;
        }
        unset($fila);
        return $filas;
    }
}
