<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Security\DepartmentPermissionChecker;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Zentrale Stelle für Berichte: sucht den Bericht, prüft das Recht des Benutzers im Department und erzeugt das PDF mit dem gemeinsamen
 * {@see PdfRenderer}. Ohne Recht wird nichts erzeugt (kein Rechenaufwand, keine Daten im Fehler).
 */
class PdfReportService
{
    /** @var array<string, PdfReport> */
    private array $reports = [];

    /** @param iterable<PdfReport> $reports */
    public function __construct(
        private PdfRenderer $renderer,
        private DepartmentPermissionChecker $permissions,
        #[AutowireIterator(PdfReport::TAG)] iterable $reports = [],
    ) {
        foreach ($reports as $report) {
            $this->reports[$report->key()] = $report;
        }
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->reports);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws PdfAccessDeniedException ohne das Recht des Berichts im Department
     * @throws \InvalidArgumentException unbekannter Bericht
     */
    public function render(string $key, Department $department, User $user, array $params = []): PdfResult
    {
        $report = $this->reports[$key] ?? throw new \InvalidArgumentException(sprintf('Unbekannter PDF-Bericht «%s».', $key));
        if (!$this->permissions->can($user, $department->getId(), $report->permission())) {
            throw new PdfAccessDeniedException(sprintf('Keine Berechtigung für den Bericht «%s».', $key));
        }

        return new PdfResult($this->renderer->render($report->build($department, $params)), $report->filename($department, $params));
    }
}
