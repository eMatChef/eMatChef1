<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

use App\Service\SystemMonitoring\MetricPanel as P;
use App\Service\SystemMonitoring\MetricQuery as Q;

/**
 * Fester Abfragekatalog des Systemmonitorings. Das ist die einzige Stelle mit PromQL und mit Namen von Messwerten.
 * Die Grenzwerte dienen der Anzeige und entsprechen den Alarmregeln unter `deploy/monitoring/`.
 */
final class MetricCatalog
{
    public const TABS = ['overview', 'server', 'api', 'database', 'jobs', 'backups'];

    /** Umgebungen für den Filter. */
    public const SCOPE_QUERY = 'count by (environment) (up{environment!=""})';

    private const WEEK = 604800;
    private const HOUR = 3600;

    private const ERRORS = 'ematchef_http_requests_total{{env},status=~"5.."}';
    private const REAL_DATABASES = 'datname!~"template.*|postgres|"';

    /** @return list<P> */
    public function panels(string $tab): array
    {
        return match ($tab) {
            'overview' => $this->overview(),
            'server' => $this->server(),
            'api' => $this->api(),
            'database' => $this->database(),
            'jobs' => $this->jobs(),
            'backups' => $this->backups(),
            default => [],
        };
    }

    /** @return list<P> */
    private function overview(): array
    {
        return [
            // Bei Prüfungen von aussen (service="web") zählt das Ergebnis der Prüfung, nicht die Erreichbarkeit des Prüfers.
            new P('services', P::KIND_TABLE, [
                new Q('up', Q::UNIT_OK, 'min by (service, instance) (probe_success{{env}} or up{{env},service!="web"})'),
            ], ['service', 'instance']),
            $this->requestRate(),
            $this->errorRate(),
            new P('latency_p95', P::KIND_STAT, [new Q('value', Q::UNIT_SECONDS, 'max(ematchef:http_request_duration_seconds:p95_5m{{env}})', 0.5, 2, 'sum(ematchef:http_requests:rate5m{{env}}) * 300 >= 20')]),
            new P('cpu_max', P::KIND_STAT, [new Q('value', Q::UNIT_PERCENT, '100 * max(ematchef:node_cpu_used:ratio{{env}})', 75, 90)]),
            new P('memory_max', P::KIND_STAT, [new Q('value', Q::UNIT_PERCENT, '100 * max(ematchef:node_memory_used:ratio{{env}})', 80, 95)]),
            new P('disk_max', P::KIND_STAT, [new Q('value', Q::UNIT_PERCENT, '100 * max(ematchef:node_disk_used:ratio{{env}})', 75, 90)]),
            new P('connections_max', P::KIND_STAT, [new Q('value', Q::UNIT_PERCENT, '100 * max(ematchef:postgres_connections_used:ratio{{env}})', 75, 90)]),
            new P('backup_age', P::KIND_STAT, [
                new Q('value', Q::UNIT_AGE, 'max(time() - ematchef_backup_last_success_timestamp_seconds{{env},location="external"})', 26 * self::HOUR, 48 * self::HOUR),
            ]),
            new P('jobs_failed', P::KIND_STAT, [
                new Q('value', Q::UNIT_COUNT, 'sum(ematchef_job_last_exit_code{{env}} != bool 0)', 1),
            ]),
            $this->latency(),
            new P('request_history', P::KIND_SERIES, [
                new Q('requests', Q::UNIT_PER_SECOND, 'sum(avg_over_time(ematchef:http_requests:rate5m{{env}}[{window}]))'),
            ]),
        ];
    }

