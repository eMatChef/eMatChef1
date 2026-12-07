<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Bootstrap\DemoDepartmentActivitySeedService;
use App\Service\Bootstrap\DemoDepartmentDisplaySeedService;
use App\Service\Bootstrap\DemoDepartmentInventorySeedService;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;
use App\Service\Demo\Organisation\SyncReport;

final class MaterialverwaltungScenario extends AbstractCatalogScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock, private DemoDepartmentActivitySeedService $activities, private DemoDepartmentDisplaySeedService $displays, private DemoDepartmentInventorySeedService $inventory)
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

    protected function contentSeedKeys(): array
    {
        return array_merge($this->activities->expectedSeedKeys($this->key()), $this->inventory->expectedSeedKeys($this->key()), $this->displays->expectedSeedKeys($this->key()));
    }

    protected function syncContent(SeedContext $context, SyncReport $report): void
    {
        $this->activities->sync($context, $report, $this->catalog->version());
        $this->inventory->sync($context, $report, $this->catalog->version());
        $this->displays->sync($context, $report);
    }

    protected function verifyContent(SeedContext $context): array
    {
        return array_merge(parent::verifyContent($context), $this->activities->verifyScenario($context), $this->inventory->verifyScenario($context), $this->displays->verifyScenario($context));
    }

    public function clockOrigin(Department $department): ?\DateTimeInterface
    {
        return $this->catalogOrigin();
    }
}
