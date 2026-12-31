<?php

declare(strict_types=1);

namespace App\Tests\Service\SystemMonitoring;

use App\Service\SystemMonitoring\MetricCatalog;
use App\Service\SystemMonitoring\MonitoringRange;
use App\Service\SystemMonitoring\PrometheusClient;
use App\Service\SystemMonitoring\PrometheusUnavailableException;
use App\Service\SystemMonitoring\SystemMonitoringService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SystemMonitoringServiceTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testScopeListsEnvironmentsFromLabels(): void
    {
        $service = $this->service(static fn (): MockResponse => self::vector([
            [['environment' => 'staging'], '1'],
            [['environment' => 'prod'], '1'],
            [['environment' => 'x"} or up{'], '1'],
        ]));

        self::assertSame(['configured' => true, 'available' => true, 'environments' => ['prod', 'staging']], $service->scope());
    }

    public function testWithoutAddressNothingIsQueried(): void
    {
        $service = $this->service(static fn (): MockResponse => self::fail('Keine Anfrage erwartet.'), '');

        self::assertSame(['configured' => false, 'available' => false, 'environments' => []], $service->scope());
        $this->expectException(PrometheusUnavailableException::class);
        $service->tab('overview', 'prod', $this->range('1h'), false);
    }

    public function testOutageIsReportedAndNotAnsweredFromCache(): void
    {
        $down = false;
        $service = $this->service(static function () use (&$down): MockResponse {
            return $down ? new MockResponse('', ['error' => 'Connection refused']) : self::vector([]);
        });
        $service->tab('backups', 'prod', $this->range('1h'), false);

        $down = true;
        $this->expectException(PrometheusUnavailableException::class);
        $service->tab('backups', 'prod', $this->range('24h'), false);
    }

    public function testOneRejectedQueryOnlyEmptiesItsOwnPanel(): void
    {
        $service = $this->service(static fn (string $method, string $url, array $options): MockResponse => str_contains(urldecode($options['body']), 'time() - node_boot_time')
            ? new MockResponse('{"status":"error"}', ['http_code' => 422])
            : self::vector([[['instance' => 'prod-app'], '91']]));

        $servers = $this->panel($service->tab('server', 'prod', $this->range('1h'), false), 'servers');
        self::assertSame('critical', $servers['rows'][0]['cells']['cpu']['state']);
        self::assertArrayNotHasKey('uptime', $servers['rows'][0]['cells']);
    }

    public function testMissingValuesHaveNoState(): void
    {
        $service = $this->service(static fn (): MockResponse => self::vector([]));

        $panel = $this->panel($service->tab('overview', 'prod', $this->range('1h'), false), 'cpu_max');
        self::assertNull($panel['value']);
        self::assertSame('none', $panel['state']);
    }

    public function testNotANumberCountsAsMissing(): void
    {
        $service = $this->service(static fn (): MockResponse => self::vector([[[], 'NaN']]));

        self::assertNull($this->panel($service->tab('overview', 'prod', $this->range('1h'), false), 'latency_p95')['value']);
    }

    /** @return iterable<string, array{bool, string|null}> */
    public static function errorRateCases(): iterable
    {
        yield 'genug Anfragen' => [true, 'critical'];
        yield 'zu wenige Anfragen' => [false, null];
    }

    #[DataProvider('errorRateCases')]
    public function testErrorRateIsOnlyRatedWithEnoughRequests(bool $enough, ?string $state): void
    {
        $service = $this->service(static fn (string $method, string $url, array $options): MockResponse => str_contains(urldecode($options['body']), '* 300 >= 100') && !$enough
            ? self::vector([])
            : self::vector([[[], '50']]));

        $panel = $this->panel($service->tab('api', 'prod', $this->range('1h'), false), 'error_rate');
        self::assertSame(50.0, $panel['value']);
        self::assertSame($state, $panel['state']);
    }

    public function testOnlyListedAndHarmlessLabelsAreReturned(): void
    {
        $service = $this->service(static fn (): MockResponse => self::vector([
            [['instance' => 'prod-app', 'location' => 'external', 'target' => 'geheim-a', 'path' => '/srv/x'], '1'],
            [['instance' => 'prod-app', 'location' => 'external', 'target' => 'geheim-b'], '0'],
        ]));

        $data = $service->tab('backups', 'prod', $this->range('1h'), false);
        self::assertStringNotContainsString('geheim', (string) json_encode($data));
        $rows = $this->panel($data, 'backups')['rows'];
        self::assertCount(2, $rows, 'Zwei Ziele bleiben zwei Zeilen, damit ein fehlgeschlagenes sichtbar ist.');
        self::assertSame(['instance' => 'prod-app', 'location' => 'external'], $rows[1]['labels']);
        self::assertSame('warning', $rows[1]['cells']['ok']['state'], 'Gleich wie die Alarmregel BackupFailed.');
    }

    /** @return iterable<array{string, string|null}> */
    public static function labels(): iterable
    {
        yield ['prod-app', 'prod-app'];
        yield ['api.ematchef.ch', 'api.ematchef.ch'];
        yield ['api_materials_list', 'api_materials_list'];
        yield ['10.1.2.3', null];
        yield ['10.1.2.3:9100', null];
        yield ['db-host:9187', null];
        yield ['fd00::1', null];
        yield ['/var/lib/data', null];
        yield ['user@host', null];
        yield ['', null];
    }

    #[DataProvider('labels')]
    public function testSafeLabel(string $value, ?string $expected): void
    {
        self::assertSame($expected, SystemMonitoringService::safeLabel($value));
    }

    public function testComparisonShiftsPreviousWeekOntoTheSameAxis(): void
    {
        $range = $this->range('24h');
        $service = $this->service(static function (string $method, string $url, array $options): MockResponse {
            parse_str($options['body'], $body);

            return isset($body['start']) ? self::matrix([[['instance' => 'prod-app'], [[(int) $body['start'], '5']]]]) : self::vector([]);
        });

        $series = $this->panel($service->tab('server', 'prod', $range, true), 'cpu')['series'];
        self::assertSame([false, true], array_column($series, 'previous_week'));
        self::assertSame($range->start, $series[0]['points'][0][0]);
        self::assertSame($range->start, $series[1]['points'][0][0]);
        self::assertFalse($service->tab('server', 'prod', $this->range('30d'), true)['compared']);
    }

    public function testAlertsAreSplitIntoOpenAndPast(): void
    {
        $range = $this->range('1h');
        $times = [$range->start + 300, $range->start + 330, $range->end - 30, $range->end];
        $labels = ['alertname' => 'HostCpuHigh', 'severity' => 'critical', 'instance' => '10.0.0.1:9100'];
        $firing = true;
        $service = $this->service(static function (string $method, string $url) use ($labels, $times, &$firing): MockResponse {
            return str_ends_with($url, 'query_range')
                ? self::matrix([[$labels, array_map(static fn (int $t): array => [$t, '1'], $times)]])
                : self::vector($firing ? [[$labels, '1']] : []);
        });

        $data = $service->alerts('prod', $range);
        self::assertSame(1, $data['open']);
        self::assertSame([true, false], array_column($data['alerts'], 'open'));
        self::assertSame([$range->end - 30, $range->start + 300], array_column($data['alerts'], 'started_at'));
        self::assertSame([null, $range->start + 330], array_column($data['alerts'], 'ended_at'));
        self::assertNull($data['alerts'][0]['instance']);

        $firing = false;
        self::assertSame(0, $service->alerts('prod', $this->range('24h'))['open'], 'Gerade beendet ist nicht mehr offen.');
    }

    public function testEveryQueryIsLimitedToTheEnvironment(): void
    {
        $catalog = new MetricCatalog();
        foreach (MetricCatalog::TABS as $tab) {
            $panels = $catalog->panels($tab);
            self::assertNotSame([], $panels);
            foreach ($panels as $panel) {
                foreach ($panel->queries as $query) {
                    self::assertStringContainsString('{env}', $query->promql, $tab . '/' . $panel->id . '/' . $query->id);
                }
            }
        }
    }

    public function testRangeLimits(): void
    {
        self::assertSame(120, intdiv($this->range('1y')->seconds(), $this->range('1y')->step));
        self::assertLessThanOrEqual(300, self::NOW - $this->range('1y')->end, 'Auch lange Verläufe reichen bis jetzt.');
        foreach ([['2h', null, null], ['custom', null, null], ['custom', '2020-01-01', '2026-01-01'], ['custom', 'unsinn', '2026-01-01']] as [$range, $from, $to]) {
            try {
                MonitoringRange::fromRequest($range, $from, $to, self::NOW);
                self::fail('Zeitraum hätte abgelehnt werden müssen: ' . $range);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function range(string $range): MonitoringRange
    {
        return MonitoringRange::fromRequest($range, null, null, self::NOW);
    }

    private function service(callable $responses, string $url = 'http://prometheus.test'): SystemMonitoringService
    {
        return new SystemMonitoringService(
            new PrometheusClient(new MockHttpClient($responses), new NullLogger(), $url),
            new MetricCatalog(),
            new ArrayAdapter(),
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function panel(array $data, string $id): array
    {
        return array_column($data['panels'], null, 'id')[$id];
    }

    /** @param list<array{array<string, string>, string}> $rows */
    private static function vector(array $rows): MockResponse
    {
        return self::success(array_map(static fn (array $row): array => ['metric' => (object) $row[0], 'value' => [self::NOW, $row[1]]], $rows));
    }

    /** @param list<array{array<string, string>, list<array{int, string}>}> $rows */
    private static function matrix(array $rows): MockResponse
    {
        return self::success(array_map(static fn (array $row): array => ['metric' => (object) $row[0], 'values' => $row[1]], $rows));
    }

    /** @param list<array<string, mixed>> $result */
    private static function success(array $result): MockResponse
    {
        return new MockResponse((string) json_encode(['status' => 'success', 'data' => ['result' => $result]]));
    }
}
