<?php

namespace App\Services\Soporte;

/** Documento interno de una página con fuente PDF estándar y texto literal escapado. */
final class PdfConstancia
{
    public static function generar(array $datos): string
    {
        $contenido = "BT /F1 24 Tf 48 782 Td (Constancia interna de Aula Verde) Tj ET\n";
        $vertical = 735;
        foreach ([...$datos, 'Documento interno de capacitación virtual. Sin reconocimiento oficial.'] as $dato) {
            $texto = preg_replace('/\s+/u', ' ', $dato);
            $texto = iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);
            foreach (explode("\n", wordwrap($texto, 67, "\n", true)) as $linea) {
                $literal = strtr($linea, ["\\" => "\\\\", '(' => '\\(', ')' => '\\)']);
                $contenido .= "BT /F1 12 Tf 48 $vertical Td ($literal) Tj ET\n";
                $vertical -= 18;
            }
            $vertical -= 8;
        }
        $objetos = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($contenido)." >>\nstream\n".$contenido.'endstream',
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $tabla = "0000000000 65535 f \n";
        foreach ($objetos as $indice => $objeto) {
            $tabla .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= ($indice + 1)." 0 obj\n".$objeto."\nendobj\n";
        }

        return $pdf."xref\n0 6\n".$tabla."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";
    }
}
