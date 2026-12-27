<?php

require_once __DIR__ . '/Modelo.php';

// Usuario de la aplicación (tabla usuarios) y sus cargos (usuarios_roles, E-13).
// La contraseña nunca sale del servidor: está en OCULTAS.
class Usuario extends Modelo
{
    protected const TABLA = 'usuarios';
    protected const COLUMNAS = [
        'nombre' => 'nombre',
        'apellidos' => 'apellidos',
        'email' => 'email',
        'telefono' => 'telefono',
        'DNI' => 'dni',
        'direccion' => 'direccion',
        'codigo_postal' => 'codigoPostal',
        'municipio' => 'municipio',
        'provincia' => 'provincia',
        'contraseña' => 'contrasena',
    ];
    protected const OCULTAS = ['contraseña'];

    // E-24: datos personales opcionales. Solo los ve quien tiene usuarios.gestionar.
    public const DATOS_PERSONALES = ['DNI', 'direccion', 'codigo_postal', 'municipio', 'provincia'];
    // E-32: el email y el teléfono solo los ve quien gestiona usuarios en la lista de usuarios;
    // los monitores ven los de las familias en la fila desplegable de cada educando.
    public const DATOS_CONTACTO = ['email', 'telefono'];
    // E-32: permisos que hacen a alguien posible responsable (de un evento o de facturas).
    public const PERMISOS_RESPONSABLE = ['eventos.gestionar', 'facturas.subir_propias'];
    // E-87: cargos básicos que ve un monitor en «Usuarios»: las familias y el comité, que también
    // pueden ser familia.
    public const CARGOS_FAMILIAS = ['tutor', 'comite'];
    // Relación con cada educando (usuarios_educandos.relacion), para la circular de E-28.
    public const RELACIONES = ['madre', 'padre', 'tutor_legal'];

    public string $nombre = '';
    public string $apellidos = '';
    public string $email = '';
    public string $telefono = '';
    public ?string $dni = null;
    public ?string $direccion = null;
    public ?string $codigoPostal = null;
    public ?string $municipio = null;
    public ?string $provincia = null;
    public string $contrasena = '';

    public function nombreCompleto(): string
    {
        return trim($this->nombre . ' ' . $this->apellidos);
    }

    // E-32: ids de los usuarios que pueden ser responsables (monitores y administración). Es lo
    // único que reciben de la lista de usuarios quienes no la gestionan. E-29: con los permisos
    // de las comisiones (SQL_PERMISOS_USUARIOS, permisos.php).
    public static function posiblesResponsables(PDO $db): array
    {
        $marcas = implode(',', array_fill(0, count(self::PERMISOS_RESPONSABLE), '?'));
        $stmt = $db->prepare(
            'SELECT DISTINCT pu.id_usuario
             FROM (' . SQL_PERMISOS_USUARIOS . ") pu
             WHERE pu.codigo_permiso IN ({$marcas})"
        );
        $stmt->execute(self::PERMISOS_RESPONSABLE);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    // E-32: antes de borrar al usuario, sus facturas guardan su nombre y dejan de apuntarle.
    // Así se conservan, en su estado, como «<nombre> (usuario borrado)».
    public static function conservarFacturas(PDO $db, int $usuarioId): void
    {
        // Sin la migración 2026-12-revision-permisos.sql la columna no existe: como antes.
        $columna = $db->query(
            "SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'facturas' AND COLUMN_NAME = 'responsable_nombre'"
        )->fetchColumn();
        if (!$columna) {
            return;
        }
        $db->prepare(
            "UPDATE facturas f JOIN usuarios u ON u.id = f.responsable_id
             SET f.responsable_nombre = CONCAT(u.nombre, ' ', u.apellidos), f.responsable_id = NULL
             WHERE f.responsable_id = ?"
        )->execute([$usuarioId]);
    }

    // Cargos de todos los usuarios: [id => ['codigos' => […], 'nombres' => […], 'basico' => código]].
    public static function cargosDeTodos(PDO $db): array
    {
        $cargos = [];
        foreach ($db->query(
            'SELECT ur.id_usuario, r.codigo, r.nombre, r.basico
             FROM usuarios_roles ur JOIN roles r ON r.codigo = ur.codigo_rol
             ORDER BY r.basico DESC, r.orden'
        ) as $fila) {
            $id = (int) $fila['id_usuario'];
            $cargos[$id]['codigos'][] = $fila['codigo'];
            $cargos[$id]['nombres'][] = $fila['nombre'];
            if ($fila['basico']) {
                $cargos[$id]['basico'] = $fila['codigo'];
            }
        }
        return $cargos;
    }

    // Sustituye sus cargos. La validación (un cargo básico, cargos activos) la hace
    // validarRolesUsuario() de permisos.php antes de llamar a este método.
    public function asignarCargos(PDO $db, array $codigos): void
    {
        $db->prepare('DELETE FROM usuarios_roles WHERE id_usuario = ?')->execute([$this->id]);
        $insertar = $db->prepare('INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES (?, ?)');
        foreach ($codigos as $codigo) {
            $insertar->execute([$this->id, $codigo]);
        }
    }

    // Sustituye los educandos de los que es tutor: [id_educando => relación o null] (E-24).
    public function asignarEducandos(PDO $db, array $educandos): void
    {
        $db->prepare('DELETE FROM usuarios_educandos WHERE id_usuario = ?')->execute([$this->id]);
        $insertar = $db->prepare(
            'INSERT INTO usuarios_educandos (id_usuario, id_educando, relacion) VALUES (?, ?, ?)'
        );
        foreach ($educandos as $educandoId => $relacion) {
            $insertar->execute([$this->id, $educandoId, $relacion]);
        }
    }
}
