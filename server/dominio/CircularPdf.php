<?php

// Circulares prerrellenadas (E-28): escribe valores en los campos de formulario (AcroForm) de
// un PDF sin librerías. No se reescribe el archivo: se le añade al final una «actualización
// incremental» (lo que hace un visor al guardar) con una copia de cada campo que cambia, ya con
// su valor, y una tabla de referencias nueva que apunta a esas copias. El original queda igual
// por dentro, los campos siguen siendo editables y el tutor solo corrige lo que haga falta.
//
// Límites: solo PDF con tabla de referencias clásica («xref»), sin flujos de objetos ni de
// referencias, que es como vienen las circulares de la FEV. Con otro formato, sin campos o sin
// nada que cambiar, se devuelve el PDF tal cual (en blanco).
class CircularPdf
{
    // Campos del PDF que no se han encontrado en la última llamada (para anotarlos).
    public static array $camposNoEncontrados = [];

    // $valores: [nombre del campo => texto] para los campos de texto y [nombre => true] para
    // marcar una casilla. Los valores vacíos o false se dejan como están. En un desplegable
    // (por ejemplo el día, el mes y el año de la firma) el valor tiene que ser una de sus
    // opciones; si no lo es y es un número, se elige la opción en esa posición (mes 12 →
    // «diciembre», en el idioma del PDF). Si no encaja, se anota como no encontrado.
    public static function rellenar(string $pdf, array $valores): string
    {
        self::$camposNoEncontrados = [];
        $valores = array_filter($valores, fn($valor) => $valor !== null && $valor !== '' && $valor !== false);
        if ($valores === [] || !str_starts_with($pdf, '%PDF-')) {
            return $pdf;
        }
        // Tabla de referencias clásica al final; con flujos de referencias no se toca.
        if (!preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/', $pdf, $fin)
            || substr($pdf, (int) $fin[1], 4) !== 'xref'
            || str_contains($pdf, '/ObjStm')) {
            return $pdf;
        }
        $xrefAnterior = (int) $fin[1];
        $tablaTrailer = substr($pdf, $xrefAnterior);
        $posTrailer = strpos($tablaTrailer, 'trailer');
        if ($posTrailer === false) {
            return $pdf;
        }
        $trailer = self::leerDiccionario(ltrim(substr($tablaTrailer, $posTrailer + 7)));
        // Un PDF cifrado tendría que llevar los valores cifrados: se descarga en blanco.
        if ($trailer === null || !isset($trailer['Root'], $trailer['Size']) || isset($trailer['Encrypt'])) {
            return $pdf;
        }

        $objetos = self::leerObjetos($pdf);
        $raiz = self::numeroReferencia($trailer['Root']);
        if ($raiz === null || !isset($objetos[$raiz])) {
            return $pdf;
        }
        $catalogo = self::leerDiccionario($objetos[$raiz]);
        if ($catalogo === null || !isset($catalogo['AcroForm'])) {
            return $pdf;
        }

        // Objetos nuevos o cambiados: [número => cuerpo]. Los nuevos van a partir de /Size.
        $nuevos = [];
        $siguiente = (int) trim($trailer['Size']);
        // Fuente del aspecto de los campos: Helvetica (la tienen todos los visores) con la
        // codificación WinAnsi, que incluye tildes, eñes y comillas «».
        $fuente = $siguiente++;
        $nuevos[$fuente] = '<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>';
        $pendientes = $valores;
        foreach ($objetos as $numero => $cuerpo) {
            if (!str_contains($cuerpo, '/T') || str_contains($cuerpo, 'stream')) {
                continue;
            }
            $campo = self::leerDiccionario($cuerpo);
            if ($campo === null || !isset($campo['T'])) {
                continue;
            }
            $nombre = self::leerCadena($campo['T']);
            if ($nombre === null || !array_key_exists($nombre, $pendientes)) {
                continue;
            }
            $valor = $pendientes[$nombre];
            unset($pendientes[$nombre]);
            $tipo = trim($campo['FT'] ?? '');
            if ($tipo === '/Ch') {
                $valor = self::opcionLista((string) $valor, $campo, $objetos);
                if ($valor === null) {
                    $pendientes[$nombre] = true;
                    continue;
                }
            }
            if ($tipo === '/Tx' || $tipo === '/Ch') {
                $campo['V'] = self::cadenaPdf((string) $valor);
                // El aspecto (lo que se ve) lo dibujamos aquí: si se deja al visor, cada uno lo
                // hace a su manera y algunos pierden las tildes con la fuente del formulario.
                $aspecto = $siguiente++;
                $nuevos[$aspecto] = self::aspectoTexto((string) $valor, $campo, $fuente);
                $campo['AP'] = '<</N ' . $aspecto . ' 0 R>>';
            } elseif ($tipo === '/Btn' && $valor === true) {
                // Casilla: se usa el dibujo de «marcada» que ya trae el PDF (en las de la FEV se llama
                // «No», aunque signifique marcada).
                $activo = self::estadoActivo($campo['AP'] ?? '', $objetos);
                if ($activo === null) {
                    continue;
                }
                $campo['V'] = $activo;
                $campo['AS'] = $activo;
            } else {
                continue;
            }
            $nuevos[$numero] = self::escribirDiccionario($campo);
        }
        self::$camposNoEncontrados = array_keys($pendientes);
        if (count($nuevos) === 1) {
            return $pdf;
        }

        // Fuentes del formulario (las que usa el visor cuando el tutor corrige un campo): las
        // estándar sin codificación pasan a WinAnsi, para que tampoco se pierdan las tildes.
        $formulario = self::leerDiccionario(self::resolver($catalogo['AcroForm'], $objetos));
        $recursos = $formulario === null ? null : self::leerDiccionario(self::resolver($formulario['DR'] ?? '', $objetos));
        $fuentes = $recursos === null ? null : self::leerDiccionario(self::resolver($recursos['Font'] ?? '', $objetos));
        foreach ($fuentes ?? [] as $referencia) {
            $numeroFuente = self::numeroReferencia($referencia);
            $datosFuente = $numeroFuente === null ? null : self::leerDiccionario($objetos[$numeroFuente] ?? '');
            if ($datosFuente !== null && trim($datosFuente['Subtype'] ?? '') === '/Type1'
                && !isset($datosFuente['Encoding']) && !isset($datosFuente['FontDescriptor'])) {
                $datosFuente['Encoding'] = '/WinAnsiEncoding';
                $nuevos[$numeroFuente] = self::escribirDiccionario($datosFuente);
            }
        }

        // Actualización incremental: objetos, tabla de referencias y tráiler con /Prev.
        ksort($nuevos);
        $salida = rtrim($pdf, "\r\n") . "\n";
        $posiciones = [];
        foreach ($nuevos as $numero => $cuerpo) {
            $posiciones[$numero] = strlen($salida);
            $salida .= $numero . " 0 obj\n" . $cuerpo . "\nendobj\n";
        }
        $xref = strlen($salida);
        $salida .= "xref\n";
        foreach ($posiciones as $numero => $posicion) {
            // Cada entrada ocupa 20 bytes exactos: 10 dígitos, espacio, 5 dígitos, espacio, n, fin de línea.
            $salida .= $numero . " 1\n" . sprintf('%010d 00000 n', $posicion) . " \n";
        }
        $nuevoTrailer = ['Size' => (string) $siguiente, 'Root' => trim($trailer['Root'])];
        foreach (['Info', 'ID'] as $clave) {
            if (isset($trailer[$clave])) {
                $nuevoTrailer[$clave] = trim($trailer[$clave]);
            }
        }
        $nuevoTrailer['Prev'] = (string) $xrefAnterior;
        $salida .= "trailer\n" . self::escribirDiccionario($nuevoTrailer)
            . "\nstartxref\n" . $xref . "\n%%EOF\n";
        return $salida;
    }

