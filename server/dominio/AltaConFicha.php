<?php

require_once __DIR__ . '/CircularEvento.php';
require_once __DIR__ . '/CircularPdf.php';
require_once __DIR__ . '/ContrasenaUsuario.php';
require_once __DIR__ . '/Educando.php';
require_once __DIR__ . '/PermisoEducando.php';
require_once __DIR__ . '/Usuario.php';
require_once __DIR__ . '/../idioma/idioma.php';

// Alta de un educando con su ficha de inscripción (E-84): lee los campos del PDF, busca si las
// familias ya tienen cuenta y crea el educando, las cuentas que falten y sus vínculos.
//
// Solo lee los campos de formulario del PDF (los que se rellenan en el ordenador). Una ficha
// escrita a mano o escaneada no los tiene: la propuesta sale vacía y se copia a mano. Nada se
// guarda sin que una persona lo revise antes.
class AltaConFicha
{
    public const DOCUMENTO = 'ficha_inscripcion';
    // La ficha tiene sitio para dos madres, padres o tutores legales.
    public const MAXIMO_TUTORES = 2;
    private const DOMICILIO = ['direccion' => 200, 'municipio' => 100, 'provincia' => 100];
    private const MESES = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
        'gener' => 1, 'febrer' => 2, 'març' => 3, 'maig' => 5, 'juny' => 6, 'juliol' => 7, 'agost' => 8,
        'setembre' => 9, 'novembre' => 11, 'desembre' => 12,
    ];
    // Palabras que forman parte del apellido siguiente («de la Fuente»).
    private const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'el', 'da', 'dos', 'van', 'von', 'i', 'y'];

    // ---------- Lectura de la ficha ----------

    // Propuesta para revisar. «leidos» = cuántos datos se han encontrado (0: sin campos).
    public static function leer(string $pdf): array
    {
        $campos = str_starts_with($pdf, '%PDF-') ? CircularPdf::valoresCampos($pdf) : [];
        $datos = [];
        $casillas = [];
        foreach (CircularEvento::correspondencia(self::DOCUMENTO) as $campo => $dato) {
            $valor = self::limpiar($campos[$campo] ?? '');
            if ($valor === '') {
                continue;
            }
            if (str_contains($dato, '=')) {
                [$clave, $opcion] = explode('=', $dato, 2);
                if ($valor !== 'Off') {
                    $casillas[$clave][] = $opcion;
                }
            } else {
                $datos[$dato] = $valor;
            }
        }
        $permisos = [];
        foreach (PermisoEducando::CODIGOS as $codigo) {
            // Sin marcar, o con el sí y el no marcados a la vez, lo decide quien revisa.
            $marcadas = $casillas['permisos.' . $codigo] ?? [];
            $permisos[$codigo] = count($marcadas) === 1 ? $marcadas[0] : null;
        }
        $tutores = [];
        for ($numero = 1; $numero <= self::MAXIMO_TUTORES; $numero++) {
            [$nombre, $apellidos] = self::separarNombre($datos["tutor{$numero}.nombre_completo"] ?? '');
            $tutor = [
                'nombre' => $nombre,
                'apellidos' => $apellidos,
                'telefono' => self::normalizarTelefono($datos["tutor{$numero}.telefono"] ?? ''),
                'email' => $datos["tutor{$numero}.email"] ?? '',
                'DNI' => self::normalizarDni($datos["tutor{$numero}.DNI"] ?? ''),
            ];
            if (array_filter($tutor) !== []) {
                $tutores[] = $tutor;
            }
        }
        return [
            'leidos' => count($datos) + count($casillas),
            'educando' => [
                'nombre' => $datos['educando.nombre'] ?? '',
                'apellidos' => $datos['educando.apellidos'] ?? '',
                'DNI' => self::normalizarDni($datos['educando.DNI'] ?? ''),
                'naz' => self::leerFecha($datos['educando.naz'] ?? '') ?? '',
            ],
            'domicilio' => [
                'direccion' => $datos['domicilio.direccion'] ?? '',
                'codigo_postal' => $datos['domicilio.codigo_postal'] ?? '',
                'municipio' => $datos['domicilio.municipio'] ?? '',
                'provincia' => $datos['domicilio.provincia'] ?? '',
            ],
            'tutores' => $tutores,
            'permisos' => $permisos,
        ];
    }

    // Las dos primeras páginas del PDF en JPEG (base64), para verlas en el móvil (E-85). Si
    // pdftoppm no está o no puede con el archivo, las que haya: el alta sigue sin ellas.
    public static function paginas(string $ruta): array
    {
        $paginas = [];
        foreach (['1', '2'] as $numero) {
            // Los errores van a /dev/null: con dos tuberías, si una se llena se bloquea.
            $proceso = @proc_open(
                ['pdftoppm', '-f', $numero, '-l', $numero, '-jpeg', '-scale-to', '1600', $ruta],
                [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
                $tuberias
            );
            if (!is_resource($proceso)) {
                break;
            }
            $imagen = (string) stream_get_contents($tuberias[1]);
            fclose($tuberias[1]);
            if (proc_close($proceso) !== 0 || !str_starts_with($imagen, "\xFF\xD8")) {
                break;
            }
            $paginas[] = base64_encode($imagen);
        }
        return $paginas;
    }

    // Texto en UTF-8 válido y con los espacios sencillos.
    private static function limpiar(mixed $valor): string
    {
        $texto = is_scalar($valor) ? (string) $valor : '';
        return preg_match('//u', $texto) === 1 ? trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', $texto)) : '';
    }

    public static function normalizarDni(string $dni): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/', '', $dni));
    }

    // Solo cifras (y el «+» de un prefijo extranjero); el prefijo de España se quita.
    public static function normalizarTelefono(string $telefono): string
    {
        $limpio = (string) preg_replace('/[^0-9+]/', '', $telefono);
        return (string) preg_replace('/^(?:\+34|0034|34)(?=[0-9]{9}$)/', '', $limpio);
    }

    // «12/03/2015», «12-3-15», «2015-03-12» o «12 de marzo de 2015» → «2015-03-12», o null.
    public static function leerFecha(string $texto): ?string
    {
        $texto = trim($texto);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $texto, $p)) {
            [$ano, $mes, $dia] = [(int) $p[1], (int) $p[2], (int) $p[3]];
        } elseif (preg_match('/^(\d{1,2})\s*[-\/. ]\s*(\d{1,2})\s*[-\/. ]\s*(\d{4}|\d{2})$/', $texto, $p)) {
            [$dia, $mes, $ano] = [(int) $p[1], (int) $p[2], (int) $p[3]];
            if (strlen($p[3]) === 2) {
                $ano += $ano <= (int) date('y') ? 2000 : 1900;
            }
        } elseif (preg_match('/^(\d{1,2})\s+(?:de\s+|d\')?(\p{L}+)\s+(?:del?\s+)?(\d{4})$/ui', $texto, $p)) {
            [$dia, $mes, $ano] = [(int) $p[1], self::MESES[strtolower($p[2])] ?? 0, (int) $p[3]];
        } else {
            return null;
        }
        return checkdate($mes, $dia, $ano) ? sprintf('%04d-%02d-%02d', $ano, $mes, $dia) : null;
    }

    // «Ana María de la Fuente Gil» → ['Ana María', 'de la Fuente Gil']. Es solo una propuesta:
    // los dos últimos apellidos, con sus partículas. «Gil Pons, Ana» ya viene separado.
    public static function separarNombre(string $completo): array
    {
        if (substr_count($completo, ',') === 1) {
            [$apellidos, $nombre] = array_map('trim', explode(',', $completo));
            return [$nombre, $apellidos];
        }
        $grupos = [];
        $pendiente = '';
        foreach (preg_split('/\s+/u', trim($completo), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $pendiente = trim($pendiente . ' ' . $palabra);
            if ($grupos !== [] && in_array(strtolower($palabra), self::PARTICULAS, true)) {
                continue;
            }
            $grupos[] = $pendiente;
            $pendiente = '';
        }
        if ($pendiente !== '') {
            $grupos[] = $pendiente;
        }
        $deApellidos = count($grupos) > 2 ? 2 : max(0, count($grupos) - 1);
        $corte = count($grupos) - $deApellidos;
        return [implode(' ', array_slice($grupos, 0, $corte)), implode(' ', array_slice($grupos, $corte))];
    }

    // ---------- Personas que ya están ----------

    // Educando con ese DNI (activo o de baja), o null.
    public static function educandoConDni(PDO $db, string $dni): ?Educando
    {
        $dni = self::normalizarDni($dni);
        return $dni === '' ? null : (Educando::donde(
            $db,
            "REPLACE(REPLACE(REPLACE(DNI, ' ', ''), '-', ''), '.', '') = ?",
            [$dni]
        )[0] ?? null);
    }

    // Cuentas con el mismo DNI, email o teléfono que un tutor. Los tres son únicos: si hay
    // alguna, no se puede crear otra cuenta, solo vincular esa o corregir los datos.
    // «segura»: coincide el DNI, o el email y el teléfono sin que el DNI sea distinto.
    public static function cuentasDe(PDO $db, array $tutor): array
    {
        $dni = self::normalizarDni(self::limpiar($tutor['DNI'] ?? ''));
        $email = self::limpiar($tutor['email'] ?? '');
        $telefono = self::normalizarTelefono(self::limpiar($tutor['telefono'] ?? ''));
        $usuarios = Usuario::donde(
            $db,
            "(? <> '' AND DNI = ?) OR (? <> '' AND email = ?)
             OR (? <> '' AND REGEXP_REPLACE(REGEXP_REPLACE(telefono, '[^0-9+]', ''),
                 '^([+]34|0034|34)(?=[0-9]{9}$)', '') = ?)",
            [$dni, $dni, $email, $email, $telefono, $telefono]
        );
        return array_map(function (Usuario $usuario) use ($dni, $email, $telefono, $usuarios): array {
            $coincide = array_keys(array_filter([
                'DNI' => $dni !== '' && $usuario->dni === $dni,
                'email' => $email !== '' && strcasecmp($usuario->email, $email) === 0,
                'telefono' => $telefono !== '' && self::normalizarTelefono($usuario->telefono) === $telefono,
            ]));
            $otroDni = $dni !== '' && $usuario->dni !== null && $usuario->dni !== $dni;
            return [
                'id' => $usuario->id,
                'nombre' => $usuario->nombreCompleto(),
                'coincide' => $coincide,
                'segura' => count($usuarios) === 1 && !$otroDni
                    && (in_array('DNI', $coincide, true) || count($coincide) === 2),
            ];
        }, $usuarios);
    }

    // Lo que ya existe de una propuesta: el educando y las cuentas de cada tutor.
    public static function comprobar(PDO $db, array $datos): array
    {
        $educando = self::educandoConDni($db, self::limpiar($datos['educando']['DNI'] ?? ''));
        return [
            'educando' => $educando === null ? null : [
                'id' => $educando->id,
                'nombre' => trim($educando->nombre . ' ' . $educando->apellidos),
                'baja' => !$educando->estaActivo(),
            ],
            'tutores' => array_map(
                fn($tutor) => self::cuentasDe($db, is_array($tutor) ? $tutor : []),
                array_slice(array_values((array) ($datos['tutores'] ?? [])), 0, self::MAXIMO_TUTORES)
            ),
        ];
    }

    // ---------- Alta ----------

    // Comprueba los datos ya revisados y crea todo. Se llama dentro de una transacción. Lanza
    // InvalidArgumentException con el mensaje si algo no es válido.
    // Devuelve ['educando' => Educando, 'cuentas' => [cuentas nuevas con su contraseña], 'vinculadas' => [nombres]].
    public static function crear(PDO $db, array $datos, int $usuarioId): array
    {
        $educando = self::prepararEducando($db, $datos);
        $permisos = PermisoEducando::leerValores(self::DOCUMENTO, is_array($datos['permisos'] ?? null) ? $datos['permisos'] : []);
        $tutores = array_values(array_filter((array) ($datos['tutores'] ?? []), 'is_array'));
        if ($tutores === [] || count($tutores) > self::MAXIMO_TUTORES) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.sin_tutores'));
        }
        $domicilio = self::leerDomicilio(is_array($datos['domicilio'] ?? null) ? $datos['domicilio'] : []);

        $educando->guardar($db);
        $cuentas = [];
        $vinculadas = [];
        $usados = [];
        foreach ($tutores as $tutor) {
            $relacion = self::limpiar($tutor['relacion'] ?? '') ?: null;
            if ($relacion !== null && !in_array($relacion, Usuario::RELACIONES, true)) {
                throw new InvalidArgumentException(texto('errores.tablas.relacion_no_valida'));
            }
            $existentes = self::cuentasDe($db, $tutor);
            // Dos tutores de la misma ficha con el mismo email, teléfono o DNI.
            if (array_intersect(array_column($existentes, 'id'), $usados)) {
                throw new InvalidArgumentException(texto('errores.alta_ficha.tutores_repetidos'));
            }
            if ($existentes !== []) {
                // Solo se vincula una cuenta que coincida con la ficha, y elegida por quien revisa.
                $elegida = array_values(array_filter(
                    $existentes,
                    fn(array $cuenta) => $cuenta['id'] === (int) ($tutor['id_usuario'] ?? 0)
                ))[0] ?? null;
                if ($elegida === null) {
                    throw new InvalidArgumentException(texto('errores.alta_ficha.cuenta_existe', [
                        'nombre' => $existentes[0]['nombre'],
                    ]));
                }
                $id = $elegida['id'];
                $vinculadas[] = $elegida['nombre'];
            } else {
                [$usuario, $contrasena] = self::crearCuenta($db, $tutor, !empty($tutor['mismo_domicilio']) ? $domicilio : []);
                $id = (int) $usuario->id;
                $cuentas[] = ['nombre' => $usuario->nombreCompleto(), 'email' => $usuario->email, 'contrasena' => $contrasena];
            }
            $usados[] = $id;
            // Se añade a los educandos que ya tenga (Usuario::asignarEducandos los sustituiría).
            $db->prepare(
                'INSERT INTO usuarios_educandos (id_usuario, id_educando, relacion) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE relacion = COALESCE(VALUES(relacion), relacion)'
            )->execute([$id, $educando->id, $relacion]);
        }
        PermisoEducando::guardar($db, (int) $educando->id, self::DOCUMENTO, $permisos, $usuarioId);
        return ['educando' => $educando, 'cuentas' => $cuentas, 'vinculadas' => $vinculadas];
    }

    private static function prepararEducando(PDO $db, array $datos): Educando
    {
        $recibido = is_array($datos['educando'] ?? null) ? $datos['educando'] : [];
        $nombre = self::obligatorio($recibido, 'nombre', 100);
        $apellidos = self::obligatorio($recibido, 'apellidos', 150);
        $dni = self::normalizarDni(self::limpiar($recibido['DNI'] ?? ''));
        // Como en el formulario, no se exige el formato: un menor puede llevar otro documento.
        if (!preg_match('/^[0-9A-Z]{1,9}$/', $dni)) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.dni_educando'));
        }
        $naz = self::leerFecha(self::limpiar($recibido['naz'] ?? ''));
        if ($naz === null || $naz > date('Y-m-d')) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.nacimiento'));
        }
        $educando = self::educandoConDni($db, $dni);
        if ($educando !== null && ($educando->estaActivo() || empty($datos['reactivar']))) {
            throw new InvalidArgumentException(texto(
                $educando->estaActivo() ? 'errores.alta_ficha.educando_existe' : 'errores.alta_ficha.educando_baja',
                ['nombre' => trim($educando->nombre . ' ' . $educando->apellidos)]
            ));
        }
        $educando ??= new Educando();
        return $educando->rellenar([
            'nombre' => $nombre, 'apellidos' => $apellidos, 'DNI' => $dni, 'naz' => $naz, 'fecha_baja' => null,
        ]);
    }

    private static function leerDomicilio(array $recibido): array
    {
        $domicilio = [];
        foreach (self::DOMICILIO as $campo => $maximo) {
            $valor = self::limpiar($recibido[$campo] ?? '');
            if (iconv_strlen($valor, 'UTF-8') > $maximo) {
                throw new InvalidArgumentException(texto('errores.alta_ficha.campo_largo', ['campo' => texto('campos.' . $campo)]));
            }
            $domicilio[$campo] = $valor === '' ? null : $valor;
        }
        $codigoPostal = self::limpiar($recibido['codigo_postal'] ?? '');
        if ($codigoPostal !== '' && !preg_match('/^[0-9]{5}$/', $codigoPostal)) {
            throw new InvalidArgumentException(texto('errores.tablas.codigo_postal'));
        }
        return $domicilio + ['codigo_postal' => $codigoPostal === '' ? null : $codigoPostal];
    }

    // Cuenta nueva: siempre con el cargo «tutor» y una contraseña provisional (E-52).
    private static function crearCuenta(PDO $db, array $tutor, array $domicilio): array
    {
        $email = self::obligatorio($tutor, 'email', 254);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.email', ['email' => $email]));
        }
        $telefono = self::normalizarTelefono(self::obligatorio($tutor, 'telefono', 30));
        if (!preg_match('/^\+?[0-9]{6,19}$/', $telefono)) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.telefono'));
        }
        $dni = self::normalizarDni(self::limpiar($tutor['DNI'] ?? ''));
        if ($dni !== '' && !preg_match('/^([0-9]{8}|[XYZ][0-9]{7})[A-Z]$/', $dni)) {
            throw new InvalidArgumentException(texto('errores.tablas.dni_no_valido'));
        }
        $contrasena = self::generarContrasena();
        $usuario = (new Usuario())->rellenar([
            'nombre' => self::obligatorio($tutor, 'nombre', 100),
            'apellidos' => self::obligatorio($tutor, 'apellidos', 150),
            'email' => $email,
            'telefono' => $telefono,
            'DNI' => $dni === '' ? null : $dni,
            'contraseña' => cifrarContrasena($contrasena),
        ] + $domicilio);
        $usuario->guardar($db);
        $usuario->asignarCargos($db, ['tutor']);
        ContrasenaUsuario::marcarProvisional($db, (int) $usuario->id);
        return [$usuario, $contrasena];
    }

    private static function obligatorio(array $datos, string $campo, int $maximo): string
    {
        $valor = self::limpiar($datos[$campo] ?? '');
        if ($valor === '') {
            throw new InvalidArgumentException(texto('errores.alta_ficha.campo_vacio', ['campo' => texto('campos.' . $campo)]));
        }
        if (iconv_strlen($valor, 'UTF-8') > $maximo) {
            throw new InvalidArgumentException(texto('errores.alta_ficha.campo_largo', ['campo' => texto('campos.' . $campo)]));
        }
        return $valor;
    }

    // Letras y números que no se confunden al copiarlos (sin 0, O, 1, l, i), en grupos de cuatro.
    private static function generarContrasena(): string
    {
        $letras = 'abcdefghjkmnpqrstuvwxyz';
        $numeros = '23456789';
        $contrasena = '';
        do {
            $grupo = '';
            for ($i = 0; $i < 3; $i++) {
                $grupo .= $letras[random_int(0, strlen($letras) - 1)];
            }
            $contrasena .= ($contrasena === '' ? '' : '-') . $grupo . $numeros[random_int(0, strlen($numeros) - 1)];
        } while (strlen($contrasena) < max(14, longitudMinimaContrasena()));
        return $contrasena;
    }
}
