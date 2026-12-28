<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Bootstrap\DemoDepartmentInventorySeedService;
use App\Service\Demo\DemoEnvironmentGuard;

/**
 * Sprungziele der Demo-Uhr im normalen Demo-Department: je Lager oder Anlass der Zeitleiste ein Eintrag mit wählbaren Zeitpunkten
 * (erstellt, genehmigt, eine Woche vorher, beim Packen, während, danach, abgeschlossen). Aus der Zeitleiste abgeleitet, nicht eigens
 * gepflegt. Nur dort, wo die Zeitleiste Material bewegt (lokal und Develop), nie auf Staging oder Production.
 */
class DemoClockEvents
{
    private const WALL_CLOCK = 'Y-m-d\TH:i:s';

    /** Zeitleisten-Schritt → Zeitpunkt der Auswahl; «issue» fehlt, weil «während» diesen Stand zeigt. */
    private const POINTS = ['create' => 'created', 'approve' => 'approved', 'pack' => 'packing', 'report' => 'during', 'return' => 'returned', 'store' => 'completed'];

    public function __construct(
        private DemoTimelinePlayer $player,
        private DemoDepartmentInventorySeedService $inventory,
        private DemoEnvironmentGuard $guard,
    ) {
    }

    /** @return list<array{key: string, label: string, start: string, end: string, points: list<array{key: string, at: string}>}> */
    public function forDepartment(Department $department): array
    {
        if (!$department->isDemoMode() || $department->getDemoScenarioKey() !== DemoScenarioKey::MATERIALVERWALTUNG || $this->guard->timeTravelDenial() !== null) {
            return [];
        }
        $points = [];
        foreach ($this->player->steps(DemoScenarioKey::MATERIALVERWALTUNG) as $step) {
            $point = self::POINTS[$step->params['step'] ?? ''] ?? null;
            if ($point !== null) {
                $points[(string) ($step->params['activity'] ?? '')][$point] = $step->at;
            }
        }
        $events = [];
        foreach ($this->inventory->jointActivityPeriods() as $key => $period) {
            $start = new \DateTimeImmutable($period['start']);
            $end = new \DateTimeImmutable($period['end']);
            $own = $points[$key] ?? [];
            if ($own === []) {
                continue;
            }
            $own['week_before'] = $start->modify('-7 days');
            $own['during'] ??= $start->modify(sprintf('+%d seconds', intdiv($end->getTimestamp() - $start->getTimestamp(), 2)));
            uasort($own, static fn (\DateTimeInterface $a, \DateTimeInterface $b): int => $a <=> $b);
            $events[] = [
                'key' => $key,
                'label' => $period['name'],
                'start' => $start->format(self::WALL_CLOCK),
                'end' => $end->format(self::WALL_CLOCK),
                'points' => array_map(static fn (string $k, \DateTimeInterface $at): array => ['key' => $k, 'at' => $at->format(self::WALL_CLOCK)], array_keys($own), array_values($own)),
            ];
        }

        return $events;
    }
}