    // Lee los nombres de los campos de un PDF (para las pruebas y para revisar una plantilla).
    public static function nombresCampos(string $pdf): array
    {
        $nombres = [];
        foreach (self::leerObjetos($pdf) as $cuerpo) {
            if (!str_contains($cuerpo, '/T') || str_contains($cuerpo, 'stream')) {
                continue;
            }
            $campo = self::leerDiccionario($cuerpo);
            if ($campo !== null && isset($campo['T'], $campo['FT'])) {
                $nombres[] = self::leerCadena($campo['T']);
            }
        }
        return array_values(array_filter($nombres, 'is_string'));
    }

    // Valor de cada campo en el PDF (la última versión de cada objeto): [nombre => texto o
    // nombre de estado]. Lo usan el alta con ficha (E-84) y las pruebas.
    public static function valoresCampos(string $pdf): array
    {
        $valores = [];
        $objetos = self::leerObjetos($pdf);
        foreach ($objetos as $cuerpo) {
            if (!str_contains($cuerpo, '/T') || str_contains($cuerpo, 'stream')) {
                continue;
            }
            $campo = self::leerDiccionario($cuerpo);
            // Sin /V, el estado de una casilla está solo en su aspecto (/AS).
            $valor = $campo['V'] ?? $campo['AS'] ?? null;
            if ($campo === null || !isset($campo['T']) || $valor === null) {
                continue;
            }
            $valor = self::resolver($valor, $objetos);
            $valores[(string) self::leerCadena($campo['T'])] = str_starts_with($valor, '/')
                ? substr($valor, 1)
                : self::leerCadena($valor);
        }
        return $valores;
    }

