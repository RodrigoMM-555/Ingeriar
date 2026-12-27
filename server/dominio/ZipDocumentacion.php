<?php

require_once __DIR__ . '/Evento.php';
require_once __DIR__ . '/../data/secciones.php';
require_once __DIR__ . '/../idioma/idioma.php';

// ZIP con la documentación de los educandos de un evento (E-88), para llevarla a la actividad:
// circular de participación, ficha de inscripción y ficha sanitaria, y una lista de lo que falta.
// Con una contraseña, el contenido va cifrado con AES-256 (los nombres de los archivos, no).
class ZipDocumentacion
{
    // Documentos que se pueden pedir. Las fichas, con los códigos de documentos_base.
    public const FICHAS = [
        'inscripcion' => ['ficha_inscripcion'],
        'sanitaria' => ['ficha_sanitaria_menor', 'ficha_sanitaria_mayor'],
    ];
    public const DOCUMENTOS = ['circular', 'inscripcion', 'sanitaria'];

    // Reúne los archivos sin crear nada todavía. seccion vacía = todas las convocadas, en una
    // carpeta por sección. todos = también quien no asiste o no ha respondido.
    // Devuelve ['archivos' => [nombre => ruta], 'faltan' => [línea, …], 'educandos' => n].
    public static function reunir(PDO $db, array $evento, string $seccion, array $documentos, bool $todos): array
    {
        $secciones = $db->query(
            'SELECT codigo, nombre, edad_minima, edad_maxima FROM secciones WHERE activo = 1 ORDER BY orden, nombre'
        )->fetchAll();
        $nombresSeccion = array_column($secciones, 'nombre', 'codigo') + ['sin_seccion' => texto('asistencia.sin_seccion')];
        $convocadas = Evento::convocatoriasDeTodos($db)[(int) $evento['id']] ?? [];
        $stmt = $db->prepare(
            "SELECT e.id, e.nombre, e.apellidos, e.naz, COALESCE(a.estado, 'pendiente') AS asistencia,
                    a.archivo_entrega, a.estado_circular
             FROM educandos e
             LEFT JOIN educandos_asistencias a ON a.id_educando = e.id AND a.id_evento = ?
             WHERE e.fecha_baja IS NULL
             ORDER BY e.apellidos, e.nombre"
        );
        $stmt->execute([$evento['id']]);
        $educandos = $stmt->fetchAll();
        $fichas = [];
        foreach ($db->query('SELECT id_educando, codigo_documento, archivo, estado FROM documentos_educando') as $ficha) {
            $fichas[(int) $ficha['id_educando']][$ficha['codigo_documento']] = $ficha;
        }

        $enCarpeta = count($documentos) > 1;
        $archivos = [];
        $faltan = [];
        $sinResponder = [];
        $incluidos = 0;
        foreach ($educandos as $educando) {
            // Misma sección que en la vista de asistencia (catálogo activo, edad de hoy).
            $suya = seccionDeEducandoConCatalogo($educando['naz'], $secciones) ?: 'sin_seccion';
            if ($seccion !== '' ? $suya !== $seccion : !Evento::convocaA($convocadas, [$suya])) {
                continue;
            }
            $nombre = self::limpiar($educando['apellidos'] . ', ' . $educando['nombre']) ?: 'educando-' . $educando['id'];
            if ($educando['asistencia'] === 'pendiente') {
                $sinResponder[] = $nombre;
            }
            if ($educando['asistencia'] !== 'si' && !$todos) {
                continue;
            }
            $incluidos++;
            $carpeta = $seccion === '' ? (self::limpiar($nombresSeccion[$suya] ?? $suya) ?: $suya) . '/' : '';
            $pendiente = [];
            foreach ($documentos as $documento) {
                // La circular es solo de quien asiste a un evento que la lleva.
                if ($documento === 'circular' && (!$evento['circular'] || $educando['asistencia'] !== 'si')) {
                    continue;
                }
                $entregas = $documento === 'circular'
                    ? [['archivo' => $educando['archivo_entrega'], 'estado' => $educando['estado_circular']]]
                    : array_intersect_key($fichas[(int) $educando['id']] ?? [], array_flip(self::FICHAS[$documento]));
                $titulo = texto('zip_documentacion.' . $documento);
                $hay = false;
                foreach ($entregas as $entrega) {
                    $ruta = self::ruta($entrega['archivo']);
                    if ($ruta === null) {
                        continue;
                    }
                    $hay = true;
                    $destino = self::libre($archivos, $carpeta . $nombre . ($enCarpeta ? '/' . $titulo : ''),
                        pathinfo($ruta, PATHINFO_EXTENSION), (int) $educando['id']);
                    $archivos[$destino] = $ruta;
                    if ($entrega['estado'] === 'corregir') {
                        $pendiente[] = texto('zip_documentacion.por_corregir', ['documento' => $titulo]);
                    }
                }
                if (!$hay) {
                    $pendiente[] = $titulo;
                }
            }
            if ($pendiente) {
                $faltan[] = $carpeta . $nombre . ': ' . implode(', ', $pendiente);
            }
        }
        return ['archivos' => $archivos, 'faltan' => $faltan, 'sin_responder' => $sinResponder, 'educandos' => $incluidos];
    }

