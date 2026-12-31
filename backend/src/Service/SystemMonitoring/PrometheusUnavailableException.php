<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

/** Prometheus ist nicht eingerichtet, nicht erreichbar oder antwortet mit einem Fehler. */
final class PrometheusUnavailableException extends \RuntimeException
{
}
