<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

use Psr\Cache\CacheItemPoolInterface;

/**
 * Übersetzt Reiter, Umgebung und Zeitraum in Abfragen aus dem {@see MetricCatalog} und gibt nur freigegebene Labels weiter.
 *
 * @phpstan-import-type Sample from PrometheusClient
 */
final class SystemMonitoringService
{
    private const CACHE_SHORT = 25;
    private const CACHE_LONG = 300;
    private const STATE_ORDER = ['ok' => 0, 'warning' => 1, 'critical' => 2];
    private const ALERT_LABELS = ['alertname', 'severity', 'environment', 'service', 'instance'];
    private const ALERT_LIMIT = 200;

    public function __construct(
        private readonly PrometheusClient $prometheus,
        private readonly MetricCatalog $catalog,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * Umgebungen aus den Labels der Messwerte: Eine neue Umgebung erscheint ohne Codeänderung.
     *
     * @return array{configured: bool, available: bool, environments: list<string>}
     */
    public function scope(): array
    {
        if (!$this->prometheus->isConfigured()) {
            return ['configured' => false, 'available' => false, 'environments' => []];
        }
        try {
            $samples = $this->cached('scope', self::CACHE_SHORT, fn (): array => $this->prometheus->run([
                'scope' => ['query' => MetricCatalog::SCOPE_QUERY],
            ])['scope']);
        } catch (PrometheusUnavailableException) {
            return ['configured' => true, 'available' => false, 'environments' => []];
        }
        $environments = array_values(array_unique(array_filter(array_map(
            static fn (array $sample): string => $sample['labels']['environment'] ?? '',
            $samples,
        ), self::isEnvironmentName(...))));
        sort($environments);

        return ['configured' => true, 'available' => true, 'environments' => $environments];
    }

    public static function isEnvironmentName(string $name): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/D', $name) === 1;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PrometheusUnavailableException
     */
    public function tab(string $tab, string $environment, MonitoringRange $range, bool $compare): array
    {
        $compare = $compare && $range->canCompare();
        $key = implode('.', ['tab', $tab, $environment, $range->start, $range->end, $compare ? '1' : '0']);

        return $this->cached($key, $this->ttl($range), fn (): array => $this->loadTab($tab, $environment, $range, $compare));
    }

    /**
     * Offene und vergangene Meldungen aus dem Verlauf von `ALERTS`.
     *
     * @return array<string, mixed>
     *
     * @throws PrometheusUnavailableException
     */
    public function alerts(string $environment, MonitoringRange $range): array
    {
        $key = implode('.', ['alerts', $environment, $range->start, $range->end]);

        return $this->cached($key, $this->ttl($range), function () use ($environment, $range): array {
            // Feinere Auflösung als bei Verläufen; max_over_time erfasst auch Meldungen zwischen zwei Punkten.
            $step = max(30, (int) ceil($range->seconds() / 2000));
            $window = max(120, $step); // Lücken zwischen zwei Auswertungen der Alarmregeln überbrücken
            $by = 'max by (' . implode(', ', self::ALERT_LABELS) . ')';
            $firing = 'ALERTS{environment="' . $environment . '",alertstate="firing",severity=~"warning|critical"}';
            $results = $this->prometheus->run([
                'history' => [
                    'query' => $by . ' (max_over_time(' . $firing . '[' . $window . 's]))',
                    'start' => $range->start,
                    'end' => $range->end,
                    'step' => $step,
                ],
                // Bei langen Zeiträumen ist der Verlauf zu grob, um zu sagen, was jetzt noch offen ist.
                'now' => ['query' => $by . ' (' . $firing . ')', 'time' => $range->end],
            ]);
            $open = array_column($results['now'], 'labels');

            $alerts = [];
            foreach ($results['history'] as $sample) {
                array_push($alerts, ...$this->episodes($sample, $range, $step, \in_array($sample['labels'], $open)));
            }
            usort($alerts, static fn (array $a, array $b): int => [$b['open'], $b['started_at']] <=> [$a['open'], $a['started_at']]);

            return [
                'generated_at' => time(),
                'precision' => $step,
                'open' => \count(array_filter($alerts, static fn (array $alert): bool => $alert['open'])),
                'alerts' => \array_slice($alerts, 0, self::ALERT_LIMIT),
            ];
        });
    }

    /** @return array<string, mixed> */
    private function loadTab(string $tab, string $environment, MonitoringRange $range, bool $compare): array
    {
        $panels = $this->catalog->panels($tab);
        $queries = [];
        foreach ($panels as $panel) {
            $placeholders = [
                '{env}' => 'environment="' . $environment . '"',
                '{window}' => $range->window() . 's',
                '{range}' => $this->panelRange($panel, $range) . 's',
            ];
            foreach ($panel->queries as $query) {
                $key = $panel->id . '/' . $query->id;
                $promql = strtr($query->promql, $placeholders);
                if ($query->stateCondition !== null) {
                    $queries[$key . '/condition'] = ['query' => strtr($query->stateCondition, $placeholders), 'time' => $range->end];
                }
                if ($panel->kind !== MetricPanel::KIND_SERIES) {
                    $queries[$key] = ['query' => $promql, 'time' => $range->end];
                    continue;
                }
                $queries[$key] = ['query' => $promql, 'start' => $range->start, 'end' => $range->end, 'step' => $range->step];
                if ($compare) {
                    $queries[$key . '/week'] = [
                        'query' => $promql,
                        'start' => $range->start - MonitoringRange::WEEK,
                        'end' => $range->end - MonitoringRange::WEEK,
                        'step' => $range->step,
                    ];
                }
            }
        }
        $results = $this->prometheus->run($queries);

        return [
            'generated_at' => $range->end,
            'range' => ['start' => $range->start, 'end' => $range->end, 'step' => $range->step],
            'compared' => $compare,
            'panels' => array_map(fn (MetricPanel $panel): array => match ($panel->kind) {
                MetricPanel::KIND_SERIES => $this->series($panel, $results),
                MetricPanel::KIND_TABLE => $this->table($panel, $results) + ['range_seconds' => $this->panelRange($panel, $range)],
                default => $this->stat($panel, $results),
            }, $panels),
        ];
    }

    /**
     * @param array<string, list<Sample>> $results
     *
     * @return array<string, mixed>
     */
    private function stat(MetricPanel $panel, array $results): array
    {
        $query = $panel->queries[0];
        $key = $panel->id . '/' . $query->id;
        $value = $results[$key][0]['points'][0][1] ?? null;
        $rated = $query->hasState() && ($query->stateCondition === null || ($results[$key . '/condition'] ?? []) !== []);

        return $this->describe($panel) + [
            'unit' => $query->unit,
            'value' => $value,
            'state' => $value === null ? 'none' : ($rated ? $query->state($value) : null),
        ];
    }

    /**
     * @param array<string, list<Sample>> $results
     *
     * @return array<string, mixed>
     */
    private function series(MetricPanel $panel, array $results): array
    {
        $series = [];
        foreach ($panel->queries as $query) {
            foreach (['' => 0, '/week' => MonitoringRange::WEEK] as $suffix => $shift) {
                foreach ($results[$panel->id . '/' . $query->id . $suffix] ?? [] as $sample) {
                    $series[] = [
                        'query' => $query->id,
                        'labels' => $this->labels($panel, $sample['labels']),
                        'previous_week' => $shift > 0,
                        'points' => array_map(static fn (array $point): array => [$point[0] + $shift, $point[1]], $sample['points']),
                    ];
                }
            }
        }
        $limits = array_values(array_filter($panel->queries, static fn (MetricQuery $query): bool => $query->hasState()));

        return $this->describe($panel) + [
            'unit' => $panel->queries[0]->unit,
            'warning' => $limits[0]->warning ?? null,
            'critical' => $limits[0]->critical ?? null,
            'series' => $series,
        ];
    }

    /**
     * @param array<string, list<Sample>> $results
     *
     * @return array<string, mixed>
     */
    private function table(MetricPanel $panel, array $results): array
    {
        $rows = [];
        foreach ($panel->queries as $query) {
            foreach ($results[$panel->id . '/' . $query->id] ?? [] as $sample) {
                // Schlüssel aus den rohen Labels, damit zwei verborgene Namen nicht zu einer Zeile verschmelzen.
                $key = json_encode(array_map(static fn (string $label): string => $sample['labels'][$label] ?? '', [...$panel->labels, ...$panel->hiddenLabels]));
                $value = $sample['points'][0][1];
                $rows[$key] ??= ['labels' => $this->labels($panel, $sample['labels']), 'cells' => [], 'state' => null];
                $state = $query->hasState() ? $query->state($value) : null;
                $rows[$key]['cells'][$query->id] = ['value' => $value, 'state' => $state];
                if ($state !== null && (self::STATE_ORDER[$state] > (self::STATE_ORDER[$rows[$key]['state']] ?? -1))) {
                    $rows[$key]['state'] = $state;
                }
            }
        }

        return $this->describe($panel) + [
            'labels' => $panel->labels,
            'columns' => array_map(static fn (MetricQuery $query): array => ['id' => $query->id, 'unit' => $query->unit], $panel->queries),
            'rows' => array_values($rows),
        ];
    }

    private function panelRange(MetricPanel $panel, MonitoringRange $range): int
    {
        return max($panel->minRange, min($range->seconds(), $panel->maxRange ?? $range->seconds()));
    }

    /** @return array{id: string, kind: string} */
    private function describe(MetricPanel $panel): array
    {
        return ['id' => $panel->id, 'kind' => $panel->kind];
    }

    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string|null>
     */
    private function labels(MetricPanel $panel, array $labels): array
    {
        $visible = [];
        foreach ($panel->labels as $label) {
            $visible[$label] = self::safeLabel($labels[$label] ?? '');
        }

        return $visible;
    }

    /** IP-Adressen, Adressen mit Port und Pfade gehen nie an den Browser, auch wenn ein Label falsch gesetzt ist. */
    public static function safeLabel(string $value): ?string
    {
        if ($value === '' || preg_match('/\d{1,3}(\.\d{1,3}){3}|[\/\\\\@]|:\d+$|[0-9a-f]*:[0-9a-f]*:/i', $value) === 1) {
            return null;
        }

        return mb_substr($value, 0, 120);
    }

    /**
     * @param Sample $sample
     *
     * @return list<array<string, mixed>>
     */
    private function episodes(array $sample, MonitoringRange $range, int $step, bool $firing): array
    {
        $labels = [];
        foreach (self::ALERT_LABELS as $label) {
            $labels[$label] = self::safeLabel($sample['labels'][$label] ?? '');
        }

        $episodes = [];
        $start = $previous = null;
        foreach ([...array_column($sample['points'], 0), null] as $time) {
            if ($start !== null && ($time === null || $time - $previous > $step)) {
                $open = $firing && $time === null;
                $episodes[] = [
                    'name' => $labels['alertname'],
                    'severity' => $labels['severity'] === 'critical' ? 'critical' : 'warning',
                    'service' => $labels['service'],
                    'instance' => $labels['instance'],
                    'started_at' => $start,
                    // Schon zu Beginn des Zeitraums offen: Der wahre Beginn liegt davor.
                    'started_before' => $start <= $range->start,
                    'ended_at' => $open ? null : $previous,
                    'open' => $open,
                ];
                $start = null;
            }
            $start ??= $time;
            $previous = $time;
        }

        return $episodes;
    }

    private function ttl(MonitoringRange $range): int
    {
        return $range->seconds() > 86400 ? self::CACHE_LONG : self::CACHE_SHORT;
    }

    /**
     * Speichert nur erfolgreiche Antworten: Fällt Prometheus aus, erscheinen nach Ablauf keine alten Zahlen.
     *
     * @template T
     *
     * @param callable(): T $load
     *
     * @return T
     */
    private function cached(string $key, int $ttl, callable $load): mixed
    {
        $item = $this->cache->getItem('system_monitoring_' . hash('xxh128', $key));
        if ($item->isHit()) {
            return $item->get();
        }
        $value = $load();
        $this->cache->save($item->set($value)->expiresAfter($ttl));

        return $value;
    }
}
