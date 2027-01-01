<?php

declare(strict_types=1);

namespace App\Service\Monitoring;

/** Zähler, die alle PHP-Prozesse einer Instanz gemeinsam hochzählen. */
interface MetricsCounters
{
    public function increment(string $key, int $step = 1): void;

    /** @return iterable<string, int> */
    public function all(string $prefix): iterable;
}
