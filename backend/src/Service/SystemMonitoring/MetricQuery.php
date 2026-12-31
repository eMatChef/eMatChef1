<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

/**
 * Eine feste Abfrage mit Einheit und Grenzwerten.
 *
 * Platzhalter in `promql`: `{env}` = Filter auf die Umgebung, `{window}` = Fenster für `rate()` passend zur Auflösung,
 * `{range}` = gewählter Zeitraum, höchstens {@see MetricPanel::$maxRange}.
 */
final readonly class MetricQuery
{
    public const UNIT_COUNT = 'count';
    public const UNIT_PERCENT = 'percent';
    public const UNIT_SECONDS = 'seconds';
    /** Vergangene Zeit seit einem Ereignis, in Sekunden. */
    public const UNIT_AGE = 'age';
    public const UNIT_BYTES = 'bytes';
    public const UNIT_BYTES_PER_SECOND = 'bytes_per_second';
    public const UNIT_PER_SECOND = 'per_second';
    /** 1 = in Ordnung, 0 = Störung. Kritisch, ausser `warning` ist gesetzt: Dann zählt die Störung als Warnung. */
    public const UNIT_OK = 'ok';

    public function __construct(
        public string $id,
        public string $unit,
        public string $promql,
        public ?float $warning = null,
        public ?float $critical = null,
        /** Grenzwerte gelten nur, wenn diese Abfrage ein Ergebnis hat (z. B. genug Anfragen für eine Fehlerquote). */
        public ?string $stateCondition = null,
    ) {
    }

    public function state(float $value): string
    {
        if ($this->unit === self::UNIT_OK) {
            return $value >= 1.0 ? 'ok' : ($this->warning !== null ? 'warning' : 'critical');
        }
        if ($this->critical !== null && $value >= $this->critical) {
            return 'critical';
        }

        return $this->warning !== null && $value >= $this->warning ? 'warning' : 'ok';
    }

    public function hasState(): bool
    {
        return $this->unit === self::UNIT_OK || $this->warning !== null || $this->critical !== null;
    }
}