    // [número => cuerpo] de los objetos «N 0 obj … endobj». Si un objeto aparece varias veces
    // (actualizaciones anteriores), vale la última.
    private static function leerObjetos(string $pdf): array
    {
        $objetos = [];
        preg_match_all('/(?<![0-9])(\d+)\s+0\s+obj\b(.*?)endobj/s', $pdf, $coincidencias, PREG_SET_ORDER);
        foreach ($coincidencias as $coincidencia) {
            $cuerpo = trim($coincidencia[2]);
            $objetos[(int) $coincidencia[1]] = $cuerpo;
            // E-84: algunos visores guardan los campos dentro de flujos comprimidos.
            if (str_starts_with($cuerpo, '<<') && str_contains(substr($cuerpo, 0, 400), '/ObjStm')) {
                $objetos = self::leerFlujoObjetos($cuerpo) + $objetos;
            }
        }
        return $objetos;
    }

    // Objetos de un flujo de objetos (/ObjStm): [número => cuerpo], o [] si no se puede leer.
    // Descomprimido ocupa como mucho 8 MB: un archivo preparado no puede llenar la memoria.
    private static function leerFlujoObjetos(string $cuerpo): array
    {
        if (!preg_match('/^(<<.*?>>)\s*stream\r?\n(.*?)\r?\n?endstream/s', $cuerpo, $partes)
            || !preg_match('/\/N\s+(\d+)/', $partes[1], $cantidad)
            || !preg_match('/\/First\s+(\d+)/', $partes[1], $primero)) {
            return [];
        }
        $datos = str_contains($partes[1], '/FlateDecode')
            ? @gzuncompress($partes[2], 8 * 1024 * 1024)
            : $partes[2];
        if (!is_string($datos)) {
            return [];
        }
        // La cabecera son parejas «número posición».
        $cabecera = preg_split('/\s+/', trim(substr($datos, 0, (int) $primero[1])));
        $objetos = [];
        for ($i = 0; $i < (int) $cantidad[1] && isset($cabecera[2 * $i + 1]); $i++) {
            $inicio = (int) $primero[1] + (int) $cabecera[2 * $i + 1];
            $fin = isset($cabecera[2 * $i + 3]) ? (int) $primero[1] + (int) $cabecera[2 * $i + 3] : strlen($datos);
            $objetos[(int) $cabecera[2 * $i]] = trim(substr($datos, $inicio, max(0, $fin - $inicio)));
        }
        return $objetos;
    }

    // Estado «activado» de una casilla: el nombre de su aspecto que no es /Off.
    private static function estadoActivo(string $aspecto, array $objetos): ?string
    {
        $aspecto = trim($aspecto);
        $numero = self::numeroReferencia($aspecto);
        if ($numero !== null) {
            $aspecto = $objetos[$numero] ?? '';
        }
        $diccionario = self::leerDiccionario($aspecto);
        $normal = $diccionario['N'] ?? null;
        if ($normal === null) {
            return null;
        }
        $numero = self::numeroReferencia(trim($normal));
        $estados = self::leerDiccionario($numero !== null ? ($objetos[$numero] ?? '') : $normal);
        foreach (array_keys($estados ?? []) as $estado) {
            if ($estado !== 'Off') {
                return '/' . $estado;
            }
        }
        return null;
    }

