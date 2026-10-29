<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Entity\DemoSeedRecord;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\SyncReport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Spielt die Zeitleiste eines Szenarios ab: auf Zeitpunkt T sind alle Schritte mit `at <= T` angewendet. Vorwärts werden nur
 * die fehlenden Schritte nachgeholt. Rückwärts (angewendete Schritte nach T) setzt der Aufrufer das Szenario zurück
 * ({@see DemoScenarioRunner::reset()}); danach spielt {@see syncTo()} bis T neu ab. Das Ledger hält je Schritt einen Eintrag
 * `<szenario>:step:<id>` auf dem Department.
 */
final class DemoTimelinePlayer
{
    /** @var array<string, DemoTimelineAction> */
    private array $actions = [];

    /** @param iterable<DemoTimelineAction> $actions */
    public function __construct(
        private DemoOrganisationCatalog $catalog,
        private DemoSeedLedger $ledger,
        private BusinessClock $clock,
        private EntityManagerInterface $entityManager,
        #[AutowireIterator(DemoTimelineAction::TAG)] iterable $actions,
    ) {
        foreach ($actions as $action) {
            $this->actions[$action->key()] = $action;
        }
    }

    /** @return list<DemoTimelineStep> in Zeitfolge (bei gleichem Zeitpunkt in Katalogreihenfolge) */
    public function steps(string $scenarioKey, ?\DateTimeInterface $origin = null): array
    {
        $steps = [];
        $ids = [];
        foreach ($this->catalog->scenario($scenarioKey)['timeline'] ?? [] as $row) {
            $step = DemoTimelineStep::fromArray($scenarioKey, $row, $origin);
            if (isset($ids[$step->id])) {
                throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Schritt-ID «%s» doppelt.', $scenarioKey, $step->id));
            }
            if (!isset($this->actions[$step->action])) {
                throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Aktion «%s» unbekannt.', $scenarioKey, $step->action));
            }
            $ids[$step->id] = true;
            $steps[] = $step;
        }
        usort($steps, static fn (DemoTimelineStep $a, DemoTimelineStep $b): int => $a->at <=> $b->at);

        return $steps;
    }

    public function plan(DemoScenarioInterface $scenario, Department $department, \DateTimeInterface $target, bool $reapplyIdempotent = false): DemoTimelinePlan
    {
        $pending = $beyond = [];
        foreach ($this->steps($scenario->key(), $scenario->clockOrigin($department)) as $step) {
            $applied = $this->ledger->find($scenario->key(), $step->seedKey($scenario->key())) !== null;
            if ($step->at <= $target && (!$applied || ($reapplyIdempotent && $this->actions[$step->action]->isIdempotent()))) {
                $pending[] = $step;
            } elseif ($step->at > $target && $applied) {
                $beyond[] = $step;
            }
        }

        return new DemoTimelinePlan($pending, $beyond);
    }

    /**
     * Wendet die fehlenden Schritte bis T an und stellt die Uhr auf T (`$moveClock` false: Uhr bleibt wie sie war, für Seed-Läufe). Verweigert den Rückwärtssprung
     * (zuerst Szenario zurücksetzen); schreibt nur in einem Demo-Department, das der Uhr Zeitreise erlaubt.
     */
    public function syncTo(DemoScenarioInterface $scenario, Department $department, \DateTimeInterface $target, bool $moveClock = true, bool $reapplyIdempotent = false, ?SeedContext $context = null, ?SyncReport $report = null): int
    {
        $plan = $this->plan($scenario, $department, $target, $reapplyIdempotent);
        if ($plan->needsReset()) {
            throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Rückwärtssprung braucht zuerst den Reset des Szenarios.', $scenario->key()));
        }
        $context ??= SeedContext::create($scenario, $department, $this->ledger);
        $report ??= new SyncReport();
        $previousOffset = $department->getDemoClockOffsetSeconds();
        foreach ($plan->pending as $step) {
            $keysBefore = $step->covers === [] ? [] : $this->seedKeys($context);
            $this->clock->travelTo($department, $step->at);
            $this->actions[$step->action]->apply($context, $report, $step->params, $step->at);
            $this->assertCovered($scenario->key(), $step, array_diff($this->seedKeys($context), $keysBefore));
            if ($context->findRecord($step->seedKey($scenario->key())) === null) {
                $context->record($step->seedKey($scenario->key()), $department, (string) $department->getId());
            }
            $this->entityManager->flush();
        }
        if ($moveClock) {
            $this->clock->travelTo($department, $target);
        } else {
            // Sync (Seed-Lauf) stellt eine vom Benutzer verstellte Uhr nie um.
            $department->setDemoClockOffsetSeconds($previousOffset);
        }

        return \count($plan->pending);
    }

    /** Vergisst die angewendeten Schritte (nach dem Reset des Szenarios, vor dem Neuabspielen). @return int Anzahl */
    public function forgetSteps(DemoScenarioInterface $scenario): int
    {
        $n = 0;
        foreach ($this->ledger->forScenario($scenario->key()) as $record) {
            if (str_starts_with($record->getSeedKey(), $scenario->key() . ':step:')) {
                $this->entityManager->remove($record);
                ++$n;
            }
        }
        $this->entityManager->flush();

        return $n;
    }

    /** @return list<string> */
    private function seedKeys(SeedContext $context): array
    {
        return array_values(array_map(static fn (DemoSeedRecord $r): string => $r->getSeedKey(), $context->records()));
    }

    /** Hält `covers` ehrlich: ein Schritt darf nur Schlüssel anlegen, die er angibt (sonst wäre das zeitbewusste verify falsch). */
    private function assertCovered(string $scenarioKey, DemoTimelineStep $step, array $created): void
    {
        if ($step->covers === []) {
            return;
        }
        foreach ($created as $key) {
            foreach ($step->covers as $prefix) {
                if (str_starts_with($key, $scenarioKey . ':' . $prefix)) {
                    continue 2;
                }
            }
            throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Schritt «%s» legte «%s» an, das nicht in covers steht.', $scenarioKey, $step->id, $key));
        }
    }

    /**
     * Zeitbewusstes verify: Verstösse zu Seed-Schlüsseln von Schritten, die noch nicht angewendet sind (Uhr vor dem Schritt), sind
     * keine Verstösse. Erkannt am Schlüssel in «…» im Text.
     *
     * @param list<string> $violations
     *
     * @return list<string>
     */
    public function withoutPending(DemoScenarioInterface $scenario, Department $department, array $violations): array
    {
        $pending = [];
        foreach ($this->steps($scenario->key(), $scenario->clockOrigin($department)) as $step) {
            if ($this->ledger->find($scenario->key(), $step->seedKey($scenario->key())) === null) {
                foreach ($step->covers as $prefix) {
                    $pending[] = '«' . $scenario->key() . ':' . $prefix;
                }
            }
        }

        return array_values(array_filter($violations, static function (string $v) use ($pending): bool {
            foreach ($pending as $needle) {
                if (str_contains($v, $needle)) {
                    return false;
                }
            }

            return true;
        }));
    }
}
