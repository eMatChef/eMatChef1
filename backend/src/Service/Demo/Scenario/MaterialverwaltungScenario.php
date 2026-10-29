<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;

final class MaterialverwaltungScenario extends AbstractCatalogScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock)
    {
        parent::__construct($organisationSeeder);
    }

    public function key(): string
    {
        return DemoScenarioKey::MATERIALVERWALTUNG;
    }

    public function label(): string
    {
        return 'Materialverwaltung';
    }

    public function expectsGrossanlass(): bool
    {
        return false;
    }

    public function clockOrigin(Department $department): ?\DateTimeInterface
    {
        return $this->catalogOrigin();
    }
}
