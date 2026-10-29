<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Service\Demo\Organisation\SyncReport;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Aktion eines Zeitleisten-Schritts. Ruft die echten Dienste auf (kein zweiter Schreibweg); die BusinessClock des
 * Departments steht während des Schritts auf {@see DemoTimelineStep::$at}.
 */
#[AutoconfigureTag(self::TAG)]
interface DemoTimelineAction
{
    public const TAG = 'app.demo_timeline_action';

    /** Name in `timeline[].action` des Katalogs. */
    public function key(): string;

    /**
     * Ob die Aktion beliebig oft mit demselben Ergebnis laufen darf (ledger-geführte Seed-Teile). Nur solche Schritte werden bei einem
     * Seed-Lauf erneut angewendet, damit gelöschte Seed-Zeilen wieder entstehen; die übrigen laufen genau einmal.
     */
    public function isIdempotent(): bool;

    /** @param array<string, mixed> $params */
    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void;
}
