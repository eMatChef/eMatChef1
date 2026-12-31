<?php

declare(strict_types=1);

namespace App\Service\Monitoring;

/** Ohne APCu (Kommandozeile, älteres Image) wird nichts gezählt; die Anfrage läuft normal weiter. */
final class ApcuMetricsCounters implements MetricsCounters
{
    public function increment(string $key, int $step = 1): void
    {
        if ($this->isAvailable()) {
            apcu_inc($key, $step);
        }
    }

    public function all(string $prefix): iterable
    {
        if (!$this->isAvailable()) {
            return;
        }

        foreach (new \APCUIterator('/^'.preg_quote($prefix, '/').'/', \APC_ITER_KEY | \APC_ITER_VALUE) as $entry) {
            yield (string) $entry['key'] => (int) $entry['value'];
        }
    }

    private function isAvailable(): bool
    {
        return \function_exists('apcu_enabled') && apcu_enabled();
    }
}