    // Si el valor es una referencia, el cuerpo del objeto; si no, el propio valor.
    private static function resolver(string $valor, array $objetos): string
    {
        $numero = self::numeroReferencia($valor);
        return $numero === null ? trim($valor) : ($objetos[$numero] ?? '');
    }

    // Aspecto de un campo de texto con su valor: un «form XObject» del tamaño del campo, con el
    // texto en una línea, centrado en vertical y con el tamaño y el color de su /DA, y con el
    // fondo y el borde del campo (/MK y /BS) como el aspecto en blanco. Si el texto no cabe se
    // reduce la letra (hasta 6 puntos); lo que siga sin caber se recorta.
    private static function aspectoTexto(string $valor, array $campo, int $fuente): string
    {
        $rect = $campo['Rect'] ?? '';
        $apariencia = $campo['DA'] ?? '';
        $esquinas = array_map('floatval', preg_split('/\s+/', trim($rect, " []\n\r\t")) ?: []);
        $ancho = count($esquinas) === 4 ? abs($esquinas[2] - $esquinas[0]) : 100.0;
        $alto = count($esquinas) === 4 ? abs($esquinas[3] - $esquinas[1]) : 20.0;
        $leido = self::leerCadena($apariencia);
        $apariencia = $leido ?? '';
        $tamano = preg_match('/([\d.]+)\s+Tf/', $apariencia, $partes) ? (float) $partes[1] : 0.0;
        if ($tamano <= 0) {
            $tamano = min(10.0, $alto * 0.6);
        }
        $color = preg_match('/([\d.]+\s+[\d.]+\s+[\d.]+)\s+rg/', $apariencia, $partes) ? $partes[1] : '0 0 0';
        $texto = iconv('UTF-8', 'CP1252//TRANSLIT', $valor);
        if ($texto === false) {
            $texto = $valor;
        }
        // Ancho medio de Helvetica: algo más de media letra por carácter.
        $estimado = strlen($texto) * $tamano * 0.53;
        if ($estimado > $ancho - 4) {
            $tamano = max(6.0, $tamano * ($ancho - 4) / $estimado);
        }
        $base = ($alto - $tamano) / 2 + $tamano * 0.22;
        $escapado = strtr($texto, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
        $numero = fn(float $valor): string => rtrim(rtrim(sprintf('%.2F', $valor), '0'), '.');
        $caracteristicas = self::leerDiccionario($campo['MK'] ?? '') ?? [];
        $bordeEstilo = self::leerDiccionario($campo['BS'] ?? '') ?? [];
        $grosor = isset($bordeEstilo['W']) ? (float) $bordeEstilo['W'] : 1.0;
        $colorDe = function (string $lista): ?string {
            $componentes = preg_split('/\s+/', trim($lista, " []\n\r\t"), -1, PREG_SPLIT_NO_EMPTY);
            return match (count($componentes)) {
                1 => implode(' ', $componentes) . ' g',
                3 => implode(' ', $componentes) . ' rg',
                4 => implode(' ', $componentes) . ' k',
                default => null,
            };
        };
        $marco = '';
        $fondo = isset($caracteristicas['BG']) ? $colorDe($caracteristicas['BG']) : null;
        if ($fondo !== null) {
            $marco .= $fondo . "\n0 0 " . $numero($ancho) . ' ' . $numero($alto) . " re f\n";
        }
        $borde = isset($caracteristicas['BC']) ? $colorDe($caracteristicas['BC']) : null;
        if ($borde !== null && $grosor > 0) {
            // El color de trazo usa los mismos números con el operador en mayúscula.
            $marco .= substr($borde, 0, -2) . ' ' . strtoupper(substr($borde, -2)) . "\n" . $numero($grosor) . " w\n"
                . $numero($grosor / 2) . ' ' . $numero($grosor / 2) . ' ' . $numero($ancho - $grosor) . ' '
                . $numero($alto - $grosor) . " re S\n";
        }
        $contenido = $marco . "/Tx BMC\nq\n1 1 " . $numero($ancho - 2) . ' ' . $numero($alto - 2) . " re W n\nBT\n"
            . '/Helv ' . $numero($tamano) . " Tf\n" . $color . " rg\n2 " . $numero($base) . " Td\n("
            . $escapado . ") Tj\nET\nQ\nEMC";
        return '<</Type/XObject/Subtype/Form/BBox[0 0 ' . $numero($ancho) . ' ' . $numero($alto) . ']'
            . '/Resources<</Font<</Helv ' . $fuente . ' 0 R>>>>/Length ' . strlen($contenido) . ">>\nstream\n"
            . $contenido . "\nendstream";
    }

    // Opción de un desplegable para $valor (ver rellenar()), o null si no encaja. En un
    // desplegable editable (bit 19 de /Ff) vale cualquier texto.
    private static function opcionLista(string $valor, array $campo, array $objetos): ?string
    {
        if (((int) ($campo['Ff'] ?? 0)) & (1 << 18)) {
            return $valor;
        }
        $lista = trim(self::resolver($campo['Opt'] ?? '', $objetos));
        $interior = substr($lista, 1, -1);
        // Cada opción es un texto o un par [valor texto visible]: vale el primero.
        $elementos = str_contains($interior, '[')
            ? (preg_match_all('/\[\s*(\((?:\\.|[^\\)])*\)|<[0-9A-Fa-f\s]*>)/', $interior, $partes) ? $partes[1] : [])
            : (preg_match_all('/\((?:\\.|[^\\)])*\)|<[0-9A-Fa-f\s]*>/', $interior, $partes) ? $partes[0] : []);
        $opciones = array_values(array_filter(array_map([self::class, 'leerCadena'], $elementos), 'is_string'));
        if (in_array($valor, $opciones, true)) {
            return $valor;
        }
        $posicion = ctype_digit($valor) ? (int) $valor : 0;
        return $posicion >= 1 && $posicion <= count($opciones) ? $opciones[$posicion - 1] : null;
    }

    // «12 0 R» → 12; otra cosa → null.
    private static function numeroReferencia(string $valor): ?int
    {
        return preg_match('/^(\d+)\s+\d+\s+R$/', trim($valor), $partes) ? (int) $partes[1] : null;
    }

    // Texto en UTF-16BE con marca de orden, en hexadecimal: conserva tildes y eñes y no hace
    // falta escapar paréntesis ni barras.
    private static function cadenaPdf(string $texto): string
    {
        return '<FEFF' . strtoupper(bin2hex(iconv('UTF-8', 'UTF-16BE', $texto))) . '>';
    }

    // Cadena del PDF, literal «(…)» o hexadecimal «<…>», a UTF-8.
    private static function leerCadena(string $valor): ?string
    {
        $valor = trim($valor);
        if (str_starts_with($valor, '<') && str_ends_with($valor, '>')) {
            $hex = preg_replace('/\s+/', '', substr($valor, 1, -1));
            $bytes = hex2bin(strlen($hex) % 2 ? $hex . '0' : $hex);
        } elseif (str_starts_with($valor, '(') && str_ends_with($valor, ')')) {
            $bytes = preg_replace_callback(
                '/\\\\([0-7]{1,3}|.)/s',
                fn($m) => match (true) {
                    ctype_digit($m[1]) => chr(octdec($m[1]) & 0xFF),
                    $m[1] === 'n' => "\n",
                    $m[1] === 'r' => "\r",
                    $m[1] === 't' => "\t",
                    default => $m[1],
                },
                substr($valor, 1, -1)
            );
        } else {
            return null;
        }
        if ($bytes === false) {
            return null;
        }
        if (str_starts_with($bytes, "\xFE\xFF")) {
            return iconv('UTF-16BE', 'UTF-8', substr($bytes, 2));
        }
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return substr($bytes, 3);
        }
        return iconv('ISO-8859-1', 'UTF-8', $bytes);
    }

