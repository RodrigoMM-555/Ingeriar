<?php

// Icono de la aplicación instalable (E-19), en PHP puro (sin la extensión gd).
//
// Dibujo: fondo con el color corporativo, un círculo blanco y, dentro, la pañoleta del grupo
// (un triángulo con la punta hacia abajo, con las franjas diagonales de sus colores, el cuello
// enrollado y el nudo con el color secundario). Los colores salen de Configuración: si se
// cambian, el icono cambia. Todo cabe en la «zona segura» de los iconos adaptables de Android
// (círculo del 80 % central), así el sistema puede recortarlo en círculo o en cuadrado.
//
// Generar un icono de 512 px cuesta casi medio segundo: se guarda en
// storage/configuracion/iconos/ con una huella de los colores y se reutiliza.
class IconoAplicacion
{
    public const TAMANOS = [180, 192, 512];

    // Muestras por lado de cada píxel (4 por píxel): suaviza los bordes.
    private const MUESTRAS = 2;

    private array $fondo;
    private array $nudo;
    private array $franjas;
    private array $cuello;

    public function __construct(array $configuracion)
    {
        $this->fondo = self::color($configuracion['color'] ?? '', [139, 0, 0]);
        $this->nudo = self::color($configuracion['color_secundario'] ?? '', [0, 0, 0]);
        $colores = array_values(array_filter((array) ($configuracion['colores_panoleta'] ?? []), 'is_string'));
        $this->franjas = array_map(fn(string $color) => self::color($color, [211, 47, 47]),
            $colores ?: ['#d32f2f', '#bbdefb']);
        // El cuello enrollado es la primera franja algo más oscura.
        $this->cuello = self::mezclar($this->franjas[0], [0, 0, 0], 0.25);
    }

    // PNG del tamaño pedido, desde la carpeta de iconos si ya estaba generado.
    public function png(int $tamano, string $carpeta): string
    {
        $huella = substr(hash('sha256', json_encode([$this->fondo, $this->nudo, $this->franjas])), 0, 12);
        $ruta = "{$carpeta}/icono-{$tamano}-{$huella}.png";
        if (is_file($ruta)) {
            return (string) file_get_contents($ruta);
        }
        $png = $this->dibujar($tamano);
        if (is_dir($carpeta) || @mkdir($carpeta, 0775, true)) {
            // Los de colores anteriores ya no se usan.
            foreach (glob("{$carpeta}/icono-{$tamano}-*.png") ?: [] as $antiguo) {
                @unlink($antiguo);
            }
            @file_put_contents($ruta, $png);
        }
        return $png;
    }

    public function dibujar(int $tamano): string
    {
        $datos = '';
        $paso = 1 / self::MUESTRAS;
        $muestras = self::MUESTRAS * self::MUESTRAS;
        for ($y = 0; $y < $tamano; $y++) {
            $datos .= "\x00";
            for ($x = 0; $x < $tamano; $x++) {
                $suma = [0, 0, 0];
                for ($sy = 0; $sy < self::MUESTRAS; $sy++) {
                    for ($sx = 0; $sx < self::MUESTRAS; $sx++) {
                        $color = $this->colorEn(($x + ($sx + 0.5) * $paso) / $tamano, ($y + ($sy + 0.5) * $paso) / $tamano);
                        $suma[0] += $color[0];
                        $suma[1] += $color[1];
                        $suma[2] += $color[2];
                    }
                }
                $datos .= chr(intdiv($suma[0], $muestras)) . chr(intdiv($suma[1], $muestras)) . chr(intdiv($suma[2], $muestras));
            }
        }
        $trozo = static fn(string $tipo, string $contenido): string =>
            pack('N', strlen($contenido)) . $tipo . $contenido . pack('N', crc32($tipo . $contenido));
        return "\x89PNG\r\n\x1a\n"
            . $trozo('IHDR', pack('NNCCCCC', $tamano, $tamano, 8, 2, 0, 0, 0))
            . $trozo('IDAT', gzcompress($datos, 9))
            . $trozo('IEND', '');
    }

    // Color del dibujo en un punto (u, v) entre 0 y 1, de arriba abajo por capas.
    private function colorEn(float $u, float $v): array
    {
        // Nudo (pasador) donde se cruzan las dos puntas.
        if (($u - 0.5) ** 2 + ($v - 0.53) ** 2 <= 0.045 ** 2) {
            return $this->nudo;
        }
        // Cuello enrollado: una banda a lo largo del lado de arriba.
        if ($v >= 0.3 && $v <= 0.36 && $u >= 0.235 && $u <= 0.765) {
            return $this->cuello;
        }
        // Pañoleta: triángulo con la punta hacia abajo y franjas diagonales a 45°.
        if (self::dentroDelTriangulo($u, $v, [0.25, 0.33], [0.75, 0.33], [0.5, 0.78])) {
            $franja = (int) floor(($u + $v) / 0.07);
            return $this->franjas[$franja % count($this->franjas)];
        }
        if (($u - 0.5) ** 2 + ($v - 0.5) ** 2 <= 0.38 ** 2) {
            return [255, 255, 255];
        }
        return $this->fondo;
    }

    private static function dentroDelTriangulo(float $u, float $v, array $a, array $b, array $c): bool
    {
        $lado = static fn(array $p, array $q): float => ($u - $q[0]) * ($p[1] - $q[1]) - ($p[0] - $q[0]) * ($v - $q[1]);
        $d1 = $lado($a, $b);
        $d2 = $lado($b, $c);
        $d3 = $lado($c, $a);
        return !((($d1 < 0) || ($d2 < 0) || ($d3 < 0)) && (($d1 > 0) || ($d2 > 0) || ($d3 > 0)));
    }

    // «#rrggbb» → [r, g, b]; si no es válido, el color por defecto.
    public static function color(string $hex, array $porDefecto): array
    {
        if (!preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', trim($hex), $partes)) {
            return $porDefecto;
        }
        return [hexdec($partes[1]), hexdec($partes[2]), hexdec($partes[3])];
    }

    private static function mezclar(array $a, array $b, float $t): array
    {
        return array_map(fn(int $i) => (int) round($a[$i] + ($b[$i] - $a[$i]) * $t), [0, 1, 2]);
    }
}
