<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Lesender Zugriff auf die Prometheus-HTTP-API. Abfragen kommen nur aus {@see MetricCatalog}, nie vom Browser.
 * Fehlertexte von Prometheus bleiben im Log, weil sie Adressen und Abfragen enthalten.
 *
 * @phpstan-type Sample array{labels: array<string, string>, points: list<array{0: int, 1: float}>}
 */
final class PrometheusClient
{
    private const TIMEOUT_SECONDS = 4.0;
    private const MAX_DURATION_SECONDS = 10.0;

    private readonly string $baseUrl;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(SYSTEM_MONITORING_PROMETHEUS_URL)%')]
        string $baseUrl = '',
    ) {
        $this->baseUrl = rtrim(trim($baseUrl), '/');
    }

    public function isConfigured(): bool
    {
        return $this->baseUrl !== '';
    }

    /**
     * Führt alle Abfragen gleichzeitig aus. Mit `start`, `end` und `step` liefert Prometheus einen Verlauf, sonst den Wert zum
     * Zeitpunkt `time`.
     *
     * @param array<string, array{query: string, time?: int, start?: int, end?: int, step?: int}> $queries
     *
     * @return array<string, list<Sample>>
     *
     * @throws PrometheusUnavailableException
     */
    public function run(array $queries): array
    {
        if (!$this->isConfigured()) {
            throw new PrometheusUnavailableException('not_configured');
        }

        /** @var array<string, ResponseInterface> $responses */
        $responses = [];
        $results = [];
        try {
            foreach ($queries as $key => $params) {
                $path = isset($params['start']) ? '/api/v1/query_range' : '/api/v1/query';
                $responses[$key] = $this->httpClient->request('POST', $this->baseUrl . $path, [
                    'body' => $params,
                    'timeout' => self::TIMEOUT_SECONDS,
                    'max_duration' => self::MAX_DURATION_SECONDS,
                    'max_redirects' => 0,
                ]);
            }
            $failure = null;
            foreach ($responses as $key => $response) {
                try {
                    $results[$key] = self::parse($response->toArray());
                } catch (HttpExceptionInterface $e) {
                    // Prometheus lehnt eine einzelne Abfrage ab: Nur dieses Feld bleibt ohne Messwerte.
                    $this->logger->warning('Systemmonitoring: Abfrage abgelehnt', ['query' => $key, 'exception' => $e]);
                    $results[$key] = [];
                    $failure = [$e, ($failure[1] ?? 0) + 1];
                }
            }
            if ($failure !== null && $failure[1] === \count($responses)) {
                throw $failure[0];
            }
        } catch (ExceptionInterface | \UnexpectedValueException $e) {
            foreach ($responses as $response) {
                $response->cancel();
            }
            $this->logger->warning('Systemmonitoring: Prometheus-Abfrage fehlgeschlagen', ['exception' => $e]);

            throw new PrometheusUnavailableException('unreachable', 0, $e);
        }

        return $results;
    }

    /**
     * @param array<mixed> $payload
     *
     * @return list<Sample>
     */
    private static function parse(array $payload): array
    {
        $result = $payload['data']['result'] ?? null;
        if (($payload['status'] ?? null) !== 'success' || !\is_array($result)) {
            throw new \UnexpectedValueException('Unerwartete Antwort von Prometheus.');
        }

        $samples = [];
        foreach ($result as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $points = [];
            foreach ($row['values'] ?? [$row['value'] ?? null] as $point) {
                // NaN und ±Inf (z. B. Quantil ohne Anfragen) sind keine Messwerte.
                if (\is_array($point) && is_numeric($point[1] ?? null)) {
                    $points[] = [(int) $point[0], (float) $point[1]];
                }
            }
            if ($points !== []) {
                $samples[] = ['labels' => array_map('strval', $row['metric'] ?? []), 'points' => $points];
            }
        }

        return $samples;
    }
}
