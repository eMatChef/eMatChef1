<?php

declare(strict_types=1);

namespace App\Service\Monitoring;

/**
 * Anzahl und Dauer der API-Anfragen je Route für Prometheus (deploy/monitoring/README.md).
 * Labels sind nur Routenname, Methode und Status, nie URL, Benutzer-, Department- oder Material-IDs.
 */
final class ApiMetricsStore
{
    private const PREFIX = 'ematchef_api_metrics|';

    /** Obergrenzen in Sekunden; 0.5 und 2 sind die Alarmgrenzen. */
    private const BUCKETS = ['0.05', '0.1', '0.25', '0.5', '1', '2', '5', '10', '+Inf'];

    private const METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private readonly MetricsCounters $counters,
    ) {}

    public function record(?string $route, string $method, int $status, float $seconds): void
    {
        $seconds = max(0.0, $seconds);
        $method = \in_array($method, self::METHODS, true) ? $method : 'OTHER';
        $series = ($route ?? 'none').'|'.$method;

        $this->counters->increment(self::PREFIX.'count|'.$series.'|'.$status);
        $this->counters->increment(self::PREFIX.'bucket|'.$series.'|'.$this->bucketOf($seconds));
        $this->counters->increment(self::PREFIX.'micros|'.$series.'|', (int) round($seconds * 1_000_000));
    }

    /** Prometheus-Textformat. */
    public function render(): string
    {
        $counts = [];
        $buckets = [];
        $micros = [];
        foreach ($this->counters->all(self::PREFIX) as $key => $value) {
            [, $kind, $route, $method, $detail] = explode('|', $key);
            $labels = \sprintf('route="%s",method="%s"', $route, $method);
            match ($kind) {
                'count' => $counts[$labels][$detail] = $value,
                'bucket' => $buckets[$labels][$detail] = $value,
                default => $micros[$labels] = $value,
            };
        }
        ksort($counts);
        ksort($buckets);

        $lines = [
            '# HELP ematchef_http_requests_total Beantwortete Anfragen je Route, Methode und Statuscode.',
            '# TYPE ematchef_http_requests_total counter',
        ];
        foreach ($counts as $labels => $byStatus) {
            ksort($byStatus);
            foreach ($byStatus as $status => $count) {
                $lines[] = \sprintf('ematchef_http_requests_total{%s,status="%s"} %d', $labels, $status, $count);
            }
        }

        $lines[] = '# HELP ematchef_http_request_duration_seconds Dauer der Anfragen je Route und Methode.';
        $lines[] = '# TYPE ematchef_http_request_duration_seconds histogram';
        foreach ($buckets as $labels => $byBound) {
            $total = 0;
            foreach (self::BUCKETS as $bound) {
                $total += $byBound[$bound] ?? 0;
                $lines[] = \sprintf('ematchef_http_request_duration_seconds_bucket{%s,le="%s"} %d', $labels, $bound, $total);
            }
            $lines[] = \sprintf('ematchef_http_request_duration_seconds_sum{%s} %.6F', $labels, ($micros[$labels] ?? 0) / 1_000_000);
            $lines[] = \sprintf('ematchef_http_request_duration_seconds_count{%s} %d', $labels, $total);
        }

        return implode("\n", $lines)."\n";
    }

    private function bucketOf(float $seconds): string
    {
        foreach (self::BUCKETS as $bound) {
            if ($bound !== '+Inf' && $seconds <= (float) $bound) {
                return $bound;
            }
        }

        return '+Inf';
    }
}