    /** @return list<P> */
    private function server(): array
    {
        $devices = 'device!~"lo|veth.*|docker.*|br-.*"';
        $container = '{{env},container!=""}';
        $byContainer = 'by (instance, project, container)';

        return [
            new P('servers', P::KIND_TABLE, [
                new Q('up', Q::UNIT_OK, 'min by (instance) (up{{env},service="node"})'),
                new Q('cpu', Q::UNIT_PERCENT, '100 * max by (instance) (ematchef:node_cpu_used:ratio{{env}})', 75, 90),
                new Q('memory', Q::UNIT_PERCENT, '100 * max by (instance) (ematchef:node_memory_used:ratio{{env}})', 80, 95),
                new Q('disk', Q::UNIT_PERCENT, '100 * max by (instance) (ematchef:node_disk_used:ratio{{env}})', 75, 90),
                new Q('load', Q::UNIT_COUNT, 'max by (instance) (node_load5{{env}})'),
                new Q('uptime', Q::UNIT_AGE, 'max by (instance) (time() - node_boot_time_seconds{{env}})'),
            ], ['instance']),
            $this->ratioHistory('cpu', 'ematchef:node_cpu_used:ratio', 75, 90),
            $this->ratioHistory('memory', 'ematchef:node_memory_used:ratio', 80, 95),
            $this->ratioHistory('disk', 'ematchef:node_disk_used:ratio', 75, 90),
            new P('network_in', P::KIND_SERIES, [
                new Q('network_in', Q::UNIT_BYTES_PER_SECOND, 'sum by (instance) (rate(node_network_receive_bytes_total{{env},' . $devices . '}[{window}]))'),
            ], ['instance']),
            new P('network_out', P::KIND_SERIES, [
                new Q('network_out', Q::UNIT_BYTES_PER_SECOND, 'sum by (instance) (rate(node_network_transmit_bytes_total{{env},' . $devices . '}[{window}]))'),
            ], ['instance']),
            new P('containers', P::KIND_TABLE, [
                new Q('cpu', Q::UNIT_PERCENT, '100 * sum ' . $byContainer . ' (rate(container_cpu_usage_seconds_total' . $container . '[5m]))'),
                new Q('memory', Q::UNIT_BYTES, 'sum ' . $byContainer . ' (container_memory_working_set_bytes' . $container . ')'),
                new Q('uptime', Q::UNIT_AGE, 'min ' . $byContainer . ' (time() - container_start_time_seconds' . $container . ')'),
                new Q('restarts', Q::UNIT_COUNT, 'sum ' . $byContainer . ' (changes(container_start_time_seconds' . $container . '[{range}]))'),
            ], ['instance', 'container'], ['project'], self::WEEK),
        ];
    }

    /** @return list<P> */
    private function api(): array
    {
        // Stündlich verdichtet: Über die Rohwerte aller Routen wären lange Zeiträume zu gross.
        $requests = 'sum by (route) (sum_over_time(ematchef:http_requests_by_route:increase1h{{env}}[{range}]))';
        $seconds = 'sum by (route) (sum_over_time(ematchef:http_request_seconds_by_route:increase1h{{env}}[{range}]))';

        return [
            $this->requestRate(),
            $this->errorRate(),
            $this->latency(),
            new P('status_codes', P::KIND_SERIES, [
                new Q('requests', Q::UNIT_PER_SECOND, 'sum by (status_class) (avg_over_time(ematchef:http_requests_by_status:rate5m{{env}}[{window}]))'),
            ], ['status_class']),
            new P('requests_by_instance', P::KIND_SERIES, [
                new Q('requests', Q::UNIT_PER_SECOND, 'sum by (instance) (avg_over_time(ematchef:http_requests:rate5m{{env}}[{window}]))'),
            ], ['instance']),
            $this->ratioHistory('php_processes', 'ematchef:php_fpm_processes_used:ratio', 75, 90),
            new P('slowest_routes', P::KIND_TABLE, [
                new Q('mean', Q::UNIT_SECONDS, 'topk(15, ' . $seconds . ' / (' . $requests . ' > 0))'),
                new Q('requests', Q::UNIT_COUNT, $requests . ' and topk(15, ' . $seconds . ' / (' . $requests . ' > 0))'),
            ], ['route'], [], null, self::HOUR),
            new P('busiest_routes', P::KIND_TABLE, [
                new Q('requests', Q::UNIT_COUNT, 'topk(15, ' . $requests . ' > 0)'),
            ], ['route'], [], null, self::HOUR),
            new P('failing_routes', P::KIND_TABLE, [
                new Q('errors', Q::UNIT_COUNT, 'topk(15, sum by (route, method) (increase(' . self::ERRORS . '[{range}])) > 0)'),
            ], ['route', 'method'], [], self::WEEK),
        ];
    }

    /** @return list<P> */
    private function database(): array
    {
        $size = 'max by (instance, datname) (pg_database_size_bytes{{env},' . self::REAL_DATABASES . '})';
        $tables = 'topk(15, max by (instance, relname) (pg_stat_user_tables_table_size_bytes{{env}}))';

        return [
            new P('databases', P::KIND_TABLE, [
                new Q('size', Q::UNIT_BYTES, $size),
                new Q('growth', Q::UNIT_BYTES, 'max by (instance, datname) (delta(pg_database_size_bytes{{env},' . self::REAL_DATABASES . '}[{range}]))'),
                new Q('deadlocks', Q::UNIT_COUNT, 'sum by (instance, datname) (increase(pg_stat_database_deadlocks{{env},' . self::REAL_DATABASES . '}[{range}]))', 1),
                new Q('locks', Q::UNIT_COUNT, 'sum by (instance, datname) (pg_locks_count{{env},' . self::REAL_DATABASES . '})'),
                new Q('longest_transaction', Q::UNIT_SECONDS, 'max by (instance, datname) (pg_stat_activity_max_tx_duration{{env},' . self::REAL_DATABASES . '})', 300),
            ], ['instance', 'datname']),
            $this->ratioHistory('connections', 'ematchef:postgres_connections_used:ratio', 75, 90),
            new P('database_size', P::KIND_SERIES, [new Q('size', Q::UNIT_BYTES, $size)], ['instance', 'datname']),
            new P('largest_tables', P::KIND_TABLE, [
                new Q('table', Q::UNIT_BYTES, $tables),
                new Q('index', Q::UNIT_BYTES, 'max by (instance, relname) (pg_stat_user_tables_index_size_bytes{{env}}) and ' . $tables),
            ], ['instance', 'relname']),
        ];
    }

