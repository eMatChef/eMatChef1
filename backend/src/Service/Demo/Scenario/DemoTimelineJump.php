<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;

/**
 * Zeitsprung eines Seed-Departments mit Zeitleiste: vorwärts fehlende Schritte abspielen; rückwärts nur nach Bestätigung
 * (Szenario zurücksetzen, angewendete Schritte vergessen, bis zum Ziel neu abspielen). Die Uhr setzt der Aufrufer nicht selbst.
 */
class DemoTimelineJump
{
    public function __construct(
        private DemoScenarioRegistry $registry,
        private DemoScenarioIdentity $identity,
        private DemoScenarioRunner $runner,
        private DemoTimelinePlayer $player,
        private DemoSeedLedger $ledger,
    ) {
    }

    /**
     * @return array{status: 'none'|'done'|'confirm', applied: int, lost: list<string>}
     *                                                                                  `none` = das Department hat keine Zeitleiste (Aufrufer verstellt nur die Uhr); `confirm` = Rückwärtssprung ohne Bestätigung, nichts geändert
     *
     * @throws DemoScenarioException Rückwärtssprung bei einem Szenario ohne Reset, oder eine Aktion scheitert (alles zurückgerollt)
     */
    public function jump(Department $department, \DateTimeInterface $target, bool $confirmed): array
    {
        $key = $department->getDemoScenarioKey();
        if ($key === null || !$department->isDemoMode() || !$this->registry->has($key)) {
            return ['status' => 'none', 'applied' => 0, 'lost' => []];
        }
        $scenario = $this->registry->get($key);
        if ($this->player->steps($key, $scenario->clockOrigin($department)) === []) {
            return ['status' => 'none', 'applied' => 0, 'lost' => []];
        }

        $plan = $this->player->plan($scenario, $department, $target);
        $lost = array_map(static fn (DemoTimelineStep $s): string => $s->id, $plan->beyondTarget);
        if ($plan->needsReset()) {
            if (!$confirmed) {
                return ['status' => 'confirm', 'applied' => 0, 'lost' => $lost];
            }
            if (!$scenario->supportsReset()) {
                throw new DemoScenarioException(sprintf('Rückwärts springen ist für «%s» noch nicht möglich (kein Reset).', $scenario->label()));
            }
            if ($scenario instanceof DemoRewindableScenario) {
                // Leeren bis zum Ziel und neu aufbauen (löscht Seed-Inhalt, nur wo die Umgebung es erlaubt).
                $this->runner->withLock($scenario, fn () => $scenario->rewindTo(SeedContext::create($scenario, $department, $this->ledger), $target));

                return ['status' => 'done', 'applied' => 0, 'lost' => $lost];
            }
            $reset = $this->runner->reset($scenario);
            if (($reset->data['blocked'] ?? []) !== []) {
                throw new DemoScenarioException('Reset nicht möglich: ' . implode(' ', array_map('strval', $reset->data['blocked'])));
            }
            $department = $this->identity->findDepartment($key) ?? throw new DemoScenarioException('Department nach dem Reset nicht gefunden.');
        }

        $applied = $this->runner->withLock($scenario, function () use ($scenario, $department, $target, $plan): int {
            if ($plan->needsReset()) {
                $this->player->forgetSteps($scenario);
            }

            return $this->player->syncTo($scenario, $department, $target);
        });

        return ['status' => 'done', 'applied' => $applied, 'lost' => $lost];
    }
}
