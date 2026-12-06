<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\DepartmentGrossanlassHelper;
use App\Entity\DepartmentGrossanlassStaffingAssignment;
use App\Entity\DepartmentGrossanlassStaffingNeed;
use App\Entity\DepartmentGrossanlassTask;
use App\Entity\Group;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Grossanlass\GrossanlassHelperPoolService;
use App\Service\Grossanlass\GrossanlassStaffingAssignmentService;
use App\Service\Grossanlass\GrossanlassStaffingNeedService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Helferpool-Schritte der Zeitleiste über die echten Dienste (Rechteprüfung greift: der Akteur ist das Demo-Konto der Rolle).
 * Jeder Datensatz bekommt einen Ledger-Eintrag (`<szenario>:helfer:…`, `:bedarf:…`, `:zuteilung:…`); ein bereits eingetragener Schritt läuft
 * nicht ein zweites Mal. Der Event-Reset räumt diese Familien beim Leeren auf ({@see \App\Service\Demo\Reset\DemoEventContentPurger}).
 */
abstract class AbstractHelperPoolAction implements DemoTimelineAction
{
    public function __construct(
        protected GrossanlassHelperPoolService $helpers,
        protected GrossanlassStaffingNeedService $needs,
        protected GrossanlassStaffingAssignmentService $assignments,
        protected DemoActors $actors,
        protected EntityManagerInterface $entityManager,
    ) {
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    protected static function slug(string $value): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-');
    }

    protected function helperByEmail(SeedContext $context, string $email): DepartmentGrossanlassHelper
    {
        $record = $context->findRecord($context->scenarioKey() . ':helfer:' . self::slug($email));
        $helper = $record !== null ? $this->entityManager->find(DepartmentGrossanlassHelper::class, $record->getEntityId()) : null;

        return $helper instanceof DepartmentGrossanlassHelper ? $helper : throw new DemoScenarioException(sprintf('Zeitleiste: Helfer «%s» fehlt.', $email));
    }

    protected function needByLabel(SeedContext $context, string $label): DepartmentGrossanlassStaffingNeed
    {
        $record = $context->findRecord($context->scenarioKey() . ':bedarf:' . self::slug($label));
        $need = $record !== null ? $this->entityManager->find(DepartmentGrossanlassStaffingNeed::class, $record->getEntityId()) : null;

        return $need instanceof DepartmentGrossanlassStaffingNeed ? $need : throw new DemoScenarioException(sprintf('Zeitleiste: Personalbedarf «%s» fehlt.', $label));
    }
}