    // Diccionario «<< /Clave valor … >>» → [clave => valor en texto], o null si no lo es.
    // Solo el primer nivel: los valores (diccionarios, listas, cadenas) se guardan tal cual.
    private static function leerDiccionario(string $texto): ?array
    {
        $texto = ltrim($texto);
        if (!str_starts_with($texto, '<<')) {
            return null;
        }
        $posicion = 2;
        $longitud = strlen($texto);
        $diccionario = [];
        while (true) {
            $posicion = self::saltarEspacios($texto, $posicion);
            if ($posicion >= $longitud) {
                return null;
            }
            if (substr($texto, $posicion, 2) === '>>') {
                return $diccionario;
            }
            if ($texto[$posicion] !== '/') {
                return null;
            }
            $finClave = self::finNombre($texto, $posicion + 1);
            $clave = substr($texto, $posicion + 1, $finClave - $posicion - 1);
            $inicioValor = self::saltarEspacios($texto, $finClave);
            $finValor = self::finValor($texto, $inicioValor);
            if ($finValor === null) {
                return null;
            }
            $diccionario[$clave] = substr($texto, $inicioValor, $finValor - $inicioValor);
            $posicion = $finValor;
        }
    }

    private static function escribirDiccionario(array $diccionario): string
    {
        $partes = [];
        foreach ($diccionario as $clave => $valor) {
            $partes[] = '/' . $clave . ' ' . trim($valor);
        }
        return '<<' . implode(' ', $partes) . '>>';
    }

