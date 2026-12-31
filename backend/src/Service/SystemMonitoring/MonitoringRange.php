<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

/** Gewählter Zeitraum mit einer Auflösung von rund 120 Punkten. */
final readonly class MonitoringRange
{
    public const PRESETS = ['1h' => 3600, '24h' => 86400, '7d' => 604800, '30d' => 2592000, '90d' => 7776000, '1y' => 31536000];
    public const DAY = 86400;
    public const WEEK = 604800;

    /** Prometheus hält 13 Monate. */
    private const MAX_SECONDS = 34300800;
    private const POINTS = 120;

    private function __construct(public int $start, public int $end, public int $step)
    {
    }

    /** @throws \InvalidArgumentException */
    public static function fromRequest(string $range, ?string $from, ?string $to, int $now): self
    {
        if ($range !== 'custom') {
            $seconds = self::PRESETS[$range] ?? throw new \InvalidArgumentException('Unbekannter Zeitraum.');

            return self::create($now - $seconds, $now);
        }

        $start = self::parse($from);
        $end = min(self::parse($to), $now);
        if ($end - $start < 60 || $end - $start > self::MAX_SECONDS) {
            throw new \InvalidArgumentException('Der Zeitraum muss zwischen einer Minute und 13 Monaten liegen.');
        }

        return self::create($start, $end);
    }

    public function seconds(): int
    {
        return $this->end - $this->start;
    }

    /** Der Vergleich mit der Vorwoche ist nur bis zu einer Woche eindeutig. */
    public function canCompare(): bool
    {
        return $this->seconds() <= self::WEEK;
    }

    /** Fenster für `rate()`: mindestens 5 Minuten, damit bei 30 Sekunden Abstand genug Messwerte darin liegen. */
    public function window(): int
    {
        return max(300, $this->step);
    }

    private static function create(int $start, int $end): self
    {
        $step = max(30, (int) (ceil(($end - $start) / self::POINTS / 30) * 30));
        // Runden, damit gleiche Anfragen den Zwischenspeicher treffen, ohne dass lange Verläufe Stunden vor «jetzt» enden.
        $grid = $end - $start > self::DAY ? 300 : 30;
        $rounded = intdiv($end, $grid) * $grid;

        return new self(max(0, $rounded - ($end - $start)), $rounded, $step);
    }

    private static function parse(?string $value): int
    {
        $date = $value === null || $value === '' ? false : date_create_immutable($value);
        if ($date === false) {
            throw new \InvalidArgumentException('Ungültiges Datum.');
        }

        return $date->getTimestamp();
    }
}
