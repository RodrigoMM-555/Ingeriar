<?php

// E-43: vacía la base de datos y storage/ y vuelve a cargar datos de ejemplo pensados para
// probar cada caso de uso con los primeros usuarios. Formato «Usuario N» / «Apellido N»,
// usuarioN@ingeriar.test, contraseña demo-N; los educandos son «Educando K» con el apellido
// de su familia («Educando 1 Apellido 4» es hijo del usuario 4).
//
//   Usuario 1   administrador
//   Usuario 2   monitor: sus facturas en los tres estados, revisa documentos
//   Usuario 3   monitor con «Cuotas» (comisión de tesorería: gestiona las facturas)
//   Usuario 4   tutor con hijos en Colonia, Manada, Tropa y Posta (todas menos Rutas) y algo
//               pendiente de cada tipo: asistencia sin confirmar, circular sin entregar,
//               circular a corregir, ficha a corregir, fichas por revisar y una ausencia
//   Usuario 5   tutor con una hija de 18 años en Rutas, todo entregado y correcto
//   Usuario 6   tutor con un hijo dado de baja hace meses y otro hace 6 años (datos vencidos)
//   Usuario 7   comité con «Merchandising» (comisión de tesorería)
//   Usuario 8   monitor con facturas, para borrarlo y ver «(usuario borrado)»
//   Usuarios 9 a 14    monitores
//   Usuarios 15 a 30   familias con uno o dos hijos repartidos por las secciones
//
// Se conservan la configuración, el logo, los catálogos, los cargos y permisos y los
// documentos base con sus plantillas (storage/documentos/biblioteca). Todo lo demás se borra.
//
// Los datos se cargan por la API, como lo harían las personas desde la aplicación, así que
// hace falta la aplicación en marcha y que este script use la MISMA base de datos que ella.
// Los archivos de storage/ son del usuario del servidor web: se ejecuta con él, desde la
// copia que sirve Apache:
//   sudo -u www-data php /var/www/html/Ingeriar/server/pruebas/reiniciar-ejemplo.php \
//       http://localhost/Ingeriar/public --confirmar
// Antes, hacer una copia de la base de datos: no se puede deshacer.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../dominio/PermisoEducando.php';
require_once __DIR__ . '/dibujos.php';
require_once __DIR__ . '/comun-ejemplo.php';

$argumentos = array_values(array_filter(array_slice($argv, 1), fn($argumento) => !str_starts_with($argumento, '--')));
if (count($argumentos) !== 1 || !in_array('--confirmar', $argv, true)) {
    fwrite(STDERR, "Uso: php server/pruebas/reiniciar-ejemplo.php <url-base> --confirmar\n"
        . "Borra TODOS los datos de la base de datos y de storage/ y carga los de ejemplo.\n");
    exit(2);
}
$base = rtrim($argumentos[0], '/');

const DOMINIO_EJEMPLO = '@ingeriar.test';
// Al crearlas por la API las cuentas necesitan una contraseña que cumpla la política; al
// terminar se cambia por demo-N directamente en la base de datos.
const CONTRASENA_TEMPORAL = 'Temporal-2026';
const OBSERVACION_FIRMA = 'Falta la firma de la madre, padre o tutor legal.';

mt_srand(2026);
$db = obtenerConexion();
$destino = $db->query('SELECT DATABASE(), @@port')->fetch(PDO::FETCH_NUM);
echo "Base de datos «{$destino[0]}» (puerto {$destino[1]}) · aplicación en {$base}\n\n";

// ---------- 1. ¿Se puede vaciar storage/? ----------

$raizStorage = realpath(__DIR__ . '/../../storage');
if ($raizStorage === false) {
    fwrite(STDERR, "No existe storage/ junto a este script.\n");
    exit(1);
}
// Lo que se vacía: todo storage/documentos salvo la biblioteca de plantillas, y la galería,
// las facturas y el inventario enteros. La configuración (logo) se queda.
$aVaciar = [];
foreach (['documentos', 'galeria', 'facturas', 'inventario'] as $carpeta) {
    foreach (glob($raizStorage . '/' . $carpeta . '/*') ?: [] as $ruta) {
        if ($carpeta !== 'documentos' || basename($ruta) !== 'biblioteca') {
            $aVaciar[] = $ruta;
        }
    }
}
// Se comprueba antes de tocar nada: si falta algún permiso, no se borra ni la base de datos.
$sinPermiso = [];
$comprobar = function (string $ruta) use (&$comprobar, &$sinPermiso): void {
    if (!is_writable(dirname($ruta))) {
        $sinPermiso[] = $ruta;
        return;
    }
    if (is_dir($ruta) && !is_link($ruta)) {
        if (!is_readable($ruta) || !is_writable($ruta) || !is_executable($ruta)) {
            $sinPermiso[] = $ruta;
            return;
        }
        foreach (scandir($ruta) as $nombre) {
            if ($nombre !== '.' && $nombre !== '..') {
                $comprobar($ruta . '/' . $nombre);
            }
        }
    }
};
array_map($comprobar, $aVaciar);
if ($sinPermiso) {
    fwrite(STDERR, "No se pueden borrar " . count($sinPermiso) . " archivos o carpetas de storage/, por ejemplo:\n  "
        . implode("\n  ", array_slice($sinPermiso, 0, 3)) . "\n"
        . "Ejecuta el script con el usuario del servidor web (sudo -u www-data php …). No se ha borrado nada.\n");
    exit(1);
}

