<?php

// Hoja de una reunión en PDF: su acta (E-67) o sus puntos (E-77), con la librería FPDF (Composer, vendor/), que tiene que
// estar cargada. Solo dibuja lo que
// recibe: qué puede salir en cada versión lo decide ServicioReuniones.
//
// FPDF escribe en windows-1252: tiene las letras del castellano, el valenciano y el inglés. Lo que no
// exista ahí se cambia por lo más parecido, y los emoticonos se quitan.
class ActaPdf extends FPDF
{
    private const MARGEN = 18;
    // E-68: el título de cada punto, como en la aplicación: azul para todos y morado si es pedagógico. Un
    // poco más oscuros, para que se lean bien en papel.
    private const COLOR_PUNTO = [3, 105, 161];
    private const COLOR_PEDAGOGICO = [126, 34, 206];

    // $acta: grupo, titulo, aviso (o null), datos [[nombre, valor]], tareas [[texto, detalle, nota]] y
    // apartados [[nombre, puntos [[titulo, detalle, bloques [[nombre, texto]], pedagogico]]]]. Devuelve el PDF.
    public static function crear(array $acta): string
    {
        $pdf = new self();
        $pdf->SetTitle($acta['titulo'], true);
        $pdf->SetMargins(self::MARGEN, self::MARGEN, self::MARGEN);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->parrafo($acta['grupo'], 10, '', [90, 90, 90]);
        $pdf->parrafo($acta['titulo'], 18, 'B');
        if ($acta['aviso'] !== null) {
            $pdf->parrafo($acta['aviso'], 10, 'B', [150, 0, 0]);
        }
        $pdf->Ln(2);
        foreach ($acta['datos'] as [$nombre, $valor]) {
            $pdf->parrafo($nombre . ': ' . $valor, 11);
        }
        if ($acta['tareas']) {
            $pdf->seccion(texto('reuniones.pdf_tareas'));
            foreach ($acta['tareas'] as [$texto, $detalle, $nota]) {
                $pdf->tarea($texto, $detalle, $nota);
            }
        }
        foreach ($acta['apartados'] as [$nombre, $puntos]) {
            $pdf->seccion($nombre);
            foreach ($puntos as [$titulo, $detalle, $bloques, $pedagogico]) {
                $pdf->sitioPara(24);
                $pdf->parrafo($titulo, 12, 'B', $pedagogico ? self::COLOR_PEDAGOGICO : self::COLOR_PUNTO);
                $pdf->parrafo($detalle, 9, '', [90, 90, 90]);
                foreach ($bloques as [$rotulo, $texto]) {
                    if ($rotulo !== null) {
                        $pdf->sitioPara(14);
                        $pdf->Ln(1);
                        $pdf->parrafo($rotulo, 9, 'B', [90, 90, 90]);
                    }
                    $pdf->parrafo($texto, 11);
                }
                $pdf->Ln(4);
            }
        }
        return $pdf->Output('S');
    }

    public function Footer(): void
    {
        $this->SetY(-14);
        $this->SetFont('Helvetica', '', 9);
        $this->SetTextColor(90, 90, 90);
        $this->Cell(0, 6, $this->PageNo() . ' / {nb}', 0, 0, 'C');
    }

    private static function convertir(string $texto): string
    {
        $texto = (string) preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{FE0F}\x{200D}]/u', '', $texto);
        $texto = str_replace(["\r", "\t"], ['', '    '], $texto);
        $convertido = @iconv('UTF-8', 'windows-1252//TRANSLIT', $texto);
        if ($convertido !== false) {
            return $convertido;
        }
        // Algún carácter no se puede cambiar por nada: letra a letra, para no perder el resto.
        return implode('', array_map(function (string $letra): string {
            $convertida = @iconv('UTF-8', 'windows-1252//TRANSLIT', $letra);
            return $convertida === false ? '?' : $convertida;
        }, preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    private function parrafo(string $texto, float $tamano, string $estilo = '', array $color = [0, 0, 0]): void
    {
        $this->SetFont('Helvetica', $estilo, $tamano);
        $this->SetTextColor(...$color);
        $this->MultiCell(0, $tamano * 0.5, self::convertir($texto), 0, 'L');
    }

    // Que un título no se quede solo al final de la página.
    private function sitioPara(float $alto): void
    {
        if ($this->GetY() + $alto > $this->PageBreakTrigger) {
            $this->AddPage();
        }
    }

    private function seccion(string $nombre): void
    {
        $this->sitioPara(34);
        $this->Ln(5);
        $this->parrafo($nombre, 14, 'B');
        $this->SetDrawColor(180, 180, 180);
        $this->Line(self::MARGEN, $this->GetY() + 1, $this->GetPageWidth() - self::MARGEN, $this->GetY() + 1);
        $this->Ln(4);
    }

    private function tarea(string $texto, string $detalle, ?string $nota): void
    {
        $this->sitioPara(14);
        $this->parrafo('- ' . $texto, 11);
        $this->parrafo($detalle, 9, '', [90, 90, 90]);
        if ($nota !== null) {
            $this->parrafo($nota, 10);
        }
        $this->Ln(2);
    }
}
