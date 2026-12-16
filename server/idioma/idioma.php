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

const IDIOMA_POR_DEFECTO = 'es';

// Idioma de la respuesta. En la parte 1 siempre es el castellano; la parte 2 lo tomará
// de la cuenta del usuario o, si no ha elegido, del idioma del grupo.
function idiomaActual(): string
{
    return IDIOMA_POR_DEFECTO;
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
