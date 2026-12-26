<?php

// Textos de los mensajes del servidor en varios idiomas (E-36).
//
// Usa los mismos ficheros que el cliente (public/idiomas/<código>.json), así cada texto está
// en un solo sitio. Mismas reglas que IngeriarIdioma en public/nucleo/idioma.js:
// - texto('errores.facturas.no_encontrada', ['id' => 5]) sustituye {id} en el texto.
// - Singular y plural: el valor es {"uno": "...", "otros": "..."} y se elige con ['n' => …].
//   No se usa la extensión intl de PHP (no viene instalada en todos los servidores): con
//   «1 → uno, el resto → otros» basta para castellano, valenciano e inglés.
// - Si falta la clave en el idioma, se usa el castellano; si tampoco está, la propia clave.

// E-55: la configuración del grupo (idioma por defecto) se lee con leerConfiguracion().
require_once __DIR__ . '/../data/configuracion.php';

const IDIOMA_POR_DEFECTO = 'es';

// Texto en castellano, sea cual sea el idioma de la petición. Para reconocer valores que se
// guardaron en castellano, como el nombre del grupo que pone la instalación.
function textoCastellano(string $clave): string
{
    $valor = buscarTexto(textosIdioma(IDIOMA_POR_DEFECTO), $clave);
    return is_string($valor) ? $valor : $clave;
}

// Importe con los separadores y la posición del euro de cada idioma (12,50 € o €12.50).
function importeTexto(float $importe): string
{
    return texto('idioma.importe', [
        'n' => number_format($importe, 2, texto('idioma.decimal'), texto('idioma.miles')),
    ]);
}

// Idiomas que hay: uno por fichero de public/idiomas/, con el nombre de su campo idioma.nombre
// ([código => nombre]). Añadir o quitar un idioma es añadir o borrar su fichero (E-36).
function idiomasDisponibles(): array
{
    static $disponibles = null;
    if ($disponibles === null) {
        $disponibles = [];
        foreach (glob(__DIR__ . '/../../public/idiomas/*.json') ?: [] as $ruta) {
            $codigo = basename($ruta, '.json');
            if (preg_match('/^[a-z]{2,3}$/', $codigo) === 1) {
                $nombre = buscarTexto(textosIdioma($codigo), 'idioma.nombre');
                $disponibles[$codigo] = is_string($nombre) ? $nombre : $codigo;
            }
        }
        ksort($disponibles);
    }
    return $disponibles;
}

function idiomaValido(mixed $codigo): bool
{
    return is_string($codigo) && array_key_exists($codigo, idiomasDisponibles());
}

// Idioma por defecto del grupo (Configuración), para quien no ha elegido ninguno.
function idiomaGrupo(): string
{
    $codigo = leerConfiguracion()['idioma'] ?? null;
    return idiomaValido($codigo) ? $codigo : IDIOMA_POR_DEFECTO;
}

// Fija el idioma de lo que queda de ejecución. Lo usan el cron de los avisos push (cada usuario
// en el suyo), la publicación de la política (en el idioma del grupo) y el instalador (siempre
// en castellano). null vuelve a decidirlo idiomaActual().
function establecerIdioma(?string $codigo): void
{
    $GLOBALS['ingeriarIdiomaFijado'] = idiomaValido($codigo) ? $codigo : null;
}

// Idioma de la respuesta, por orden:
// 1. el fijado con establecerIdioma();
// 2. el elegido por el usuario de la sesión (se recarga en cada petición con sus permisos,
//    así que un cambio hecho en otro dispositivo vale enseguida);
// 3. el que usa la página, que el cliente manda en la cabecera X-Ingeriar-Idioma (antes de
//    entrar o si el usuario no ha elegido): solo si existe su fichero;
// 4. el del grupo.
function idiomaActual(): string
{
    $fijado = $GLOBALS['ingeriarIdiomaFijado'] ?? null;
    if ($fijado !== null) {
        return $fijado;
    }
    $usuario = session_status() === PHP_SESSION_ACTIVE ? ($_SESSION['usuario']['idioma'] ?? null) : null;
    if (idiomaValido($usuario)) {
        return $usuario;
    }
    $pagina = $_SERVER['HTTP_X_INGERIAR_IDIOMA'] ?? null;
    if (idiomaValido($pagina)) {
        return $pagina;
    }
    return idiomaGrupo();
}

// Lee y guarda en memoria (durante la petición) los textos de un idioma.
function textosIdioma(string $codigo): array
{
    static $cargados = [];
    if (!isset($cargados[$codigo])) {
        $ruta = __DIR__ . '/../../public/idiomas/' . basename($codigo) . '.json';
        $textos = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true) : null;
        $cargados[$codigo] = is_array($textos) ? $textos : [];
    }
    return $cargados[$codigo];
}

// Busca «grupo.subgrupo.clave»; null si no existe.
function buscarTexto(array $textos, string $clave): string|array|null
{
    $valor = $textos;
    foreach (explode('.', $clave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return null;
        }
        $valor = $valor[$parte];
    }
    return is_string($valor) || is_array($valor) ? $valor : null;
}

function texto(string $clave, array $variables = []): string
{
    $valor = buscarTexto(textosIdioma(idiomaActual()), $clave)
        ?? buscarTexto(textosIdioma(IDIOMA_POR_DEFECTO), $clave);
    if (is_array($valor) && isset($valor['otros'])) {
        $valor = (int) ($variables['n'] ?? 0) === 1 && isset($valor['uno']) ? $valor['uno'] : $valor['otros'];
    }
    if (!is_string($valor)) {
        return $clave;
    }
    return preg_replace_callback(
        '/\{(\w+)\}/',
        fn(array $marca) => array_key_exists($marca[1], $variables) ? (string) $variables[$marca[1]] : $marca[0],
        $valor
    );
}
