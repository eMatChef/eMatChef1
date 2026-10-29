<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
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

    /** @param array<string, mixed> $params */
    public function apply(Department $department, array $params, \DateTimeImmutable $at): void;
}
