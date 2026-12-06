<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Gemeinsame Erzeugung aller HTML-basierten PDFs (Etiketten, Anhänge, Berichte): Dompdf mit abgeschaltetem Fernzugriff (keine
 * Bilder oder Stylesheets aus dem Netz) und der eingebetteten Schrift DejaVu Sans. Das Ziel (Ansicht, Download, Druck, Mail-Anhang)
 * ist Sache des Aufrufers ({@see PdfResponseFactory}); die Erzeugung ist immer dieselbe.
 */
class PdfRenderer
{
    public function render(PdfDocument $document): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($document->html, 'UTF-8');
        $dompdf->setPaper($document->paper, $document->orientation);
        $dompdf->render();
        if ($document->watermark !== null && trim($document->watermark) !== '') {
            self::stampWatermark($dompdf, trim($document->watermark));
        }

        return $dompdf->output();
    }

    /** Schreibt den Schriftzug diagonal, blass und in der Seitenmitte auf jede Seite (zentral für alle Berichte). */
    private static function stampWatermark(Dompdf $dompdf, string $text): void
    {
        $dompdf->getCanvas()->page_script(static function (int $pageNumber, int $pageCount, $canvas, $fontMetrics) use ($text): void {
            $font = $fontMetrics->getFont('DejaVu Sans', 'bold');
            $size = 72.0;
            $width = $fontMetrics->getTextWidth($text, $font, $size);
            $cx = $canvas->get_width() / 2;
            $cy = $canvas->get_height() / 2;
            $canvas->save();
            $canvas->set_opacity(0.14);
            $canvas->rotate(-45, $cx, $cy);
            $canvas->text($cx - $width / 2, $cy, $text, $font, $size, [0.45, 0.45, 0.45]);
            $canvas->restore();
        });
    }
}