    private static function saltarEspacios(string $texto, int $posicion): int
    {
        $longitud = strlen($texto);
        while ($posicion < $longitud) {
            if (ctype_space($texto[$posicion]) || $texto[$posicion] === "\0") {
                $posicion++;
            } elseif ($texto[$posicion] === '%') {
                // Comentario hasta el final de la línea.
                while ($posicion < $longitud && $texto[$posicion] !== "\n" && $texto[$posicion] !== "\r") {
                    $posicion++;
                }
            } else {
                break;
            }
        }
        return $posicion;
    }

    private static function finNombre(string $texto, int $posicion): int
    {
        $longitud = strlen($texto);
        while ($posicion < $longitud && !ctype_space($texto[$posicion])
            && !str_contains('/<>[]()%{}', $texto[$posicion])) {
            $posicion++;
        }
        return $posicion;
    }

    // Posición donde termina el valor que empieza en $posicion (o null si está mal formado).
    private static function finValor(string $texto, int $posicion): ?int
    {
        $longitud = strlen($texto);
        if ($posicion >= $longitud) {
            return null;
        }
        $caracter = $texto[$posicion];
        if (substr($texto, $posicion, 2) === '<<') {
            // Diccionario anidado: se recorre valor a valor hasta su «>>».
            $posicion += 2;
            while (true) {
                $posicion = self::saltarEspacios($texto, $posicion);
                if ($posicion >= $longitud) {
                    return null;
                }
                if (substr($texto, $posicion, 2) === '>>') {
                    return $posicion + 2;
                }
                $posicion = self::finValor($texto, $posicion);
                if ($posicion === null) {
                    return null;
                }
            }
        }
        if ($caracter === '[') {
            $posicion++;
            while (true) {
                $posicion = self::saltarEspacios($texto, $posicion);
                if ($posicion >= $longitud) {
                    return null;
                }
                if ($texto[$posicion] === ']') {
                    return $posicion + 1;
                }
                $posicion = self::finValor($texto, $posicion);
                if ($posicion === null) {
                    return null;
                }
            }
        }
        if ($caracter === '(') {
            // Cadena literal: paréntesis anidados y caracteres escapados con «\».
            $nivel = 0;
            for (; $posicion < $longitud; $posicion++) {
                $actual = $texto[$posicion];
                if ($actual === '\\') {
                    $posicion++;
                } elseif ($actual === '(') {
                    $nivel++;
                } elseif ($actual === ')' && --$nivel === 0) {
                    return $posicion + 1;
                }
            }
            return null;
        }
        if ($caracter === '<') {
            $fin = strpos($texto, '>', $posicion);
            return $fin === false ? null : $fin + 1;
        }
        if ($caracter === '/') {
            return self::finNombre($texto, $posicion + 1);
        }
        // Número (o referencia «N G R»), true, false o null.
        if (preg_match('/\G(\d+\s+\d+\s+R)(?![A-Za-z])/', $texto, $referencia, 0, $posicion)) {
            return $posicion + strlen($referencia[1]);
        }
        $fin = self::finNombre($texto, $posicion);
        return $fin > $posicion ? $fin : null;
    }
}
