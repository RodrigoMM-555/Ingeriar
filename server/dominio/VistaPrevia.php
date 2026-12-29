<?php

// Vistas previas de los documentos entregados (E-101): la imagen, o la primera página del PDF.
class VistaPrevia
{
    // ¿Se puede enseñar en miniatura? Un Word no.
    public static function disponible(?string $archivo): bool
    {
        return in_array(strtolower(pathinfo((string) $archivo, PATHINFO_EXTENSION)), ['pdf', 'jpg', 'jpeg', 'png'], true);
    }

    // La ficha sanitaria nunca: los datos de salud no se muestran en la aplicación (decisión del usuario, E-88).
    public static function deFicha(string $codigo, ?string $archivo): bool
    {
        return !str_contains($codigo, 'sanitaria') && self::disponible($archivo);
    }

    // PNG de la primera página de un PDF, o null si no se puede (no está pdftoppm o el archivo está mal).
    public static function primeraPagina(string $ruta): ?string
    {
        $proceso = @proc_open(
            ['pdftoppm', '-f', '1', '-l', '1', '-png', '-singlefile', '-scale-to', '500', $ruta],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $tuberias
        );
        if (!is_resource($proceso)) {
            return null;
        }
        $imagen = (string) stream_get_contents($tuberias[1]);
        fclose($tuberias[1]);
        return proc_close($proceso) === 0 && str_starts_with($imagen, "\x89PNG") ? $imagen : null;
    }
}
