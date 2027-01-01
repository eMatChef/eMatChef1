<?php

declare(strict_types=1);

namespace App\Tests\Service\Monitoring;

use App\EventSubscriber\ApiMetricsSubscriber;
use App\Service\Monitoring\ApiMetricsStore;
use App\Service\Monitoring\MetricsCounters;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ApiMetricsStoreTest extends TestCase
{
    private ApiMetricsStore $store;

    protected function setUp(): void
    {
        $this->store = new ApiMetricsStore(new class implements MetricsCounters {
            /** @var array<string, int> */
            private array $values = [];

            public function increment(string $key, int $step = 1): void
            {
                $this->values[$key] = ($this->values[$key] ?? 0) + $step;
            }

            public function all(string $prefix): iterable
            {
                return $this->values;
            }
        });
    }

    public function testCountsRequestsAndCumulatesBuckets(): void
    {
        $this->store->record('api_materials_list', 'GET', 200, 0.5);
        $this->store->record('api_materials_list', 'GET', 200, 0.03);
        $this->store->record('api_materials_list', 'GET', 500, 12.0);

        $lines = explode("\n", $this->store->render());

        $labels = 'route="api_materials_list",method="GET"';
        self::assertContains("ematchef_http_requests_total{{$labels},status=\"200\"} 2", $lines);
        self::assertContains("ematchef_http_requests_total{{$labels},status=\"500\"} 1", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_bucket{{$labels},le=\"0.25\"} 1", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_bucket{{$labels},le=\"0.5\"} 2", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_bucket{{$labels},le=\"10\"} 2", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_bucket{{$labels},le=\"+Inf\"} 3", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_sum{{$labels}} 12.530000", $lines);
        self::assertContains("ematchef_http_request_duration_seconds_count{{$labels}} 3", $lines);
    }

    public function testNeverExposesUrlOrIds(): void
    {
        $request = Request::create('/api/departments/geheim-42/materials?user=7', 'GET');
        $request->attributes->set('_route', 'api_materials_list');
        $this->terminate($request, 200);
        $this->terminate(Request::create('/api/unbekannt/geheim-42', 'PROPFIND'), 404);

        $output = $this->store->render();

        self::assertStringNotContainsString('geheim', $output);
        self::assertStringContainsString('route="api_materials_list",method="GET",status="200"', $output);
        self::assertStringContainsString('route="none",method="OTHER",status="404"', $output);
    }

    public function testIgnoresHealthChecksAndPreflight(): void
    {
        $health = Request::create('/api/health');
        $health->attributes->set('_route', 'api_health_check');
        $this->terminate($health, 503);
        $this->terminate(Request::create('/api/materials', 'OPTIONS'), 204);

        self::assertStringNotContainsString('ematchef_http_requests_total{', $this->store->render());
    }

    private function terminate(Request $request, int $status): void
    {
        (new ApiMetricsSubscriber($this->store))->onKernelTerminate(
            new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, new Response('', $status)),
        );
    }
}
