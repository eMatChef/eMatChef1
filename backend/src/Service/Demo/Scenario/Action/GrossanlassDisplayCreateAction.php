<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\DepartmentDisplayScreen;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Display\DepartmentDisplayScreenService;
use App\Service\Display\Layout\DisplayLayoutService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `ga.display.create`: Infoscreen mit einer offiziellen Vorlage anlegen und veröffentlichen (Dienste von Bildschirm und Layout;
 * die Kopplung eines Geräts bleibt ein Handgriff des Benutzers). Params: `account` (Konto mit Verwaltungsrecht), `name`, `template`
 * (Vorlagen-ID, z. B. `ga_materiallager`). Ledger-Schlüssel `<szenario>:infoscreen:<name>`.
 */
final class GrossanlassDisplayCreateAction implements DemoTimelineAction
{
    public function __construct(
        private DepartmentDisplayScreenService $screens,
        private DisplayLayoutService $layouts,
        private DemoActors $actors,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function key(): string
    {
        return 'ga.display.create';
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public static function seedKey(string $scenarioKey, string $name): string
    {
        $ascii = strtr(mb_strtolower($name), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        return $scenarioKey . ':infoscreen:' . trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-');
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $seedKey = self::seedKey($context->scenarioKey(), (string) $params['name']);
        if ($context->findRecord($seedKey) !== null) {
            return;
        }
        $department = $context->requireDepartment();
        $user = $this->actors->user((string) $params['account']);
        $created = $this->screens->create((string) $department->getId(), (string) $params['name'], $user);
        /** @var DepartmentDisplayScreen $screen */
        $screen = $created['screen'];
        $this->layouts->initialize($screen, (string) $params['template'], null, $screen->getLayoutDraftVersion());
        $this->entityManager->refresh($screen);
        $this->layouts->publish($screen, $screen->getLayoutDraftVersion(), $user);
        $context->record($seedKey, $screen, (string) $screen->getId());
        if ($screen->getPublicId() === '') {
            throw new DemoScenarioException('Zeitleiste: Infoscreen ohne öffentliche ID.');
        }
    }
}
