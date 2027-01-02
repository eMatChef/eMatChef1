<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Service\Pdf\PdfPage;
use App\Service\Public\PublicCodeFormat;

/** Gemeinsame Teile der A4-Blätter (Packliste, Auftragsblatt, Inhaltsliste): Kopfangaben mit QR oben rechts, Kästchen, Unterschriften. */
final class PrintSheet
{
    public const BOX = '<div class="box"></div>';

    public const CSS = '.sheet-head td{border:0;padding:0;}.sheet-head .qr{width:32mm;text-align:center;font-size:7px;}'
        . '.sheet-head .qr img{width:30mm;height:30mm;}'
        . '.facts{margin:0;}.facts td{padding:2px 6px 2px 0;}.facts td.label{width:32mm;color:#6b7280;}'
        . 'tr{page-break-inside:avoid;}.check{width:14mm;text-align:center;}.qty{width:12mm;text-align:right;}'
        . '.box{width:3.6mm;height:3.6mm;border:0.3mm solid #111827;margin:0 auto;}'
        . '.sign{page-break-inside:avoid;margin-top:3mm;}.sign td{border:0;padding:0 8mm 0 0;width:50%;}'
        . '.line{border-bottom:0.3mm solid #111827;height:8mm;}';

    /** @param array<string, string> $facts Beschriftung => Wert (unmaskiert); leere Werte entfallen */
    public static function head(array $facts, ?string $publicCode, ?string $url): string
    {
        $rows = '';
        foreach ($facts as $label => $value) {
            if (trim($value) !== '') {
                $rows .= '<tr><td class="label">' . PdfPage::e($label) . '</td><td>' . nl2br(PdfPage::e($value)) . '</td></tr>';
            }
        }
        $qr = $publicCode === null || $url === null ? '' : '<td class="qr"><img src="' . MaterialQrPdfService::qrDataUri($url) . '" alt="QR"><br>'
            . PdfPage::e(PublicCodeFormat::formatForPrint($publicCode)) . '</td>';

        return '<table class="sheet-head"><tr><td><table class="facts">' . $rows . '</table></td>' . $qr . '</tr></table>';
    }

    /** @param list<string> $labels */
    public static function signatures(array $labels): string
    {
        $cells = array_map(static fn (string $label): string => '<td><div class="line"></div>' . PdfPage::e($label) . '</td>', $labels);

        return '<table class="sign"><tr>' . implode('', $cells) . '</tr></table>';
    }

    /** Gespeichert und gerechnet wird in UTC; auf dem Papier steht wie in der App die Ortszeit. */
    public static function local(\DateTimeInterface $date): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($date)->setTimezone(new \DateTimeZone('Europe/Zurich'));
    }
}
