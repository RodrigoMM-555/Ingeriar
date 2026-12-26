<?php

// Configuración del grupo (E-55): la que se guarda en Configuración (nombre, colores, logo,
// plazos, contraseñas…).
//
// - Lo guardado está en storage/configuracion/config.json: fuera del código y del repositorio
//   (.gitignore), y entra en las copias de seguridad con el resto de storage/.
// - server/data/config.php son los valores de fábrica. Está en el repositorio y la aplicación
//   no lo modifica. Si no hay nada guardado, o a lo guardado le falta una clave, se usa el de
//   fábrica.
// - Se lee y se guarda solo aquí, con la misma técnica que AlmacenJson (E-04): el guardado
//   escribe un fichero temporal y lo renombra (un corte a mitad nunca deja el JSON a medias) y
//   se hace con un bloqueo exclusivo (flock), para que dos guardados a la vez no se pisen.
// - No se usa la clase AlmacenJson porque sus errores llaman a texto(), y texto() lee el idioma
//   del grupo, que está aquí: con el bloqueo puesto, el proceso se esperaría a sí mismo.
//   Por eso aquí nada llama a texto() y leer no bloquea: como el guardado renombra, quien lee
//   ve el fichero viejo o el nuevo, siempre entero.

const RUTA_CONFIGURACION_FABRICA = __DIR__ . '/config.php';
const CARPETA_CONFIGURACION = __DIR__ . '/../../storage/configuracion';

// Valores de fábrica (server/data/config.php, JSON aunque termine en .php).
function configuracionFabrica(): array
{
    static $fabrica = null;
    if ($fabrica === null) {
        $datos = json_decode((string) @file_get_contents(RUTA_CONFIGURACION_FABRICA), true);
        $fabrica = is_array($datos) ? $datos : [];
    }
    return $fabrica;
}

// Lo guardado en $carpeta/config.json: [] si no hay nada y null si está dañado.
function configuracionGuardada(string $carpeta = CARPETA_CONFIGURACION): ?array
{
    $ruta = $carpeta . '/config.json';
    if (!is_file($ruta)) {
        return [];
    }
    $datos = json_decode((string) @file_get_contents($ruta), true);
    return is_array($datos) ? $datos : null;
}

// Configuración del grupo: lo guardado y, para cada clave que falte, el valor de fábrica. Se lee
// cada vez (es un fichero pequeño), así un proceso largo, como el cron o las pruebas, ve lo que
// se guarde mientras tanto. Si el fichero guardado está dañado, se usan los valores de fábrica
// para que la aplicación y el acceso sigan funcionando; guardar, en cambio, no lo sobrescribe.
function leerConfiguracion(): array
{
    return (configuracionGuardada() ?? []) + configuracionFabrica();
}

// Guarda las claves de $cambios sobre lo guardado en ese momento, con el bloqueo exclusivo: si dos
// personas guardan apartados distintos a la vez, no se pisan. Solo se escriben las claves que
// alguien ha cambiado alguna vez; el resto sigue saliendo de los valores de fábrica. Con
// $reemplazar, $cambios sustituye todo lo guardado (la migración de E-55). Devuelve false si no se
// ha podido guardar o si lo guardado está dañado (no se toca).
function guardarConfiguracion(array $cambios, string $carpeta = CARPETA_CONFIGURACION, bool $reemplazar = false): bool
{
    if (!is_dir($carpeta) && !@mkdir($carpeta, 0770, true)) {
        return false;
    }
    $bloqueo = @fopen($carpeta . '/.bloqueo', 'c');
    if ($bloqueo === false) {
        return false;
    }
    try {
        if (!flock($bloqueo, LOCK_EX)) {
            return false;
        }
        $guardada = $reemplazar ? [] : configuracionGuardada($carpeta);
        if ($guardada === null) {
            return false;
        }
        $json = json_encode(array_replace($guardada, $cambios), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        $ruta = $carpeta . '/config.json';
        $temporal = $ruta . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if ($json === false || @file_put_contents($temporal, $json) === false || !@rename($temporal, $ruta)) {
            if (is_file($temporal)) {
                unlink($temporal);
            }
            return false;
        }
        return true;
    } finally {
        flock($bloqueo, LOCK_UN);
        fclose($bloqueo);
    }
}
