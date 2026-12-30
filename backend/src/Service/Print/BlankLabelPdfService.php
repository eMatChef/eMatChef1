<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfRenderer;
use App\Service\Public\PublicCodeFormat;
use App\Service\Public\PublicCodeService;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;

/** Etiketten auf Vorrat als PDF in Etikettengrösse, eine pro Seite: QR, Code, eMatChef; ohne Material und Department. */
final class BlankLabelPdfService
{
    /** Breite × Höhe in mm. */
    public const SIZES = ['50x25' => [50, 25], '76x25' => [76, 25]];

    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly PublicCodeService $publicCodes,
    ) {
    }

    /** @param list<string> $codes */
    public function render(array $codes, string $size): string
    {
        return $this->renderer->render(new PdfDocument($this->buildHtml($codes, $size), 'Etiketten'));
    }

    /** @param list<string> $codes */
    public function buildHtml(array $codes, string $size): string
    {
        [$width, $height] = self::SIZES[$size] ?? throw new \InvalidArgumentException('Unbekannte Etikettengrösse: ' . $size);
        $labels = '';
        foreach ($codes as $code) {
            [$first, $second] = explode('-', PublicCodeFormat::formatForPrint($code));
            $labels .= '<div class="label"><img class="qr" src="' . $this->qr($code) . '" alt="" />'
                . '<div class="text"><div class="brand">eMatChef</div><div class="code">' . $first . '-<br />' . $second . '</div></div></div>';
        }

        // QR 20 mm mit 2.5 mm Rand: mehr als die 4 Module Ruhezone, die ein QR braucht.
        return '<!DOCTYPE html><html><head><meta charset="utf-8" /><style>'
            . "@page { size: {$width}mm {$height}mm; margin: 0; }"
            . 'body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #000; }'
            . ".label { position: relative; width: {$width}mm; height: " . ($height - 1) . 'mm; overflow: hidden; page-break-after: always; }'
            . '.label:last-child { page-break-after: auto; }'
            . '.qr { position: absolute; left: 2.5mm; top: 2.5mm; width: 20mm; height: 20mm; }'
            . '.text { position: absolute; left: 25.5mm; top: 6mm; }'
            . '.brand { font-size: 9pt; font-weight: bold; }'
            . '.code { margin-top: 1.5mm; font-family: DejaVu Sans Mono, monospace; font-size: 9pt; line-height: 1.2; }'
            . '</style></head><body>' . $labels . '</body></html>';
    }

    private function qr(string $code): string
    {
        // SVG: im Druck scharf und bei grossen Blöcken rund fünfmal schneller als PNG.
        return (new Builder())->build(
            writer: new SvgWriter(),
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $this->publicCodes->buildQrUrl($code),
            size: 370,
            margin: 0,
            errorCorrectionLevel: MaterialQrPdfService::ERROR_CORRECTION,
        )->getDataUri();
    }
}
