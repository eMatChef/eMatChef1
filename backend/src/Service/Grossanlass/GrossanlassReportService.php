<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassReportFile;
use App\Entity\Group;
use App\Entity\User;
use App\Service\Grossanlass\Report\GrossanlassClosureReport;
use App\Service\Grossanlass\Report\GrossanlassOrderReport;
use App\Service\Grossanlass\Report\GrossanlassReportData;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfResult;

/**
 * PDF-Berichte des Grossanlasses auf dem zentralen Dienst ({@see PdfRenderer}). Die Rechte sind GA-spezifisch und stehen hier, weil
 * der Rollenchef von ga-lw ein Merkmal der Mitgliedschaft ist und nicht in der Rechte-Matrix steht:
 *  - Abschlussbericht und Zwischenstand (mit Kosten): die Freigabestellen ga-mw, ga-dc und der Rollenchef von ga-lw (13);
 *  - ein einzelner Auftrag: wer den Auftrag sehen darf (Leseprüfung von briefingForGroup).
 */
class GrossanlassReportService
{
    private readonly GrossanlassClosureReport $short;
    private readonly GrossanlassClosureReport $full;
    private readonly GrossanlassOrderReport $order;

    public function __construct(
        GrossanlassReportData $data,
        private readonly PdfRenderer $renderer,
        private readonly GrossanlassClosureService $closure,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassBauprojektService $bauprojekt,
        private readonly Report\GrossanlassReportFileService $files,
    ) {
        $this->short = new GrossanlassClosureReport($data, false);
        $this->full = new GrossanlassClosureReport($data, true);
        $this->order = new GrossanlassOrderReport();
    }

    /** @param string $variant `short` oder `full` */
    public function closure(Department $department, User $user, string $variant, ?bool $interim = null, bool $watermark = true): PdfResult
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!in_array($variant, ['short', 'full'], true)) {
            throw new \InvalidArgumentException('Unbekannte Berichtsform');
        }
        if ($this->closure->approvalRole($user, $department) === null) {
            throw new \RuntimeException('Den Bericht mit Kosten sehen ga-mw, ga-dc und der Rollenchef von ga-lw');
        }
        $report = $variant === 'full' ? $this->full : $this->short;
        $params = ($interim === null ? [] : ['interim' => $interim]) + ['watermark' => $watermark];

        $result = new PdfResult($this->renderer->render($report->build($department, $params)), $report->filename($department, $params));
        $isInterim = $interim ?? !$department->isArchived();
        $this->files->save($department, $user, $report->key(), $isInterim ? DepartmentGrossanlassReportFile::SCOPE_INTERIM : DepartmentGrossanlassReportFile::SCOPE_CLOSURE, null, $result);

        return $result;
    }

    public function order(Department $department, User $user, Group $group): PdfResult
    {
        $params = ['briefing' => $this->bauprojekt->briefingForGroup($department, $user, $group)];

        $result = new PdfResult($this->renderer->render($this->order->build($department, $params)), $this->order->filename($department, $params));
        $this->files->save($department, $user, 'order', DepartmentGrossanlassReportFile::SCOPE_ORDER, $group->getId(), $result);

        return $result;
    }
}
