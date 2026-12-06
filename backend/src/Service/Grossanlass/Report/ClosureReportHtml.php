<?php

declare(strict_types=1);

namespace App\Service\Grossanlass\Report;

use App\Service\Pdf\PdfPage;

/** HTML-Bausteine der Berichte (Tabellen, Beträge). Alle Texte werden maskiert. */
final class ClosureReportHtml
{
    public static function chf(mixed $value): string
    {
        return number_format((float) $value, 2, '.', "'");
    }

    /**
     * @param list<string> $head
     * @param list<list<string>> $rows bereits maskierte Zellen
     * @param list<int> $rightCols
     */
    public static function table(array $head, array $rows, array $rightCols = []): string
    {
        $cell = static fn (string $tag, int $i, string $html): string => '<' . $tag . (in_array($i, $rightCols, true) ? ' class="right"' : '') . '>' . $html . '</' . $tag . '>';
        $out = '<table><tr>';
        foreach ($head as $i => $h) {
            $out .= $cell('th', $i, PdfPage::e($h));
        }
        $out .= '</tr>';
        foreach ($rows as $row) {
            $out .= '<tr>';
            foreach ($row as $i => $html) {
                $out .= $cell('td', $i, $html);
            }
            $out .= '</tr>';
        }
        if ($rows === []) {
            $out .= '<tr><td colspan="' . count($head) . '" class="muted">–</td></tr>';
        }

        return $out . '</table>';
    }

    /** @param array<string, mixed> $s */
    public static function summaryHtml(array $s): string
    {
        $e = PdfPage::e(...);
        $html = '<h2>Kennzahlen</h2>' . self::table(['Kennzahl', 'Wert'], [
            ['Bauprojekte und Aufträge', (string) $s['counts']['orders']],
            ['Chargen (Material und Fahrzeuge)', (string) $s['counts']['lots']],
            ['Aktive Helfer im Pool', (string) $s['counts']['helpers']],
        ], [1]);

        $soll = $ist = $erlös = 0.0;
        $rows = [];
        foreach ($s['costs_by_group'] as $c) {
            $soll += (float) $c['soll'];
            $ist += (float) $c['ist'];
            $erlös += (float) $c['proceeds'];
            $rows[] = [$e((string) $c['payer']), self::chf($c['soll']), self::chf($c['ist']), self::chf($c['proceeds'])];
        }
        $rows[] = ['<strong>Total</strong>', '<strong>' . self::chf($soll) . '</strong>', '<strong>' . self::chf($ist) . '</strong>', '<strong>' . self::chf($erlös) . '</strong>'];
        $html .= '<h2>Kosten je Ressort (CHF)</h2>' . self::table(['Zahler', 'Soll', 'Ausgabe', 'Erlös'], $rows, [1, 2, 3]);

        $html .= '<h2>Material nach Kategorie</h2>' . self::table(['Kategorie', 'Chargen', 'Stück'], array_map(
            static fn (array $m): array => [$e((string) $m['category']), (string) $m['lots'], (string) $m['units']],
            $s['material_by_category'],
        ), [1, 2]);

        $rows = [];
        foreach ($s['orders_by_status'] as $status => $n) {
            $rows[] = [$e(self::status((string) $status)), (string) $n];
        }
        $html .= '<h2>Aufträge nach Status</h2>' . self::table(['Status', 'Anzahl'], $rows, [1]);

        $rows = [];
        foreach ($s['tasks_by_status'] as $status => $n) {
            $rows[] = [$e(self::status((string) $status)), (string) $n];
        }

        return $html . '<h2>Aufgaben nach Status</h2>' . self::table(['Status', 'Anzahl'], $rows, [1]);
    }

    public static function status(string $status): string
    {
        return [
            'open' => 'Offen', 'planned' => 'Geplant', 'build' => 'Im Aufbau', 'progress' => 'In Arbeit', 'review' => 'Zur Abnahme',
            'done' => 'Erledigt', 'accepted' => 'Abgenommen', 'blocked' => 'Blockiert', 'cancelled' => 'Storniert',
        ][$status] ?? $status;
    }
}
