<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

/** Was ein Zeitsprung auf T bewirkt: fehlende Schritte bis T und Schritte, die nach T liegen und zuerst zurückgesetzt werden müssen. */
final class DemoTimelinePlan
{
    /**
     * @param list<DemoTimelineStep> $pending      noch nicht angewendete Schritte mit at <= T, in Zeitfolge
     * @param list<DemoTimelineStep> $beyondTarget bereits angewendete Schritte mit at > T (Rückwärtssprung)
     */
    public function __construct(public readonly array $pending, public readonly array $beyondTarget)
    {
    }

    public function needsReset(): bool
    {
        return $this->beyondTarget !== [];
    }
}
