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

        return $dompdf->output();
    }
}
