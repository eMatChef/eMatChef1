<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Reset\DemoCampResetter;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;
use App\Service\Grossanlass\GrossanlassClockOriginResolver;

final class GrossanlassCampScenario extends AbstractCatalogScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private GrossanlassClockOriginResolver $grossanlassOrigin, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock, private DemoCampResetter $resetter, private DemoTimelinePlayer $player)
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

    /** Fester Ausgangspunkt aus dem Katalog; ohne Eintrag wie bisher 5 Tage vor Anlassbeginn. */
    public function clockOrigin(Department $department): ?\DateTimeInterface
    {
        return $this->catalogOrigin() ?? ($department->getGrossanlassConfig() === null ? null : $this->grossanlassOrigin->originFor($department));
    }
}
