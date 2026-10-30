<?php

declare(strict_types=1);

namespace App\Service\Grossanlass\Report;

use App\Entity\Department;
use App\Security\Permission\DepartmentPermission;
use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfReport;
use App\Service\Pdf\PdfResponseFactory;

/**
 * Abschlussbericht des Grossanlasses, Kurzform (`closure.short`: Kennzahlen, Kosten je Ressort, Material nach Kategorie, Aufträge
 * nach Status) und Vollform (`closure.full`: zusätzlich alle Aufträge, alles Material und alle Kostenzeilen einzeln). Parameter
 * `interim` (bool): Zwischenstand statt Abschlussbericht (Standard: Zwischenstand, solange der Anlass nicht archiviert ist);
 * `watermark` (bool, Standard ja): diagonaler Schriftzug «Zwischenstand» auf jeder Seite, nur beim Zwischenstand.
 * Das Recht prüft {@see \App\Service\Grossanlass\GrossanlassReportService} (Freigabestellen mw, dc, Rollenchef lw); `permission()` ist
 * nur die Untergrenze für den zentralen Dienst.
 */
final class GrossanlassClosureReport implements PdfReport
{
    public function __construct(private readonly GrossanlassReportData $data, private readonly bool $full = false)
    {
    }

    public function key(): string
    {
        return $this->full ? 'closure.full' : 'closure.short';
    }

    public function permission(): string
    {
        return DepartmentPermission::GROUPS_VIEW_ALL;
    }

    public function build(Department $department, array $params): PdfDocument
    {
        $interim = $this->interim($department, $params);
        $title = ($interim ? 'Zwischenstand' : 'Abschlussbericht') . ($this->full ? ' (Vollform)' : ' (Kurzform)');
        $body = ClosureReportHtml::summaryHtml($this->data->summary($department));
        if ($this->full) {
            $details = $this->data->details($department);
            $e = PdfPage::e(...);
            $body .= '<h2>Alle Aufträge</h2>' . ClosureReportHtml::table(['Auftrag', 'Bereich', 'Status', 'Zeitraum', 'Aufgaben'], array_map(
                static fn (array $o): array => [$e((string) $o['name']), $e((string) ($o['parent'] ?? '')), $e(ClosureReportHtml::status((string) $o['status'])), $e(trim(($o['window_start'] ?? '') . ' – ' . ($o['window_end'] ?? ''), ' –')), $o['tasks_done'] . '/' . $o['tasks']],
                $details['orders'],
            ), [4]);
            $body .= '<h2>Alles Material</h2>' . ClosureReportHtml::table(['Material', 'Kategorie', 'Art', 'Herkunft', 'Eigentum', 'Menge'], array_map(
                static fn (array $m): array => [$e((string) $m['name']), $e((string) $m['category']), $e((string) $m['family']), $e((string) $m['origin']), $e((string) $m['owner_kind']), (string) $m['quantity']],
                $details['material'],
            ), [5]);
            $body .= '<h2>Alle Kostenzeilen (CHF)</h2>' . ClosureReportHtml::table(['Position', 'Zahler', 'Status', 'Soll', 'Ausgabe', 'Erlös'], array_map(
                static fn (array $k): array => [$e((string) $k['label']), $e((string) $k['payer']), $e((string) $k['status']), ClosureReportHtml::chf($k['soll_chf']), ClosureReportHtml::chf($k['cash_out_chf']), ClosureReportHtml::chf($k['proceeds_actual_chf'])],
                $details['costs'],
            ), [3, 4, 5]);
        }

        // Zwischenstand: Wasserzeichen nach Wahl (Standard ja); der Abschlussbericht hat nie eines (Entscheid PO 2026-10-30).
        $watermark = $interim && (!array_key_exists('watermark', $params) || (bool) $params['watermark']) ? 'Zwischenstand' : null;

        return new PdfDocument(PdfPage::wrap($title, $body, $department->getName()), $title, watermark: $watermark);
    }

    public function filename(Department $department, array $params): string
    {
        return PdfResponseFactory::safeStem($department->getName(), 'anlass') . '-' . ($this->interim($department, $params) ? 'zwischenstand' : 'abschlussbericht') . ($this->full ? '-voll' : '-kurz') . '.pdf';
    }

    /** @param array<string, mixed> $params */
    private function interim(Department $department, array $params): bool
    {
        return array_key_exists('interim', $params) ? (bool) $params['interim'] : !$department->isArchived();
    }
}
