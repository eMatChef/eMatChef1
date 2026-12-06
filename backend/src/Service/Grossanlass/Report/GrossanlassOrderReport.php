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
 * PDF eines einzelnen Auftrags (Bauprojekt): Zeitraum, Status, Aufgaben, Fahrzeuge, Material. Die Daten kommen als `briefing`
 * (Parameter) aus {@see \App\Service\Grossanlass\GrossanlassBauprojektService::briefingForGroup}, das die Leseprüfung des
 * Benutzers selbst macht; der Bericht formatiert nur.
 */
final class GrossanlassOrderReport implements PdfReport
{
    public function key(): string
    {
        return 'order';
    }

    public function permission(): string
    {
        return DepartmentPermission::GROUPS_VIEW_ALL;
    }

    public function build(Department $department, array $params): PdfDocument
    {
        /** @var array<string, mixed> $b */
        $b = is_array($params['briefing'] ?? null) ? $params['briefing'] : [];
        $group = is_array($b['group'] ?? null) ? $b['group'] : [];
        $e = PdfPage::e(...);
        $name = (string) ($group['name'] ?? 'Auftrag');
        $body = '<table><tr><th>Status</th><td>' . $e(ClosureReportHtml::status((string) ($b['build_status'] ?? 'open'))) . '</td><th>Zeitraum</th><td>'
            . $e(trim((string) ($b['window_start'] ?? '') . ' – ' . (string) ($b['window_end'] ?? ''), ' –')) . '</td></tr></table>';
        if (($b['description'] ?? '') !== '' && $b['description'] !== null) {
            $body .= '<p>' . nl2br($e((string) $b['description'])) . '</p>';
        }
        $body .= '<h2>Aufgaben</h2>' . ClosureReportHtml::table(['Aufgabe', 'Status', 'Beginn'], array_map(
            static fn (array $t): array => [$e((string) ($t['title'] ?? '')), $e(ClosureReportHtml::status((string) ($t['status'] ?? ''))), $e((string) ($t['starts_at'] ?? ''))],
            array_values(array_filter((array) ($b['tasks'] ?? []), 'is_array')),
        ));
        $body .= '<h2>Fahrzeuge</h2>' . ClosureReportHtml::table(['Fahrzeug', 'Zweck', 'Beginn'], array_map(
            static fn (array $v): array => [$e((string) ($v['vehicle_label'] ?? $v['label'] ?? '')), $e((string) ($v['purpose'] ?? '')), $e((string) ($v['starts_at'] ?? ''))],
            array_values(array_filter((array) ($b['vehicles'] ?? []), 'is_array')),
        ));
        $material = array_merge((array) ($b['material'] ?? []), (array) ($b['direct_material'] ?? []));
        $body .= '<h2>Material</h2>' . ClosureReportHtml::table(['Material', 'Menge', 'Status'], array_map(
            static fn (array $m): array => [$e((string) ($m['label'] ?? $m['name'] ?? '')), (string) ($m['quantity'] ?? ''), $e((string) ($m['status'] ?? ''))],
            array_values(array_filter($material, 'is_array')),
        ), [1]);

        return new PdfDocument(PdfPage::wrap($name, $body, $department->getName()), $name);
    }

    public function filename(Department $department, array $params): string
    {
        $group = is_array($params['briefing']['group'] ?? null) ? $params['briefing']['group'] : [];

        return PdfResponseFactory::safeStem((string) ($group['name'] ?? ''), 'auftrag') . '.pdf';
    }
}
