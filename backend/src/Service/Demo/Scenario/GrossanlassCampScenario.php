<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Reset\DemoCampResetter;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Grossanlass\GrossanlassClockOriginResolver;
use Doctrine\ORM\EntityManagerInterface;

final class GrossanlassCampScenario extends AbstractCatalogScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private GrossanlassClockOriginResolver $grossanlassOrigin, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock, private DemoCampResetter $resetter, private DemoTimelinePlayer $player, private EntityManagerInterface $entityManager)
    {
        parent::__construct($organisationSeeder);
    }

    public function key(): string
    {
        return DemoScenarioKey::GROSSANLASS_CAMP;
    }

    public function label(): string
    {
        return 'Grossanlass Camp';
    }

    /** Sicherer Reset (Konsole, Rückwärtssprung der Zeitleiste): nur Gruppen ausserhalb des Katalogs werden gelöscht, siehe {@see DemoCampResetter}. */
    public function supportsReset(): bool
    {
        return true;
    }

    public function reset(SeedContext $context): SeedResult
    {
        // Schritte zuerst vergessen: die Zeitleiste spielt sie danach bis zum Ziel neu ab.
        $this->player->forgetSteps($this);

        return $this->resetter->apply($context, $this);
    }

    public function expectsGrossanlass(): bool
    {
        return true;
    }

    /**
     * Zeitleisten-Schritte bis zum Ausgangspunkt (bzw. zur weitergestellten Uhr) gehören zum Grundstand, etwa der interne Shop;
     * spätere spielt erst der Zeitsprung. Die Uhr bleibt dabei unverändert.
     */
    protected function syncContent(SeedContext $context, SyncReport $report): void
    {
        $origin = $this->catalogOrigin();
        if ($origin === null) {
            return;
        }
        $department = $context->requireDepartment();
        // Den eben gesetzten Uhr-Eintrag zuerst schreiben: der Player vergleicht die Ledger-Schlüssel vor und nach jedem Schritt.
        $this->entityManager->flush();
        $this->player->syncTo($this, $department, max($origin, \DateTimeImmutable::createFromInterface($this->clock->now($department))), false, false, $context, $report);
    }

    /** Fester Ausgangspunkt aus dem Katalog; ohne Eintrag wie bisher 5 Tage vor Anlassbeginn. */
    public function clockOrigin(Department $department): ?\DateTimeInterface
    {
        return $this->catalogOrigin() ?? ($department->getGrossanlassConfig() === null ? null : $this->grossanlassOrigin->originFor($department));
    }
}
