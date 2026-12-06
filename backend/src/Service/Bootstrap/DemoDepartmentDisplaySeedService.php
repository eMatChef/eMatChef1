<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Entity\DepartmentDisplayScreen;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Display\DepartmentDisplayScreenService;
use App\Service\Display\Layout\DisplayLayoutService;
use App\Util\DemoAccounts;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Infoscreens des normalen Demo-Departments: «Aktivitäten» und «Werkstatt» mit veröffentlichtem Layout aus den Department-Vorlagen
 * (`dep_activities`, `dep_workshop`), «Übersicht» ohne Layout (klassische Ansicht aus den Schaltern des Bildschirms). Ledger-geführt (`<szenario>:infoscreen:<name>`), einmal angelegt; die Kopplung eines Geräts bleibt dem Benutzer.
 */
class DemoDepartmentDisplaySeedService
{
    private const SCREENS = [
        'aktivitaeten' => ['name' => 'Aktivitäten', 'subtitle' => 'Aktuelle Aktivitäten', 'activities' => true, 'workshop' => false, 'statistics' => false, 'template' => 'dep_activities'],
        'werkstatt' => ['name' => 'Werkstatt', 'subtitle' => 'Offene Werkstatt-Tickets', 'activities' => false, 'workshop' => true, 'statistics' => false, 'template' => 'dep_workshop'],
        // Ohne Layout: zeigt die klassische Ansicht aus den Schaltern des Bildschirms (Aktivitäten, Werkstatt, Statistik)
        'uebersicht' => ['name' => 'Übersicht', 'subtitle' => 'Aktivitäten, Werkstatt und Statistik', 'activities' => true, 'workshop' => true, 'statistics' => true, 'template' => null],
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DepartmentDisplayScreenService $screens,
        private DisplayLayoutService $layouts,
    ) {
    }

    /** @return list<string> */
    public function expectedSeedKeys(string $scenarioKey): array
    {
        return array_map(static fn (string $k): string => $scenarioKey . ':infoscreen:' . $k, array_keys(self::SCREENS));
    }

    /** @return list<string> */
    public function verifyScenario(SeedContext $context): array
    {
        $violations = [];
        foreach ($this->expectedSeedKeys($context->scenarioKey()) as $seedKey) {
            $record = $context->findRecord($seedKey);
            if ($record === null) {
                $violations[] = sprintf('Seed-Eintrag «%s» fehlt (Sync ergänzt ihn).', $seedKey);
            } elseif ($this->entityManager->find(DepartmentDisplayScreen::class, $record->getEntityId()) === null) {
                $violations[] = sprintf('Datensatz zu «%s» existiert nicht mehr (Sync legt ihn neu an).', $seedKey);
            }
        }

        return $violations;
    }

    public function sync(SeedContext $context, SyncReport $report): void
    {
        $department = $context->requireDepartment();
        $profile = $this->entityManager->getRepository(Profile::class)->findOneBy(['email' => DemoAccounts::email('matwart')]);
        $owner = $profile instanceof Profile ? $this->entityManager->getRepository(User::class)->findOneBy(['profileId' => $profile->getId()]) : null;
        foreach (self::SCREENS as $key => $def) {
            $seedKey = $context->scenarioKey() . ':infoscreen:' . $key;
            if ($context->findRecord($seedKey) !== null) {
                ++$report->unchanged;
                continue;
            }
            $created = $this->screens->create((string) $department->getId(), $def['name'], $owner instanceof User ? $owner : null);
            $screen = $this->screens->updateSettings($created['screen'], [
                'subtitle_text' => $def['subtitle'],
                'show_activities' => $def['activities'],
                'show_workshop' => $def['workshop'],
                'show_statistics' => $def['statistics'],
            ]);
            if ($def['template'] !== null) {
                $this->layouts->initialize($screen, $def['template'], null, $screen->getLayoutDraftVersion());
                $this->entityManager->refresh($screen);
                $this->layouts->publish($screen, $screen->getLayoutDraftVersion(), $owner instanceof User ? $owner : null);
            }
            $context->record($seedKey, $screen, (string) $screen->getId());
            ++$report->created;
        }
        $this->entityManager->flush();
    }
}
