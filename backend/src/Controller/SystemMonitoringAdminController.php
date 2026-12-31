<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\SystemMonitoring\MetricCatalog;
use App\Service\SystemMonitoring\MonitoringRange;
use App\Service\SystemMonitoring\PrometheusUnavailableException;
use App\Service\SystemMonitoring\SystemMonitoringService;
use App\Service\SystemMonitoring\SystemUsageStatistics;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Betriebszustand für Superadmins. Fehlen Messwerte, antwortet die API mit `available: false` statt mit einem Fehler. */
#[Route('/api/admin/system-monitoring', name: 'api_admin_system_monitoring_')]
#[IsGranted('ROLE_USER')]
final class SystemMonitoringAdminController extends AbstractController
{
    public function __construct(
        private readonly SystemMonitoringService $monitoring,
        private readonly SystemUsageStatistics $statistics,
        private readonly AdminCapabilityChecker $adminCapabilityChecker,
    ) {
    }

    #[Route('', name: 'scope', methods: ['GET'])]
    public function scope(): JsonResponse
    {
        return $this->denied() ?? new JsonResponse($this->monitoring->scope());
    }

    #[Route('/{tab}', name: 'tab', methods: ['GET'], requirements: ['tab' => '[a-z]+'])]
    public function tab(string $tab, Request $request): JsonResponse
    {
        if (($denied = $this->denied()) !== null) {
            return $denied;
        }

        $query = $request->query;
        try {
            $range = MonitoringRange::fromRequest($query->getString('range', '24h'), $query->getString('from'), $query->getString('to'), time());
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        if ($tab === 'usage') {
            return new JsonResponse(['available' => true, 'usage' => $this->statistics->usage($range)]);
        }
        if ($tab !== 'alerts' && !\in_array($tab, MetricCatalog::TABS, true)) {
            return new JsonResponse(['error' => 'Unbekannter Reiter.'], 404);
        }

        // Zahlen aus der eigenen Datenbank bleiben sichtbar, auch wenn Prometheus fehlt.
        $local = match ($tab) {
            'overview' => ['usage' => $this->statistics->overview()],
            'jobs' => ['mail' => $this->statistics->mail($range)],
            default => [],
        };

        $environment = $query->getString('environment');
        if ($environment === '') {
            return new JsonResponse(['available' => false] + $local);
        }
        if (!SystemMonitoringService::isEnvironmentName($environment)) {
            return new JsonResponse(['error' => 'Unbekannte Umgebung.'], 400);
        }

        try {
            $data = $tab === 'alerts'
                ? $this->monitoring->alerts($environment, $range)
                : $this->monitoring->tab($tab, $environment, $range, $query->getBoolean('compare'));
            if ($tab === 'overview') {
                $data['open_alerts'] = $this->monitoring->alerts($environment, $range)['open'];
            }
        } catch (PrometheusUnavailableException) {
            return new JsonResponse(['available' => false] + $local);
        }

        return new JsonResponse(['available' => true] + $data + $local);
    }

    private function denied(): ?JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 403);
        }
        if (!$this->adminCapabilityChecker->can($user, 'system_monitoring.view')) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return null;
    }
}
