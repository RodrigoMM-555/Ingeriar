<?php

// Pruebas automáticas de Ingeriar (E-07).
//
// Comprueba por HTTP el login, las contraseñas, los permisos por rol, la copia de
// seguridad, el instalador y la galería. Crea sus propios usuarios, educando y
// eventos de prueba (correos @pruebas.ingeriar.test) y los borra al terminar.
//
// Uso (desde la raíz del proyecto, con las mismas variables de entorno que Apache):
//   INGERIAR_DB_PASSWORD=... php server/pruebas/pruebas.php http://localhost/ingeriar --confirmar
//   Añadir --markdown para obtener la tabla de resultados para docs/PLAN-PRUEBAS.md.
//
// Ejecutar SOLO contra una base de datos de pruebas: escribe y borra datos.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta desde la línea de comandos.');
}

require_once __DIR__ . '/../data/database.php';
require_once __DIR__ . '/../reuniones/Directo.php';
require_once __DIR__ . '/../dominio/AvisosPush.php';
require_once __DIR__ . '/../data/almacenamiento.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../auth/contrasenas.php';
require_once __DIR__ . '/../auth/permisos.php';
require_once __DIR__ . '/../auth/album.php';
require_once __DIR__ . '/../dominio/ContrasenaUsuario.php';
require_once __DIR__ . '/../dominio/Educando.php';
require_once __DIR__ . '/../dominio/Evento.php';
require_once __DIR__ . '/../dominio/Usuario.php';
require_once __DIR__ . '/../reuniones/ControladorReuniones.php';
require_once __DIR__ . '/migracion-sql.php';
require_once __DIR__ . '/../instalacion/Dependencias.php';
require_once __DIR__ . '/../dominio/CircularEvento.php';
require_once __DIR__ . '/../dominio/AltaConFicha.php';
require_once __DIR__ . '/../idioma/idioma.php';

$argumentos = array_slice($argv, 1);
$base = rtrim((string) ($argumentos[0] ?? ''), '/');
if ($base === '' || str_starts_with($base, '--') || !in_array('--confirmar', $argumentos, true)) {
    fwrite(STDERR, "Uso: php server/pruebas/pruebas.php <url-base> --confirmar [--markdown]\n"
        . "Ejemplo: php server/pruebas/pruebas.php http://localhost --confirmar\n"
        . "Escribe y borra datos de prueba: úsalo solo con una base de datos de pruebas.\n");
    exit(2);
}
$formatoMarkdown = in_array('--markdown', $argumentos, true);

const DOMINIO_PRUEBAS = '@pruebas.ingeriar.test';
const CONTRASENA_PRUEBAS = 'pruebas-2026';
const CARPETA_PRUEBAS = 'pruebas-automaticas';
// E-28: plantilla ficticia de la circular de participación (solo si el grupo no tiene ninguna).
const PLANTILLA_CIRCULAR_PRUEBAS = 'prueba-automatica-circular.pdf';
const PLANTILLA_AUSENCIA_PRUEBAS = 'prueba-automatica-ausencia.pdf';
// Ronda ficticia muy antigua (2000-2001) para probar el borrado de rondas vencidas (E-16).
const RONDA_ANTIGUA_PRUEBAS = '00-01';
// E-41: ronda de la galería en la que suben las pruebas las fotos sin evento y las del Drive.
const RONDA_GALERIA_PRUEBAS = 1960;
// Final del nombre de las carpetas de fichas permanentes que crean las pruebas (E-38).
const SUFIJO_FICHAS_PRUEBAS = '-prueba-automatica-fichas';

// ---------- Cliente HTTP con su propia sesión (una cookie por rol) ----------

class ClienteHttp
{
    private string $cookies;

    public function __construct(private string $base)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'ingeriar-cookies-');
    }

    public function __destruct()
    {
        if (is_file($this->cookies)) {
            unlink($this->cookies);
        }
    }

    public function get(string $ruta): array
    {
        return $this->peticion($ruta, null);
    }

    public function post(string $ruta, array|string $campos): array
    {
        return $this->peticion($ruta, $campos);
    }

    public function json(string $ruta, array $datos): array
    {
        return $this->peticion($ruta, json_encode($datos), ['Content-Type: application/json']);
    }

    // E-36: con cabeceras propias (X-Ingeriar-Idioma).
    public function getCon(string $ruta, array $cabeceras): array
    {
        return $this->peticion($ruta, null, $cabeceras);
    }

    public function jsonCon(string $ruta, array $datos, array $cabeceras): array
    {
        return $this->peticion($ruta, json_encode($datos), ['Content-Type: application/json', ...$cabeceras]);
    }

    // Envía varias peticiones POST con JSON a la vez (para probar escrituras simultáneas).
    public function jsonEnParalelo(string $ruta, array $cuerpos): array
    {
        $multi = curl_multi_init();
        $manejadores = [];
        foreach ($cuerpos as $cuerpo) {
            $curl = curl_init($this->base . $ruta);
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIEFILE => $this->cookies,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($cuerpo),
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_TIMEOUT => 20,
            ]);
            curl_multi_add_handle($multi, $curl);
            $manejadores[] = $curl;
        }
        do {
            $estado = curl_multi_exec($multi, $activas);
            if ($activas) {
                curl_multi_select($multi);
            }
        } while ($activas && $estado === CURLM_OK);
        $codigos = [];
        foreach ($manejadores as $curl) {
            $codigos[] = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $curl);
        }
        curl_multi_close($multi);
        return $codigos;
    }

    public function iniciarSesion(string $email): int
    {
        $codigo = $this->json('/api/login.php', [
            'email' => $email,
            'contrasena' => CONTRASENA_PRUEBAS,
        ])['codigo'];
        // E-37: si la base ya tiene una política publicada, se acepta para poder probar el resto.
        if ($codigo === 200) {
            $this->aceptarPolitica();
        }
        return $codigo;
    }

    // Acepta la política de privacidad si está pendiente. Devuelve el código, o null si no hacía falta.
    public function aceptarPolitica(): ?int
    {
        $datos = $this->get('/api/privacidad.php?accion=ver')['json'] ?? [];
        return ($datos['pendiente'] ?? false)
            ? $this->json('/api/privacidad.php?accion=aceptar', ['version' => $datos['politica']['version']])['codigo']
            : null;
    }

    private function peticion(string $ruta, array|string|null $cuerpo, array $cabeceras = []): array
    {
        $cabecerasRespuesta = [];
        $curl = curl_init($this->base . $ruta);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_HTTPHEADER => $cabeceras,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HEADERFUNCTION => function ($curl, string $linea) use (&$cabecerasRespuesta): int {
                $partes = explode(':', $linea, 2);
                if (count($partes) === 2) {
                    $cabecerasRespuesta[strtolower(trim($partes[0]))] = trim($partes[1]);
                }
                return strlen($linea);
            },
        ]);
        if ($cuerpo !== null) {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $cuerpo);
        }
        $texto = curl_exec($curl);
        $codigo = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        if ($texto === false) {
            throw new RuntimeException('No se pudo conectar con ' . $this->base . ': ' . $error);
        }
        return [
            'codigo' => $codigo,
            'texto' => $texto,
            'json' => json_decode($texto, true),
            'cabeceras' => $cabecerasRespuesta,
        ];
    }
}

// ---------- Registro de resultados ----------

$resultados = [];

function prueba(string $id, string $descripcion, callable $comprobacion): void
{
    global $resultados;
    try {
        $detalle = $comprobacion();
        $superada = $detalle === true || $detalle === null;
        $mensaje = is_string($detalle) ? $detalle : '';
    } catch (Throwable $error) {
        $superada = false;
        $mensaje = $error->getMessage();
    }
    $resultados[] = compact('id', 'descripcion', 'superada', 'mensaje');
    echo ($superada ? '  OK     ' : '  FALLO  ') . $id . '  ' . $descripcion
        . ($superada || $mensaje === '' ? '' : '  → ' . $mensaje) . "\n";
}

// Devuelve true o un texto que explica qué se esperaba.
function esperar(array $respuesta, int $codigo): bool|string
{
    return $respuesta['codigo'] === $codigo
        ? true
        : "se esperaba {$codigo} y llegó {$respuesta['codigo']}: " . substr($respuesta['texto'], 0, 120);
}

// E-28: PDF de formulario mínimo y ficticio (una página A4) con campos de texto y casillas,
// como las circulares de la FEV: tabla de referencias clásica y casillas cuyo estado marcado se
// llama «No». $listas: desplegables [nombre => opciones], como la fecha de la autorización de
// ausencia. Sin campos, es un PDF normal sin formulario.
function crearPdfFormulario(array $textos, array $casillas = [], array $listas = []): string
{
    $objetos = [];
    $anotaciones = [];
    $siguiente = 6;
    $y = 800;
    foreach ($textos as $nombre) {
        $objetos[$siguiente] = "<</Type/Annot/Subtype/Widget/FT/Tx/T({$nombre})/Rect[100 {$y} 400 " . ($y + 20) . ']'
            . '/DA(0 g /F0 10 Tf)/MK<</BC[0 0 0]/BG[1 1 1]>>/F 4/P 3 0 R>>';
        $anotaciones[] = $siguiente++;
        $y -= 25;
    }
    foreach ($casillas as $nombre) {
        $apagada = $siguiente++;
        $marcada = $siguiente++;
        $objetos[$apagada] = "<</Type/XObject/Subtype/Form/BBox[0 0 12 12]/Length 0>>\nstream\n\nendstream";
        $objetos[$marcada] = "<</Type/XObject/Subtype/Form/BBox[0 0 12 12]/Length 15>>\nstream\n0 0 12 12 re f\nendstream";
        $objetos[$siguiente] = "<</Type/Annot/Subtype/Widget/FT/Btn/T({$nombre})/Rect[100 {$y} 112 " . ($y + 12) . ']'
            . "/V/Off/AS/Off/AP<</N<</Off {$apagada} 0 R/No {$marcada} 0 R>>>>/F 4/P 3 0 R>>";
        $anotaciones[] = $siguiente++;
        $y -= 25;
    }
    foreach ($listas as $nombre => $opciones) {
        $lista = implode('', array_map(fn($opcion) => "({$opcion})", $opciones));
        $objetos[$siguiente] = "<</Type/Annot/Subtype/Widget/FT/Ch/Ff 131072/T({$nombre})/Opt[{$lista}]"
            . "/Rect[100 {$y} 200 " . ($y + 20) . ']/DA(0 g /F0 10 Tf)/F 4/P 3 0 R>>';
        $anotaciones[] = $siguiente++;
        $y -= 25;
    }
    $referencias = implode(' ', array_map(fn($numero) => "{$numero} 0 R", $anotaciones));
    $conFormulario = $anotaciones !== [];
    $objetos[1] = '<</Type/Catalog/Pages 2 0 R' . ($conFormulario ? '/AcroForm 4 0 R' : '') . '>>';
    $objetos[2] = '<</Type/Pages/Kids[3 0 R]/Count 1>>';
    $objetos[3] = '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]' . ($conFormulario ? "/Annots[{$referencias}]" : '') . '>>';
    $objetos[4] = "<</Fields[{$referencias}]/DR<</Font<</F0 5 0 R>>>>>>";
    $objetos[5] = '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>';
    ksort($objetos);
    $pdf = "%PDF-1.7\n";
    $posiciones = [];
    foreach ($objetos as $numero => $cuerpo) {
        $posiciones[$numero] = strlen($pdf);
        $pdf .= "{$numero} 0 obj\n{$cuerpo}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (max(array_keys($objetos)) + 1) . "\n0000000000 65535 f \n";
    for ($numero = 1; $numero <= max(array_keys($objetos)); $numero++) {
        $pdf .= sprintf('%010d 00000 n', $posiciones[$numero] ?? 0) . " \n";
    }
    return $pdf . "trailer\n<</Size " . (max(array_keys($objetos)) + 1) . "/Root 1 0 R>>\nstartxref\n{$xref}\n%%EOF\n";
}

// PNG mínimo válido generado sin la extensión gd.
function crearPng(string $ruta): void
{
    $ancho = 8;
    $alto = 8;
    $filas = str_repeat("\x00" . str_repeat("\xC8\x1E\x1E", $ancho), $alto);
    $trozo = static fn(string $tipo, string $datos): string =>
        pack('N', strlen($datos)) . $tipo . $datos . pack('N', crc32($tipo . $datos));
    file_put_contents($ruta, "\x89PNG\r\n\x1a\n"
        . $trozo('IHDR', pack('NNCCCCC', $ancho, $alto, 8, 2, 0, 0, 0))
        . $trozo('IDAT', gzcompress($filas))
        . $trozo('IEND', ''));
}

// ---------- Preparación de datos de prueba ----------

$db = obtenerConexion();

function limpiarDatosPrueba(PDO $db): void
{
    $eventos = $db->query("SELECT id FROM eventos WHERE nombre LIKE 'Prueba automática%'")
        ->fetchAll(PDO::FETCH_COLUMN);
    $base = realpath(__DIR__ . '/../../storage/documentos');
    foreach ($eventos as $evento) {
        // Circulares subidas a eventos de prueba (pueden estar en la carpeta de cualquier ronda).
        $circulares = $db->prepare('SELECT archivo_entrega FROM educandos_asistencias WHERE id_evento = ? AND archivo_entrega IS NOT NULL');
        $circulares->execute([$evento]);
        foreach ($circulares->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
            $ruta = $base !== false ? realpath($base . '/' . $archivo) : false;
            if ($ruta && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) && is_file($ruta)) {
                unlink($ruta);
                $carpeta = dirname($ruta);
                while ($carpeta !== $base && is_dir($carpeta) && count(scandir($carpeta)) === 2) {
                    rmdir($carpeta);
                    $carpeta = dirname($carpeta);
                }
            }
        }
        // E-21: autorizaciones de ausencia de los eventos de prueba.
        if ($db->query("SHOW TABLES LIKE 'ausencias_evento'")->fetchColumn()) {
            $ausencias = $db->prepare('SELECT archivo FROM ausencias_evento WHERE id_evento = ?');
            $ausencias->execute([$evento]);
            foreach ($ausencias->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
                $ruta = $base !== false ? realpath($base . '/' . $archivo) : false;
                if ($ruta && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) && is_file($ruta)) {
                    unlink($ruta);
                    $carpeta = dirname($ruta);
                    while ($carpeta !== $base && is_dir($carpeta) && count(scandir($carpeta)) === 2) {
                        rmdir($carpeta);
                        $carpeta = dirname($carpeta);
                    }
                }
            }
        }
        $fotos = $db->prepare('SELECT archivo FROM galeria_fotos WHERE id_evento = ?');
        $fotos->execute([$evento]);
        foreach ($fotos->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
            borrarDeAlmacen('galeria', $archivo);
        }
        // E-41: al borrar un evento sus fotos se quedan (sin evento): se quitan antes.
        $db->prepare('DELETE FROM galeria_fotos WHERE id_evento = ?')->execute([$evento]);
        $db->prepare('DELETE FROM eventos WHERE id = ?')->execute([$evento]);
    }
    // Documentación de inscripción (E-14) de los educandos y plantillas de prueba.
    if ($db->query("SHOW TABLES LIKE 'documentos_educando'")->fetchColumn()) {
        $base = __DIR__ . '/../../storage/documentos/';
        foreach ($db->query("SELECT d.archivo FROM documentos_educando d JOIN educandos e ON e.id = d.id_educando
                             WHERE e.DNI LIKE '9999999_Z'")->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
            if (is_file($base . $archivo)) {
                unlink($base . $archivo);
            }
            // Carpetas vacías del educando, la sección y la ronda.
            $carpeta = dirname($base . $archivo);
            while (str_starts_with(realpath($carpeta) ?: '', realpath($base)) && realpath($carpeta) !== realpath($base)
                && is_dir($carpeta) && count(scandir($carpeta)) === 2) {
                rmdir($carpeta);
                $carpeta = dirname($carpeta);
            }
        }
        $db->query("DELETE d FROM documentos_educando d JOIN educandos e ON e.id = d.id_educando WHERE e.DNI LIKE '9999999_Z'");
        foreach ($db->query("SELECT archivo_plantilla FROM documentos_base WHERE codigo LIKE 'prueba\\_%'
                             AND archivo_plantilla IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN) as $plantilla) {
            if (is_file($base . 'biblioteca/' . basename($plantilla))) {
                unlink($base . 'biblioteca/' . basename($plantilla));
            }
        }
        $db->query("DELETE FROM documentos_base WHERE codigo LIKE 'prueba\\_%'");
    }
    // E-28: plantillas ficticias de la circular y de la autorización de ausencia, si las puso
    // la prueba (no había ninguna).
    if ($db->query("SHOW TABLES LIKE 'documentos_base'")->fetchColumn()) {
        foreach (['participacion' => PLANTILLA_CIRCULAR_PRUEBAS, 'autorizacion_ausencia' => PLANTILLA_AUSENCIA_PRUEBAS] as $codigo => $archivo) {
            $db->prepare('UPDATE documentos_base SET archivo_plantilla = NULL WHERE codigo = ? AND archivo_plantilla = ?')
                ->execute([$codigo, $archivo]);
            $rutaPlantilla = __DIR__ . '/../../storage/documentos/biblioteca/' . $archivo;
            if (is_file($rutaPlantilla)) {
                unlink($rutaPlantilla);
            }
        }
    }
    $db->prepare("DELETE FROM educandos WHERE DNI LIKE '9999999_Z'")->execute();
    $db->prepare('DELETE FROM registro_accesos WHERE usuario_email LIKE ?')->execute(['%' . DOMINIO_PRUEBAS]);
    $imagenes = $db->prepare('SELECT f.imagen_factura FROM facturas f JOIN usuarios u ON u.id = f.responsable_id
                              WHERE u.email LIKE ? AND f.imagen_factura IS NOT NULL');
    $imagenes->execute(['%' . DOMINIO_PRUEBAS]);
    foreach ($imagenes->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
        borrarDeAlmacen('facturas', $archivo);
    }
    $db->prepare('DELETE f FROM facturas f JOIN usuarios u ON u.id = f.responsable_id WHERE u.email LIKE ?')
        ->execute(['%' . DOMINIO_PRUEBAS]);
    // E-32: facturas de prueba que se quedaron sin usuario al borrarlo.
    $db->prepare("DELETE FROM facturas WHERE responsable_id IS NULL AND concepto LIKE 'Prueba E-32%'")->execute();
    // E-37: versiones de la política publicadas por las pruebas, con sus aceptaciones.
    if ($db->query("SHOW TABLES LIKE 'politicas_privacidad'")->fetchColumn()) {
        $dePruebas = '(SELECT id FROM usuarios WHERE email LIKE ?)';
        $db->prepare("DELETE a FROM politicas_aceptaciones a JOIN politicas_privacidad p ON p.id = a.id_politica
                      WHERE p.publicada_por IN {$dePruebas}")->execute(['%' . DOMINIO_PRUEBAS]);
        $db->prepare("DELETE FROM politicas_privacidad WHERE publicada_por IN {$dePruebas}")
            ->execute(['%' . DOMINIO_PRUEBAS]);
    }
    // E-41: fotos subidas por los usuarios de prueba o en la ronda de pruebas, y las carpetas
    // del Drive de esa ronda (de las más hondas hacia arriba: una carpeta con hijas no se borra).
    if ($db->query("SHOW TABLES LIKE 'galeria_carpetas'")->fetchColumn()) {
        $fotos = $db->prepare('SELECT archivo FROM galeria_fotos
                               WHERE ronda = ? OR id_usuario IN (SELECT id FROM usuarios WHERE email LIKE ?)');
        $fotos->execute([RONDA_GALERIA_PRUEBAS, '%' . DOMINIO_PRUEBAS]);
        foreach ($fotos->fetchAll(PDO::FETCH_COLUMN) as $archivo) {
            borrarDeAlmacen('galeria', $archivo);
        }
        $db->prepare('DELETE FROM galeria_fotos WHERE ronda = ? OR id_usuario IN (SELECT id FROM usuarios WHERE email LIKE ?)')
            ->execute([RONDA_GALERIA_PRUEBAS, '%' . DOMINIO_PRUEBAS]);
        $hojas = $db->prepare('DELETE c FROM galeria_carpetas c LEFT JOIN galeria_carpetas h ON h.id_padre = c.id
                               WHERE c.ronda = ? AND h.id IS NULL');
        do {
            $hojas->execute([RONDA_GALERIA_PRUEBAS]);
        } while ($hojas->rowCount() > 0);
        borrarCarpeta(__DIR__ . '/../../storage/galeria/' . codigoDeRonda(RONDA_GALERIA_PRUEBAS));
    }
    $db->prepare('DELETE FROM usuarios WHERE email LIKE ?')->execute(['%' . DOMINIO_PRUEBAS]);
    $db->prepare("DELETE FROM roles WHERE codigo LIKE 'prueba\\_%'")->execute();
    // E-29: comisiones creadas por las pruebas.
    if ($db->query("SHOW TABLES LIKE 'comisiones'")->fetchColumn()) {
        $db->prepare("DELETE FROM comisiones WHERE codigo LIKE 'prueba\\_%'")->execute();
    }
    $db->prepare("DELETE FROM tipos_evento WHERE codigo LIKE 'prueba\\_%'")->execute();
    borrarCarpeta(__DIR__ . '/../../storage/documentos/' . CARPETA_PRUEBAS);
    borrarCarpeta(__DIR__ . '/../../storage/documentos/permanente/' . CARPETA_PRUEBAS);
    foreach (glob(__DIR__ . '/../../storage/documentos/permanente/*' . SUFIJO_FICHAS_PRUEBAS) as $carpeta) {
        borrarCarpeta($carpeta);
    }
    borrarCarpeta(__DIR__ . '/../../storage/documentos/' . RONDA_ANTIGUA_PRUEBAS);
    borrarCarpeta(__DIR__ . '/../../storage/facturas/' . RONDA_ANTIGUA_PRUEBAS);
}

function borrarCarpeta(string $carpeta): void
{
    if (!is_dir($carpeta)) {
        return;
    }
    foreach (array_diff(scandir($carpeta), ['.', '..']) as $elemento) {
        $ruta = $carpeta . '/' . $elemento;
        is_dir($ruta) ? borrarCarpeta($ruta) : unlink($ruta);
    }
    rmdir($carpeta);
}

function crearEducando(PDO $db, string $dni, ?string $fechaBaja, ?int $tutorId): int
{
    $db->prepare(
        "INSERT INTO educandos (nombre, apellidos, DNI, naz, fecha_baja)
         VALUES ('Educando', 'Prueba', ?, '2015-03-01', ?)"
    )->execute([$dni, $fechaBaja]);
    $id = (int) $db->lastInsertId();
    if ($tutorId !== null) {
        $db->prepare('INSERT INTO usuarios_educandos (id_usuario, id_educando) VALUES (?, ?)')
            ->execute([$tutorId, $id]);
    }
    return $id;
}

// Crea un archivo de entrega de prueba y su asistencia confirmada.
function crearEntrega(PDO $db, int $educandoId, int $eventoId): string
{
    $relativa = CARPETA_PRUEBAS . '/seccion/educando-' . $educandoId . '/entrega.pdf';
    $ruta = __DIR__ . '/../../storage/documentos/' . $relativa;
    if (!is_dir(dirname($ruta))) {
        mkdir(dirname($ruta), 0770, true);
    }
    file_put_contents($ruta, "%PDF-1.4\n% prueba\n");
    $db->prepare(
        "INSERT INTO educandos_asistencias (id_educando, id_evento, estado, archivo_entrega)
         VALUES (?, ?, 'si', ?)"
    )->execute([$educandoId, $eventoId, $relativa]);
    return $ruta;
}

// Crea un usuario de prueba con sus cargos (el primero es el básico).
function crearUsuario(PDO $db, string $nombre, array|string $roles, string $telefono, ?string $hash = null): int
{
    $roles = (array) $roles;
    $conRol = existeColumnaRolAntigua($db);
    $db->prepare(
        'INSERT INTO usuarios (nombre, apellidos, email, telefono, `contraseña`' . ($conRol ? ', rol' : '') . ")
         VALUES (?, 'Prueba', ?, ?, ?" . ($conRol ? ', ?' : '') . ')'
    )->execute([
        $nombre,
        $nombre . DOMINIO_PRUEBAS,
        $telefono,
        $hash ?? cifrarContrasena(CONTRASENA_PRUEBAS),
        ...($conRol ? [$roles[0]] : []),
    ]);
    $id = (int) $db->lastInsertId();
    $insertar = $db->prepare('INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES (?, ?)');
    foreach ($roles as $rol) {
        $insertar->execute([$id, $rol]);
    }
    return $id;
}

function crearFactura(PDO $db, int $responsableId, string $concepto): int
{
    $db->prepare(
        "INSERT INTO facturas (responsable_id, numero_fact, CIF_prov, fecha_emision, fecha_compra,
                               concepto, precio, categoria, estado)
         VALUES (?, 99, 'B00000000', '2026-11-01 10:00:00', '2026-11-01 10:00:00', ?, 10.00, 'material', 'pendiente')"
    )->execute([$responsableId, $concepto]);
    return (int) $db->lastInsertId();
}

// $plazo: [días antes en que se abren las respuestas, horas antes en que se cierran] propios
// del evento (E-18); null usa los de su tipo.
function crearEvento(PDO $db, string $nombre, ?string $seccion, string $fecha = '2026-10-10', ?array $plazo = null): int
{
    $db->prepare(
        "INSERT INTO eventos (nombre, fecha_inicio, fecha_fin, tipo, apertura_dias, cierre_horas)
         VALUES (?, ?, ?, 'sabado', ?, ?)"
    )->execute([$nombre, $fecha . ' 10:00:00', $fecha . ' 13:00:00', $plazo[0] ?? null, $plazo[1] ?? null]);
    $id = (int) $db->lastInsertId();
    if ($seccion !== null) {
        $db->prepare('INSERT INTO eventos_secciones (id_evento, seccion) VALUES (?, ?)')
            ->execute([$id, $seccion]);
    }
    return $id;
}

limpiarDatosPrueba($db);
// El inventario (E-04) está en ficheros JSON: se copian para restaurarlos al terminar.
$carpetaInventario = __DIR__ . '/../../storage/inventario';
$copiaInventario = [];
foreach (['inventario', 'listas'] as $documentoJson) {
    $ruta = "{$carpetaInventario}/{$documentoJson}.json";
    $copiaInventario[$ruta] = is_file($ruta) ? file_get_contents($ruta) : null;
}
// E-37: las pruebas de la política rellenan datos del grupo; la configuración se deja como estaba.
// E-55: lo guardado está en storage/configuracion/config.json (null = no había nada guardado).
$rutaConfiguracion = CARPETA_CONFIGURACION . '/config.json';
$copiaConfiguracion = is_file($rutaConfiguracion) ? file_get_contents($rutaConfiguracion) : null;
// Deja la configuración guardada como estaba en $copia (null: sin fichero guardado).
$restaurarConfiguracion = function (?string $copia) use ($rutaConfiguracion): void {
    if ($copia === null) {
        if (is_file($rutaConfiguracion)) {
            unlink($rutaConfiguracion);
        }
    } else {
        file_put_contents($rutaConfiguracion, $copia);
    }
};
$imagen = tempnam(sys_get_temp_dir(), 'ingeriar-png-');
$falsa = tempnam(sys_get_temp_dir(), 'ingeriar-falsa-');
crearPng($imagen);
file_put_contents($falsa, '<?php echo "no soy una imagen"; ?>');

try {
    crearUsuario($db, 'admin', 'administrador', '699000001');
    crearUsuario($db, 'scouter', 'scouter', '699000002');
    $tutorId = crearUsuario($db, 'tutor', 'tutor', '699000003');
    $antiguoId = crearUsuario($db, 'antiguo', 'tutor', '699000004', hash('sha256', CONTRASENA_PRUEBAS));
    crearUsuario($db, 'enclaro', 'tutor', '699000005', CONTRASENA_PRUEBAS);

    $tutorVencidoId = crearUsuario($db, 'tutorvencido', 'tutor', '699000006');
    // E-13: cargos combinados.
    $scouterId = (int) $db->query("SELECT id FROM usuarios WHERE email = 'scouter" . DOMINIO_PRUEBAS . "'")->fetchColumn();
    $monitor2Id = crearUsuario($db, 'monitor2', 'scouter', '699000007');
    // E-29: los cargos de la comisión de tesorería dan los permisos que daba el cargo «tesoreria».
    crearUsuario($db, 'tesorero', ['scouter', 'cuotas'], '699000008');
    crearUsuario($db, 'comitetesorero', ['comite', 'merchandising'], '699000009');
    $facturaScouter = crearFactura($db, $scouterId, 'Factura del scouter de prueba');
    $facturaMonitor2 = crearFactura($db, $monitor2Id, 'Factura del monitor 2 de prueba');

    // Educando con 11 años al empezar la ronda 2026-2027: sección tropa.
    $educandoId = crearEducando($db, '99999999Z', null, $tutorId);
    // Dado de baja ayer (se conserva) y hace 10 años (vencido), con tutor propio.
    $educandoBajaId = crearEducando($db, '99999998Z', date('Y-m-d', strtotime('-1 day')), $tutorId);
    $educandoVencidoId = crearEducando($db, '99999997Z', date('Y-m-d', strtotime('-10 years')), $tutorVencidoId);

    $eventoTropa = crearEvento($db, 'Prueba automática tropa', 'tropa');
    $eventoColonia = crearEvento($db, 'Prueba automática colonia', 'colonia');
    // Plazo de respuesta abierto desde hace mucho (las pruebas responden a este evento).
    $eventoFuturo = crearEvento($db, 'Prueba automática futura', null, '2099-01-09', [36500, 0]);
    $entregaActiva = crearEntrega($db, $educandoId, $eventoTropa);
    $entregaVencida = crearEntrega($db, $educandoVencidoId, $eventoTropa);

    $anonimo = new ClienteHttp($base);
    $admin = new ClienteHttp($base);
    $scouter = new ClienteHttp($base);
    $tutor = new ClienteHttp($base);

    echo "Pruebas contra {$base}\n\nAutenticación\n";

    prueba('AUT-01', 'Login con contraseña correcta', fn() => $admin->iniciarSesion('admin' . DOMINIO_PRUEBAS) === 200
        ?: 'no se pudo iniciar sesión');
    $scouter->iniciarSesion('scouter' . DOMINIO_PRUEBAS);
    $tutor->iniciarSesion('tutor' . DOMINIO_PRUEBAS);
    prueba('AUT-02', 'Login con contraseña incorrecta → 401', fn() => esperar(
        $anonimo->json('/api/login.php', ['email' => 'admin' . DOMINIO_PRUEBAS, 'contrasena' => 'otra-1234']), 401));
    prueba('AUT-03', 'Login con email inexistente → 401 (mismo mensaje)', function () use ($anonimo) {
        $respuesta = $anonimo->json('/api/login.php', ['email' => 'nadie' . DOMINIO_PRUEBAS, 'contrasena' => 'otra-1234']);
        return esperar($respuesta, 401) === true && ($respuesta['json']['error'] ?? '') === texto('errores.login.incorrectos')
            ?: 'respuesta distinta: ' . $respuesta['texto'];
    });
    prueba('AUT-04', 'Login sin datos → 400', fn() => esperar($anonimo->json('/api/login.php', []), 400));
    prueba('AUT-05', 'Login por GET → 405', fn() => esperar($anonimo->get('/api/login.php'), 405));
    prueba('AUT-06', 'Usuario con sha256 antiguo entra y queda migrado a password_hash', function () use ($base, $db, $antiguoId) {
        $codigo = (new ClienteHttp($base))->iniciarSesion('antiguo' . DOMINIO_PRUEBAS);
        $stmt = $db->prepare('SELECT `contraseña` FROM usuarios WHERE id = ?');
        $stmt->execute([$antiguoId]);
        $hash = (string) $stmt->fetchColumn();
        return $codigo === 200 && str_starts_with($hash, '$2y$') ?: "código {$codigo}, hash " . substr($hash, 0, 7);
    });
    prueba('AUT-07', 'Contraseña guardada en claro no da acceso → 401', fn() => (new ClienteHttp($base))
        ->iniciarSesion('enclaro' . DOMINIO_PRUEBAS) === 401 ?: 'permitió el acceso');
    // E-94: límite de intentos por cuenta e IP.
    $entrarCon = fn(string $email, string $contrasena) => (new ClienteHttp($base))
        ->json('/api/login.php', ['email' => $email, 'contrasena' => $contrasena]);
    $olvidarFallos = fn() => $db->exec("DELETE FROM login_intentos WHERE ip IN ('127.0.0.1', '::1')");
    prueba('AUT-09', 'Diez contraseñas mal en 15 minutos bloquean esa cuenta (429), también a la buena; otra cuenta entra y al caducar vuelve a entrar',
        function () use ($db, $entrarCon, $olvidarFallos) {
            $olvidarFallos();
            $email = 'scouter' . DOMINIO_PRUEBAS;
            $codigos = [];
            for ($intento = 0; $intento < INTENTOS_LOGIN; $intento++) {
                // Con mayúsculas es la misma cuenta.
                $codigos[] = $entrarCon($intento % 2 ? $email : strtoupper($email), 'mala-' . $intento)['codigo'];
            }
            $bloqueada = $entrarCon($email, CONTRASENA_PRUEBAS);
            $otra = $entrarCon('tutor' . DOMINIO_PRUEBAS, CONTRASENA_PRUEBAS)['codigo'];
            $db->exec('UPDATE login_intentos SET fecha = DATE_SUB(fecha, INTERVAL ' . MINUTOS_BLOQUEO_LOGIN . ' MINUTE)');
            $despues = $entrarCon($email, CONTRASENA_PRUEBAS)['codigo'];
            $quedan = (int) $db->query('SELECT COUNT(*) FROM login_intentos')->fetchColumn();
            return $codigos === array_fill(0, INTENTOS_LOGIN, 401) && $bloqueada['codigo'] === 429
                && str_contains($bloqueada['json']['error'] ?? '', (string) MINUTOS_BLOQUEO_LOGIN) && $otra === 200 && $despues === 200 && $quedan === 0
                ?: json_encode([$codigos, $bloqueada['texto'], $otra, $despues, $quedan]);
        });
    prueba('AUT-10', 'Un correo que no existe se bloquea igual, no se guarda escrito, y una contraseña nueva quita el bloqueo',
        function () use ($db, $entrarCon, $olvidarFallos, $antiguoId) {
            $olvidarFallos();
            for ($intento = 0; $intento < INTENTOS_LOGIN; $intento++) {
                $entrarCon('nadie' . DOMINIO_PRUEBAS, 'mala-' . $intento);
                $entrarCon('antiguo' . DOMINIO_PRUEBAS, 'mala-' . $intento);
            }
            $codigos = [$entrarCon('nadie' . DOMINIO_PRUEBAS, 'x')['codigo'], $entrarCon('antiguo' . DOMINIO_PRUEBAS, CONTRASENA_PRUEBAS)['codigo']];
            $escritos = (int) $db->query("SELECT COUNT(*) FROM login_intentos WHERE cuenta NOT REGEXP '^[0-9a-f]{64}$'")->fetchColumn();
            ContrasenaUsuario::marcarDefinitiva($db, $antiguoId);
            $codigos[] = $entrarCon('antiguo' . DOMINIO_PRUEBAS, CONTRASENA_PRUEBAS)['codigo'];
            $olvidarFallos();
            return $codigos === [429, 429, 200] && $escritos === 0 ?: json_encode([$codigos, $escritos]);
        });
    prueba('AUT-08', 'API sin sesión → 401', fn() => esperar($anonimo->get('/api/superapi.php?ruta=usuario_actual'), 401));

    echo "\nTextos e idiomas (E-36)\n";
    $raiz = realpath(__DIR__ . '/../..');
    prueba('IDI-01', 'es.json es JSON válido y tiene el código regional', function () use ($raiz) {
        $textos = json_decode((string) file_get_contents($raiz . '/public/idiomas/es.json'), true);
        return is_array($textos) && is_string($textos['idioma']['local'] ?? null) ?: json_last_error_msg();
    });
    prueba('IDI-02', 'Toda clave de texto usada en el código existe en es.json', function () use ($raiz) {
        $textos = textosIdioma('es');
        // Las definiciones (idioma.js e idioma.php) llevan claves de ejemplo en los comentarios.
        $excluidos = [$raiz . '/public/nucleo/idioma.js', $raiz . '/server/idioma/idioma.php'];
        $faltan = [];
        foreach (['public', 'server'] as $carpeta) {
            $archivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $raiz . '/' . $carpeta, FilesystemIterator::SKIP_DOTS));
            foreach ($archivos as $archivo) {
                $ruta = $archivo->getPathname();
                if (!preg_match('/\.(js|html|php)$/', $ruta) || in_array($ruta, $excluidos, true)
                    || str_contains($ruta, '/server/pruebas/')) {
                    continue;
                }
                $contenido = (string) file_get_contents($ruta);
                // texto("grupo.clave") en JS y PHP, y data-texto*="grupo.clave" en HTML y JS. Solo
                // las claves escritas enteras: si sigue un «+», es un prefijo que se completa en el
                // código (por ejemplo, "asistencia.entregar_" + tipo) y no se puede comprobar aquí.
                preg_match_all('/\btexto\(\s*["\']([a-z0-9_]+(?:\.[a-z0-9_]+)+)["\']\s*[,)]/', $contenido, $llamadas);
                preg_match_all('/data-texto(?:-[a-z-]+)?="([a-z0-9_]+(?:\.[a-z0-9_]+)+)"/', $contenido, $atributos);
                foreach ([...$llamadas[1], ...$atributos[1]] as $clave) {
                    $valor = buscarTexto($textos, $clave);
                    if (!is_string($valor) && !is_string($valor['otros'] ?? null)) {
                        $faltan[] = substr($ruta, strlen($raiz) + 1) . ': ' . $clave;
                    }
                }
            }
        }
        return $faltan === [] ?: implode(', ', array_unique($faltan));
    });
    prueba('IDI-03', 'texto() en el servidor devuelve el texto o, si falta, la propia clave', fn() =>
        texto('idioma.local') === 'es-ES' && texto('no.existe') === 'no.existe'
            ?: texto('idioma.local') . ' / ' . texto('no.existe'));

    // E-36 (parte 2): un texto tal como lo da un fichero de idioma concreto.
    $textoEn = fn(string $codigo, string $clave) => (string) buscarTexto(textosIdioma($codigo), $clave);
    // Claves de un fichero, aplanadas: [clave => [variables]]; los plurales, con sus formas.
    $aplanar = function (array $textos, string $prefijo = '') use (&$aplanar): array {
        $claves = [];
        foreach ($textos as $clave => $valor) {
            $ruta = $prefijo === '' ? (string) $clave : $prefijo . '.' . $clave;
            if (is_array($valor) && isset($valor['otros']) && is_string($valor['otros'])) {
                preg_match_all('/\{(\w+)\}/', implode(' ', array_filter($valor, 'is_string')), $marcas);
                $variables = array_unique($marcas[1]);
                sort($variables);
                $claves[$ruta] = 'plural:' . implode(',', $variables);
            } elseif (is_array($valor)) {
                $claves += $aplanar($valor, $ruta);
            } else {
                preg_match_all('/\{(\w+)\}/', (string) $valor, $marcas);
                $variables = array_unique($marcas[1]);
                sort($variables);
                $claves[$ruta] = implode(',', $variables);
            }
        }
        return $claves;
    };
    // El instalador no se traduce (decisión del usuario): ni sus textos ni los errores que solo da él.
    prueba('IDI-04', 'Cada idioma tiene las mismas claves, variables y plurales que es.json (el instalador va aparte)', function () use ($raiz, $aplanar) {
        $sinInstalador = fn(array $claves) => array_filter($claves,
            fn(string $clave) => !str_starts_with($clave, 'instalador.') && !str_starts_with($clave, 'errores.instalador.')
                && !str_starts_with($clave, 'errores.modelo.'), ARRAY_FILTER_USE_KEY);
        $base = $sinInstalador($aplanar(textosIdioma('es')));
        $diferencias = [];
        $otros = array_diff(array_keys(idiomasDisponibles()), ['es']);
        foreach ($otros as $codigo) {
            $claves = $sinInstalador($aplanar(textosIdioma($codigo)));
            foreach (array_diff_key($base, $claves) as $clave => $_) {
                $diferencias[] = "{$codigo}: falta {$clave}";
            }
            foreach (array_diff_key($claves, $base) as $clave => $_) {
                $diferencias[] = "{$codigo}: sobra {$clave}";
            }
            foreach (array_intersect_key($claves, $base) as $clave => $variables) {
                if ($variables !== $base[$clave]) {
                    $diferencias[] = "{$codigo}: {$clave} lleva «{$variables}» y no «{$base[$clave]}»";
                }
            }
        }
        return $otros !== [] && $diferencias === [] ?: (implode('; ', array_slice($diferencias, 0, 15)) ?: 'solo hay es.json');
    });
    prueba('IDI-05', 'El usuario elige su idioma: los errores salen en él; uno que no existe → 400; null vuelve al del grupo', function () use ($tutor, $textoEn) {
        $antes = $tutor->get('/api/cuenta.php?accion=idioma')['json'] ?? [];
        $guardado = $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => 'va'])['codigo'];
        $error = $tutor->get('/api/cuenta.php?accion=no_existe')['json']['error'] ?? '';
        $actual = $tutor->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['idioma'] ?? null;
        $malo = $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => 'xx'])['codigo'];
        $vuelta = $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => null])['codigo'];
        $despues = $tutor->get('/api/cuenta.php?accion=no_existe')['json']['error'] ?? '';
        return array_key_exists('idioma', $antes) && $antes['idioma'] === null && isset($antes['disponibles']['va']) && $guardado === 200
            && $error === $textoEn('va', 'errores.comun.accion_no_valida') && $actual === 'va' && $malo === 400
            && $vuelta === 200 && $despues === $textoEn('es', 'errores.comun.accion_no_valida')
            && $error !== $despues
            ?: json_encode([$antes, $guardado, $error, $actual, $malo, $vuelta, $despues], JSON_UNESCAPED_UNICODE);
    });
    prueba('IDI-06', 'Sin sesión manda la cabecera X-Ingeriar-Idioma, si existe ese idioma; api/idiomas.php es pública y solo GET', function () use ($anonimo, $textoEn) {
        $ingles = $anonimo->getCon('/api/superapi.php?ruta=usuario_actual', ['X-Ingeriar-Idioma: en'])['json']['error'] ?? '';
        $inventado = $anonimo->getCon('/api/superapi.php?ruta=usuario_actual', ['X-Ingeriar-Idioma: ../es'])['json']['error'] ?? '';
        $idiomas = $anonimo->get('/api/idiomas.php');
        $post = $anonimo->json('/api/idiomas.php', [])['codigo'];
        return $ingles === $textoEn('en', 'errores.comun.no_autenticado')
            && $inventado === $textoEn('es', 'errores.comun.no_autenticado')
            && $idiomas['codigo'] === 200 && ($idiomas['json']['grupo'] ?? '') === 'es'
            && ($idiomas['json']['disponibles']['es'] ?? '') === 'Castellano' && $post === 405
            ?: json_encode([$ingles, $inventado, $idiomas['json'], $post], JSON_UNESCAPED_UNICODE);
    });
    prueba('IDI-07', 'Cada usuario cambia solo su idioma: un id en la petición no sirve para cambiar el de otro', function () use ($tutor, $db, $tutorId) {
        $adminId = (int) $db->query("SELECT id FROM usuarios WHERE email = 'admin" . DOMINIO_PRUEBAS . "'")->fetchColumn();
        $codigo = $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => 'en', 'id_usuario' => $adminId, 'id' => $adminId])['codigo'];
        $consulta = $db->prepare('SELECT id_usuario, idioma FROM usuarios_preferencias WHERE id_usuario IN (?, ?)');
        $consulta->execute([$adminId, $tutorId]);
        $filas = $consulta->fetchAll(PDO::FETCH_KEY_PAIR);
        $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => null]);
        return $codigo === 200 && $filas === [$tutorId => 'en'] ?: json_encode([$codigo, $filas]);
    });
    prueba('TEM-01', 'Cada usuario elige su tema, y solo el suyo; uno que no existe → 400, por GET → 405 y sin sesión → 401; null vuelve al del grupo', function () use ($tutor, $admin, $anonimo, $db) {
        $adminId = (int) $db->query("SELECT id FROM usuarios WHERE email = 'admin" . DOMINIO_PRUEBAS . "'")->fetchColumn();
        $elegir = fn($cliente, $tema) => $cliente->json('/api/cuenta.php?accion=guardar_tema', ['tema' => $tema, 'id_usuario' => $adminId])['codigo'];
        $tiene = fn($cliente) => $cliente->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['tema'] ?? null;
        $codigos = [$elegir($tutor, 'oscuro'), $elegir($tutor, 'morado'), $elegir($tutor, ['oscuro']), $elegir($anonimo, 'oscuro'),
            $tutor->get('/api/cuenta.php?accion=guardar_tema')['codigo']];
        $temas = [$tiene($tutor), $tiene($admin)];
        // El idioma va en la misma fila: cambiar uno no toca el otro.
        $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => 'va']);
        $temas[] = $tiene($tutor);
        $codigos[] = $elegir($tutor, null);
        $temas[] = $tiene($tutor);
        $idioma = $tutor->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['idioma'] ?? null;
        $tutor->json('/api/cuenta.php?accion=guardar_idioma', ['idioma' => null]);
        return $codigos === [200, 400, 400, 401, 405, 200] && $temas === ['oscuro', null, 'oscuro', null] && $idioma === 'va'
            ?: json_encode([$codigos, $temas, $idioma]);
    });
    prueba('IDI-08', 'Idioma del grupo: el tutor → 403; uno que no existe → 400; con «va», quien no ha elegido lo recibe y la política se redacta en él', function () use ($tutor, $admin, $anonimo, $textoEn) {
        $tutorPuede = $tutor->json('/api/superapi.php?ruta=configuracion', ['idioma' => 'va'])['codigo'];
        $malo = $admin->json('/api/superapi.php?ruta=configuracion', ['idioma' => 'xx'])['codigo'];
        $bien = $admin->json('/api/superapi.php?ruta=configuracion', ['idioma' => 'va'])['codigo'];
        $grupo = $anonimo->get('/api/idiomas.php')['json']['grupo'] ?? '';
        $error = $anonimo->get('/api/superapi.php?ruta=usuario_actual')['json']['error'] ?? '';
        $politica = PoliticaPrivacidad::borrador([])[0]['titulo'] ?? '';
        $admin->json('/api/superapi.php?ruta=configuracion', ['idioma' => 'es']);
        return $tutorPuede === 403 && $malo === 400 && $bien === 200 && $grupo === 'va'
            && $error === $textoEn('va', 'errores.comun.no_autenticado')
            && $politica === $textoEn('va', 'privacidad.politica.responsable.titulo')
            ?: json_encode([$tutorPuede, $malo, $bien, $grupo, $error, $politica], JSON_UNESCAPED_UNICODE);
    });

    echo "\nContraseñas\n";
    $nuevoUsuario = fn(string $contrasena, string $email = 'nuevo') => $admin->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'usuarios',
        'datos' => json_encode([
            'nombre' => 'Nuevo', 'apellidos' => 'Prueba', 'email' => $email . DOMINIO_PRUEBAS,
            'telefono' => '699000099', 'contraseña' => $contrasena, 'roles' => ['tutor'],
        ]),
    ]);
    prueba('CON-01', 'Alta con contraseña de menos de 8 caracteres → 400', fn() => esperar($nuevoUsuario('abc1'), 400));
    prueba('CON-02', 'Alta con contraseña solo de letras → 400', fn() => esperar($nuevoUsuario('abcdefgh'), 400));
    prueba('CON-03', 'Alta sin contraseña → 400', fn() => esperar($nuevoUsuario(''), 400));
    prueba('CON-04', 'Alta válida guarda un hash de password_hash', function () use ($nuevoUsuario, $db) {
        $resultado = esperar($nuevoUsuario('scouts2026'), 200);
        $hash = (string) $db->query("SELECT `contraseña` FROM usuarios WHERE email = 'nuevo" . DOMINIO_PRUEBAS . "'")->fetchColumn();
        return $resultado === true && str_starts_with($hash, '$2y$') ?: ($resultado === true ? 'hash ' . substr($hash, 0, 7) : $resultado);
    });
    prueba('CON-05', 'Editar sin contraseña conserva la actual', function () use ($admin, $db) {
        $stmt = $db->query("SELECT id, `contraseña` FROM usuarios WHERE email = 'nuevo" . DOMINIO_PRUEBAS . "'");
        $antes = $stmt->fetch();
        $respuesta = $admin->post('/api/superapi.php?ruta=editar', [
            'tabla' => 'usuarios', 'id' => $antes['id'],
            'datos' => json_encode([
                'nombre' => 'Editado', 'apellidos' => 'Prueba', 'email' => 'nuevo' . DOMINIO_PRUEBAS,
                'telefono' => '699000099', 'contraseña' => '', 'roles' => ['tutor'],
            ]),
        ]);
        $despues = $db->query('SELECT `contraseña` FROM usuarios WHERE id = ' . (int) $antes['id'])->fetchColumn();
        return esperar($respuesta, 200) === true && $despues === $antes['contraseña'] ?: 'la contraseña cambió';
    });
    foreach (['CON-06' => [$admin, 'administrador'], 'CON-07' => [$scouter, 'scouter']] as $id => [$cliente, $rol]) {
        prueba($id, "La tabla usuarios no envía contraseñas ({$rol})", function () use ($cliente) {
            $respuesta = $cliente->get('/api/superapi.php?ruta=tabla&tabla=usuarios');
            return esperar($respuesta, 200) === true && !str_contains($respuesta['texto'], 'contrase')
                ?: 'aparece la columna contraseña';
        });
    }

    echo "\nPermisos por rol\n";
    prueba('PER-01', 'Tutor no puede leer usuarios → 403', fn() => esperar($tutor->get('/api/superapi.php?ruta=tabla&tabla=usuarios'), 403));
    prueba('PER-02', 'Tutor solo ve sus educandos', function () use ($tutor, $educandoId) {
        $registros = $tutor->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? null;
        $ids = array_map('intval', array_column((array) $registros, 'id'));
        return $ids === [$educandoId] ?: 'recibió ' . count($ids) . ' educandos';
    });
    prueba('PER-03', 'Tutor no puede crear eventos → 403', fn() => esperar($tutor->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'eventos', 'datos' => json_encode(['nombre' => 'X', 'tipo' => 'sabado']),
    ]), 403));
    prueba('PER-04', 'Scouter no puede crear usuarios → 403', fn() => esperar($scouter->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'usuarios', 'datos' => json_encode(['nombre' => 'X']),
    ]), 403));
    prueba('PER-05', 'Scouter no puede borrar usuarios → 403', fn() => esperar($scouter->post('/api/superapi.php?ruta=borrar', [
        'tabla' => 'usuarios', 'id' => $tutorId,
    ]), 403));
    prueba('PER-06', 'Tutor solo tiene la entidad educandos', fn() => ($tutor->get('/api/superapi.php?ruta=entidades')['json'] ?? null) === ['educandos']
        ?: 'lista de entidades distinta');
    prueba('PER-07', 'Scouter no puede guardar la configuración → 403', fn() => esperar($scouter->post('/api/superapi.php?ruta=configuracion', [
        'configuracion' => json_encode(['nombre_grupo' => 'X']),
    ]), 403));
    prueba('PER-08', 'Tutor no puede consultar educandos de otro usuario → 403', fn() => esperar(
        $tutor->get('/api/superapi.php?ruta=educandos_usuario&usuario=1'), 403));

    echo "\nColores de la pañoleta (E-34)\n";
    // Las pruebas guardan la configuración real: se copia antes y se deja como estaba.
    $configuracionAntes = is_file($rutaConfiguracion) ? file_get_contents($rutaConfiguracion) : null;
    try {
        $guardarPanoleta = fn($colores) => $admin->post('/api/superapi.php?ruta=configuracion', [
            'configuracion' => json_encode(['colores_panoleta' => $colores]),
        ]);
        prueba('PAN-01', 'La configuración trae colores de la pañoleta (dos por defecto si no hay)', function () use ($scouter) {
            $colores = $scouter->get('/api/superapi.php?ruta=configuracion')['json']['colores_panoleta'] ?? null;
            return is_array($colores) && count($colores) >= 1 ?: json_encode($colores);
        });
        prueba('PAN-02', 'El administrador guarda tres colores y se devuelven en minúsculas', function () use ($admin, $guardarPanoleta) {
            $respuesta = $guardarPanoleta(['#FF0000', '#00ff00', '#0000ff']);
            $colores = $admin->get('/api/superapi.php?ruta=configuracion')['json']['colores_panoleta'] ?? null;
            return esperar($respuesta, 200) === true && $colores === ['#ff0000', '#00ff00', '#0000ff']
                ?: json_encode([$respuesta['codigo'], $colores]);
        });
        prueba('PAN-03', 'Lista vacía, más de 8 colores o un color mal escrito → 400 (y no se guarda)', function () use ($admin, $guardarPanoleta) {
            $codigos = [
                $guardarPanoleta([])['codigo'],
                $guardarPanoleta(array_fill(0, 9, '#ffffff'))['codigo'],
                $guardarPanoleta(['#ff0000', 'red; background:url(x)'])['codigo'],
            ];
            $colores = $admin->get('/api/superapi.php?ruta=configuracion')['json']['colores_panoleta'] ?? null;
            return $codigos === [400, 400, 400] && $colores === ['#ff0000', '#00ff00', '#0000ff']
                ?: json_encode([$codigos, $colores]);
        });
    } finally {
        $restaurarConfiguracion($configuracionAntes);
    }

    echo "\nConfiguración del grupo fuera del código (E-55)\n";
    $configuracionAntes = is_file($rutaConfiguracion) ? file_get_contents($rutaConfiguracion) : null;
    $fabrica = configuracionFabrica();
    $guardada = fn() => is_file($rutaConfiguracion) ? json_decode((string) file_get_contents($rutaConfiguracion), true) : null;
    $rutaConfig = '/api/superapi.php?ruta=configuracion';
    try {
        prueba('CFG-01', 'Guardar en Configuración no cambia server/data/config.php y lo guardado va a storage/configuracion/config.json', function () use ($admin, $raiz, $guardada, $rutaConfig, $restaurarConfiguracion) {
            $restaurarConfiguracion(null);
            $huella = sha1_file($raiz . '/server/data/config.php');
            $codigo = $admin->post($rutaConfig, ['configuracion' => json_encode(['nombre_grupo' => 'Grupo E-55'])])['codigo'];
            $nombre = $admin->get($rutaConfig)['json']['nombre_grupo'] ?? null;
            return $codigo === 200 && $nombre === 'Grupo E-55' && ($guardada()['nombre_grupo'] ?? null) === 'Grupo E-55'
                && sha1_file($raiz . '/server/data/config.php') === $huella
                ?: json_encode([$codigo, $nombre, $guardada(), sha1_file($raiz . '/server/data/config.php') === $huella], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-02', 'Sin nada guardado: la configuración trae los valores de fábrica y se puede entrar', function () use ($admin, $base, $fabrica, $rutaConfig, $restaurarConfiguracion) {
            $restaurarConfiguracion(null);
            $json = $admin->get($rutaConfig)['json'];
            $cliente = new ClienteHttp($base);
            $login = $cliente->iniciarSesion('scouter' . DOMINIO_PRUEBAS);
            $pwa = $cliente->get('/api/pwa.php?accion=manifiesto')['codigo'];
            return ($json['nombre_grupo'] ?? null) === $fabrica['nombre_grupo'] && ($json['color'] ?? null) === $fabrica['color']
                && $login === 200 && $pwa === 200
                ?: json_encode([$json['nombre_grupo'] ?? null, $login, $pwa], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-03', 'A lo guardado le falta una clave: se toma de los valores de fábrica', function () use ($admin, $fabrica, $rutaConfig, $restaurarConfiguracion) {
            $restaurarConfiguracion(json_encode(['nombre_grupo' => 'Solo el nombre']));
            $json = $admin->get($rutaConfig)['json'];
            return ($json['nombre_grupo'] ?? null) === 'Solo el nombre' && ($json['color'] ?? null) === $fabrica['color']
                && ($json['plazo_conservacion_anos'] ?? null) === $fabrica['plazo_conservacion_anos']
                ?: json_encode([$json['nombre_grupo'] ?? null, $json['color'] ?? null, $json['plazo_conservacion_anos'] ?? null], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-04', 'Guardar un apartado solo escribe lo que cambia: lo demás sigue saliendo de fábrica y lo que guardó otro se conserva', function () use ($admin, $guardada, $rutaConfig, $restaurarConfiguracion) {
            $restaurarConfiguracion(json_encode(['color' => '#112233']));
            $codigo = $admin->post($rutaConfig, ['configuracion' => json_encode(['plazo_conservacion_anos' => 7])])['codigo'];
            // Otra persona guarda otro apartado mientras tanto (misma función que usa la API).
            guardarConfiguracion(['nombre_grupo' => 'Guardado por otro']);
            $despues = $guardada();
            ksort($despues);
            return $codigo === 200
                && $despues === ['color' => '#112233', 'nombre_grupo' => 'Guardado por otro', 'plazo_conservacion_anos' => 7]
                ?: json_encode([$codigo, $despues], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-05', 'Si lo guardado está dañado: se usan los valores de fábrica y guardar no lo sobrescribe', function () use ($admin, $fabrica, $rutaConfiguracion, $rutaConfig, $restaurarConfiguracion) {
            $restaurarConfiguracion('{"nombre_grupo": "a medias');
            $nombre = $admin->get($rutaConfig)['json']['nombre_grupo'] ?? null;
            $guardar = $admin->post($rutaConfig, ['configuracion' => json_encode(['nombre_grupo' => 'Encima'])])['json'] ?? [];
            $contenido = file_get_contents($rutaConfiguracion);
            return $nombre === $fabrica['nombre_grupo'] && isset($guardar['error']) && $contenido === '{"nombre_grupo": "a medias'
                ?: json_encode([$nombre, $guardar, $contenido], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-06', 'Migración: copia el config.php antiguo a storage/; repetida no cambia nada; con --sobrescribir sí', function () use ($raiz) {
            $temporal = sys_get_temp_dir() . '/ingeriar-migrar-' . bin2hex(random_bytes(4));
            mkdir($temporal . '/storage', 0700, true);
            file_put_contents($temporal . '/antiguo.php', json_encode(['nombre_grupo' => 'Grupo antiguo', 'cif' => 'G00000000']));
            $lanzar = function (array $argumentos) use ($raiz): int {
                exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($raiz . '/server/herramientas/migrar-configuracion.php')
                    . ' ' . implode(' ', array_map('escapeshellarg', $argumentos)) . ' 2>&1', $salida, $codigo);
                return $codigo;
            };
            $leer = fn() => json_decode((string) @file_get_contents($temporal . '/storage/configuracion/config.json'), true);
            try {
                $primera = [$lanzar(["--desde={$temporal}/antiguo.php", "--storage={$temporal}/storage"]), $leer()];
                file_put_contents($temporal . '/antiguo.php', json_encode(['nombre_grupo' => 'Cambiado']));
                $repetida = [$lanzar(["--desde={$temporal}/antiguo.php", "--storage={$temporal}/storage"]), $leer()];
                $sobrescribir = [$lanzar(["--desde={$temporal}/antiguo.php", "--storage={$temporal}/storage", '--sobrescribir']), $leer()];
                $noExiste = $lanzar(["--desde={$temporal}/no-existe.php", "--storage={$temporal}/storage"]);
            } finally {
                exec('rm -rf ' . escapeshellarg($temporal));
            }
            $antiguo = ['nombre_grupo' => 'Grupo antiguo', 'cif' => 'G00000000'];
            return $primera === [0, $antiguo] && $repetida === [0, $antiguo]
                && $sobrescribir === [0, ['nombre_grupo' => 'Cambiado']] && $noExiste === 1
                ?: json_encode([$primera, $repetida, $sobrescribir, $noExiste], JSON_UNESCAPED_UNICODE);
        });
        prueba('CFG-07', 'El instalador y la comprobación del servidor ya no piden escribir en server/data/config.php', fn() =>
            !in_array('server/data/config.php', Dependencias::ESCRITURA, true) && in_array('storage/configuracion', Dependencias::ESCRITURA, true));
    } finally {
        $restaurarConfiguracion($configuracionAntes);
    }

    echo "\nCopia de seguridad (salida.php)\n";
    prueba('SAL-01', 'Sin sesión → 401', fn() => esperar($anonimo->get('/servicios/salida.php'), 401));
    prueba('SAL-02', 'Scouter → 403', fn() => esperar($scouter->get('/servicios/salida.php'), 403));
    prueba('SAL-03', 'Administrador descarga la copia sin contraseñas', function () use ($admin) {
        $respuesta = $admin->get('/servicios/salida.php');
        return esperar($respuesta, 200) === true && isset($respuesta['json']['usuarios'])
            && !array_key_exists('contraseña', $respuesta['json']['usuarios'][0] ?? [])
            ?: 'copia incorrecta o con contraseñas';
    });

    echo "\nInstalador\n";
    $modeloMinimo = ['modelo' => ['tablas' => [['nombre' => 'x', 'clave_primaria' => ['a'], 'columnas' => [['nombre' => 'a', 'tipo' => 'INT']]]]]];
    prueba('INS-01', 'Instalación en uso, sin sesión → 403', fn() => esperar($anonimo->json('/api/instalar.php?accion=instalar', $modeloMinimo), 403));
    prueba('INS-02', 'Instalación en uso, como tutor → 403', fn() => esperar($tutor->json('/api/instalar.php?accion=instalar', $modeloMinimo), 403));

    echo "\nGalería\n";
    $subir = fn(ClienteHttp $cliente, int $evento, string $archivo, string $nombre) => $cliente->post(
        '/api/galeria.php?accion=subir',
        ['evento' => (string) $evento, 'fotos[0]' => new CURLFile($archivo, 'image/png', $nombre)]
    );
    prueba('GAL-01', 'Tutor no puede subir fotos → 403', fn() => esperar($subir($tutor, $eventoTropa, $imagen, 'a.png'), 403));
    prueba('GAL-02', 'Archivo que no es imagen → 415', fn() => esperar($subir($scouter, $eventoTropa, $falsa, 'falsa.jpg'), 415));
    prueba('GAL-03', 'Scouter sube fotos válidas', function () use ($subir, $scouter, $eventoTropa, $eventoColonia, $imagen) {
        $primera = esperar($subir($scouter, $eventoTropa, $imagen, 'tropa.png'), 200);
        $segunda = esperar($subir($scouter, $eventoColonia, $imagen, 'colonia.png'), 200);
        return $primera === true && $segunda === true ?: (is_string($primera) ? $primera : $segunda);
    });
    $fotoDe = function (int $evento) use ($db): int {
        $stmt = $db->prepare('SELECT id FROM galeria_fotos WHERE id_evento = ? LIMIT 1');
        $stmt->execute([$evento]);
        return (int) $stmt->fetchColumn();
    };
    // E-41: quien tiene «galeria.ver» ve toda la galería, también el tutor.
    prueba('GAL-04', 'El tutor ve las fotos de todos los eventos', function () use ($tutor, $eventoTropa, $eventoColonia) {
        $eventos = [];
        foreach ($tutor->get('/api/galeria.php?accion=listar')['json']['rondas'] ?? [] as $ronda) {
            foreach ($ronda['tipos'] as $tipo) {
                foreach ($tipo['grupos'] as $grupo) {
                    $eventos[] = $grupo['evento']['id'] ?? 0;
                }
            }
        }
        return in_array($eventoTropa, $eventos, true) && in_array($eventoColonia, $eventos, true)
            ?: 'eventos visibles: ' . implode(', ', $eventos);
    });
    prueba('GAL-05', 'El tutor abre una foto de su sección', function () use ($tutor, $fotoDe, $eventoTropa) {
        $respuesta = $tutor->get('/api/galeria.php?accion=ver&id=' . $fotoDe($eventoTropa));
        return esperar($respuesta, 200) === true && ($respuesta['cabeceras']['content-type'] ?? '') === 'image/png'
            ?: 'no se sirvió la imagen';
    });
    prueba('GAL-06', 'El tutor abre también una foto de otra sección', fn() => esperar(
        $tutor->get('/api/galeria.php?accion=ver&id=' . $fotoDe($eventoColonia)), 200));
    prueba('GAL-07', 'Ver una foto sin sesión → 401', fn() => esperar(
        $anonimo->get('/api/galeria.php?accion=ver&id=' . $fotoDe($eventoTropa)), 401));
    prueba('GAL-08', 'Tutor no puede borrar fotos → 403', fn() => esperar(
        $tutor->post('/api/galeria.php?accion=borrar', ['id' => (string) $fotoDe($eventoTropa)]), 403));
    prueba('GAL-09', 'Scouter borra una foto y su archivo', function () use ($scouter, $db, $fotoDe, $eventoColonia) {
        $id = $fotoDe($eventoColonia);
        $archivo = (string) $db->query('SELECT archivo FROM galeria_fotos WHERE id = ' . $id)->fetchColumn();
        $resultado = esperar($scouter->post('/api/galeria.php?accion=borrar', ['id' => (string) $id]), 200);
        $existe = is_file(__DIR__ . '/../../storage/galeria/' . $archivo);
        return $resultado === true && !$existe ?: ($resultado === true ? 'el archivo sigue en disco' : $resultado);
    });

    prueba('GAL-10', 'Una foto se guarda en la carpeta de la ronda y del evento', function () use ($db, $fotoDe, $eventoTropa) {
        $archivo = (string) $db->query('SELECT archivo FROM galeria_fotos WHERE id = ' . $fotoDe($eventoTropa))->fetchColumn();
        return str_starts_with($archivo, '26-27/' . $eventoTropa . '-prueba-automatica-tropa/')
            && is_file(__DIR__ . '/../../storage/galeria/' . $archivo) ?: $archivo;
    });
    prueba('GAL-11', 'Al cambiar la fecha de un evento a otra ronda, sus fotos se mueven', function () use ($db, $admin, $scouter, $subir, $fotoDe, $imagen) {
        $evento = crearEvento($db, 'Prueba automática que cambia de ronda', 'tropa', '2026-10-17');
        esperar($subir($scouter, $evento, $imagen, 'mover.png'), 200);
        $antes = (string) $db->query('SELECT archivo FROM galeria_fotos WHERE id = ' . $fotoDe($evento))->fetchColumn();
        $respuesta = $admin->post('/api/superapi.php?ruta=editar', [
            'tabla' => 'eventos', 'id' => (string) $evento,
            'datos' => json_encode([
                'nombre' => 'Prueba automática que cambia de ronda', 'tipo' => 'sabado',
                'fecha_inicio' => '2025-10-18 10:00:00', 'fecha_fin' => '2025-10-18 13:00:00',
                'convocatorias' => ['tropa'],
            ]),
        ]);
        $despues = (string) $db->query('SELECT archivo FROM galeria_fotos WHERE id = ' . $fotoDe($evento))->fetchColumn();
        $base = __DIR__ . '/../../storage/galeria/';
        return esperar($respuesta, 200) === true && str_starts_with($despues, '25-26/' . $evento . '-')
            && is_file($base . $despues) && !is_file($base . $antes) && !is_dir(dirname($base . $antes))
            ?: json_encode([$antes, $despues, $respuesta['texto']]);
    });

    // ---------- E-41: rondas, tipos sin evento, Drive, mover y carpetas ----------
    $rondaPruebas = (string) RONDA_GALERIA_PRUEBAS;
    $codigoPruebas = codigoDeRonda(RONDA_GALERIA_PRUEBAS);
    $baseGaleria = __DIR__ . '/../../storage/galeria/';
    // Sube fotos a un destino: $campos lleva ronda, destino, tipo, evento o carpeta.
    $subirA = function (ClienteHttp $cliente, array $campos, array $nombres, array $subcarpetas = []) use ($imagen): array {
        foreach (array_values($nombres) as $indice => $nombre) {
            $campos["fotos[{$indice}]"] = new CURLFile($imagen, 'image/png', $nombre);
            if (isset($subcarpetas[$indice])) {
                $campos["subcarpeta[{$indice}]"] = $subcarpetas[$indice];
            }
        }
        return $cliente->post('/api/galeria.php?accion=subir', $campos);
    };
    $fotoPorNombre = function (string $nombre) use ($db): array {
        $stmt = $db->prepare('SELECT * FROM galeria_fotos WHERE nombre_original = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$nombre]);
        return $stmt->fetch() ?: [];
    };
    $carpetaPorNombre = function (string $nombre) use ($db): array {
        $stmt = $db->prepare('SELECT * FROM galeria_carpetas WHERE ronda = ? AND nombre = ?');
        $stmt->execute([RONDA_GALERIA_PRUEBAS, $nombre]);
        return $stmt->fetch() ?: [];
    };
    $galeriaApi = fn(ClienteHttp $cliente, string $accion, array $campos) =>
        $cliente->post('/api/galeria.php?accion=' . $accion, $campos);

    prueba('GAL-12', 'Fotos de una ronda y un tipo sin evento concreto', function () use ($subirA, $scouter, $rondaPruebas, $codigoPruebas, $fotoPorNombre, $baseGaleria) {
        $respuesta = $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'tipo', 'tipo' => 'sabado', 'evento' => '0'],
            ['sabado-1.png', 'sabado-2.png']);
        $foto = $fotoPorNombre('sabado-2.png');
        return esperar($respuesta, 200) === true && ($respuesta['json']['subidas'] ?? 0) === 2
            && (int) $foto['ronda'] === RONDA_GALERIA_PRUEBAS && $foto['tipo_evento'] === 'sabado'
            && $foto['id_evento'] === null && $foto['id_carpeta'] === null
            && str_starts_with($foto['archivo'], $codigoPruebas . '/sin-evento-sabado/') && is_file($baseGaleria . $foto['archivo'])
            ?: json_encode([$respuesta['texto'], $foto]);
    });
    prueba('GAL-13', 'Drive: la ruta de cada foto crea sus subcarpetas', function () use ($subirA, $scouter, $rondaPruebas, $codigoPruebas, $fotoPorNombre, $carpetaPorNombre, $baseGaleria) {
        $respuesta = $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'drive', 'carpeta' => '0'],
            ['dia1-a.png', 'dia1-b.png', 'raiz.png'],
            ['Prueba automática campamento/Día 1', 'Prueba automática campamento/Día 1', '']);
        $madre = $carpetaPorNombre('Prueba automática campamento');
        $hija = $carpetaPorNombre('Día 1');
        $a = $fotoPorNombre('dia1-a.png');
        $b = $fotoPorNombre('dia1-b.png');
        $raiz = $fotoPorNombre('raiz.png');
        return esperar($respuesta, 200) === true && $madre && $madre['id_padre'] === null
            && $hija && (int) $hija['id_padre'] === (int) $madre['id']
            && (int) $a['id_carpeta'] === (int) $hija['id'] && (int) $b['id_carpeta'] === (int) $hija['id']
            && $raiz['id_carpeta'] === null && $a['tipo_evento'] === null
            && str_starts_with($a['archivo'], $codigoPruebas . '/drive/') && is_file($baseGaleria . $a['archivo'])
            ?: json_encode([$respuesta['texto'], $madre, $hija, $a, $raiz]);
    });
    prueba('GAL-14', 'Ronda, tipo, destino o evento que no casan → 400', function () use ($subirA, $scouter, $rondaPruebas, $eventoTropa) {
        $codigos = [
            $subirA($scouter, ['ronda' => '1949', 'destino' => 'tipo', 'tipo' => 'sabado'], ['x.png'])['codigo'],
            $subirA($scouter, ['ronda' => '2200', 'destino' => 'tipo', 'tipo' => 'sabado'], ['x.png'])['codigo'],
            $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'tipo', 'tipo' => 'inventado'], ['x.png'])['codigo'],
            $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'otro'], ['x.png'])['codigo'],
            // El evento de tropa es de la ronda 2026, no de la de pruebas.
            $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'tipo', 'tipo' => 'sabado', 'evento' => (string) $eventoTropa], ['x.png'])['codigo'],
            // Y es un sábado, no un festival.
            $subirA($scouter, ['ronda' => '2026', 'destino' => 'tipo', 'tipo' => 'festival', 'evento' => (string) $eventoTropa], ['x.png'])['codigo'],
            $subirA($scouter, ['ronda' => $rondaPruebas, 'destino' => 'drive', 'carpeta' => '999999999'], ['x.png'])['codigo'],
        ];
        return $codigos === [400, 400, 400, 400, 400, 400, 400] ?: implode(', ', $codigos);
    });
    prueba('GAL-15', 'Mover fotos a otro destino mueve también el archivo', function () use ($galeriaApi, $scouter, $rondaPruebas, $codigoPruebas, $fotoPorNombre, $carpetaPorNombre, $baseGaleria) {
        $antes = $fotoPorNombre('sabado-1.png');
        $otra = $fotoPorNombre('sabado-2.png');
        $carpeta = $carpetaPorNombre('Prueba automática campamento');
        $respuesta = $galeriaApi($scouter, 'mover', [
            'ids[0]' => (string) $antes['id'], 'ids[1]' => (string) $otra['id'],
            'ronda' => $rondaPruebas, 'destino' => 'drive', 'carpeta' => (string) $carpeta['id'],
        ]);
        $despues = $fotoPorNombre('sabado-1.png');
        return esperar($respuesta, 200) === true && ($respuesta['json']['movidas'] ?? 0) === 2
            && (int) $despues['id_carpeta'] === (int) $carpeta['id'] && $despues['tipo_evento'] === null
            && str_starts_with($despues['archivo'], $codigoPruebas . '/drive/')
            && is_file($baseGaleria . $despues['archivo']) && !is_file($baseGaleria . $antes['archivo'])
            ?: json_encode([$respuesta['texto'], $antes, $despues]);
    });
    prueba('GAL-16', 'Carpetas del Drive: crear, repetida, dentro de sí, renombrar y borrar', function () use ($galeriaApi, $admin, $rondaPruebas, $carpetaPorNombre) {
        $crearA = $galeriaApi($admin, 'crear_carpeta', ['ronda' => $rondaPruebas, 'padre' => '0', 'nombre' => 'Prueba automática A']);
        $idA = (string) ($crearA['json']['id'] ?? 0);
        $repetida = $galeriaApi($admin, 'crear_carpeta', ['ronda' => $rondaPruebas, 'padre' => '0', 'nombre' => 'Prueba automática A']);
        $crearB = $galeriaApi($admin, 'crear_carpeta', ['ronda' => $rondaPruebas, 'padre' => $idA, 'nombre' => 'Prueba automática B']);
        $idB = (string) ($crearB['json']['id'] ?? 0);
        $dentro = $galeriaApi($admin, 'mover_carpeta', ['id' => $idA, 'padre' => $idB]);
        $sinNombre = $galeriaApi($admin, 'renombrar_carpeta', ['id' => $idA, 'nombre' => '  ']);
        $renombrar = $galeriaApi($admin, 'renombrar_carpeta', ['id' => $idA, 'nombre' => 'Prueba automática A2']);
        $llena = $galeriaApi($admin, 'borrar_carpeta', ['id' => $idA]);
        $sacar = $galeriaApi($admin, 'mover_carpeta', ['id' => $idB, 'padre' => '0']);
        $borrarA = $galeriaApi($admin, 'borrar_carpeta', ['id' => $idA]);
        $borrarB = $galeriaApi($admin, 'borrar_carpeta', ['id' => $idB]);
        $codigos = array_map(fn($respuesta) => $respuesta['codigo'],
            [$crearA, $repetida, $crearB, $dentro, $sinNombre, $renombrar, $llena, $sacar, $borrarA, $borrarB]);
        return $codigos === [200, 409, 200, 400, 400, 200, 409, 200, 200, 200]
            && !$carpetaPorNombre('Prueba automática A2') && !$carpetaPorNombre('Prueba automática B')
            ?: implode(', ', $codigos);
    });
    prueba('GAL-17', 'Carpeta con fotos no se borra; tutor no gestiona la galería → 403', function () use ($galeriaApi, $admin, $tutor, $rondaPruebas, $fotoPorNombre, $carpetaPorNombre) {
        $carpeta = $carpetaPorNombre('Día 1');
        $codigos = [
            $galeriaApi($admin, 'borrar_carpeta', ['id' => (string) $carpeta['id']])['codigo'],
            $galeriaApi($tutor, 'crear_carpeta', ['ronda' => $rondaPruebas, 'nombre' => 'Prueba automática tutor'])['codigo'],
            $galeriaApi($tutor, 'renombrar_carpeta', ['id' => (string) $carpeta['id'], 'nombre' => 'Otra'])['codigo'],
            $galeriaApi($tutor, 'borrar_carpeta', ['id' => (string) $carpeta['id']])['codigo'],
            $galeriaApi($tutor, 'mover', ['ids[0]' => (string) $fotoPorNombre('raiz.png')['id'],
                'ronda' => $rondaPruebas, 'destino' => 'tipo', 'tipo' => 'sabado'])['codigo'],
        ];
        return $codigos === [409, 403, 403, 403, 403] ?: implode(', ', $codigos);
    });
    prueba('GAL-18', 'Cambiar el tipo de un evento cambia el de sus fotos', function () use ($db, $admin, $scouter, $subir, $fotoDe, $imagen) {
        $evento = crearEvento($db, 'Prueba automática que cambia de tipo', 'tropa', '2026-11-07');
        esperar($subir($scouter, $evento, $imagen, 'tipo.png'), 200);
        $respuesta = $admin->post('/api/superapi.php?ruta=editar', [
            'tabla' => 'eventos', 'id' => (string) $evento,
            'datos' => json_encode([
                'nombre' => 'Prueba automática que cambia de tipo', 'tipo' => 'excursion',
                'fecha_inicio' => '2026-11-07 09:00:00', 'fecha_fin' => '2026-11-07 18:00:00',
                'convocatorias' => ['tropa'],
            ]),
        ]);
        $tipo = $db->query('SELECT tipo_evento FROM galeria_fotos WHERE id = ' . $fotoDe($evento))->fetchColumn();
        return esperar($respuesta, 200) === true && $tipo === 'excursion' ?: json_encode([$tipo, $respuesta['texto']]);
    });
    prueba('GAL-19', 'Al borrar un evento sus fotos se quedan, sin evento concreto', function () use ($db, $admin, $scouter, $subir, $fotoDe, $imagen, $baseGaleria) {
        $evento = crearEvento($db, 'Prueba automática que se borra', 'tropa', '2026-11-14');
        esperar($subir($scouter, $evento, $imagen, 'se-queda.png'), 200);
        $id = $fotoDe($evento);
        $respuesta = $admin->post('/api/superapi.php?ruta=borrar', ['tabla' => 'eventos', 'id' => (string) $evento]);
        $foto = $db->query('SELECT * FROM galeria_fotos WHERE id = ' . $id)->fetch() ?: [];
        return esperar($respuesta, 200) === true && $foto && $foto['id_evento'] === null
            && (int) $foto['ronda'] === 2026 && $foto['tipo_evento'] === 'sabado' && is_file($baseGaleria . $foto['archivo'])
            ?: json_encode([$respuesta['texto'], $foto]);
    });
    prueba('GAL-20', 'El listado agrupa por ronda, tipo y evento, y trae el Drive', function () use ($tutor, $codigoPruebas) {
        $rondas = $tutor->get('/api/galeria.php?accion=listar')['json']['rondas'] ?? [];
        $ronda = array_values(array_filter($rondas, fn($datos) => $datos['ano'] === RONDA_GALERIA_PRUEBAS))[0] ?? null;
        $campamento = $ronda['drive']['carpetas'][0] ?? null;
        return $ronda && $ronda['codigo'] === $codigoPruebas && count($ronda['drive']['fotos'] ?? []) === 1
            && ($campamento['nombre'] ?? '') === 'Prueba automática campamento' && count($campamento['fotos']) === 2
            && count($campamento['carpetas'][0]['fotos'] ?? []) === 2
            ?: json_encode($ronda);
    });

    // ---------- E-41 (parte 2): álbum de fotos con contraseña ----------
    echo "\nÁlbum de fotos con contraseña (E-41, parte 2)\n";
    // El estado del álbum de esta base se guarda y se deja como estaba al terminar.
    $albumAntes = $db->query('SELECT * FROM galeria_album')->fetchAll();
    $inicioAlbum = (string) $db->query('SELECT NOW()')->fetchColumn();
    $quitarIntentos = fn() => $db->exec("DELETE FROM galeria_album_intentos WHERE ip IN ('127.0.0.1', '::1')");
    try {
        $db->exec('DELETE FROM galeria_album');
        $quitarIntentos();
        $visita = new ClienteHttp($base);
        $guardarAlbum = fn(ClienteHttp $cliente, bool $activo, string $contrasena = '') =>
            $cliente->json('/api/album.php?accion=guardar', ['activo' => $activo, 'contrasena' => $contrasena]);
        $entrar = fn(ClienteHttp $cliente, string $contrasena, bool $acepto = true) =>
            $cliente->json('/api/album.php?accion=entrar', ['contrasena' => $contrasena, 'acepto' => $acepto]);
        $claveAlbum = 'Album-prueba-2026';
        $fotoAlbum = (string) $fotoPorNombre('raiz.png')['id'];

        prueba('ALB-01', 'Sin álbum configurado está cerrado y no se puede entrar → 403', function () use ($anonimo, $entrar, $claveAlbum) {
            $estado = $anonimo->get('/api/album.php?accion=estado')['json'] ?? [];
            $codigo = $entrar($anonimo, $claveAlbum)['codigo'];
            return ($estado['abierto'] ?? null) === false && $codigo === 403 ?: json_encode([$estado, $codigo]);
        });
        prueba('ALB-02', 'Abrirlo sin contraseña o con una contraseña corta → 400', fn() =>
            [$guardarAlbum($admin, true)['codigo'], $guardarAlbum($admin, true, 'abc')['codigo']] === [400, 400] ?: 'no dio 400');
        prueba('ALB-03', 'Solo la administración gestiona el álbum → 403', function () use ($scouter, $tutor, $guardarAlbum, $claveAlbum) {
            $codigos = [
                $guardarAlbum($scouter, true, $claveAlbum)['codigo'],
                $guardarAlbum($tutor, true, $claveAlbum)['codigo'],
                $scouter->get('/api/album.php?accion=configuracion')['codigo'],
            ];
            return $codigos === [403, 403, 403] ?: implode(', ', $codigos);
        });
        prueba('ALB-04', 'El administrador lo abre con contraseña; el hash no sale nunca', function () use ($admin, $anonimo, $guardarAlbum, $claveAlbum, $db) {
            $guardar = $guardarAlbum($admin, true, $claveAlbum);
            $configuracion = $admin->get('/api/album.php?accion=configuracion');
            $hash = (string) $db->query('SELECT contrasena_hash FROM galeria_album WHERE id = 1')->fetchColumn();
            $estado = $anonimo->get('/api/album.php?accion=estado')['json'] ?? [];
            return esperar($guardar, 200) === true && ($configuracion['json']['activo'] ?? null) === true
                && ($configuracion['json']['tiene_contrasena'] ?? null) === true
                && !str_contains($configuracion['texto'], '$2y$') && password_verify($claveAlbum, $hash)
                && ($estado['abierto'] ?? null) === true
                ?: json_encode([$guardar['texto'], $configuracion['texto'], $estado]);
        });
        prueba('ALB-05', 'Entrar sin marcar el aviso → 400; con la contraseña mal → 401', function () use ($visita, $entrar, $claveAlbum) {
            $codigos = [$entrar($visita, $claveAlbum, false)['codigo'], $entrar($visita, 'otra-clave-1')['codigo']];
            return $codigos === [400, 401] ?: implode(', ', $codigos);
        });
        prueba('ALB-06', 'Sin entrar, la visita no lista la galería → 401', fn() =>
            esperar($visita->get('/api/galeria.php?accion=listar'), 401));
        prueba('ALB-07', 'La visita entra y ve la galería sin poder editarla', function () use ($visita, $entrar, $claveAlbum) {
            $entrada = $entrar($visita, $claveAlbum);
            $estado = $visita->get('/api/album.php?accion=estado')['json'] ?? [];
            $lista = $visita->get('/api/galeria.php?accion=listar');
            return esperar($entrada, 200) === true && ($estado['dentro'] ?? null) === true && ($estado['cuenta'] ?? null) === false
                && esperar($lista, 200) === true && ($lista['json']['puede_editar'] ?? null) === false
                && count($lista['json']['rondas'] ?? []) > 0
                ?: json_encode([$entrada['texto'], $estado, $lista['codigo']]);
        });
        prueba('ALB-08', 'La visita abre y descarga una foto', function () use ($visita, $fotoAlbum) {
            $ver = $visita->get('/api/galeria.php?accion=ver&id=' . $fotoAlbum);
            $descargar = $visita->get('/api/galeria.php?accion=ver&descargar=1&id=' . $fotoAlbum);
            return esperar($ver, 200) === true && ($ver['cabeceras']['content-type'] ?? '') === 'image/png'
                && str_starts_with($descargar['cabeceras']['content-disposition'] ?? '', 'attachment')
                ?: json_encode([$ver['codigo'], $descargar['cabeceras']['content-disposition'] ?? null]);
        });
        prueba('ALB-09', 'La visita no puede nada más → 401', function () use ($visita, $fotoAlbum) {
            $codigos = [
                $visita->get('/api/galeria.php?accion=opciones')['codigo'],
                $visita->post('/api/galeria.php?accion=borrar', ['id' => $fotoAlbum])['codigo'],
                $visita->post('/api/galeria.php?accion=crear_carpeta', ['ronda' => '2026', 'nombre' => 'Prueba automática visita'])['codigo'],
                $visita->get('/api/superapi.php?ruta=tabla&tabla=educandos')['codigo'],
                $visita->get('/api/superapi.php?ruta=configuracion')['codigo'],
                $visita->get('/servicios/salida.php')['codigo'],
                $visita->get('/api/album.php?accion=configuracion')['codigo'],
            ];
            return $codigos === [401, 401, 401, 401, 401, 401, 401] ?: implode(', ', $codigos);
        });
        prueba('ALB-10', 'Con una cuenta iniciada se entra sin contraseña', function () use ($tutor, $entrar) {
            $respuesta = $entrar($tutor, '', false);
            return esperar($respuesta, 200) === true && ($respuesta['json']['cuenta'] ?? null) === true ?: $respuesta['texto'];
        });
        prueba('ALB-11', 'Al cambiar la contraseña la visita queda fuera; entra con la nueva', function () use ($admin, $visita, $guardarAlbum, $entrar, $claveAlbum) {
            $cambio = $guardarAlbum($admin, true, $claveAlbum . '-b');
            $fuera = $visita->get('/api/galeria.php?accion=listar');
            $vieja = $entrar($visita, $claveAlbum)['codigo'];
            $nueva = $entrar($visita, $claveAlbum . '-b')['codigo'];
            return esperar($cambio, 200) === true && $fuera['codigo'] === 401 && ($fuera['json']['album_cerrado'] ?? null) === true
                && $vieja === 401 && $nueva === 200
                ?: json_encode([$cambio['codigo'], $fuera['texto'], $vieja, $nueva]);
        });
        prueba('ALB-12', 'Al cerrar el álbum la visita queda fuera y no se puede entrar → 403', function () use ($admin, $visita, $anonimo, $guardarAlbum, $entrar, $claveAlbum) {
            $cerrar = $guardarAlbum($admin, false);
            $fuera = $visita->get('/api/galeria.php?accion=listar')['codigo'];
            $entrada = $entrar($anonimo, $claveAlbum . '-b')['codigo'];
            $estado = $anonimo->get('/api/album.php?accion=estado')['json'] ?? [];
            // Se vuelve a abrir con la misma contraseña, sin escribirla otra vez.
            $abrir = $guardarAlbum($admin, true)['codigo'];
            return esperar($cerrar, 200) === true && $fuera === 401 && $entrada === 403
                && ($estado['abierto'] ?? null) === false && $abrir === 200
                ?: json_encode([$cerrar['codigo'], $fuera, $entrada, $estado, $abrir]);
        });
        prueba('ALB-13', 'Cinco contraseñas mal en 15 minutos bloquean la entrada → 429', function () use ($base, $entrar, $claveAlbum, $quitarIntentos) {
            $quitarIntentos();
            $cliente = new ClienteHttp($base);
            $codigos = [];
            for ($intento = 0; $intento < INTENTOS_ALBUM; $intento++) {
                $codigos[] = $entrar($cliente, 'mal-' . $intento)['codigo'];
            }
            $bloqueada = $entrar($cliente, $claveAlbum . '-b');
            $quitarIntentos();
            $despues = $entrar($cliente, $claveAlbum . '-b')['codigo'];
            return $codigos === array_fill(0, INTENTOS_ALBUM, 401) && $bloqueada['codigo'] === 429
                && str_contains($bloqueada['json']['error'] ?? '', (string) MINUTOS_BLOQUEO_ALBUM) && $despues === 200
                ?: json_encode([$codigos, $bloqueada['texto'], $despues]);
        });
        prueba('ALB-14', 'Las entradas quedan en el registro de accesos, sin usuario', function () use ($db, $inicioAlbum) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM registro_accesos
                                  WHERE recurso = 'album' AND accion = 'entrar' AND id_usuario IS NULL AND ip IS NOT NULL AND fecha >= ?");
            $stmt->execute([$inicioAlbum]);
            $entradas = (int) $stmt->fetchColumn();
            return $entradas >= 3 ?: 'entradas anotadas: ' . $entradas;
        });
        prueba('ALB-15', 'El hash no sale en la copia ni en la API genérica', function () use ($admin, $db) {
            $hash = (string) $db->query('SELECT contrasena_hash FROM galeria_album WHERE id = 1')->fetchColumn();
            $copia = $admin->get('/servicios/salida.php');
            $tabla = $admin->get('/api/superapi.php?ruta=tabla&tabla=galeria_album')['codigo'];
            $filas = $copia['json']['galeria_album'] ?? null;
            return esperar($copia, 200) === true && is_array($filas) && count($filas) === 1
                && !array_key_exists('contrasena_hash', $filas[0]) && $hash !== '' && !str_contains($copia['texto'], $hash) && $tabla === 403
                ?: json_encode([$filas, $tabla]);
        });
    } finally {
        // El álbum vuelve a como estaba y se quitan los intentos y las entradas de las pruebas.
        $db->exec('DELETE FROM galeria_album');
        foreach ($albumAntes as $fila) {
            $db->prepare('INSERT INTO galeria_album (id, activo, contrasena_hash, version, cambiada_en, cambiada_por)
                          VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$fila['id'], $fila['activo'], $fila['contrasena_hash'], $fila['version'], $fila['cambiada_en'],
                    $fila['cambiada_por']]);
        }
        $quitarIntentos();
        $db->prepare("DELETE FROM registro_accesos WHERE recurso = 'album' AND id_usuario IS NULL AND fecha >= ?")
            ->execute([$inicioAlbum]);
    }

    echo "\nBajas, conservación y registro de accesos\n";
    prueba('BAJ-01', 'El tutor no ve a su educando dado de baja', function () use ($tutor, $educandoId) {
        $ids = array_map('intval', array_column(
            (array) ($tutor->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? []), 'id'));
        return $ids === [$educandoId] ?: 'recibió: ' . implode(', ', $ids);
    });
    $asistencia = fn(int $educando) => $tutor->json('/api/superapi.php?ruta=asistencia_tutor', [
        'evento' => $eventoFuturo, 'educando' => $educando, 'estado' => 'si',
    ]);
    prueba('BAJ-02', 'El tutor confirma la asistencia de un educando activo', fn() => esperar($asistencia($educandoId), 200));
    prueba('BAJ-03', 'El tutor no confirma la asistencia de un educando de baja → 400', fn() => esperar($asistencia($educandoBajaId), 400));
    prueba('BAJ-04', 'El administrador sigue viendo al educando de baja', function () use ($admin, $educandoBajaId) {
        $ids = array_map('intval', array_column(
            (array) ($admin->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? []), 'id'));
        return in_array($educandoBajaId, $ids, true) ?: 'no aparece';
    });
    $registros = function (string $recurso, string $email) use ($db): int {
        $stmt = $db->prepare('SELECT COUNT(*) FROM registro_accesos WHERE recurso = ? AND usuario_email = ?');
        $stmt->execute([$recurso, $email . DOMINIO_PRUEBAS]);
        return (int) $stmt->fetchColumn();
    };
    prueba('BAJ-05', 'La descarga de la copia completa queda registrada', fn() => $registros('copia_completa', 'admin') >= 1
        ?: 'no hay registro');
    prueba('BAJ-06', 'Ver una entrega queda registrado', function () use ($admin, $registros, $eventoTropa, $educandoId) {
        $respuesta = $admin->get("/api/archivo.php?tipo=entrega&evento={$eventoTropa}&educando={$educandoId}");
        return esperar($respuesta, 200) === true && $registros('entrega', 'admin') >= 1
            ?: 'código ' . $respuesta['codigo'] . ', registros ' . $registros('entrega', 'admin');
    });
    prueba('BAJ-07', 'Archivos sin sesión → 401', fn() => esperar(
        $anonimo->get("/api/archivo.php?tipo=entrega&evento={$eventoTropa}&educando={$educandoId}"), 401));
    prueba('BAJ-08', 'Nadie puede borrar el registro de accesos, ni el administrador → 403', function () use ($admin, $db) {
        $id = (int) $db->query('SELECT MAX(id) FROM registro_accesos')->fetchColumn();
        return esperar($admin->post('/api/superapi.php?ruta=borrar', ['tabla' => 'registro_accesos', 'id' => (string) $id]), 403);
    });
    prueba('BAJ-09', 'Scouter no accede a los datos vencidos → 403', fn() => esperar($scouter->get('/api/superapi.php?ruta=conservacion'), 403));
    prueba('BAJ-10', 'Se lista el educando vencido y no el dado de baja ayer', function () use ($admin, $educandoVencidoId, $educandoBajaId, $tutorVencidoId) {
        $datos = $admin->get('/api/superapi.php?ruta=conservacion')['json'] ?? [];
        $ids = array_map('intval', array_column($datos['educandos'] ?? [], 'id'));
        $tutores = array_map('intval', array_column($datos['tutores_sin_educandos'] ?? [], 'id'));
        return in_array($educandoVencidoId, $ids, true) && !in_array($educandoBajaId, $ids, true)
            && in_array($tutorVencidoId, $tutores, true)
            ?: 'educandos: ' . implode(', ', $ids) . '; tutores: ' . implode(', ', $tutores);
    });
    prueba('BAJ-11', 'No se puede borrar un educando que no ha vencido → 400', function () use ($admin, $db, $educandoBajaId) {
        $respuesta = $admin->json('/api/superapi.php?ruta=conservacion', ['educandos' => [$educandoBajaId]]);
        $sigue = (bool) $db->query('SELECT 1 FROM educandos WHERE id = ' . $educandoBajaId)->fetchColumn();
        return esperar($respuesta, 400) === true && $sigue ?: 'se borró o respondió ' . $respuesta['codigo'];
    });
    prueba('BAJ-12', 'Eliminar vencidos borra educando, tutor elegido y archivos', function () use (
        $admin, $db, $educandoVencidoId, $tutorVencidoId, $entregaVencida, $entregaActiva
    ) {
        $respuesta = $admin->json('/api/superapi.php?ruta=conservacion', [
            'educandos' => [$educandoVencidoId], 'tutores' => [$tutorVencidoId],
        ]);
        $educando = (bool) $db->query('SELECT 1 FROM educandos WHERE id = ' . $educandoVencidoId)->fetchColumn();
        $tutor = (bool) $db->query('SELECT 1 FROM usuarios WHERE id = ' . $tutorVencidoId)->fetchColumn();
        $fallos = array_filter([
            esperar($respuesta, 200) === true ? null : 'código ' . $respuesta['codigo'],
            $educando ? 'el educando sigue' : null,
            $tutor ? 'el tutor sigue' : null,
            is_file($entregaVencida) ? 'el archivo vencido sigue' : null,
            is_dir(dirname($entregaVencida)) ? 'queda la carpeta vacía' : null,
            is_file($entregaActiva) ? null : 'se borró un archivo que no estaba vencido',
        ]);
        return $fallos ? implode('; ', $fallos) : true;
    });

    echo "\nRondas vencidas y fichas permanentes (E-16)\n";
    $baseDocumentosPruebas = __DIR__ . '/../../storage/documentos/';
    // Evento de la ronda 2000-2001 con una respuesta y su circular, y una ficha permanente.
    $eventoAntiguo = crearEvento($db, 'Prueba automática ronda antigua', 'tropa', '2001-03-10');
    $circularAntigua = RONDA_ANTIGUA_PRUEBAS . '/tropa/' . $educandoId . '-educando-prueba/circular.pdf';
    mkdir(dirname($baseDocumentosPruebas . $circularAntigua), 0770, true);
    file_put_contents($baseDocumentosPruebas . $circularAntigua, "%PDF-1.4\n% prueba\n");
    $db->prepare("INSERT INTO educandos_asistencias (id_educando, id_evento, estado, archivo_entrega) VALUES (?, ?, 'si', ?)")
        ->execute([$educandoId, $eventoAntiguo, $circularAntigua]);
    // E-21: y su autorización de ausencia, en la misma carpeta.
    $ausenciaAntigua = dirname($circularAntigua) . '/ausencia-evento-' . $eventoAntiguo . '.pdf';
    file_put_contents($baseDocumentosPruebas . $ausenciaAntigua, "%PDF-1.4\n% ausencia\n");
    $db->prepare('INSERT INTO ausencias_evento (id_evento, id_educando, archivo) VALUES (?, ?, ?)')
        ->execute([$eventoAntiguo, $educandoId, $ausenciaAntigua]);
    $fichaPermanente = $baseDocumentosPruebas . 'permanente/' . CARPETA_PRUEBAS . '/ficha.pdf';
    mkdir(dirname($fichaPermanente), 0770, true);
    file_put_contents($fichaPermanente, "%PDF-1.4\n% ficha\n");
    // E-33: una factura pendiente de la ronda 2000-2001 con su imagen (también se borra).
    $imagenFacturaAntigua = RONDA_ANTIGUA_PRUEBAS . '/factura-antigua.png';
    $baseFacturasPruebas = __DIR__ . '/../../storage/facturas/';
    mkdir(dirname($baseFacturasPruebas . $imagenFacturaAntigua), 0770, true);
    file_put_contents($baseFacturasPruebas . $imagenFacturaAntigua, 'imagen de prueba');
    $db->prepare("INSERT INTO facturas (responsable_id, numero_fact, CIF_prov, fecha_emision, fecha_compra, concepto,
                      precio, categoria, estado, imagen_factura)
                  SELECT ?, 1, 'B00000000', '2001-03-01', '2001-03-01', 'Prueba factura ronda antigua', 10, codigo,
                         'pendiente', ? FROM categorias_factura LIMIT 1")
        ->execute([$scouterId, $imagenFacturaAntigua]);
    $facturasOtrasRondas = (int) $db->query("SELECT COUNT(*) FROM facturas WHERE fecha_compra >= '2001-09-01'")->fetchColumn();

    prueba('RON-01', 'Un monitor no ve las rondas vencidas → 403', fn() => esperar($scouter->get('/api/superapi.php?ruta=conservacion_rondas'), 403));
    prueba('RON-02', 'La ronda 00-01 aparece vencida con su circular y su respuesta, y la actual no', function () use ($admin) {
        $respuesta = $admin->get('/api/superapi.php?ruta=conservacion_rondas');
        $rondas = array_column($respuesta['json']['rondas'] ?? [], null, 'ronda');
        $antigua = $rondas[RONDA_ANTIGUA_PRUEBAS] ?? null;
        return esperar($respuesta, 200) === true && $antigua && $antigua['archivos'] >= 1 && $antigua['asistencias'] >= 1
            && ($antigua['facturas'] ?? 0) >= 1 && !isset($rondas[rondaActual()]) ?: $respuesta['texto'];
    });
    prueba('RON-03', 'No se borra una ronda que no ha vencido → 400', fn() => esperar($admin->json('/api/superapi.php?ruta=conservacion_rondas', [
        'rondas' => [rondaActual()],
    ]), 400));
    prueba('RON-04', 'Borrar la ronda vencida elimina su carpeta, sus asistencias y autorizaciones de ausencia, pero no el evento ni las fichas permanentes', function () use (
        $admin, $db, $eventoAntiguo, $baseDocumentosPruebas, $fichaPermanente
    ) {
        $respuesta = $admin->json('/api/superapi.php?ruta=conservacion_rondas', ['rondas' => [RONDA_ANTIGUA_PRUEBAS, rondaActual()]]);
        $asistencias = (int) $db->query("SELECT COUNT(*) FROM educandos_asistencias WHERE id_evento = {$eventoAntiguo}")->fetchColumn();
        $ausencias = (int) $db->query("SELECT COUNT(*) FROM ausencias_evento WHERE id_evento = {$eventoAntiguo}")->fetchColumn();
        $evento = (bool) $db->query("SELECT 1 FROM eventos WHERE id = {$eventoAntiguo}")->fetchColumn();
        $fallos = array_filter([
            esperar($respuesta, 200) === true ? null : 'código ' . $respuesta['codigo'],
            ($respuesta['json']['rondas'] ?? null) === [RONDA_ANTIGUA_PRUEBAS] ? null : 'solo debía borrar la ronda vencida',
            is_dir($baseDocumentosPruebas . RONDA_ANTIGUA_PRUEBAS) ? 'la carpeta de la ronda sigue' : null,
            $asistencias === 0 ? null : 'quedan asistencias',
            $ausencias === 0 ? null : 'quedan autorizaciones de ausencia (E-21)',
            $evento ? null : 'se ha borrado el evento',
            is_file($fichaPermanente) ? null : 'se ha borrado la ficha permanente',
        ]);
        return $fallos ? implode('; ', $fallos) : true;
    });
    prueba('RON-05', 'Una circular se guarda en la carpeta de la ronda del evento', function () use ($tutor, $db, $educandoId, $imagen) {
        $evento = crearEvento($db, 'Prueba automática próxima ronda', 'tropa', '2027-10-09', [36500, 0]);
        $db->prepare('UPDATE eventos SET circular = 1 WHERE id = ?')->execute([$evento]);
        $respuesta = $tutor->post("/api/archivo.php?tipo=entrega&evento={$evento}&educando={$educandoId}", [
            'archivo' => new CURLFile($imagen, 'image/png', 'circular.png'),
        ]);
        $archivo = (string) $db->query("SELECT archivo_entrega FROM educandos_asistencias WHERE id_evento = {$evento}")->fetchColumn();
        return esperar($respuesta, 200) === true && str_starts_with($archivo, '27-28/')
            && is_file(__DIR__ . '/../../storage/documentos/' . $archivo) ?: ($archivo ?: $respuesta['texto']);
    });
    prueba('RON-06', 'Con la ronda vencida se borran sus facturas (aunque estén pendientes) y sus imágenes, y no las de otras rondas', function () use (
        $db, $baseFacturasPruebas, $imagenFacturaAntigua, $facturasOtrasRondas
    ) {
        $antigua = (int) $db->query("SELECT COUNT(*) FROM facturas WHERE concepto = 'Prueba factura ronda antigua'")->fetchColumn();
        $otras = (int) $db->query("SELECT COUNT(*) FROM facturas WHERE fecha_compra >= '2001-09-01'")->fetchColumn();
        $fallos = array_filter([
            $antigua === 0 ? null : 'la factura antigua sigue',
            is_file($baseFacturasPruebas . $imagenFacturaAntigua) ? 'su imagen sigue' : null,
            is_dir($baseFacturasPruebas . RONDA_ANTIGUA_PRUEBAS) ? 'la carpeta de facturas de la ronda sigue' : null,
            $otras === $facturasOtrasRondas ? null : "se han borrado facturas de otras rondas ({$facturasOtrasRondas} → {$otras})",
        ]);
        return $fallos ? implode('; ', $fallos) : true;
    });

    echo "\nBaja de educandos y fichas sin educando (E-38)\n";
    $educandoBorrarId = crearEducando($db, '99999990Z', null, $tutorId);
    $borrarEducando = fn(ClienteHttp $cliente, int $id) => $cliente->post('/api/superapi.php?ruta=borrar',
        ['tabla' => 'educandos', 'id' => (string) $id])['codigo'];
    $filaEducando = fn(int $id) => $db->query("SELECT nombre, apellidos, DNI, naz, fecha_baja FROM educandos WHERE id = {$id}")->fetch();
    prueba('EBJ-01', 'Un tutor no da de baja a su educando → 403, y sigue activo', function () use ($tutor, $borrarEducando, $filaEducando, $educandoBorrarId) {
        $codigo = $borrarEducando($tutor, $educandoBorrarId);
        return $codigo === 403 && $filaEducando($educandoBorrarId)['fecha_baja'] === null ?: (string) $codigo;
    });
    prueba('EBJ-02', 'La ruta borrar da de baja con la fecha de hoy y conserva datos y vínculos', function () use ($db, $scouter, $borrarEducando, $filaEducando, $educandoBorrarId) {
        $antes = $filaEducando($educandoBorrarId);
        $codigo = $borrarEducando($scouter, $educandoBorrarId);
        $despues = $filaEducando($educandoBorrarId);
        $vinculos = (int) $db->query("SELECT COUNT(*) FROM usuarios_educandos WHERE id_educando = {$educandoBorrarId}")->fetchColumn();
        return $codigo === 200 && $despues === array_merge($antes, ['fecha_baja' => date('Y-m-d')]) && $vinculos === 1
            ?: json_encode([$codigo, $despues, $vinculos]);
    });
    prueba('EBJ-03', 'El administrador tampoco borra: da de baja al activo (200) y un segundo intento se rechaza (400); si no existe, 404', function () use ($db, $admin, $borrarEducando, $filaEducando, $educandoBorrarId) {
        $db->exec("UPDATE educandos SET fecha_baja = NULL WHERE id = {$educandoBorrarId}");
        $codigos = [$borrarEducando($admin, $educandoBorrarId), $borrarEducando($admin, $educandoBorrarId), $borrarEducando($admin, 2000000000)];
        return $codigos === [200, 400, 404] && $filaEducando($educandoBorrarId) !== false ?: json_encode($codigos);
    });
    prueba('EBJ-05', 'Reactivar: tutor 403 y sin sesión 401; un monitor lo devuelve a los activos con sus datos y vínculos (200); otra vez, 400; si no existe, 404', function () use ($db, $scouter, $tutor, $anonimo, $filaEducando, $educandoBorrarId) {
        $reactivar = fn(ClienteHttp $cliente, int $id) => $cliente->post('/api/superapi.php?ruta=reactivar_educando', ['id' => (string) $id])['codigo'];
        $antes = $filaEducando($educandoBorrarId);
        $codigos = [$reactivar($tutor, $educandoBorrarId), $reactivar($anonimo, $educandoBorrarId)];
        $sigueDeBaja = $filaEducando($educandoBorrarId) === $antes && $antes['fecha_baja'] !== null;
        array_push($codigos, $reactivar($scouter, $educandoBorrarId), $reactivar($scouter, $educandoBorrarId), $reactivar($scouter, 2000000000));
        $vinculos = (int) $db->query("SELECT COUNT(*) FROM usuarios_educandos WHERE id_educando = {$educandoBorrarId}")->fetchColumn();
        return $codigos === [403, 401, 200, 400, 404] && $sigueDeBaja && $vinculos === 1
            && $filaEducando($educandoBorrarId) === array_merge($antes, ['fecha_baja' => null]) ?: json_encode([$codigos, $sigueDeBaja, $vinculos]);
    });
    prueba('EBJ-06', 'Editar un educando no cambia su baja, aunque se mande la fecha', function () use ($db, $scouter, $filaEducando, $educandoBorrarId) {
        $editar = fn(?string $fecha) => $scouter->post('/api/superapi.php?ruta=editar', ['tabla' => 'educandos', 'id' => (string) $educandoBorrarId,
            'datos' => json_encode(['nombre' => 'Educando', 'fecha_baja' => $fecha])])['codigo'];
        $activo = [$editar('2020-01-01'), $filaEducando($educandoBorrarId)['fecha_baja']];
        $db->exec("UPDATE educandos SET fecha_baja = CURDATE() WHERE id = {$educandoBorrarId}");
        $deBaja = [$editar(null), $filaEducando($educandoBorrarId)['fecha_baja']];
        return $activo === [200, null] && $deBaja === [200, date('Y-m-d')] ?: json_encode([$activo, $deBaja]);
    });
    prueba('EBJ-04', 'El permiso educandos.borrar ya no existe', function () use ($db, $admin) {
        $filas = (int) $db->query("SELECT (SELECT COUNT(*) FROM permisos WHERE codigo = 'educandos.borrar')
            + (SELECT COUNT(*) FROM roles_permisos WHERE codigo_permiso = 'educandos.borrar')")->fetchColumn();
        $permisos = $admin->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['permisos'] ?? [];
        return $filas === 0 && $permisos && !in_array('educandos.borrar', $permisos, true) ?: "{$filas} filas";
    });
    echo "\nBorrado definitivo de un educando (E-86)\n";
    $rutaEliminar = '/api/superapi.php?ruta=eliminar_educando';
    $soloId = crearUsuario($db, 'borrarsolo', 'tutor', '699000861');
    $conOtroId = crearUsuario($db, 'borrarconotro', 'tutor', '699000862');
    $monitorPadreId = crearUsuario($db, 'borrarmonitor', 'scouter', '699000863');
    $eliminarId = crearEducando($db, '99999991Z', null, $soloId);
    foreach ([[$conOtroId, $eliminarId], [$conOtroId, $educandoId], [$monitorPadreId, $eliminarId]] as $vinculo) {
        $db->prepare('INSERT INTO usuarios_educandos (id_usuario, id_educando) VALUES (?, ?)')->execute($vinculo);
    }
    $circularEliminar = crearEntrega($db, $eliminarId, $eventoColonia);
    $db->prepare("INSERT INTO educandos_permisos (id_educando, codigo_permiso, concedido) VALUES (?, 'imagen', 1)")->execute([$eliminarId]);
    $existe = fn(string $tabla, int $id) => (bool) $db->query("SELECT 1 FROM {$tabla} WHERE id = {$id}")->fetchColumn();
    prueba('ELE-01', 'Solo quien gestiona la conservación: monitor y tutor → 403, sin sesión → 401; un activo → 400 y uno que no existe → 404', function () use ($admin, $scouter, $tutor, $anonimo, $rutaEliminar, $eliminarId, $existe) {
        $datos = ['id' => $eliminarId, 'nombre' => 'Educando Prueba'];
        $codigos = [$scouter->json($rutaEliminar, $datos)['codigo'], $scouter->get("{$rutaEliminar}&id={$eliminarId}")['codigo'], $tutor->json($rutaEliminar, $datos)['codigo'],
            $anonimo->json($rutaEliminar, $datos)['codigo'], $admin->json($rutaEliminar, $datos)['codigo'], $admin->json($rutaEliminar, ['id' => 2000000000])['codigo']];
        return $codigos === [403, 403, 403, 401, 400, 404] && $existe('educandos', $eliminarId) ?: json_encode($codigos);
    });
    prueba('ELE-02', 'Antes de borrar dice qué se pierde y qué cuentas se quedan sin educandos (no las que tienen otro ni la de un monitor); no borra nada', function () use ($admin, $db, $rutaEliminar, $eliminarId, $soloId, $existe) {
        $db->exec("UPDATE educandos SET fecha_baja = CURDATE() WHERE id = {$eliminarId}");
        $datos = $admin->get("{$rutaEliminar}&id={$eliminarId}")['json'] ?? [];
        return $datos['contenido'] === ['fichas' => 0, 'asistencias' => 1, 'circulares' => 1, 'ausencias' => 0]
            && array_map('intval', array_column($datos['tutores_sin_educandos'], 'id')) === [$soloId] && $existe('educandos', $eliminarId) ?: json_encode($datos);
    });
    prueba('ELE-03', 'Con otro nombre → 400 y no se borra', fn() => esperar($admin->json($rutaEliminar, ['id' => $eliminarId, 'nombre' => 'Otra Persona']), 400) === true
        && $existe('educandos', $eliminarId) ?: 'se ha borrado');
    prueba('ELE-04', 'Se borra con su actividad, sus permisos y sus archivos, y la cuenta elegida; no las de quien tiene otro educando u otro cargo, aunque se pidan', function () use (
        $admin, $db, $rutaEliminar, $eliminarId, $soloId, $conOtroId, $monitorPadreId, $circularEliminar, $educandoId, $existe
    ) {
        $respuesta = $admin->json($rutaEliminar, ['id' => $eliminarId, 'nombre' => 'Educando Prueba', 'tutores' => [$soloId, $conOtroId, $monitorPadreId]]);
        $restos = (int) $db->query("SELECT (SELECT COUNT(*) FROM educandos_asistencias WHERE id_educando = {$eliminarId})
            + (SELECT COUNT(*) FROM educandos_permisos WHERE id_educando = {$eliminarId}) + (SELECT COUNT(*) FROM usuarios_educandos WHERE id_educando = {$eliminarId})")->fetchColumn();
        $registro = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'educando' AND accion = 'eliminar' ORDER BY id DESC LIMIT 1")->fetchColumn();
        return esperar($respuesta, 200) === true && $respuesta['json']['tutores'] === 1 && $restos === 0 && !is_file($circularEliminar)
            && !$existe('educandos', $eliminarId) && !$existe('usuarios', $soloId) && $existe('usuarios', $conOtroId) && $existe('usuarios', $monitorPadreId)
            && $existe('educandos', $educandoId) && str_contains($registro, 'con actividad') && !str_contains($registro, 'Prueba')
            ?: json_encode([$respuesta['texto'], $restos, $registro]);
    });
    // El evento y el educando de otras pruebas quedan como estaban.
    $db->exec("DELETE FROM usuarios WHERE id IN ({$conOtroId}, {$monitorPadreId})");
    // Tres carpetas de fichas: dos sin educando (una antigua y otra reciente) y una, con
    // archivos igual de antiguos, de un educando que sigue en la base.
    $basePermanente = $baseDocumentosPruebas . 'permanente/';
    $crearFichas = function (int $id, int $fecha) use ($basePermanente): string {
        $carpeta = $id . SUFIJO_FICHAS_PRUEBAS;
        mkdir($basePermanente . $carpeta, 0770, true);
        foreach (['a.pdf' => strtotime('1999-10-01'), 'b.pdf' => $fecha] as $archivo => $momento) {
            file_put_contents("{$basePermanente}{$carpeta}/{$archivo}", "%PDF-1.4\n");
            touch("{$basePermanente}{$carpeta}/{$archivo}", $momento);
        }
        return $carpeta;
    };
    $fichasVencidas = $crearFichas(2000000001, strtotime('2001-03-10'));
    $fichasRecientes = $crearFichas(2000000002, time());
    $fichasConEducando = $crearFichas($educandoBorrarId, strtotime('2001-03-10'));
    prueba('EBJ-05', 'Las fichas sin educando salen en la ronda de su archivo más reciente; las de un educando existente, en ninguna', function () use ($admin, $fichasVencidas) {
        $respuesta = $admin->get('/api/superapi.php?ruta=conservacion_rondas');
        $listadas = [];
        foreach ($respuesta['json']['rondas'] ?? [] as $ronda) {
            foreach ($ronda['sin_educando'] as $ficha) {
                if (str_ends_with($ficha['carpeta'], SUFIJO_FICHAS_PRUEBAS)) {
                    $listadas[] = [$ronda['ronda'], $ficha['carpeta'], $ficha['archivos']];
                }
            }
        }
        return $listadas === [[RONDA_ANTIGUA_PRUEBAS, $fichasVencidas, 2]] ?: $respuesta['texto'];
    });
    prueba('EBJ-06', 'Al borrar la ronda se borran sus fichas sin educando y no las demás; en el registro no queda el nombre', function () use (
        $admin, $db, $basePermanente, $fichasVencidas, $fichasRecientes, $fichasConEducando
    ) {
        $respuesta = $admin->json('/api/superapi.php?ruta=conservacion_rondas', ['rondas' => [RONDA_ANTIGUA_PRUEBAS]]);
        $detalle = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'rondas_vencidas' ORDER BY id DESC LIMIT 1")->fetchColumn();
        clearstatcache();
        return esperar($respuesta, 200) === true && $respuesta['json']['sin_educando'] === 1 && $respuesta['json']['archivos'] === 2
            && !is_dir($basePermanente . $fichasVencidas) && is_file("{$basePermanente}{$fichasRecientes}/b.pdf")
            && is_file("{$basePermanente}{$fichasConEducando}/b.pdf")
            && str_contains($detalle, '2000000001') && !str_contains($detalle, SUFIJO_FICHAS_PRUEBAS)
            ?: $respuesta['texto'] . ' ' . $detalle;
    });

    // Su DNI de prueba se vuelve a usar más adelante.
    $db->exec("DELETE FROM educandos WHERE id = {$educandoBorrarId}");

    echo "\nPlazos de respuesta y catálogos (E-18)\n";
    $responder = fn(int $evento) => $tutor->json('/api/superapi.php?ruta=asistencia_tutor', [
        'evento' => $evento, 'educando' => $educandoId, 'estado' => 'si',
    ]);
    $dentroDe = fn(string $desplazamiento) => (new DateTimeImmutable($desplazamiento))->format('Y-m-d');
    prueba('PLZ-01', 'Antes de que se abra el plazo el tutor no puede responder → 409', function () use ($db, $responder, $dentroDe) {
        $evento = crearEvento($db, 'Prueba automática plazo sin abrir', null, $dentroDe('+60 days'), [10, 0]);
        return esperar($responder($evento), 409);
    });
    prueba('PLZ-02', 'Con el plazo cerrado no se responde ni se sube la circular → 409', function () use ($db, $tutor, $responder, $dentroDe, $educandoId, $imagen) {
        $evento = crearEvento($db, 'Prueba automática plazo cerrado', null, $dentroDe('+1 day'), [30, 48]);
        $db->prepare('UPDATE eventos SET circular = 1 WHERE id = ?')->execute([$evento]);
        $subida = $tutor->post("/api/archivo.php?tipo=entrega&evento={$evento}&educando={$educandoId}", [
            'archivo' => new CURLFile($imagen, 'image/png', 'circular.png'),
        ]);
        return esperar($responder($evento), 409) === true && $subida['codigo'] === 409 ?: 'subida ' . $subida['codigo'];
    });
    prueba('PLZ-03', 'Dentro del plazo el tutor responde', function () use ($db, $responder, $dentroDe) {
        $evento = crearEvento($db, 'Prueba automática plazo abierto', null, $dentroDe('+5 days'), [10, 0]);
        return esperar($responder($evento), 200);
    });
    prueba('PLZ-04', 'Sin plazo propio, el evento usa el de su tipo', function () use ($db, $responder, $dentroDe) {
        $apertura = $db->query("SELECT apertura_dias FROM tipos_evento WHERE codigo = 'sabado'")->fetchColumn();
        if ($apertura === null || $apertura === false) {
            return true;
        }
        $evento = crearEvento($db, 'Prueba automática plazo del tipo', null, $dentroDe('+' . ((int) $apertura + 5) . ' days'));
        return esperar($responder($evento), 409);
    });
    $catalogosActuales = fn() => $admin->get('/api/superapi.php?ruta=catalogos')['json'] ?? [];
    prueba('CAT-01', 'El catálogo guarda color, horario y plazos de un tipo de evento', function () use ($admin, $catalogosActuales, $db) {
        $catalogos = $catalogosActuales();
        $catalogos['tipos_evento'][] = ['codigo' => 'prueba_tipo', 'nombre' => 'Prueba', 'color' => '#123ABC',
            'hora_inicio' => '09:15', 'hora_fin' => '12:45', 'apertura_dias' => '7', 'cierre_horas' => '3', 'activo' => true];
        $respuesta = $admin->json('/api/superapi.php?ruta=catalogos', $catalogos);
        $fila = $db->query("SELECT color, TIME_FORMAT(hora_inicio, '%H:%i') AS inicio, apertura_dias, cierre_horas
                            FROM tipos_evento WHERE codigo = 'prueba_tipo'")->fetch();
        return esperar($respuesta, 200) === true && $fila && $fila['color'] === '#123abc' && $fila['inicio'] === '09:15'
            && (int) $fila['apertura_dias'] === 7 && (int) $fila['cierre_horas'] === 3 ?: json_encode($fila ?: $respuesta['texto']);
    });
    prueba('CAT-02', 'Un color con formato incorrecto → 400', function () use ($admin, $catalogosActuales) {
        $catalogos = $catalogosActuales();
        $catalogos['secciones'][0]['color'] = 'red;}body{display:none';
        return esperar($admin->json('/api/superapi.php?ruta=catalogos', $catalogos), 400);
    });
    prueba('CAT-03', 'Un monitor no puede cambiar los catálogos → 403', fn() => esperar(
        $scouter->json('/api/superapi.php?ruta=catalogos', $catalogosActuales()), 403));

    echo "\nCargos y permisos (E-13)\n";
    $tesorero = new ClienteHttp($base);
    $tesorero->iniciarSesion('tesorero' . DOMINIO_PRUEBAS);
    $comiteTesorero = new ClienteHttp($base);
    $comiteTesorero->iniciarSesion('comitetesorero' . DOMINIO_PRUEBAS);
    $idsFacturas = fn(ClienteHttp $cliente) => array_map('intval', array_column(
        (array) ($cliente->get('/api/superapi.php?ruta=tabla&tabla=facturas')['json']['registros'] ?? []), 'id'));
    $estadoFactura = function (int $id) use ($db): array {
        return $db->query('SELECT estado, concepto, responsable_id FROM facturas WHERE id = ' . $id)->fetch();
    };
    // E-05: las facturas se escriben con api/facturas.php (formulario con imagen).
    $camposFactura = fn(string $concepto, array $extra = []) => $extra + [
        'numero_fact' => '98', 'CIF_prov' => 'B11111111', 'fecha_emision' => '2026-11-02',
        'fecha_compra' => '2026-11-02', 'concepto' => $concepto, 'precio' => '5.50', 'categoria' => 'material',
    ];
    $apiFacturas = fn(ClienteHttp $cliente, string $accion, array $campos) =>
        $cliente->post('/api/facturas.php?accion=' . $accion, $campos);
    $conImagen = fn(array $campos, string $archivo = '') => $campos + [
        'imagen' => new CURLFile($archivo ?: $imagen, 'image/png', 'ticket.png'),
    ];
    prueba('ROL-03', 'Un monitor no puede editar la factura de otro → 403', fn() => esperar($apiFacturas(
        $scouter, 'editar', $camposFactura('Cambiado', ['id' => (string) $facturaMonitor2])), 403));
    prueba('ROL-04', 'Un monitor edita su factura pendiente pero no cambia estados (403)', function () use ($apiFacturas, $scouter, $facturaScouter, $camposFactura, $estadoFactura) {
        $editar = $apiFacturas($scouter, 'editar', $camposFactura('Editada por su monitor', ['id' => (string) $facturaScouter]));
        $estado = $apiFacturas($scouter, 'estado', ['id' => (string) $facturaScouter, 'estado' => 'pagada']);
        $factura = $estadoFactura($facturaScouter);
        return esperar($editar, 200) === true && $estado['codigo'] === 403 && $factura['estado'] === 'pendiente'
            && $factura['concepto'] === 'Editada por su monitor' ?: "editar {$editar['codigo']}, estado {$estado['codigo']}, " . json_encode($factura);
    });
    prueba('ROL-05', 'Tesorería cambia el estado de una factura ajena y queda registrado quién', function () use ($apiFacturas, $comiteTesorero, $facturaMonitor2, $db) {
        $respuesta = $apiFacturas($comiteTesorero, 'estado', ['id' => (string) $facturaMonitor2, 'estado' => 'revisada']);
        $factura = $db->query('SELECT f.estado, u.email, f.estado_cambiado_en FROM facturas f
            LEFT JOIN usuarios u ON u.id = f.estado_cambiado_por WHERE f.id = ' . $facturaMonitor2)->fetch();
        return esperar($respuesta, 200) === true && $factura['estado'] === 'revisada'
            && $factura['email'] === 'comitetesorero' . DOMINIO_PRUEBAS && $factura['estado_cambiado_en'] !== null
            ?: json_encode($factura);
    });
    prueba('ROL-06', 'La factura nueva de un monitor es suya y queda pendiente', function () use ($apiFacturas, $scouter, $db, $scouterId, $monitor2Id, $camposFactura, $conImagen) {
        $respuesta = $apiFacturas($scouter, 'crear', $conImagen($camposFactura('Factura nueva de prueba', ['responsable_id' => (string) $monitor2Id])));
        $factura = $db->query("SELECT responsable_id, estado, imagen_factura FROM facturas WHERE concepto = 'Factura nueva de prueba'")->fetch();
        return esperar($respuesta, 200) === true && (int) $factura['responsable_id'] === $scouterId
            && $factura['estado'] === 'pendiente' && $factura['imagen_factura'] !== null
            ?: json_encode($factura ?: $respuesta['texto']);
    });
    prueba('ROL-07', 'Unión de permisos: comité con «Merchandising» (tesorería) ve todas las facturas pero no sube fotos', function () use ($idsFacturas, $comiteTesorero, $facturaMonitor2, $subir, $eventoTropa, $imagen) {
        $ve = in_array($facturaMonitor2, $idsFacturas($comiteTesorero), true);
        $fotos = $subir($comiteTesorero, $eventoTropa, $imagen, 'x.png')['codigo'];
        return $ve && $fotos === 403 ?: "ve facturas: " . var_export($ve, true) . ", subir fotos: {$fotos}";
    });
    $altaUsuario = fn(array $roles, string $email) => $admin->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'usuarios',
        'datos' => json_encode([
            'nombre' => 'Cargos', 'apellidos' => 'Prueba', 'email' => $email . DOMINIO_PRUEBAS,
            'telefono' => '6990001' . strlen($email) . count($roles), 'contraseña' => CONTRASENA_PRUEBAS, 'roles' => $roles,
        ]),
    ]);
    prueba('ROL-08', 'Un usuario no puede tener dos cargos básicos → 400', fn() => esperar($altaUsuario(['scouter', 'tutor'], 'dosbasicos'), 400));
    prueba('ROL-09', 'Un usuario sin cargo básico → 400', fn() => esperar($altaUsuario(['cuotas'], 'sinbasico'), 400));
    prueba('ROL-10', 'Alta con cargo básico y adicional guarda los dos', function () use ($altaUsuario, $db) {
        $respuesta = $altaUsuario(['scouter', 'cuotas'], 'doscargos');
        $roles = $db->query("SELECT ur.codigo_rol FROM usuarios_roles ur JOIN usuarios u ON u.id = ur.id_usuario
                             WHERE u.email = 'doscargos" . DOMINIO_PRUEBAS . "' ORDER BY ur.codigo_rol")->fetchAll(PDO::FETCH_COLUMN);
        return esperar($respuesta, 200) === true && $roles === ['cuotas', 'scouter'] ?: implode(',', $roles) . ' ' . $respuesta['texto'];
    });
    // E-42: cargo básico «comité».
    prueba('COM-01', 'Un tutor con un cargo adicional → 400, al crearlo y al editarlo', function () use ($altaUsuario, $admin, $db, $tutorId) {
        $alta = $altaUsuario(['tutor', 'cuotas'], 'tutorcontesoreria');
        $editar = $admin->post('/api/superapi.php?ruta=editar', [
            'tabla' => 'usuarios', 'id' => (string) $tutorId,
            'datos' => json_encode([
                'nombre' => 'tutor', 'apellidos' => 'Prueba', 'email' => 'tutor' . DOMINIO_PRUEBAS,
                'telefono' => '699000003', 'contraseña' => '', 'roles' => ['tutor', 'cuotas'],
            ]),
        ]);
        $roles = $db->query('SELECT codigo_rol FROM usuarios_roles WHERE id_usuario = ' . $tutorId)->fetchAll(PDO::FETCH_COLUMN);
        return esperar($alta, 400) === true && esperar($editar, 400) === true && $roles === ['tutor']
            && ($alta['json']['error'] ?? '') === texto('errores.cargos.tutor_sin_adicionales')
            ?: "alta {$alta['codigo']}, editar {$editar['codigo']}, cargos " . implode(',', $roles) . ' ' . $alta['texto'];
    });
    prueba('COM-02', 'Alta de un usuario de comité con «Merchandising» guarda los dos cargos', function () use ($altaUsuario, $db) {
        $respuesta = $altaUsuario(['comite', 'merchandising'], 'comitealta');
        $roles = $db->query("SELECT ur.codigo_rol FROM usuarios_roles ur JOIN usuarios u ON u.id = ur.id_usuario
                             WHERE u.email = 'comitealta" . DOMINIO_PRUEBAS . "' ORDER BY ur.codigo_rol")->fetchAll(PDO::FETCH_COLUMN);
        return esperar($respuesta, 200) === true && $roles === ['comite', 'merchandising'] ?: implode(',', $roles) . ' ' . $respuesta['texto'];
    });
    // E-54: comité tiene los permisos del tutor y, además, el de exportar.
    prueba('COM-03', 'Comité sin cargos adicionales tiene los permisos de un tutor más el de exportar y el de participar en reuniones, y no ve las facturas', function () use ($base, $db, $tutor, $idsFacturas, $facturaMonitor2) {
        crearUsuario($db, 'comite', 'comite', '699000020');
        $comite = new ClienteHttp($base);
        $comite->iniciarSesion('comite' . DOMINIO_PRUEBAS);
        $permisos = fn(ClienteHttp $cliente) => (function (array $lista) { sort($lista); return $lista; })(
            $cliente->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['permisos'] ?? []);
        $delComite = $permisos($comite);
        $delTutor = $permisos($tutor);
        $facturas = in_array($facturaMonitor2, $idsFacturas($comite), true);
        $esperados = array_merge($delTutor, ['informes.exportar', 'reuniones.participar']);
        sort($esperados);
        return $delComite && $delComite === $esperados && !$facturas
            ?: 'comité: ' . implode(',', $delComite) . '; tutor: ' . implode(',', $delTutor) . '; ve facturas: ' . var_export($facturas, true);
    });
    prueba('COM-04', 'La migración pasa a comité a los tutores con cargo adicional, y se puede repetir', function () use ($db, $raiz) {
        // E-29: el cargo adicional es uno de la comisión de tesorería (el cargo «tesoreria» ya no existe).
        $conTesoreria = crearUsuario($db, 'migraciontesorero', ['tutor', 'cuotas'], '699000021');
        $soloTutor = crearUsuario($db, 'migraciontutor', 'tutor', '699000022');
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($raiz . '/server/data/migraciones/2026-12-cargo-comite.sql'));
        foreach ([1, 2] as $vuelta) {
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $sentencia) {
                $db->exec($sentencia);
            }
        }
        $cargos = fn(int $id) => $db->query("SELECT codigo_rol FROM usuarios_roles WHERE id_usuario = {$id} ORDER BY codigo_rol")->fetchAll(PDO::FETCH_COLUMN);
        $permisosComite = $db->query("SELECT codigo_permiso FROM roles_permisos WHERE codigo_rol = 'comite' ORDER BY codigo_permiso")->fetchAll(PDO::FETCH_COLUMN);
        $permisosTutor = $db->query("SELECT codigo_permiso FROM roles_permisos WHERE codigo_rol = 'tutor' ORDER BY codigo_permiso")->fetchAll(PDO::FETCH_COLUMN);
        // El comité solo tiene de más exportar (E-54) y participar en las reuniones (E-62).
        array_push($permisosTutor, 'informes.exportar', 'reuniones.participar');
        sort($permisosTutor);
        return $cargos($conTesoreria) === ['comite', 'cuotas'] && $cargos($soloTutor) === ['tutor'] && $permisosComite === $permisosTutor
            ?: 'con tesorería: ' . implode(',', $cargos($conTesoreria)) . '; solo tutor: ' . implode(',', $cargos($soloTutor))
                . '; permisos comité: ' . implode(',', $permisosComite);
    });
    // E-54: exportar los listados de las pantallas. Solo decide si se ven los controles (la
    // exportación se hace en el navegador), así que se comprueba el permiso de cada uno.
    prueba('EXP-01', 'Tienen el permiso de exportar el administrador, el monitor y comité; el tutor no', function () use ($admin, $scouter, $tutor, $base) {
        $comite = new ClienteHttp($base);
        $comite->iniciarSesion('comite' . DOMINIO_PRUEBAS);
        $tiene = fn(ClienteHttp $cliente) => in_array('informes.exportar',
            $cliente->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['permisos'] ?? [], true);
        $resultado = ['admin' => $tiene($admin), 'monitor' => $tiene($scouter), 'comité' => $tiene($comite), 'tutor' => $tiene($tutor)];
        return $resultado === ['admin' => true, 'monitor' => true, 'comité' => true, 'tutor' => false]
            ?: json_encode($resultado, JSON_UNESCAPED_UNICODE);
    });
    prueba('EXP-02', 'La migración del permiso de exportar se puede repetir y no se lo da al tutor ni a los cargos adicionales', function () use ($db, $raiz) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($raiz . '/server/data/migraciones/2026-12-permiso-exportar.sql'));
        foreach ([1, 2] as $vuelta) {
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $sentencia) {
                $db->exec($sentencia);
            }
        }
        $cargos = $db->query("SELECT codigo_rol FROM roles_permisos WHERE codigo_permiso = 'informes.exportar' ORDER BY codigo_rol")->fetchAll(PDO::FETCH_COLUMN);
        return $cargos === ['administrador', 'comite', 'scouter'] ?: implode(',', $cargos);
    });
    prueba('COM-05', 'Datos vencidos: se ofrece borrar al comité sin cargos adicionales, no al que lleva «Merchandising»', function () use ($admin, $db) {
        $comiteSolo = crearUsuario($db, 'comitevencido', 'comite', '699000023');
        $comiteTesorero = crearUsuario($db, 'comitevencidotesorero', ['comite', 'merchandising'], '699000024');
        $vencido = date('Y-m-d', strtotime('-10 years'));
        $educandos = [crearEducando($db, '99999980K', $vencido, $comiteSolo), crearEducando($db, '99999981K', $vencido, $comiteTesorero)];
        try {
            $datos = $admin->get('/api/superapi.php?ruta=conservacion')['json'] ?? [];
            $ofrecidos = array_map('intval', array_column($datos['tutores_sin_educandos'] ?? [], 'id'));
            return in_array($comiteSolo, $ofrecidos, true) && !in_array($comiteTesorero, $ofrecidos, true)
                ?: 'ofrecidos: ' . implode(', ', $ofrecidos);
        } finally {
            foreach ($educandos as $id) {
                $db->exec('DELETE FROM educandos WHERE id = ' . $id);
            }
        }
    });
    prueba('ROL-11', 'Un monitor no puede ver ni editar los cargos → 403', function () use ($scouter) {
        $ver = $scouter->get('/api/superapi.php?ruta=roles')['codigo'];
        $editar = $scouter->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_x', 'nombre' => 'X'])['codigo'];
        return $ver === 403 && $editar === 403 ?: "ver {$ver}, editar {$editar}";
    });
    prueba('ROL-12', 'Los permisos del administrador no se pueden cambiar → 400', fn() => esperar($admin->json(
        '/api/superapi.php?ruta=roles', ['codigo' => 'administrador', 'nombre' => 'Admin', 'permisos' => []]), 400));
    prueba('ROL-13', 'Un cargo básico no se puede desactivar → 400', fn() => esperar($admin->json(
        '/api/superapi.php?ruta=roles', ['codigo' => 'tutor', 'nombre' => 'Tutor', 'activo' => false,
            'permisos' => ['educandos.ver_propios', 'eventos.ver', 'asistencia.responder_propios', 'galeria.ver']]), 400));
    prueba('ROL-14', 'Un cargo nuevo da permisos y quitarlos tiene efecto sin volver a entrar', function () use ($admin, $tutor, $db, $tutorId, $subir, $eventoTropa, $imagen) {
        $crear = $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_fotos', 'nombre' => 'Prueba fotos', 'permisos' => ['galeria.subir']]);
        $db->prepare("INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES (?, 'prueba_fotos')")->execute([$tutorId]);
        $conPermiso = $subir($tutor, $eventoTropa, $imagen, 'con-permiso.png')['codigo'];
        $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_fotos', 'nombre' => 'Prueba fotos', 'permisos' => []]);
        $sinPermiso = $subir($tutor, $eventoTropa, $imagen, 'sin-permiso.png')['codigo'];
        return $crear['codigo'] === 200 && $conPermiso === 200 && $sinPermiso === 403
            ?: "crear {$crear['codigo']}, con permiso {$conPermiso}, sin permiso {$sinPermiso}";
    });
    prueba('ROL-15', 'Un cargo desactivado no da permisos', function () use ($admin, $tutor, $subir, $eventoTropa, $imagen) {
        $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_fotos', 'nombre' => 'Prueba fotos', 'activo' => false, 'permisos' => ['galeria.subir']]);
        return $subir($tutor, $eventoTropa, $imagen, 'desactivado.png')['codigo'] === 403 ?: 'sigue pudiendo subir';
    });
    prueba('ROL-16', 'Un usuario borrado pierde la sesión al momento → 401', function () use ($base, $db) {
        crearUsuario($db, 'borrado', 'scouter', '699000010');
        $cliente = new ClienteHttp($base);
        $cliente->iniciarSesion('borrado' . DOMINIO_PRUEBAS);
        $antes = $cliente->get('/api/superapi.php?ruta=usuario_actual')['codigo'];
        $db->prepare('DELETE FROM usuarios WHERE email = ?')->execute(['borrado' . DOMINIO_PRUEBAS]);
        $despues = $cliente->get('/api/superapi.php?ruta=usuario_actual')['codigo'];
        return $antes === 200 && $despues === 401 ?: "antes {$antes}, después {$despues}";
    });
    prueba('ROL-17', 'Un monitor da de alta y edita educandos', function () use ($scouter, $db) {
        $datos = ['nombre' => 'Alta', 'apellidos' => 'Monitor', 'DNI' => '99999996Z', 'naz' => '2016-05-05'];
        $alta = $scouter->post('/api/superapi.php?ruta=crear', ['tabla' => 'educandos', 'datos' => json_encode($datos)]);
        $id = (int) $db->query("SELECT id FROM educandos WHERE DNI = '99999996Z'")->fetchColumn();
        $edicion = $scouter->post('/api/superapi.php?ruta=editar', ['tabla' => 'educandos', 'id' => (string) $id,
            'datos' => json_encode(['apellidos' => 'Editado'] + $datos)]);
        $baja = $scouter->post('/api/superapi.php?ruta=borrar', ['tabla' => 'educandos', 'id' => (string) $id]);
        return esperar($alta, 200) === true && esperar($edicion, 200) === true && esperar($baja, 200) === true
            ?: $alta['texto'] . ' / ' . $edicion['texto'] . ' / ' . $baja['texto'];
    });
    prueba('ROL-18', 'Nadie borra un educando de baja por la API: tutor 403; monitor y administrador 400', function () use ($scouter, $admin, $tutor, $db) {
        $id = (string) $db->query("SELECT id FROM educandos WHERE DNI = '99999996Z'")->fetchColumn();
        $codigos = array_map(fn($cliente) => $cliente->post('/api/superapi.php?ruta=borrar', ['tabla' => 'educandos', 'id' => $id])['codigo'],
            [$tutor, $scouter, $admin]);
        $sigue = (bool) $db->query("SELECT 1 FROM educandos WHERE id = {$id}")->fetchColumn();
        return $codigos === [403, 400, 400] && $sigue ?: json_encode([$codigos, $sigue]);
    });
    prueba('ROL-19', 'Un monitor no edita la tabla de asistencias → 403', fn() => esperar($scouter->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'educandos_asistencias', 'datos' => json_encode(['id_educando' => $educandoId, 'id_evento' => $eventoTropa, 'estado' => 'si']),
    ]), 403));
    prueba('ROL-20', 'La cabecera recibe los nombres de los cargos y sus comisiones', function () use ($tesorero) {
        $roles = $tesorero->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['roles'] ?? [];
        $nombres = array_map(fn($rol) => $rol['comision']['nombre'] ?? $rol['nombre'], $roles);
        return $nombres === ['Monitor', 'Tesorería'] ?: implode(', ', $nombres);
    });

    echo "\nComisiones (E-29)\n";
    $permisosDe = fn(ClienteHttp $cliente) => (function (array $lista) { sort($lista); return $lista; })(
        $cliente->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['permisos'] ?? []);
    $permisosTesoreria = ['facturas.cambiar_estado', 'facturas.gestionar_todas', 'facturas.ver_todas'];
    $guardarComision = fn(ClienteHttp $cliente, string $codigo, string $nombre, bool $activo, array $permisos, int $orden = 20) =>
        $cliente->json('/api/superapi.php?ruta=comisiones', [
            'codigo' => $codigo, 'nombre' => $nombre, 'activo' => $activo, 'orden' => $orden, 'permisos' => $permisos,
        ]);
    prueba('CMS-01', 'Un monitor con solo «Cuotas» ve, edita y cambia de estado todas las facturas, con su aviso y su bloque del dashboard', function () use ($tesorero, $db, $monitor2Id, $apiFacturas, $camposFactura, $estadoFactura, $idsFacturas) {
        $factura = crearFactura($db, $monitor2Id, 'Prueba E-29 cuotas');
        $ve = in_array($factura, $idsFacturas($tesorero), true);
        $editar = $apiFacturas($tesorero, 'editar', $camposFactura('Prueba E-29 editada por cuotas', ['id' => (string) $factura]))['codigo'];
        $estado = $apiFacturas($tesorero, 'estado', ['id' => (string) $factura, 'estado' => 'revisada'])['codigo'];
        $dashboard = $tesorero->get('/api/superapi.php?ruta=dashboard')['json'] ?? [];
        $nueva = crearFactura($db, $monitor2Id, 'Prueba E-29 por revisar');
        $avisos = array_column($tesorero->get('/api/superapi.php?ruta=avisos')['json']['avisos'] ?? [], 'id');
        $fila = $estadoFactura($factura);
        return $ve && $editar === 200 && $estado === 200 && $fila['estado'] === 'revisada'
            && $fila['concepto'] === 'Prueba E-29 editada por cuotas' && isset($dashboard['tesoreria'])
            && in_array("facturas_revisar:{$nueva}", $avisos, true)
            ?: json_encode([$ve, $editar, $estado, $fila, isset($dashboard['tesoreria']), $avisos]);
    });
    prueba('CMS-02', 'Un comité con «Merchandising» edita la factura de otro, pero no crea una a su nombre (400)', function () use ($comiteTesorero, $db, $monitor2Id, $apiFacturas, $camposFactura, $conImagen) {
        $factura = crearFactura($db, $monitor2Id, 'Prueba E-29 merchandising');
        $editar = $apiFacturas($comiteTesorero, 'editar', $camposFactura('Prueba E-29 editada por merchandising', ['id' => (string) $factura]))['codigo'];
        $propia = $apiFacturas($comiteTesorero, 'crear', $conImagen($camposFactura('Prueba E-29 a su nombre')))['codigo'];
        return $editar === 200 && $propia === 400 ?: "editar {$editar}, crear a su nombre {$propia}";
    });
    prueba('CMS-03', 'Un cargo de Secretaría (salvo Actas), Animación pedagógica o Intendencia no cambia lo que ve un monitor', function () use ($base, $db, $scouter, $permisosDe, $idsFacturas, $facturaMonitor2) {
        crearUsuario($db, 'monitorcomisiones', ['scouter', 'correos', 'creequip', 'guias_verdes'], '699000030');
        $cliente = new ClienteHttp($base);
        $cliente->iniciarSesion('monitorcomisiones' . DOMINIO_PRUEBAS);
        $conCargos = $permisosDe($cliente);
        $sinCargos = $permisosDe($scouter);
        $ajena = in_array($facturaMonitor2, $idsFacturas($cliente), true);
        return $conCargos && $conCargos === $sinCargos && !$ajena
            ?: 'con cargos: ' . implode(',', $conCargos) . '; monitor: ' . implode(',', $sinCargos) . '; ve ajenas: ' . var_export($ajena, true);
    });
    prueba('CMS-04', 'Un tutor con un cargo de cualquier comisión → 400', function () use ($altaUsuario) {
        $codigos = array_map(fn($cargo) => $altaUsuario(['tutor', $cargo], 'tutor' . $cargo)['codigo'],
            ['actas', 'cuotas', 'creequip', 'material_compras']);
        return $codigos === [400, 400, 400, 400] ?: implode(',', $codigos);
    });
    prueba('CMS-05', 'Quitar el cargo de la comisión quita el acceso a las facturas en la siguiente petición', function () use ($base, $db, $permisosDe, $permisosTesoreria) {
        $id = crearUsuario($db, 'cuotastemporal', ['scouter', 'cuotas'], '699000031');
        $cliente = new ClienteHttp($base);
        $cliente->iniciarSesion('cuotastemporal' . DOMINIO_PRUEBAS);
        $antes = array_values(array_intersect($permisosTesoreria, $permisosDe($cliente)));
        $db->prepare("DELETE FROM usuarios_roles WHERE id_usuario = ? AND codigo_rol = 'cuotas'")->execute([$id]);
        $despues = array_values(array_intersect($permisosTesoreria, $permisosDe($cliente)));
        $listado = $cliente->get('/api/facturas.php?accion=listar')['json']['permisos'] ?? [];
        return $antes === $permisosTesoreria && $despues === [] && ($listado['ver_todas'] ?? true) === false
            ?: json_encode([$antes, $despues, $listado]);
    });
    prueba('CMS-06', 'Desactivar la comisión Tesorería quita el acceso y la comisión de la cabecera; activarla lo devuelve', function () use ($admin, $tesorero, $permisosDe, $permisosTesoreria, $guardarComision) {
        try {
            $desactivar = $guardarComision($admin, 'tesoreria', 'Tesorería', false, $permisosTesoreria)['codigo'];
            $sin = array_values(array_intersect($permisosTesoreria, $permisosDe($tesorero)));
            $cuotas = array_column($tesorero->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['roles'] ?? [], 'comision', 'codigo');
            $listado = $tesorero->get('/api/facturas.php?accion=listar')['json']['permisos'] ?? [];
        } finally {
            $activar = $guardarComision($admin, 'tesoreria', 'Tesorería', true, $permisosTesoreria)['codigo'];
        }
        $con = array_values(array_intersect($permisosTesoreria, $permisosDe($tesorero)));
        return $desactivar === 200 && $sin === [] && array_key_exists('cuotas', $cuotas) && $cuotas['cuotas'] === null
            && ($listado['ver_todas'] ?? true) === false && $activar === 200 && $con === $permisosTesoreria
            ?: json_encode([$desactivar, $sin, $cuotas, $listado, $activar, $con]);
    });
    prueba('CMS-07', 'Si solo una comisión da roles.gestionar: no se puede desactivar, quitarle el permiso ni sacar el cargo de ella (400)', function () use ($admin, $base, $db, $guardarComision) {
        $crear = $guardarComision($admin, 'prueba_gestion', 'Prueba gestión', true, ['roles.gestionar'], 90)['codigo'];
        $cargo = $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_gestor', 'nombre' => 'Prueba gestor',
            'comision' => 'prueba_gestion', 'permisos' => []])['codigo'];
        crearUsuario($db, 'gestorcomision', ['scouter', 'prueba_gestor'], '699000032');
        $gestor = new ClienteHttp($base);
        $gestor->iniciarSesion('gestorcomision' . DOMINIO_PRUEBAS);
        // Solo durante la prueba: el administrador sin roles.gestionar, para que la comisión sea
        // la única que lo da.
        $db->exec("DELETE FROM roles_permisos WHERE codigo_rol = 'administrador' AND codigo_permiso = 'roles.gestionar'");
        try {
            // Control: un cambio que no quita el permiso sí se acepta (cuenta el de la comisión).
            $renombrar = $guardarComision($gestor, 'prueba_gestion', 'Prueba gestión', true, ['roles.gestionar'], 95)['codigo'];
            $desactivar = $guardarComision($gestor, 'prueba_gestion', 'Prueba gestión', false, ['roles.gestionar'], 90)['codigo'];
            $quitar = $guardarComision($gestor, 'prueba_gestion', 'Prueba gestión', true, [], 90)['codigo'];
            $sacar = $gestor->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_gestor', 'nombre' => 'Prueba gestor',
                'comision' => null, 'permisos' => []])['codigo'];
            $sigue = $db->query("SELECT r.comision, c.activo FROM roles r JOIN comisiones c ON c.codigo = r.comision
                                 WHERE r.codigo = 'prueba_gestor'")->fetch();
            $permisos = $db->query("SELECT codigo_permiso FROM comisiones_permisos WHERE codigo_comision = 'prueba_gestion'")->fetchAll(PDO::FETCH_COLUMN);
        } finally {
            $db->exec("INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES ('administrador', 'roles.gestionar')");
        }
        return $crear === 200 && $cargo === 200 && $renombrar === 200 && [$desactivar, $quitar, $sacar] === [400, 400, 400]
            && ($sigue['comision'] ?? '') === 'prueba_gestion' && (int) $sigue['activo'] === 1 && $permisos === ['roles.gestionar']
            ?: json_encode([$crear, $cargo, $renombrar, $desactivar, $quitar, $sacar, $sigue, $permisos]);
    });
    prueba('CMS-08', 'Un cargo básico no puede tener comisión y la comisión tiene que existir (400)', function () use ($admin, $db) {
        $permisosMonitor = $db->query("SELECT codigo_permiso FROM roles_permisos WHERE codigo_rol = 'scouter'")->fetchAll(PDO::FETCH_COLUMN);
        $basico = $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'scouter', 'nombre' => 'Monitor',
            'comision' => 'tesoreria', 'orden' => 20, 'permisos' => $permisosMonitor])['codigo'];
        $noExiste = $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_sin_comision', 'nombre' => 'Prueba',
            'comision' => 'no_existe', 'permisos' => []])['codigo'];
        $comision = $db->query("SELECT comision FROM roles WHERE codigo = 'scouter'")->fetchColumn();
        return $basico === 400 && $noExiste === 400 && $comision === null ?: json_encode([$basico, $noExiste, $comision]);
    });
    prueba('CMS-09', 'usuario_actual trae la comisión de cada cargo', function () use ($tesorero) {
        $roles = $tesorero->get('/api/superapi.php?ruta=usuario_actual')['json']['usuario']['roles'] ?? [];
        $esperados = [
            ['codigo' => 'scouter', 'nombre' => 'Monitor', 'basico' => true, 'comision' => null],
            ['codigo' => 'cuotas', 'nombre' => 'Cuotas', 'basico' => false, 'comision' => ['codigo' => 'tesoreria', 'nombre' => 'Tesorería']],
        ];
        return $roles === $esperados ?: json_encode($roles, JSON_UNESCAPED_UNICODE);
    });
    prueba('CMS-10', 'Un cargo de una comisión puede tener además permisos propios', function () use ($admin, $base, $db, $permisosDe) {
        $crear = $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_propio', 'nombre' => 'Prueba propio',
            'comision' => 'secretaria', 'permisos' => ['galeria.subir']])['codigo'];
        crearUsuario($db, 'comitepropio', ['comite', 'prueba_propio'], '699000033');
        $cliente = new ClienteHttp($base);
        $cliente->iniciarSesion('comitepropio' . DOMINIO_PRUEBAS);
        $roles = array_column($admin->get('/api/superapi.php?ruta=roles')['json']['roles'] ?? [], null, 'codigo');
        return $crear === 200 && in_array('galeria.subir', $permisosDe($cliente), true)
            && ($roles['prueba_propio']['comision'] ?? '') === 'secretaria'
            ?: json_encode([$crear, $permisosDe($cliente), $roles['prueba_propio'] ?? null]);
    });
    prueba('CMS-11', 'La migración: quien tenía «tesoreria» conserva el acceso y el cargo desaparece; repetirla no devuelve lo quitado', function () use ($db, $raiz, $base, $idsFacturas, $facturaMonitor2) {
        // Se recrea en la base de pruebas lo que había antes de E-29: el cargo «tesoreria» con sus
        // permisos (uno de más, para ver que se copian los que tenga) y la comisión sin ellos.
        $antes = $db->query("SELECT codigo_permiso FROM comisiones_permisos WHERE codigo_comision = 'tesoreria'")->fetchAll(PDO::FETCH_COLUMN);
        $db->exec("DELETE FROM comisiones_permisos WHERE codigo_comision = 'tesoreria'");
        $db->exec("INSERT INTO roles (codigo, nombre, basico, activo, orden) VALUES ('tesoreria', 'Tesorería', FALSE, TRUE, 40)");
        $db->exec("INSERT INTO roles_permisos (codigo_rol, codigo_permiso) VALUES ('tesoreria', 'facturas.ver_todas'),
                   ('tesoreria', 'facturas.cambiar_estado'), ('tesoreria', 'facturas.gestionar_todas'), ('tesoreria', 'informes.exportar')");
        $db->exec("INSERT INTO roles (codigo, nombre, basico, activo, orden) VALUES ('prueba_otro', 'Prueba otro', FALSE, TRUE, 50)");
        $db->exec("INSERT INTO roles_permisos (codigo_rol, codigo_permiso) VALUES ('prueba_otro', 'galeria.subir')");
        $id = crearUsuario($db, 'migraciontesoreria', ['scouter', 'tesoreria'], '699000034');
        $factura = crearFactura($db, $id, 'Prueba E-29 migración');
        $db->prepare("UPDATE facturas SET estado = 'revisada', estado_cambiado_por = ?, estado_cambiado_en = '2026-12-01 10:00:00' WHERE id = ?")
            ->execute([$id, $factura]);
        try {
            ejecutarMigracionSql($db, $raiz . '/server/data/migraciones/2026-12-comisiones.sql');
            // El administrador quita uno de los cinco cargos: la segunda vez no vuelve.
            $db->prepare("DELETE FROM usuarios_roles WHERE id_usuario = ? AND codigo_rol = 'subvenciones'")->execute([$id]);
            ejecutarMigracionSql($db, $raiz . '/server/data/migraciones/2026-12-comisiones.sql');
            $cargos = $db->query("SELECT codigo_rol FROM usuarios_roles WHERE id_usuario = {$id} ORDER BY codigo_rol")->fetchAll(PDO::FETCH_COLUMN);
            $existe = (bool) $db->query("SELECT 1 FROM roles WHERE codigo = 'tesoreria'")->fetchColumn();
            $permisos = $db->query("SELECT codigo_permiso FROM comisiones_permisos WHERE codigo_comision = 'tesoreria' ORDER BY codigo_permiso")->fetchAll(PDO::FETCH_COLUMN);
            $otro = $db->query("SELECT r.comision, GROUP_CONCAT(rp.codigo_permiso) AS permisos FROM roles r
                                LEFT JOIN roles_permisos rp ON rp.codigo_rol = r.codigo WHERE r.codigo = 'prueba_otro' GROUP BY r.comision")->fetch();
            $fila = $db->query("SELECT estado, estado_cambiado_por, estado_cambiado_en FROM facturas WHERE id = {$factura}")->fetch();
            $cliente = new ClienteHttp($base);
            $cliente->iniciarSesion('migraciontesoreria' . DOMINIO_PRUEBAS);
            $ve = in_array($facturaMonitor2, $idsFacturas($cliente), true);
        } finally {
            $db->exec("DELETE FROM comisiones_permisos WHERE codigo_comision = 'tesoreria'");
            $restaurar = $db->prepare("INSERT INTO comisiones_permisos (codigo_comision, codigo_permiso) VALUES ('tesoreria', ?)");
            foreach ($antes as $permiso) {
                $restaurar->execute([$permiso]);
            }
            $db->exec("DELETE FROM roles WHERE codigo = 'tesoreria'");
        }
        return $cargos === ['cuotas', 'dinero_banco', 'dinero_efectivo', 'merchandising', 'scouter'] && !$existe
            && $permisos === ['facturas.cambiar_estado', 'facturas.gestionar_todas', 'facturas.ver_todas', 'informes.exportar']
            && $otro['comision'] === null && $otro['permisos'] === 'galeria.subir'
            && $fila['estado'] === 'revisada' && (int) $fila['estado_cambiado_por'] === $id && $fila['estado_cambiado_en'] === '2026-12-01 10:00:00'
            && $ve ?: json_encode([$cargos, $existe, $permisos, $otro, $fila, $ve]);
    });

    prueba('CMS-12', 'El nombre de un cargo y el de una comisión se cuentan en caracteres: 100 «ñ» se guardan y 101 → 400', function () use ($admin, $db, $guardarComision) {
        $cien = str_repeat('ñ', 100);
        $cargo = fn(string $nombre) => $admin->json('/api/superapi.php?ruta=roles', ['codigo' => 'prueba_nombre_largo',
            'nombre' => $nombre, 'permisos' => []])['codigo'];
        $codigos = [$cargo($cien), $cargo($cien . 'ñ'),
            $guardarComision($admin, 'prueba_nombre_largo', $cien, true, [], 90)['codigo'],
            $guardarComision($admin, 'prueba_nombre_largo', $cien . 'ñ', true, [], 90)['codigo']];
        $nombres = [$db->query("SELECT nombre FROM roles WHERE codigo = 'prueba_nombre_largo'")->fetchColumn(),
            $db->query("SELECT nombre FROM comisiones WHERE codigo = 'prueba_nombre_largo'")->fetchColumn()];
        return $codigos === [200, 400, 200, 400] && $nombres === [$cien, $cien]
            ?: json_encode([$codigos, array_map(fn($nombre) => is_string($nombre) ? iconv_strlen($nombre, 'UTF-8') : $nombre, $nombres)]);
    });

    echo "\nMenú agrupado por comisión (E-29, parte 2)\n";
    $rutaConfig = '/api/superapi.php?ruta=configuracion';
    prueba('CMN-01', 'Sin guardar nada: Documentación en Secretaría, Facturas en Tesorería e Inventario en Intendencia; el editor recibe comisiones y entradas del tutor', function () use ($admin, $rutaConfig) {
        $json = $admin->get($rutaConfig)['json'];
        $grupos = array_column($json['grupos_menu'] ?? [], 'entradas', 'codigo');
        $tutor = $json['entradas_menu_tutor'] ?? [];
        return ($json['comisiones_menu'] ?? null) === ['documentacion' => 'secretaria', 'facturas' => 'tesoreria', 'inventario' => 'intendencia']
            && $grupos === ['secretaria' => ['documentacion'], 'tesoreria' => ['facturas'], 'intendencia' => ['inventario'], '_aplicacion' => ['usuarios', 'registro_accesos']]
            && !array_diff(['secretaria', 'tesoreria', 'animacion_pedagogica', 'intendencia'], array_column($json['comisiones_disponibles'] ?? [], 'codigo'))
            && in_array('galeria', $tutor, true) && in_array('dashboard', $tutor, true)
            && !in_array('documentacion', $tutor, true) && !in_array('facturas', $tutor, true) && !in_array('inventario', $tutor, true)
            ?: json_encode([$json['comisiones_menu'] ?? null, $grupos, $json['comisiones_disponibles'] ?? null, $tutor], JSON_UNESCAPED_UNICODE);
    });
    prueba('CMN-02', 'El tutor recibe los grupos, pero no la asignación ni las comisiones; no puede guardarla (403)', function () use ($tutor, $rutaConfig) {
        $json = $tutor->get($rutaConfig)['json'];
        $codigo = $tutor->json($rutaConfig, ['comisiones_menu' => ['facturas' => 'secretaria']])['codigo'];
        return isset($json['grupos_menu']) && !array_key_exists('comisiones_menu', $json)
            && !array_key_exists('comisiones_disponibles', $json) && !array_key_exists('entradas_menu_tutor', $json)
            && $codigo === 403 ?: json_encode([array_keys($json), $codigo]);
    });
    prueba('CMN-03', 'Una entrada que ve el tutor, una comisión que no existe, una clave rara o algo que no es una lista → 400', function () use ($admin, $rutaConfig) {
        $codigos = array_map(fn($valor) => $admin->json($rutaConfig, ['comisiones_menu' => $valor])['codigo'], [
            ['galeria' => 'secretaria'],
            ['facturas' => 'no_existe'],
            ['../x' => 'secretaria'],
            'tesoreria',
        ]);
        $sigue = $admin->get($rutaConfig)['json']['comisiones_menu'] ?? null;
        return $codigos === [400, 400, 400, 400]
            && $sigue === ['documentacion' => 'secretaria', 'facturas' => 'tesoreria', 'inventario' => 'intendencia']
            ?: json_encode([$codigos, $sigue]);
    });
    prueba('CMN-04', 'Guardar: los vacíos quedan sin comisión; una comisión desactivada no forma grupo', function () use ($admin, $db, $rutaConfig) {
        $guardar = $admin->json($rutaConfig, ['comisiones_menu' => ['facturas' => 'secretaria', 'inventario' => '']])['codigo'];
        $json = $admin->get($rutaConfig)['json'];
        $db->exec("UPDATE comisiones SET activo = FALSE WHERE codigo = 'secretaria'");
        $inactiva = $admin->get($rutaConfig)['json']['grupos_menu'] ?? null;
        $db->exec("UPDATE comisiones SET activo = TRUE WHERE codigo = 'secretaria'");
        $volver = $admin->json($rutaConfig, ['comisiones_menu' => ['documentacion' => 'secretaria', 'facturas' => 'tesoreria', 'inventario' => 'intendencia']])['codigo'];
        return $guardar === 200 && ($json['comisiones_menu'] ?? null) === ['facturas' => 'secretaria']
            && array_column($json['grupos_menu'] ?? [], 'entradas', 'codigo') === ['secretaria' => ['facturas'], '_aplicacion' => ['usuarios', 'registro_accesos']]
            && array_column($inactiva, 'codigo') === ['_aplicacion'] && $volver === 200
            ?: json_encode([$guardar, $json['comisiones_menu'] ?? null, $json['grupos_menu'] ?? null, $inactiva, $volver], JSON_UNESCAPED_UNICODE);
    });

    prueba('CMN-05', 'Orden de los bloques (E-91): se guarda, lo reciben todos y lo que no existe se descarta; vacío vuelve al de las comisiones', function () use ($admin, $tutor, $scouter, $rutaConfig) {
        $bloques = fn(ClienteHttp $cliente) => array_values(array_diff(array_column($cliente->get($rutaConfig)['json']['grupos_menu'] ?? [], 'codigo'), ['_reuniones']));
        $guardar = $admin->json($rutaConfig, ['orden_grupos_menu' => ['_aplicacion', 'intendencia', 'no_existe', 7, 'secretaria', 'tesoreria', 'secretaria']])['codigo'];
        $movidos = [$bloques($admin), $bloques($scouter)];
        $entero = $admin->get($rutaConfig)['json']['orden_grupos_menu'] ?? [];
        $ajeno = array_key_exists('orden_grupos_menu', $scouter->get($rutaConfig)['json']);
        $malos = [$admin->json($rutaConfig, ['orden_grupos_menu' => 'secretaria'])['codigo'], $tutor->json($rutaConfig, ['orden_grupos_menu' => []])['codigo']];
        $volver = $admin->json($rutaConfig, ['orden_grupos_menu' => []])['codigo'];
        $esperado = ['_aplicacion', 'intendencia', 'secretaria', 'tesoreria'];
        return $guardar === 200 && $movidos === [$esperado, $esperado] && !$ajeno && $malos === [400, 403] && $volver === 200
            && in_array('_reuniones', $entero, true) && in_array('animacion_pedagogica', $entero, true) && count($entero) === count(array_unique($entero))
            && $bloques($admin) === ['secretaria', 'tesoreria', 'intendencia', '_aplicacion']
            ?: json_encode([$guardar, $movidos, $entero, $ajeno, $malos, $volver, $bloques($admin)]);
    });
    prueba('CMN-06', 'Una comisión que no estaba en el orden guardado sale detrás de la que la precede', function () use ($admin, $rutaConfig) {
        $admin->json($rutaConfig, ['orden_grupos_menu' => ['_aplicacion', 'tesoreria', 'secretaria']]);
        $orden = array_values(array_intersect($admin->get($rutaConfig)['json']['orden_grupos_menu'] ?? [],
            ['_aplicacion', 'tesoreria', 'animacion_pedagogica', 'intendencia', 'secretaria']));
        $admin->json($rutaConfig, ['orden_grupos_menu' => []]);
        return $orden === ['_aplicacion', 'tesoreria', 'animacion_pedagogica', 'intendencia', 'secretaria'] ?: json_encode($orden);
    });

    echo "\nReuniones: base y permisos (E-62)\n";
    $rutaReuniones = '/api/reuniones.php?accion=';
    $comite = new ClienteHttp($base);
    $comite->iniciarSesion('comite' . DOMINIO_PRUEBAS);
    $codigosReuniones = fn(ClienteHttp $cliente) => array_map(
        fn($accion) => $cliente->get($rutaReuniones . $accion)['codigo'], ['reunion', 'puntos', 'actas', 'no_existe', '']);
    $entradasMenu = fn(ClienteHttp $cliente) => array_column(
        $cliente->get($rutaConfig)['json']['grupos_menu'] ?? [], 'entradas', 'codigo');
    // Las pruebas dejan el interruptor como estaba.
    $habituales = leerConfiguracion();
    $reunionesAntes = $habituales['reuniones_activas'] ?? false;
    try {
        $admin->json($rutaConfig, ['reuniones_activas' => false]);
        prueba('REU-01', 'Apagado: ninguna ruta responde (403), tampoco al administrador, y no hay bloque en el menú', function () use ($admin, $scouter, $comite, $tutor, $codigosReuniones, $entradasMenu) {
            foreach (['admin' => $admin, 'monitor' => $scouter, 'comité' => $comite, 'tutor' => $tutor] as $quien => $cliente) {
                $codigos = $codigosReuniones($cliente);
                if ($codigos !== [403, 403, 403, 403, 403] || isset($entradasMenu($cliente)['_reuniones'])) {
                    return $quien . ': ' . implode(',', $codigos) . ' ' . json_encode($entradasMenu($cliente));
                }
            }
            return true;
        });
        prueba('REU-02', 'Solo quien gestiona la configuración puede encenderlo', function () use ($admin, $scouter, $comite, $tutor, $rutaConfig) {
            $codigos = array_map(fn($cliente) => $cliente->json($rutaConfig, ['reuniones_activas' => true])['codigo'], [$scouter, $comite, $tutor]);
            $sigue = leerConfiguracion()['reuniones_activas'];
            $codigos[] = $admin->json($rutaConfig, ['reuniones_activas' => true])['codigo'];
            return $codigos === [403, 403, 403, 200] && $sigue === false && leerConfiguracion()['reuniones_activas'] === true
                ?: json_encode([$codigos, $sigue]);
        });
        prueba('REU-03', 'Encendido: administrador, monitor y comité tienen el bloque y las tres pantallas; una acción no declarada → 403', function () use ($admin, $scouter, $comite, $codigosReuniones, $entradasMenu) {
            foreach (['admin' => $admin, 'monitor' => $scouter, 'comité' => $comite] as $quien => $cliente) {
                $codigos = $codigosReuniones($cliente);
                $entradas = $entradasMenu($cliente)['_reuniones'] ?? null;
                if ($codigos !== [200, 200, 200, 403, 403] || $entradas !== ['reunion', 'puntos', 'actas']) {
                    return $quien . ': ' . implode(',', $codigos) . ' ' . json_encode($entradas);
                }
            }
            return true;
        });
        prueba('REU-04', 'Encendido: el tutor sigue sin bloque y recibe 403; sin sesión → 401; con POST → 405', function () use ($base, $admin, $tutor, $rutaReuniones, $codigosReuniones, $entradasMenu) {
            $codigos = [...$codigosReuniones($tutor),
                (new ClienteHttp($base))->get($rutaReuniones . 'reunion')['codigo'],
                $admin->json($rutaReuniones . 'reunion', [])['codigo']];
            return $codigos === [403, 403, 403, 403, 403, 401, 405] && !isset($entradasMenu($tutor)['_reuniones'])
                ?: implode(',', $codigos);
        });
        prueba('REU-05', 'Los bloques de las comisiones siguen igual y delante; las entradas de Reuniones no admiten comisión (400)', function () use ($admin, $rutaConfig, $entradasMenu) {
            $codigos = array_map(fn($clave) => $admin->json($rutaConfig, ['comisiones_menu' => [$clave => 'secretaria']])['codigo'],
                ['reunion', 'puntos', 'actas']);
            $grupos = $entradasMenu($admin);
            return $codigos === [400, 400, 400] && $grupos === ['secretaria' => ['documentacion'], 'tesoreria' => ['facturas'],
                'intendencia' => ['inventario'], '_reuniones' => ['reunion', 'puntos', 'actas'],
                '_aplicacion' => ['usuarios', 'registro_accesos']]
                ?: json_encode([$codigos, $grupos]);
        });

        echo "\nReuniones: reuniones, apartados y puntos (E-63)\n";
        $reu = fn(ClienteHttp $cliente, string $accion, array $datos = []) => $cliente->json($rutaReuniones . $accion, $datos);
        $ver = fn(ClienteHttp $cliente, ?int $id = null) => $cliente->get($rutaReuniones . 'reunion' . ($id ? '&id=' . $id : ''))['json'] ?? [];
        $titulos = fn(array $puntos) => array_column($puntos, 'titulo');
        $enDias = fn(int $dias) => date('Y-m-d', strtotime("+{$dias} days")) . 'T18:30';
        $marca = 'Prueba E-63 ';
        $apartadoId = 0;
        $puntoComite = 0;
        prueba('PRO-01', 'Día, hora y lugar habituales: solo se aceptan válidos (400) y solo los cambia quien gestiona la configuración (403)', function () use ($admin, $scouter, $rutaConfig) {
            $poner = fn($cliente, array $datos) => $cliente->json($rutaConfig, $datos)['codigo'];
            $codigos = [$poner($scouter, ['reuniones_dia' => 3]), $poner($admin, ['reuniones_dia' => 8]), $poner($admin, ['reuniones_dia' => 'martes']),
                $poner($admin, ['reuniones_hora' => '24:00']), $poner($admin, ['reuniones_hora' => "20:30\n"]),
                $poner($admin, ['reuniones_lugar' => str_repeat('ñ', 151)]),
                $poner($admin, ['reuniones_dia' => '4', 'reuniones_hora' => '19:15', 'reuniones_lugar' => ' Local de prueba '])];
            $queda = leerConfiguracion();
            return $codigos === [403, 400, 400, 400, 400, 400, 200] && $queda['reuniones_dia'] === 4 && $queda['reuniones_hora'] === '19:15'
                && $queda['reuniones_lugar'] === 'Local de prueba' ?: json_encode($codigos);
        });
        prueba('PRO-02', 'La reunión nueva se propone el próximo día habitual libre, o el elegido en el calendario si no ha pasado; comité y tutor, 403', function () use ($reu, $scouter, $comite, $tutor, $rutaReuniones) {
            $pedir = fn($cliente, string $dia = '') => $cliente->get($rutaReuniones . 'propuesta' . $dia);
            $primera = $pedir($scouter)['json'];
            $id = (int) $reu($scouter, 'guardar_reunion', $primera)['json']['id'];
            $segunda = $pedir($scouter)['json']['fecha'];
            $elegido = date('Y-m-d', strtotime('+10 days'));
            $fechas = array_map(fn($dia) => $pedir($scouter, '&dia=' . $dia)['json']['fecha'], [$elegido, '2020-01-02', 'x', '2099-02-31']);
            $reu($scouter, 'anular_reunion', ['id' => $id]);
            $fecha = new DateTimeImmutable($primera['fecha']);
            return $fecha->format('N H:i') === '4 19:15' && $fecha > new DateTimeImmutable() && $primera['lugar'] === 'Local de prueba'
                && $segunda === $fecha->modify('+7 days')->format('Y-m-d\TH:i')
                && $fechas === [$elegido . 'T19:15', $segunda, $segunda, $segunda]
                && [$pedir($comite)['codigo'], $pedir($tutor)['codigo']] === [403, 403] ?: json_encode([$primera, $segunda, $fechas]);
        });
        prueba('REP-01', 'Sin reunión se apuntan puntos y quedan en espera, con su autor', function () use ($reu, $ver, $titulos, $scouter, $comite, $marca, &$puntoComite) {
            $uno = $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'uno', 'explicacion' => "Línea 1\nLínea 2"]);
            $dos = $reu($comite, 'guardar_punto', ['titulo' => $marca . 'comité']);
            $puntoComite = (int) ($dos['json']['id'] ?? 0);
            $datos = $ver($comite);
            $propio = array_values(array_filter($datos['espera'], fn($punto) => $punto['id'] === $puntoComite))[0] ?? [];
            return $uno['codigo'] === 200 && $dos['codigo'] === 200 && $datos['reunion'] === null
                && $titulos($datos['espera']) === [$marca . 'uno', $marca . 'comité'] && ($propio['autor'] ?? '') !== ''
                ?: json_encode([$uno, $dos, $datos], JSON_UNESCAPED_UNICODE);
        });
        $reunionId = 0;
        prueba('REP-02', 'Al crear la reunión entran solos los puntos en espera; la próxima es la más cercana y una segunda no se los lleva', function () use ($reu, $ver, $titulos, $scouter, $enDias, $marca, &$reunionId) {
            $crear = $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(5), 'lugar' => 'Local de prueba']);
            $reunionId = (int) ($crear['json']['id'] ?? 0);
            $segunda = (int) ($reu($scouter, 'guardar_reunion', ['fecha' => $enDias(20)])['json']['id'] ?? 0);
            $datos = $ver($scouter);
            $otra = $ver($scouter, $segunda);
            $reu($scouter, 'anular_reunion', ['id' => $segunda]);
            return $crear['codigo'] === 200 && $datos['reunion']['id'] === $reunionId && $datos['reunion']['lugar'] === 'Local de prueba'
                && $titulos($datos['puntos']) === [$marca . 'uno', $marca . 'comité'] && $datos['espera'] === []
                && array_column($datos['otras'], 'id') === [$segunda] && $otra['puntos'] === []
                ?: json_encode([$crear, $datos, $otra], JSON_UNESCAPED_UNICODE);
        });
        prueba('NAV-01', 'Cada reunión dice cuál va antes y cuál después por fecha, y cuál es la próxima; después de la última no hay nada', function () use ($reu, $ver, $scouter, $comite, $enDias, &$reunionId) {
            $lejos = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(30)])['json']['id'];
            $medio = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(20)])['json']['id'];
            $vecinas = fn($datos) => [$datos['anterior']['id'] ?? null, $datos['reunion']['id'], $datos['siguiente']['id'] ?? null, $datos['proxima']];
            $vistas = [$vecinas($ver($comite, $medio)), $vecinas($ver($scouter, $lejos)), array_slice($vecinas($ver($scouter)), 1)];
            array_map(fn($id) => $reu($scouter, 'anular_reunion', ['id' => $id]), [$lejos, $medio]);
            return $vistas === [[$reunionId, $medio, $lejos, $reunionId], [$medio, $lejos, null, $reunionId], [$reunionId, $medio, $reunionId]]
                ?: json_encode($vistas);
        });
        prueba('REP-03', 'Fecha que no existe, pasada o mal escrita y lugar demasiado largo → 400', function () use ($reu, $scouter, $enDias) {
            $codigos = array_map(fn($datos) => $reu($scouter, 'guardar_reunion', $datos)['codigo'], [
                [], ['fecha' => '2099-02-31T10:00'], ['fecha' => 'mañana'], ['fecha' => ['x']], ['fecha' => '2020-01-01T10:00'],
                ['fecha' => $enDias(3), 'lugar' => str_repeat('ñ', 151)]]);
            return $codigos === [400, 400, 400, 400, 400, 400] ?: implode(',', $codigos);
        });
        prueba('REP-04', 'Comité no crea, edita ni anula reuniones, ni toca los apartados (403); el tutor, nada', function () use ($reu, $comite, $tutor, $enDias, &$reunionId) {
            $acciones = [['guardar_reunion', ['fecha' => $enDias(3)]], ['guardar_reunion', ['id' => $reunionId, 'fecha' => $enDias(3)]],
                ['anular_reunion', ['id' => $reunionId]], ['guardar_apartado', ['nombre' => 'x']],
                ['ordenar_apartados', ['ids' => []]], ['borrar_apartado', ['id' => 1]]];
            $codigos = array_map(fn($accion) => $reu($comite, ...$accion)['codigo'], $acciones);
            foreach ([...$acciones, ['guardar_punto', ['titulo' => 'x']], ['borrar_punto', ['id' => 1]]] as $accion) {
                $codigos[] = $reu($tutor, ...$accion)['codigo'];
            }
            return array_unique($codigos) === [403] ?: implode(',', $codigos);
        });
        prueba('REP-05', 'Un punto lo cambia su autor o un monitor: comité no edita ni borra el de otro (403), sí el suyo', function () use ($reu, $ver, $comite, $scouter, $marca, &$puntoComite, &$reunionId) {
            $ajeno = array_values(array_filter($ver($comite)['puntos'], fn($punto) => $punto['titulo'] === $marca . 'uno'))[0];
            $codigos = [
                $reu($comite, 'guardar_punto', ['id' => $ajeno['id'], 'titulo' => 'x', 'reunion' => $reunionId])['codigo'],
                $reu($comite, 'borrar_punto', ['id' => $ajeno['id']])['codigo'],
                $reu($comite, 'guardar_punto', ['id' => $puntoComite, 'titulo' => $marca . 'comité 2', 'reunion' => $reunionId])['codigo'],
                $reu($scouter, 'guardar_punto', ['id' => $puntoComite, 'titulo' => $marca . 'comité', 'reunion' => $reunionId])['codigo'],
                $reu($comite, 'guardar_punto', ['titulo' => '  '])['codigo'],
                $reu($comite, 'guardar_punto', ['titulo' => str_repeat('a', 151)])['codigo'],
                $reu($comite, 'guardar_punto', ['titulo' => 'x', 'explicacion' => str_repeat('a', 5001)])['codigo'],
                $reu($comite, 'guardar_punto', ['titulo' => 'x', 'reunion' => 999999])['codigo'],
                $reu($comite, 'guardar_punto', ['titulo' => 'x', 'apartado' => 999999])['codigo'],
            ];
            return $ajeno['puede_editar'] === false && $codigos === [403, 403, 200, 200, 400, 400, 400, 404, 400]
                ?: json_encode([$ajeno, $codigos]);
        });
        prueba('REP-06', 'Apartados: crear con comisión, ordenar y uno de una sola reunión, que no sirve en otra ni en espera (400)', function () use ($reu, $ver, $scouter, $admin, $db, $marca, &$reunionId, &$apartadoId) {
            $apartadoId = (int) ($reu($admin, 'guardar_apartado', ['nombre' => $marca . 'apartado', 'comision' => 'secretaria'])['json']['id'] ?? 0);
            $mala = $reu($admin, 'guardar_apartado', ['nombre' => 'x', 'comision' => 'no_existe'])['codigo'];
            $propio = (int) ($reu($scouter, 'guardar_apartado', ['nombre' => $marca . 'propio', 'reunion' => $reunionId])['json']['id'] ?? 0);
            $ids = array_column(array_filter($ver($scouter)['apartados'], fn($apartado) => $apartado['reunion'] === null), 'id');
            $antes = $ids;
            array_unshift($ids, array_pop($ids));
            $ordenar = $reu($admin, 'ordenar_apartados', ['ids' => $ids])['codigo'];
            $incompleta = $reu($admin, 'ordenar_apartados', ['ids' => [$apartadoId]])['codigo'];
            $despues = array_column($ver($scouter)['apartados'], 'id');
            $reu($admin, 'ordenar_apartados', ['ids' => $antes]);
            $enEspera = $reu($scouter, 'guardar_punto', ['titulo' => 'x', 'apartado' => $propio])['codigo'];
            $dentro = $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'del propio', 'apartado' => $propio, 'reunion' => $reunionId])['codigo'];
            return $apartadoId && $propio && $mala === 400 && $ordenar === 200 && $incompleta === 409 && $despues === [...$ids, $propio]
                && $enEspera === 400 && $dentro === 200
                ?: json_encode([$apartadoId, $propio, $mala, $ordenar, $incompleta, $ids, $despues, $enEspera, $dentro]);
        });
        prueba('REP-07', 'Cambiar o borrar un apartado no altera las reuniones terminadas; sí la abierta', function () use ($reu, $ver, $scouter, $admin, $db, $enDias, $marca, &$reunionId, &$apartadoId) {
            $vieja = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(2)])['json']['id'];
            $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'archivado', 'apartado' => $apartadoId, 'reunion' => $vieja]);
            $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'abierto', 'apartado' => $apartadoId, 'reunion' => $reunionId]);
            $db->exec("UPDATE reuniones SET estado = 'archivada' WHERE id = {$vieja}");
            $nombre = fn(int $id, string $titulo) => array_column($ver($scouter, $id)['puntos'], 'apartado_nombre', 'titulo')[$marca . $titulo] ?? null;
            $reu($admin, 'guardar_apartado', ['id' => $apartadoId, 'nombre' => $marca . 'renombrado']);
            $trasRenombrar = [$nombre($vieja, 'archivado'), $nombre($reunionId, 'abierto')];
            $reu($admin, 'borrar_apartado', ['id' => $apartadoId]);
            $trasBorrar = [$nombre($vieja, 'archivado'), $nombre($reunionId, 'abierto')];
            $punto = $ver($scouter, $vieja)['puntos'][0];
            $cerrada = [$punto['puede_editar'], $reu($scouter, 'borrar_punto', ['id' => $punto['id']])['codigo'],
                $reu($scouter, 'anular_reunion', ['id' => $vieja])['codigo'],
                $reu($scouter, 'guardar_punto', ['titulo' => 'x', 'reunion' => $vieja])['codigo']];
            return $trasRenombrar === [$marca . 'apartado', $marca . 'renombrado'] && $trasBorrar === [$marca . 'apartado', null]
                && $cerrada === [false, 403, 409, 409] ?: json_encode([$trasRenombrar, $trasBorrar, $cerrada], JSON_UNESCAPED_UNICODE);
        });
        prueba('REP-12', 'Los apartados que salen siempre solo los cambia quien gestiona la configuración; quien gestiona las reuniones los quita de una, y sus puntos vuelven al reponerlo', function () use ($reu, $ver, $scouter, $comite, $admin, $rutaReuniones, $db, $enDias, $marca, &$reunionId) {
            $base = (int) $reu($admin, 'guardar_apartado', ['nombre' => $marca . 'base'])['json']['id'];
            $prohibido = [$reu($scouter, 'guardar_apartado', ['nombre' => 'x'])['codigo'], $reu($scouter, 'guardar_apartado', ['id' => $base, 'nombre' => 'x'])['codigo'],
                $reu($scouter, 'borrar_apartado', ['id' => $base])['codigo'], $reu($scouter, 'ordenar_apartados', ['ids' => []])['codigo'],
                $scouter->get($rutaReuniones . 'apartados_base')['codigo'], $reu($comite, 'quitar_apartado', ['id' => $base, 'reunion' => $reunionId])['codigo']];
            $lista = in_array($base, array_column($admin->get($rutaReuniones . 'apartados_base')['json']['apartados'] ?? [], 'id'), true);
            $otra = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(4)])['json']['id'];
            foreach ([$reunionId, $otra] as $id) {
                $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'con base ' . $id, 'apartado' => $base, 'reunion' => $id]);
            }
            $nombre = fn(int $id) => array_column($ver($scouter, $id)['puntos'], 'apartado_nombre', 'titulo')[$marca . 'con base ' . $id] ?? null;
            $quitado = fn(int $id) => array_column($ver($scouter, $id)['apartados'], 'quitado', 'id')[$base];
            $quitar = $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => $otra])['codigo'];
            $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => $otra]);
            $sinEl = [$nombre($otra), $quitado($otra), $nombre($reunionId), $quitado($reunionId)];
            $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => $otra, 'quitar' => false]);
            $repuesto = [$nombre($otra), $quitado($otra)];
            $propio = (int) $reu($scouter, 'guardar_apartado', ['nombre' => $marca . 'propio 2', 'reunion' => $otra])['json']['id'];
            $mal = [$reu($scouter, 'quitar_apartado', ['id' => $propio, 'reunion' => $otra])['codigo'], $reu($scouter, 'quitar_apartado', ['id' => 999999, 'reunion' => $otra])['codigo'],
                $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => 999999])['codigo']];
            // Terminada con el apartado quitado: se queda así aunque después cambie.
            $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => $otra]);
            $db->exec("UPDATE reuniones SET estado = 'archivada' WHERE id = {$otra}");
            $mal[] = $reu($scouter, 'quitar_apartado', ['id' => $base, 'reunion' => $otra, 'quitar' => false])['codigo'];
            $reu($admin, 'guardar_apartado', ['id' => $base, 'nombre' => $marca . 'base 2']);
            $final = [$nombre($otra), $nombre($reunionId)];
            $reu($admin, 'borrar_apartado', ['id' => $base]);
            return $prohibido === array_fill(0, 6, 403) && $lista && $quitar === 200 && $sinEl === [null, true, $marca . 'base', false]
                && $repuesto === [$marca . 'base', false] && $mal === [404, 404, 404, 409] && $final === [null, $marca . 'base 2']
                ?: json_encode([$prohibido, $lista, $quitar, $sinEl, $repuesto, $mal, $final], JSON_UNESCAPED_UNICODE);
        });
        prueba('REP-08', 'Recorrido de todas las acciones como comité: nada de los puntos pedagógicos, en espera ni en la reunión', function () use ($reu, $ver, $comite, $scouter, $rutaReuniones, $marca, &$reunionId) {
            $secreto = 'SecretoPedagogico63';
            $ids = [];
            foreach ([null, $reunionId] as $destino) {
                $ids[] = (int) $reu($scouter, 'guardar_punto', ['titulo' => $secreto, 'explicacion' => $secreto, 'pedagogico' => true, 'reunion' => $destino])['json']['id'];
                $reu($scouter, 'responder_punto', ['id' => end($ids), 'texto' => $secreto]);
            }
            if (count(array_keys(array_column([...$ver($scouter)['puntos'], ...$ver($scouter)['espera']], 'titulo'), $secreto)) !== 2) {
                return 'el monitor no los ve';
            }
            foreach (ControladorReuniones::ACCIONES as $accion => $definicion) {
                foreach ($ids as $id) {
                    $respuesta = $definicion['metodo'] === 'GET'
                        ? $comite->get($rutaReuniones . $accion . ($accion === 'reunion' ? '&id=' . $reunionId : ''))
                        : $reu($comite, $accion, ['id' => $id, 'titulo' => 'x', 'reunion' => $reunionId]);
                    if (str_contains(json_encode($respuesta), $secreto)) {
                        return "{$accion} lo enseña";
                    }
                    // Por su identificador, lo mismo que si no existiera.
                    if (str_ends_with($accion, '_punto')) {
                        $falso = $reu($comite, $accion, ['id' => 999999, 'titulo' => 'x', 'reunion' => $reunionId]);
                        $esperado = $definicion['permisos'] === ['reuniones.gestionar'] ? 403 : 404;
                        if ($respuesta['codigo'] !== $esperado || $respuesta['json'] !== $falso['json']) {
                            return "{$accion}: {$respuesta['codigo']}";
                        }
                    }
                }
            }
            $crear = $reu($comite, 'guardar_punto', ['titulo' => 'x', 'pedagogico' => true])['codigo'];
            return $crear === 403 && str_contains(json_encode($comite->get($rutaReuniones . 'reunion')), $secreto) === false ?: "crear {$crear}";
        });
        prueba('REP-09', 'Anular la reunión devuelve sus puntos a la espera, también los de un apartado propio, y se va del calendario', function () use ($reu, $ver, $titulos, $scouter, $comite, $rutaReuniones, $marca, &$reunionId) {
            $calendario = fn() => array_column($comite->get($rutaReuniones . 'calendario')['json']['reuniones'] ?? [], 'id');
            $antes = $calendario();
            $puntos = $titulos($ver($scouter, $reunionId)['puntos']);
            $anular = $reu($scouter, 'anular_reunion', ['id' => $reunionId])['codigo'];
            $espera = $titulos($ver($scouter)['espera']);
            return in_array($reunionId, $antes, true) && $anular === 200 && !in_array($reunionId, $calendario(), true)
                && in_array($marca . 'del propio', $espera, true) && !array_diff($puntos, $espera)
                && $scouter->get($rutaReuniones . 'reunion&id=' . $reunionId)['codigo'] === 404
                ?: json_encode([$antes, $anular, $puntos, $espera], JSON_UNESCAPED_UNICODE);
        });
        echo "\nReuniones: respuestas y asistencia (E-64)\n";
        $reunionId = (int) ($reu($scouter, 'guardar_reunion', ['fecha' => $enDias(6)])['json']['id'] ?? 0);
        $puntoId = (int) ($reu($scouter, 'guardar_punto', ['titulo' => $marca . 'con respuestas', 'reunion' => $reunionId])['json']['id'] ?? 0);
        $respuestasDe = fn(ClienteHttp $cliente, int $id) => array_column(
            [...$ver($cliente, $reunionId)['puntos'], ...$ver($cliente, $reunionId)['espera']], 'respuestas', 'id')[$id] ?? null;
        prueba('RES-01', 'Una respuesta por persona, con su nombre: responder otra vez la cambia, vacía la quita y la ven todos', function () use ($reu, $scouter, $comite, $respuestasDe, $puntoId) {
            $codigos = [$reu($scouter, 'responder_punto', ['id' => $puntoId, 'texto' => 'Del monitor'])['codigo'],
                $reu($comite, 'responder_punto', ['id' => $puntoId, 'texto' => 'Primera'])['codigo'],
                $reu($comite, 'responder_punto', ['id' => $puntoId, 'texto' => " Segunda\nlínea "])['codigo']];
            $paraMonitor = $respuestasDe($scouter, $puntoId);
            $paraComite = $respuestasDe($comite, $puntoId);
            $codigos[] = $reu($comite, 'responder_punto', ['id' => $puntoId, 'texto' => '  '])['codigo'];
            $quitada = $respuestasDe($comite, $puntoId);
            return $codigos === [200, 200, 200, 200] && array_column($paraMonitor, 'texto') === ['Del monitor', "Segunda\nlínea"]
                && array_column($paraMonitor, 'propia') === [true, false] && array_column($paraComite, 'propia') === [false, true]
                && $paraMonitor[0]['nombre'] !== '' && !isset($paraMonitor[0]['id_usuario']) && count($quitada) === 1
                ?: json_encode([$codigos, $paraMonitor, $paraComite, $quitada], JSON_UNESCAPED_UNICODE);
        });
        prueba('RES-02', 'También se responde a un punto en espera, y la respuesta va con él al entrar en una reunión', function () use ($reu, $comite, $scouter, $respuestasDe, $marca, $reunionId) {
            $id = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'espera con respuesta'])['json']['id'];
            $codigo = $reu($comite, 'responder_punto', ['id' => $id, 'texto' => 'Desde la espera'])['codigo'];
            $reu($scouter, 'guardar_punto', ['id' => $id, 'titulo' => $marca . 'espera con respuesta', 'reunion' => $reunionId]);
            $textos = array_column($respuestasDe($scouter, $id) ?? [], 'texto');
            return $codigo === 200 && $textos === ['Desde la espera'] ?: json_encode([$codigo, $textos]);
        });
        prueba('RES-03', 'Comité no responde a un punto pedagógico ni con su identificador (404); demasiado larga o que no es texto → 400', function () use ($reu, $comite, $scouter, $db, $marca, $reunionId, $puntoId) {
            $id = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'pedagógico', 'pedagogico' => true, 'reunion' => $reunionId])['json']['id'];
            $oculto = $reu($comite, 'responder_punto', ['id' => $id, 'texto' => 'x']);
            $falso = $reu($comite, 'responder_punto', ['id' => 999999, 'texto' => 'x']);
            $codigos = [$reu($comite, 'responder_punto', ['id' => $puntoId, 'texto' => str_repeat('a', 2001)])['codigo'],
                $reu($comite, 'responder_punto', ['id' => $puntoId, 'texto' => ['x']])['codigo']];
            $guardadas = (int) $db->query("SELECT COUNT(*) FROM reuniones_respuestas WHERE id_punto = {$id}")->fetchColumn();
            return $oculto['codigo'] === 404 && $oculto['json'] === $falso['json'] && $codigos === [400, 400] && $guardadas === 0
                ?: json_encode([$oculto, $falso, $codigos, $guardadas]);
        });
        prueba('RES-04', 'Avisar de si se irá: sí, no y quitarlo; lo ven todos con el nombre; el tutor no puede (403)', function () use ($reu, $ver, $scouter, $comite, $tutor, $reunionId) {
            $avisar = fn($cliente, $ira) => $reu($cliente, 'avisar_asistencia', ['id' => $reunionId, 'ira' => $ira])['codigo'];
            $codigos = [$avisar($scouter, true), $avisar($comite, true), $avisar($comite, false), $avisar($comite, 'sí'), $avisar($tutor, true)];
            $lista = $ver($comite, $reunionId)['asistencia'];
            usort($lista, fn($a, $b) => $a['propio'] <=> $b['propio']);
            $avisar($comite, null);
            $despues = $ver($comite, $reunionId)['asistencia'];
            return $codigos === [200, 200, 200, 400, 403] && array_column($lista, 'ira') === [true, false]
                && array_column($lista, 'propio') === [false, true] && $lista[0]['nombre'] !== '' && count($despues) === 1
                ?: json_encode([$codigos, $lista, $despues], JSON_UNESCAPED_UNICODE);
        });
        prueba('RES-05', 'Cuando la reunión empieza ya no se responde ni se avisa (409), y lo escrito se sigue viendo', function () use ($reu, $ver, $scouter, $db, $respuestasDe, $reunionId, $puntoId) {
            $reu($scouter, 'iniciar_reunion', ['id' => $reunionId]);
            $codigos = [$reu($scouter, 'responder_punto', ['id' => $puntoId, 'texto' => 'tarde'])['codigo'],
                $reu($scouter, 'responder_punto', ['id' => $puntoId, 'texto' => ''])['codigo'],
                $reu($scouter, 'avisar_asistencia', ['id' => $reunionId, 'ira' => false])['codigo']];
            $textos = array_column($respuestasDe($scouter, $puntoId), 'texto');
            $puede = array_column($ver($scouter, $reunionId)['puntos'], 'puede_responder', 'id')[$puntoId];
            $db->exec("UPDATE reuniones SET estado = 'abierta' WHERE id = {$reunionId}");
            return $codigos === [409, 409, 409] && $textos === ['Del monitor'] && $puede === false ?: json_encode([$codigos, $textos, $puede]);
        });
        $reu($scouter, 'anular_reunion', ['id' => $reunionId]);
        echo "\nReuniones: en curso (E-65)\n";
        crearUsuario($db, 'encursomonitor', 'scouter', '699000065');
        crearUsuario($db, 'encursoactas', ['comite', 'actas'], '699000066');
        [$otro, $actas] = array_map(function ($nombre) use ($base) {
            $cliente = new ClienteHttp($base);
            $cliente->iniciarSesion($nombre . DOMINIO_PRUEBAS);
            return $cliente;
        }, ['encursomonitor', 'encursoactas']);
        $curso = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(7)])['json']['id'];
        $siguiente = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(14)])['json']['id'];
        $tercera = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(21)])['json']['id'];
        // Los que ya estaban en espera han entrado en la primera: se apartan para empezar limpio.
        $db->exec("DELETE FROM reuniones_pasos WHERE id_reunion = {$curso}");
        $nuevo = fn(string $titulo, array $mas = []) => (int) $reu($scouter, 'guardar_punto',
            ['titulo' => $marca . $titulo, 'reunion' => $curso] + $mas)['json']['id'];
        [$pA, $pB, $pC] = [$nuevo('A', ['explicacion' => 'al empezar']), $nuevo('B'), $nuevo('C')];
        $pPed = (int) $reu($scouter, 'guardar_punto', ['titulo' => 'SecretoPedagogico63', 'pedagogico' => true, 'reunion' => $curso])['json']['id'];
        $reu($comite, 'responder_punto', ['id' => $pA, 'texto' => 'previa']);
        $punto = fn(ClienteHttp $cliente, int $reunion, int $id) => array_column($ver($cliente, $reunion)['puntos'], null, 'id')[$id] ?? null;
        $version = fn(ClienteHttp $cliente) => $cliente->get($rutaReuniones . 'cambios&id=' . $curso)['json']['version'];
        prueba('CUR-01', 'Empezar: solo un monitor (403), solo una a la vez (409); quien empieza es el encargado y cuenta como asistente', function () use ($reu, $ver, $scouter, $comite, $curso, $siguiente) {
            $codigos = [$reu($comite, 'iniciar_reunion', ['id' => $curso])['codigo'], $reu($scouter, 'iniciar_reunion', ['id' => $curso])['codigo'],
                $reu($scouter, 'iniciar_reunion', ['id' => $siguiente])['codigo'], $reu($scouter, 'iniciar_reunion', ['id' => $curso])['codigo'],
                $reu($scouter, 'anular_reunion', ['id' => $curso])['codigo']];
            $datos = $ver($scouter);
            return $codigos === [403, 200, 409, 409, 409] && $datos['reunion']['id'] === $curso && $datos['yo']['encargado']
                && $datos['asistencia'][0]['asistio'] === true ?: json_encode([$codigos, $datos['reunion'], $datos['yo']]);
        });
        prueba('CUR-02', 'Nunca dos encargados: relevar hay que pedirlo (409), el anterior pasa a participar y comité no puede (403)', function () use ($reu, $ver, $scouter, $otro, $comite, $db, $curso) {
            $entrar = fn($cliente, $papel, $mas = []) => $reu($cliente, 'entrar', ['id' => $curso, 'papel' => $papel] + $mas)['codigo'];
            $codigos = [$entrar($comite, 'encargado', ['relevar' => true]), $entrar($otro, 'encargado'), $entrar($otro, 'encargado', ['relevar' => true]),
                $entrar($comite, 'inventado'), $reu($scouter, 'terminar_reunion', ['id' => $curso])['codigo']];
            $papeles = [$ver($scouter, $curso)['yo'], $ver($otro, $curso)['yo']['encargado']];
            $vuelta = $entrar($scouter, 'encargado', ['relevar' => true]);
            return $codigos === [403, 409, 200, 400, 403] && $papeles[0]['encargado'] === false && $papeles[0]['papel'] === 'participante'
                && $papeles[1] === true && $vuelta === 200 ?: json_encode([$codigos, $papeles, $vuelta]);
        });
        prueba('CUR-03', 'Entrar cuenta como asistencia y para mirar no hay que entrar (400); el encargado la corrige, también de quien no ha entrado; nadie más', function () use ($reu, $ver, $scouter, $otro, $comite, $curso, $rutaReuniones) {
            $asisten = fn() => count(array_filter($ver($scouter, $curso)['asistencia'], fn($persona) => $persona['asistio']));
            $cuentas = [$asisten()];
            $entrar = [];
            foreach (['mirando', 'participante'] as $papel) {
                $entrar[] = $reu($comite, 'entrar', ['id' => $curso, 'papel' => $papel])['codigo'];
                $cuentas[] = $asisten();
            }
            $personas = $scouter->get($rutaReuniones . 'personas&id=' . $curso)['json']['personas'];
            $falta = array_values(array_filter($personas, fn($persona) => !$persona['asistio']))[0]['id'];
            $corregir = fn($cliente, $id) => $reu($cliente, 'corregir_asistencia', ['id' => $curso, 'usuario' => $id, 'asistio' => true])['codigo'];
            $codigos = [$corregir($scouter, $falta), $corregir($otro, $falta), $corregir($comite, $falta), $corregir($scouter, 999999)];
            $cuentas[] = $asisten();
            return $cuentas === [2, 2, 3, 4] && $codigos === [200, 403, 403, 400] && $entrar === [400, 200]
                ?: json_encode([$cuentas, $codigos, $entrar]);
        });
        prueba('CUR-04', 'Tachar y destachar, solo el encargado; un punto improvisado solo lo añade quien participa', function () use ($reu, $punto, $scouter, $otro, $actas, $comite, $curso, $marca, $pB) {
            $tachar = fn($cliente, $si) => $reu($cliente, 'tachar_punto', ['id' => $pB, 'reunion' => $curso, 'tachado' => $si])['codigo'];
            $codigos = [$tachar($otro, true), $tachar($comite, true), $tachar($scouter, true)];
            $estados = [$punto($comite, $curso, $pB)['tachado']];
            $codigos[] = $tachar($scouter, false);
            $estados[] = $punto($comite, $curso, $pB)['tachado'];
            $tachar($scouter, true);
            $improvisar = fn($cliente) => $reu($cliente, 'guardar_punto', ['titulo' => $marca . 'improvisado', 'reunion' => $curso]);
            $codigos[] = $improvisar($actas)['codigo'];
            $creado = $improvisar($comite);
            $visto = $punto($comite, $curso, (int) $creado['json']['id']);
            $codigos[] = $reu($comite, 'borrar_punto', ['id' => $visto['id']])['codigo'];
            $codigos[] = $reu($scouter, 'borrar_punto', ['id' => $pB])['codigo'];
            return $codigos === [403, 403, 200, 200, 403, 200, 409] && $estados === [true, false] && $visto['improvisado'] && $visto['puede_borrar']
                ?: json_encode([$codigos, $estados, $visto]);
        });
        prueba('CUR-05', 'Acta: el encargado mientras no la tome nadie; un monitor, mientras no esté Actas; nunca quien solo participa', function () use ($reu, $ver, $scouter, $otro, $actas, $comite, $curso, $pA) {
            $escribir = fn($cliente, $texto, $revision) => $reu($cliente, 'guardar_texto_punto',
                ['id' => $pA, 'reunion' => $curso, 'campo' => 'conclusion', 'texto' => $texto, 'revision' => $revision])['codigo'];
            $entrar = fn($cliente, $papel) => $reu($cliente, 'entrar', ['id' => $curso, 'papel' => $papel])['codigo'];
            $codigos = [$escribir($scouter, 'uno', 0), $escribir($comite, 'no', 1), $entrar($comite, 'acta'), $entrar($otro, 'acta'),
                $escribir($scouter, 'no', 1), $escribir($otro, 'dos', 1), $entrar($otro, 'participante'), $entrar($actas, 'acta'),
                $entrar($otro, 'acta'), $escribir($actas, 'tres', 2)];
            return $codigos === [200, 403, 403, 200, 403, 200, 200, 200, 403, 200] ?: json_encode($codigos);
        });
        prueba('CUR-06', 'Dos personas cambian el mismo texto: el segundo no se guarda y recibe el del primero (409); repetir lo mismo no molesta', function () use ($reu, $punto, $admin, $actas, $comite, $curso, $pA) {
            $reu($admin, 'entrar', ['id' => $curso, 'papel' => 'acta']);
            $escribir = fn($cliente, $texto, $revision) => $reu($cliente, 'guardar_texto_punto',
                ['id' => $pA, 'reunion' => $curso, 'campo' => 'acta', 'texto' => $texto, 'revision' => $revision]);
            $primero = $escribir($actas, "De Actas\nlínea", 0);
            $segundo = $escribir($admin, 'Del administrador', 0);
            $igual = $escribir($admin, "De Actas\nlínea", 0);
            $junto = $escribir($admin, "De Actas\nlínea\n\nDel administrador", $segundo['json']['actual']['revision'] ?? -1);
            $largo = $escribir($admin, str_repeat('a', 10001), 2)['codigo'];
            $malo = $reu($admin, 'guardar_texto_punto', ['id' => $pA, 'reunion' => $curso, 'campo' => 'titulo', 'texto' => 'x', 'revision' => 0])['codigo'];
            return $primero['json'] === ['revision' => 1] && $segundo['codigo'] === 409
                && $segundo['json']['actual'] === ['texto' => "De Actas\nlínea", 'revision' => 1]
                && $igual['json'] === ['revision' => 1] && $junto['json'] === ['revision' => 2] && $largo === 400 && $malo === 400
                && $punto($comite, $curso, $pA)['acta'] === "De Actas\nlínea\n\nDel administrador"
                ?: json_encode([$primero, $segundo, $igual, $junto, $largo, $malo], JSON_UNESCAPED_UNICODE);
        });
        // E-72: solo se pueden probar enteras si el servidor web y estas pruebas tienen la misma
        // INGERIAR_DIRECTO_CLAVE e INGERIAR_DIRECTO_AVISOS=127.0.0.1:<puerto libre>.
        $conDirecto = Directo::activo();
        $interna = fn(string $uso, array $datos) => (new ClienteHttp($base))->post('/api/reuniones-directo.php',
            $conDirecto ? Directo::firmar($uso, $datos) : 'x.y');
        prueba('VIV-01', 'El pase para el directo dice quién es, si ve lo pedagógico y quién escribe; sin permiso, 403; sin clave, no hay directo', function () use ($scouter, $comite, $curso, $siguiente, $rutaReuniones, $conDirecto, $db, $tutor) {
            $pase = fn($cliente, $id) => $cliente->get($rutaReuniones . 'directo&id=' . $id);
            $del = fn($cliente, $id) => Directo::abrir('pase', $pase($cliente, $id)['json']['pase'] ?? '');
            $sinPermiso = $pase($tutor, $curso)['codigo'];
            if (!$conDirecto) {
                return $sinPermiso === 403 && $pase($scouter, $curso)['json'] === ['activo' => false];
            }
            [$monitor, $delComite, $abierta] = [$del($scouter, $curso), $del($comite, $curso), $del($scouter, $siguiente)];
            $toman = array_map('intval', $db->query("SELECT id_usuario FROM reuniones_asistencia WHERE id_reunion = {$curso} AND papel = 'acta'")->fetchAll(PDO::FETCH_COLUMN));
            $escriben = $monitor['escriben'];
            sort($toman);
            sort($escriben);
            return $sinPermiso === 403 && $monitor['ver'] === true && $delComite['ver'] === false && $escriben === $toman && count($toman) === 2
                && $monitor['reunion'] === $curso && $abierta['escriben'] === [] ?: json_encode([$sinPermiso, $monitor, $delComite, $abierta, $toman]);
        });
        prueba('VIV-02', 'La ruta interna no contesta sin la firma de su tipo (403); lo pedagógico, 404 sin permiso; guarda y avisa de lo que ha cambiado (409)', function () use ($interna, $conDirecto, $curso, $pA, $pPed, $base, $punto, $comite) {
            $sin = [(new ClienteHttp($base))->get('/api/reuniones-directo.php')['codigo'], (new ClienteHttp($base))->post('/api/reuniones-directo.php', 'x.y')['codigo']];
            if (!$conDirecto) {
                return $sin === [403, 403];
            }
            $pide = ['accion' => 'punto', 'reunion' => $curso];
            $sin[] = $interna('pase', $pide + ['punto' => $pA, 'ver' => true])['codigo'];
            $sin[] = $interna('php', $pide + ['punto' => $pA, 'ver' => true, 'hora' => time() - 120])['codigo'];
            $codigos = [$interna('php', $pide + ['punto' => $pPed, 'ver' => false])['codigo'], $interna('php', $pide + ['punto' => $pPed, 'ver' => true])['codigo'],
                $interna('php', ['accion' => 'punto', 'reunion' => null, 'punto' => $pPed, 'ver' => false])['codigo']];
            $leido = $interna('php', $pide + ['punto' => $pA, 'ver' => false])['json'];
            $guardar = fn($texto, $revision) => $interna('php', ['accion' => 'guardar', 'punto' => $pA, 'reunion' => $curso, 'campo' => 'conclusion',
                'texto' => $texto, 'revision' => $revision]);
            $bien = $guardar('😀 en directo', $leido['conclusion_revision']);
            $mal = $guardar('otro', $leido['conclusion_revision']);
            return $sin === [403, 403, 403, 403] && $codigos === [404, 200, 404] && $leido['pedagogico'] === false && $bien['codigo'] === 200
                && $mal['codigo'] === 409 && $mal['json']['actual']['texto'] === '😀 en directo'
                && $punto($comite, $curso, $pA)['conclusion'] === '😀 en directo' ?: json_encode([$sin, $codigos, $leido, $bien, $mal]);
        });
        prueba('VIV-03', 'Cada cambio avisa al servidor en directo después de guardarse: qué versión sube, si solo es texto y si cambia quién ve un punto', function () use ($conDirecto, $reu, $scouter, $admin, $curso, $pA, $pPed, $pC) {
            $escucha = $conDirecto ? @stream_socket_server('tcp://' . variableEntorno('INGERIAR_DIRECTO_AVISOS')) : false;
            if (!$escucha) {
                return !$conDirecto ?: 'no se puede escuchar en INGERIAR_DIRECTO_AVISOS';
            }
            // PHP no espera la respuesta más de medio segundo: el aviso se lee después.
            $aviso = function (callable $accion) use ($escucha): array {
                $codigo = $accion()['codigo'];
                $conexion = @stream_socket_accept($escucha, 2);
                if (!$conexion) {
                    return ['codigo' => "{$codigo} sin aviso", 'version' => 0, 'version_comun' => 0];
                }
                $datos = Directo::abrir('aviso', trim((string) fgets($conexion)));
                fclose($conexion);
                return $datos + ['codigo' => $codigo];
            };
            $comun = $aviso(fn() => $reu($scouter, 'tachar_punto', ['id' => $pC, 'reunion' => $curso, 'tachado' => false]));
            $oculto = $aviso(fn() => $reu($scouter, 'tachar_punto', ['id' => $pPed, 'reunion' => $curso, 'tachado' => false]));
            $texto = $aviso(fn() => $reu($admin, 'guardar_texto_punto', ['id' => $pC, 'reunion' => $curso, 'campo' => 'acta', 'texto' => 'x', 'revision' => 0]));
            fclose($escucha);
            return array_column([$comun, $oculto, $texto], 'codigo') === [200, 200, 200]
                && $oculto['version'] === $comun['version'] + 1 && $oculto['version_comun'] === $comun['version_comun']
                && !$comun['solo_texto'] && $texto['solo_texto'] && $texto['textos'] === [[$pC, 'acta']] && $comun['reiniciar'] === []
                && $texto['version_comun'] === $comun['version_comun'] + 1 && $texto['estado'] === 'en_curso' ?: json_encode([$comun, $oculto, $texto]);
        });
        prueba('CUR-07', 'Título y explicación: con una revisión vieja no se guarda y se devuelve lo que hay (409)', function () use ($reu, $scouter, $curso, $marca, $pC) {
            $guardar = fn($explicacion, $revision) => $reu($scouter, 'guardar_punto', ['id' => $pC, 'titulo' => $marca . 'C',
                'explicacion' => $explicacion, 'reunion' => $curso, 'revision' => $revision]);
            $codigos = [$guardar('una', 0)['codigo'], ($viejo = $guardar('otra', 0))['codigo'], $guardar('otra', 1)['codigo']];
            return $codigos === [200, 409, 200] && $viejo['json']['actual'] === ['titulo' => $marca . 'C', 'explicacion' => 'una', 'revision' => 1]
                ?: json_encode([$codigos, $viejo], JSON_UNESCAPED_UNICODE);
        });
        prueba('CUR-08', 'Lo pedagógico en curso no le llega a comité, ni en la versión: el acta, tachar y mover solo cambian la de los monitores', function () use ($reu, $version, $scouter, $admin, $actas, $comite, $curso, $pPed, $rutaReuniones) {
            $antes = [$version($scouter), $version($comite)];
            $codigos = [$reu($admin, 'guardar_texto_punto', ['id' => $pPed, 'reunion' => $curso, 'campo' => 'acta', 'texto' => 'SecretoPedagogico63', 'revision' => 0])['codigo'],
                $reu($scouter, 'tachar_punto', ['id' => $pPed, 'reunion' => $curso])['codigo'],
                $reu($scouter, 'tachar_punto', ['id' => $pPed, 'reunion' => $curso, 'tachado' => false])['codigo'],
                $reu($scouter, 'mover_punto', ['id' => $pPed, 'reunion' => $curso])['codigo'],
                $reu($scouter, 'mover_punto', ['id' => $pPed, 'reunion' => $curso, 'mover' => false])['codigo']];
            $despues = [$version($scouter), $version($comite)];
            $oculto = $reu($actas, 'guardar_texto_punto', ['id' => $pPed, 'reunion' => $curso, 'campo' => 'acta', 'texto' => 'x', 'revision' => 1]);
            $falso = $reu($actas, 'guardar_texto_punto', ['id' => 999999, 'reunion' => $curso, 'campo' => 'acta', 'texto' => 'x', 'revision' => 1]);
            $descubrir = $reu($scouter, 'guardar_punto', ['id' => $pPed, 'titulo' => 'SecretoPedagogico63', 'pedagogico' => false, 'reunion' => $curso])['codigo'];
            $visto = json_encode([$comite->get($rutaReuniones . 'reunion'), $actas->get($rutaReuniones . 'reunion')]);
            return $codigos === [200, 200, 200, 200, 200] && $despues[0] === $antes[0] + 5 && $despues[1] === $antes[1]
                && $oculto['codigo'] === 404 && $oculto['json'] === $falso['json'] && $descubrir === 409 && !str_contains($visto, 'Secreto')
                ?: json_encode([$codigos, $antes, $despues, $oculto, $descubrir]);
        });
        prueba('CUR-09', 'Mover a la próxima y devolver; al moverlo se queda aquí con lo que tenía, aunque después se edite', function () use ($reu, $ver, $punto, $scouter, $comite, $curso, $siguiente, $marca, $pA) {
            $mover = fn($si) => $reu($scouter, 'mover_punto', ['id' => $pA, 'reunion' => $curso, 'mover' => $si])['codigo'];
            $codigos = [$mover(true), $mover(false)];
            $devuelto = [$punto($scouter, $curso, $pA)['movido'], $punto($scouter, $siguiente, $pA)];
            $codigos[] = $mover(true);
            $codigos[] = $reu($scouter, 'guardar_punto', ['id' => $pA, 'titulo' => $marca . 'A cambiado', 'explicacion' => 'después', 'reunion' => $siguiente])['codigo'];
            $codigos[] = $reu($comite, 'responder_punto', ['id' => $pA, 'texto' => 'cambiada después'])['codigo'];
            $codigos[] = $reu($scouter, 'borrar_punto', ['id' => $pA])['codigo'];
            [$aqui, $alli] = [$punto($scouter, $curso, $pA), $punto($scouter, $siguiente, $pA)];
            return $codigos === [200, 200, 200, 200, 200, 409] && $devuelto === [false, null]
                && [$aqui['titulo'], $aqui['explicacion'], $aqui['movido'], $aqui['respuestas'][0]['texto']] === [$marca . 'A', 'al empezar', true, 'previa']
                && [$alli['titulo'], $alli['movido'], $alli['acta'], $alli['respuestas'][0]['texto']] === [$marca . 'A cambiado', false, null, 'cambiada después']
                ?: json_encode([$codigos, $devuelto, $aqui, $alli], JSON_UNESCAPED_UNICODE);
        });
        prueba('CUR-10', 'Terminar: solo el encargado; los puntos sin tachar pasan a la próxima, los tachados se quedan y quien la llevaba ya no cambia nada', function () use ($reu, $ver, $punto, $scouter, $otro, $admin, $curso, $siguiente, $pA, $pB, $pC, $db) {
            $codigos = [$reu($otro, 'terminar_reunion', ['id' => $curso])['codigo'], $reu($scouter, 'terminar_reunion', ['id' => $curso, 'mover' => true])['codigo'],
                $reu($scouter, 'tachar_punto', ['id' => $pB, 'reunion' => $curso, 'tachado' => false])['codigo'],
                $reu($scouter, 'guardar_texto_punto', ['id' => $pB, 'reunion' => $curso, 'campo' => 'acta', 'texto' => 'tarde', 'revision' => 0])['codigo'],
                $reu($scouter, 'entrar', ['id' => $curso, 'papel' => 'participante'])['codigo']];
            $estado = $ver($scouter, $curso)['reunion']['estado'];
            $sitios = [$punto($scouter, $curso, $pC)['movido'], $punto($scouter, $siguiente, $pC)['movido'], $punto($scouter, $curso, $pB)['movido'], $punto($scouter, $siguiente, $pB)];
            return $codigos === [403, 200, 409, 403, 409] && $estado === 'por_revisar' && $sitios === [true, false, false, null]
                && $ver($scouter)['reunion']['id'] !== $curso ?: json_encode([$codigos, $estado, $sitios]);
        });
        prueba('CUR-11', 'Un punto movido dos veces conserva sus respuestas y enseña todas sus reuniones; sin próxima, vuelve a la espera', function () use ($reu, $ver, $punto, $scouter, $curso, $siguiente, $tercera, $pA) {
            $reu($scouter, 'iniciar_reunion', ['id' => $siguiente]);
            $reu($scouter, 'mover_punto', ['id' => $pA, 'reunion' => $siguiente]);
            $visto = $punto($scouter, $tercera, $pA);
            $recorrido = array_column($visto['recorrido'], 'id');
            $respuesta = $visto['respuestas'][0]['texto'] ?? null;
            $reu($scouter, 'anular_reunion', ['id' => $tercera]);
            $reu($scouter, 'terminar_reunion', ['id' => $siguiente]);
            $espera = array_column($ver($scouter)['espera'], null, 'id');
            return $recorrido === [$curso, $siguiente, $tercera] && $respuesta === 'cambiada después' && isset($espera[$pA])
                && array_column($espera[$pA]['recorrido'], 'movido') === [true, true] ?: json_encode([$recorrido, $respuesta, array_keys($espera)]);
        });
        echo "\nReuniones: tareas (E-66)\n";
        $db->exec("DELETE FROM reuniones WHERE estado IN ('abierta', 'en_curso')");
        $crear = fn(int $dias) => (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias($dias)])['json']['id'];
        [$t1, $t8, $t14] = [$crear(1), $crear(8), $crear(14)];
        $idDe = fn(string $nombre) => (int) $db->query("SELECT id FROM usuarios WHERE email = '{$nombre}" . DOMINIO_PRUEBAS . "'")->fetchColumn();
        [$idOtro, $idActas] = [$idDe('encursomonitor'), $idDe('encursoactas')];
        $enT1 = fn(string $titulo, bool $ped = false) => (int) $reu($scouter, 'guardar_punto',
            ['titulo' => $titulo, 'reunion' => $t1, 'pedagogico' => $ped])['json']['id'];
        [$pt, $ptPed] = [$enT1($marca . 'tareas'), $enT1('SecretoPedagogico63', true)];
        $reu($scouter, 'iniciar_reunion', ['id' => $t1]);
        $tarea = fn(ClienteHttp $cliente, array $mas) => $reu($cliente, 'guardar_tarea',
            $mas + ['punto' => $pt, 'reunion' => $t1, 'texto' => 'Tarea de prueba', 'personas' => [$idOtro]]);
        $porRevisar = fn(ClienteHttp $cliente, ?int $id = null) => array_column(array_column($ver($cliente, $id)['tareas'], 'tarea'), null, 'id');
        // El punto en el que se revisa esa tarea.
        $deTarea = fn(ClienteHttp $cliente, ?int $id, int $idTarea) => array_values(array_filter($ver($cliente, $id)['tareas'],
            fn($punto) => $punto['tarea']['id'] === $idTarea))[0] ?? null;
        $mias = fn(ClienteHttp $cliente) => array_column($cliente->get($rutaReuniones . 'mis_tareas')['json']['tareas'] ?? [], null, 'id');
        [$tFecha, $tCargo, $tPed, $tHecha, $tProxima, $tSigue] = [0, 0, 0, 0, 0, 0];
        prueba('TAR-01', 'Solo el encargado o quien toma el acta crea tareas (403); texto, destinatarios y fecha se validan (400)', function () use ($tarea, $reu, $scouter, $otro, $tutor, $actas, $idOtro, $idActas, $enDias, $pt, &$tFecha) {
            $codigos = [$tarea($otro, [])['codigo'], $tarea($tutor, [])['codigo'], $tarea($scouter, ['texto' => ' '])['codigo'],
                $tarea($scouter, ['texto' => str_repeat('ñ', 501)])['codigo'], $tarea($scouter, ['personas' => []])['codigo'],
                $tarea($scouter, ['personas' => [999999]])['codigo'], $tarea($scouter, ['personas' => [], 'cargos' => ['tutor']])['codigo'],
                $tarea($scouter, ['personas' => 'x', 'cargos' => [['x']]])['codigo'], $tarea($scouter, ['fecha' => '2020-01-01'])['codigo'],
                $tarea($scouter, ['fecha' => '2099-02-31'])['codigo'], $tarea($scouter, ['punto' => 999999])['codigo']];
            $bien = $tarea($scouter, ['fecha' => substr($enDias(10), 0, 10), 'personas' => [$idOtro, (string) $idOtro, $idActas]]);
            $tFecha = (int) ($bien['json']['id'] ?? 0);
            return $codigos === [403, 403, 400, 400, 400, 400, 400, 400, 400, 400, 404] && $bien['codigo'] === 200 ?: json_encode([$codigos, $bien]);
        });
        prueba('TAR-02', 'Se editan y se borran en la reunión en la que se crean; el punto con tareas no se borra', function () use ($tarea, $reu, $punto, $scouter, $otro, $idOtro, $idActas, $t1, $pt, $tFecha, $enDias) {
            $borrar = (int) $tarea($scouter, [])['json']['id'];
            $codigos = [$tarea($scouter, ['id' => $tFecha, 'texto' => 'Cambiada', 'fecha' => substr($enDias(10), 0, 10)])['codigo'],
                $reu($otro, 'borrar_tarea', ['id' => $borrar])['codigo'], $reu($scouter, 'borrar_tarea', ['id' => $borrar])['codigo'],
                $reu($scouter, 'borrar_tarea', ['id' => $borrar])['codigo'], $reu($scouter, 'borrar_punto', ['id' => $pt])['codigo']];
            $visto = $punto($scouter, $t1, $pt);
            return $codigos === [200, 403, 200, 404, 409] && count($visto['tareas']) === 1 && $visto['tareas'][0]['texto'] === 'Cambiada'
                && $visto['tareas'][0]['personas'] === [$idOtro] && $visto['tareas'][0]['puede_editar'] === true
                && $visto['puede_borrar'] === false ?: json_encode([$codigos, $visto]);
        });
        prueba('TAR-03', 'La de un cargo la ven todos los que lo tienen, basta con que uno la haga y se puede deshacer; quien no la tiene, 404', function () use ($tarea, $reu, $mias, $scouter, $otro, $comite, $actas, $db, $idOtro, &$tCargo) {
            $db->exec("INSERT IGNORE INTO usuarios_roles (id_usuario, codigo_rol) SELECT id, 'material_compras' FROM usuarios
                WHERE id = {$idOtro} OR email = 'scouter" . DOMINIO_PRUEBAS . "'");
            $tCargo = (int) $tarea($scouter, ['personas' => [], 'cargos' => ['material_compras']])['json']['id'];
            $ven = array_map(fn($cliente) => isset($mias($cliente)[$tCargo]), [$scouter, $otro, $comite, $actas]);
            $codigos = [$reu($comite, 'marcar_tarea', ['id' => $tCargo])['codigo'], $reu($otro, 'marcar_tarea', ['id' => $tCargo])['codigo']];
            $despues = array_map(fn($cliente) => isset($mias($cliente)[$tCargo]), [$scouter, $otro]);
            $codigos[] = $reu($scouter, 'marcar_tarea', ['id' => $tCargo, 'hecha' => false])['codigo'];
            $db->exec("DELETE FROM usuarios_roles WHERE id_usuario = {$idOtro} AND codigo_rol = 'material_compras'");
            $sinCargo = isset($mias($otro)[$tCargo]);
            $db->exec("INSERT INTO usuarios_roles (id_usuario, codigo_rol) VALUES ({$idOtro}, 'material_compras')");
            return $ven === [true, true, false, false] && $codigos === [404, 200, 200] && $despues === [false, false]
                && !$sinCargo && isset($mias($otro)[$tCargo]) ?: json_encode([$ven, $codigos, $despues, $sinCargo]);
        });
        prueba('TAR-04', 'La de un punto pedagógico no llega al comité ni por su cargo ni por su identificador, y no puede ser para él', function () use ($tarea, $reu, $ver, $mias, $scouter, $actas, $comite, $idActas, $ptPed, $rutaReuniones, $t1, $t8, $db, $version, &$tPed) {
            $para = [$tarea($scouter, ['punto' => $ptPed, 'personas' => [$idActas]])['codigo'],
                $tarea($scouter, ['punto' => $ptPed, 'personas' => [], 'cargos' => ['comite']])['codigo']];
            $comun = fn() => $db->query("SELECT GROUP_CONCAT(version_comun ORDER BY id) FROM reuniones WHERE id IN ({$t1}, {$t8})")->fetchColumn();
            $antes = $comun();
            $tPed = (int) $tarea($scouter, ['punto' => $ptPed, 'texto' => 'SecretoPedagogico63', 'personas' => [], 'cargos' => ['material_compras']])['json']['id'];
            $quieta = $antes === $comun();
            // Aunque el cargo le llegara a tocar (ahora es de los dos), sin el permiso no la ve.
            $db->exec("INSERT INTO reuniones_tareas_para (id_tarea, codigo_rol, nombre) VALUES ({$tPed}, 'comite', 'x')");
            $db->exec("INSERT INTO reuniones_tareas_para (id_tarea, id_usuario, nombre) VALUES ({$tPed}, {$idActas}, 'x')");
            $ve = json_encode([$ver($comite, $t1), $ver($comite, $t8), $mias($comite), $mias($actas), $ver($actas, $t8)]);
            $reu($actas, 'entrar', ['id' => $t1, 'papel' => 'acta']);
            $pedir = fn($id) => [$reu($actas, 'marcar_tarea', ['id' => $id]), $reu($actas, 'borrar_tarea', ['id' => $id]),
                $reu($actas, 'revisar_tarea', ['id' => $id, 'reunion' => $t1, 'resultado' => 'hecha'])];
            [$real, $falsa] = [$pedir($tPed), $pedir(999999)];
            $lista = $actas->get($rutaReuniones . 'destinatarios&punto=' . $ptPed)['codigo'];
            return $para === [400, 400] && $quieta && !str_contains($ve, 'SecretoPedagogico63') && array_column($real, 'codigo') === [404, 404, 404]
                && array_column($real, 'json') === array_column($falsa, 'json') && $lista === 404 && isset($mias($scouter)[$tPed])
                ?: json_encode([$para, $quieta, $real, $falsa, $lista]);
        });
        prueba('TAR-09', 'Una tarea es para cualquier cargo del grupo, por comisiones y aunque no lo tenga nadie; monitor o administrador no son cargos (400)', function () use ($tarea, $reu, $rutaReuniones, $scouter, $db, $pt) {
            $cargos = $scouter->get($rutaReuniones . 'destinatarios&punto=' . $pt)['json']['cargos'];
            $todos = $db->query("SELECT codigo FROM roles WHERE basico = 0 AND activo = 1 ORDER BY codigo")->fetchAll(PDO::FETCH_COLUMN);
            $salen = array_column($cargos, 'id');
            sort($salen);
            sort($todos);
            $uno = array_column($cargos, null, 'id');
            $sinNadie = array_values(array_filter($cargos, fn($cargo) => $cargo['nadie']))[0]['id'] ?? '';
            $vacio = $tarea($scouter, ['personas' => [], 'cargos' => [$sinNadie]]);
            $codigos = array_map(fn($cargo) => $tarea($scouter, ['personas' => [], 'cargos' => [$cargo]])['codigo'], ['scouter', 'administrador', 'comite']);
            $reu($scouter, 'borrar_tarea', ['id' => $vacio['json']['id'] ?? 0]);
            return $salen === $todos && count($salen) > 15 && $uno['material_compras']['nadie'] === false && $uno['dinero_efectivo']['comision'] === 'Tesorería'
                && $vacio['codigo'] === 200 && $codigos === [400, 400, 400] ?: json_encode([$salen, $todos, $vacio, $codigos, $uno['material_compras'] ?? null]);
        });
        prueba('TAR-05', 'Con fecha del día 10 sale en la reunión del 14 y no en la del 8; para la próxima, en la del 8; ninguna en la que se creó', function () use ($tarea, $porRevisar, $scouter, $t1, $t8, $t14, $tFecha, $tCargo, &$tProxima, &$tHecha) {
            $tProxima = (int) $tarea($scouter, ['texto' => 'Para la próxima'])['json']['id'];
            $tHecha = (int) $tarea($scouter, ['texto' => 'Hecha antes'])['json']['id'];
            [$en1, $en8, $en14] = [$porRevisar($scouter, $t1), $porRevisar($scouter, $t8), $porRevisar($scouter, $t14)];
            return $en1 === [] && isset($en8[$tProxima], $en8[$tCargo], $en8[$tHecha]) && !isset($en8[$tFecha]) && array_keys($en14) === [$tFecha]
                ?: json_encode([$en1, $en8, $en14]);
        });
        prueba('TAR-06', 'Se revisan solo con la reunión en curso y solo las suyas (409); el resultado se queda en ella', function () use ($reu, $porRevisar, $punto, $scouter, $otro, $t1, $t8, $t14, $tFecha, $tProxima, $tHecha, $tCargo) {
            $revisar = fn($cliente, int $id, array $mas = []) => $reu($cliente, 'revisar_tarea', $mas + ['id' => $id, 'reunion' => $t8, 'resultado' => 'hecha'])['codigo'];
            $antes = $revisar($scouter, $tProxima);
            $reu($scouter, 'terminar_reunion', ['id' => $t1, 'mover' => false]);
            $reu($scouter, 'iniciar_reunion', ['id' => $t8]);
            $reu($otro, 'marcar_tarea', ['id' => $tHecha]);
            $codigos = [$antes, $revisar($otro, $tProxima), $revisar($scouter, $tFecha), $revisar($scouter, $tProxima, ['resultado' => 'x']),
                $revisar($scouter, $tProxima, ['resultado' => 'pendiente', 'fecha' => '2020-01-01']),
                $revisar($scouter, $tProxima, ['resultado' => 'pendiente']), $revisar($scouter, $tCargo, ['resultado' => 'no_hace_falta'])];
            $aqui = $porRevisar($scouter, $t8);
            return $codigos === [409, 403, 409, 400, 400, 200, 200] && $aqui[$tProxima]['revision'] === ['resultado' => 'pendiente', 'nota' => null, 'fecha' => null]
                && $aqui[$tCargo]['revision']['resultado'] === 'no_hace_falta' && $aqui[$tHecha]['hecha_por'] !== null && $aqui[$tHecha]['revision'] === null
                && isset($porRevisar($scouter, $t14)[$tProxima]) ?: json_encode([$codigos, $aqui]);
        });
        prueba('TAR-07', 'Al terminar, las hechas quedan revisadas y lo que sigue pendiente pasa a la siguiente; lo revisado ya no se cambia (409)', function () use ($reu, $porRevisar, $mias, $scouter, $otro, $t8, $t14, $tFecha, $tProxima, $tHecha, $tCargo, $tPed) {
            $reu($scouter, 'terminar_reunion', ['id' => $t8]);
            $acta = array_map(fn($tarea) => $tarea['revision']['resultado'] ?? null, $porRevisar($scouter, $t8));
            $en14 = array_keys($porRevisar($scouter, $t14));
            $codigos = [$reu($otro, 'marcar_tarea', ['id' => $tHecha, 'hecha' => false])['codigo'], $reu($scouter, 'borrar_tarea', ['id' => $tProxima])['codigo'],
                $reu($scouter, 'revisar_tarea', ['id' => $tProxima, 'reunion' => $t8, 'resultado' => 'hecha'])['codigo']];
            $suyas = array_keys($mias($otro));
            sort($en14);
            $esperadas = [$tFecha, $tPed, $tProxima];
            sort($esperadas);
            sort($suyas);
            return $acta === [$tCargo => 'no_hace_falta', $tProxima => 'pendiente', $tHecha => 'hecha'] && $en14 === $esperadas && $suyas === $esperadas
                && $codigos === [409, 409, 409] ?: json_encode([$acta, $en14, $esperadas, $codigos, $suyas]);
        });
        prueba('RAS-01', 'Al revisar una tarea se puede poner otra que sale de ella; solo quien lleva la reunión y solo de las que se revisan en ella', function () use ($reu, $deTarea, $mias, $scouter, $otro, $actas, $t14, $tFecha, $tPed, $tCargo, $tProxima, $idOtro, $db, &$tSigue) {
            $suPunto = fn(int $id) => (int) $db->query("SELECT id_punto_revision FROM reuniones_tareas WHERE id = {$id}")->fetchColumn();
            $poner = fn($cliente, int $anterior, array $mas = []) => $reu($cliente, 'guardar_tarea',
                $mas + ['punto' => $suPunto($anterior) ?: 999999, 'reunion' => $t14, 'texto' => 'Sale de otra', 'personas' => [$idOtro]]);
            $antes = $poner($scouter, $tFecha)['codigo'];
            $reu($scouter, 'iniciar_reunion', ['id' => $t14]);
            $reu($actas, 'entrar', ['id' => $t14, 'papel' => 'acta']);
            $codigos = [$antes, $poner($otro, $tFecha)['codigo'], $poner($scouter, $tCargo)['codigo'], $poner($scouter, 999999)['codigo'],
                $poner($scouter, $tFecha, ['texto' => ''])['codigo']];
            [$oculta, $falsa] = [$poner($actas, $tPed), $poner($actas, 999999)];
            $reu($scouter, 'revisar_tarea', ['id' => $tFecha, 'reunion' => $t14, 'resultado' => 'no_hace_falta']);
            $reu($actas, 'guardar_texto_punto', ['id' => $suPunto($tFecha), 'reunion' => $t14, 'campo' => 'acta', 'texto' => 'se cambia', 'revision' => 0]);
            $tSigue = (int) ($poner($scouter, $tFecha)['json']['id'] ?? 0);
            $borrar = (int) $poner($scouter, $tProxima)['json']['id'];
            $codigos[] = $poner($scouter, $tFecha, ['id' => $tSigue, 'texto' => 'Sale de otra, corregida'])['codigo'];
            $codigos[] = $poner($scouter, $tFecha, ['id' => $tProxima])['codigo'];
            $codigos[] = $reu($scouter, 'borrar_tarea', ['id' => $borrar])['codigo'];
            $vista = $deTarea($scouter, $t14, $tFecha);
            return $codigos === [409, 403, 404, 404, 400, 200, 404, 200] && $oculta['codigo'] === 404 && $oculta['json'] === $falsa['json']
                && array_column($vista['tareas'], 'texto') === ['Sale de otra, corregida'] && $vista['tareas'][0]['puede_editar']
                && $vista['tareas'][0]['punto']['id'] === $vista['tarea']['punto']['id'] && $vista['acta'] === 'se cambia' && isset($mias($otro)[$tSigue])
                ?: json_encode([$codigos, $oculta, $falsa, $vista]);
        });
        prueba('RAS-02', 'El historial cuenta la cadena entera desde cualquiera de sus tareas; lo pedagógico, 404 para quien no puede verlo', function () use ($rutaReuniones, $scouter, $comite, $tutor, $t1, $t8, $t14, $tFecha, $tSigue, $tProxima, $tPed) {
            $ver = fn($cliente, int $id) => $cliente->get($rutaReuniones . 'historial_tarea&id=' . $id);
            $desdeLaPrimera = $ver($scouter, $tFecha)['json'];
            [$primera, $segunda] = $desdeLaPrimera['tareas'] + [null, null];
            $sola = $ver($comite, $tProxima)['json']['tareas'];
            [$oculta, $falsa] = [$ver($comite, $tPed), $ver($comite, 999999)];
            return $desdeLaPrimera === $ver($comite, $tSigue)['json'] && count($desdeLaPrimera['tareas']) === 2
                && $primera['origen']['reunion'] === $t1 && $segunda['origen']['reunion'] === $t14 && $segunda['anterior'] === $tFecha
                && array_column($primera['revisiones'], 'resultado') === ['no_hace_falta'] && $primera['revisiones'][0]['textos'] === ['se cambia']
                && count($sola) === 1 && array_column(array_column($sola[0]['revisiones'], 'reunion'), 'reunion') === [$t8]
                && $oculta['codigo'] === 404 && $oculta['json'] === $falsa['json'] && $ver($tutor, $tFecha)['codigo'] === 403
                ?: json_encode([$desdeLaPrimera, $sola, $oculta], JSON_UNESCAPED_UNICODE);
        });
        prueba('RAS-03', 'Una tarea lleva al acta de la reunión en la que se puso cuando está archivada; y el acta dice qué tareas nuevas salieron', function () use ($rutaReuniones, $reu, $mias, $admin, $scouter, $otro, $db, $t1, $t14, $tProxima, $tSigue) {
            $sin = $mias($otro)[$tProxima]['origen'];
            $reu($admin, 'archivar_acta', ['id' => $t1]);
            $acta = (int) $db->query("SELECT MAX(id) FROM reuniones_actas WHERE id_reunion = {$t1}")->fetchColumn();
            $con = $mias($otro)[$tProxima]['origen'];
            $reu($scouter, 'terminar_reunion', ['id' => $t14, 'mover' => false]);
            $reu($admin, 'archivar_acta', ['id' => $t14]);
            $ultima = (int) $db->query("SELECT MAX(id) FROM reuniones_actas WHERE id_reunion = {$t14}")->fetchColumn();
            $hoja = json_encode($scouter->get($rutaReuniones . 'hoja_acta&id=' . $ultima)['json'], JSON_UNESCAPED_UNICODE);
            return $sin['acta'] === null && $sin['reunion'] === $t1 && $acta > 0 && $con['acta'] === $acta
                && substr_count($hoja, '- Sale de otra, corregida (Para: ') === 1 && str_contains($hoja, 'se cambia')
                ?: json_encode([$sin, $con, $acta, $hoja], JSON_UNESCAPED_UNICODE);
        });
        prueba('TAR-08', 'Sin ninguna reunión creada, las tareas esperan en la pantalla Reunión; al borrar a la persona se conserva su nombre', function () use ($reu, $ver, $porRevisar, $scouter, $comite, $db, $tSigue,  $tPed, $idOtro) {
            $db->exec("DELETE FROM usuarios_roles WHERE codigo_rol = 'material_compras' AND id_usuario = (SELECT id FROM usuarios WHERE email = 'scouter" . DOMINIO_PRUEBAS . "')");
            $datos = $ver($scouter);
            $suyo = $porRevisar($scouter)[$tSigue]['para'];
            $db->exec("DELETE FROM usuarios WHERE id = {$idOtro}");
            $queda = $porRevisar($scouter)[$tSigue];
            return $datos['reunion'] === null && isset($porRevisar($scouter)[$tPed]) && !isset($porRevisar($comite)[$tPed])
                && isset($porRevisar($comite)[$tSigue]) && $queda['para'] === $suyo && $queda['personas'] === []
                ?: json_encode([$datos['reunion'], $suyo, $queda]);
        });
        echo "\nReuniones: tareas como puntos (E-81)\n";
        [$r1, $r2, $r3] = [$crear(3), $crear(4), $crear(5)];
        $reu($scouter, 'iniciar_reunion', ['id' => $r1]);
        $pRev = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'revisable', 'reunion' => $r1])['json']['id'];
        $ponerTarea = fn(int $punto, string $texto, int $reunion) => (int) $reu($scouter, 'guardar_tarea',
            ['punto' => $punto, 'reunion' => $reunion, 'texto' => $texto, 'cargos' => ['material_compras']])['json']['id'];
        [$tA, $tB] = [$ponerTarea($pRev, str_repeat('ñ', 500), $r1), $ponerTarea($pRev, 'Otra tarea', $r1)];
        $reu($scouter, 'terminar_reunion', ['id' => $r1, 'mover' => false]);
        prueba('PTA-01', 'Una tarea por revisar es un punto: se responde antes de la reunión; no se edita, ni se borra, ni se mueve por su cuenta (409)', function () use ($reu, $ver, $deTarea, $scouter, $comite, $r2, $r3, $tA, $tB, $tPed, $db) {
            $punto = $deTarea($comite, $r2, $tA);
            $oculto = (int) $db->query("SELECT id_punto_revision FROM reuniones_tareas WHERE id = {$tPed}")->fetchColumn();
            $codigos = [$reu($comite, 'responder_punto', ['id' => $punto['id'], 'texto' => 'Falta que contesten'])['codigo'],
                $reu($comite, 'responder_punto', ['id' => $oculto, 'texto' => 'x'])['codigo'],
                $reu($scouter, 'guardar_punto', ['id' => $punto['id'], 'titulo' => 'x', 'reunion' => $r3])['codigo'],
                $reu($scouter, 'borrar_punto', ['id' => $punto['id']])['codigo'],
                $reu($scouter, 'guardar_enlace', ['punto' => $punto['id'], 'enlace' => 'https://example.org/presupuesto'])['codigo']];
            $reu($scouter, 'iniciar_reunion', ['id' => $r2]);
            $codigos[] = $reu($scouter, 'tachar_punto', ['id' => $punto['id'], 'reunion' => $r2, 'tachado' => true])['codigo'];
            $codigos[] = $reu($scouter, 'mover_punto', ['id' => $punto['id'], 'reunion' => $r2])['codigo'];
            $visto = $deTarea($scouter, $r2, $tA);
            $normales = array_column([...$ver($scouter, $r2)['puntos'], ...$ver($scouter, $r2)['espera']], 'id');
            return $codigos === [200, 404, 409, 409, 200, 409, 409] && $punto['titulo'] === str_repeat('ñ', 500) && !in_array($punto['id'], $normales, true)
                && $visto['respuestas'][0]['texto'] === 'Falta que contesten' && count($visto['adjuntos']) === 1
                && !$visto['puede_editar'] && $visto['puede_adjuntar'] ?: json_encode([$codigos, $visto, $normales], JSON_UNESCAPED_UNICODE);
        });
        prueba('PTA-02', 'Tiene acta, encuestas y tareas; si se habla de ella sin decir cómo está, sigue pendiente y sale en la siguiente con sus respuestas y el acta vacía', function () use ($reu, $deTarea, $ponerTarea, $scouter, $admin, $rutaReuniones, $db, $r2, $r3, $tA, $tB) {
            $id = $deTarea($scouter, $r2, $tA)['id'];
            $codigos = [$reu($scouter, 'guardar_texto_punto', ['id' => $id, 'reunion' => $r2, 'campo' => 'acta', 'texto' => 'Se ha llamado', 'revision' => 0])['codigo'],
                $reu($scouter, 'revisar_tarea', ['id' => $tA, 'reunion' => $r2, 'resultado' => 'pendiente'])['codigo'],
                // Después de decir que sigue pendiente se puede seguir hablando de ella.
                $reu($scouter, 'guardar_texto_punto', ['id' => $id, 'reunion' => $r2, 'campo' => 'conclusion', 'texto' => 'Se insiste', 'revision' => 0])['codigo'],
                $reu($scouter, 'crear_encuesta', ['punto' => $id, 'reunion' => $r2, 'pregunta' => '¿Otro sitio?', 'opciones' => ['Sí', 'No']])['codigo']];
            $deB = $deTarea($scouter, $r2, $tB)['id'];
            [$nueva, $otra] = [$ponerTarea($id, 'Llamar otra vez', $r2), $ponerTarea($deB, 'De la segunda', $r2)];
            $aqui = $deTarea($scouter, $r2, $tA);
            $reu($scouter, 'terminar_reunion', ['id' => $r2, 'mover' => true]);
            $luego = $deTarea($scouter, $r3, $tA);
            $b = $deTarea($scouter, $r2, $tB);
            $reu($admin, 'archivar_acta', ['id' => $r2]);
            $hoja = $scouter->get($rutaReuniones . 'hoja_acta&id=' . (int) $db->query("SELECT MAX(id) FROM reuniones_actas WHERE id_reunion = {$r2}")->fetchColumn())['json']['hoja'];
            $primero = $hoja['apartados'][0];
            $texto = json_encode($primero, JSON_UNESCAPED_UNICODE);
            $en = fn(string $trozo) => str_contains($texto, $trozo);
            return $codigos === [200, 200, 200, 200] && count($aqui['encuestas']) === 1 && $aqui['tareas'][0]['id'] === $nueva && $aqui['conclusion'] === 'Se insiste'
                && $luego['id'] === $id && $luego['acta'] === null && $luego['respuestas'][0]['texto'] === 'Falta que contesten'
                && ($b['tarea']['revision']['resultado'] ?? null) === 'pendiente' && $deTarea($scouter, $r3, $tB) !== null && $otra > 0
                && $primero[0] === 'Tareas revisadas' && $en('Se ha llamado') && $en('Se insiste') && $en('¿Otro sitio?') && $en('- Llamar otra vez') && $en('Falta que contesten')
                ?: json_encode([$codigos, $aqui, $luego, $b, $primero], JSON_UNESCAPED_UNICODE);
        });
        prueba('PTA-03', 'La migración deja las tareas que ya había igual que las coloca la aplicación, aunque se ejecute dos veces', function () use ($db) {
            $foto = fn() => $db->query('SELECT t.id, p.titulo, p.pedagogico, ps.id_reunion, ps.movido FROM reuniones_tareas t
                JOIN reuniones_puntos p ON p.id = t.id_punto_revision LEFT JOIN reuniones_pasos ps ON ps.id_punto = p.id
                ORDER BY t.id, ps.id_reunion')->fetchAll(PDO::FETCH_NUM);
            $antes = $foto();
            $db->exec('DELETE p FROM reuniones_puntos p JOIN reuniones_tareas t ON t.id_punto_revision = p.id');
            $vacia = $foto();
            foreach ([1, 2] as $vez) {
                ejecutarMigracionSql($db, __DIR__ . '/../data/migraciones/2026-12-tareas-como-puntos.sql');
            }
            return count($antes) > 5 && $vacia === [] && $foto() === $antes ?: json_encode([$antes, $foto()], JSON_UNESCAPED_UNICODE);
        });
        prueba('PTA-04', 'Al hacer pedagógico el punto, la revisión de sus tareas se oculta al comité; al borrar la reunión de origen no queda nada de ellas', function () use ($reu, $deTarea, $scouter, $comite, $admin, $db, $r1, $r3, $tA, $marca) {
            $origen = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'cambia', 'reunion' => $r3])['json']['id'];
            $reu($scouter, 'iniciar_reunion', ['id' => $r3]);
            $tarea = (int) $reu($scouter, 'guardar_tarea', ['punto' => $origen, 'reunion' => $r3, 'texto' => 'Se oculta', 'cargos' => ['material_compras']])['json']['id'];
            $antes = $deTarea($comite, null, $tA) !== null;
            $reu($scouter, 'guardar_punto', ['id' => $origen, 'titulo' => $marca . 'cambia', 'reunion' => $r3, 'pedagogico' => true]);
            $oculto = (int) $db->query("SELECT p.pedagogico FROM reuniones_puntos p JOIN reuniones_tareas t ON t.id_punto_revision = p.id WHERE t.id = {$tarea}")->fetchColumn();
            $reu($scouter, 'terminar_reunion', ['id' => $r3, 'mover' => false]);
            $suyo = (int) $db->query("SELECT id_punto_revision FROM reuniones_tareas WHERE id = {$tA}")->fetchColumn();
            $codigo = $reu($admin, 'borrar_reunion', ['id' => $r1])['codigo'];
            $sueltos = (int) $db->query("SELECT COUNT(*) FROM reuniones_puntos p WHERE p.autor_nombre = ''
                AND NOT EXISTS (SELECT 1 FROM reuniones_tareas t WHERE t.id_punto_revision = p.id)")->fetchColumn();
            $quedan = (int) $db->query("SELECT COUNT(*) FROM reuniones_adjuntos WHERE id_punto = {$suyo}")->fetchColumn();
            return $antes && $oculto === 1 && $codigo === 200 && $sueltos === 0 && $quedan === 0 ?: json_encode([$antes, $oculto, $codigo, $sueltos, $quedan]);
        });
        echo "\nReuniones: actas y archivos (E-67)\n";
        $larga = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(2), 'lugar' => 'Cañada 50%'])['json']['id'];
        $db->exec("DELETE FROM reuniones_pasos WHERE id_reunion = {$larga}");
        $db->exec("UPDATE reuniones_tareas SET cerrada = 1");
        $enLarga = fn(string $titulo, array $mas = []) => (int) $reu($scouter, 'guardar_punto', ['titulo' => $titulo, 'reunion' => $larga] + $mas)['json']['id'];
        [$aPunto, $aPed] = [$enLarga($marca . 'niñez', ['explicacion' => 'Explicación «çàü» 🏕']), $enLarga('SecretoPedagogico63', ['pedagogico' => true, 'explicacion' => 'SecretoPedagogico63'])];
        $reu($comite, 'responder_punto', ['id' => $aPunto, 'texto' => 'Respuesta previa']);
        $reu($scouter, 'iniciar_reunion', ['id' => $larga]);
        $reu($scouter, 'guardar_texto_punto', ['id' => $aPed, 'reunion' => $larga, 'campo' => 'acta', 'texto' => 'SecretoPedagogico63', 'revision' => 0]);
        $reu($scouter, 'guardar_tarea', ['punto' => $aPed, 'reunion' => $larga, 'texto' => 'SecretoPedagogico63', 'cargos' => ['material_compras']]);
        $reu($scouter, 'guardar_tarea', ['punto' => $aPunto, 'reunion' => $larga, 'texto' => 'Comprar cuerda', 'cargos' => ['material_compras']]);
        $reu($scouter, 'guardar_punto', ['id' => $aPunto, 'titulo' => $marca . 'cambiado', 'reunion' => $larga]);
        $pdf = fn(ClienteHttp $cliente, int $id, string $mas = '') => $cliente->get($rutaReuniones . 'acta&id=' . $id . $mas);
        // Texto y metadatos de un PDF, con los programas de poppler-utils.
        $leerPdf = function (string $contenido): string {
            $archivo = tempnam(sys_get_temp_dir(), 'acta-');
            file_put_contents($archivo, $contenido);
            $salida = '';
            foreach ([['pdftotext', '-enc', 'UTF-8', $archivo, '-'], ['pdfinfo', '-enc', 'UTF-8', $archivo]] as $orden) {
                $proceso = proc_open($orden, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuberias);
                $salida .= stream_get_contents($tuberias[1]) . stream_get_contents($tuberias[2]);
                proc_close($proceso);
            }
            unlink($archivo);
            return $salida;
        };
        $versiones = fn(ClienteHttp $cliente, string $buscar = '') => array_column(array_merge(...array_column(
            $cliente->get($rutaReuniones . 'actas&buscar=' . rawurlencode($buscar))['json']['rondas'] ?? [], 'reuniones')) ?: [], 'versiones', 'id')[$larga] ?? null;
        prueba('ACT-01', 'Terminada la reunión, corrige el acta quien revisa las actas; el encargado ya no (403) y sin terminar no se archiva (409)', function () use ($reu, $ver, $admin, $scouter, $actas, $comite, $larga, $aPunto, $aPed) {
            $antes = [$reu($admin, 'archivar_acta', ['id' => $larga])['codigo'], $reu($admin, 'archivar_acta', ['id' => 999999])['codigo']];
            $reu($scouter, 'terminar_reunion', ['id' => $larga, 'mover' => false]);
            $texto = fn($cliente, int $punto, string $texto, int $revision) => $reu($cliente, 'guardar_texto_punto',
                ['id' => $punto, 'reunion' => $larga, 'campo' => 'acta', 'texto' => $texto, 'revision' => $revision])['codigo'];
            $parrafos = implode("\n", array_map(fn($n) => "Línea {$n}: se habló del campamento, de la acampada y de quién irá.", range(1, 150)));
            $codigos = [$texto($scouter, $aPunto, 'x', 0), $texto($comite, $aPunto, 'x', 0), $texto($actas, $aPed, 'x', 1), $texto($actas, $aPunto, 'Borrador', 0),
                $texto($admin, $aPunto, 'x', 0), $texto($admin, $aPunto, $parrafos, 1)];
            $avisos = array_map(fn($cliente) => array_column($ver($cliente)['por_revisar'], 'id'), [$admin, $actas, $scouter, $comite]);
            // E-94: en Actas, quien no las revisa ve que está en revisión.
            $enRevision = array_map(fn($cliente) => array_column($cliente->get('/api/reuniones.php?accion=actas')['json']['en_revision'] ?? [], 'id'),
                [$admin, $scouter, $comite]);
            return $enRevision[0] === [] && in_array($larga, $enRevision[1], true) && in_array($larga, $enRevision[2], true)
                && $antes === [409, 404] && $codigos === [403, 403, 404, 200, 409, 200]
                && in_array($larga, $avisos[0], true) && in_array($larga, $avisos[1], true) && $avisos[2] === [] && $avisos[3] === []
                ?: json_encode([$antes, $codigos, $avisos, $enRevision]);
        });
        prueba('ACT-02', 'Archiva solo quien revisa las actas y ve lo pedagógico (403); después ya no se cambia (409)', function () use ($reu, $ver, $admin, $scouter, $actas, $comite, $larga, $aPunto, $versiones) {
            $codigos = array_map(fn($cliente) => $reu($cliente, 'archivar_acta', ['id' => $larga])['codigo'], [$scouter, $comite, $actas, $admin, $admin]);
            $codigos[] = $reu($admin, 'guardar_texto_punto', ['id' => $aPunto, 'reunion' => $larga, 'campo' => 'acta', 'texto' => 'x', 'revision' => 2])['codigo'];
            return $codigos === [403, 403, 403, 200, 409, 409] && $ver($comite, $larga)['reunion']['estado'] === 'archivada'
                && count($versiones($comite)) === 1 ?: json_encode($codigos);
        });
        prueba('ACT-03', 'El PDF completo y el del comité: lo pedagógico no está en el segundo, ni en sus metadatos ni en su nombre; pedir el otro da 404', function () use ($pdf, $leerPdf, $versiones, $admin, $scouter, $comite, $tutor, $marca) {
            $id = $versiones($comite)[0]['id'];
            [$completo, $comun, $elegido] = [$pdf($scouter, $id), $pdf($comite, $id), $pdf($admin, $id, '&version=comite')];
            [$todo, $parte] = [$leerPdf($completo['texto']), $leerPdf($comun['texto'])];
            $codigos = [$pdf($comite, $id, '&version=monitores')['codigo'], $pdf($comite, 999999)['codigo'], $pdf($scouter, $id, '&version=x')['codigo'],
                $pdf($scouter, $id, '&version[]=comite')['codigo'], $pdf($tutor, $id)['codigo']];
            return str_starts_with($completo['texto'], '%PDF-') && substr_count($todo, 'SecretoPedagogico63') === 4 && str_contains($todo, 'solo para monitores')
                && !preg_match('/Secreto|pedag/i', $parte) && $elegido['texto'] === $comun['texto'] && $codigos === [404, 404, 404, 404, 403]
                && str_contains($parte, $marca . 'cambiado') && str_contains($parte, 'Comprar cuerda') && str_contains($parte, 'Respuesta previa')
                ?: json_encode([$completo['codigo'], $comun['codigo'], $codigos, substr_count($todo, 'SecretoPedagogico63'), substr($parte, 0, 900)], JSON_UNESCAPED_UNICODE);
        });
        prueba('ACT-04', 'Un acta larga sigue en varias páginas sin perder ninguna línea ni las tildes', function () use ($pdf, $leerPdf, $versiones, $comite) {
            $texto = $leerPdf($pdf($comite, $versiones($comite)[0]['id'])['texto']);
            $faltan = array_filter(range(1, 150), fn($n) => !str_contains($texto, "Línea {$n}: se habló del campamento, de la acampada y de quién irá."));
            preg_match('/Pages:\s+(\d+)/', $texto, $paginas);
            return !$faltan && (int) $paginas[1] >= 3 && str_contains($texto, 'Acta de la reunión del') && str_contains($texto, 'Cañada 50%')
                ?: json_encode([array_values($faltan), $paginas]);
        });
        prueba('ACT-05', 'Corregir un acta crea otra versión y conserva la anterior', function () use ($reu, $pdf, $leerPdf, $versiones, $admin, $scouter, $actas, $comite, $larga, $aPunto) {
            $codigos = array_map(fn($cliente) => $reu($cliente, 'reabrir_acta', ['id' => $larga])['codigo'], [$scouter, $actas, $admin, $admin]);
            $mientras = count($versiones($comite));
            $codigos[] = $reu($admin, 'guardar_texto_punto', ['id' => $aPunto, 'reunion' => $larga, 'campo' => 'acta', 'texto' => 'Acta corregida', 'revision' => 2])['codigo'];
            $codigos[] = $reu($admin, 'archivar_acta', ['id' => $larga])['codigo'];
            $lista = $versiones($comite);
            $textos = array_map(fn($version) => str_contains($leerPdf($pdf($comite, $version['id'])['texto']), 'Acta corregida'), $lista);
            return $codigos === [403, 403, 200, 409, 200, 200] && $mientras === 1 && array_column($lista, 'numero') === [2, 1] && $textos === [true, false]
                ?: json_encode([$codigos, $mientras, $lista, $textos]);
        });
        prueba('ACT-06', 'Puntos enseña los de cada reunión tal como estaban al empezar; se busca sin encontrar lo pedagógico', function () use ($rutaReuniones, $versiones, $scouter, $comite, $larga, $marca) {
            $buscar = fn(ClienteHttp $cliente, string $texto) => array_column(array_merge(...array_column(
                $cliente->get($rutaReuniones . 'puntos&buscar=' . rawurlencode($texto))['json']['rondas'], 'reuniones')) ?: [], 'puntos', 'id')[$larga] ?? null;
            $ver = fn(ClienteHttp $cliente) => array_merge(...array_column($cliente->get($rutaReuniones . 'hoja_puntos&id=' . $larga)['json']['hoja']['apartados'], 1));
            [$suyos, $todos] = [$ver($comite), $ver($scouter)];
            $puntos = [$buscar($comite, ''), $buscar($scouter, ''), $buscar($comite, 'niñez'), $buscar($comite, 'cambiado'), $buscar($comite, '50%'), $buscar($comite, '5%0'),
                $buscar($comite, 'SecretoPedagogico'), $buscar($scouter, 'SecretoPedagogico')];
            $deActas = array_map(fn($caso) => $versiones(...$caso) !== null, [[$comite, 'Acta corregida'], [$comite, 'SecretoPedagogico'], [$scouter, 'SecretoPedagogico']]);
            return array_column($suyos, 0) === [$marca . 'niñez'] && str_ends_with($suyos[0][2][1][1], ': Respuesta previa') && count($todos) === 2
                && $puntos === [1, 2, 1, null, 1, null, null, 2] && $deActas === [true, false, true]
                && $comite->get($rutaReuniones . 'hoja_puntos&id=999999')['codigo'] === 404 ?: json_encode([$suyos, $puntos, $deActas]);
        });
        prueba('HOJ-01', 'El acta se ve en la aplicación igual que en su PDF, también las versiones anteriores; el comité no recibe nada pedagógico ni pidiendo la otra (404)', function () use ($rutaReuniones, $pdf, $leerPdf, $versiones, $admin, $scouter, $comite, $tutor, $larga) {
            $hoja = fn(ClienteHttp $cliente, int $id, string $mas = '') => $cliente->get($rutaReuniones . 'hoja_acta&id=' . $id . $mas);
            [$nueva, $vieja] = array_column($versiones($admin), 'id');
            $junto = fn(string $texto) => preg_replace('/\s+/u', '', $texto);
            $faltan = [];
            foreach ([[$scouter, $nueva], [$comite, $nueva], [$scouter, $vieja], [$comite, $vieja]] as [$cliente, $id]) {
                $enPdf = $junto($leerPdf($pdf($cliente, $id)['texto']));
                $suya = $hoja($cliente, $id)['json']['hoja'];
                foreach ($suya['apartados'] as [$nombre, $puntos]) {
                    foreach ($puntos as [$titulo, , $bloques]) {
                        // Los emoticonos no existen en el PDF; los números de página cortan los textos largos.
                        foreach ([$nombre, $titulo, ...array_map(fn($bloque) => explode("\n", $bloque[1])[0], $bloques)] as $texto) {
                            if (!str_contains($enPdf, $junto(str_replace('🏕', '', $texto)))) {
                                $faltan[] = $texto;
                            }
                        }
                    }
                }
            }
            $delComite = [$hoja($comite, $nueva)['texto'], $hoja($comite, $vieja)['texto'], $hoja($scouter, $nueva, '&version=comite')['texto']];
            $codigos = [$hoja($comite, $nueva, '&version=monitores')['codigo'], $hoja($comite, 999999)['codigo'], $hoja($scouter, $nueva, '&version[]=x')['codigo'], $hoja($tutor, $nueva)['codigo']];
            return !$faltan && $delComite[0] === $delComite[2] && !preg_match('/Secreto|pedag/i', implode($delComite)) && $codigos === [404, 404, 404, 403]
                && str_contains($hoja($scouter, $nueva)['texto'], 'SecretoPedagogico63') && str_contains($delComite[0], 'Acta corregida') && !str_contains($delComite[1], 'Acta corregida')
                ?: json_encode([$faltan, $codigos, $delComite], JSON_UNESCAPED_UNICODE);
        });
        prueba('HOJ-02', 'Un acta archivada antes de guardar su contenido: la última se compone igual; de las anteriores, solo el PDF', function () use ($rutaReuniones, $versiones, $db, $scouter, $comite, $larga) {
            $hoja = fn(ClienteHttp $cliente, int $id) => $cliente->get($rutaReuniones . 'hoja_acta&id=' . $id)['json']['hoja'];
            [$nueva, $vieja] = array_column($versiones($scouter), 'id');
            $antes = [$hoja($scouter, $nueva), $hoja($comite, $nueva)];
            $db->exec("UPDATE reuniones_actas SET contenido_monitores = NULL, contenido_comite = NULL WHERE id_reunion = {$larga}");
            return $antes === [$hoja($scouter, $nueva), $hoja($comite, $nueva)] && $hoja($scouter, $vieja) === null ?: 'distintas';
        });
        prueba('HOJ-03', 'Los puntos en PDF, de una reunión empezada y de una sin empezar: cada uno con lo suyo, y no se guarda ningún archivo', function () use ($rutaReuniones, $reu, $leerPdf, $scouter, $comite, $tutor, $larga, $marca, $enDias) {
            $id = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(41), 'lugar' => 'Local'])['json']['id'];
            foreach ([['titulo' => $marca . 'orden del día'], ['titulo' => 'SecretoPedagogico63', 'pedagogico' => true]] as $punto) {
                $reu($scouter, 'guardar_punto', $punto + ['reunion' => $id]);
            }
            $pedir = fn(ClienteHttp $cliente, int $reunion, string $mas = '') => $cliente->get($rutaReuniones . 'pdf_puntos&id=' . $reunion . $mas);
            $archivos = fn() => iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(baseAlmacen('reuniones'), FilesystemIterator::SKIP_DOTS)));
            $antes = $archivos();
            $textos = array_map(fn($caso) => $leerPdf($pedir(...$caso)['texto']),
                [[$scouter, $id], [$comite, $id], [$scouter, $id, '&version=comite'], [$scouter, $larga], [$comite, $larga]]);
            $codigos = [$pedir($comite, $id, '&version=monitores')['codigo'], $pedir($comite, 999999)['codigo'], $pedir($tutor, $id)['codigo']];
            $lista = array_column(array_merge(...array_column($comite->get($rutaReuniones . 'puntos')['json']['rondas'], 'reuniones')), null, 'id')[$id] ?? null;
            $reu($scouter, 'anular_reunion', ['id' => $id]);
            return str_contains($textos[0], 'SecretoPedagogico63') && str_contains($textos[0], 'orden del día') && str_contains($textos[1], 'orden del día')
                && str_contains($textos[3], 'niñez') && !str_contains($textos[3], 'cambiado') && !preg_match('/Secreto|pedag/i', $textos[1] . $textos[2] . $textos[4])
                && $codigos === [404, 404, 403] && $archivos() === $antes && $lista['estado'] === 'abierta' && $lista['puntos'] >= 1
                ?: json_encode([$codigos, $archivos() - $antes, $lista, $textos], JSON_UNESCAPED_UNICODE);
        });
        prueba('BRR-01', 'Borrar una reunión pasada: solo el administrador y ya terminada; se van sus puntos, tareas, actas y PDF', function () use ($reu, $db, $pdf, $versiones, $admin, $scouter, $actas, $larga, $aPunto, $enDias) {
            $archivos = array_merge(...$db->query("SELECT archivo_monitores, archivo_comite FROM reuniones_actas WHERE id_reunion = {$larga}")->fetchAll(PDO::FETCH_NUM));
            $hay = fn() => count(array_filter($archivos, fn($archivo) => rutaEnAlmacen('reuniones', $archivo) !== null));
            $acta = $versiones($admin)[0]['id'];
            $futura = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(40), 'lugar' => ''])['json']['id'];
            $apuntadas = fn() => (int) $db->query("SELECT COUNT(*) FROM registro_accesos WHERE accion = 'borrar' AND recurso = 'reunion' AND usuario_email = 'admin" . DOMINIO_PRUEBAS . "'")->fetchColumn();
            [$antes, $yaApuntadas] = [$hay(), $apuntadas()];
            $codigos = [$reu($scouter, 'borrar_reunion', ['id' => $larga])['codigo'], $reu($actas, 'borrar_reunion', ['id' => $larga])['codigo'],
                $reu($admin, 'borrar_reunion', ['id' => $futura])['codigo'], $reu($admin, 'borrar_reunion', ['id' => $larga])['codigo'],
                $reu($admin, 'borrar_reunion', ['id' => $larga])['codigo'], $pdf($admin, $acta)['codigo']];
            $quedan = array_map(fn($sql) => (int) $db->query($sql)->fetchColumn(), ["SELECT COUNT(*) FROM reuniones_puntos WHERE id = {$aPunto}",
                "SELECT COUNT(*) FROM reuniones_tareas WHERE id_punto = {$aPunto}", "SELECT COUNT(*) FROM reuniones_actas WHERE id_reunion = {$larga}",
                "SELECT COUNT(*) FROM reuniones WHERE id = {$futura}"]);
            $quedan[] = $apuntadas() - $yaApuntadas;
            $reu($scouter, 'anular_reunion', ['id' => $futura]);
            return $antes === 4 && $hay() === 0 && $codigos === [403, 403, 409, 200, 404, 404] && $quedan === [0, 0, 0, 1, 1]
                ?: json_encode([$antes, $hay(), $codigos, $quedan]);
        });
        prueba('BRR-02', 'Un punto que ha pasado por dos reuniones se queda en la otra, con su acta, y no vuelve a la espera', function () use ($reu, $ver, $db, $admin, $scouter, $marca, $enDias) {
            $crear = fn(int $dias) => (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias($dias), 'lugar' => ''])['json']['id'];
            $primera = $crear(1);
            $db->exec("DELETE FROM reuniones_pasos WHERE id_reunion = {$primera}");
            $punto = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'viajero', 'reunion' => $primera])['json']['id'];
            $segunda = $crear(3);
            $reu($scouter, 'iniciar_reunion', ['id' => $primera]);
            $reu($scouter, 'guardar_texto_punto', ['id' => $punto, 'reunion' => $primera, 'campo' => 'acta', 'texto' => 'En la primera', 'revision' => 0]);
            $reu($scouter, 'guardar_tarea', ['punto' => $punto, 'reunion' => $primera, 'texto' => 'De la primera', 'cargos' => ['material_compras']]);
            $reu($scouter, 'terminar_reunion', ['id' => $primera, 'mover' => true]);
            $reu($scouter, 'iniciar_reunion', ['id' => $segunda]);
            $reu($scouter, 'guardar_tarea', ['punto' => $punto, 'reunion' => $segunda, 'texto' => 'De la segunda', 'cargos' => ['material_compras']]);
            $enCurso = $reu($admin, 'borrar_reunion', ['id' => $segunda])['codigo'];
            $reu($scouter, 'terminar_reunion', ['id' => $segunda, 'mover' => false]);
            $codigo = $reu($admin, 'borrar_reunion', ['id' => $segunda])['codigo'];
            $pantalla = $ver($scouter, $primera);
            $suyo = array_column($pantalla['puntos'], null, 'id')[$punto] ?? null;
            $tareas = array_column($suyo['tareas'] ?? [], 'texto');
            $espera = in_array($punto, array_column($pantalla['espera'], 'id'), true);
            $despues = $reu($admin, 'borrar_reunion', ['id' => $primera])['codigo'];
            $queda = (int) $db->query("SELECT COUNT(*) FROM reuniones_puntos WHERE id = {$punto}")->fetchColumn();
            return $enCurso === 409 && $codigo === 200 && ($suyo['acta'] ?? '') === 'En la primera' && $tareas === ['De la primera'] && !$espera
                && $despues === 200 && $queda === 0 ?: json_encode([$enCurso, $codigo, $suyo, $espera, $despues, $queda], JSON_UNESCAPED_UNICODE);
        });
        echo "\nReuniones: conservación (E-68)\n";
        $rutaRondas = '/api/superapi.php?ruta=conservacion_rondas';
        $ronda = fn() => array_column($admin->get($rutaRondas)['json']['rondas'] ?? [], null, 'ronda')[RONDA_ANTIGUA_PRUEBAS] ?? null;
        $cuantas = fn(string $tabla, int $id) => (int) $db->query("SELECT COUNT(*) FROM {$tabla} WHERE id_reunion = {$id}")->fetchColumn();
        // Una reunión celebrada, con todo lo que puede tener; $archivar crea su acta.
        $celebrar = function (string $nombre, bool $archivar) use ($reu, $db, $admin, $scouter, $comite, $marca, $enDias): array {
            $id = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(1), 'lugar' => 'Local'])['json']['id'];
            $db->exec("DELETE FROM reuniones_pasos WHERE id_reunion = {$id}");
            $reu($scouter, 'guardar_apartado', ['nombre' => $marca . $nombre, 'reunion' => $id]);
            $punto = (int) $reu($scouter, 'guardar_punto', ['titulo' => $marca . $nombre, 'reunion' => $id])['json']['id'];
            $reu($scouter, 'guardar_punto', ['titulo' => $marca . 'solo monitores', 'reunion' => $id, 'pedagogico' => true]);
            $reu($comite, 'responder_punto', ['id' => $punto, 'texto' => 'Respuesta']);
            $reu($scouter, 'iniciar_reunion', ['id' => $id]);
            $reu($scouter, 'guardar_tarea', ['punto' => $punto, 'reunion' => $id, 'texto' => 'Tarea', 'cargos' => ['material_compras']]);
            $reu($scouter, 'terminar_reunion', ['id' => $id, 'mover' => false]);
            if ($archivar) {
                $reu($admin, 'archivar_acta', ['id' => $id]);
            }
            return [$id, $punto];
        };
        [[$vieja, $puntoViejo], [$sinActa, $puntoSinActa], [$reciente, $puntoReciente]] =
            [$celebrar('vieja', true), $celebrar('sin acta', false), $celebrar('reciente', true)];
        prueba('ACT-07', 'En el PDF, el título de un punto es azul y el de uno pedagógico, morado; el del comité no tiene nada morado', function () use ($pdf, $admin, $db, $vieja) {
            $acta = (int) $db->query("SELECT id FROM reuniones_actas WHERE id_reunion = {$vieja}")->fetchColumn();
            // Los dos colores, buscados en las páginas del PDF, que van comprimidas.
            $colores = function (string $version) use ($pdf, $admin, $acta): array {
                preg_match_all('/stream\n(.*?)\nendstream/s', $pdf($admin, $acta, '&version=' . $version)['texto'], $partes);
                $texto = implode("\n", array_map(fn($parte) => (string) @gzuncompress($parte), $partes[1]));
                return [str_contains($texto, '0.012 0.412 0.631 rg'), str_contains($texto, '0.494 0.133 0.808 rg')];
            };
            return [$colores('monitores'), $colores('comite')] === [[true, true], [true, false]]
                ?: json_encode([$colores('monitores'), $colores('comite')]);
        });
        $db->exec("UPDATE reuniones SET fecha = '2001-03-01 20:00:00' WHERE id IN ({$vieja}, {$sinActa})");
        prueba('CNS-01', 'La ronda vencida cuenta sus reuniones con acta y avisa de las que no la tienen; un monitor no la ve (403)', function () use ($ronda, $scouter, $rutaRondas) {
            $suya = $ronda();
            return $suya && $suya['reuniones'] === 1 && $suya['reuniones_sin_acta'] === 1 && $scouter->get($rutaRondas)['codigo'] === 403
                && $scouter->json($rutaRondas, ['rondas' => [RONDA_ANTIGUA_PRUEBAS]])['codigo'] === 403 ?: json_encode($suya);
        });
        prueba('CNS-02', 'Si falta el PDF del acta, la reunión no se borra', function () use ($ronda, $db, $vieja) {
            $db->exec("UPDATE reuniones_actas SET archivo_comite = CONCAT('no-', archivo_comite) WHERE id_reunion = {$vieja}");
            $suya = $ronda();
            $db->exec("UPDATE reuniones_actas SET archivo_comite = SUBSTRING(archivo_comite, 4) WHERE id_reunion = {$vieja}");
            return $suya['reuniones'] === 0 && $suya['reuniones_sin_acta'] === 2 ?: json_encode($suya);
        });
        prueba('CNS-03', 'Al borrar la ronda se borra el contenido de la reunión y quedan sus actas; ni la que no tiene acta ni la reciente cambian', function () use (
            $admin, $rutaRondas, $ronda, $db, $cuantas, $vieja, $sinActa, $reciente, $puntoViejo, $puntoSinActa, $puntoReciente
        ) {
            $antes = array_map(fn($id) => $cuantas('reuniones_pasos', $id), [$vieja, $sinActa, $reciente]);
            // E-69: un adjunto de cada punto. Se va solo el del que se borra.
            $carpeta = __DIR__ . '/../../storage/reuniones/';
            foreach ([$puntoViejo, $puntoReciente] as $punto) {
                file_put_contents("{$carpeta}adjunto-prueba-{$punto}.pdf", '%PDF-1.4');
                $db->exec("INSERT INTO reuniones_adjuntos (id_punto, nombre, archivo, autor_nombre) VALUES ({$punto}, 'x', 'adjunto-prueba-{$punto}.pdf', 'x')");
            }
            $respuesta = $admin->json($rutaRondas, ['rondas' => [RONDA_ANTIGUA_PRUEBAS]]);
            $quedan = array_sum(array_map(fn($tabla) => $cuantas($tabla, $vieja), ['reuniones_pasos', 'reuniones_respuestas_inicio',
                'reuniones_asistencia', 'reuniones_tareas_revisiones', 'reuniones_apartados', 'reuniones_apartados_quitados']));
            $puntos = $db->query("SELECT GROUP_CONCAT(id ORDER BY id) FROM reuniones_puntos WHERE id IN ({$puntoViejo}, {$puntoSinActa}, {$puntoReciente})")->fetchColumn();
            $tareas = $db->query("SELECT GROUP_CONCAT(id_punto ORDER BY id_punto) FROM reuniones_tareas WHERE id_punto IN ({$puntoViejo}, {$puntoSinActa}, {$puntoReciente})")->fetchColumn();
            $encargado = $db->query("SELECT encargado_nombre FROM reuniones WHERE id = {$vieja}")->fetchColumn();
            $detalle = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'rondas_vencidas' ORDER BY id DESC LIMIT 1")->fetchColumn();
            $despues = $ronda();
            clearstatcache();
            $adjuntos = array_map(fn($punto) => is_file("{$carpeta}adjunto-prueba-{$punto}.pdf"), [$puntoViejo, $puntoReciente]);
            @unlink("{$carpeta}adjunto-prueba-{$puntoReciente}.pdf");
            $db->exec("DELETE FROM reuniones_adjuntos WHERE id_punto = {$puntoReciente}");
            return $adjuntos === [false, true] && $respuesta['codigo'] === 200 && $respuesta['json']['reuniones'] === 1 && $antes === [2, 2, 2] && $quedan === 0
                && $puntos === "{$puntoSinActa},{$puntoReciente}" && $tareas === $puntos && $encargado === null && str_contains($detalle, '1 reuniones')
                && array_map(fn($id) => $cuantas('reuniones_pasos', $id), [$vieja, $sinActa, $reciente]) === [0, 2, 2]
                && $despues['reuniones'] === 0 && $despues['reuniones_sin_acta'] === 1
                ?: json_encode([$respuesta['texto'], $antes, $quedan, $puntos, $tareas, $encargado, $detalle, $despues]);
        });
        prueba('CNS-04', 'De esa reunión se siguen abriendo los dos PDF; no sale en Puntos y su acta ya no se corrige (409)', function () use ($pdf, $reu, $ver, $admin, $comite, $db, $rutaReuniones, $vieja) {
            $acta = (int) $db->query("SELECT id FROM reuniones_actas WHERE id_reunion = {$vieja}")->fetchColumn();
            $ids = fn(string $accion) => array_column(array_merge(...array_column($admin->get($rutaReuniones . $accion)['json']['rondas'], 'reuniones')) ?: [], 'id');
            $pantalla = $ver($admin, $vieja);
            return str_starts_with($pdf($admin, $acta)['texto'], '%PDF-') && str_starts_with($pdf($comite, $acta)['texto'], '%PDF-')
                && in_array($vieja, $ids('actas'), true) && !in_array($vieja, $ids('puntos'), true) && $pantalla['reunion']['contenido_borrado'] === true
                && $pantalla['yo']['puede_reabrir'] === false && $reu($admin, 'reabrir_acta', ['id' => $vieja])['codigo'] === 409
                ?: json_encode([$ids('actas'), $ids('puntos'), $pantalla['yo'] ?? null]);
        });
        prueba('CNS-05', 'Al borrar la cuenta de quien participó, su nombre se queda en la reunión', function () use ($db, $sinActa, $puntoSinActa) {
            $db->exec("INSERT INTO usuarios (nombre, apellidos, email, telefono, contraseña) VALUES ('Persona', 'Borrada', 'cns05" . DOMINIO_PRUEBAS . "', '600000000', 'x')");
            $id = (int) $db->lastInsertId();
            $db->exec("INSERT INTO reuniones_asistencia (id_reunion, id_usuario, usuario_nombre, asistio) VALUES ({$sinActa}, {$id}, 'Persona Borrada', 1)");
            $db->exec("UPDATE reuniones_puntos SET id_autor = {$id}, autor_nombre = 'Persona Borrada' WHERE id = {$puntoSinActa}");
            $db->exec("DELETE FROM usuarios WHERE id = {$id}");
            $filas = [$db->query("SELECT id_usuario, usuario_nombre FROM reuniones_asistencia WHERE id_reunion = {$sinActa} AND usuario_nombre = 'Persona Borrada'")->fetch(PDO::FETCH_NUM),
                $db->query("SELECT id_autor, autor_nombre FROM reuniones_puntos WHERE id = {$puntoSinActa}")->fetch(PDO::FETCH_NUM)];
            return $filas === [[null, 'Persona Borrada'], [null, 'Persona Borrada']] ?: json_encode($filas);
        });
        foreach ([$vieja, $sinActa, $reciente] as $id) {
            $reu($admin, 'borrar_reunion', ['id' => $id]);
        }

        prueba('REP-10', 'Las tablas de reuniones no se leen ni se escriben por la API genérica, y no salen en el menú ni en los eventos', function () use ($admin) {
            $codigos = array_map(fn($tabla) => $admin->get('/api/superapi.php?ruta=tabla&tabla=' . $tabla)['codigo'],
                ['reuniones', 'reuniones_apartados', 'reuniones_apartados_quitados', 'reuniones_puntos', 'reuniones_pasos', 'reuniones_respuestas', 'reuniones_asistencia', 'reuniones_respuestas_inicio',
                    'reuniones_tareas', 'reuniones_tareas_para', 'reuniones_tareas_revisiones', 'reuniones_actas',
                    'reuniones_adjuntos', 'reuniones_encuestas', 'reuniones_encuestas_opciones', 'reuniones_encuestas_votantes', 'reuniones_encuestas_votos']);
            $menu = $admin->get('/api/superapi.php?ruta=entidades')['json'];
            return $codigos === array_fill(0, 17, 403) && !array_filter($menu, fn($tabla) => str_starts_with($tabla, 'reuniones'))
                ?: json_encode([$codigos, $menu]);
        });
        echo "\nReuniones: archivos y encuestas (E-69)\n";
        $db->exec("DELETE FROM reuniones WHERE estado IN ('abierta', 'en_curso')");
        $idR = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enDias(2)])['json']['id'];
        [$pComun, $pOculto, $pSinNada] = array_map(fn($ped) => (int) $reu($scouter, 'guardar_punto',
            ['titulo' => $marca . 'adjuntos', 'reunion' => $idR, 'pedagogico' => $ped])['json']['id'], [false, true, false]);
        $subir = fn(ClienteHttp $cliente, int $punto, string $archivo, string $nombre, string $mostrar = '') => $cliente->post(
            $rutaReuniones . 'subir_adjunto', ['punto' => (string) $punto, 'nombre' => $mostrar, 'archivo' => new CURLFile($archivo, 'image/png', $nombre)]);
        $bajar = fn(ClienteHttp $cliente, int $id) => $cliente->get($rutaReuniones . 'adjunto&id=' . $id);
        $archivosDe = fn(int $punto) => $db->query("SELECT archivo FROM reuniones_adjuntos WHERE id_punto = {$punto} AND archivo IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $enDisco = function (string $archivo): bool {
            clearstatcache();
            return is_file(__DIR__ . '/../../storage/reuniones/' . $archivo);
        };
        [$adComun, $adOculto, $eVisible, $eAnonima, $eOculta] = [0, 0, 0, 0, 0];
        prueba('ADJ-01', 'Un archivo se sube y se ve; con otro contenido o con la extensión cambiada → 415, sin archivo → 400, y no queda nada en el disco', function () use ($subir, $bajar, $reu, $punto, $scouter, $comite, $pComun, $idR, $imagen, $falsa, $rutaReuniones, $archivosDe, $enDisco, &$adComun) {
            $bien = $subir($scouter, $pComun, $imagen, 'cartel "a".png', 'Cartel');
            $adComun = (int) ($bien['json']['id'] ?? 0);
            $codigos = [$subir($scouter, $pComun, $falsa, 'falsa.png')['codigo'], $subir($scouter, $pComun, $falsa, 'falsa.pdf')['codigo'],
                $subir($scouter, $pComun, $imagen, 'cartel.pdf')['codigo'], $subir($scouter, $pComun, $imagen, 'cartel.php')['codigo'],
                $scouter->post($rutaReuniones . 'subir_adjunto', ['punto' => (string) $pComun])['codigo']];
            $archivos = $archivosDe($pComun);
            $visto = $punto($comite, $idR, $pComun)['adjuntos'];
            $bajado = $bajar($comite, $adComun);
            return $bien['codigo'] === 200 && $codigos === [415, 415, 415, 415, 400] && count($archivos) === 1 && $enDisco($archivos[0])
                && !str_contains($archivos[0], 'cartel') && array_column($visto, 'nombre') === ['Cartel'] && !isset($visto[0]['archivo'])
                && $bajado['codigo'] === 200 && $bajado['texto'] === file_get_contents($imagen) ?: json_encode([$bien, $codigos, $archivos, $visto, $bajado['codigo']]);
        });
        prueba('ADJ-02', 'Un enlace solo puede ser de una página web (400)', function () use ($reu, $punto, $scouter, $comite, $pComun, $idR) {
            $poner = fn($enlace) => $reu($scouter, 'guardar_enlace', ['punto' => $pComun, 'enlace' => $enlace])['codigo'];
            $codigos = array_map($poner, ['javascript:alert(1)', 'data:text/html,x', 'ejemplo.org', 'https://', 'https://a b', "https://x\njavascript:x", 'https://yo:clave@ejemplo.org', ['x'], null, 'https://ejemplo.org/ruta?a=1#ñ']);
            $enlaces = array_filter(array_column($punto($comite, $idR, $pComun)['adjuntos'], 'enlace'));
            return $codigos === [...array_fill(0, 9, 400), 200] && array_values($enlaces) === ['https://ejemplo.org/ruta?a=1#ñ'] ?: json_encode([$codigos, $enlaces]);
        });
        prueba('ADJ-03', 'El comité no abre, ni quita, ni añade nada en un punto pedagógico, ni con su dirección: lo mismo que si no existiera (404)', function () use ($subir, $bajar, $reu, $ver, $scouter, $comite, $tutor, $pOculto, $pComun, $idR, $imagen, $adComun, &$adOculto) {
            $adOculto = (int) $subir($scouter, $pOculto, $imagen, 'x.png', 'SecretoAdjunto69')['json']['id'];
            $pedir = fn(int $id, int $punto) => array_map(fn($r) => [$r['codigo'], $r['json']], [$bajar($comite, $id), $reu($comite, 'borrar_adjunto', ['id' => $id]),
                $subir($comite, $punto, $imagen, 'x.png'), $reu($comite, 'guardar_enlace', ['punto' => $punto, 'enlace' => 'https://ejemplo.org'])]);
            [$real, $falso] = [$pedir($adOculto, $pOculto), $pedir(999999, 999999)];
            $ajeno = [$reu($comite, 'borrar_adjunto', ['id' => $adComun])['codigo'], $subir($comite, $pComun, $imagen, 'x.png')['codigo'], $bajar($tutor, $adComun)['codigo']];
            return $real === $falso && array_column($real, 0) === [404, 404, 404, 404] && $ajeno === [403, 403, 403] && $bajar($scouter, $adOculto)['codigo'] === 200
                && !str_contains(json_encode($ver($comite, $idR)), 'SecretoAdjunto69') ?: json_encode([$real, $falso, $ajeno]);
        });
        prueba('ADJ-04', 'Hasta 10 por punto; al quitar uno, o borrar el punto, se va su archivo del disco', function () use ($subir, $reu, $db, $scouter, $pSinNada, $imagen, $archivosDe, $enDisco) {
            $codigos = array_map(fn() => $subir($scouter, $pSinNada, $imagen, 'x.PNG')['codigo'], range(1, 11));
            $archivos = $archivosDe($pSinNada);
            $id = (int) $db->query("SELECT MIN(id) FROM reuniones_adjuntos WHERE id_punto = {$pSinNada}")->fetchColumn();
            $quitar = $reu($scouter, 'borrar_adjunto', ['id' => $id])['codigo'];
            $primero = $enDisco($archivos[0]);
            $borrar = $reu($scouter, 'borrar_punto', ['id' => $pSinNada])['codigo'];
            return $codigos === [...array_fill(0, 10, 200), 409] && count($archivos) === 10 && $quitar === 200 && !$primero && $borrar === 200
                && !array_filter($archivos, $enDisco) ?: json_encode([$codigos, $quitar, $primero, $borrar]);
        });
        $encuestaDe = fn(ClienteHttp $cliente, int $id) => array_column(array_merge(...array_column($ver($cliente, $idR)['puntos'], 'encuestas')), null, 'id')[$id] ?? null;
        $votar = fn(ClienteHttp $cliente, int $id, $opciones) => $reu($cliente, 'votar', ['id' => $id, 'opciones' => $opciones])['codigo'];
        prueba('ENC-01', 'Solo el encargado la lanza, con la reunión en curso; entre 2 y 10 opciones distintas (400)', function () use ($reu, $scouter, $admin, $comite, $pComun, $idR, &$eVisible, &$eAnonima) {
            $crear = fn($cliente, array $mas = []) => $reu($cliente, 'crear_encuesta', $mas + ['punto' => $pComun, 'reunion' => $idR, 'pregunta' => '¿Dónde vamos?', 'opciones' => ['Sierra', ' Sierra ', 'Playa', '']]);
            $antes = $crear($scouter)['codigo'];
            $reu($scouter, 'iniciar_reunion', ['id' => $idR]);
            $codigos = [$antes, $crear($admin)['codigo'], $crear($comite)['codigo'], $crear($scouter, ['pregunta' => ' '])['codigo'], $crear($scouter, ['opciones' => ['a', 'a']])['codigo'],
                $crear($scouter, ['opciones' => 'x'])['codigo'], $crear($scouter, ['opciones' => range(1, 11)])['codigo'], $crear($scouter, ['opciones' => array_map(strval(...), range(1, 11))])['codigo']];
            $eVisible = (int) $crear($scouter)['json']['id'];
            $eAnonima = (int) $crear($scouter, ['anonima' => true, 'varias' => true, 'opciones' => ['A', 'B', 'C']])['json']['id'];
            return $codigos === [409, 403, 403, 400, 400, 400, 400, 400] && $eVisible && $eAnonima ?: json_encode($codigos);
        });
        prueba('ENC-02', 'Vota quien participa, una vez: si vota otra, cambia su voto; no valen opciones de otra encuesta ni dos en una de una opción', function () use ($votar, $encuestaDe, $reu, $scouter, $comite, $tutor, $eVisible, $eAnonima, $idR) {
            [$sierra, $playa] = array_column($encuestaDe($scouter, $eVisible)['opciones'], 'id');
            $ajena = $encuestaDe($scouter, $eAnonima)['opciones'][0]['id'];
            $codigos = [$votar($comite, $eVisible, [$sierra]), $votar($tutor, $eVisible, [$sierra])];
            $reu($comite, 'entrar', ['id' => $idR, 'papel' => 'participante']);
            array_push($codigos, $votar($comite, $eVisible, [$sierra, $playa]), $votar($comite, $eVisible, [$ajena]), $votar($comite, $eAnonima, []), $votar($comite, $eVisible, 'x'),
                $votar($comite, $eVisible, [$sierra]), $votar($comite, $eVisible, []));
            $retirado = $encuestaDe($comite, $eVisible);
            array_push($codigos, $votar($comite, $eVisible, [$playa]), $votar($comite, $eVisible, [$playa, $playa]), $votar($scouter, $eVisible, [$playa]));
            $visto = $encuestaDe($comite, $eVisible);
            return $codigos === [403, 403, 400, 400, 400, 400, 200, 200, 200, 200, 200] && $retirado['votantes'] === 0 && !$retirado['he_votado'] && $visto['votantes'] === 2 && array_column($visto['opciones'], 'votos') === [0, 2]
                && count($visto['opciones'][1]['nombres']) === 2 && $visto['opciones'][1]['propia'] === true && $visto['he_votado'] ?: json_encode([$codigos, $visto]);
        });
        prueba('ENC-03', 'Anónima: un solo voto (409), ninguna tabla dice quién votó qué y el resultado no se ve hasta cerrarla', function () use ($votar, $encuestaDe, $db, $reu, $scouter, $comite, $admin, $eAnonima) {
            [$a, $b, $c] = array_column($encuestaDe($scouter, $eAnonima)['opciones'], 'id');
            $codigos = [$votar($comite, $eAnonima, [$a, $b]), $votar($comite, $eAnonima, [$c]), $votar($scouter, $eAnonima, [$a])];
            $abierta = $encuestaDe($scouter, $eAnonima);
            $votos = (int) $db->query("SELECT COUNT(*) FROM reuniones_encuestas_votos v JOIN reuniones_encuestas_opciones o ON o.id = v.id_opcion WHERE o.id_encuesta = {$eAnonima}")->fetchColumn();
            // Cualquier columna de una persona, en las tablas de encuestas, está lejos de la opción.
            $juntas = $db->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'reuniones_encuestas%'
                AND COLUMN_NAME IN ('id_usuario', 'id_opcion') GROUP BY TABLE_NAME HAVING COUNT(*) = 2")->fetchAll(PDO::FETCH_COLUMN);
            $codigos[] = $reu($admin, 'cerrar_encuesta', ['id' => $eAnonima])['codigo'];
            $codigos[] = $reu($scouter, 'cerrar_encuesta', ['id' => $eAnonima])['codigo'];
            $codigos[] = $votar($admin, $eAnonima, [$c]);
            $cerrada = $encuestaDe($comite, $eAnonima);
            return $codigos === [200, 409, 200, 403, 200, 403] && array_column($abierta['opciones'], 'votos') === [null, null, null] && $abierta['votantes'] === 2
                && $votos === 0 && $juntas === ['reuniones_encuestas_votos'] && array_column($cerrada['opciones'], 'votos') === [2, 1, 0]
                && array_merge(...array_column($cerrada['opciones'], 'nombres')) === [] ?: json_encode([$codigos, $abierta, $votos, $juntas, $cerrada]);
        });
        prueba('ENC-04', 'La de un punto pedagógico no la ve ni la vota el comité (404), y no le avisa de ningún cambio', function () use ($votar, $encuestaDe, $db, $reu, $ver, $scouter, $comite, $pOculto, $idR, &$eOculta) {
            $comun = fn() => $db->query("SELECT version_comun FROM reuniones WHERE id = {$idR}")->fetchColumn();
            $antes = $comun();
            $eOculta = (int) $reu($scouter, 'crear_encuesta', ['punto' => $pOculto, 'reunion' => $idR, 'pregunta' => 'SecretoEncuesta69', 'opciones' => ['a', 'b']])['json']['id'];
            $opcion = $encuestaDe($scouter, $eOculta)['opciones'][0]['id'];
            $votar($scouter, $eOculta, [$opcion]);
            $quieta = $antes === $comun();
            [$real, $falsa] = array_map(fn($id) => $reu($comite, 'votar', ['id' => $id, 'opciones' => [$opcion]]), [$eOculta, 999999]);
            return $quieta && $real['codigo'] === 404 && $real['json'] === $falsa['json'] && !str_contains(json_encode($ver($comite, $idR)), 'SecretoEncuesta69')
                ?: json_encode([$quieta, $real, $falsa]);
        });
        prueba('ENC-05', 'Al terminar se cierran, y el acta lleva el resultado y los archivos, en cada versión lo suyo', function () use ($votar, $encuestaDe, $db, $reu, $admin, $scouter, $comite, $rutaReuniones, $idR, $eVisible, $pComun) {
            $borrar = $reu($scouter, 'borrar_punto', ['id' => $pComun])['codigo'];
            $reu($scouter, 'terminar_reunion', ['id' => $idR, 'mover' => false]);
            $visto = $encuestaDe($comite, $eVisible);
            $tarde = [$votar($comite, $eVisible, [$visto['opciones'][0]['id']]), $reu($scouter, 'borrar_encuesta', ['id' => $eVisible])['codigo']];
            $archivar = $reu($admin, 'archivar_acta', ['id' => $idR])['codigo'];
            $acta = (int) $db->query("SELECT MAX(id) FROM reuniones_actas WHERE id_reunion = {$idR}")->fetchColumn();
            [$todo, $parte] = array_map(fn($cliente) => json_encode($cliente->get($rutaReuniones . 'hoja_acta&id=' . $acta)['json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), [$scouter, $comite]);
            return $borrar === 409 && $visto['cerrada'] && $tarde === [409, 409] && $archivar === 200 && str_contains($parte, '- Playa: 2 votos (') && str_contains($parte, '- A: 2 votos\\n')
                && str_contains($parte, 'https://ejemplo.org/ruta') && str_contains($parte, '- Cartel') && !str_contains($parte, 'Secreto')
                && str_contains($todo, 'SecretoEncuesta69') && str_contains($todo, 'SecretoAdjunto69') ?: json_encode([$borrar, $tarde, $archivar, $parte]);
        });
        prueba('ADJ-05', 'Al borrar la reunión se van también los archivos de sus puntos', function () use ($reu, $admin, $idR, $pComun, $pOculto, $archivosDe, $enDisco) {
            $archivos = [...$archivosDe($pComun), ...$archivosDe($pOculto)];
            $antes = count(array_filter($archivos, $enDisco));
            $codigo = $reu($admin, 'borrar_reunion', ['id' => $idR])['codigo'];
            return $antes === 2 && $codigo === 200 && !array_filter($archivos, $enDisco) ?: json_encode([$archivos, $antes, $codigo]);
        });

        echo "\nReuniones: avisos (E-71)\n";
        $db->exec("DELETE FROM reuniones WHERE estado IN ('abierta', 'en_curso')");
        $deReuniones = fn(ClienteHttp $cliente) => array_values(array_filter($cliente->get('/api/superapi.php?ruta=avisos')['json']['avisos'] ?? [],
            fn($aviso) => preg_match('/^(reunion|tarea|acta)_/', $aviso['tipo'])));
        $idsDe = fn(ClienteHttp $cliente, string $tipo) => array_values(preg_grep("/^{$tipo}:/", array_column($deReuniones($cliente), 'id')));
        $enHoras = fn(int $horas) => (new DateTimeImmutable("+{$horas} hours"))->format('Y-m-d\TH:i');
        $rCerca = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enHoras(20), 'lugar' => 'Local'])['json']['id'];
        $rLejos = (int) $reu($scouter, 'guardar_reunion', ['fecha' => $enHoras(200)])['json']['id'];
        prueba('AVR-01', 'Reunión nueva hasta que se contesta, y próxima si falta menos de un día, menos a quien no va; el tutor no recibe ninguno', function () use ($reu, $idsDe, $deReuniones, $scouter, $comite, $tutor, $rCerca, $rLejos, $enHoras) {
            $antes = array_map(fn($cliente) => [count($idsDe($cliente, 'reunion_proxima')), count($idsDe($cliente, 'reunion_nueva'))], [$scouter, $comite]);
            $reu($comite, 'avisar_asistencia', ['id' => $rLejos, 'ira' => true]);
            $reu($comite, 'avisar_asistencia', ['id' => $rCerca, 'ira' => false]);
            $despues = [$idsDe($comite, 'reunion_nueva'), $idsDe($comite, 'reunion_proxima')];
            $id = $idsDe($scouter, 'reunion_nueva');
            $reu($scouter, 'guardar_reunion', ['id' => $rLejos, 'fecha' => $enHoras(220)]);
            $cambiada = $idsDe($scouter, 'reunion_nueva');
            return $antes === [[1, 1], [1, 1]] && $despues === [[], []] && count($cambiada) === 1 && $cambiada !== $id && $deReuniones($tutor) === []
                ?: json_encode([$antes, $despues, $id, $cambiada]);
        });
        prueba('AVR-02', 'Tarea nueva, que vence y vencida; la de un punto pedagógico no llega al comité, y ningún aviso dice de qué trata', function () use ($db, $reu, $ver, $idsDe, $deReuniones, $scouter, $comite, $rCerca, $marca) {
            $puntos = array_map(fn($ped) => (int) $reu($scouter, 'guardar_punto', ['titulo' => 'SecretoAviso71', 'reunion' => $rCerca, 'pedagogico' => $ped])['json']['id'], [false, true]);
            $personas = $db->query("SELECT id FROM usuarios WHERE email IN ('scouter" . DOMINIO_PRUEBAS . "', 'comite" . DOMINIO_PRUEBAS . "')")->fetchAll(PDO::FETCH_COLUMN);
            $ids = [];
            foreach ([[0, 10], [0, 1], [0, -2], [1, 1]] as [$cual, $dias]) {
                $db->prepare("INSERT INTO reuniones_tareas (id_punto, id_origen, texto, fecha_limite, estado) VALUES (?, ?, 'SecretoAviso71', ?, 'pendiente')")
                    ->execute([$puntos[$cual], $rCerca, (new DateTimeImmutable("{$dias} days"))->format('Y-m-d')]);
                $ids[] = $tarea = (int) $db->lastInsertId();
                foreach ($personas as $persona) {
                    $db->exec("INSERT INTO reuniones_tareas_para (id_tarea, id_usuario, nombre) VALUES ({$tarea}, {$persona}, 'x')");
                }
            }
            $numeros = fn($cliente, $tipo) => array_values(array_intersect($ids, array_map(fn($id) => (int) explode(':', $id)[1], $idsDe($cliente, $tipo))));
            $todo = json_encode([$deReuniones($scouter), $deReuniones($comite)]);
            return count($personas) === 2 && $numeros($scouter, 'tarea_nueva') === [$ids[0]] && $numeros($comite, 'tarea_nueva') === [$ids[0]]
                && $numeros($scouter, 'tarea_vence') === array_slice($ids, 1) && $numeros($comite, 'tarea_vence') === [$ids[1], $ids[2]]
                && !str_contains($todo, 'SecretoAviso71') && !str_contains($todo, 'avisos.') ?: $todo;
        });
        prueba('AVR-03', 'Acta disponible al archivarla, a monitores y comité; con las reuniones apagadas no hay avisos ni se pueden elegir', function () use ($reu, $db, $idsDe, $deReuniones, $scouter, $comite, $admin, $rCerca, $rutaConfig) {
            $antes = count($idsDe($comite, 'acta_disponible'));
            $reu($scouter, 'iniciar_reunion', ['id' => $rCerca]);
            $reu($scouter, 'terminar_reunion', ['id' => $rCerca, 'mover' => false]);
            $sinArchivar = count($idsDe($comite, 'acta_disponible'));
            $archivada = $reu($admin, 'archivar_acta', ['id' => $rCerca])['codigo'];
            $acta = (int) $db->query("SELECT MAX(id) FROM reuniones_actas WHERE id_reunion = {$rCerca}")->fetchColumn();
            $llega = array_map(fn($cliente) => in_array("acta_disponible:{$acta}", $idsDe($cliente, 'acta_disponible'), true), [$scouter, $comite]);
            $tipos = fn() => count(preg_grep('/^(reunion|tarea|acta)_/', array_keys($scouter->get('/api/cuenta.php?accion=avisos')['json']['preferencias'] ?? [])));
            $con = $tipos();
            $admin->json($rutaConfig, ['reuniones_activas' => false]);
            $apagado = [$tipos(), $deReuniones($scouter)];
            $admin->json($rutaConfig, ['reuniones_activas' => true]);
            return $sinArchivar === $antes && $archivada === 200 && $llega === [true, true] && $con === 5 && $apagado === [0, []]
                ?: json_encode([$antes, $sinArchivar, $archivada, $llega, $con, $apagado]);
        });
        $db->exec("DELETE FROM reuniones WHERE id IN ({$rCerca}, {$rLejos})");

        prueba('REP-11', 'Al borrar a una persona, su punto se queda con su nombre', function () use ($base, $db, $reu, $ver, $scouter, $marca) {
            $id = crearUsuario($db, 'autorborrado', 'scouter', '699000063');
            $autor = new ClienteHttp($base);
            $autor->iniciarSesion('autorborrado' . DOMINIO_PRUEBAS);
            $reu($autor, 'guardar_punto', ['titulo' => $marca . 'huérfano']);
            $leer = fn() => array_column($ver($scouter)['espera'], 'autor', 'titulo')[$marca . 'huérfano'] ?? null;
            $antes = $leer();
            $db->exec("DELETE FROM usuarios WHERE id = {$id}");
            return $antes !== null && $antes === $leer() ?: json_encode([$antes, $leer()]);
        });
    } finally {
        $admin->json($rutaConfig, ['reuniones_activas' => $reunionesAntes, 'reuniones_dia' => $habituales['reuniones_dia'],
            'reuniones_hora' => $habituales['reuniones_hora'], 'reuniones_lugar' => $habituales['reuniones_lugar']]);
        foreach ($db->query("SELECT ra.archivo_monitores, ra.archivo_comite FROM reuniones_actas ra JOIN reuniones r ON r.id = ra.id_reunion
                JOIN usuarios u ON u.id = r.creada_por WHERE u.email LIKE '%" . DOMINIO_PRUEBAS . "'")->fetchAll(PDO::FETCH_NUM) as $archivos) {
            array_map(fn($archivo) => borrarDeAlmacen('reuniones', $archivo), $archivos);
        }
        $db->exec("DELETE FROM reuniones_puntos WHERE titulo LIKE 'Prueba E-63 %' OR titulo = 'SecretoPedagogico63'");
        $db->exec("DELETE FROM reuniones_apartados WHERE nombre LIKE 'Prueba E-63 %'");
        $db->exec("DELETE r FROM reuniones r JOIN usuarios u ON u.id = r.creada_por WHERE u.email LIKE '%" . DOMINIO_PRUEBAS . "'");
    }
    prueba('REU-06', 'Reparto de los permisos: el de la decisión, y Actas solo añade revisar las actas', function () use ($base, $db, $scouter, $comite, $tutor, $admin, $permisosDe) {
        crearUsuario($db, 'comiteactas', ['comite', 'actas'], '699000062');
        $actas = new ClienteHttp($base);
        $actas->iniciarSesion('comiteactas' . DOMINIO_PRUEBAS);
        $de = fn($cliente) => array_values(array_filter($permisosDe($cliente), fn($permiso) => str_starts_with($permiso, 'reuniones.')));
        $reparto = [$de($admin), $de($scouter), $de($comite), $de($actas), $de($tutor)];
        return $reparto === [
            ['reuniones.borrar', 'reuniones.gestionar', 'reuniones.participar', 'reuniones.revisar_actas', 'reuniones.ver_pedagogicos'],
            ['reuniones.gestionar', 'reuniones.participar', 'reuniones.ver_pedagogicos'],
            ['reuniones.participar'],
            ['reuniones.participar', 'reuniones.revisar_actas'],
            [],
        ] ?: json_encode($reparto);
    });
    prueba('REU-07', 'La migración pone los mismos permisos que una instalación nueva y se puede repetir', function () use ($db, $raiz) {
        $leer = fn() => $db->query("SELECT CONCAT(codigo_rol, ' ', codigo_permiso) FROM roles_permisos
            WHERE codigo_permiso LIKE 'reuniones.%' ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
        $antes = $leer();
        $db->exec("DELETE FROM roles_permisos WHERE codigo_permiso LIKE 'reuniones.%'");
        $db->exec("DELETE FROM permisos WHERE codigo LIKE 'reuniones.%'");
        $ruta = $raiz . '/server/data/migraciones/2026-12-permisos-reuniones.sql';
        $borrar = $raiz . '/server/data/migraciones/2026-12-permiso-borrar-reuniones.sql';
        foreach ([$ruta, $ruta, $borrar, $borrar] as $migracion) {
            ejecutarMigracionSql($db, $migracion);
        }
        return count($antes) === 10 && $leer() === $antes ?: json_encode([$antes, $leer()]);
    });

    echo "\nFacturas en tablero (E-05)\n";
    $facturaNueva = (int) $db->query("SELECT id FROM facturas WHERE concepto = 'Factura nueva de prueba'")->fetchColumn();
    prueba('FAC-01', 'Crear una factura sin imagen → 400', fn() => esperar($apiFacturas($scouter, 'crear', $camposFactura('Sin imagen')), 400));
    prueba('FAC-02', 'Crear una factura con un archivo que no es imagen → 415', fn() => esperar(
        $apiFacturas($scouter, 'crear', $conImagen($camposFactura('Imagen falsa'), $falsa)), 415));
    prueba('FAC-03', 'Datos incompletos → 400', fn() => esperar($apiFacturas($scouter, 'crear', $conImagen(['concepto' => 'Incompleta'])), 400));
    prueba('FAC-04', 'El monitor solo lista las suyas y no puede cambiar estados', function () use ($scouter, $scouterId) {
        $datos = $scouter->get('/api/facturas.php?accion=listar')['json'] ?? [];
        $ajenas = array_filter($datos['facturas'] ?? [], fn($factura) => (int) $factura['responsable_id'] !== $scouterId);
        return !$ajenas && ($datos['permisos']['cambiar_estado'] ?? true) === false && count($datos['facturas'] ?? []) >= 2
            ?: count($ajenas) . ' ajenas';
    });
    prueba('FAC-05', 'El monitor ve la imagen de su factura y no la de otra (403)', function () use ($scouter, $tesorero, $facturaNueva) {
        $propia = $scouter->get('/api/facturas.php?accion=imagen&id=' . $facturaNueva);
        $ajena = (new ClienteHttp($GLOBALS['base']))->get('/api/facturas.php?accion=imagen&id=' . $facturaNueva)['codigo'];
        $tesoreria = $tesorero->get('/api/facturas.php?accion=imagen&id=' . $facturaNueva)['codigo'];
        return $propia['codigo'] === 200 && ($propia['cabeceras']['content-type'] ?? '') === 'image/png'
            && $ajena === 401 && $tesoreria === 200 ?: "propia {$propia['codigo']}, sin sesión {$ajena}, tesorería {$tesoreria}";
    });
    prueba('FAC-06', 'Otro monitor no ve la imagen de una factura ajena → 403', function () use ($base, $facturaNueva) {
        $otro = new ClienteHttp($base);
        $otro->iniciarSesion('monitor2' . DOMINIO_PRUEBAS);
        return esperar($otro->get('/api/facturas.php?accion=imagen&id=' . $facturaNueva), 403);
    });
    prueba('FAC-07', 'El monitor no edita su factura cuando ya está revisada → 403', function () use ($apiFacturas, $scouter, $tesorero, $facturaNueva, $camposFactura) {
        $apiFacturas($tesorero, 'estado', ['id' => (string) $facturaNueva, 'estado' => 'revisada']);
        return esperar($apiFacturas($scouter, 'editar', $camposFactura('Tarde', ['id' => (string) $facturaNueva])), 403);
    });
    prueba('FAC-08', 'Una factura pagada no la edita ni la borra nadie, ni el administrador (409)', function () use ($apiFacturas, $admin, $tesorero, $facturaNueva, $camposFactura) {
        $apiFacturas($tesorero, 'estado', ['id' => (string) $facturaNueva, 'estado' => 'pagada']);
        $editar = $apiFacturas($admin, 'editar', $camposFactura('Cambio', ['id' => (string) $facturaNueva]))['codigo'];
        $borrar = $apiFacturas($admin, 'borrar', ['id' => (string) $facturaNueva])['codigo'];
        return $editar === 409 && $borrar === 409 ?: "editar {$editar}, borrar {$borrar}";
    });
    prueba('FAC-09', 'Tesorería puede devolver una factura pagada a revisada', function () use ($apiFacturas, $tesorero, $facturaNueva, $estadoFactura) {
        $respuesta = $apiFacturas($tesorero, 'estado', ['id' => (string) $facturaNueva, 'estado' => 'revisada']);
        return esperar($respuesta, 200) === true && $estadoFactura($facturaNueva)['estado'] === 'revisada' ?: $respuesta['texto'];
    });
    prueba('FAC-10', 'Las rutas genéricas ya no escriben facturas → 400', function () use ($admin, $facturaScouter) {
        $editar = $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'facturas', 'id' => (string) $facturaScouter, 'datos' => '{}'])['codigo'];
        $borrar = $admin->post('/api/superapi.php?ruta=borrar', ['tabla' => 'facturas', 'id' => (string) $facturaScouter])['codigo'];
        return $editar === 400 && $borrar === 400 ?: "editar {$editar}, borrar {$borrar}";
    });
    prueba('FAC-11', 'El monitor borra su factura pendiente y su imagen', function () use ($apiFacturas, $scouter, $db, $camposFactura, $conImagen) {
        $apiFacturas($scouter, 'crear', $conImagen($camposFactura('Para borrar')));
        $factura = $db->query("SELECT id, imagen_factura FROM facturas WHERE concepto = 'Para borrar'")->fetch();
        $respuesta = $apiFacturas($scouter, 'borrar', ['id' => (string) $factura['id']]);
        $archivo = __DIR__ . '/../../storage/facturas/' . $factura['imagen_factura'];
        return esperar($respuesta, 200) === true && !is_file($archivo) ?: 'código ' . $respuesta['codigo'] . ', archivo ' . (is_file($archivo) ? 'sigue' : 'borrado');
    });
    prueba('FAC-12', 'Un tutor no accede a las facturas → 403', fn() => esperar($tutor->get('/api/facturas.php?accion=listar'), 403));
    prueba('FAC-13', 'La imagen de una factura va a la carpeta de la ronda de compra y se mueve si cambia la fecha', function () use ($apiFacturas, $scouter, $db, $camposFactura, $conImagen) {
        $apiFacturas($scouter, 'crear', $conImagen($camposFactura('Factura que cambia de ronda')));
        $factura = $db->query("SELECT id, imagen_factura FROM facturas WHERE concepto = 'Factura que cambia de ronda'")->fetch();
        $editar = $apiFacturas($scouter, 'editar', $camposFactura('Factura que cambia de ronda', [
            'id' => (string) $factura['id'], 'fecha_compra' => '2025-03-01',
        ]));
        $despues = (string) $db->query('SELECT imagen_factura FROM facturas WHERE id = ' . (int) $factura['id'])->fetchColumn();
        $base = __DIR__ . '/../../storage/facturas/';
        return str_starts_with((string) $factura['imagen_factura'], '26-27/factura-' . $factura['id'] . '-')
            && esperar($editar, 200) === true && str_starts_with($despues, '24-25/') && is_file($base . $despues)
            && !is_file($base . $factura['imagen_factura'])
            ?: json_encode([$factura, $despues, $editar['texto']]);
    });
    prueba('FAC-14', 'La lista trae la ronda de cada factura (por la fecha de compra) y la ronda actual', function () use ($scouter) {
        $datos = $scouter->get('/api/facturas.php?accion=listar')['json'] ?? [];
        $rondas = array_column(array_filter((array) ($datos['facturas'] ?? []),
            fn($factura) => $factura['concepto'] === 'Factura que cambia de ronda'), 'ronda');
        return ($datos['ronda_actual'] ?? null) === rondaActual() && $rondas === ['24-25']
            ?: json_encode([$datos['ronda_actual'] ?? null, $rondas]);
    });

    echo "\nDocumentación de inscripción (E-14)\n";
    $comiteTesoreroId = (int) $db->query("SELECT id FROM usuarios WHERE email = 'comitetesorero" . DOMINIO_PRUEBAS . "'")->fetchColumn();
    $educandoAjenoId = crearEducando($db, '99999995Z', null, $comiteTesoreroId);
    $documentosApi = fn(ClienteHttp $cliente, string $accion, array $campos) =>
        $cliente->post('/api/documentos.php?accion=' . $accion, $campos);
    $entregar = fn(ClienteHttp $cliente, int $educando, string $archivo = '', string $codigo = 'prueba_doc') => $documentosApi($cliente, 'subir', [
        'id_educando' => (string) $educando, 'codigo' => $codigo,
        'archivo' => new CURLFile($archivo ?: $imagen, 'image/png', 'ficha.png'),
    ]);
    $estadoDocumentos = fn(ClienteHttp $cliente, int $educando) => $cliente->get('/api/documentos.php?accion=educando&id=' . $educando);
    $entregaPrueba = function (ClienteHttp $cliente, int $educando) use ($estadoDocumentos): ?array {
        foreach ($estadoDocumentos($cliente, $educando)['json']['documentos'] ?? [] as $documento) {
            if ($documento['codigo'] === 'prueba_doc') {
                return $documento['entrega'];
            }
        }
        return null;
    };
    // La circular de participación es configuración real del grupo: no se cambia, solo se
    // comprueba que se sirve si tiene plantilla y que da 404 si todavía no la tiene.
    $participacionConPlantilla = (bool) $db->query(
        "SELECT archivo_plantilla IS NOT NULL FROM documentos_base WHERE codigo = 'participacion'")->fetchColumn();
    prueba('DOC-01', 'La circular de participación en blanco se descarga (o 404 si aún no tiene plantilla)', fn() => esperar(
        $tutor->get('/api/documentos.php?accion=plantilla&codigo=participacion'), $participacionConPlantilla ? 200 : 404));
    prueba('DOC-02', 'Un documento sin plantilla → 404', function () use ($documentosApi, $admin, $tutor) {
        $crear = $documentosApi($admin, 'guardar_plantilla', ['codigo' => 'prueba_doc', 'nombre' => 'Ficha de prueba', 'obligatorio' => '1', 'activo' => '1']);
        return esperar($crear, 200) === true ? esperar($tutor->get('/api/documentos.php?accion=plantilla&codigo=prueba_doc'), 404) : $crear['texto'];
    });
    prueba('DOC-03', 'El administrador sube la plantilla y el tutor la descarga', function () use ($documentosApi, $admin, $tutor, $imagen) {
        $subir = $documentosApi($admin, 'guardar_plantilla', ['codigo' => 'prueba_doc', 'nombre' => 'Ficha de prueba',
            'obligatorio' => '1', 'activo' => '1', 'plantilla' => new CURLFile($imagen, 'image/png', 'plantilla.png')]);
        $descarga = $tutor->get('/api/documentos.php?accion=plantilla&codigo=prueba_doc');
        return esperar($subir, 200) === true && esperar($descarga, 200) === true ?: "subir {$subir['codigo']}, descargar {$descarga['codigo']}";
    });
    prueba('DOC-04', 'Un monitor no cambia las plantillas → 403', fn() => esperar($documentosApi($scouter, 'guardar_plantilla',
        ['codigo' => 'prueba_doc', 'nombre' => 'Cambiada']), 403));
    prueba('DOC-05', 'El tutor ve la documentación de su educando', function () use ($estadoDocumentos, $tutor, $educandoId) {
        $respuesta = $estadoDocumentos($tutor, $educandoId);
        $codigos = array_column($respuesta['json']['documentos'] ?? [], 'codigo');
        return esperar($respuesta, 200) === true && in_array('prueba_doc', $codigos, true)
            && ($respuesta['json']['puede_subir'] ?? false) && !($respuesta['json']['puede_revisar'] ?? true) ?: $respuesta['texto'];
    });
    prueba('DOC-06', 'El tutor no ve la documentación de otro educando → 403', fn() => esperar($estadoDocumentos($tutor, $educandoAjenoId), 403));
    prueba('DOC-07', 'El tutor entrega un documento y queda pendiente en la carpeta permanente del educando', function () use ($entregar, $tutor, $educandoId, $db) {
        $respuesta = $entregar($tutor, $educandoId);
        $fila = $db->query("SELECT estado, archivo FROM documentos_educando WHERE id_educando = {$educandoId} AND codigo_documento = 'prueba_doc'")->fetch();
        $partes = explode('/', (string) ($fila['archivo'] ?? ''));
        $ruta = __DIR__ . '/../../storage/documentos/' . ($fila['archivo'] ?? '');
        return esperar($respuesta, 200) === true && $fila['estado'] === 'pendiente' && count($partes) === 3
            && $partes[0] === 'permanente' && str_starts_with($partes[1], $educandoId . '-') && is_file($ruta)
            ?: json_encode($fila ?: $respuesta['texto']);
    });
    prueba('DOC-08', 'El tutor no entrega documentos de otro educando → 403', fn() => esperar($entregar($tutor, $educandoAjenoId), 403));
    prueba('DOC-09', 'Un archivo con formato no admitido → 415', fn() => esperar($entregar($tutor, $educandoId, $falsa), 415));
    prueba('DOC-10', 'El tutor no puede revisar → 403', function () use ($documentosApi, $tutor, $entregaPrueba, $educandoId) {
        $entrega = $entregaPrueba($tutor, $educandoId);
        return esperar($documentosApi($tutor, 'revisar', ['id' => (string) $entrega['id'], 'estado' => 'revisado']), 403);
    });
    prueba('DOC-11', 'Un monitor pide corrección (con observaciones obligatorias)', function () use ($documentosApi, $scouter, $entregaPrueba, $educandoId) {
        $id = (string) $entregaPrueba($scouter, $educandoId)['id'];
        $sinTexto = $documentosApi($scouter, 'revisar', ['id' => $id, 'estado' => 'corregir'])['codigo'];
        $conTexto = $documentosApi($scouter, 'revisar', ['id' => $id, 'estado' => 'corregir', 'observaciones' => 'Falta la firma'])['codigo'];
        $entrega = $entregaPrueba($scouter, $educandoId);
        return $sinTexto === 400 && $conTexto === 200 && $entrega['estado'] === 'corregir' && $entrega['observaciones'] === 'Falta la firma'
            ?: "sin texto {$sinTexto}, con texto {$conTexto}, " . json_encode($entrega);
    });
    prueba('DOC-12', 'Volver a entregar deja el documento pendiente y borra el archivo anterior', function () use ($entregar, $tutor, $educandoId, $db, $entregaPrueba) {
        $anterior = (string) $db->query("SELECT archivo FROM documentos_educando WHERE id_educando = {$educandoId} AND codigo_documento = 'prueba_doc'")->fetchColumn();
        $respuesta = $entregar($tutor, $educandoId);
        $entrega = $entregaPrueba($tutor, $educandoId);
        $borrado = !is_file(__DIR__ . '/../../storage/documentos/' . $anterior);
        return esperar($respuesta, 200) === true && $entrega['estado'] === 'pendiente' && $entrega['observaciones'] === null && $borrado
            ?: json_encode($entrega) . ($borrado ? '' : ' (el anterior sigue)');
    });
    prueba('DOC-13', 'Un monitor ve el documento y el acceso queda registrado', function () use ($scouter, $entregaPrueba, $educandoId, $registros) {
        $antes = $registros('documento_inscripcion', 'scouter');
        $respuesta = $scouter->get('/api/documentos.php?accion=ver&id=' . $entregaPrueba($scouter, $educandoId)['id']);
        return esperar($respuesta, 200) === true && $registros('documento_inscripcion', 'scouter') === $antes + 1 ?: 'sin registro';
    });
    prueba('DOC-15', 'Miniatura de una ficha: imagen para el monitor y su familia, y queda registrada; a otra familia, 403', function () use ($scouter, $tutor, $comiteTesorero, $db, $entregaPrueba, $entregar, $estadoDocumentos, $educandoId) {
        $entrega = $entregaPrueba($scouter, $educandoId);
        $ruta = '/api/documentos.php?accion=ver&vista=1&id=' . $entrega['id'];
        $respuesta = $scouter->get($ruta);
        $registro = $db->query('SELECT accion, detalle FROM registro_accesos ORDER BY id DESC LIMIT 1')->fetch();
        $codigos = [$respuesta['codigo'], $tutor->get($ruta)['codigo'], $comiteTesorero->get($ruta)['codigo']];
        return $entrega['vista'] === true && $codigos === [200, 200, 403] && str_starts_with($respuesta['texto'], "\x89PNG")
            && $registro['accion'] === 'previsualizar' && $registro['detalle'] === 'prueba_doc' ?: json_encode([$entrega, $codigos, $registro]);
    });
    prueba('DOC-14', 'La circular de los eventos es la del catálogo (o 404 si aún no tiene plantilla)', function () use ($tutor, $db, $eventoTropa, $participacionConPlantilla) {
        $db->prepare('UPDATE eventos SET circular = 1 WHERE id = ?')->execute([$eventoTropa]);
        $circular = $tutor->get('/api/archivo.php?tipo=circular&evento=' . $eventoTropa);
        $plantilla = $tutor->get('/api/documentos.php?accion=plantilla&codigo=participacion');
        return $participacionConPlantilla
            ? (esperar($circular, 200) === true && $circular['texto'] === $plantilla['texto'] ?: 'no coincide con la plantilla')
            : esperar($circular, 404);
    });

    echo "\nAlta con ficha de inscripción (E-84)\n";
    // Ficha ficticia con los nombres de campo de la plantilla de la FEV.
    $fichaPdf = function (array $textos, array $casillas = []): string {
        $correspondencia = CircularEvento::correspondencia('ficha_inscripcion');
        $botones = array_values(array_filter(array_keys($correspondencia), fn($campo) => str_starts_with($campo, 'Button')));
        $pdf = crearPdfFormulario(array_values(array_diff(array_keys($correspondencia), $botones)), $botones);
        return CircularPdf::rellenar($pdf, $textos + array_fill_keys($casillas, true));
    };
    $textosFicha = [
        'Text2' => 'Núria', 'Text3' => 'Ficha Prueba', 'Text5' => '3/4/2016', 'Text7' => '9999999-1 z',
        'Text8' => 'Calle Falsa 1', 'Text9' => '46001', 'Text10' => 'Valencia', 'Text11' => 'Valencia',
        'Text19' => 'Ana María de la Fuente Gil', 'Text20' => '+34 699 000 841', 'Text21' => 'fichaana' . DOMINIO_PRUEBAS, 'Text22' => '00000841-A',
        'Text23' => 'Luis Ficha Pons', 'Text24' => '699000842', 'Text25' => 'fichaluis' . DOMINIO_PRUEBAS, 'Text26' => '00000842B',
    ];
    $rutaFicha = tempnam(sys_get_temp_dir(), 'ingeriar-ficha-');
    file_put_contents($rutaFicha, $fichaPdf($textosFicha, ['Button27', 'Button30', 'Button31', 'Button32']));
    $alta = fn(ClienteHttp $cliente, string $accion, ?array $datos = null, ?string $archivo = null) => $documentosApi($cliente, 'alta_' . $accion,
        ($datos === null ? [] : ['datos' => json_encode($datos)])
        + ($accion === 'comprobar' ? [] : ['archivo' => new CURLFile($archivo ?? $rutaFicha, 'application/pdf', 'ficha.pdf')]));
    $datosAlta = fn(array $cambios = []) => array_replace_recursive([
        'educando' => ['nombre' => 'Núria', 'apellidos' => 'Ficha Prueba', 'DNI' => '99999991Z', 'naz' => '2016-04-03'],
        'domicilio' => ['direccion' => 'Calle Falsa 1', 'codigo_postal' => '46001', 'municipio' => 'Valencia', 'provincia' => 'Valencia'],
        'tutores' => [
            ['nombre' => 'Ana María', 'apellidos' => 'de la Fuente Gil', 'telefono' => '699000841', 'email' => 'fichaana' . DOMINIO_PRUEBAS,
                'DNI' => '00000841A', 'relacion' => 'madre', 'mismo_domicilio' => true],
            ['nombre' => 'Luis', 'apellidos' => 'Ficha Pons', 'telefono' => '699000842', 'email' => 'fichaluis' . DOMINIO_PRUEBAS,
                'DNI' => '00000842B', 'relacion' => 'padre', 'mismo_domicilio' => false],
        ],
        'permisos' => ['whatsapp' => 'si', 'volver_solo' => 'no', 'imagen' => 'si', 'vehiculo' => 'no'],
    ], $cambios);
    $deFicha = fn(string $sql) => $db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    $sinRastro = fn(string $dni) => $deFicha("SELECT id FROM educandos WHERE DNI = '{$dni}'") === [];
    prueba('ALT-01', 'Leer la ficha propone educando, tutores, domicilio y permisos; una casilla doble o sin marcar queda sin decidir', function () use ($alta, $scouter, $sinRastro) {
        $respuesta = $alta($scouter, 'leer');
        $leido = $respuesta['json'] ?? [];
        return esperar($respuesta, 200) === true
            && $leido['educando'] === ['nombre' => 'Núria', 'apellidos' => 'Ficha Prueba', 'DNI' => '99999991Z', 'naz' => '2016-04-03']
            && $leido['tutores'][0] === ['nombre' => 'Ana María', 'apellidos' => 'de la Fuente Gil', 'telefono' => '699000841',
                'email' => 'fichaana' . DOMINIO_PRUEBAS, 'DNI' => '00000841A']
            && $leido['tutores'][1]['apellidos'] === 'Ficha Pons' && $leido['domicilio']['codigo_postal'] === '46001'
            && $leido['permisos'] === ['whatsapp' => 'si', 'volver_solo' => 'no', 'vehiculo' => null, 'imagen' => null]
            && $leido['existentes'] === ['educando' => null, 'tutores' => [[], []]] && $sinRastro('99999991Z') ?: $respuesta['texto'];
    });
    prueba('ALT-02', 'Una ficha sin campos (escaneada, foto) no da error: propuesta vacía; un formato no admitido → 415', function () use ($alta, $scouter, $imagen, $falsa) {
        $respuesta = $alta($scouter, 'leer', null, $imagen);
        return esperar($respuesta, 200) === true && $respuesta['json']['leidos'] === 0 && $respuesta['json']['tutores'] === []
            && $alta($scouter, 'leer', null, $falsa)['codigo'] === 415 ?: $respuesta['texto'];
    });
    prueba('ALT-03', 'El tutor no puede leer, comprobar ni crear → 403; sin sesión → 401; por GET → 405', function () use ($alta, $tutor, $anonimo, $scouter, $datosAlta) {
        $codigos = [$alta($tutor, 'leer')['codigo'], $alta($tutor, 'comprobar', $datosAlta())['codigo'], $alta($tutor, 'crear', $datosAlta())['codigo'],
            $alta($anonimo, 'crear', $datosAlta())['codigo'], $scouter->get('/api/documentos.php?accion=alta_crear')['codigo']];
        return $codigos === [403, 403, 403, 401, 405] ?: json_encode($codigos);
    });
    prueba('ALT-04', 'Datos que no valen → 400 y no se crea nada, tampoco la primera cuenta si falla la segunda', function () use ($alta, $scouter, $datosAlta, $deFicha, $sinRastro) {
        $casos = [
            ['educando' => ['naz' => '2999-01-01']], ['educando' => ['DNI' => '']], ['permisos' => ['imagen' => '']],
            ['domicilio' => ['codigo_postal' => '46']], ['tutores' => [1 => ['email' => 'no-es-un-email']]],
            ['tutores' => [1 => ['DNI' => '123']]], ['tutores' => [1 => ['relacion' => 'vecino']]],
            ['tutores' => [1 => ['telefono' => '699 000 841']]],
        ];
        $codigos = array_map(fn($cambios) => $alta($scouter, 'crear', $datosAlta($cambios))['codigo'], $casos);
        $codigos[] = $alta($scouter, 'crear', ['tutores' => []] + $datosAlta())['codigo'];
        return array_unique($codigos) === [400] && $sinRastro('99999991Z')
            && $deFicha("SELECT id FROM usuarios WHERE email LIKE 'ficha%" . DOMINIO_PRUEBAS . "'") === [] ?: json_encode($codigos);
    });
    $cuentasAlta = [];
    prueba('ALT-05', 'Un monitor crea el alta: educando, dos cuentas de tutor vinculadas, permisos y ficha revisada', function () use ($alta, $scouter, $scouterId, $datosAlta, $db, &$cuentasAlta) {
        // «roles» se ignora: por aquí solo se crean tutores.
        $respuesta = $alta($scouter, 'crear', $datosAlta(['tutores' => [['roles' => ['administrador']]]]));
        $cuentasAlta = $respuesta['json']['cuentas'] ?? [];
        $filas = $db->query("SELECT u.email, u.direccion, ue.relacion, GROUP_CONCAT(r.codigo_rol) AS cargos, c.provisional
            FROM educandos e JOIN usuarios_educandos ue ON ue.id_educando = e.id JOIN usuarios u ON u.id = ue.id_usuario
            JOIN usuarios_roles r ON r.id_usuario = u.id JOIN usuarios_contrasena c ON c.id_usuario = u.id
            WHERE e.DNI = '99999991Z' GROUP BY u.id, ue.relacion, c.provisional ORDER BY u.id")->fetchAll(PDO::FETCH_NUM);
        $permisos = $db->query("SELECT p.codigo_permiso, p.concedido FROM educandos_permisos p JOIN educandos e ON e.id = p.id_educando
            WHERE e.DNI = '99999991Z'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $ficha = $db->query("SELECT d.estado, d.revisado_por, d.archivo FROM documentos_educando d JOIN educandos e ON e.id = d.id_educando
            WHERE e.DNI = '99999991Z' AND d.codigo_documento = 'ficha_inscripcion'")->fetch();
        return esperar($respuesta, 200) === true && count($cuentasAlta) === 2
            && array_map(fn($fila) => array_map('strval', $fila), $filas) === [
                ['fichaana' . DOMINIO_PRUEBAS, 'Calle Falsa 1', 'madre', 'tutor', '1'], ['fichaluis' . DOMINIO_PRUEBAS, '', 'padre', 'tutor', '1']]
            && array_map('intval', $permisos) == ['whatsapp' => 1, 'volver_solo' => 0, 'imagen' => 1, 'vehiculo' => 0]
            && $ficha['estado'] === 'revisado' && (int) $ficha['revisado_por'] === $scouterId
            && is_file(__DIR__ . '/../../storage/documentos/' . $ficha['archivo']) ?: json_encode([$respuesta['texto'], $filas, $permisos, $ficha]);
    });
    prueba('ALT-06', 'La contraseña provisional sirve para entrar y obliga a cambiarla', function () use ($base, &$cuentasAlta) {
        $nuevo = new ClienteHttp($base);
        $entrar = $nuevo->json('/api/login.php', ['email' => $cuentasAlta[0]['email'], 'contrasena' => $cuentasAlta[0]['contrasena']]);
        return esperar($entrar, 200) === true && $nuevo->get('/api/superapi.php?ruta=tabla&tabla=educandos')['codigo'] === 403 ?: $entrar['texto'];
    });
    $hermano = ['educando' => ['nombre' => 'Pau', 'DNI' => '99999990Z', 'naz' => '2018-05-06']];
    prueba('ALT-07', 'Segundo hijo: se vinculan las cuentas que ya existen, sin cambiar sus datos ni sus otros educandos', function () use ($alta, $scouter, $datosAlta, $hermano, $deFicha) {
        $datos = $datosAlta($hermano + ['tutores' => [['nombre' => 'Otro nombre']]]);
        $existentes = $alta($scouter, 'comprobar', $datos)['json']['tutores'] ?? [];
        $antes = $deFicha("SELECT CONCAT(nombre, `contraseña`) FROM usuarios WHERE email LIKE 'ficha%' ORDER BY id");
        $sinElegir = $alta($scouter, 'crear', $datos)['codigo'];
        foreach ($existentes as $indice => $cuentas) {
            $datos['tutores'][$indice]['id_usuario'] = $cuentas[0]['id'] ?? null;
        }
        $respuesta = $alta($scouter, 'crear', $datos);
        $vinculos = $deFicha("SELECT COUNT(*) FROM usuarios_educandos ue JOIN usuarios u ON u.id = ue.id_usuario WHERE u.email LIKE 'ficha%' GROUP BY u.id");
        return $sinElegir === 400 && ($existentes[0][0]['segura'] ?? false) && ($existentes[1][0]['segura'] ?? false)
            && esperar($respuesta, 200) === true && $respuesta['json']['cuentas'] === [] && count($respuesta['json']['vinculadas']) === 2
            && array_map('intval', $vinculos) === [2, 2]
            && $antes === $deFicha("SELECT CONCAT(nombre, `contraseña`) FROM usuarios WHERE email LIKE 'ficha%' ORDER BY id")
            ?: json_encode([$sinElegir, $existentes, $respuesta['texto'], $vinculos]);
    });
    prueba('ALT-08', 'Una coincidencia parcial no es segura, y no se puede vincular una cuenta que no coincide', function () use ($alta, $scouter, $datosAlta, $tutorId, $sinRastro) {
        $datos = $datosAlta(['educando' => ['DNI' => '99999989Z'], 'tutores' => [['DNI' => '00000849C', 'email' => 'fichaotra' . DOMINIO_PRUEBAS]]]);
        unset($datos['tutores'][1]);
        $cuentas = $alta($scouter, 'comprobar', $datos)['json']['tutores'][0] ?? [];
        $datos['tutores'][0]['id_usuario'] = $tutorId;
        $ajena = $alta($scouter, 'crear', $datos)['codigo'];
        return count($cuentas) === 1 && $cuentas[0]['segura'] === false && $cuentas[0]['coincide'] === ['telefono']
            && $ajena === 400 && $sinRastro('99999989Z') ?: json_encode([$cuentas, $ajena]);
    });
    prueba('ALT-09', 'Un educando que ya está → 400; uno de baja solo se reactiva si se pide, y conserva su registro', function () use ($alta, $scouter, $datosAlta, $deFicha, $db, $hermano) {
        $datos = $datosAlta($hermano);
        foreach ($alta($scouter, 'comprobar', $datos)['json']['tutores'] as $indice => $cuentas) {
            $datos['tutores'][$indice]['id_usuario'] = $cuentas[0]['id'];
        }
        $activo = $alta($scouter, 'crear', $datos + ['reactivar' => true])['codigo'];
        $id = $deFicha("SELECT id FROM educandos WHERE DNI = '99999990Z'");
        $db->query("UPDATE educandos SET fecha_baja = CURDATE() WHERE DNI = '99999990Z'");
        $sinPedir = $alta($scouter, 'crear', $datos)['codigo'];
        $anterior = __DIR__ . '/../../storage/documentos/' . $deFicha("SELECT archivo FROM documentos_educando WHERE id_educando = {$id[0]}")[0];
        $reactivar = $alta($scouter, 'crear', $datos + ['reactivar' => true]);
        return [$activo, $sinPedir, $reactivar['codigo']] === [400, 400, 200] && !is_file($anterior)
            && $deFicha("SELECT id FROM educandos WHERE DNI = '99999990Z' AND fecha_baja IS NULL") === $id
            ?: json_encode([$activo, $sinPedir, $reactivar['texto'], is_file($anterior)]);
    });
    prueba('ALT-10', 'Fechas y nombres escritos de otras formas; valores dentro de un flujo de objetos comprimido', function () {
        $fechas = array_map(AltaConFicha::leerFecha(...), ['2015-03-12', '12-3-15', '12 de marzo de 2015', '31/2/2015', 'ayer']);
        $nombres = array_map(AltaConFicha::separarNombre(...), ['Ana Gil', 'Gil Pons, Ana', 'Ana Gil Pons', 'Ana', '']);
        $campo = '<</FT/Tx/T(Text2)/V(Ana)>>';
        $flujo = gzcompress('7 0 ' . $campo);
        $pdf = "%PDF-1.7\n5 0 obj\n<</Type/ObjStm/N 1/First 4/Filter/FlateDecode/Length " . strlen($flujo) . ">>\nstream\n{$flujo}\nendstream\nendobj\n";
        return $fechas === ['2015-03-12', '2015-03-12', '2015-03-12', null, null]
            && $nombres === [['Ana', 'Gil'], ['Ana', 'Gil Pons'], ['Ana', 'Gil Pons'], ['Ana', ''], ['', '']]
            && AltaConFicha::leer($pdf)['educando']['nombre'] === 'Ana' ?: json_encode([$fechas, $nombres, CircularPdf::valoresCampos($pdf)]);
    });
    prueba('ALT-11', 'Para el móvil, la ficha llega también en imágenes (con pdftoppm); sin pedirlo o si es una foto, no', function () use ($alta, $scouter, $documentosApi, $rutaFicha, $imagen) {
        $pedir = fn(string $archivo, string $mime) => $documentosApi($scouter, 'alta_leer',
            ['vista' => '1', 'archivo' => new CURLFile($archivo, $mime, 'ficha')])['json']['paginas'] ?? null;
        $paginas = $pedir($rutaFicha, 'application/pdf');
        $conPrograma = trim((string) shell_exec('command -v pdftoppm')) !== '';
        return count($paginas) === ($conPrograma ? 1 : 0) && (!$conPrograma || str_starts_with(base64_decode($paginas[0]), "\xFF\xD8"))
            && $pedir($imagen, 'image/png') === [] && $alta($scouter, 'leer')['json']['paginas'] === []
            ?: json_encode(array_map('strlen', (array) $paginas));
    });
    unlink($rutaFicha);
    // Otras pruebas usan después estos DNI: se quitan los educandos con sus fichas.
    foreach ($deFicha("SELECT d.archivo FROM documentos_educando d JOIN educandos e ON e.id = d.id_educando
                       WHERE e.DNI IN ('99999991Z', '99999990Z')") as $archivo) {
        borrarCarpeta(dirname(__DIR__ . '/../../storage/documentos/' . $archivo));
    }
    $db->exec("DELETE FROM educandos WHERE DNI IN ('99999991Z', '99999990Z')");
    echo "\nClases de dominio (E-02)\n";
    prueba('MOD-01', 'Educando: guardar crea la fila, buscar la recupera y borrar la elimina', function () use ($db) {
        $educando = (new Educando())->rellenar(['nombre' => 'Clase', 'apellidos' => 'Prueba', 'DNI' => '99999994Z', 'naz' => '2014-06-01']);
        $educando->guardar($db);
        $cargado = Educando::buscar($db, $educando->id);
        $cargado->apellidos = 'Modificada';
        $cargado->guardar($db);
        $modificado = Educando::buscar($db, $educando->id)->apellidos;
        $cargado->borrar($db);
        return $cargado->dni === '99999994Z' && $modificado === 'Modificada' && Educando::buscar($db, $educando->id) === null
            ?: 'apellidos tras guardar: ' . $modificado;
    });
    prueba('MOD-02', 'Usuario: el JSON no incluye la contraseña', function () use ($db, $tutorId) {
        $json = json_encode(Usuario::buscar($db, $tutorId));
        return !str_contains($json, 'contrase') && str_contains($json, 'tutor' . DOMINIO_PRUEBAS) ?: $json;
    });
    prueba('MOD-03', 'Educando: sección según la edad en la fecha y activo según la baja', function () use ($db, $educandoId) {
        $educando = Educando::buscar($db, $educandoId);
        $catalogo = $db->query('SELECT codigo, edad_minima, edad_maxima FROM secciones WHERE activo = 1')->fetchAll();
        $seccion = $educando->seccion($catalogo, new DateTimeImmutable('2026-10-10'));
        return $seccion === 'tropa' && $educando->estaActivo() && $educando->carpeta() === $educandoId . '-educando-prueba'
            ?: "sección {$seccion}, carpeta " . $educando->carpeta();
    });
    prueba('MOD-04', 'Evento: un evento sin secciones convoca a todas', fn() => Evento::convocaA([], ['tropa'])
        && Evento::convocaA(['tropa', 'posta'], ['tropa']) && !Evento::convocaA(['colonia'], ['tropa']) ?: 'regla incorrecta');

    echo "\nInventario y listas de material (E-04)\n";
    $inventarioApi = fn(ClienteHttp $cliente, string $accion, array $datos = []) =>
        $cliente->json('/api/inventario.php?accion=' . $accion, $datos);
    $datosInventario = fn() => $admin->get('/api/inventario.php?accion=datos')['json'] ?? [];
    $idUbicacion = function (string $nombre) use ($datosInventario): ?string {
        foreach ($datosInventario()['inventario']['ubicaciones'] ?? [] as $ubicacion) {
            if ($ubicacion['nombre'] === $nombre) {
                return $ubicacion['id'];
            }
        }
        return null;
    };
    prueba('INV-01', 'Un tutor no accede al inventario → 403', fn() => esperar($tutor->get('/api/inventario.php?accion=datos'), 403));
    prueba('INV-02', 'Se crea un árbol de ubicaciones (Trastero › Zona A, Local)', function () use ($inventarioApi, $scouter, $idUbicacion) {
        $inventarioApi($scouter, 'guardar_ubicacion', ['nombre' => 'Prueba Trastero']);
        $inventarioApi($scouter, 'guardar_ubicacion', ['nombre' => 'Prueba Zona A', 'padre' => $idUbicacion('Prueba Trastero')]);
        $inventarioApi($scouter, 'guardar_ubicacion', ['nombre' => 'Prueba Local']);
        return $idUbicacion('Prueba Zona A') && $idUbicacion('Prueba Local') ?: 'faltan ubicaciones';
    });
    prueba('INV-03', 'Un material puede estar en varias ubicaciones', function () use ($inventarioApi, $scouter, $idUbicacion, $datosInventario) {
        $respuesta = $inventarioApi($scouter, 'guardar_material', ['nombre' => 'Prueba bolígrafos', 'unidad' => 'uds', 'existencias' => [
            ['ubicacion' => $idUbicacion('Prueba Zona A'), 'cantidad' => 20],
            ['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 20],
        ]]);
        $material = array_values(array_filter($datosInventario()['inventario']['materiales'] ?? [], fn($m) => $m['nombre'] === 'Prueba bolígrafos'))[0] ?? null;
        return esperar($respuesta, 200) === true && $material && array_sum(array_column($material['existencias'], 'cantidad')) === 40
            ?: json_encode($material ?: $respuesta['texto']);
    });
    prueba('INV-04', 'No se borra una ubicación con otras dentro ni con material (409)', function () use ($inventarioApi, $scouter, $idUbicacion) {
        $conHijas = $inventarioApi($scouter, 'borrar_ubicacion', ['id' => $idUbicacion('Prueba Trastero')])['codigo'];
        $conMaterial = $inventarioApi($scouter, 'borrar_ubicacion', ['id' => $idUbicacion('Prueba Local')])['codigo'];
        return $conHijas === 409 && $conMaterial === 409 ?: "con hijas {$conHijas}, con material {$conMaterial}";
    });
    prueba('INV-05', 'Una ubicación no se puede mover dentro de sí misma → 400', fn() => esperar($inventarioApi($scouter, 'guardar_ubicacion', [
        'id' => $idUbicacion('Prueba Trastero'), 'nombre' => 'Prueba Trastero', 'padre' => $idUbicacion('Prueba Zona A'),
    ]), 400));
    prueba('INV-06', 'Cantidad negativa → 400', fn() => esperar($inventarioApi($scouter, 'guardar_material', [
        'nombre' => 'Prueba negativa', 'existencias' => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => -3]],
    ]), 400));
    $idMaterial = function () use ($datosInventario): ?string {
        foreach ($datosInventario()['inventario']['materiales'] ?? [] as $material) {
            if ($material['nombre'] === 'Prueba bolígrafos') {
                return $material['id'];
            }
        }
        return null;
    };
    prueba('INV-07', 'Una lista guarda de dónde se coge cada cantidad y no descuenta del inventario', function () use ($inventarioApi, $scouter, $idUbicacion, $idMaterial, $datosInventario) {
        $respuesta = $inventarioApi($scouter, 'guardar_lista', ['nombre' => 'Prueba acampada', 'lineas' => [[
            'material' => $idMaterial(), 'necesarios' => 60, 'tomas' => [
                ['ubicacion' => $idUbicacion('Prueba Zona A'), 'cantidad' => 20],
                ['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 20],
            ],
        ]], 'compras' => [['nombre' => 'Prueba pilas', 'cantidad' => 8]]]);
        $lista = array_values(array_filter($datosInventario()['listas'] ?? [], fn($l) => $l['nombre'] === 'Prueba acampada'))[0] ?? null;
        $material = array_values(array_filter($datosInventario()['inventario']['materiales'], fn($m) => $m['nombre'] === 'Prueba bolígrafos'))[0];
        return esperar($respuesta, 200) === true && $lista && $lista['lineas'][0]['necesarios'] === 60
            && count($lista['lineas'][0]['tomas']) === 2 && array_sum(array_column($material['existencias'], 'cantidad')) === 40
            ?: json_encode($lista ?: $respuesta['texto']);
    });
    prueba('INV-08', 'No se puede coger de un sitio más de lo que hay → 400', fn() => esperar($inventarioApi($scouter, 'guardar_lista', [
        'nombre' => 'Prueba excesiva', 'lineas' => [[
            'material' => $idMaterial(), 'necesarios' => 30, 'tomas' => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 30]],
        ]],
    ]), 400));
    prueba('INV-09', 'Una lista se guarda como plantilla y de la plantilla sale una lista nueva', function () use ($inventarioApi, $scouter, $datosInventario) {
        $origen = array_values(array_filter($datosInventario()['listas'], fn($l) => $l['nombre'] === 'Prueba acampada'))[0];
        $plantilla = $inventarioApi($scouter, 'copiar_lista', ['id' => $origen['id'], 'nombre' => 'Prueba plantilla', 'es_plantilla' => true]);
        $nueva = $inventarioApi($scouter, 'copiar_lista', ['id' => $plantilla['json']['id'] ?? '', 'nombre' => 'Prueba acampada 2027', 'es_plantilla' => false]);
        $listas = array_column($datosInventario()['listas'], null, 'id');
        $creada = $listas[$nueva['json']['id'] ?? ''] ?? null;
        return $creada && !$creada['es_plantilla'] && $creada['origen'] === ($plantilla['json']['id'] ?? null)
            && ($listas[$plantilla['json']['id']]['es_plantilla'] ?? false) && count($creada['lineas']) === 1
            ?: json_encode($creada);
    });
    prueba('INV-10', 'Diez escrituras simultáneas no pierden ningún dato (bloqueo de fichero)', function () use ($scouter, $datosInventario) {
        $cuerpos = array_map(fn($i) => ['nombre' => 'Prueba paralela ' . $i], range(1, 10));
        $codigos = $scouter->jsonEnParalelo('/api/inventario.php?accion=guardar_ubicacion', $cuerpos);
        $nombres = array_column($datosInventario()['inventario']['ubicaciones'], 'nombre');
        $creadas = count(array_filter($nombres, fn($nombre) => str_starts_with($nombre, 'Prueba paralela ')));
        return $creadas === 10 && array_unique($codigos) === [200] ?: "creadas {$creadas} de 10, códigos " . implode(',', $codigos);
    });

    $existenciasPrueba = function () use ($datosInventario, $idUbicacion): array {
        foreach ($datosInventario()['inventario']['materiales'] ?? [] as $material) {
            if ($material['nombre'] === 'Prueba bolígrafos') {
                $cantidades = array_column($material['existencias'], 'cantidad', 'ubicacion');
                return [$cantidades[$idUbicacion('Prueba Zona A')] ?? 0, $cantidades[$idUbicacion('Prueba Local')] ?? 0];
            }
        }
        return [];
    };
    prueba('INV-11', 'Mover material entre ubicaciones resta del origen y suma en el destino', function () use ($inventarioApi, $scouter, $idUbicacion, $idMaterial, $existenciasPrueba) {
        $antes = $existenciasPrueba();
        $respuesta = $inventarioApi($scouter, 'mover_material', [
            'material' => $idMaterial(), 'origen' => $idUbicacion('Prueba Zona A'), 'destino' => $idUbicacion('Prueba Local'), 'cantidad' => 5,
        ]);
        $despues = $existenciasPrueba();
        return esperar($respuesta, 200) === true && $despues === [$antes[0] - 5, $antes[1] + 5]
            ?: json_encode([$antes, $despues, $respuesta['texto']]);
    });
    prueba('INV-12', 'No se mueve más de lo que hay en el origen → 409', function () use ($inventarioApi, $scouter, $idUbicacion, $idMaterial, $existenciasPrueba) {
        $antes = $existenciasPrueba();
        $respuesta = $inventarioApi($scouter, 'mover_material', [
            'material' => $idMaterial(), 'origen' => $idUbicacion('Prueba Zona A'), 'destino' => $idUbicacion('Prueba Local'), 'cantidad' => 9999,
        ]);
        return esperar($respuesta, 409) === true && $existenciasPrueba() === $antes ?: $respuesta['texto'];
    });
    prueba('INV-13', 'Mover a la misma ubicación o 0 unidades → 400', function () use ($inventarioApi, $scouter, $idUbicacion, $idMaterial) {
        $misma = $inventarioApi($scouter, 'mover_material', [
            'material' => $idMaterial(), 'origen' => $idUbicacion('Prueba Local'), 'destino' => $idUbicacion('Prueba Local'), 'cantidad' => 1,
        ])['codigo'];
        $cero = $inventarioApi($scouter, 'mover_material', [
            'material' => $idMaterial(), 'origen' => $idUbicacion('Prueba Zona A'), 'destino' => $idUbicacion('Prueba Local'), 'cantidad' => 0,
        ])['codigo'];
        return $misma === 400 && $cero === 400 ?: "misma {$misma}, cero {$cero}";
    });
    prueba('INV-14', 'Un tutor no puede mover material → 403', fn() => esperar($inventarioApi($tutor, 'mover_material', [
        'material' => $idMaterial(), 'origen' => $idUbicacion('Prueba Zona A'), 'destino' => $idUbicacion('Prueba Local'), 'cantidad' => 1,
    ]), 403));
    prueba('INV-15', 'Una lista guarda las ubicaciones preferidas y descarta las que no existen', function () use ($inventarioApi, $scouter, $idUbicacion, $idMaterial, $datosInventario) {
        $respuesta = $inventarioApi($scouter, 'guardar_lista', ['nombre' => 'Prueba preferidas', 'lineas' => [[
            'material' => $idMaterial(), 'necesarios' => 3, 'tomas' => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 3]],
            'preferidas' => [$idUbicacion('Prueba Local'), 'u-no-existe', $idUbicacion('Prueba Local')],
        ]]]);
        $lista = array_values(array_filter($datosInventario()['listas'] ?? [], fn($l) => $l['nombre'] === 'Prueba preferidas'))[0] ?? null;
        return esperar($respuesta, 200) === true && $lista && $lista['lineas'][0]['preferidas'] === [$idUbicacion('Prueba Local')]
            ?: json_encode($lista ?: $respuesta['texto']);
    });
    echo "\nMarcar lo ya cogido de una lista (E-51)\n";
    $listaPorNombre = function (string $nombre) use ($datosInventario): ?array {
        return array_values(array_filter($datosInventario()['listas'] ?? [], fn($l) => $l['nombre'] === $nombre))[0] ?? null;
    };
    $marcar = fn(ClienteHttp $cliente, ?array $lista, string $clave, bool $marcado = true, array $extra = []) =>
        $inventarioApi($cliente, 'marcar_lista', ['id' => $lista['id'] ?? '', 'clave' => $clave, 'marcado' => $marcado] + $extra);
    prueba('INV-16', 'Se marca y se desmarca lo que se coge y lo que se compra, con quién lo marcó', function () use ($marcar, $scouter, $listaPorNombre, $idMaterial, $idUbicacion) {
        $lista = $listaPorNombre('Prueba acampada 2027');
        $coger = 'coger:' . $idMaterial() . '@' . $idUbicacion('Prueba Zona A');
        $respuestas = [
            $marcar($scouter, $lista, $coger)['codigo'],
            $marcar($scouter, $lista, 'compra:Prueba pilas')['codigo'],
            $marcar($scouter, $lista, 'comprar:' . $idMaterial())['codigo'],
        ];
        $marcada = $listaPorNombre('Prueba acampada 2027')['recogida'] ?? [];
        $desmarcar = $marcar($scouter, $lista, 'comprar:' . $idMaterial(), false)['codigo'];
        $despues = $listaPorNombre('Prueba acampada 2027')['recogida'] ?? [];
        return $respuestas === [200, 200, 200] && $desmarcar === 200 && count($marcada) === 3
            && !empty($marcada[$coger]['por']) && !empty($marcada[$coger]['fecha']) && count($despues) === 2
            && !isset($despues['comprar:' . $idMaterial()])
            ?: json_encode([$respuestas, $desmarcar, $marcada, $despues]);
    });
    prueba('INV-17', 'No se marca lo que no está en la lista (400), una plantilla (400) ni sin permiso (403)', function () use ($marcar, $scouter, $tutor, $listaPorNombre) {
        $lista = $listaPorNombre('Prueba acampada 2027');
        $codigos = [
            $marcar($scouter, $lista, 'compra:no está en la lista')['codigo'],
            $marcar($scouter, $listaPorNombre('Prueba plantilla'), 'compra:Prueba pilas')['codigo'],
            $marcar($tutor, $lista, 'compra:Prueba pilas')['codigo'],
            $marcar($scouter, ['id' => 'l-no-existe'], 'compra:Prueba pilas')['codigo'],
        ];
        return $codigos === [400, 400, 403, 404] ?: implode(',', $codigos);
    });
    prueba('INV-18', 'Guardar la lista conserva las marcas que siguen valiendo y quita las demás', function () use ($inventarioApi, $scouter, $listaPorNombre, $idMaterial, $idUbicacion) {
        $lista = $listaPorNombre('Prueba acampada 2027');
        // Se deja de coger de la Zona A: esa marca sobra; la de las pilas sigue.
        $respuesta = $inventarioApi($scouter, 'guardar_lista', ['id' => $lista['id'], 'nombre' => $lista['nombre'], 'lineas' => [[
            'material' => $idMaterial(), 'necesarios' => 60, 'tomas' => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 20]],
        ]], 'compras' => $lista['compras'], 'recogida' => ['compra:inventada' => ['por' => 'cliente']]]);
        $recogida = $listaPorNombre('Prueba acampada 2027')['recogida'] ?? [];
        return esperar($respuesta, 200) === true && array_keys($recogida) === ['compra:Prueba pilas']
            ?: json_encode([$recogida, $respuesta['texto']]);
    });
    prueba('INV-19', 'Una lista con marcas se copia como plantilla sin marcas', function () use ($inventarioApi, $scouter, $listaPorNombre) {
        $lista = $listaPorNombre('Prueba acampada 2027');
        $copia = $inventarioApi($scouter, 'copiar_lista', ['id' => $lista['id'], 'nombre' => 'Prueba plantilla marcada', 'es_plantilla' => true]);
        $plantilla = $listaPorNombre('Prueba plantilla marcada');
        return esperar($copia, 200) === true && $plantilla && empty($plantilla['recogida'])
            ?: json_encode($plantilla ?: $copia['texto']);
    });
    prueba('INV-20', 'La primera marca fija el reparto que se ve; no se acepta uno que pase de lo necesario', function () use ($inventarioApi, $marcar, $scouter, $listaPorNombre, $idMaterial, $idUbicacion) {
        $inventarioApi($scouter, 'guardar_lista', ['nombre' => 'Prueba reparto', 'lineas' => [[
            'material' => $idMaterial(), 'necesarios' => 10, 'tomas' => [['ubicacion' => $idUbicacion('Prueba Zona A'), 'cantidad' => 10]],
        ]]]);
        $lista = $listaPorNombre('Prueba reparto');
        $excesivo = $marcar($scouter, $lista, 'coger:' . $idMaterial() . '@' . $idUbicacion('Prueba Local'), true, [
            'tomas' => [$idMaterial() => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 11]]],
        ])['codigo'];
        $fijado = $marcar($scouter, $lista, 'coger:' . $idMaterial() . '@' . $idUbicacion('Prueba Local'), true, [
            'tomas' => [$idMaterial() => [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 10]]],
        ])['codigo'];
        // Con marcas, un reparto distinto ya no cambia nada.
        $marcar($scouter, $lista, 'comprar:' . $idMaterial(), true, [
            'tomas' => [$idMaterial() => [['ubicacion' => $idUbicacion('Prueba Zona A'), 'cantidad' => 10]]],
        ]);
        $tomas = $listaPorNombre('Prueba reparto')['lineas'][0]['tomas'];
        return $excesivo === 400 && $fijado === 200 && $tomas === [['ubicacion' => $idUbicacion('Prueba Local'), 'cantidad' => 10]]
            ?: json_encode([$excesivo, $fijado, $tomas]);
    });
    prueba('INV-21', 'Diez monitores marcando a la vez no pierden ninguna marca', function () use ($inventarioApi, $scouter, $listaPorNombre) {
        $compras = array_map(fn($i) => ['nombre' => 'Prueba compra ' . $i, 'cantidad' => 1], range(1, 10));
        $inventarioApi($scouter, 'guardar_lista', ['nombre' => 'Prueba a la vez', 'lineas' => [], 'compras' => $compras]);
        $lista = $listaPorNombre('Prueba a la vez');
        $cuerpos = array_map(fn($i) => ['id' => $lista['id'], 'clave' => 'compra:Prueba compra ' . $i, 'marcado' => true], range(1, 10));
        $codigos = $scouter->jsonEnParalelo('/api/inventario.php?accion=marcar_lista', $cuerpos);
        $marcas = count($listaPorNombre('Prueba a la vez')['recogida'] ?? []);
        return $marcas === 10 && array_unique($codigos) === [200] ?: "marcas {$marcas} de 10, códigos " . implode(',', $codigos);
    });
    echo "\nEdad de los educandos y domicilio de los usuarios (E-24)\n";
    $crearUsuarioApi = fn(string $nombre, string $telefono, array $extra = []) => $admin->post('/api/superapi.php?ruta=crear', [
        'tabla' => 'usuarios', 'datos' => json_encode([
            'nombre' => 'Prueba', 'apellidos' => $nombre, 'email' => $nombre . DOMINIO_PRUEBAS,
            'telefono' => $telefono, 'contraseña' => CONTRASENA_PRUEBAS, 'roles' => ['tutor'],
        ] + $extra),
    ]);
    $filaUsuario = function (string $nombre) use ($db): array|false {
        $stmt = $db->prepare('SELECT * FROM usuarios WHERE email = ?');
        $stmt->execute([$nombre . DOMINIO_PRUEBAS]);
        return $stmt->fetch();
    };
    prueba('EDA-01', 'La edad cambia justo el día del cumpleaños (y el 29 de febrero, el 1 de marzo)', function () {
        $casos = [
            ['2014-03-12', '2026-03-11', 11], ['2014-03-12', '2026-03-12', 12],
            ['2012-02-29', '2026-02-28', 13], ['2012-02-29', '2026-03-01', 14],
        ];
        foreach ($casos as [$nacimiento, $fecha, $esperada]) {
            $edad = edadEnFecha($nacimiento, new DateTimeImmutable($fecha));
            if ($edad !== $esperada) {
                return "{$nacimiento} a {$fecha}: {$edad} en lugar de {$esperada}";
            }
        }
        return true;
    });
    prueba('EDA-02', 'La lista de educandos trae la edad de hoy junto a la fecha de nacimiento', function () use ($admin, $educandoId) {
        $registros = $admin->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? [];
        $fila = current(array_filter($registros, fn($registro) => (int) $registro['id'] === $educandoId));
        $esperada = edadEnFecha('2015-03-01');
        return $fila && $fila['edad'] === $esperada ?: 'edad ' . json_encode($fila['edad'] ?? null) . ", esperada {$esperada}";
    });
    prueba('EDA-03', 'Un educando sin fecha de nacimiento no se guarda (400) y la base lo impide', function () use ($admin, $db) {
        $respuesta = $admin->post('/api/superapi.php?ruta=crear', ['tabla' => 'educandos', 'datos' => json_encode(
            ['nombre' => 'Sin', 'apellidos' => 'Fecha', 'DNI' => '99999993Z', 'naz' => ''])]);
        try {
            $db->exec("INSERT INTO educandos (nombre, apellidos, DNI) VALUES ('Sin', 'Fecha', '99999992Z')");
            $base = 'la base lo admite';
        } catch (PDOException) {
            $base = true;
        }
        return esperar($respuesta, 400) === true && $base === true ?: $respuesta['codigo'] . ' / ' . $base;
    });
    prueba('EDA-04', 'Dos educandos no comparten DNI, ni al crear ni al editar → 400 con aviso; guardar el suyo → 200', function () use ($admin, $db) {
        $datos = ['nombre' => 'Dni', 'apellidos' => 'Repetido', 'DNI' => '99999991Z', 'naz' => '2016-05-05'];
        $crear = fn(array $cambios) => $admin->post('/api/superapi.php?ruta=crear', ['tabla' => 'educandos',
            'datos' => json_encode([...$datos, ...$cambios])]);
        $primero = $crear([]);
        $repetido = $crear(['DNI' => '99999991z']);
        $segundo = $crear(['DNI' => '99999990Z']);
        $id = (string) $db->query("SELECT id FROM educandos WHERE DNI = '99999990Z'")->fetchColumn();
        $editar = fn(string $dni) => $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'educandos', 'id' => $id,
            'primaryKey' => 'id', 'datos' => json_encode([...$datos, 'DNI' => $dni])]);
        $ajeno = $editar('99999991Z');
        $propio = $editar('99999990Z');
        $db->exec("DELETE FROM educandos WHERE DNI IN ('99999991Z', '99999990Z')");
        $codigos = array_column([$primero, $repetido, $segundo, $ajeno, $propio], 'codigo');
        return $codigos === [200, 400, 200, 400, 200] && !empty($repetido['json']['error']) && !empty($ajeno['json']['error'])
            ?: implode(', ', $codigos);
    });
    prueba('DOM-01', 'Un usuario se guarda sin DNI ni domicilio (son opcionales)', function () use ($crearUsuarioApi, $filaUsuario) {
        $respuesta = $crearUsuarioApi('sindomicilio', '699000011', ['direccion' => '', 'codigo_postal' => null]);
        $fila = $filaUsuario('sindomicilio');
        return esperar($respuesta, 200) === true && $fila && $fila['direccion'] === null && $fila['DNI'] === null
            ?: $respuesta['texto'];
    });
    prueba('DOM-02', 'Se guardan el domicilio y el DNI (en mayúsculas)', function () use ($crearUsuarioApi, $filaUsuario) {
        $respuesta = $crearUsuarioApi('condomicilio', '699000012', ['DNI' => '12345678z', 'direccion' => 'Calle de Ejemplo, 1',
            'codigo_postal' => '46001', 'municipio' => 'València', 'provincia' => 'Valencia']);
        $fila = $filaUsuario('condomicilio');
        return esperar($respuesta, 200) === true && $fila['DNI'] === '12345678Z' && $fila['codigo_postal'] === '46001'
            && $fila['municipio'] === 'València' ?: $respuesta['texto'];
    });
    prueba('DOM-03', 'Código postal o DNI mal escritos → 400', function () use ($crearUsuarioApi) {
        $codigos = [
            $crearUsuarioApi('cpmal', '699000013', ['codigo_postal' => '4600'])['codigo'],
            $crearUsuarioApi('cpletras', '699000014', ['codigo_postal' => '46a01'])['codigo'],
            $crearUsuarioApi('dnimal', '699000015', ['DNI' => '1234567Z'])['codigo'],
        ];
        return $codigos === [400, 400, 400] ?: implode(', ', $codigos);
    });
    prueba('DOM-04', 'Dos usuarios no comparten DNI → 400', fn() => esperar(
        $crearUsuarioApi('dnirepetido', '699000016', ['DNI' => '12345678Z']), 400));
    prueba('ERR-01', 'Correo o teléfono de otro usuario, al crear y al editar → 400, con el motivo y el campo (E-95)', function () use ($crearUsuarioApi, $admin, $db, $filaUsuario) {
        $codigos = array_column([$crearUsuarioApi('repetido1', '699000951'), $crearUsuarioApi('repetido2', '699000952')], 'codigo');
        $correo = $crearUsuarioApi('REPETIDO1', '699000953', []);
        $telefono = $crearUsuarioApi('repetido3', ' 699000951 ');
        $editar = $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'usuarios', 'id' => $filaUsuario('repetido2')['id'],
            'datos' => json_encode(['nombre' => 'Prueba', 'apellidos' => 'repetido2', 'email' => 'repetido1' . DOMINIO_PRUEBAS,
                'telefono' => '699000952', 'contraseña' => '', 'roles' => ['tutor']])]);
        $visto = array_map(fn($r) => [$r['codigo'], $r['json']['campo'] ?? null, $r['json']['error'] ?? null], [$correo, $telefono, $editar]);
        $esperado = [[400, 'email', textoCastellano('errores.tablas.email_repetido')],
            [400, 'telefono', textoCastellano('errores.tablas.telefono_repetido')],
            [400, 'email', textoCastellano('errores.tablas.email_repetido')]];
        return $codigos === [200, 200] && $visto === $esperado && $filaUsuario('repetido3') === false
            && $filaUsuario('repetido2') !== false ?: json_encode([$codigos, $visto], JSON_UNESCAPED_UNICODE);
    });
    prueba('ERR-02', 'Un dato demasiado largo o una fecha imposible → 400 con su campo (E-95)', function () use ($crearUsuarioApi, $admin) {
        $largo = $crearUsuarioApi('largo', str_repeat('6', 30));
        $fecha = $admin->post('/api/superapi.php?ruta=crear', ['tabla' => 'educandos', 'datos' => json_encode(
            ['nombre' => 'Fecha', 'apellidos' => 'Imposible', 'DNI' => '99999989Z', 'naz' => '2016-02-31'])]);
        $visto = array_map(fn($r) => [$r['codigo'], $r['json']['campo'] ?? null], [$largo, $fecha]);
        return $visto === [[400, 'telefono'], [400, 'naz']] ?: json_encode([$visto, $largo['texto'], $fecha['texto']]);
    });
    prueba('ERR-03', 'Un fallo no previsto → 500 en JSON con un código y sin detalles internos (E-95)', function () use ($admin) {
        // Una tabla que llega como lista provoca un TypeError.
        $respuesta = $admin->get('/api/superapi.php?ruta=tabla&tabla[]=usuarios');
        $datos = $respuesta['json'] ?? [];
        return esperar($respuesta, 500) === true && ($datos['error_servidor'] ?? null) === true
            && preg_match('/^[0-9A-F]{6}$/', $datos['codigo'] ?? '') === 1 && str_contains($datos['error'], $datos['codigo'])
            && !str_contains($respuesta['texto'], 'TypeError') && !str_contains($respuesta['texto'], '.php')
            ?: $respuesta['codigo'] . ' ' . $respuesta['texto'];
    });
    prueba('DOM-05', 'El DNI y el domicilio solo los ve quien gestiona usuarios', function () use ($admin, $scouter) {
        $deAdmin = $admin->get('/api/superapi.php?ruta=tabla&tabla=usuarios')['json']['registros'][0] ?? [];
        $deMonitor = $scouter->get('/api/superapi.php?ruta=tabla&tabla=usuarios')['json']['registros'][0] ?? [];
        $ocultos = array_intersect(Usuario::DATOS_PERSONALES, array_keys($deMonitor));
        return array_key_exists('direccion', $deAdmin) && $deMonitor && $ocultos === []
            ?: 'el monitor recibe: ' . implode(', ', $ocultos);
    });
    prueba('DOM-06', 'La relación con cada educando se guarda y se devuelve; una relación inventada → 400', function () use ($admin, $db, $crearUsuarioApi, $filaUsuario, $educandoId) {
        $id = (string) $filaUsuario('sindomicilio')['id'];
        $editar = fn(array $vinculos) => $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'usuarios', 'id' => $id,
            'datos' => json_encode(['nombre' => 'Prueba', 'apellidos' => 'sindomicilio', 'email' => 'sindomicilio' . DOMINIO_PRUEBAS,
                'telefono' => '699000011', 'contraseña' => '', 'educandos_relacionados' => $vinculos])]);
        $bien = $editar([['id' => $educandoId, 'relacion' => 'madre']]);
        $devuelta = $admin->get('/api/superapi.php?ruta=educandos_usuario&usuario=' . $id)['json'][0]['relacion'] ?? null;
        $mal = $editar([['id' => $educandoId, 'relacion' => 'abuela']])['codigo'];
        $antiguo = $editar([$educandoId]);
        $sinRelacion = $db->query('SELECT relacion FROM usuarios_educandos WHERE id_usuario = ' . (int) $id)->fetchColumn();
        return esperar($bien, 200) === true && $devuelta === 'madre' && $mal === 400 && esperar($antiguo, 200) === true
            && $sinRelacion === null ?: "relación {$devuelta}, inventada {$mal}, antigua " . $antiguo['codigo'] . ' ' . json_encode($sinRelacion);
    });
    prueba('DOM-07', 'Los usuarios relacionados de cada educando los ven los monitores, no los tutores', function () use ($scouter, $tutor, $educandoId) {
        $buscar = fn(ClienteHttp $cliente) => array_values(array_filter(
            (array) ($cliente->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? []),
            fn($registro) => (string) $registro['id'] === (string) $educandoId))[0] ?? [];
        $deMonitor = $buscar($scouter);
        $deTutor = $buscar($tutor);
        $nombres = array_column($deMonitor['relacionados'] ?? [], 'nombre');
        return in_array('Prueba sindomicilio', $nombres, true) && $deTutor && !array_key_exists('relacionados', $deTutor)
            ?: 'monitor: ' . json_encode($nombres) . ', tutor recibe relacionados: ' . json_encode(array_key_exists('relacionados', $deTutor));
    });

    echo "\nVista de asistencia de un evento (E-22, parte 1)\n";
    // Evento con circular que convoca a la tropa (la sección del educando de prueba): el
    // educando dice que va y no ha entregado la circular.
    $eventoAsistencia = crearEvento($db, 'Prueba automática vista de asistencia', 'tropa', '2027-05-08');
    $db->prepare('UPDATE eventos SET circular = 1 WHERE id = ?')->execute([$eventoAsistencia]);
    $db->prepare("INSERT INTO educandos_asistencias (id_educando, id_evento, estado) VALUES (?, ?, 'si')")
        ->execute([$educandoId, $eventoAsistencia]);
    $vistaAsistencia = fn(ClienteHttp $cliente, int $evento) =>
        $cliente->get('/api/superapi.php?ruta=asistencia_evento&evento=' . $evento);
    prueba('ASI-01', 'Un tutor no ve la vista de asistencia de un evento → 403', fn() => esperar(
        $vistaAsistencia($tutor, $eventoAsistencia), 403));
    prueba('ASI-02', 'El monitor ve cada educando con su respuesta y si falta la circular, el recuento y el plazo', function () use ($scouter, $vistaAsistencia, $eventoAsistencia) {
        $respuesta = $vistaAsistencia($scouter, $eventoAsistencia);
        $datos = $respuesta['json'] ?? [];
        $fila = array_values(array_filter((array) ($datos['educandos'] ?? []),
            fn($educando) => $educando['apellidos'] === 'Prueba' && $educando['seccion'] === 'tropa'))[0] ?? null;
        return esperar($respuesta, 200) === true && $fila && $fila['asistencia'] === 'si'
            && $fila['circular_entregada'] === false && ($datos['secciones']['tropa']['asiste_sin_circular'] ?? 0) >= 1
            && ($datos['evento']['circular'] ?? null) === true && !empty($datos['plazo']['hasta'])
            ?: json_encode([$respuesta['codigo'], $fila, $datos['secciones'] ?? null, $datos['plazo'] ?? null]);
    });
    prueba('ASI-03', 'Solo salen los educandos de las secciones convocadas', function () use ($db, $scouter, $vistaAsistencia) {
        $otro = crearEvento($db, 'Prueba automática vista de otra sección', 'colonia', '2027-05-15');
        $secciones = array_unique(array_column((array) ($vistaAsistencia($scouter, $otro)['json']['educandos'] ?? []), 'seccion'));
        return array_values($secciones) === [] || array_values($secciones) === ['colonia'] ?: json_encode($secciones);
    });
    prueba('ASI-04', 'Un evento que no existe → 404', fn() => esperar($vistaAsistencia($scouter, 999999999), 404));
    prueba('ASI-05', 'El dashboard y la vista dan el mismo recuento en los próximos eventos (E-39)', function () use ($scouter, $vistaAsistencia) {
        $eventos = $scouter->get('/api/superapi.php?ruta=dashboard')['json']['asistencias_eventos'] ?? null;
        if (!is_array($eventos) || count($eventos) > 5) {
            return 'el dashboard no trae asistencias_eventos o trae más de cinco';
        }
        $anterior = '';
        foreach ($eventos as $datos) {
            if ($datos['evento']['fecha_inicio'] < $anterior) {
                return 'los eventos no van por fecha';
            }
            $anterior = $datos['evento']['fecha_inicio'];
            $vista = $vistaAsistencia($scouter, (int) $datos['evento']['id'])['json'] ?? [];
            if (($vista['secciones'] ?? null) != $datos['secciones'] || ($vista['detalle'] ?? null) != $datos['detalle']) {
                return json_encode([$datos['evento']['id'], $datos['secciones'], $vista['secciones'] ?? null]);
            }
        }
        return true;
    });

    echo "\nRevisión y descarga de circulares (E-22, parte 2)\n";
    // Evento de la tropa con circular y plazo abierto (dentro de 100 años se abre hace 36500 días).
    $eventoRevision = crearEvento($db, 'Prueba automática revisión de circular', 'tropa', '2027-06-12', [36500, 0]);
    $db->prepare('UPDATE eventos SET circular = 1 WHERE id = ?')->execute([$eventoRevision]);
    $subirCircular = fn() => $tutor->post("/api/archivo.php?tipo=entrega&evento={$eventoRevision}&educando={$educandoId}", [
        'archivo' => new CURLFile($imagen, 'image/png', 'circular.png'),
    ]);
    $revisar = fn(ClienteHttp $cliente, string $estado, string $observaciones = '', int $evento = 0) =>
        $cliente->post('/api/documentos.php?accion=revisar_circular', [
            'evento' => $evento ?: $eventoRevision, 'educando' => $educandoId,
            'estado' => $estado, 'observaciones' => $observaciones,
        ]);
    $filaRevision = function () use ($scouter, $vistaAsistencia, $eventoRevision) {
        return array_values(array_filter(
            (array) ($vistaAsistencia($scouter, $eventoRevision)['json']['educandos'] ?? []),
            fn($educando) => $educando['apellidos'] === 'Prueba' && $educando['seccion'] === 'tropa'))[0] ?? null;
    };
    $subidaInicial = $subirCircular();
    prueba('REV-01', 'Recién subida, la circular sale «por revisar» en la vista', function () use ($subidaInicial, $filaRevision) {
        $fila = $filaRevision();
        return esperar($subidaInicial, 200) === true && ($fila['circular'] ?? null) === 'pendiente'
            ?: json_encode([$subidaInicial['codigo'], $fila]);
    });
    prueba('CFG-08', 'El tamaño máximo de Configuración vale también para las circulares (E-92)', function () use ($admin, $tutor, $imagen, $eventoRevision, $educandoId) {
        $antes = leerConfiguracion()['tamano_maximo_archivos_mb'];
        $grande = tempnam(sys_get_temp_dir(), 'ingeriar-prueba-');
        $subir = function (int $limite, int $megas) use ($admin, $tutor, $imagen, $grande, $eventoRevision, $educandoId): array {
            // Un PNG de verdad con relleno al final: sigue siendo image/png.
            file_put_contents($grande, file_get_contents($imagen) . str_repeat("\0", $megas * 1024 * 1024));
            $admin->json('/api/superapi.php?ruta=configuracion', ['tamano_maximo_archivos_mb' => $limite]);
            $respuesta = $tutor->post("/api/archivo.php?tipo=entrega&evento={$eventoRevision}&educando={$educandoId}",
                ['archivo' => new CURLFile($grande, 'image/png', 'circular.png')]);
            return [$respuesta['codigo'], $respuesta['texto']];
        };
        $pasada = $subir(1, 2);
        $admitida = $subir(12, 11);
        $admin->json('/api/superapi.php?ruta=configuracion', ['tamano_maximo_archivos_mb' => $antes]);
        unlink($grande);
        return $pasada[0] === 413 && str_contains($pasada[1], '1 MB') && $admitida[0] === 200
            ?: json_encode([$pasada, $admitida], JSON_UNESCAPED_UNICODE);
    });
    prueba('CFG-09', 'Los ajustes retirados ya no salen ni se guardan (E-92)', function () use ($admin) {
        $ruta = '/api/superapi.php?ruta=configuracion';
        $retirados = ['cif', 'direccion', 'municipio', 'provincia', 'telefono', 'correo', 'coordinador',
            'formato_nombre', 'mostrar_educandos_sin_seccion', 'formatos_entrega'];
        $guardar = $admin->json($ruta, array_fill_keys($retirados, 'x'))['codigo'];
        $quedan = array_intersect($retirados, array_keys($admin->get($ruta)['json'] ?? []));
        return $guardar === 200 && !$quedan ?: json_encode([$guardar, $quedan]);
    });
    prueba('REV-02', 'Un tutor no puede revisar circulares → 403', fn() => esperar($revisar($tutor, 'revisado'), 403));
    prueba('REV-03', 'Pedir corrección sin decir qué → 400', fn() => esperar($revisar($scouter, 'corregir', '   '), 400));
    prueba('REV-04', 'Revisar una circular que no se ha entregado → 404', fn() => esperar(
        $revisar($scouter, 'revisado', '', $eventoAsistencia), 404));
    prueba('REV-05', 'A corregir: la vista y la ventana del tutor muestran las observaciones', function () use ($revisar, $scouter, $tutor, $filaRevision, $eventoRevision, $educandoId) {
        $respuesta = $revisar($scouter, 'corregir', 'Falta la firma');
        $fila = $filaRevision();
        $delTutor = array_values(array_filter(
            (array) ($tutor->get('/api/superapi.php?ruta=asistencia_tutor&evento=' . $eventoRevision)['json'] ?? []),
            fn($asistencia) => (int) $asistencia['educando_id'] === $educandoId))[0] ?? null;
        return esperar($respuesta, 200) === true && ($fila['circular'] ?? null) === 'corregir'
            && ($fila['observaciones_circular'] ?? null) === 'Falta la firma'
            && ($delTutor['estado_circular'] ?? null) === 'corregir'
            && ($delTutor['observaciones_circular'] ?? null) === 'Falta la firma'
            ?: json_encode([$respuesta['codigo'], $fila, $delTutor]);
    });
    prueba('REV-06', 'Al volver a subirla, vuelve a «por revisar» sin observaciones y se borra el archivo anterior', function () use ($subirCircular, $db, $eventoRevision, $educandoId) {
        $consulta = $db->prepare('SELECT archivo_entrega FROM educandos_asistencias WHERE id_evento = ? AND id_educando = ?');
        $consulta->execute([$eventoRevision, $educandoId]);
        $anterior = __DIR__ . '/../../storage/documentos/' . $consulta->fetchColumn();
        $respuesta = $subirCircular();
        if (is_file($anterior)) {
            return 'el archivo anterior sigue en storage';
        }
        $stmt = $db->prepare('SELECT estado_circular, observaciones_circular, circular_revisada_por
            FROM educandos_asistencias WHERE id_evento = ? AND id_educando = ?');
        $stmt->execute([$eventoRevision, $educandoId]);
        $fila = $stmt->fetch();
        return esperar($respuesta, 200) === true && $fila['estado_circular'] === 'pendiente'
            && $fila['observaciones_circular'] === null && $fila['circular_revisada_por'] === null
            ?: json_encode([$respuesta['codigo'], $fila]);
    });
    prueba('REV-07', 'Marcada como correcta, la vista dice «revisado»', function () use ($revisar, $scouter, $filaRevision) {
        $respuesta = $revisar($scouter, 'revisado');
        $fila = $filaRevision();
        return esperar($respuesta, 200) === true && ($fila['circular'] ?? null) === 'revisado'
            && array_key_exists('observaciones_circular', $fila) && $fila['observaciones_circular'] === null ?: json_encode([$respuesta['codigo'], $fila]);
    });
    // E-88: documentación del evento en un ZIP (sustituye al de solo las circulares).
    $pedirZip = fn(ClienteHttp $cliente, array $datos = []) => $cliente->post("/api/archivo.php?tipo=zip&evento={$eventoRevision}",
        $datos + ['seccion' => 'tropa', 'documentos' => 'circular']);
    // [nombre => contenido]; con cifrado, el contenido es false si la contraseña no vale.
    $leerZip = function (array $respuesta, string $contrasena = ''): array {
        $temporal = tempnam(sys_get_temp_dir(), 'ingeriar-zip-prueba-');
        file_put_contents($temporal, $respuesta['texto']);
        $zip = new ZipArchive();
        $archivos = [];
        if ($zip->open($temporal) === true) {
            if ($contrasena !== '') {
                $zip->setPassword($contrasena);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $archivos[$zip->getNameIndex($i)] = @$zip->getFromIndex($i);
            }
            $zip->close();
        }
        unlink($temporal);
        return $archivos;
    };
    if (!class_exists('ZipArchive')) {
        prueba('ZIP-01', 'Sin php-zip → 501', fn() => esperar($pedirZip($scouter), 501));
    } else {
        $sinRespuestaId = crearEducando($db, '99999991Z', null, null);
        $db->exec("UPDATE educandos SET nombre = 'Sinrespuesta' WHERE id = {$sinRespuestaId}");
        $fichaZip = CARPETA_PRUEBAS . '/sanitaria-zip.pdf';
        @mkdir(__DIR__ . '/../../storage/documentos/' . CARPETA_PRUEBAS, 0770, true);
        file_put_contents(__DIR__ . '/../../storage/documentos/' . $fichaZip, "%PDF-1.4\n% sanitaria\n");
        $ponerFicha = $db->prepare("INSERT INTO documentos_educando (id_educando, codigo_documento, archivo, estado) VALUES (?, 'ficha_sanitaria_menor', ?, 'corregir')
            ON DUPLICATE KEY UPDATE archivo = VALUES(archivo)");
        $fichasAntes = $db->query("SELECT * FROM documentos_educando WHERE id_educando = {$educandoId} AND codigo_documento IN ('ficha_sanitaria_menor', 'ficha_inscripcion')")->fetchAll();
        $db->exec("DELETE FROM documentos_educando WHERE id_educando = {$educandoId} AND codigo_documento IN ('ficha_sanitaria_menor', 'ficha_inscripcion')");
        $ponerFicha->execute([$educandoId, $fichaZip]);
        prueba('ZIP-01', 'Un tutor no descarga la documentación (403), sin sesión 401; sin documentos o con contraseña corta 400; por GET ya no existe (400)', function () use ($pedirZip, $tutor, $anonimo, $scouter, $eventoRevision) {
            $codigos = [$pedirZip($tutor)['codigo'], $pedirZip($anonimo)['codigo'], $pedirZip($scouter, ['documentos' => 'otro'])['codigo'],
                $pedirZip($scouter, ['contrasena' => 'corta'])['codigo'], $scouter->get("/api/archivo.php?tipo=zip&evento={$eventoRevision}")['codigo']];
            return $codigos === [403, 401, 400, 400, 400] ?: json_encode($codigos);
        });
        prueba('ZIP-02', 'Una sección sin nada entregado → 404', fn() => esperar($pedirZip($scouter, ['seccion' => 'colonia']), 404));
        prueba('ZIP-03', 'Solo las circulares: un archivo por educando con su nombre, y queda registrado', function () use ($pedirZip, $leerZip, $scouter, $db, $eventoRevision) {
            $respuesta = $pedirZip($scouter);
            $nombres = array_keys($leerZip($respuesta));
            $registro = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'documentacion' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return esperar($respuesta, 200) === true && in_array('Prueba, Educando.png', $nombres, true)
                && str_starts_with($registro, "evento {$eventoRevision}, sección tropa: circular;") && str_ends_with($registro, 'sin contraseña')
                ?: json_encode([$respuesta['codigo'], $nombres, $registro]);
        });
        prueba('ZIP-04', 'Con los tres documentos: una carpeta por educando (dentro de su sección) y la lista de lo que falta; solo quien asiste', function () use ($pedirZip, $leerZip, $scouter, $db) {
            $respuesta = $pedirZip($scouter, ['seccion' => '', 'documentos' => 'circular,inscripcion,sanitaria']);
            $archivos = $leerZip($respuesta);
            $carpeta = $db->query("SELECT nombre FROM secciones WHERE codigo = 'tropa'")->fetchColumn() . '/Prueba, Educando';
            $lista = (string) ($archivos['Falta por entregar.txt'] ?? '');
            return esperar($respuesta, 200) === true && isset($archivos[$carpeta . '/Circular de participación.png'], $archivos[$carpeta . '/Ficha sanitaria.pdf'])
                && str_contains($lista, $carpeta . ': Ficha de inscripción, Ficha sanitaria (hay que corregirla)')
                && !str_contains(implode('|', array_keys($archivos)), 'Sinrespuesta') && str_contains($lista, 'Prueba, Sinrespuesta')
                && !str_contains($respuesta['cabeceras']['content-disposition'] ?? '', '-tropa.zip')
                ?: json_encode([$respuesta['codigo'], array_keys($archivos), $lista], JSON_UNESCAPED_UNICODE);
        });
        prueba('ZIP-05', 'Con «todos» van también las fichas de quien no ha respondido, sin pedirle la circular', function () use ($pedirZip, $leerZip, $scouter, $ponerFicha, $sinRespuestaId, $fichaZip) {
            $ponerFicha->execute([$sinRespuestaId, $fichaZip]);
            $datos = ['documentos' => 'circular,sanitaria'];
            $sin = $leerZip($pedirZip($scouter, $datos));
            $con = $leerZip($pedirZip($scouter, $datos + ['todos' => '1']));
            return !isset($sin['Prueba, Sinrespuesta/Ficha sanitaria.pdf']) && isset($con['Prueba, Sinrespuesta/Ficha sanitaria.pdf'])
                && str_contains((string) $con['Falta por entregar.txt'], 'Prueba, Sinrespuesta: Ficha sanitaria (hay que corregirla)')
                ?: json_encode([array_keys($sin), array_keys($con), $con['Falta por entregar.txt'] ?? null], JSON_UNESCAPED_UNICODE);
        });
        prueba('ZIP-06', 'Con contraseña, todo el contenido va cifrado: sin ella o con otra no se lee', function () use ($pedirZip, $leerZip, $scouter, $db) {
            $respuesta = $pedirZip($scouter, ['documentos' => 'circular,sanitaria', 'contrasena' => 'clave-de-prueba']);
            $sin = array_filter($leerZip($respuesta), 'is_string');
            $mal = array_filter($leerZip($respuesta, 'otra-clave-distinta'), 'is_string');
            $bien = $leerZip($respuesta, 'clave-de-prueba');
            $registro = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'documentacion' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return $sin === [] && $mal === [] && str_starts_with((string) ($bien['Prueba, Educando/Ficha sanitaria.pdf'] ?? ''), '%PDF')
                && !str_contains($respuesta['texto'], '% sanitaria') && !str_contains($registro, 'clave') && str_ends_with($registro, 'con contraseña')
                ?: json_encode([$respuesta['codigo'], array_keys($sin), array_keys($mal), array_keys($bien), $registro], JSON_UNESCAPED_UNICODE);
        });
        prueba('ZIP-07', 'No quedan copias temporales en el servidor', fn() => glob(sys_get_temp_dir() . '/ingeriar-zip-[!p]*') === [] ?: 'quedan archivos');
        // E-89: sección Documentación.
        $pedirFichas = fn(ClienteHttp $cliente, array $datos = [], string $extra = '') => $cliente->post('/api/archivo.php?tipo=zip_fichas' . $extra,
            $datos + ['seccion' => 'tropa', 'documentos' => 'ficha_sanitaria_menor']);
        prueba('CAR-01', 'Sección Documentación: el tutor no ve las carpetas ni descarga fichas (403) y sin sesión 401', function () use ($pedirFichas, $tutor, $anonimo, $educandoId) {
            $codigos = [$tutor->get('/api/documentos.php?accion=carpetas')['codigo'], $anonimo->get('/api/documentos.php?accion=carpetas')['codigo'],
                $pedirFichas($tutor)['codigo'], $pedirFichas($tutor, [], '&educando=' . $educandoId)['codigo'], $pedirFichas($anonimo)['codigo']];
            return $codigos === [403, 401, 403, 403, 401] ?: json_encode($codigos);
        });
        prueba('CAR-02', 'Las carpetas agrupan a los educandos activos por sección, con sus fichas obligatorias entregadas, sin rutas de archivos', function () use ($scouter, $db, $educandoId, $sinRespuestaId) {
            $respuesta = $scouter->get('/api/documentos.php?accion=carpetas');
            $total = 0;
            $sitio = [];
            foreach ($respuesta['json']['secciones'] ?? [] as $seccion) {
                $total += count($seccion['educandos']);
                foreach ($seccion['educandos'] as $educando) {
                    $sitio[$educando['id']] = [$seccion['codigo'], $educando['entregadas']];
                }
            }
            $activos = (int) $db->query('SELECT COUNT(*) FROM educandos WHERE fecha_baja IS NULL')->fetchColumn();
            $suyas = (int) $db->query("SELECT COUNT(*) FROM documentos_educando d JOIN documentos_base b ON b.codigo = d.codigo_documento
                WHERE d.id_educando = {$educandoId} AND b.tipo = 'inscripcion' AND b.activo = 1 AND b.obligatorio = 1")->fetchColumn();
            return esperar($respuesta, 200) === true && $total === $activos && ($sitio[$educandoId] ?? null) === ['tropa', $suyas]
                && ($sitio[$sinRespuestaId][0] ?? null) === 'tropa' && !str_contains($respuesta['texto'], 'archivo')
                ?: json_encode([$respuesta['codigo'], $total, $activos, $sitio, $suyas]);
        });
        prueba('CAR-03', 'Todas las fichas sanitarias de una sección: archivos sueltos con el nombre; un documento desconocido → 400', function () use ($pedirFichas, $leerZip, $scouter, $db) {
            $respuesta = $pedirFichas($scouter);
            $nombres = array_keys($leerZip($respuesta));
            $registro = (string) $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'documentacion' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return esperar($respuesta, 200) === true && in_array('Prueba, Educando.pdf', $nombres, true) && in_array('Prueba, Sinrespuesta.pdf', $nombres, true)
                && in_array('Falta por entregar.txt', $nombres, true) && str_starts_with($registro, 'sección tropa: ficha_sanitaria_menor;')
                && $pedirFichas($scouter, ['documentos' => 'circular'])['codigo'] === 400
                && $pedirFichas($scouter, ['seccion' => 'colonia'])['codigo'] === 404
                ?: json_encode([$respuesta['codigo'], $nombres, $registro], JSON_UNESCAPED_UNICODE);
        });
        prueba('CAR-04', 'La carpeta de un educando lleva sus fichas y sus actividades, y nada de otros; cifrada si se pide', function () use ($pedirFichas, $leerZip, $scouter, $db, $educandoId) {
            $respuesta = $pedirFichas($scouter, ['contrasena' => 'clave-de-prueba'], '&educando=' . $educandoId);
            $archivos = $leerZip($respuesta, 'clave-de-prueba');
            $nombres = array_keys($archivos);
            $ajenos = array_filter($nombres, fn($nombre) => !str_starts_with($nombre, 'Prueba, Educando/') && $nombre !== 'Falta por entregar.txt');
            $circulares = array_filter($nombres, fn($nombre) => str_starts_with($nombre, 'Prueba, Educando/Actividades/') && str_contains($nombre, 'Circular de participación'));
            $registro = $db->query("SELECT id_educando FROM registro_accesos WHERE recurso = 'documentacion' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return esperar($respuesta, 200) === true && !$ajenos && $circulares && in_array('%PDF', array_map(fn($contenido) => substr((string) $contenido, 0, 4), $archivos), true)
                && array_filter($leerZip($respuesta), 'is_string') === [] && (int) $registro === $educandoId
                && $pedirFichas($scouter, [], '&educando=99999999')['codigo'] === 404
                ?: json_encode([$respuesta['codigo'], $nombres, $registro], JSON_UNESCAPED_UNICODE);
        });
        prueba('CAR-08', 'La ficha sanitaria no tiene miniatura, tampoco pidiéndola a mano (403); el documento sí se abre', function () use ($scouter, $estadoDocumentos, $educandoId) {
            $fichas = array_column($estadoDocumentos($scouter, $educandoId)['json']['documentos'], 'entrega', 'codigo');
            $ficha = $fichas['ficha_sanitaria_menor'];
            $ruta = '/api/documentos.php?accion=ver&id=' . $ficha['id'];
            $codigos = [$scouter->get($ruta . '&vista=1')['codigo'], $scouter->get($ruta)['codigo']];
            return $ficha['vista'] === false && $codigos === [403, 200] ?: json_encode([$ficha, $codigos]);
        });
        prueba('CAR-05', 'Por revisar: cuenta fichas, circulares y ausencias pendientes, y baja al revisar', function () use ($scouter, $documentosApi, $db, $educandoId, $fichaZip) {
            $cuenta = function () use ($scouter, $educandoId): ?int {
                foreach ($scouter->get('/api/documentos.php?accion=carpetas')['json']['secciones'] ?? [] as $seccion) {
                    foreach ($seccion['educandos'] as $educando) {
                        if ($educando['id'] === $educandoId) {
                            return $educando['por_revisar'];
                        }
                    }
                }
                return null;
            };
            $pendientes = fn(): int => (int) $db->query("SELECT (SELECT COUNT(*) FROM documentos_educando d JOIN documentos_base b ON b.codigo = d.codigo_documento
                    WHERE d.id_educando = {$educandoId} AND b.tipo = 'inscripcion' AND b.activo = 1 AND d.estado = 'pendiente')
                + (SELECT COUNT(*) FROM educandos_asistencias WHERE id_educando = {$educandoId} AND estado = 'si' AND archivo_entrega IS NOT NULL AND estado_circular = 'pendiente')
                + (SELECT COUNT(*) FROM ausencias_evento WHERE id_educando = {$educandoId} AND estado = 'pendiente')")->fetchColumn();
            $ficha = (int) $db->query('SELECT id FROM documentos_educando WHERE archivo = ' . $db->quote($fichaZip) . " AND id_educando = {$educandoId}")->fetchColumn();
            $db->exec("UPDATE documentos_educando SET estado = 'pendiente' WHERE id = {$ficha}");
            $antes = $cuenta();
            $iguales = $antes === $pendientes();
            $revision = $documentosApi($scouter, 'revisar', ['id' => (string) $ficha, 'estado' => 'corregir', 'observaciones' => 'Falta la firma']);
            return $iguales && $antes > 0 && esperar($revision, 200) === true && $cuenta() === $antes - 1 ?: json_encode([$antes, $pendientes(), $cuenta(), $revision['codigo']]);
        });
        prueba('CAR-06', 'Un educando dado de baja: en «bajas» y no en su sección; se descarga su carpeta, pero no va en el ZIP de la sección', function () use ($pedirFichas, $leerZip, $scouter, $tutor, $db, $sinRespuestaId, $ponerFicha, $fichaZip) {
            $ponerFicha->execute([$sinRespuestaId, $fichaZip]);
            $db->exec("UPDATE educandos SET fecha_baja = '2026-01-15' WHERE id = {$sinRespuestaId}");
            $datos = $scouter->get('/api/documentos.php?accion=carpetas')['json'];
            $enSeccion = array_filter($datos['secciones'], fn($seccion) => in_array($sinRespuestaId, array_column($seccion['educandos'], 'id'), true));
            $baja = array_column($datos['bajas'], null, 'id')[$sinRespuestaId] ?? null;
            $suya = $pedirFichas($scouter, [], '&educando=' . $sinRespuestaId);
            $nombres = array_keys($leerZip($suya));
            $deSeccion = array_keys($leerZip($pedirFichas($scouter)));
            $codigoTutor = $pedirFichas($tutor, [], '&educando=' . $sinRespuestaId)['codigo'];
            $db->exec("UPDATE educandos SET fecha_baja = NULL WHERE id = {$sinRespuestaId}");
            $db->exec("DELETE FROM documentos_educando WHERE id_educando = {$sinRespuestaId}");
            return $enSeccion === [] && ($baja['fecha_baja'] ?? null) === '2026-01-15' && esperar($suya, 200) === true && count($nombres) > 1
                && !array_filter($deSeccion, fn($nombre) => str_contains($nombre, 'Sinrespuesta')) && $codigoTutor === 403
                ?: json_encode([count($enSeccion), $baja, $suya['codigo'], $nombres, $deSeccion, $codigoTutor], JSON_UNESCAPED_UNICODE);
        });
        prueba('CAR-07', 'El historial de un educando dice la ronda y el estado de cada documento de actividad', function () use ($scouter, $db, $educandoId) {
            $documentos = $scouter->get('/api/superapi.php?ruta=educando_documentos&educando=' . $educandoId)['json'] ?? [];
            $mal = array_filter($documentos, fn($documento) => $documento['ronda'] !== rondaActual(new DateTimeImmutable($documento['fecha_inicio']))
                || !in_array($documento['estado'], ['pendiente', 'revisado', 'corregir'], true)
                || ($documento['tipo'] === 'circular' && !is_bool($documento['asiste'])));
            return $documentos !== [] && $mal === [] ?: json_encode($documentos);
        });
        // Se deja como estaba.
        $db->exec("DELETE FROM documentos_educando WHERE archivo = " . $db->quote($fichaZip));
        $db->exec("DELETE FROM educandos WHERE id = {$sinRespuestaId}");
        unlink(__DIR__ . '/../../storage/documentos/' . $fichaZip);
        foreach ($fichasAntes as $ficha) {
            $db->prepare('INSERT INTO documentos_educando (' . implode(', ', array_keys($ficha)) . ') VALUES (' . implode(', ', array_fill(0, count($ficha), '?')) . ')')
                ->execute(array_values($ficha));
        }
    }

    echo "\nPermisos de los educandos (E-20)\n";
    // Educando propio para estas pruebas, con el tutor de prueba. Se entregan documentos reales
    // del catálogo (ficha de inscripción y circulares de cada permiso).
    $educandoPermisosId = crearEducando($db, '99999991Z', null, $tutorId);
    $entregaDe = function (string $codigo) use ($estadoDocumentos, $scouter, $educandoPermisosId): ?array {
        foreach ($estadoDocumentos($scouter, $educandoPermisosId)['json']['documentos'] ?? [] as $documento) {
            if ($documento['codigo'] === $codigo) {
                return $documento;
            }
        }
        return null;
    };
    $revisarCon = function (ClienteHttp $cliente, string $codigo, string $estado, array $permisos = [], string $observaciones = '')
        use ($documentosApi, $entregaDe): array {
        $campos = ['id' => (string) ($entregaDe($codigo)['entrega']['id'] ?? 0), 'estado' => $estado, 'observaciones' => $observaciones];
        foreach ($permisos as $permiso => $valor) {
            $campos['permisos[' . $permiso . ']'] = $valor;
        }
        return $documentosApi($cliente, 'revisar', $campos);
    };
    $permisosEnTabla = function (ClienteHttp $cliente) use ($educandoPermisosId): ?array {
        $respuesta = $cliente->get('/api/superapi.php?ruta=tabla&tabla=educandos');
        foreach ($respuesta['json']['registros'] ?? [] as $registro) {
            if ((int) $registro['id'] === $educandoPermisosId) {
                $valores = [];
                foreach (['whatsapp', 'volver_solo', 'vehiculo', 'imagen'] as $codigo) {
                    $valores[$codigo] = $registro['permisos'][$codigo]['concedido'] ?? null;
                }
                return $valores;
            }
        }
        return null;
    };
    foreach (['ficha_inscripcion', 'autorizacion_whatsapp', 'autorizacion_imagen_menor', 'autorizacion_imagen_mayor'] as $codigo) {
        $entregar($tutor, $educandoPermisosId, '', $codigo);
    }
    prueba('PED-01', 'Sin documentos revisados, los cuatro permisos salen «sin datos»', function () use ($permisosEnTabla, $scouter) {
        $valores = $permisosEnTabla($scouter);
        return $valores === ['whatsapp' => null, 'volver_solo' => null, 'vehiculo' => null, 'imagen' => null] ?: json_encode($valores);
    });
    prueba('PED-02', 'La ficha dice qué permisos recoge, con su valor actual', function () use ($entregaDe) {
        $permisos = $entregaDe('ficha_inscripcion')['permisos'] ?? [];
        return array_column($permisos, 'codigo') === ['whatsapp', 'volver_solo', 'vehiculo', 'imagen']
            && array_column($permisos, 'concedido') === [null, null, null, null] ?: json_encode($permisos);
    });
    prueba('PED-03', 'Marcar la ficha como correcta sin indicar todos los permisos → 400', function () use ($revisarCon, $scouter, $entregaDe) {
        $respuesta = $revisarCon($scouter, 'ficha_inscripcion', 'revisado', ['whatsapp' => 'si', 'volver_solo' => 'no', 'vehiculo' => 'si']);
        return esperar($respuesta, 400) === true && $entregaDe('ficha_inscripcion')['entrega']['estado'] === 'pendiente'
            ?: $respuesta['texto'];
    });
    prueba('PED-04', 'Un tutor no puede revisar ni anotar permisos → 403', fn() => esperar($revisarCon($tutor, 'ficha_inscripcion', 'revisado',
        ['whatsapp' => 'si', 'volver_solo' => 'si', 'vehiculo' => 'si', 'imagen' => 'si']), 403));
    prueba('PED-05', 'Revisar la ficha guarda los cuatro permisos, también los «no»', function () use ($revisarCon, $scouter, $permisosEnTabla) {
        $respuesta = $revisarCon($scouter, 'ficha_inscripcion', 'revisado',
            ['whatsapp' => 'si', 'volver_solo' => 'no', 'vehiculo' => 'si', 'imagen' => 'no']);
        $valores = $permisosEnTabla($scouter);
        return esperar($respuesta, 200) === true
            && $valores === ['whatsapp' => true, 'volver_solo' => false, 'vehiculo' => true, 'imagen' => false]
            ?: json_encode([$respuesta['texto'], $valores]);
    });
    prueba('PED-06', 'Revisar una circular específica solo cambia su permiso', function () use ($revisarCon, $scouter, $permisosEnTabla) {
        // Se manda también otro permiso: el servidor solo guarda el del documento.
        $respuesta = $revisarCon($scouter, 'autorizacion_whatsapp', 'revisado', ['whatsapp' => 'no', 'vehiculo' => 'no']);
        $valores = $permisosEnTabla($scouter);
        return esperar($respuesta, 200) === true
            && $valores === ['whatsapp' => false, 'volver_solo' => false, 'vehiculo' => true, 'imagen' => false]
            ?: json_encode([$respuesta['texto'], $valores]);
    });
    prueba('PED-07', 'Las dos autorizaciones de imagen cambian el mismo permiso y vale la última', function () use ($revisarCon, $scouter, $permisosEnTabla) {
        $menor = $revisarCon($scouter, 'autorizacion_imagen_menor', 'revisado', ['imagen' => 'si'])['codigo'];
        $trasMenor = $permisosEnTabla($scouter)['imagen'] ?? 'falta';
        $mayor = $revisarCon($scouter, 'autorizacion_imagen_mayor', 'revisado', ['imagen' => 'no'])['codigo'];
        $trasMayor = $permisosEnTabla($scouter)['imagen'] ?? 'falta';
        return $menor === 200 && $mayor === 200 && $trasMenor === true && $trasMayor === false
            ?: json_encode([$menor, $trasMenor, $mayor, $trasMayor]);
    });
    prueba('PED-08', '«A corregir» no cambia los permisos', function () use ($revisarCon, $scouter, $permisosEnTabla) {
        $antes = $permisosEnTabla($scouter);
        $respuesta = $revisarCon($scouter, 'ficha_inscripcion', 'corregir', [], 'Falta la firma');
        return esperar($respuesta, 200) === true && $permisosEnTabla($scouter) === $antes ?: $respuesta['texto'];
    });
    prueba('PED-09', 'Volver a entregar deja el documento pendiente y mantiene el permiso', function () use ($entregar, $tutor, $educandoPermisosId, $entregaDe, $permisosEnTabla, $scouter) {
        $antes = $permisosEnTabla($scouter);
        $respuesta = $entregar($tutor, $educandoPermisosId, '', 'autorizacion_whatsapp');
        return esperar($respuesta, 200) === true && $entregaDe('autorizacion_whatsapp')['entrega']['estado'] === 'pendiente'
            && $permisosEnTabla($scouter) === $antes ?: $respuesta['texto'];
    });
    prueba('PED-10', 'El tutor ve los permisos de su educando en la tabla', function () use ($permisosEnTabla, $tutor) {
        $valores = $permisosEnTabla($tutor);
        return $valores === ['whatsapp' => false, 'volver_solo' => false, 'vehiculo' => true, 'imagen' => false] ?: json_encode($valores);
    });
    prueba('PED-11', 'Borrar un educando borra sus permisos', function () use ($db, $educandoPermisosId) {
        $antes = (int) $db->query("SELECT COUNT(*) FROM educandos_permisos WHERE id_educando = {$educandoPermisosId}")->fetchColumn();
        // E-38: la API ya no borra educandos; se usa el borrado de los datos vencidos. Los
        // archivos se quitan aquí para no dejar restos de la prueba en storage/.
        $archivos = Educando::buscar($db, $educandoPermisosId)?->archivos($db) ?? [];
        Educando::buscar($db, $educandoPermisosId)?->borrarConDependencias($db);
        $despues = (int) $db->query("SELECT COUNT(*) FROM educandos_permisos WHERE id_educando = {$educandoPermisosId}")->fetchColumn();
        $base = __DIR__ . '/../../storage/documentos/';
        foreach ($archivos as $archivo) {
            if (is_file($base . $archivo)) {
                unlink($base . $archivo);
            }
        }
        if ($archivos && is_dir(dirname($base . $archivos[0])) && count(scandir(dirname($base . $archivos[0]))) === 2) {
            rmdir(dirname($base . $archivos[0]));
        }
        return $antes === 4 && $despues === 0 ?: json_encode([$antes, $despues]);
    });

    echo "\nAutorización de ausencia por actividad (E-21)\n";
    // Evento de la tropa sin circular y con el plazo abierto: la autorización también se
    // ofrece sin circular. Y otro ya pasado de esta ronda (el educando ya es de tropa), con
    // el plazo cerrado.
    $eventoAusencia = crearEvento($db, 'Prueba automática ausencia', 'tropa', '2027-06-19', [36500, 0]);
    $eventoAusenciaCerrado = crearEvento($db, 'Prueba automática ausencia cerrada', 'tropa', '2026-11-14', [7, 0]);
    $db->prepare("INSERT INTO educandos_asistencias (id_educando, id_evento, estado) VALUES (?, ?, 'si')")
        ->execute([$educandoId, $eventoAusenciaCerrado]);
    $subirAusencia = fn(ClienteHttp $cliente, int $evento, int $educando) =>
        $cliente->post("/api/archivo.php?tipo=ausencia&evento={$evento}&educando={$educando}", [
            'archivo' => new CURLFile($imagen, 'image/png', 'ausencia.png'),
        ]);
    $revisarAusencia = fn(ClienteHttp $cliente, string $estado, string $observaciones = '') =>
        $cliente->post('/api/documentos.php?accion=revisar_ausencia', [
            'evento' => $eventoAusencia, 'educando' => $educandoId, 'estado' => $estado, 'observaciones' => $observaciones,
        ]);
    $filaAusencia = function (int $evento) use ($scouter, $vistaAsistencia, $educandoId) {
        $respuesta = $vistaAsistencia($scouter, $evento)['json'] ?? [];
        $fila = array_values(array_filter((array) ($respuesta['educandos'] ?? []),
            fn($educando) => (int) $educando['id'] === $educandoId))[0] ?? null;
        return [$fila, $respuesta['ausencia_disponible'] ?? null];
    };
    $archivoAusencia = function (int $evento) use ($db, $educandoId): string {
        $consulta = $db->prepare('SELECT archivo FROM ausencias_evento WHERE id_evento = ? AND id_educando = ?');
        $consulta->execute([$evento, $educandoId]);
        return (string) $consulta->fetchColumn();
    };
    prueba('AUS-01', 'El catálogo tiene dos grupos y la autorización ya no está entre las fichas permanentes', function () use ($admin, $estadoDocumentos, $tutor, $educandoId) {
        $tipos = array_column((array) ($admin->get('/api/documentos.php?accion=plantillas&todos=1')['json'] ?? []), 'tipo', 'codigo');
        $fichas = array_column((array) ($estadoDocumentos($tutor, $educandoId)['json']['documentos'] ?? []), 'codigo');
        return ($tipos['participacion'] ?? null) === 'actividad' && ($tipos['autorizacion_ausencia'] ?? null) === 'actividad'
            && ($tipos['ficha_inscripcion'] ?? null) === 'inscripcion'
            && !in_array('autorizacion_ausencia', $fichas, true) && !in_array('participacion', $fichas, true)
            ?: json_encode([$tipos, $fichas]);
    });
    prueba('AUS-02', 'La circular de participación sigue sin poder desactivarse → 400', fn() => esperar($documentosApi($admin, 'guardar_plantilla',
        ['codigo' => 'participacion', 'nombre' => 'Autorización de participación en actividades', 'activo' => '0']), 400));
    prueba('AUS-03', 'Si el educando no asiste, no se entrega → 409', fn() => esperar($subirAusencia($tutor, $eventoAusencia, $educandoId), 409));
    prueba('AUS-04', 'El tutor la entrega (también sin circular) y va a la carpeta del educando en la ronda del evento', function () use ($tutor, $subirAusencia, $eventoAusencia, $educandoId, $filaAusencia, $archivoAusencia) {
        $tutor->json('/api/superapi.php?ruta=asistencia_tutor', ['evento' => $eventoAusencia, 'educando' => $educandoId, 'estado' => 'si']);
        $respuesta = $subirAusencia($tutor, $eventoAusencia, $educandoId);
        [$fila, $disponible] = $filaAusencia($eventoAusencia);
        $partes = explode('/', $archivoAusencia($eventoAusencia));
        $delTutor = array_values(array_filter(
            (array) ($tutor->get('/api/superapi.php?ruta=asistencia_tutor&evento=' . $eventoAusencia)['json'] ?? []),
            fn($asistencia) => (int) $asistencia['educando_id'] === $educandoId))[0] ?? null;
        return esperar($respuesta, 200) === true && ($fila['ausencia'] ?? null) === 'pendiente' && $disponible === true
            && count($partes) === 4 && $partes[0] === rondaActual(new DateTimeImmutable('2027-06-19')) && $partes[1] === 'tropa'
            && str_starts_with($partes[3], 'ausencia-evento-' . $eventoAusencia . '-')
            && ($delTutor['estado_ausencia'] ?? null) === 'pendiente' && ($delTutor['ausencia_disponible'] ?? null) === true
            ?: json_encode([$respuesta['texto'], $fila, $partes, $delTutor]);
    });
    prueba('AUS-05', 'El tutor no la entrega para otro educando → 403', fn() => esperar($subirAusencia($tutor, $eventoAusencia, $educandoAjenoId), 403));
    prueba('AUS-06', 'Se puede entregar otra para otro evento', function () use ($tutor, $subirAusencia, $eventoRevision, $educandoId, $db) {
        $respuesta = $subirAusencia($tutor, $eventoRevision, $educandoId);
        $total = (int) $db->query("SELECT COUNT(*) FROM ausencias_evento WHERE id_educando = {$educandoId}")->fetchColumn();
        return esperar($respuesta, 200) === true && $total === 2 ?: json_encode([$respuesta['texto'], $total]);
    });
    // E-32: el monitor ya no la entrega en nombre de la familia, ni fuera de plazo.
    prueba('AUS-07', 'Fuera de plazo el tutor no la entrega (409) y un monitor tampoco (403)', function () use ($tutor, $scouter, $subirAusencia, $eventoAusenciaCerrado, $educandoId) {
        $delTutor = $subirAusencia($tutor, $eventoAusenciaCerrado, $educandoId)['codigo'];
        $delMonitor = $subirAusencia($scouter, $eventoAusenciaCerrado, $educandoId)['codigo'];
        return $delTutor === 409 && $delMonitor === 403 ?: json_encode([$delTutor, $delMonitor]);
    });
    prueba('AUS-08', 'Un tutor no la revisa (403); corregir exige decir qué (400); el monitor la marca correcta', function () use ($tutor, $scouter, $revisarAusencia, $filaAusencia, $eventoAusencia) {
        $tutorCodigo = $revisarAusencia($tutor, 'revisado')['codigo'];
        $sinTexto = $revisarAusencia($scouter, 'corregir', ' ')['codigo'];
        $corregir = $revisarAusencia($scouter, 'corregir', 'Falta la fecha')['codigo'];
        [$filaCorregir] = $filaAusencia($eventoAusencia);
        $correcta = $revisarAusencia($scouter, 'revisado')['codigo'];
        [$fila] = $filaAusencia($eventoAusencia);
        return $tutorCodigo === 403 && $sinTexto === 400 && $corregir === 200 && $correcta === 200
            && ($filaCorregir['observaciones_ausencia'] ?? null) === 'Falta la fecha' && ($fila['ausencia'] ?? null) === 'revisado'
            ?: json_encode([$tutorCodigo, $sinTexto, $corregir, $correcta, $filaCorregir, $fila]);
    });
    prueba('AUS-09', 'Volver a entregarla la deja por revisar y borra el archivo anterior', function () use ($tutor, $subirAusencia, $eventoAusencia, $educandoId, $filaAusencia, $archivoAusencia) {
        $anterior = __DIR__ . '/../../storage/documentos/' . $archivoAusencia($eventoAusencia);
        $respuesta = $subirAusencia($tutor, $eventoAusencia, $educandoId);
        [$fila] = $filaAusencia($eventoAusencia);
        return esperar($respuesta, 200) === true && !is_file($anterior) && ($fila['ausencia'] ?? null) === 'pendiente'
            ?: json_encode([$respuesta['texto'], is_file($anterior), $fila]);
    });
    prueba('AUS-10', 'El monitor la ve y el acceso queda registrado; un tutor no ve la de otro educando (403)', function () use ($scouter, $tutor, $eventoAusencia, $educandoId, $educandoAjenoId, $registros) {
        $antes = $registros('ausencia', 'scouter');
        $ver = $scouter->get("/api/archivo.php?tipo=ausencia&evento={$eventoAusencia}&educando={$educandoId}");
        $ajena = $tutor->get("/api/archivo.php?tipo=ausencia&evento={$eventoAusencia}&educando={$educandoAjenoId}")['codigo'];
        return esperar($ver, 200) === true && $registros('ausencia', 'scouter') === $antes + 1 && $ajena === 403
            ?: json_encode([$ver['codigo'], $antes, $registros('ausencia', 'scouter'), $ajena]);
    });
    prueba('AUS-11', 'La ventana de documentación del educando incluye sus autorizaciones de ausencia', function () use ($scouter, $educandoId, $eventoAusencia) {
        $documentos = (array) ($scouter->get('/api/superapi.php?ruta=educando_documentos&educando=' . $educandoId)['json'] ?? []);
        $ausencias = array_filter($documentos, fn($documento) => ($documento['tipo'] ?? '') === 'ausencia'
            && (int) $documento['evento_id'] === $eventoAusencia);
        return count($ausencias) === 1 ?: json_encode($documentos);
    });
    prueba('AUS-12', 'Si el administrador la desactiva, deja de ofrecerse y no se entrega (409)', function () use ($admin, $tutor, $documentosApi, $subirAusencia, $eventoAusencia, $educandoId, $filaAusencia) {
        $nombre = 'Autorización para ausentarse de actividades';
        $desactivar = $documentosApi($admin, 'guardar_plantilla', ['codigo' => 'autorizacion_ausencia', 'nombre' => $nombre, 'activo' => '0']);
        $subida = $subirAusencia($tutor, $eventoAusencia, $educandoId)['codigo'];
        [, $disponible] = $filaAusencia($eventoAusencia);
        $activar = $documentosApi($admin, 'guardar_plantilla', ['codigo' => 'autorizacion_ausencia', 'nombre' => $nombre, 'activo' => '1']);
        return esperar($desactivar, 200) === true && $subida === 409 && $disponible === false && esperar($activar, 200) === true
            ?: json_encode([$desactivar['texto'], $subida, $disponible, $activar['texto']]);
    });

    echo "\nCopias de seguridad desde la web (E-12)\n";
    require_once __DIR__ . '/../copias/comun-copias.php';
    $copiaFalsa = carpetaCopias() . '/ingeriar-copia-1999-01-01-000000.zip';
    file_put_contents($copiaFalsa, 'copia de prueba');
    try {
        prueba('COP-01', 'Un monitor no ve las copias de seguridad → 403', fn() => esperar($scouter->get('/api/copias.php?accion=listar'), 403));
        prueba('COP-02', 'El administrador ve la lista de copias', function () use ($admin) {
            $respuesta = $admin->get('/api/copias.php?accion=listar');
            return esperar($respuesta, 200) === true && in_array('ingeriar-copia-1999-01-01-000000.zip',
                array_column($respuesta['json']['copias'] ?? [], 'nombre'), true) ?: $respuesta['texto'];
        });
        prueba('COP-03', 'Un nombre que no es de copia (../) se rechaza → 400', fn() => esperar(
            $admin->get('/api/copias.php?accion=descargar&nombre=' . urlencode('../server/data/config.php')), 400));
        prueba('COP-04', 'Descargar una copia queda en el registro de accesos', function () use ($admin, $registros) {
            $antes = $registros('copia_seguridad', 'admin');
            $respuesta = $admin->get('/api/copias.php?accion=descargar&nombre=ingeriar-copia-1999-01-01-000000.zip');
            return esperar($respuesta, 200) === true && $respuesta['texto'] === 'copia de prueba'
                && $registros('copia_seguridad', 'admin') === $antes + 1 ?: 'sin registro';
        });
    } finally {
        unlink($copiaFalsa);
    }

    echo "\nCirculares prerrellenadas (E-28)\n";
    $pdfPrueba = crearPdfFormulario(['Text1', 'Text2', 'Text12'], ['Button4', 'Button5']);
    prueba('CIR-01', 'Rellena los campos de texto y conserva tildes, eñes y paréntesis', function () use ($pdfPrueba) {
        $valores = ['Text1' => 'Acampada (Peñíscola) «invierno»', 'Text2' => 'Ángela Muñoz', 'Text12' => 'Íñigo Pérez'];
        $leidos = CircularPdf::valoresCampos(CircularPdf::rellenar($pdfPrueba, $valores));
        return array_intersect_key($leidos, $valores) == $valores ?: json_encode($leidos, JSON_UNESCAPED_UNICODE);
    });
    prueba('CIR-02', 'Marca la casilla pedida con su estado «marcada» y deja las demás', function () use ($pdfPrueba) {
        $leidos = CircularPdf::valoresCampos(CircularPdf::rellenar($pdfPrueba, ['Button4' => true, 'Button5' => false]));
        return ($leidos['Button4'] ?? null) === 'No' && ($leidos['Button5'] ?? null) === 'Off' ?: json_encode($leidos);
    });
    prueba('CIR-03', 'Un campo que el PDF no tiene se anota y no impide rellenar el resto', function () use ($pdfPrueba) {
        $leidos = CircularPdf::valoresCampos(CircularPdf::rellenar($pdfPrueba, ['Text1' => 'Sí', 'NoExiste' => 'x']));
        return ($leidos['Text1'] ?? null) === 'Sí' && CircularPdf::$camposNoEncontrados === ['NoExiste']
            ?: json_encode([$leidos, CircularPdf::$camposNoEncontrados]);
    });
    prueba('CIR-16', 'Desplegables: una opción de la lista, un número elige esa posición y lo que no encaja se anota', function () {
        $pdf = crearPdfFormulario([], [], [
            'Dia' => ['1', '2', '17'],
            'Mes' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
            'Anio' => ['2025', '2026'],
        ]);
        $leidos = CircularPdf::valoresCampos(CircularPdf::rellenar($pdf, ['Dia' => '17', 'Mes' => '12', 'Anio' => '2040']));
        return ($leidos['Dia'] ?? null) === '17' && ($leidos['Mes'] ?? null) === 'diciembre' && !isset($leidos['Anio'])
            && CircularPdf::$camposNoEncontrados === ['Anio']
            ?: json_encode([$leidos, CircularPdf::$camposNoEncontrados], JSON_UNESCAPED_UNICODE);
    });
    prueba('CIR-04', 'Una plantilla sin campos de formulario sale igual (en blanco)', function () {
        $sinCampos = crearPdfFormulario([]);
        return CircularPdf::rellenar($sinCampos, ['Text1' => 'x']) === $sinCampos ?: 'el PDF ha cambiado';
    });
    prueba('CIR-05', 'La actualización añadida es un PDF válido: cada referencia nueva apunta a su objeto', function () use ($pdfPrueba) {
        $relleno = CircularPdf::rellenar($pdfPrueba, ['Text1' => 'Prueba', 'Button4' => true]);
        if (!str_starts_with($relleno, $pdfPrueba)) {
            return 'no se ha conservado el original';
        }
        preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $relleno, $fin);
        preg_match_all('/(\d+) 1\n(\d{10}) 00000 n /', substr($relleno, (int) $fin[1]), $entradas, PREG_SET_ORDER);
        foreach ($entradas as [, $numero, $posicion]) {
            if (substr($relleno, (int) $posicion, strlen($numero) + 6) !== $numero . ' 0 obj') {
                return "el objeto {$numero} no está donde dice la tabla";
            }
        }
        preg_match('/startxref\s+(\d+)/', $pdfPrueba, $anterior);
        return count($entradas) > 0 && str_contains($relleno, '/Prev ' . $anterior[1]) ?: 'falta la tabla o /Prev';
    });

    // Circular de un evento: si el grupo no tiene plantilla, la prueba pone una ficticia con los
    // campos de la correspondencia y la quita al terminar; si la tiene, se usa la del grupo.
    // Lo mismo con la autorización de ausencia.
    $prepararPlantilla = function (string $codigo, string $archivoPrueba) use ($db): array {
        $stmt = $db->prepare('SELECT archivo_plantilla FROM documentos_base WHERE codigo = ?');
        $stmt->execute([$codigo]);
        $delGrupo = $stmt->fetchColumn();
        $correspondencia = CircularEvento::correspondencia($codigo);
        if (!$delGrupo) {
            $textos = array_keys(array_filter($correspondencia, fn($dato) => !str_contains($dato, '=')));
            $casillas = array_keys(array_filter($correspondencia, fn($dato) => str_contains($dato, '=')));
            file_put_contents(__DIR__ . '/../../storage/documentos/biblioteca/' . $archivoPrueba,
                crearPdfFormulario($textos, $casillas));
            $db->prepare('UPDATE documentos_base SET archivo_plantilla = ? WHERE codigo = ?')
                ->execute([$archivoPrueba, $codigo]);
        }
        return [(bool) $delGrupo, fn(string $dato) => array_search($dato, $correspondencia, true)];
    };
    [$plantillaGrupo, $campoDe] = $prepararPlantilla('participacion', PLANTILLA_CIRCULAR_PRUEBAS);
    [$ausenciaGrupo, $campoAusencia] = $prepararPlantilla('autorizacion_ausencia', PLANTILLA_AUSENCIA_PRUEBAS);
    // Solo se comprueban los campos que tenga la plantilla (la del grupo puede ser otra).
    $comprobarCampos = function (array $respuesta, array $esperados): bool|string {
        if (esperar($respuesta, 200) !== true) {
            return esperar($respuesta, 200);
        }
        $leidos = CircularPdf::valoresCampos($respuesta['texto']);
        $esperados = array_intersect_key($esperados, array_flip(CircularPdf::nombresCampos($respuesta['texto'])));
        unset($esperados['']);
        return $esperados !== [] && array_intersect_key($leidos, $esperados) == $esperados
            && str_contains($respuesta['cabeceras']['cache-control'] ?? '', 'no-store')
            ?: json_encode([$leidos, $respuesta['cabeceras']['cache-control'] ?? null], JSON_UNESCAPED_UNICODE);
    };
    $eventoCircular = crearEvento($db, 'Prueba automática circular rellenada', 'tropa', '2027-06-19');
    $db->prepare("UPDATE eventos SET circular = 1, lugar = 'Albergue «La Senda»' WHERE id = ?")->execute([$eventoCircular]);
    $db->prepare("UPDATE usuarios_educandos SET relacion = 'madre' WHERE id_usuario = ? AND id_educando = ?")
        ->execute([$tutorId, $educandoId]);
    $circular = fn(ClienteHttp $cliente, int $educando) =>
        $cliente->get("/api/archivo.php?tipo=circular&evento={$eventoCircular}&educando={$educando}");
    prueba('CIR-06', 'El tutor descarga la circular con los datos del evento, del educando, suyos y la fecha del día', function () use ($circular, $tutor, $educandoId, $campoDe, $plantillaGrupo, $db) {
        $respuesta = $circular($tutor, $educandoId);
        if (esperar($respuesta, 200) !== true) {
            return esperar($respuesta, 200);
        }
        $leidos = CircularPdf::valoresCampos($respuesta['texto']);
        $esperados = [
            $campoDe('evento.nombre') => 'Prueba automática circular rellenada',
            $campoDe('evento.lugar') => 'Albergue «La Senda»',
            $campoDe('evento.fecha_inicio') => '19/06/2027',
            $campoDe('descarga.fecha') => $db->query("SELECT DATE_FORMAT(CURDATE(), '%d/%m/%Y')")->fetchColumn(),
            $campoDe('educando.nombre_completo') => 'Educando Prueba',
            $campoDe('educando.fecha_nacimiento') => '01/03/2015',
            $campoDe('tutor.nombre_completo') => 'tutor Prueba',
            $campoDe('tutor.relacion=madre') => 'No',
            $campoDe('tutor.relacion=padre') => 'Off',
        ];
        // Con la plantilla real del grupo solo se comprueban los campos que tenga.
        if ($plantillaGrupo) {
            $esperados = array_intersect_key($esperados, array_flip(CircularPdf::nombresCampos($respuesta['texto'])));
        }
        unset($esperados['']);
        return array_intersect_key($leidos, $esperados) == $esperados
            && str_contains($respuesta['cabeceras']['cache-control'] ?? '', 'no-store')
            ?: json_encode([$leidos, $respuesta['cabeceras']['cache-control'] ?? null], JSON_UNESCAPED_UNICODE);
    });
    $educandoAjeno = crearEducando($db, '99999990Z', null, null);
    prueba('CIR-07', 'Un tutor no descarga la circular de un educando que no es suyo → 403', fn() =>
        esperar($circular($tutor, $educandoAjeno), 403));
    prueba('CIR-08', 'Un educando que no existe → 404', fn() => esperar($circular($scouter, 999999999), 404));
    prueba('CIR-09', 'Un monitor la descarga con los datos del tutor del educando (opción B)', function () use ($circular, $scouter, $educandoId, $campoDe) {
        $respuesta = $circular($scouter, $educandoId);
        $leidos = CircularPdf::valoresCampos($respuesta['texto']);
        $campo = $campoDe('tutor.nombre_completo');
        return esperar($respuesta, 200) === true && ($campo === false || ($leidos[$campo] ?? null) === 'tutor Prueba')
            ?: json_encode([$respuesta['codigo'], $leidos], JSON_UNESCAPED_UNICODE);
    });
    prueba('CIR-10', 'Cada descarga de la circular rellenada queda en el registro de accesos', function () use ($db, $educandoId, $eventoCircular) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM registro_accesos WHERE accion = 'descargar' AND recurso = 'circular'
                              AND id_educando = ? AND detalle = ?");
        $stmt->execute([$educandoId, 'evento ' . $eventoCircular]);
        return (int) $stmt->fetchColumn() === 2 ?: 'descargas registradas: ' . $stmt->fetchColumn();
    });
    prueba('CIR-11', 'Sin educando, la circular se descarga en blanco como antes', function () use ($tutor, $eventoCircular, $db) {
        $respuesta = $tutor->get("/api/archivo.php?tipo=circular&evento={$eventoCircular}");
        $plantilla = basename((string) $db->query("SELECT archivo_plantilla FROM documentos_base WHERE codigo = 'participacion'")->fetchColumn());
        return esperar($respuesta, 200) === true
            && $respuesta['texto'] === file_get_contents(__DIR__ . '/../../storage/documentos/biblioteca/' . $plantilla)
            ?: 'no es la plantilla en blanco';
    });
    $ausencia = fn(ClienteHttp $cliente, int $educando) =>
        $cliente->get("/api/archivo.php?tipo=plantilla_ausencia&evento={$eventoCircular}&educando={$educando}");
    prueba('CIR-12', 'El tutor descarga la autorización de ausencia rellenada', fn() => $comprobarCampos(
        $ausencia($tutor, $educandoId),
        [
            $campoAusencia('evento.nombre') => 'Prueba automática circular rellenada',
            $campoAusencia('educando.nombre_completo') => 'Educando Prueba',
            $campoAusencia('tutor.nombre_completo') => 'tutor Prueba',
            $campoAusencia('tutor.relacion=madre') => 'No',
            $campoAusencia('tutor.relacion=padre') => 'Off',
        ]
    ));
    prueba('CIR-13', 'Un tutor no descarga la autorización de ausencia de un educando que no es suyo → 403', fn() =>
        esperar($ausencia($tutor, $educandoAjeno), 403));
    prueba('CIR-14', 'La autorización de ausencia rellenada necesita el educando → 404', fn() =>
        esperar($tutor->get("/api/archivo.php?tipo=plantilla_ausencia&evento={$eventoCircular}"), 404));
    prueba('CIR-15', 'Cada descarga de la autorización de ausencia rellenada queda en el registro', function () use ($db, $educandoId, $eventoCircular) {
        $stmt = $db->prepare("SELECT COUNT(*) FROM registro_accesos WHERE accion = 'descargar' AND recurso = 'ausencia'
                              AND id_educando = ? AND detalle = ?");
        $stmt->execute([$educandoId, 'evento ' . $eventoCircular]);
        return (int) $stmt->fetchColumn() === 1 ?: 'descargas registradas: ' . $stmt->fetchColumn();
    });
    echo "\nRevisión de permisos (E-32)\n";
    // Cambia un permiso del cargo tutor durante la comprobación y lo restaura siempre. Los
    // permisos se recargan en cada petición, así que el cambio tiene efecto inmediato.
    $sinPermisoTutor = function (string $permiso, callable $comprobacion) use ($db) {
        $db->prepare("DELETE FROM roles_permisos WHERE codigo_rol = 'tutor' AND codigo_permiso = ?")->execute([$permiso]);
        try {
            return $comprobacion();
        } finally {
            $db->prepare("INSERT IGNORE INTO roles_permisos (codigo_rol, codigo_permiso) VALUES ('tutor', ?)")->execute([$permiso]);
        }
    };
    $lecturasTutor = fn() => [
        'circular' => $tutor->get("/api/archivo.php?tipo=entrega&evento={$eventoTropa}&educando={$educandoId}")['codigo'],
        'historial' => $tutor->get('/api/superapi.php?ruta=educando_documentos&educando=' . $educandoId)['codigo'],
        'fichas' => $estadoDocumentos($tutor, $educandoId)['codigo'],
    ];
    prueba('PRM-01', 'Un monitor no entrega fichas en nombre de la familia (403) y no se le ofrece', function () use ($entregar, $scouter, $estadoDocumentos, $educandoId) {
        $entrega = $entregar($scouter, $educandoId)['codigo'];
        $puedeSubir = $estadoDocumentos($scouter, $educandoId)['json']['puede_subir'] ?? null;
        return $entrega === 403 && $puedeSubir === false ?: json_encode([$entrega, $puedeSubir]);
    });
    prueba('PRM-02', 'Un monitor no entrega la autorización de ausencia, ni en plazo (403)', function () use ($subirAusencia, $scouter, $eventoAusencia, $educandoId, $vistaAsistencia) {
        $entrega = $subirAusencia($scouter, $eventoAusencia, $educandoId)['codigo'];
        $permisos = $vistaAsistencia($scouter, $eventoAusencia)['json']['permisos'] ?? [];
        return $entrega === 403 && !array_key_exists('subir_ausencias', $permisos) ?: json_encode([$entrega, $permisos]);
    });
    prueba('PRM-03', 'El tutor ve lo de su educando con educandos.ver_propios en todas las rutas (sin él, 403)', function () use ($sinPermisoTutor, $lecturasTutor) {
        $sinResponder = $sinPermisoTutor('asistencia.responder_propios', $lecturasTutor);
        $sinVer = $sinPermisoTutor('educandos.ver_propios', $lecturasTutor);
        return array_unique(array_values($sinResponder)) === [200] && array_unique(array_values($sinVer)) === [403]
            ?: json_encode(['sin responder_propios' => $sinResponder, 'sin ver_propios' => $sinVer]);
    });
    prueba('PRM-04', 'El calendario del tutor solo trae los eventos de las secciones de sus educandos y los de todos', function () use ($tutor, $scouter, $eventoTropa, $eventoColonia, $eventoFuturo) {
        $ids = fn(ClienteHttp $cliente) => array_map('intval', array_column(
            (array) ($cliente->get('/api/superapi.php?ruta=tabla&tabla=eventos')['json']['registros'] ?? []), 'id'));
        $delTutor = $ids($tutor);
        $delMonitor = $ids($scouter);
        return in_array($eventoTropa, $delTutor, true) && in_array($eventoFuturo, $delTutor, true)
            && !in_array($eventoColonia, $delTutor, true) && in_array($eventoColonia, $delMonitor, true)
            ?: 'tutor: tropa ' . var_export(in_array($eventoTropa, $delTutor, true), true)
                . ', colonia ' . var_export(in_array($eventoColonia, $delTutor, true), true);
    });
    prueba('PRM-05', 'El monitor solo recibe de la lista de usuarios a los posibles responsables, sin email ni teléfono', function () use ($scouter, $admin, $tutorId) {
        $respuesta = $scouter->get('/api/superapi.php?ruta=tabla&tabla=usuarios')['json'] ?? [];
        $registros = (array) ($respuesta['registros'] ?? []);
        $ids = array_map('intval', array_column($registros, 'id'));
        $conContacto = array_filter($registros, fn($registro) => isset($registro['email']) || isset($registro['telefono']));
        $columnas = array_column((array) ($scouter->get('/api/superapi.php?ruta=columnas&tabla=usuarios')['json'] ?? []), 'name');
        $delAdmin = array_map('intval', array_column(
            (array) ($admin->get('/api/superapi.php?ruta=tabla&tabla=usuarios')['json']['registros'] ?? []), 'id'));
        return $registros && !in_array($tutorId, $ids, true) && !$conContacto
            && !array_intersect(['email', 'telefono'], $columnas) && in_array($tutorId, $delAdmin, true)
            ?: json_encode(['tutor en la lista' => in_array($tutorId, $ids, true), 'con contacto' => count($conContacto), 'columnas' => $columnas]);
    });
    prueba('PRM-06', 'En educandos, el monitor recibe el email y el teléfono de los relacionados', function () use ($scouter, $educandoId) {
        $educando = array_values(array_filter(
            (array) ($scouter->get('/api/superapi.php?ruta=tabla&tabla=educandos')['json']['registros'] ?? []),
            fn($registro) => (int) $registro['id'] === $educandoId))[0] ?? [];
        $tutor = array_values(array_filter((array) ($educando['relacionados'] ?? []),
            fn($relacionado) => $relacionado['email'] === 'tutor' . DOMINIO_PRUEBAS))[0] ?? null;
        return $tutor && $tutor['telefono'] === '699000003' ?: json_encode($educando['relacionados'] ?? null);
    });

    echo "\nMás libertad para los monitores (E-87)\n";
    prueba('MON-01', 'En «Usuarios» el monitor ve a tutores y comité, con contacto y sin DNI ni domicilio; el tutor, 403', function () use ($scouter, $tutor, $db, $tutorId) {
        $ruta = '/api/superapi.php?ruta=tabla&tabla=usuarios&familias=1';
        $registros = (array) ($scouter->get($ruta)['json']['registros'] ?? []);
        $basicos = array_unique(array_column($registros, 'rol_basico'));
        sort($basicos);
        $total = (int) $db->query("SELECT COUNT(*) FROM usuarios_roles WHERE codigo_rol IN ('tutor', 'comite')")->fetchColumn();
        $familia = array_values(array_filter($registros, fn($registro) => (int) $registro['id'] === $tutorId))[0] ?? [];
        $codigo = $tutor->get($ruta)['codigo'];
        return $basicos === ['comite', 'tutor'] && count($registros) === $total && isset($familia['email'], $familia['telefono'], $familia['educandos_vinculados'])
            && !array_intersect(['DNI', 'direccion', 'codigo_postal', 'contraseña'], array_keys($familia)) && $codigo === 403
            ?: json_encode([$basicos, count($registros), $total, array_keys($familia), $codigo]);
    });
    prueba('MON-02', 'El monitor solo los ve: no crea, edita ni borra usuarios (403)', function () use ($scouter, $tutorId) {
        $codigos = [$scouter->post('/api/superapi.php?ruta=crear', ['tabla' => 'usuarios', 'nombre' => 'X'])['codigo'],
            $scouter->post('/api/superapi.php?ruta=editar', ['tabla' => 'usuarios', 'id' => (string) $tutorId, 'nombre' => 'X'])['codigo'],
            $scouter->post('/api/superapi.php?ruta=borrar', ['tabla' => 'usuarios', 'id' => (string) $tutorId])['codigo']];
        return $codigos === [403, 403, 403] ?: json_encode($codigos);
    });
    prueba('MON-03', 'Menú: el monitor tiene «Usuarios» en el bloque Aplicación, sin el registro; el tutor no tiene bloque; sus entradas no admiten comisión (400)', function () use ($admin, $scouter, $tutor) {
        $grupos = fn(ClienteHttp $cliente) => array_column($cliente->get('/api/superapi.php?ruta=configuracion')['json']['grupos_menu'] ?? [], 'codigo');
        $entidades = (array) $scouter->get('/api/superapi.php?ruta=entidades')['json'];
        $codigo = $admin->json('/api/superapi.php?ruta=configuracion', ['comisiones_menu' => ['usuarios' => 'secretaria']])['codigo'];
        return in_array('usuarios', $entidades, true) && !in_array('registro_accesos', $entidades, true)
            && in_array('_aplicacion', $grupos($scouter), true) && !in_array('_aplicacion', $grupos($tutor), true) && $codigo === 400
            ?: json_encode([$entidades, $grupos($scouter), $grupos($tutor), $codigo]);
    });
    $eventoCorregir = crearEvento($db, 'Prueba automática corregir', 'tropa', '2026-10-10');
    $db->exec("UPDATE eventos SET circular = 1 WHERE id = {$eventoCorregir}");
    $eventoAjeno = crearEvento($db, 'Prueba automática corregir ajeno', 'colonia', '2026-10-10');
    $corregir = fn(ClienteHttp $cliente, int $evento, int $educando, string $estado) => $cliente->json(
        '/api/superapi.php?ruta=asistencia_corregir', ['evento' => $evento, 'educando' => $educando, 'estado' => $estado])['codigo'];
    $pdfCorregir = tempnam(sys_get_temp_dir(), 'ingeriar-prueba-');
    file_put_contents($pdfCorregir, "%PDF-1.4\n% circular\n");
    $adjuntar = fn(ClienteHttp $cliente) => $cliente->post("/api/archivo.php?tipo=entrega&evento={$eventoCorregir}&educando={$educandoId}", [
        'archivo' => new CURLFile($pdfCorregir, 'application/pdf', 'circular.pdf'),
    ])['codigo'];
    $filaCorregida = fn() => $db->query("SELECT estado, archivo_entrega, estado_circular FROM educandos_asistencias
        WHERE id_evento = {$eventoCorregir} AND id_educando = {$educandoId}")->fetch() ?: [];
    prueba('MON-04', 'Un monitor corrige una respuesta fuera de plazo y queda en el registro; tutor 403, sin sesión 401, y evento de otra sección, estado raro o educando inexistente 400', function () use (
        $corregir, $scouter, $tutor, $anonimo, $eventoCorregir, $eventoAjeno, $educandoId, $filaCorregida, $db
    ) {
        $codigos = [$corregir($tutor, $eventoCorregir, $educandoId, 'si'), $corregir($anonimo, $eventoCorregir, $educandoId, 'si'),
            $corregir($scouter, $eventoAjeno, $educandoId, 'si'), $corregir($scouter, $eventoCorregir, $educandoId, 'quizas'),
            $corregir($scouter, $eventoCorregir, 2000000000, 'si')];
        $antes = $filaCorregida();
        $codigos[] = $corregir($scouter, $eventoCorregir, $educandoId, 'si');
        $detalle = $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'asistencia' AND accion = 'corregir' ORDER BY id DESC LIMIT 1")->fetchColumn();
        return $codigos === [403, 401, 400, 400, 400, 200] && $antes === [] && $filaCorregida()['estado'] === 'si'
            && $detalle === "evento {$eventoCorregir}: pendiente → si" ?: json_encode([$codigos, $antes, $filaCorregida(), $detalle]);
    });
    prueba('MON-05', 'El monitor adjunta la circular fuera de plazo solo si asiste (409 si no); al pasar a «no» se conserva; el tutor sigue con plazo (409)', function () use (
        $corregir, $adjuntar, $scouter, $tutor, $eventoCorregir, $educandoId, $filaCorregida
    ) {
        $codigos = [$adjuntar($tutor), $adjuntar($scouter)];
        $archivo = $filaCorregida()['archivo_entrega'];
        $corregir($scouter, $eventoCorregir, $educandoId, 'no');
        $conNo = $filaCorregida();
        $codigos[] = $adjuntar($scouter);
        return $codigos === [409, 200, 409] && $archivo && $conNo['estado'] === 'no' && $conNo['archivo_entrega'] === $archivo
            && is_file(__DIR__ . '/../../storage/documentos/' . $archivo) && $conNo['estado_circular'] === 'pendiente'
            ?: json_encode([$codigos, $archivo, $conNo]);
    });
    // Se deja como estaba: el archivo adjuntado y los eventos.
    unlink($pdfCorregir);
    if ($restoCorregir = $filaCorregida()['archivo_entrega'] ?? null) {
        @unlink(__DIR__ . '/../../storage/documentos/' . $restoCorregir);
    }
    $db->exec("DELETE FROM eventos WHERE id IN ({$eventoCorregir}, {$eventoAjeno})");
    $facturaTesoreria = crearFactura($db, $monitor2Id, 'Prueba E-32 tesorería');
    prueba('PRM-07', 'Tesorería edita la factura de otro; un monitor no (403)', function () use ($apiFacturas, $comiteTesorero, $scouter, $facturaTesoreria, $camposFactura, $estadoFactura) {
        $monitor = $apiFacturas($scouter, 'editar', $camposFactura('Prueba E-32 por el monitor', ['id' => (string) $facturaTesoreria]))['codigo'];
        $tesoreria = $apiFacturas($comiteTesorero, 'editar', $camposFactura('Prueba E-32 por tesorería', ['id' => (string) $facturaTesoreria]));
        $factura = $estadoFactura($facturaTesoreria);
        return $monitor === 403 && esperar($tesoreria, 200) === true && $factura['concepto'] === 'Prueba E-32 por tesorería'
            ?: json_encode([$monitor, $tesoreria['texto'], $factura]);
    });
    prueba('PRM-08', 'Un comité con tesorería no crea facturas a su nombre (400), sí para un monitor', function () use ($apiFacturas, $comiteTesorero, $camposFactura, $conImagen, $monitor2Id, $db) {
        $propia = $apiFacturas($comiteTesorero, 'crear', $conImagen($camposFactura('Prueba E-32 a su nombre')))['codigo'];
        $ajena = $apiFacturas($comiteTesorero, 'crear', $conImagen($camposFactura('Prueba E-32 para un monitor', ['responsable_id' => (string) $monitor2Id])));
        $responsable = $db->query("SELECT responsable_id FROM facturas WHERE concepto = 'Prueba E-32 para un monitor'")->fetchColumn();
        return $propia === 400 && esperar($ajena, 200) === true && (int) $responsable === $monitor2Id
            ?: json_encode([$propia, $ajena['texto'], $responsable]);
    });
    $borradoId = crearUsuario($db, 'borrado', 'scouter', '699000098');
    $facturaBorrado = crearFactura($db, $borradoId, 'Prueba E-32 usuario borrado');
    prueba('PRM-09', 'Al borrar un usuario sus facturas se quedan, con su nombre, y las gestiona tesorería', function () use ($admin, $tesorero, $scouter, $apiFacturas, $camposFactura, $borradoId, $facturaBorrado, $db) {
        $borrar = $admin->post('/api/superapi.php?ruta=borrar', ['tabla' => 'usuarios', 'id' => (string) $borradoId]);
        $fila = $db->query('SELECT responsable_id, responsable_nombre, estado FROM facturas WHERE id = ' . $facturaBorrado)->fetch();
        $buscar = fn(ClienteHttp $cliente) => array_values(array_filter(
            (array) ($cliente->get('/api/facturas.php?accion=listar')['json']['facturas'] ?? []),
            fn($factura) => (int) $factura['id'] === $facturaBorrado))[0] ?? null;
        $enTesoreria = $buscar($tesorero);
        $editar = $apiFacturas($tesorero, 'editar', $camposFactura('Prueba E-32 usuario borrado', ['id' => (string) $facturaBorrado]))['codigo'];
        $responsableTrasEditar = $db->query('SELECT responsable_id FROM facturas WHERE id = ' . $facturaBorrado)->fetchColumn();
        return esperar($borrar, 200) === true && $fila && $fila['responsable_id'] === null
            && $fila['responsable_nombre'] === 'borrado Prueba' && $fila['estado'] === 'pendiente'
            && ($enTesoreria['responsable_borrado'] ?? false) === true
            && $enTesoreria['responsable_nombre'] === texto('facturas.usuario_borrado', ['nombre' => 'borrado Prueba'])
            && $editar === 200 && $responsableTrasEditar === null && $buscar($scouter) === null
            ?: json_encode([$borrar['texto'], $fila, $enTesoreria, $editar, $responsableTrasEditar]);
    });
    prueba('PRM-10', 'Nadie edita una factura revisada (403), ni tesorería; tesorería la devuelve a pendiente y entonces sí', function () use ($apiFacturas, $tesorero, $admin, $facturaTesoreria, $camposFactura, $estadoFactura) {
        $apiFacturas($tesorero, 'estado', ['id' => (string) $facturaTesoreria, 'estado' => 'revisada']);
        $tesoreria = $apiFacturas($tesorero, 'editar', $camposFactura('Prueba E-32 revisada', ['id' => (string) $facturaTesoreria]))['codigo'];
        $administrador = $apiFacturas($admin, 'borrar', ['id' => (string) $facturaTesoreria])['codigo'];
        $devolver = $apiFacturas($tesorero, 'estado', ['id' => (string) $facturaTesoreria, 'estado' => 'pendiente'])['codigo'];
        $editar = $apiFacturas($tesorero, 'editar', $camposFactura('Prueba E-32 corregida', ['id' => (string) $facturaTesoreria]))['codigo'];
        $factura = $estadoFactura($facturaTesoreria);
        return $tesoreria === 403 && $administrador === 403 && $devolver === 200 && $editar === 200
            && $factura['concepto'] === 'Prueba E-32 corregida' ?: json_encode([$tesoreria, $administrador, $devolver, $editar, $factura]);
    });
    prueba('PRM-11', 'A una factura de un usuario borrado no se le cambia el responsable (400)', function () use ($apiFacturas, $tesorero, $facturaBorrado, $camposFactura, $monitor2Id, $db) {
        $cambiar = $apiFacturas($tesorero, 'editar', $camposFactura('Prueba E-32 usuario borrado',
            ['id' => (string) $facturaBorrado, 'responsable_id' => (string) $monitor2Id]))['codigo'];
        $responsable = $db->query('SELECT responsable_id FROM facturas WHERE id = ' . $facturaBorrado)->fetchColumn();
        return $cambiar === 400 && $responsable === null ?: json_encode([$cambiar, $responsable]);
    });

    echo "\nCambio de contraseña (E-52)\n";
    $correoCambio = 'cambio' . DOMINIO_PRUEBAS;
    $datosCambio = fn(string $contrasena) => json_encode([
        'nombre' => 'Cambio', 'apellidos' => 'Prueba', 'email' => $correoCambio,
        'telefono' => '699000077', 'contraseña' => $contrasena, 'roles' => ['tutor'],
    ]);
    $entrarCon = function (string $contrasena) use ($base, $correoCambio): array {
        $cliente = new ClienteHttp($base);
        $login = $cliente->json('/api/login.php', ['email' => $correoCambio, 'contrasena' => $contrasena]);
        return [$cliente, $login];
    };
    $cambiar = fn(ClienteHttp $cliente, string $actual, string $nueva, ?string $repetida = null, array $extra = [])
        => $cliente->json('/api/cuenta.php?accion=cambiar_contrasena',
            ['actual' => $actual, 'nueva' => $nueva, 'repetida' => $repetida ?? $nueva] + $extra);
    $actualDe = fn(ClienteHttp $cliente) => $cliente->get('/api/superapi.php?ruta=usuario_actual');
    $nuevaCambio = 'elegida-2026';
    $esperaCambio = null;
    prueba('CTR-01', 'Una cuenta que crea el administrador entra con la contraseña provisional y no puede hacer nada más → 403',
        function () use ($admin, $datosCambio, $entrarCon, $actualDe, &$esperaCambio) {
            esperar($admin->post('/api/superapi.php?ruta=crear', ['tabla' => 'usuarios', 'datos' => $datosCambio(CONTRASENA_PRUEBAS)]), 200);
            [$cliente, $login] = $entrarCon(CONTRASENA_PRUEBAS);
            $esperaCambio = $cliente;
            $bloqueo = $actualDe($cliente);
            $facturas = $cliente->get('/api/facturas.php?accion=listar')['codigo'];
            return $login['codigo'] === 200 && ($login['json']['contrasena_provisional'] ?? false) === true
                && $bloqueo['codigo'] === 403 && ($bloqueo['json']['contrasena_pendiente'] ?? false) === true
                && $facturas === 403
                ?: json_encode([$login['codigo'], $login['json']['contrasena_provisional'] ?? null, $bloqueo['codigo'], $facturas]);
        });
    prueba('CTR-02', 'Con la contraseña provisional se puede consultar el estado de la cuenta', function () use (&$esperaCambio) {
        $estado = $esperaCambio->get('/api/cuenta.php?accion=estado');
        return $estado['codigo'] === 200 && ($estado['json']['provisional'] ?? false) === true
            && ($estado['json']['longitud_minima'] ?? 0) >= 6 ?: json_encode($estado['json']);
    });
    prueba('CTR-03', 'Con la contraseña actual mal no se cambia → 400', fn() =>
        esperar($cambiar($esperaCambio, 'no-es-esta-1', $nuevaCambio), 400));
    prueba('CTR-04', 'Si las dos nuevas no coinciden no se cambia → 400', fn() =>
        esperar($cambiar($esperaCambio, CONTRASENA_PRUEBAS, $nuevaCambio, 'otra-distinta-1'), 400));
    prueba('CTR-05', 'La nueva no puede ser igual que la actual → 400', fn() =>
        esperar($cambiar($esperaCambio, CONTRASENA_PRUEBAS, CONTRASENA_PRUEBAS), 400));
    prueba('CTR-06', 'La nueva tiene que cumplir la política de contraseñas → 400', fn() =>
        esperar($cambiar($esperaCambio, CONTRASENA_PRUEBAS, 'abcdefghij'), 400));
    prueba('CTR-07', 'Tras cambiarla se usa la aplicación, la otra sesión abierta se cierra (401) y queda en el registro',
        function () use ($cambiar, $entrarCon, $actualDe, $nuevaCambio, $correoCambio, $db, &$esperaCambio) {
            [$otra] = $entrarCon(CONTRASENA_PRUEBAS);
            sleep(1);
            $cambio = $cambiar($esperaCambio, CONTRASENA_PRUEBAS, $nuevaCambio)['codigo'];
            $despues = $actualDe($esperaCambio)['codigo'];
            $cerrada = $actualDe($otra);
            $registro = (int) $db->query("SELECT COUNT(*) FROM registro_accesos WHERE accion = 'cambiar_contrasena'
                AND detalle = 'propia' AND usuario_email = " . $db->quote($correoCambio))->fetchColumn();
            [, $conNueva] = $entrarCon($nuevaCambio);
            return $cambio === 200 && $despues === 200 && $cerrada['codigo'] === 401
                && ($cerrada['json']['contrasena_cambiada'] ?? false) === true && $registro === 1
                && $conNueva['codigo'] === 200 && ($conNueva['json']['contrasena_provisional'] ?? true) === false
                ?: json_encode([$cambio, $despues, $cerrada['codigo'], $registro, $conNueva['codigo']]);
        });
    prueba('CTR-08', 'Si el administrador le pone otra, se cierra su sesión y al entrar se le vuelve a pedir el cambio',
        function () use ($admin, $db, $datosCambio, $correoCambio, $entrarCon, $actualDe, &$esperaCambio) {
            sleep(1);
            $id = (int) $db->query('SELECT id FROM usuarios WHERE email = ' . $db->quote($correoCambio))->fetchColumn();
            $edicion = $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'usuarios', 'id' => $id,
                'datos' => $datosCambio('puesta-2026')])['codigo'];
            $cerrada = $actualDe($esperaCambio)['codigo'];
            [$cliente, $login] = $entrarCon('puesta-2026');
            $registro = (int) $db->query("SELECT COUNT(*) FROM registro_accesos WHERE accion = 'cambiar_contrasena'
                AND detalle = 'usuario {$id}'")->fetchColumn();
            return $edicion === 200 && $cerrada === 401 && ($login['json']['contrasena_provisional'] ?? false) === true
                && $actualDe($cliente)['codigo'] === 403 && $registro === 1
                ?: json_encode([$edicion, $cerrada, $login['json']['contrasena_provisional'] ?? null, $registro]);
        });
    prueba('CTR-09', 'Sin sesión no se puede cambiar ninguna contraseña → 401', fn() =>
        esperar($cambiar(new ClienteHttp($base), CONTRASENA_PRUEBAS, $nuevaCambio), 401));
    prueba('CTR-10', 'Un id en la petición no sirve para cambiar la contraseña de otro: solo cambia la propia',
        function () use ($cambiar, $entrarCon, $db) {
            [$cliente] = $entrarCon('puesta-2026');
            $otroId = (int) $db->query("SELECT id FROM usuarios WHERE email = 'tutor" . DOMINIO_PRUEBAS . "'")->fetchColumn();
            $antes = $db->query('SELECT `contraseña` FROM usuarios WHERE id = ' . $otroId)->fetchColumn();
            $codigo = $cambiar($cliente, 'puesta-2026', 'propia-2026', null, ['id' => $otroId, 'id_usuario' => $otroId])['codigo'];
            $despues = $db->query('SELECT `contraseña` FROM usuarios WHERE id = ' . $otroId)->fetchColumn();
            [, $login] = $entrarCon('propia-2026');
            return $codigo === 200 && $antes === $despues && $login['codigo'] === 200
                ?: json_encode([$codigo, $antes === $despues, $login['codigo']]);
        });
    prueba('CTR-11', 'Un tutor abre «Mis preferencias» (lee la configuración) pero no puede guardar la del grupo → 403',
        function () use ($tutor) {
            $leer = $tutor->get('/api/superapi.php?ruta=configuracion')['codigo'];
            $guardar = $tutor->post('/api/superapi.php?ruta=configuracion',
                ['configuracion' => json_encode(['nombre_grupo' => 'No debe guardarse'])])['codigo'];
            return $leer === 200 && $guardar === 403 ?: "leer {$leer}, guardar {$guardar}";
        });
    prueba('CTR-12', 'El administrador que cambia la suya desde la tabla de usuarios sigue con su sesión y no queda provisional',
        function () use ($admin, $db, $actualDe) {
            sleep(1);
            $fila = $db->query("SELECT id, nombre, apellidos, email, telefono FROM usuarios WHERE email = 'admin"
                . DOMINIO_PRUEBAS . "'")->fetch();
            $edicion = $admin->post('/api/superapi.php?ruta=editar', ['tabla' => 'usuarios', 'id' => $fila['id'],
                'datos' => json_encode(['nombre' => $fila['nombre'], 'apellidos' => $fila['apellidos'],
                    'email' => $fila['email'], 'telefono' => $fila['telefono'],
                    'contraseña' => CONTRASENA_PRUEBAS, 'roles' => ['administrador']])])['codigo'];
            $provisional = (int) $db->query('SELECT provisional FROM usuarios_contrasena WHERE id_usuario = '
                . (int) $fila['id'])->fetchColumn();
            return $edicion === 200 && $provisional === 0 && $actualDe($admin)['codigo'] === 200
                ?: json_encode([$edicion, $provisional]);
        });

    // Van al final: publicar una política corta el paso a todas las sesiones.
    echo "\nPolítica de privacidad (E-37)\n";
    $privacidad = fn(ClienteHttp $cliente, string $accion) => $cliente->get('/api/privacidad.php?accion=' . $accion);
    $publicar = fn(ClienteHttp $cliente, array $datos) => $cliente->json('/api/privacidad.php?accion=publicar', $datos);
    $actual = fn(ClienteHttp $cliente) => $cliente->get('/api/superapi.php?ruta=usuario_actual');
    $guardarDatos = fn(array $datos) => $admin->post('/api/superapi.php?ruta=configuracion', ['configuracion' => json_encode($datos)]);
    $datosGrupo = ['nombre_grupo' => 'Grupo de pruebas', 'privacidad_responsable' => 'Federación de pruebas',
        'privacidad_contacto_responsable' => 'federacion@pruebas.ingeriar.test',
        'privacidad_contacto_grupo' => 'Jefatura, grupo@pruebas.ingeriar.test', 'privacidad_alojamiento' => 'un equipo de pruebas'];

    prueba('PRV-01', 'Se puede leer sin iniciar sesión; aceptar sin sesión → 401', function () use ($privacidad, $anonimo) {
        $ver = $privacidad($anonimo, 'ver');
        $aceptar = $anonimo->json('/api/privacidad.php?accion=aceptar', ['version' => 1])['codigo'];
        return $ver['codigo'] === 200 && $ver['json']['sesion'] === false && $ver['json']['pendiente'] === false
            && $aceptar === 401 ?: $ver['texto'] . $aceptar;
    });
    prueba('PRV-02', 'Monitor y tutor no ven el estado ni el borrador, ni publican → 403', function () use ($privacidad, $publicar, $scouter, $tutor) {
        $codigos = [];
        foreach ([$scouter, $tutor] as $cliente) {
            array_push($codigos, $privacidad($cliente, 'estado')['codigo'], $privacidad($cliente, 'vista_previa')['codigo'],
                $privacidad($cliente, 'ver&version=1')['codigo'], $publicar($cliente, ['huella' => ''])['codigo']);
        }
        return array_unique($codigos) === [403] ?: json_encode($codigos);
    });
    prueba('PRV-03', 'No se publica si falta un dato del grupo (400)', function () use ($guardarDatos, $datosGrupo, $privacidad, $publicar, $admin) {
        $guardarDatos(['privacidad_contacto_grupo' => ''] + $datosGrupo);
        $huella = $privacidad($admin, 'vista_previa')['json']['huella'];
        $faltan = $privacidad($admin, 'estado')['json']['faltan'];
        return $faltan === ['privacidad_contacto_grupo'] && $publicar($admin, ['huella' => $huella])['codigo'] === 400
            ?: json_encode($faltan);
    });
    prueba('PRV-04', 'El borrador lleva los datos del grupo y el plazo configurado, sin claves ni variables sin sustituir', function () use ($guardarDatos, $datosGrupo, $privacidad, $admin) {
        $guardarDatos($datosGrupo + ['plazo_conservacion_anos' => 7]);
        $contenido = $privacidad($admin, 'vista_previa')['json']['contenido'];
        $texto = implode("\n", array_map(fn($apartado) => $apartado['titulo'] . "\n" . $apartado['texto'], $contenido));
        foreach ([...array_values($datosGrupo), texto('privacidad.anos', ['n' => 7]), texto('privacidad.anos', ['n' => 1])] as $dato) {
            if (!str_contains($texto, $dato)) {
                return 'falta ' . $dato;
            }
        }
        return !preg_match('/\{\w+\}|privacidad\.\w+/', $texto) ?: 'claves o variables sin sustituir';
    });
    prueba('PRV-13', 'El apartado de las reuniones sale solo si el grupo las usa, y dice qué pasa con las actas', function () {
        $titulos = fn(bool $activas) => array_column(PoliticaPrivacidad::borrador(['reuniones_activas' => $activas]), 'titulo');
        $nuevos = array_values(array_diff($titulos(true), $titulos(false)));
        $texto = implode("\n", array_column(PoliticaPrivacidad::borrador(['reuniones_activas' => true]), 'texto'));
        return $nuevos === [texto('privacidad.politica.reuniones.titulo')] && count($titulos(true)) === count($titulos(false)) + 1
            && str_contains($texto, 'Las actas archivadas no tienen por ahora un plazo') ?: json_encode($nuevos);
    });
    $huellaVieja = $privacidad($admin, 'vista_previa')['json']['huella'] ?? '';
    prueba('PRV-05', 'No se publica un borrador distinto del que se ha revisado (409)', function () use ($guardarDatos, $datosGrupo, $publicar, $admin, $huellaVieja) {
        $guardarDatos(['plazo_conservacion_anos' => 5]);
        return esperar($publicar($admin, ['huella' => $huellaVieja]), 409);
    });
    $version = 0;
    prueba('PRV-06', 'Al publicar, nadie usa la API hasta aceptar (403), tampoco el administrador ni el instalador', function () use ($privacidad, $publicar, $admin, $scouter, $tutor, $actual, &$version) {
        $publicada = $publicar($admin, ['huella' => $privacidad($admin, 'vista_previa')['json']['huella']]);
        $version = (int) ($publicada['json']['version'] ?? 0);
        $fallos = [];
        foreach (['admin' => $admin, 'scouter' => $scouter, 'tutor' => $tutor] as $nombre => $cliente) {
            foreach (['/api/superapi.php?ruta=usuario_actual', '/api/superapi.php?ruta=tabla&tabla=educandos',
                '/api/documentos.php?accion=plantillas', '/api/archivo.php?tipo=entrega', '/api/facturas.php?accion=listar',
                '/api/galeria.php?accion=listar', '/api/inventario.php?accion=inventario', '/api/copias.php?accion=listar',
                '/servicios/salida.php', '/api/instalar.php?accion=modelo'] as $ruta) {
                $respuesta = $cliente->get($ruta);
                if ($respuesta['codigo'] !== 403 || (!str_contains($ruta, 'instalar')
                    && ($respuesta['json']['politica_pendiente'] ?? false) !== true)) {
                    $fallos[] = "{$nombre} {$ruta} {$respuesta['codigo']}";
                }
            }
        }
        return $publicada['codigo'] === 200 && !$fallos ?: $publicada['texto'] . implode(', ', $fallos);
    });
    prueba('PRV-07', 'Una sesión nueva también queda bloqueada, y puede leerla y salir', function () use ($base, $privacidad, $actual) {
        $cliente = new ClienteHttp($base);
        $entrar = $cliente->json('/api/login.php', ['email' => 'monitor2' . DOMINIO_PRUEBAS, 'contrasena' => CONTRASENA_PRUEBAS])['codigo'];
        $bloqueada = $actual($cliente)['codigo'];
        $ver = $privacidad($cliente, 'ver')['json'];
        $cliente->get('/api/logout.php');
        return $entrar === 200 && $bloqueada === 403 && $ver['pendiente'] === true && $actual($cliente)['codigo'] === 401
            ?: json_encode([$entrar, $bloqueada, $ver['pendiente']]);
    });
    prueba('PRV-08', 'Aceptar otra versión → 409; aceptar la actual guarda usuario, versión y fecha, y da acceso', function () use ($tutor, $scouter, $actual, $db, $tutorId, $scouterId, &$version) {
        $otra = $tutor->json('/api/privacidad.php?accion=aceptar', ['version' => $version + 1])['codigo'];
        // Se intenta aceptar en nombre del monitor: el servidor usa siempre la sesión.
        $bien = $tutor->json('/api/privacidad.php?accion=aceptar', ['version' => $version, 'id_usuario' => $scouterId])['codigo'];
        $filas = $db->query("SELECT id_usuario, fecha FROM politicas_aceptaciones WHERE id_politica = {$version}")->fetchAll();
        return $otra === 409 && $bien === 200 && count($filas) === 1 && (int) $filas[0]['id_usuario'] === $tutorId
            && $filas[0]['fecha'] !== null && $actual($tutor)['codigo'] === 200 && $actual($scouter)['codigo'] === 403
            ?: json_encode([$otra, $bien, $filas]);
    });
    prueba('PRV-09', 'El administrador ve quién falta por aceptarla', function () use ($admin, $scouter, $privacidad) {
        $admin->aceptarPolitica();
        $emails = array_column($privacidad($admin, 'estado')['json']['pendientes'], 'email');
        return in_array('scouter' . DOMINIO_PRUEBAS, $emails, true) && !in_array('tutor' . DOMINIO_PRUEBAS, $emails, true)
            && !in_array('admin' . DOMINIO_PRUEBAS, $emails, true) ?: json_encode($emails);
    });
    prueba('PRV-10', 'Nadie modifica ni borra versiones o aceptaciones por la API genérica (403), ni salen en el menú', function () use ($admin, $db, &$version) {
        $codigos = [];
        foreach (['politicas_privacidad', 'politicas_aceptaciones'] as $tabla) {
            foreach (['crear', 'editar', 'borrar'] as $ruta) {
                $codigos[] = $admin->post('/api/superapi.php?ruta=' . $ruta, ['tabla' => $tabla, 'id' => (string) $version,
                    'datos' => json_encode(['contenido' => '[]'])])['codigo'];
            }
        }
        $menu = $admin->get('/api/superapi.php?ruta=entidades')['json'];
        return array_unique($codigos) === [403] && !preg_grep('/^politicas_/', $menu) ?: json_encode([$codigos, $menu]);
    });
    prueba('PRV-11', 'Una versión nueva sin aceptación no bloquea; con aceptación la vuelve a pedir, y la anterior se conserva', function () use ($admin, $tutor, $privacidad, $publicar, $actual, $guardarDatos, &$version) {
        $anterior = $privacidad($admin, 'ver&version=' . $version)['json']['politica']['contenido'];
        $guardarDatos(['privacidad_alojamiento' => 'otro equipo de pruebas']);
        $distinto = $privacidad($admin, 'estado')['json']['borrador_distinto'];
        $huella = $privacidad($admin, 'vista_previa')['json']['huella'];
        $menor = $publicar($admin, ['huella' => $huella, 'requiere_aceptacion' => false])['codigo'];
        $sinBloqueo = $actual($tutor)['codigo'];
        $mayor = $publicar($admin, ['huella' => $huella, 'requiere_aceptacion' => true])['codigo'];
        $bloqueo = $actual($tutor)['codigo'];
        $admin->aceptarPolitica();
        $tutor->aceptarPolitica();
        $conservada = $privacidad($admin, 'ver&version=' . $version)['json']['politica']['contenido'] === $anterior;
        return $distinto && $menor === 200 && $sinBloqueo === 200 && $mayor === 200 && $bloqueo === 403
            && $actual($tutor)['codigo'] === 200 && $conservada
            ?: json_encode([$distinto, $menor, $sinBloqueo, $mayor, $bloqueo, $conservada]);
    });
    prueba('PRV-12', 'El registro de accesos borra lo que tiene más de un año y conserva lo demás', function () use ($db, $base) {
        $insertar = $db->prepare("INSERT INTO registro_accesos (fecha, usuario_email, accion, recurso, ip)
            VALUES (DATE_SUB(NOW(), INTERVAL ? DAY), ?, 'prueba', 'prueba', '192.0.2.1')");
        $insertar->execute([400, 'viejo' . DOMINIO_PRUEBAS]);
        $insertar->execute([300, 'reciente' . DOMINIO_PRUEBAS]);
        (new ClienteHttp($base))->iniciarSesion('tutor' . DOMINIO_PRUEBAS);
        $quedan = $db->query("SELECT usuario_email FROM registro_accesos WHERE accion = 'prueba'")->fetchAll(PDO::FETCH_COLUMN);
        return $quedan === ['reciente' . DOMINIO_PRUEBAS] ?: json_encode($quedan);
    });

    echo "\nAvisos (E-19)\n";
    // Eventos con fechas relativas a ahora (los avisos dependen de la hora). Sin secciones:
    // convocan a todos, también al educando del tutor de prueba.
    $eventoAvisos = function (string $nombre, string $inicio, ?int $apertura, ?int $cierre, bool $circular = false, ?int $responsable = null) use ($db): int {
        $empieza = new DateTimeImmutable($inicio);
        $db->prepare("INSERT INTO eventos (nombre, fecha_inicio, fecha_fin, tipo, circular, apertura_dias, cierre_horas, id_responsable)
                      VALUES (?, ?, ?, 'sabado', ?, ?, ?, ?)")
            ->execute([$nombre, $empieza->format('Y-m-d H:i:s'), $empieza->modify('+3 hours')->format('Y-m-d H:i:s'),
                (int) $circular, $apertura, $cierre, $responsable]);
        return (int) $db->lastInsertId();
    };
    $avisosDe = fn(ClienteHttp $cliente) => $cliente->get('/api/superapi.php?ruta=avisos');
    $idsAvisos = fn(ClienteHttp $cliente) => array_column($avisosDe($cliente)['json']['avisos'] ?? [], 'id');
    $tutor->aceptarPolitica();
    $tesorero->aceptarPolitica();
    $monitorAvisosId = crearUsuario($db, 'monitoravisos', 'scouter', '699000017');
    $monitorAvisos = new ClienteHttp($base);
    $monitorAvisos->iniciarSesion('monitoravisos' . DOMINIO_PRUEBAS);
    $avAbierto = $eventoAvisos('Prueba automática avisos abierto', '+10 days', 36500, 0);
    $avCierra = $eventoAvisos('Prueba automática avisos cierra', '+30 hours', 36500, 12, false, $monitorAvisosId);
    $avCircular = $eventoAvisos('Prueba automática avisos circular', '+3 days', 36500, 0, true);
    $avCorregir = $eventoAvisos('Prueba automática avisos corregir', '+5 days', 36500, 0, true);
    $avLejano = $eventoAvisos('Prueba automática avisos lejano', '+60 days', 36500, 0);
    $avPasado = $eventoAvisos('Prueba automática avisos pasado', '-2 days', 36500, 0);
    $avSinAbrir = $eventoAvisos('Prueba automática avisos sin abrir', '+20 days', 5, 0);
    $responderAviso = $db->prepare("INSERT INTO educandos_asistencias (id_educando, id_evento, estado, archivo_entrega, estado_circular)
                                    VALUES (?, ?, 'si', ?, ?)");
    $responderAviso->execute([$educandoId, $avCircular, null, 'pendiente']);
    $responderAviso->execute([$educandoId, $avCorregir, 'prueba/circular-avisos.pdf', 'corregir']);
    $db->prepare("INSERT INTO documentos_educando (id_educando, codigo_documento, archivo, estado)
                  VALUES (?, 'ficha_inscripcion', 'prueba/ficha-avisos.pdf', 'corregir')
                  ON DUPLICATE KEY UPDATE estado = 'corregir'")->execute([$educandoId]);
    prueba('AVI-01', 'Familia: plazo abierto, plazo que cierra, circular que falta y documentos por corregir; nada de eventos lejanos, pasados o sin abrir',
        function () use ($tutor, $idsAvisos, $avAbierto, $avCierra, $avCircular, $avCorregir, $avLejano, $avPasado, $avSinAbrir, $educandoId) {
            $ids = $idsAvisos($tutor);
            $esperados = ["plazo_abierto:{$avAbierto}", "plazo_cierra:{$avCierra}", "falta_circular:{$avCircular}",
                "documento_corregir:circular:{$avCorregir}:{$educandoId}", "documento_corregir:inscripcion:{$educandoId}:ficha_inscripcion"];
            $prohibidos = ["plazo_abierto:{$avCierra}", "plazo_abierto:{$avCircular}", "plazo_abierto:{$avLejano}",
                "plazo_abierto:{$avPasado}", "plazo_abierto:{$avSinAbrir}", "falta_circular:{$avCorregir}"];
            return !array_diff($esperados, $ids) && !array_intersect($prohibidos, $ids) ?: json_encode($ids);
        });
    prueba('INI-01', 'Inicio de la familia: todo lo que tiene el plazo abierto, sin límite de mes, y las fichas por corregir (E-93)',
        function () use ($tutor, $avAbierto, $avCircular, $avCorregir, $avLejano, $avPasado, $avSinAbrir, $educandoId) {
            $datos = $tutor->get('/api/superapi.php?ruta=dashboard')['json'] ?? [];
            $pendientes = $datos['tutor']['pendientes'] ?? [];
            $motivos = array_column(array_filter($pendientes, fn($fila) => isset($fila['evento_id'])), 'motivo', 'evento_id');
            $fichas = array_values(array_filter($pendientes, fn($fila) => $fila['motivo'] === 'corregir_ficha'));
            $calendario = array_column($datos['mini_calendario'] ?? [], 'nombre');
            return ($motivos[$avAbierto] ?? '') === 'confirmar' && ($motivos[$avLejano] ?? '') === 'confirmar'
                && ($motivos[$avCircular] ?? '') === 'documentacion' && ($motivos[$avCorregir] ?? '') === 'corregir'
                && !isset($motivos[$avPasado]) && !isset($motivos[$avSinAbrir])
                && count($fichas) === 1 && $fichas[0]['educando_id'] === $educandoId && $fichas[0]['documento'] !== ''
                && in_array('Prueba automática avisos lejano', $calendario, true) ?: json_encode([$motivos, $fichas, $calendario]);
        });
    prueba('INI-02', 'El calendario dice a la familia si aún puede responder; a los monitores no les llega (E-93)',
        function () use ($tutor, $monitorAvisos, $avAbierto, $avPasado, $avSinAbrir) {
            $lista = fn(ClienteHttp $cliente) => array_column($cliente->get('/api/superapi.php?ruta=tabla&tabla=eventos')['json']['registros'] ?? [], null, 'id');
            $eventos = $lista($tutor);
            return $eventos[$avAbierto]['respuestas_abiertas'] === true && $eventos[$avPasado]['respuestas_abiertas'] === false
                && $eventos[$avSinAbrir]['respuestas_abiertas'] === false
                && !array_key_exists('respuestas_abiertas', $lista($monitorAvisos)[$avAbierto]) ?: json_encode($eventos[$avAbierto] ?? null);
        });
    prueba('EVB-01', 'Borrar un evento avisa antes de lo que se pierde y borra también los archivos de sus circulares y ausencias (E-93)',
        function () use ($monitorAvisos, $tutor, $db, $eventoAvisos, $educandoId) {
            $evento = $eventoAvisos('Prueba automática evento con documentos', '+8 days', 36500, 0, true);
            $carpeta = __DIR__ . '/../../storage/documentos/prueba-evento-' . $evento;
            mkdir($carpeta, 0770, true);
            foreach (['circular', 'ausencia'] as $nombre) {
                file_put_contents("{$carpeta}/{$nombre}.pdf", '%PDF-1.4');
            }
            $db->prepare("INSERT INTO educandos_asistencias (id_educando, id_evento, estado, archivo_entrega) VALUES (?, ?, 'si', ?)")
                ->execute([$educandoId, $evento, "prueba-evento-{$evento}/circular.pdf"]);
            $db->prepare('INSERT INTO ausencias_evento (id_educando, id_evento, archivo) VALUES (?, ?, ?)')
                ->execute([$educandoId, $evento, "prueba-evento-{$evento}/ausencia.pdf"]);
            $ruta = '/api/superapi.php?ruta=contenido_evento&id=' . $evento;
            $borrar = fn(ClienteHttp $cliente) => $cliente->post('/api/superapi.php?ruta=borrar', ['tabla' => 'eventos', 'id' => (string) $evento]);
            $prohibido = [$tutor->get($ruta)['codigo'], $borrar($tutor)['codigo'], is_file("{$carpeta}/circular.pdf")];
            $contenido = $monitorAvisos->get($ruta)['json'] ?? null;
            $respuesta = $borrar($monitorAvisos);
            $quedan = (int) $db->query("SELECT (SELECT COUNT(*) FROM eventos WHERE id = {$evento})
                + (SELECT COUNT(*) FROM educandos_asistencias WHERE id_evento = {$evento})
                + (SELECT COUNT(*) FROM ausencias_evento WHERE id_evento = {$evento})")->fetchColumn();
            $detalle = $db->query("SELECT detalle FROM registro_accesos WHERE recurso = 'evento' ORDER BY id DESC LIMIT 1")->fetchColumn();
            return $prohibido === [403, 403, true] && $contenido === ['respuestas' => 1, 'circulares' => 1, 'ausencias' => 1]
                && $respuesta['codigo'] === 200 && $quedan === 0 && !is_dir($carpeta)
                && $detalle === "evento {$evento}, 1 respuestas, 1 circulares, 1 ausencias, 2 archivos"
                ?: json_encode([$prohibido, $contenido, $respuesta['texto'], $quedan, is_dir($carpeta), $detalle]);
        });
    prueba('REG-01', 'El registro de accesos se enseña con nombres; de una cuenta borrada queda su correo (E-93)',
        function () use ($admin, $db, $avAbierto, $educandoId, $tutorId) {
            $insertar = $db->prepare("INSERT INTO registro_accesos (id_usuario, usuario_email, accion, recurso, id_educando, detalle)
                                      VALUES (?, ?, 'subir', ?, ?, ?)");
            $correo = 'registro' . DOMINIO_PRUEBAS;
            $insertar->execute([$tutorId, $correo, 'entrega', $educandoId, "evento {$avAbierto}"]);
            $insertar->execute([null, $correo, 'documento_inscripcion', null, 'ficha_inscripcion']);
            $filas = array_values(array_filter($admin->get('/api/superapi.php?ruta=tabla&tabla=registro_accesos')['json']['registros'] ?? [],
                fn($fila) => $fila['usuario_email'] === $correo));
            [$borrado, $normal] = $filas;
            $ficha = $db->query("SELECT nombre FROM documentos_base WHERE codigo = 'ficha_inscripcion'")->fetchColumn();
            return $normal['usuario_nombre'] === 'tutor Prueba' && $normal['educando_nombre'] === 'Educando Prueba'
                && $normal['detalle_legible'] === '«Prueba automática avisos abierto»' && $borrado['usuario_nombre'] === null
                && $borrado['educando_nombre'] === null && $borrado['detalle_legible'] === $ficha ?: json_encode($filas, JSON_UNESCAPED_UNICODE);
        });
    prueba('AVI-02', 'Los textos nombran el evento o el documento, nunca al educando', function () use ($tutor, $avisosDe) {
        $avisos = $avisosDe($tutor)['json']['avisos'] ?? [];
        $textos = implode(' ', array_map(fn($aviso) => $aviso['titulo'] . ' ' . $aviso['texto'], $avisos));
        return $avisos && str_contains($textos, 'Prueba automática avisos') && !str_contains($textos, 'Educando')
            && !str_contains($textos, 'avisos.') ?: $textos;
    });
    prueba('AVI-03', 'Responsable del evento: el plazo cierra pronto y faltan respuestas; el tutor no recibe avisos de monitor ni de facturas',
        function () use ($monitorAvisos, $tutor, $idsAvisos, $avCierra, $avAbierto) {
            $monitor = $idsAvisos($monitorAvisos);
            $deTutor = $idsAvisos($tutor);
            return in_array("evento_sin_respuestas:{$avCierra}", $monitor, true)
                && !in_array("evento_sin_respuestas:{$avAbierto}", $monitor, true)
                && !preg_grep('/^(evento_sin_respuestas|facturas_|factura_)/', $deTutor)
                && !preg_grep('/^(plazo_|falta_circular|documento_)/', $monitor) ?: json_encode([$monitor, $deTutor]);
        });
    prueba('AVI-04', 'Tesorería: facturas por revisar; el id cambia al llegar una factura nueva', function () use ($tesorero, $idsAvisos, $db, $monitorAvisosId) {
        $antes = preg_grep('/^facturas_revisar:/', $idsAvisos($tesorero));
        $nueva = crearFactura($db, $monitorAvisosId, 'Factura de prueba de avisos');
        $despues = preg_grep('/^facturas_revisar:/', $idsAvisos($tesorero));
        return count($despues) === 1 && reset($despues) === "facturas_revisar:{$nueva}" && $antes !== $despues
            ?: json_encode([$antes, $despues]);
    });
    prueba('AVI-05', 'Quien sube facturas: avisa de las pagadas hace poco, no de las antiguas ni de las de otros', function () use ($monitorAvisos, $idsAvisos, $db, $monitorAvisosId, $facturaScouter) {
        $reciente = crearFactura($db, $monitorAvisosId, 'Factura pagada reciente');
        $antigua = crearFactura($db, $monitorAvisosId, 'Factura pagada antigua');
        $pagar = $db->prepare("UPDATE facturas SET estado = 'pagada', estado_cambiado_en = DATE_SUB(NOW(), INTERVAL ? DAY) WHERE id = ?");
        $pagar->execute([1, $reciente]);
        $pagar->execute([30, $antigua]);
        $pagar->execute([1, $facturaScouter]);
        $ids = $idsAvisos($monitorAvisos);
        return in_array("factura_pagada:{$reciente}", $ids, true) && !in_array("factura_pagada:{$antigua}", $ids, true)
            && !in_array("factura_pagada:{$facturaScouter}", $ids, true) ?: json_encode($ids);
    });
    prueba('AVI-06', 'Preferencias: solo los tipos de sus permisos; desactivar uno lo quita y no se guardan tipos ajenos', function () use ($tutor, $idsAvisos, $db, $tutorId, $avAbierto) {
        $tipos = array_keys($tutor->get('/api/cuenta.php?accion=avisos')['json']['preferencias'] ?? []);
        $guardar = $tutor->json('/api/cuenta.php?accion=guardar_avisos',
            ['preferencias' => ['plazo_abierto' => false, 'facturas_revisar' => false, 'inventado' => false]]);
        $ids = $idsAvisos($tutor);
        $filas = $db->query("SELECT tipo, activo FROM usuarios_avisos WHERE id_usuario = {$tutorId} ORDER BY tipo")->fetchAll(PDO::FETCH_KEY_PAIR);
        $volver = $tutor->json('/api/cuenta.php?accion=guardar_avisos', ['preferencias' => ['plazo_abierto' => true]])['codigo'];
        return $tipos === ['plazo_abierto', 'plazo_cierra', 'falta_circular', 'documento_corregir'] && $guardar['codigo'] === 200
            && ($guardar['json']['preferencias']['plazo_abierto'] ?? null) === false
            && !in_array("plazo_abierto:{$avAbierto}", $ids, true) && !isset($filas['facturas_revisar']) && !isset($filas['inventado'])
            && (int) $filas['plazo_abierto'] === 0 && $volver === 200 && in_array("plazo_abierto:{$avAbierto}", $idsAvisos($tutor), true)
            ?: json_encode([$tipos, $guardar['json'], $ids, $filas]);
    });
    prueba('AVI-07', 'Sin sesión → 401; guardar por GET → 405', function () use ($anonimo, $tutor) {
        return esperar($anonimo->get('/api/superapi.php?ruta=avisos'), 401) === true
            && esperar($anonimo->get('/api/cuenta.php?accion=avisos'), 401) === true
            && esperar($tutor->get('/api/cuenta.php?accion=guardar_avisos'), 405) === true ?: 'códigos distintos';
    });
    prueba('AVI-08', 'Manifiesto e iconos de la aplicación instalable (sin sesión)', function () use ($anonimo) {
        $manifiesto = $anonimo->get('/api/pwa.php?accion=manifiesto');
        $icono = $anonimo->get('/api/pwa.php?accion=icono&tam=192');
        $malo = $anonimo->get('/api/pwa.php?accion=icono&tam=100')['codigo'];
        $datos = $manifiesto['json'] ?? [];
        return $manifiesto['codigo'] === 200 && ($datos['display'] ?? '') === 'standalone'
            && count($datos['icons'] ?? []) === 2 && $icono['codigo'] === 200
            && str_starts_with($icono['texto'], "\x89PNG") && getimagesizefromstring($icono['texto'])[0] === 192 && $malo === 404
            ?: json_encode([$manifiesto['codigo'], $datos, $icono['codigo'], $malo]);
    });

    echo "\nAvisos push (E-53)\n";
    // Sin enviar nada de verdad: el envío es una función que apunta lo que recibe.
    $suscripcionPush = fn(string $nombre, string $servidor = 'fcm.googleapis.com') => [
        'endpoint' => "https://{$servidor}/fcm/send/prueba-{$nombre}",
        'keys' => ['p256dh' => 'BPruebaClavePublica_' . $nombre, 'auth' => 'pruebaAuth-' . $nombre],
    ];
    $usuarioPush = fn(int $id) => cargarPermisosUsuario($db, $id);
    prueba('PSH-01', 'Solo se aceptan suscripciones https de servicios de push conocidos, con claves en base64url', function () use ($suscripcionPush, $usuarioPush, $db, $tutorId) {
        $usuario = $usuarioPush($tutorId);
        $malas = [
            $suscripcionPush('a', 'localhost'), $suscripcionPush('b', '127.0.0.1'), $suscripcionPush('c', 'fcm.googleapis.com.ejemplo.org'),
            ['endpoint' => 'http://fcm.googleapis.com/fcm/send/x', 'keys' => ['p256dh' => 'abc', 'auth' => 'def']],
            ['endpoint' => 'https://fcm.googleapis.com:8443/x', 'keys' => ['p256dh' => 'abc', 'auth' => 'def']],
            ['endpoint' => 'https://fcm.googleapis.com/x', 'keys' => ['p256dh' => 'a b', 'auth' => 'def']],
            ['endpoint' => 'https://fcm.googleapis.com/x'],
        ];
        $errores = array_map(fn($datos) => AvisosPush::suscribir($db, $usuario, $datos), $malas);
        $buenas = [AvisosPush::suscribir($db, $usuario, $suscripcionPush('tutor')),
            AvisosPush::suscribir($db, $usuario, $suscripcionPush('apple', 'web.push.apple.com'))];
        $filas = (int) $db->query("SELECT COUNT(*) FROM suscripciones_push WHERE id_usuario = {$tutorId}")->fetchColumn();
        return count(array_filter($errores)) === count($malas) && $buenas === [null, null] && $filas === 2
            ?: json_encode([$errores, $buenas, $filas]);
    });
    prueba('PSH-02', 'Al suscribirse, los avisos que ya tiene se dan por enviados; el envío solo manda los nuevos', function () use ($db, $tutorId, $eventoAvisos) {
        $antes = (int) $db->query("SELECT COUNT(*) FROM avisos_enviados WHERE id_usuario = {$tutorId}")->fetchColumn();
        $enviados = [];
        $enviar = function (array $dispositivo, string $carga) use (&$enviados): string {
            $enviados[] = [$dispositivo['endpoint'], json_decode($carga, true)];
            return 'ok';
        };
        $vacio = AvisosPush::enviarPendientes($db, $enviar);
        $nuevo = $eventoAvisos('Prueba automática push nuevo', '+12 days', 36500, 0);
        $resumen = AvisosPush::enviarPendientes($db, $enviar);
        $otraVez = AvisosPush::enviarPendientes($db, $enviar);
        $cargas = array_column($enviados, 1);
        return $antes > 0 && $vacio['envios'] === 0 && $resumen['envios'] === 2 && $otraVez['envios'] === 0
            && array_unique(array_column($cargas, 'id')) === ["plazo_abierto:{$nuevo}"]
            && str_contains($cargas[0]['titulo'], 'Prueba automática push nuevo') && $cargas[0]['url'] === 'index.html'
            ?: json_encode([$antes, $vacio, $resumen, $otraVez, $enviados]);
    });
    prueba('PSH-03', 'Una suscripción caducada se borra; con un error del servicio el aviso se reintenta', function () use ($db, $tutorId, $eventoAvisos) {
        $evento = $eventoAvisos('Prueba automática push error', '+13 days', 36500, 0);
        $fallar = fn(array $dispositivo, string $carga) => 'error';
        $conError = AvisosPush::enviarPendientes($db, $fallar);
        $marcado = (int) $db->query("SELECT COUNT(*) FROM avisos_enviados WHERE id_usuario = {$tutorId}
                                    AND id_aviso = 'plazo_abierto:{$evento}'")->fetchColumn();
        $caducar = fn(array $dispositivo, string $carga) => str_contains($dispositivo['endpoint'], 'apple') ? 'caducada' : 'ok';
        $reintento = AvisosPush::enviarPendientes($db, $caducar);
        $quedan = $db->query("SELECT endpoint FROM suscripciones_push WHERE id_usuario = {$tutorId}")->fetchAll(PDO::FETCH_COLUMN);
        return $conError['errores'] === 2 && $marcado === 0 && $reintento['envios'] === 1 && $reintento['caducadas'] === 1
            && count($quedan) === 1 && !str_contains($quedan[0], 'apple') ?: json_encode([$conError, $marcado, $reintento, $quedan]);
    });
    prueba('PSH-04', 'Un dispositivo suscrito con otra cuenta pasa a la nueva; anular solo quita la del propio usuario', function () use ($db, $suscripcionPush, $usuarioPush, $tutorId, $monitorAvisosId) {
        AvisosPush::suscribir($db, $usuarioPush($monitorAvisosId), $suscripcionPush('tutor'));
        $duenio = (int) $db->query("SELECT id_usuario FROM suscripciones_push WHERE endpoint LIKE '%prueba-tutor'")->fetchColumn();
        AvisosPush::anular($db, $tutorId, $suscripcionPush('tutor')['endpoint']);
        $sigue = (int) $db->query("SELECT COUNT(*) FROM suscripciones_push WHERE endpoint LIKE '%prueba-tutor'")->fetchColumn();
        AvisosPush::anular($db, $monitorAvisosId, $suscripcionPush('tutor')['endpoint']);
        $quitada = (int) $db->query("SELECT COUNT(*) FROM suscripciones_push WHERE endpoint LIKE '%prueba-tutor'")->fetchColumn();
        return $duenio === $monitorAvisosId && $sigue === 1 && $quitada === 0 ?: json_encode([$duenio, $sigue, $quitada]);
    });
    prueba('PSH-05', 'Rutas push: sin sesión → 401; suscribir por GET → 405; anular de otro dispositivo no falla', function () use ($anonimo, $tutor) {
        $estado = $tutor->get('/api/cuenta.php?accion=push_estado');
        return esperar($anonimo->get('/api/cuenta.php?accion=push_estado'), 401) === true
            && esperar($anonimo->json('/api/cuenta.php?accion=push_suscribir', []), 401) === true
            && esperar($tutor->get('/api/cuenta.php?accion=push_suscribir'), 405) === true
            && $estado['codigo'] === 200 && is_bool($estado['json']['disponible'] ?? null)
            && esperar($tutor->json('/api/cuenta.php?accion=push_anular', ['endpoint' => 'https://fcm.googleapis.com/otro']), 200) === true
            ?: json_encode($estado);
    });
    prueba('PSH-06', 'Con el servidor preparado, suscribirse por la API guarda la suscripción; una mala → 400', function () use ($tutor, $db, $tutorId, $suscripcionPush) {
        // Lo que cuenta es si el servidor web tiene la librería y las claves, no este proceso.
        $estado = $tutor->get('/api/cuenta.php?accion=push_estado');
        if (empty($estado['json']['disponible'])) {
            return esperar($tutor->json('/api/cuenta.php?accion=push_suscribir', $suscripcionPush('api')), 503);
        }
        $bien = $tutor->json('/api/cuenta.php?accion=push_suscribir', $suscripcionPush('api'))['codigo'];
        $mal = $tutor->json('/api/cuenta.php?accion=push_suscribir', $suscripcionPush('mala', 'ejemplo.org'))['codigo'];
        $consulta = $db->prepare("SELECT COUNT(*) FROM suscripciones_push WHERE id_usuario = ? AND endpoint LIKE '%prueba-api'");
        $consulta->execute([$tutorId]);
        $fila = (int) $consulta->fetchColumn();
        return $bien === 200 && $mal === 400 && $fila === 1 ?: json_encode([$bien, $mal, $fila]);
    });
    prueba('PSH-07', 'Cada aviso push sale en el idioma de su usuario', function () use ($db, $tutorId, $eventoAvisos, $textoEn, $usuarioPush, $suscripcionPush) {
        $db->prepare('INSERT INTO usuarios_preferencias (id_usuario, idioma) VALUES (?, ?) ON DUPLICATE KEY UPDATE idioma = ?')
            ->execute([$tutorId, 'en', 'en']);
        // Con su propia suscripción: la de PSH-06 solo existe si el servidor tiene la librería.
        AvisosPush::suscribir($db, $usuarioPush($tutorId), $suscripcionPush('idioma'));
        $cargas = [];
        $enviar = function (array $dispositivo, string $carga) use (&$cargas): string {
            $cargas[] = json_decode($carga, true);
            return 'ok';
        };
        $nombre = 'Prueba automática push idioma';
        $evento = $eventoAvisos($nombre, '+14 days', 36500, 0);
        AvisosPush::enviarPendientes($db, $enviar);
        $db->prepare('DELETE FROM usuarios_preferencias WHERE id_usuario = ?')->execute([$tutorId]);
        $titulos = array_column(array_filter($cargas, fn($carga) => $carga['id'] === "plazo_abierto:{$evento}"), 'titulo');
        $esperado = str_replace('{evento}', $nombre, $textoEn('en', 'avisos.plazo_abierto.titulo'));
        return $titulos !== [] && array_unique($titulos) === [$esperado] && texto('idioma.local') === 'es-ES'
            ?: json_encode([$titulos, $esperado, texto('idioma.local')], JSON_UNESCAPED_UNICODE);
    });
} finally {
    $restaurarConfiguracion($copiaConfiguracion);
    // Inventario: se dejan los ficheros como estaban antes de las pruebas.
    foreach ($copiaInventario as $ruta => $contenido) {
        if ($contenido === null) {
            if (is_file($ruta)) {
                unlink($ruta);
            }
        } else {
            file_put_contents($ruta, $contenido);
        }
    }
    limpiarDatosPrueba($db);
    unlink($imagen);
    unlink($falsa);
}

$superadas = count(array_filter($resultados, fn($resultado) => $resultado['superada']));
$total = count($resultados);
echo "\n{$superadas} de {$total} pruebas superadas.\n";

if ($formatoMarkdown) {
    $fecha = date('Y-m-d');
    echo "\n| ID | Prueba | Resultado | Fecha |\n|---|---|---|---|\n";
    foreach ($resultados as $resultado) {
        echo '| ' . $resultado['id'] . ' | ' . $resultado['descripcion'] . ' | '
            . ($resultado['superada'] ? 'Superada' : 'No superada') . ' | ' . $fecha . " |\n";
    }
}

exit($superadas === $total ? 0 : 1);
