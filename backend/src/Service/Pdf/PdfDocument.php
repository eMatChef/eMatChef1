<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/** Ein PDF-Dokument vor der Erzeugung: fertiges HTML (UTF-8), Papier und Ausrichtung. Kein HTML aus Benutzereingaben ohne Escaping. */
final class PdfDocument
{
    public function __construct(
        public readonly string $html,
        public readonly string $title = '',
        public readonly string $paper = 'A4',
        public readonly string $orientation = 'portrait',
        /** Diagonaler Schriftzug auf jeder Seite (zum Beispiel «Zwischenstand»); null = keiner. */
        public readonly ?string $watermark = null,
    ) {
    }
}