    /** @return list<P> */
    private function jobs(): array
    {
        return [
            new P('scheduled_jobs', P::KIND_TABLE, [
                new Q('ok', Q::UNIT_OK, 'max by (instance, job_name) (ematchef_job_last_exit_code{{env}}) == bool 0', 1),
                new Q('last_run', Q::UNIT_AGE, 'time() - max by (instance, job_name) (ematchef_job_last_run_timestamp_seconds{{env}} > 0)'),
                new Q('last_success', Q::UNIT_AGE, 'time() - max by (instance, job_name) (ematchef_job_last_success_timestamp_seconds{{env}} > 0)'),
                new Q('duration', Q::UNIT_SECONDS, 'max by (instance, job_name) (ematchef_job_duration_seconds{{env}})'),
            ], ['instance', 'job_name']),
        ];
    }

    /** @return list<P> */
    private function backups(): array
    {
        $by = 'by (instance, location, target)';

        return [
            // Der Name des Ziels unterscheidet nur die Zeilen; angezeigt wird «lokal» oder «extern».
            new P('backups', P::KIND_TABLE, [
                new Q('ok', Q::UNIT_OK, 'min ' . $by . ' (ematchef_backup_last_run_success{{env}})', 1),
                new Q('last_success', Q::UNIT_AGE, 'time() - max ' . $by . ' (ematchef_backup_last_success_timestamp_seconds{{env}} > 0)', 26 * self::HOUR, 48 * self::HOUR),
                new Q('size', Q::UNIT_BYTES, 'max ' . $by . ' (ematchef_backup_size_bytes{{env}})'),
                new Q('duration', Q::UNIT_SECONDS, 'max ' . $by . ' (ematchef_backup_duration_seconds{{env}})'),
                new Q('count', Q::UNIT_COUNT, 'max ' . $by . ' (ematchef_backup_count{{env}})'),
                new Q('restore_test', Q::UNIT_AGE, 'time() - max ' . $by . ' (ematchef_backup_restore_test_timestamp_seconds{{env}} > 0)'),
            ], ['instance', 'location'], ['target']),
            new P('backup_size', P::KIND_SERIES, [
                new Q('size', Q::UNIT_BYTES, 'max ' . $by . ' (ematchef_backup_size_bytes{{env}})'),
            ], ['instance', 'location'], ['target']),
        ];
    }

    private function requestRate(): P
    {
        return new P('request_rate', P::KIND_STAT, [new Q('value', Q::UNIT_PER_SECOND, 'sum(ematchef:http_requests:rate5m{{env}})')]);
    }

    /** Grenzwerte erst ab 100 Anfragen in 5 Minuten, sonst färbt nachts ein einzelner Fehler die Anzeige rot. */
    private function errorRate(): P
    {
        return new P('error_rate', P::KIND_STAT, [new Q(
            'value',
            Q::UNIT_PERCENT,
            '100 * max(ematchef:http_errors_5xx:ratio5m{{env}})',
            1,
            5,
            'sum(ematchef:http_requests:rate5m{{env}}) * 300 >= 100',
        )]);
    }

    private function latency(): P
    {
        $quantile = static fn (string $name): string => 'max(avg_over_time(ematchef:http_request_duration_seconds:' . $name . '_5m{{env}}[{window}]))';

        return new P('latency', P::KIND_SERIES, [
            new Q('p50', Q::UNIT_SECONDS, $quantile('p50')),
            new Q('p95', Q::UNIT_SECONDS, $quantile('p95'), 0.5, 2),
            new Q('p99', Q::UNIT_SECONDS, $quantile('p99')),
        ]);
    }

    private function ratioHistory(string $id, string $metric, float $warning, float $critical): P
    {
        return new P($id, P::KIND_SERIES, [
            new Q($id, Q::UNIT_PERCENT, '100 * max by (instance) (avg_over_time(' . $metric . '{{env}}[{window}]))', $warning, $critical),
        ], ['instance']);
    }
}