    // Crea el ZIP en un archivo temporal y devuelve su ruta, o null si no se puede. Lo borra quien llama.
    public static function crear(array $reunido, string $contrasena): ?string
    {
        $temporal = tempnam(sys_get_temp_dir(), 'ingeriar-zip-');
        $zip = new ZipArchive();
        if ($temporal === false || $zip->open($temporal, ZipArchive::OVERWRITE) !== true) {
            return null;
        }
        $bien = true;
        foreach ($reunido['archivos'] as $nombre => $ruta) {
            $bien = $bien && $zip->addFile($ruta, $nombre)
                && ($contrasena === '' || $zip->setEncryptionName($nombre, ZipArchive::EM_AES_256, $contrasena));
        }
        $lista = self::lista($reunido);
        $nombre = texto('zip_documentacion.archivo_faltan') . '.txt';
        $bien = $bien && $zip->addFromString($nombre, $lista)
            && ($contrasena === '' || $zip->setEncryptionName($nombre, ZipArchive::EM_AES_256, $contrasena));
        // Nunca sale un ZIP a medias o sin cifrar si se ha pedido cifrado.
        if (!$zip->close() || !$bien) {
            @unlink($temporal);
            return null;
        }
        return $temporal;
    }

    // Texto de la lista de lo que falta, con BOM y saltos de Windows para el Bloc de notas.
    private static function lista(array $reunido): string
    {
        $lineas = $reunido['faltan']
            ? [texto('zip_documentacion.titulo_faltan'), '', ...$reunido['faltan']]
            : [texto('zip_documentacion.no_falta')];
        if ($reunido['sin_responder']) {
            $lineas = [...$lineas, '', texto('zip_documentacion.sin_responder'), '', ...$reunido['sin_responder']];
        }
        return "\u{FEFF}" . implode("\r\n", $lineas) . "\r\n";
    }

    // Ruta real de un archivo de storage/documentos, o null si no existe o se sale de ella.
    private static function ruta(?string $relativa): ?string
    {
        $base = realpath(__DIR__ . '/../../storage/documentos');
        $ruta = $relativa && $base !== false ? realpath($base . '/' . ltrim($relativa, '/')) : false;
        return $ruta && is_file($ruta) && str_starts_with($ruta, $base . DIRECTORY_SEPARATOR) ? $ruta : null;
    }

    // Solo letras, números, espacios y signos sencillos.
    private static function limpiar(string $texto): string
    {
        return trim(preg_replace('/[^\p{L}\p{N} .,_-]+/u', '', $texto), " .");
    }

    // Nombre sin repetir: dos educandos que se llamen igual no comparten archivo.
    private static function libre(array $archivos, string $nombre, string $extension, int $id): string
    {
        $final = $nombre . '.' . $extension;
        for ($n = 0; isset($archivos[$final]); $n++) {
            $final = $nombre . ' (' . $id . ($n ? '-' . $n : '') . ').' . $extension;
        }
        return $final;
    }
}
