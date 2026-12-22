<?php

// Aplicación instalable (E-19). Rutas (?accion=), sin sesión: el navegador las pide antes de
// entrar, para ofrecer la instalación y pintar el icono.
//   manifiesto        GET  manifiesto web (nombre, colores e iconos del grupo)
//   icono&tam=<px>    GET  icono PNG cuadrado (180, 192 o 512)
// Solo usan datos públicos de la configuración: el nombre del grupo y sus colores.

require_once __DIR__ . '/../idioma/idioma.php';
require_once __DIR__ . '/../dominio/IconoAplicacion.php';

$configuracion = json_decode((string) @file_get_contents(__DIR__ . '/../data/config.php'), true);
$configuracion = is_array($configuracion) ? $configuracion : [];

switch ($_GET['accion'] ?? '') {
    case 'manifiesto':
        $nombre = trim((string) ($configuracion['nombre_grupo'] ?? ''));
        if ($nombre === '' || $nombre === textoCastellano('configuracion.nombre_grupo')) {
            $nombre = 'Ingeriar';
        }
        // Debajo del icono cabe poco: si el nombre del grupo es largo, se usa «Ingeriar».
        $corto = preg_match_all('/./su', $nombre) <= 12 ? $nombre : 'Ingeriar';
        $color = (string) ($configuracion['color'] ?? '#8b0000');
        $iconos = array_map(fn(int $tamano) => [
            'src' => 'pwa.php?accion=icono&tam=' . $tamano,
            'sizes' => "{$tamano}x{$tamano}",
            'type' => 'image/png',
            // El dibujo ocupa todo el cuadrado y cabe en la zona segura: vale para los dos usos.
            'purpose' => 'any maskable',
        ], [192, 512]);
        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: no-cache');
        // Las rutas son relativas a este fichero (public/api/): «../» es la carpeta public/.
        echo json_encode([
            'id' => '../index.html',
            'name' => $nombre === 'Ingeriar' ? 'Ingeriar' : "{$nombre} · Ingeriar",
            'short_name' => $corto,
            'description' => texto('pwa.descripcion'),
            'lang' => idiomaActual(),
            'start_url' => '../index.html',
            'scope' => '../',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => preg_match('/^#[0-9a-f]{6}$/i', $color) ? $color : '#8b0000',
            'icons' => $iconos,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;

    case 'icono':
        $tamano = (int) ($_GET['tam'] ?? 192);
        if (!in_array($tamano, IconoAplicacion::TAMANOS, true)) {
            http_response_code(404);
            exit;
        }
        $png = (new IconoAplicacion($configuracion))->png($tamano, __DIR__ . '/../../storage/configuracion/iconos');
        header('Content-Type: image/png');
        header('Content-Length: ' . strlen($png));
        // Si cambian los colores, el manifiesto (sin caché) hace que el navegador lo vuelva a pedir.
        header('Cache-Control: public, max-age=86400');
        echo $png;
        exit;

    default:
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => texto('errores.comun.accion_no_valida')], JSON_UNESCAPED_UNICODE);
}
