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
use App\Service\Demo\Scenario\Action\DepartmentActivityMaterialAction;

/**
 * Normales Demo-Department. Zeitleiste (Katalog `timeline`): Ausgabe und Rücknahme des Materials der gemeinsamen bzw.
 * Gruppen-Aktivitäten beim Vorspringen der Uhr, nur lokal und auf Develop. Rückwärts springen (und der Reset) setzt diese
 * Aktivitäten auf «genehmigt» zurück und spielt bis zum Ziel neu ab; der übrige Seed-Inhalt bleibt unberührt.
 */
final class MaterialverwaltungScenario extends AbstractCatalogScenario implements DemoRewindableScenario
{
    use InitialisesCatalogClock;

    public function __construct(DemoOrganisationSeeder $organisationSeeder, private DemoScenarioIdentity $identity, private DemoOrganisationCatalog $catalog, private BusinessClock $clock, private DemoDepartmentActivitySeedService $activities, private DemoDepartmentDisplaySeedService $displays, private DemoDepartmentInventorySeedService $inventory, private DemoTimelinePlayer $player, private DepartmentActivityMaterialAction $materialFlow)
    {
        parent::__construct($organisationSeeder);
    }

    public function supportsReset(): bool
    {
        return true;
    }

    /** Zeitleisten-Aktivitäten zurück auf «genehmigt», Schritte vergessen, Uhr auf den Ausgangspunkt. */
    public function reset(SeedContext $context): SeedResult
    {
        $department = $context->requireDepartment();
        $this->undoTimeline($context);
        $origin = $this->catalogOrigin();
        if ($origin !== null) {
            $this->clock->travelTo($department, $origin);
        }

        return SeedResult::ok('Zeitleiste zurückgesetzt (Ausgabe/Rücknahme rückgängig, Uhr auf Ausgangspunkt).', 0, 0);
    }

    public function rewindTo(SeedContext $context, \DateTimeInterface $target): void
    {
        $this->undoTimeline($context);
        $this->player->syncTo($this, $context->requireDepartment(), $target, true, false, $context);
    }

    private function undoTimeline(SeedContext $context): void
    {
        $keys = [];
        foreach ($this->player->steps($this->key(), $this->catalogOrigin()) as $step) {
            $keys[(string) ($step->params['activity'] ?? '')] = true;
        }
        foreach (array_keys($keys) as $key) {
            $this->materialFlow->undo($context, (string) $key);
        }
        $this->player->forgetSteps($this);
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
