<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/**
 * Gemeinsamer Rahmen für Berichte: Kopf (Titel, Untertitel), Fuss (Erstellt am, Seitenzahl) und Grundstil. Der Inhalt (`$bodyHtml`) muss
 * bereits maskiert sein ({@see self::e()}). Bestehende Dienste mit eigenem Layout (Etiketten, Anhänge) nutzen den Rahmen nicht.
 */
final class PdfPage
{
    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function wrap(string $title, string $bodyHtml, string $subtitle = '', ?\DateTimeInterface $generatedAt = null, string $extraCss = ''): string
    {
        $date = ($generatedAt ?? new \DateTimeImmutable())->format('d.m.Y H:i');
        $subtitleHtml = $subtitle === '' ? '' : '<div class="sub">' . self::e($subtitle) . '</div>';

        return '<html><head><meta charset="UTF-8"><style>'
            . '@page{margin:70px 40px 55px 40px;}'
            . 'body{font-family:DejaVu Sans,sans-serif;font-size:10.5px;color:#111827;}'
            . '.head{position:fixed;top:-55px;left:0;right:0;border-bottom:1px solid #d1d5db;padding-bottom:4px;}'
            . '.head h1{font-size:15px;margin:0;}.head .sub{font-size:10px;color:#6b7280;}'
            . '.foot{position:fixed;bottom:-40px;left:0;right:0;font-size:9px;color:#6b7280;border-top:1px solid #e5e7eb;padding-top:3px;}'
            . '.foot .page:after{content:counter(page);}'
            . 'table{width:100%;border-collapse:collapse;margin:8px 0;}'
            . 'th{text-align:left;background:#f1f5f9;padding:5px 6px;font-size:9.5px;}td{padding:5px 6px;border-bottom:1px solid #e5e7eb;vertical-align:top;}'
            . '.right{text-align:right;}.muted{color:#6b7280;}h2{font-size:12.5px;margin:14px 0 4px;}'
            . $extraCss
            . '</style></head><body>'
            . '<div class="head"><h1>' . self::e($title) . '</h1>' . $subtitleHtml . '</div>'
            . '<div class="foot">Erstellt am ' . self::e($date) . ' · eMatChef · Seite <span class="page"></span></div>'
            . $bodyHtml
            . '</body></html>';
    }
}
