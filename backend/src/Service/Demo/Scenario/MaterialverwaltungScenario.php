<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\DemoOrganisationSeeder;
use App\Service\Demo\Organisation\ManagedSeedApplier;

final class MaterialverwaltungScenario extends AbstractCatalogScenario
{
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

    /** Struktur aus dem Katalog; danach einmalig die Uhr auf den festen Ausgangspunkt (`clockOrigin`, Wandzeit). */
    public function sync(SeedContext $context): SeedResult
    {
        $result = $this->organisationSeeder->sync($this, $context, [$this->key() . ':clock']);
        $department = $context->department() ?? $this->identity->findDepartment($this->key());
        $origin = $this->catalogOrigin();
        $seedKey = $this->key() . ':clock';
        if ($context->isDryRun() || $result->status !== SeedResult::OK || $origin === null) {
            return $result;
        }
        if ($department === null || $context->withDepartment($department)->findRecord($seedKey) !== null) {
            return $result;
        }
        $this->clock->travelTo($department, $origin);
        $context->withDepartment($department)->record($seedKey, $department, (string) $department->getId(), ManagedSeedApplier::hash(['origin' => $origin->format('Y-m-d H:i:s')]), $this->catalog->version());

        return $result;
    }

    public function clockOrigin(Department $department): ?\DateTimeInterface
    {
        return $this->catalogOrigin();
    }

    private function catalogOrigin(): ?\DateTimeImmutable
    {
        $raw = $this->catalog->scenario($this->key())['clockOrigin'] ?? null;

        return \is_string($raw) ? (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $raw, new \DateTimeZone('UTC')) ?: null) : null;
    }
}