// ---------- 2. Vaciar la base de datos y storage/ ----------

echo "Vaciando\n";
// De las tablas que dependen de otras a las principales. TRUNCATE reinicia los id: el
// administrador vuelve a ser el 1.
$tablasDatos = [
    'politicas_aceptaciones', 'politicas_privacidad', 'usuarios_contrasena', 'usuarios_avisos', 'usuarios_preferencias',
    'suscripciones_push', 'avisos_enviados',
    'registro_accesos', 'educandos_permisos', 'ausencias_evento', 'documentos_educando', 'galeria_fotos', 'galeria_carpetas',
    'galeria_album_intentos', 'login_intentos',
    'educandos_asistencias', 'eventos_secciones', 'eventos', 'facturas', 'usuarios_educandos', 'usuarios_roles',
    'educandos', 'usuarios',
];
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ($tablasDatos as $tabla) {
    if ($db->query("SHOW TABLES LIKE " . $db->quote($tabla))->fetchColumn()) {
        $db->exec('TRUNCATE TABLE `' . $tabla . '`');
    }
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
// E-41: el álbum es configuración y se conserva, pero quien cambió su contraseña ya no existe.
if ($db->query("SHOW TABLES LIKE 'galeria_album'")->fetchColumn()) {
    $db->exec('UPDATE galeria_album SET cambiada_por = NULL');
}
$borrar = function (string $ruta) use (&$borrar): void {
    if (is_dir($ruta) && !is_link($ruta)) {
        foreach (scandir($ruta) as $nombre) {
            if ($nombre !== '.' && $nombre !== '..') {
                $borrar($ruta . '/' . $nombre);
            }
        }
        rmdir($ruta);
    } else {
        unlink($ruta);
    }
};
array_map($borrar, $aVaciar);
echo '  ' . count($tablasDatos) . " tablas y " . count($aVaciar) . " entradas de storage/\n";

// El administrador se crea directamente (hace falta para entrar en la API); el resto, por la API.
$columnaRol = existeColumnaRolAntigua($db);
$db->prepare(
    'INSERT INTO usuarios (nombre, apellidos, email, telefono, `contraseña`' . ($columnaRol ? ', rol' : '') . ')
     VALUES (?, ?, ?, ?, ?' . ($columnaRol ? ", 'administrador'" : '') . ')'
)->execute(['Usuario 1', 'Apellido 1', 'usuario1' . DOMINIO_EJEMPLO, '600000001', cifrarContrasena(CONTRASENA_TEMPORAL)]);
$db->prepare("INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES (?, 'administrador')")
    ->execute([(int) $db->lastInsertId()]);

$carpetaTemporal = sys_get_temp_dir() . '/ingeriar-ejemplo-' . bin2hex(random_bytes(4));
mkdir($carpetaTemporal);

$admin = (new Cliente($base))->entrar('usuario1' . DOMINIO_EJEMPLO, CONTRASENA_TEMPORAL);
$tabla = fn(string $nombre) => $admin->get('/api/superapi.php?ruta=tabla&tabla=' . urlencode($nombre))['registros'] ?? [];
$catalogos = $admin->get('/api/superapi.php?ruta=catalogos');
$secciones = array_values(array_filter($catalogos['secciones'] ?? [], fn($seccion) => (int) $seccion['activo'] === 1
    && $seccion['edad_minima'] !== null && $seccion['edad_maxima'] !== null));
$plazosTipo = array_column($catalogos['tipos_evento'] ?? [], null, 'codigo');

$hoy = new DateTimeImmutable('today');
$ahora = new DateTimeImmutable();
$inicioRonda = new DateTimeImmutable(((int) $hoy->format('n') >= 9 ? $hoy->format('Y') : (int) $hoy->format('Y') - 1) . '-09-01');
$correo = fn(int $n) => 'usuario' . $n . DOMINIO_EJEMPLO;

// ---------- 3. Usuarios y educandos ----------

// Familias: [número de usuario => [cargos, [[edad al empezar la ronda, baja], …]]]. Los hijos
// se numeran en este orden: los del usuario 4 son los educandos 1 a 4.
$familias = [
    4 => [['tutor'], [[6, null], [8, null], [11, null], [14, null]]],
    5 => [['tutor'], [[18, null]]],
    6 => [['tutor'], [[8, '-5 months'], [14, '-6 years']]],
    7 => [['comite', 'merchandising'], [[10, null]]],
];
$edadesRelleno = [[5], [7, 12], [9], [10, 15], [13], [16], [6, 11], [8], [12], [14, 17], [5, 9], [15], [19], [7], [11, 13], [16, 6]];
foreach ($edadesRelleno as $indice => $edades) {
    $familias[15 + $indice] = [['tutor'], array_map(fn($edad) => [$edad, null], $edades)];
}
$monitores = [2 => ['scouter'], 3 => ['scouter', 'cuotas'], 8 => ['scouter']];
foreach (range(9, 14) as $n) {
    $monitores[$n] = ['scouter'];
}

echo "Educandos\n";
$educandos = [];
$numeroEducando = 0;
foreach ($familias as $n => [, $hijos]) {
    foreach ($hijos as [$edad, $baja]) {
        $numeroEducando++;
        // Nace un día del año que le da esa edad al empezar la ronda; el dado de baja hace
        // 6 años tenía entonces esa edad.
        $nacimiento = $inicioRonda->modify('-' . ($edad + 1) . ' years')->modify('+' . (($numeroEducando * 37) % 360 + 2) . ' days');
        if ($baja === '-6 years') {
            $nacimiento = $nacimiento->modify('-6 years');
        }
        $educando = [
            'nombre' => 'Educando ' . $numeroEducando, 'apellidos' => 'Apellido ' . $n,
            'DNI' => dni(71000000 + $numeroEducando * 137), 'naz' => $nacimiento->format('Y-m-d'),
            'fecha_baja' => $baja === null ? null : $hoy->modify($baja)->format('Y-m-d'),
        ];
        $admin->formulario('/api/superapi.php?ruta=crear', ['tabla' => 'educandos', 'datos' => json_encode($educando)]);
        $educandos[$numeroEducando] = $educando + ['familia' => $n, 'numero' => $numeroEducando];
    }
}
foreach ($tabla('educandos') as $registro) {
    foreach ($educandos as &$educando) {
        if ($educando['DNI'] === $registro['DNI']) {
            $educando['id'] = (int) $registro['id'];
        }
    }
    unset($educando);
}
$activos = array_filter($educandos, fn($educando) => $educando['fecha_baja'] === null);
echo '  ' . count($educandos) . ' educandos (' . (count($educandos) - count($activos)) . " dados de baja)\n";

echo "Usuarios\n";
$clientes = [1 => $admin];
foreach (range(2, 30) as $n) {
    $datos = [
        'nombre' => 'Usuario ' . $n, 'apellidos' => 'Apellido ' . $n, 'email' => $correo($n),
        'telefono' => (string) (600000000 + $n), 'contraseña' => CONTRASENA_TEMPORAL,
        'roles' => $monitores[$n] ?? $familias[$n][0],
    ];
    if (isset($familias[$n])) {
        // Las familias con DNI y domicilio (los usa la circular rellena, E-28) y la relación
        // con sus hijos, que va rotando.
        $relacion = ['madre', 'padre', 'tutor_legal'][$n % 3];
        $datos += [
            'DNI' => dni(50000000 + $n * 911), 'direccion' => 'Calle de Ejemplo, ' . $n,
            'codigo_postal' => sprintf('460%02d', $n), 'municipio' => 'Valencia', 'provincia' => 'Valencia',
            'educandos_relacionados' => array_values(array_map(
                fn($educando) => ['id' => $educando['id'], 'relacion' => $relacion],
                array_filter($educandos, fn($educando) => $educando['familia'] === $n)
            )),
        ];
    }
    $admin->formulario('/api/superapi.php?ruta=crear', ['tabla' => 'usuarios', 'datos' => json_encode($datos)]);
    $clientes[$n] = (new Cliente($base))->entrar($correo($n), CONTRASENA_TEMPORAL);
}
$idsUsuarios = array_column($tabla('usuarios'), 'id', 'email');
$idUsuario = fn(int $n) => (int) $idsUsuarios[$correo($n)];
echo "  30 usuarios: 1 administrador, " . count($monitores) . ' monitores y ' . count($familias) . " familias\n";

// ---------- 4. Eventos ----------

echo "Eventos\n";
$sabadoSiguiente = fn(DateTimeImmutable $dia) => $dia->format('N') === '6' ? $dia : $dia->modify('next saturday');
$dia = fn(string $desplazamiento) => $hoy->modify($desplazamiento);
$eventos = [];
// $plazo: [días antes en que se abren las respuestas, horas antes en que se cierran] propios
// del evento (E-18); null usa los de su tipo. $caso: nombre corto para los casos de uso.
$nuevoEvento = function (string $nombre, DateTimeImmutable $inicio, DateTimeImmutable $fin, string $tipo, array $convoca,
    bool $circular, string $lugar, string $municipio, int $responsable, bool $conFotos = false, ?array $plazo = null,
    ?string $caso = null) use (&$eventos) {
    $eventos[] = compact('nombre', 'inicio', 'fin', 'tipo', 'convoca', 'circular', 'lugar', 'municipio', 'responsable',
        'conFotos', 'plazo', 'caso');
};
$responsables = array_keys($monitores);
for ($sabado = $sabadoSiguiente($inicioRonda->modify('+14 days')); $sabado <= $hoy->modify('+8 weeks'); $sabado = $sabado->modify('+1 week')) {
    $nuevoEvento('Actividad de sábado ' . $sabado->format('d/m'), $sabado->setTime(10, 30), $sabado->setTime(13, 30), 'sabado',
        [], false, 'Local del grupo', 'Valencia', $idUsuario($responsables[mt_rand(0, count($responsables) - 1)]),
        $sabado < $hoy && mt_rand(0, 2) === 0);
}
$nuevoEvento('Reunión de familias de inicio de ronda', $dia('-55 days')->setTime(18, 0), $dia('-55 days')->setTime(19, 30),
    'reunión de familias', [], false, 'Local del grupo', 'Valencia', $idUsuario(2));
$nuevoEvento('Excursión de Manada a la Albufera', $dia('-25 days')->setTime(9, 0), $dia('-25 days')->setTime(18, 0),
    'excursion', ['manada'], true, 'Parque natural de la Albufera', 'Valencia', $idUsuario(9), true);
$nuevoEvento('Ruta de Colonia por el río', $dia('-11 days')->setTime(10, 0), $dia('-11 days')->setTime(14, 0),
    'excursion', ['colonia'], true, 'Jardín del Turia', 'Valencia', $idUsuario(10), true);
// Los tres de los casos de uso, con el plazo de respuesta abierto.
$nuevoEvento('Excursión de Colonia y Manada a la granja escuela', $dia('+5 days')->setTime(9, 30), $dia('+5 days')->setTime(17, 0),
    'excursion', ['colonia', 'manada'], true, 'Granja escuela El Romeral', 'Bétera', $idUsuario(2), false, [30, 24], 'granja');
$nuevoEvento('Acampada de Navidad de Tropa y Posta', $dia('+9 days')->setTime(18, 0), $dia('+11 days')->setTime(17, 0),
    'acampada', ['tropa', 'posta'], true, 'Albergue de la Calderona', 'Serra', $idUsuario(2), false, [30, 48], 'acampada');
$nuevoEvento('Travesía de Rutas por la sierra', $dia('+17 days')->setTime(8, 0), $dia('+19 days')->setTime(19, 0),
    'acampada', ['rutas'], true, 'Sierra de Espadán', 'Eslida', $idUsuario(8), false, [30, 48], 'travesia');
$nuevoEvento('Festival de Navidad', $dia('+31 days')->setTime(17, 0), $dia('+31 days')->setTime(20, 0),
    'festival', [], false, 'Salón de actos del barrio', 'Valencia', $idUsuario(11));
$nuevoEvento('Acampada de invierno de grupo', $dia('+60 days')->setTime(18, 0), $dia('+62 days')->setTime(17, 0),
    'acampada', [], true, 'Campamento Los Pinos', 'Alcublas', $idUsuario(3));
// Ronda anterior (galería e historial).
$anterior = fn(string $fecha) => new DateTimeImmutable(((int) $inicioRonda->format('Y') - 1) . '-' . $fecha);
$siguienteAnio = fn(string $fecha) => new DateTimeImmutable($inicioRonda->format('Y') . '-' . $fecha);
$nuevoEvento('Festival de Navidad', $anterior('12-20 17:00'), $anterior('12-20 20:00'), 'festival', [], false,
    'Salón de actos del barrio', 'Valencia', $idUsuario(11), true);
$nuevoEvento('Acampada de primavera', $siguienteAnio('04-10 18:00'), $siguienteAnio('04-12 17:00'), 'acampada', [], true,
    'Albergue de la Calderona', 'Serra', $idUsuario(12), true);
$nuevoEvento('Campamento de verano', $siguienteAnio('07-15 10:00'), $siguienteAnio('07-29 18:00'), 'acampada', [], true,
    'Campamento Los Pinos', 'Alcublas', $idUsuario(3), true);

// Los pasados de esta ronda con circular se crean con una fecha futura y el plazo abierto (las
// familias solo responden antes de que empiecen) y después se les pone su fecha.
$fechaProvisional = $dia('+90 days');
foreach ($eventos as $indice => &$evento) {
    $pasadoConCircular = $evento['circular'] && $evento['fin'] < $hoy && $evento['inicio'] >= $inicioRonda;
    $duracion = $evento['inicio']->diff($evento['fin']);
    $inicio = $pasadoConCircular ? $fechaProvisional->modify('+' . $indice . ' days')->setTime(10, 0) : $evento['inicio'];
    $evento['provisional'] = $pasadoConCircular ? [$inicio, $inicio->add($duracion)] : null;
    $evento['datos'] = [
        'nombre' => $evento['nombre'], 'tipo' => $evento['tipo'], 'circular' => $evento['circular'] ? '1' : '0',
        'lugar' => $evento['lugar'], 'municipio' => $evento['municipio'], 'provincia' => 'Valencia',
        'comunidad' => 'Comunitat Valenciana', 'id_responsable' => $evento['responsable'], 'convocatorias' => $evento['convoca'],
        'apertura_dias' => $evento['plazo'][0] ?? null, 'cierre_horas' => $evento['plazo'][1] ?? null,
    ];
    $plazoProvisional = $pasadoConCircular ? ['apertura_dias' => 365, 'cierre_horas' => 0] : [];
    $admin->formulario('/api/superapi.php?ruta=crear', ['tabla' => 'eventos', 'datos' => json_encode($plazoProvisional + $evento['datos'] + [
        'fecha_inicio' => $inicio->format('Y-m-d H:i:s'),
        'fecha_fin' => ($pasadoConCircular ? $inicio->add($duracion) : $evento['fin'])->format('Y-m-d H:i:s'),
    ])]);
}
unset($evento);
$registrosEventos = $tabla('eventos');
foreach ($eventos as &$evento) {
    $inicio = ($evento['provisional'][0] ?? $evento['inicio'])->format('Y-m-d H:i:s');
    foreach ($registrosEventos as $registro) {
        if ($registro['nombre'] === $evento['nombre'] && $registro['fecha_inicio'] === $inicio) {
            $evento['id'] = (int) $registro['id'];
        }
    }
}
unset($evento);
$eventoCaso = fn(string $caso) => array_values(array_filter($eventos, fn($evento) => $evento['caso'] === $caso))[0];
echo '  ' . count($eventos) . " eventos\n";

// ---------- 5. Asistencias y circulares ----------

echo "Asistencias y circulares\n";
$circularPdf = fn(array $evento, array $educando) => archivo('circular.pdf', crearPdf('Autorización de participación', [
    'Actividad: ' . $evento['nombre'],
    'Educando: ' . $educando['nombre'] . ' ' . $educando['apellidos'],
    'Autorizo su participación en la actividad indicada.',
    'Documento de ejemplo con datos ficticios.',
]), 'application/pdf');
$responder = function (array $evento, array $educando, string $estado, bool $conCircular) use ($clientes, $circularPdf): void {
    $familia = $clientes[$educando['familia']];
    $familia->json('/api/superapi.php?ruta=asistencia_tutor', [
        'evento' => $evento['id'], 'educando' => $educando['id'], 'estado' => $estado,
    ]);
    if ($estado === 'si' && $conCircular) {
        $familia->formulario("/api/archivo.php?tipo=entrega&evento={$evento['id']}&educando={$educando['id']}", [
            'archivo' => $circularPdf($evento, $educando),
        ]);
    }
};
$convocados = fn(array $evento) => array_filter($activos, function ($educando) use ($evento, $secciones) {
    $seccion = seccionEn($educando['naz'], $evento['inicio'], $secciones);
    return $seccion !== null && (!$evento['convoca'] || in_array($seccion, $evento['convoca'], true));
});
$plazoAbierto = function (array $evento) use ($plazosTipo, $ahora): bool {
    $apertura = $evento['plazo'][0] ?? ($plazosTipo[$evento['tipo']]['apertura_dias'] ?? null);
    $cierre = $evento['plazo'][1] ?? ($plazosTipo[$evento['tipo']]['cierre_horas'] ?? null);
    $desde = $apertura === null ? null : $evento['inicio']->modify('-' . (int) $apertura . ' days');
    $hasta = $cierre === null ? $evento['fin'] : $evento['inicio']->modify('-' . (int) $cierre . ' hours');
    return ($desde === null || $ahora >= $desde) && $ahora <= $hasta;
};
$respuestas = 0;
foreach ($eventos as $evento) {
    $pasadoConCircular = $evento['provisional'] !== null;
    $proximo = !$pasadoConCircular && $evento['fin'] >= $hoy;
    if ($proximo && !$plazoAbierto($evento)) {
        continue;
    }
    foreach ($convocados($evento) as $educando) {
        $caso = $educando['familia'] < 15;
        $azar = mt_rand(1, 100);
        if ($proximo) {
            // Las familias de los casos de uso contestan a todo (así solo les quedan los
            // pendientes que se preparan a mano más abajo, en los tres eventos de los casos).
            // Del resto, algunas aún no han contestado.
            if ($caso) {
                if ($evento['caso'] === null) {
                    $responder($evento, $educando, 'si', $evento['circular']);
                }
                continue;
            }
            if ($azar > 70) {
                continue;
            }
            $responder($evento, $educando, $azar <= 58 ? 'si' : 'no', $evento['circular'] && mt_rand(1, 100) <= 65);
        } elseif ($pasadoConCircular) {
            // Pasados con circular: responde la familia y entrega la circular (las de los casos, siempre).
            $responder($evento, $educando, $caso || $azar <= 88 ? 'si' : 'no', true);
        } else {
            // Pasados sin circular o de la ronda anterior: la asistencia la apunta el administrador.
            $admin->formulario('/api/superapi.php?ruta=crear', ['tabla' => 'educandos_asistencias', 'datos' => json_encode([
                'id_educando' => $educando['id'], 'id_evento' => $evento['id'], 'estado' => $azar <= 85 ? 'si' : 'no',
            ])], false);
        }
        $respuestas++;
    }
}
foreach ($eventos as $evento) {
    if ($evento['provisional'] !== null) {
        $admin->formulario('/api/superapi.php?ruta=editar', ['tabla' => 'eventos', 'id' => (string) $evento['id'],
            'datos' => json_encode($evento['datos'] + [
                'fecha_inicio' => $evento['inicio']->format('Y-m-d H:i:s'),
                'fecha_fin' => $evento['fin']->format('Y-m-d H:i:s'),
            ])]);
    }
}
echo "  {$respuestas} respuestas\n";

// Casos de uso en los próximos eventos.
$hijos = fn(int $n) => array_values(array_filter($educandos, fn($educando) => $educando['familia'] === $n));
[$colonia4, $manada4, $tropa4, $posta4] = $hijos(4);
$rutas5 = $hijos(5)[0];
$tropa7 = $hijos(7)[0];
$granja = $eventoCaso('granja');
$acampada = $eventoCaso('acampada');
$travesia = $eventoCaso('travesia');
$revisarCircular = fn(array $evento, array $educando, string $estado, string $observaciones = '') => $clientes[2]->formulario(
    '/api/documentos.php?accion=revisar_circular',
    ['evento' => (string) $evento['id'], 'educando' => (string) $educando['id'], 'estado' => $estado, 'observaciones' => $observaciones]
);
// Usuario 4: Colonia va a la granja con la circular entregada (por revisar); Manada aún no ha
// contestado; Tropa va a la acampada con la circular a corregir y la autorización de ausencia;
// Posta va, pero falta la circular.
$responder($granja, $colonia4, 'si', true);
$responder($acampada, $tropa4, 'si', true);
$revisarCircular($acampada, $tropa4, 'corregir', OBSERVACION_FIRMA);
$clientes[4]->formulario("/api/archivo.php?tipo=ausencia&evento={$acampada['id']}&educando={$tropa4['id']}", [
    'archivo' => archivo('ausencia.pdf', crearPdf('Autorización de ausencia', [
        'Educando: ' . $tropa4['nombre'] . ' ' . $tropa4['apellidos'],
        'Se ausentará el domingo por la mañana.',
        'Documento de ejemplo con datos ficticios.',
    ]), 'application/pdf'),
]);
$responder($acampada, $posta4, 'si', false);
// Usuario 5: va a la travesía con la circular revisada y correcta.
$responder($travesia, $rutas5, 'si', true);
$revisarCircular($travesia, $rutas5, 'revisado');
// Usuario 7: su hijo no va a la acampada.
$responder($acampada, $tropa7, 'no', false);

// ---------- 6. Fichas de inscripción ----------

echo "Documentación\n";
$entregar = function (array $educando, array $documento) use ($clientes): void {
    $clientes[$educando['familia']]->formulario('/api/documentos.php?accion=subir', [
        'id_educando' => (string) $educando['id'], 'codigo' => $documento['codigo'],
        'archivo' => archivo($documento['codigo'] . '.pdf', crearPdf($documento['nombre'], [
            'Educando: ' . $educando['nombre'] . ' ' . $educando['apellidos'],
            'Fecha de nacimiento: ' . $educando['naz'],
            'Documento rellenado de ejemplo con datos ficticios.',
        ]), 'application/pdf'),
    ]);
};
// Al marcarla correcta hay que decir qué permisos concede la familia (E-20).
$revisar = function (Cliente $revisor, array $entrega, string $codigo, string $estado, string $noConcede = '') {
    $campos = ['id' => (string) $entrega['id'], 'estado' => $estado];
    if ($estado === 'corregir') {
        $campos['observaciones'] = OBSERVACION_FIRMA;
    } else {
        foreach (PermisoEducando::delDocumento($codigo) as $permiso) {
            $campos["permisos[{$permiso}]"] = $permiso === $noConcede ? 'no' : 'si';
        }
    }
    $revisor->formulario('/api/documentos.php?accion=revisar', $campos);
};
// Fichas que corresponden a un educando por su edad (las _mayor o _menor) y son obligatorias.
$fichasDe = function (array $educando) use ($clientes, $hoy): array {
    $mayor = (new DateTimeImmutable($educando['naz']))->diff($hoy)->y >= 18;
    $documentos = $clientes[$educando['familia']]->get('/api/documentos.php?accion=educando&id=' . $educando['id'])['documentos'] ?? [];
    return array_values(array_filter($documentos, fn($documento) =>
        ($documento['obligatorio'] || ($mayor && str_ends_with($documento['codigo'], '_mayor')))
        && !($mayor && str_ends_with($documento['codigo'], '_menor'))));
};
$entregaDe = function (array $educando, string $codigo) use ($clientes): ?array {
    foreach ($clientes[2]->get('/api/documentos.php?accion=educando&id=' . $educando['id'])['documentos'] ?? [] as $documento) {
        if ($documento['codigo'] === $codigo) {
            return $documento['entrega'];
        }
    }
    return null;
};
$entregadas = 0;
$revisadas = 0;
foreach ($activos as $educando) {
    $fichas = $fichasDe($educando);
    if ($educando['familia'] === 4) {
        // Colonia y Manada lo entregan todo; Tropa también, pero aún sin revisar; Posta no ha
        // entregado las dos últimas (con el catálogo actual, ninguna). El usuario 2 revisa: todo bien salvo una ficha de Manada,
        // a corregir; Colonia no da permiso de imagen.
        $sinEntregar = $educando === $posta4 ? 2 : 0;
        foreach (array_slice($fichas, 0, count($fichas) - $sinEntregar) as $indice => $documento) {
            $entregar($educando, $documento);
            $entregadas++;
            if ($educando === $tropa4) {
                continue;
            }
            $estado = $educando === $manada4 && $indice === 1 ? 'corregir' : 'revisado';
            $revisar($clientes[2], $entregaDe($educando, $documento['codigo']), $documento['codigo'], $estado,
                $educando === $colonia4 ? 'imagen' : '');
            $revisadas++;
        }
        continue;
    }
    // El resto (también los usuarios 5 y 7): entregan casi todo y un monitor lo revisa. El
    // usuario 5 lo tiene todo entregado y correcto.
    $todo = $educando['familia'] === 5;
    $revisor = $clientes[[2, 8, 9, 10][mt_rand(0, 3)]];
    foreach ($fichas as $documento) {
        if (!$todo && mt_rand(1, 100) > 82) {
            continue;
        }
        $entregar($educando, $documento);
        $entregadas++;
        $azar = mt_rand(1, 100);
        if (!$todo && $azar > 85) {
            continue;
        }
        $revisar($revisor, $entregaDe($educando, $documento['codigo']), $documento['codigo'],
            $todo || $azar <= 75 ? 'revisado' : 'corregir', !$todo && mt_rand(1, 100) <= 15 ? 'imagen' : '');
        $revisadas++;
    }
}
echo "  {$entregadas} fichas entregadas, {$revisadas} revisadas\n";

// ---------- 7. Galería ----------

echo "Galería\n";
$fotos = 0;
foreach ($eventos as $evento) {
    if (!$evento['conFotos']) {
        continue;
    }
    $cantidad = mt_rand(4, 8);
    $campos = ['evento' => (string) $evento['id']];
    for ($i = 0; $i < $cantidad; $i++) {
        $campos["fotos[{$i}]"] = archivo('foto-' . ($i + 1) . '.png', dibujarPaisaje($evento['id'] * 100 + $i), 'image/png');
    }
    $clientes[$responsables[mt_rand(0, count($responsables) - 1)]]->formulario('/api/galeria.php?accion=subir', $campos);
    $fotos += $cantidad;
}
echo "  {$fotos} fotos\n";

// ---------- 8. Facturas ----------

echo "Facturas\n";
// [concepto, categoría, importe, mes-día, usuario responsable, estado final]. Las de abril y
// julio son de la ronda anterior (pagadas). El usuario 2 tiene de los tres estados en la
// ronda actual; el usuario 8, también, para ver qué pasa con ellas al borrarlo.
$compras = [
    ['Comida para la acampada de primavera', 'comida', 286.40, '04-08', 9, 'pagada'],
    ['Bombonas de gas para cocinas de campamento', 'gas', 74.90, '04-02', 2, 'pagada'],
    ['Autobús al campamento de verano', 'otros', 1180.00, '07-10', 3, 'pagada'],
    ['Compra de comida del campamento (semana 1)', 'comida', 642.35, '07-14', 10, 'pagada'],
    ['Compra de comida del campamento (semana 2)', 'comida', 598.10, '07-21', 8, 'pagada'],
    ['Gasolina de la furgoneta: campamento', 'gasolina', 96.20, '07-16', 11, 'pagada'],
    ['Material de manualidades de Colonia', 'material', 42.15, '10-03', 12, 'revisada'],
    ['Cuerdas y mosquetones para Tropa', 'material', 133.70, '10-07', 2, 'revisada'],
    ['Factura de la luz del local', 'luz', 61.43, '10-12', 8, 'pagada'],
    ['Envío de pañoletas nuevas', 'envíos', 12.50, '10-15', 3, 'pendiente'],
    ['Merienda de la excursión de Manada', 'comida', 48.60, '10-20', 2, 'pagada'],
    ['Gasolina de la furgoneta: excursión', 'gasolina', 54.00, '10-24', 8, 'revisada'],
    ['Pilas y linternas', 'material', 39.95, '11-02', 2, 'pendiente'],
    ['Comida para la acampada de otoño', 'comida', 212.30, '11-10', 13, 'pagada'],
    ['Bombonas de gas para la acampada de otoño', 'gas', 49.90, '11-12', 14, 'revisada'],
    ['Factura de la luz del local', 'luz', 58.12, '11-12', 9, 'pendiente'],
    ['Agua para la acampada de otoño', 'agua', 22.40, '11-14', 2, 'pendiente'],
    ['Material de botiquín', 'material', 67.25, '11-15', 8, 'pendiente'],
    ['Decoración del Festival de Navidad', 'material', 35.80, '12-01', 10, 'pendiente'],
];
$facturas = 0;
foreach ($compras as $indice => [$concepto, $categoria, $precio, $mesDia, $n, $estado]) {
    [$mes, $diaMes] = array_map('intval', explode('-', $mesDia));
    $fecha = $mes < 9
        ? $siguienteAnio($mesDia . ' 11:00')
        : $inicioRonda->setDate((int) $inicioRonda->format('Y'), $mes, $diaMes)->setTime(11, 0);
    if ($fecha > $hoy) {
        continue;
    }
    $id = $clientes[$n]->formulario('/api/facturas.php?accion=crear', [
        'numero_fact' => (string) (2000 + $indice * 37), 'CIF_prov' => 'B' . sprintf('%08d', 46000000 + $indice * 1231),
        'fecha_emision' => $fecha->format('Y-m-d\TH:i'), 'fecha_compra' => $fecha->format('Y-m-d\TH:i'),
        'concepto' => $concepto, 'precio' => number_format($precio, 2, '.', ''), 'categoria' => $categoria,
        'imagen' => archivo('tique.png', dibujarTique(500 + $indice), 'image/png'),
    ])['id'];
    // Tesorería (usuario 3, con «Cuotas») la revisa y la paga.
    foreach ($estado === 'pendiente' ? [] : ($estado === 'revisada' ? ['revisada'] : ['revisada', 'pagada']) as $paso) {
        $clientes[3]->formulario('/api/facturas.php?accion=estado', ['id' => (string) $id, 'estado' => $paso]);
    }
    $facturas++;
}
echo "  {$facturas} facturas con su tique\n";

// ---------- 9. Inventario ----------

echo "Inventario\n";
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/inventario-ejemplo.php') . ' '
    . escapeshellarg($base) . ' ' . escapeshellarg($correo(2)) . ' ' . escapeshellarg(CONTRASENA_TEMPORAL) . ' --confirmar');

// ---------- 10. Contraseñas demo-N ----------

// demo-N es más corta que la política (8 caracteres): se pone directamente, como en demo.sql.
$cambiar = $db->prepare('UPDATE usuarios SET `contraseña` = ? WHERE email = ?');
foreach (range(1, 30) as $n) {
    $cambiar->execute([cifrarContrasena('demo-' . $n), $correo($n)]);
}

array_map('unlink', glob($carpetaTemporal . '/*'));
rmdir($carpetaTemporal);
echo "\nHecho. Cuentas usuarioN" . DOMINIO_EJEMPLO . " con la contraseña demo-N:\n"
    . "  1 administrador · 2 monitor · 3 monitor con Cuotas (tesorería) · 4 tutor con hijos en todas las secciones menos Rutas\n"
    . "  5 tutor con una hija de 18 años, todo en orden · 6 tutor con dos hijos dados de baja · 7 comité con Merchandising (tesorería)\n"
    . "  8 monitor con facturas (para borrarlo) · 9-14 monitores · 15-30 familias\n";
