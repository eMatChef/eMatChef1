<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;
use App\Service\Grossanlass\GrossanlassClockOriginResolver;

final class GrossanlassCampScenario extends AbstractCatalogScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private GrossanlassClockOriginResolver $grossanlassOrigin, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock)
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
