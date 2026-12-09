<?php

function rondaActual(?DateTimeImmutable $fecha = null): string
{
    $fecha ??= new DateTimeImmutable('now');
    $ano = (int) $fecha->format('Y');
    $mes = (int) $fecha->format('n');
    $inicio = $mes >= 9 ? $ano : $ano - 1;

    return sprintf('%02d-%02d', $inicio % 100, ($inicio + 1) % 100);
}

function seccionDeEducando(?string $nacimiento, ?DateTimeImmutable $fecha = null): ?string
{
    if (!$nacimiento) {
        return null;
    }

    try {
        $fechaNacimiento = new DateTimeImmutable($nacimiento);
        $fecha ??= new DateTimeImmutable('now');
        $inicioRonda = new DateTimeImmutable(
            (int) $fecha->format('Y') . '-09-01'
        );
        if ($fecha < $inicioRonda) {
            $inicioRonda = $inicioRonda->modify('-1 year');
        }
        $edad = (int) $fechaNacimiento->diff($inicioRonda)->y;
    } catch (Exception) {
        return null;
    }

    return match (true) {
        $edad >= 5 && $edad <= 6 => 'colonia',
        $edad >= 7 && $edad <= 9 => 'manada',
        $edad >= 10 && $edad <= 12 => 'tropa',
        $edad >= 13 && $edad <= 15 => 'posta',
        $edad >= 16 && $edad <= 19 => 'rutas',
        default => null,
    };
}

function seccionDeEducandoConCatalogo(
    ?string $nacimiento,
    array $secciones,
    ?DateTimeImmutable $fecha = null
): ?string {
    if (!$nacimiento) {
        return null;
    }
    try {
        $fechaNacimiento = new DateTimeImmutable($nacimiento);
        $fecha ??= new DateTimeImmutable('now');
        $inicioRonda = new DateTimeImmutable(
            (int) $fecha->format('Y') . '-09-01'
        );
        if ($fecha < $inicioRonda) {
            $inicioRonda = $inicioRonda->modify('-1 year');
        }
        $edad = (int) $fechaNacimiento->diff($inicioRonda)->y;
    } catch (Exception) {
        return null;
    }
    foreach ($secciones as $seccion) {
        if ($seccion['edad_minima'] !== null
            && $seccion['edad_maxima'] !== null
            && $edad >= (int) $seccion['edad_minima']
            && $edad <= (int) $seccion['edad_maxima']) {
            return $seccion['codigo'];
        }
    }
    return null;
}

// E-24: años cumplidos en una fecha (hoy si no se indica). Cambia justo el día del
// cumpleaños; quien nace el 29 de febrero los cumple el 1 de marzo en años no bisiestos.
function edadEnFecha(?string $nacimiento, ?DateTimeImmutable $fecha = null): ?int
{
    if (!$nacimiento) {
        return null;
    }
    try {
        $fechaNacimiento = new DateTimeImmutable($nacimiento);
    } catch (Exception) {
        return null;
    }
    $fecha ??= new DateTimeImmutable('today');
    if ($fechaNacimiento > $fecha) {
        return null;
    }
    return (int) $fechaNacimiento->diff($fecha)->y;
}

function nombreCarpetaEducando(int $id, string $nombre, string $apellidos): string
{
    $texto = $id . '-' . $nombre . '-' . $apellidos;
    $texto = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto) ?: $texto;
    $texto = strtolower($texto);
    $texto = preg_replace('/[^a-z0-9]+/', '-', $texto);

    return trim((string) $texto, '-') ?: (string) $id;
}
