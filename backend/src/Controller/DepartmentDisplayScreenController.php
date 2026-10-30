<?php

namespace App\Controller;

use App\Entity\DepartmentDisplayScreen;
use App\Entity\User;
use App\Service\Display\DepartmentDisplayDataService;
use App\Service\Display\DepartmentDisplayScreenService;
use App\Service\Display\DisplayLiveDataService;
use App\Service\Display\DisplayMapDataService;
use App\Service\Display\DisplayPairingService;
use App\Service\Display\Layout\DisplayLayoutException;
use App\Service\Display\Layout\DisplayLayoutService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/display-screens', name: 'api_department_display_screens_')]
class DepartmentDisplayScreenController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DepartmentDisplayScreenService $displayScreenService,
        private DepartmentDisplayDataService $displayDataService,
        private DisplayPairingService $pairingService,
        private DisplayLayoutService $layoutService,
        private DisplayMapDataService $mapData,
        private DisplayLiveDataService $liveData,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(string $departmentId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screens = $this->displayScreenService->listForDepartment($departmentId, true);
        $rows = array_map(
            fn (DepartmentDisplayScreen $s) => $this->displayScreenService->serializeForSettings($s),
            $screens,
        );

        return new JsonResponse($rows);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(string $departmentId, Request $request): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $name = trim((string) ($data['name'] ?? ''));

        // Infoscreen ohne Gerät: optional gleich mit Vorlage ("blank" = leer) oder als Kopie eines anderen Infoscreens.
        $templateId = isset($data['template_id']) ? (string) $data['template_id'] : null;
        $sourceId = isset($data['source_screen_id']) ? (string) $data['source_screen_id'] : null;
        $seeded = $templateId !== null || $sourceId !== null;
        try {
            $seed = $seeded ? $this->layoutService->seed($departmentId, $templateId, $sourceId) : null;
        } catch (DisplayLayoutException $e) {
            return new JsonResponse(['error' => $e->getMessage(), 'code' => $e->errorCode], $e->httpStatus);
        }

        try {
            $result = $this->displayScreenService->create($departmentId, $name, $user);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        if ($seed !== null) {
            $this->layoutService->initialize($result['screen'], $templateId, $sourceId, 0);
        }

        $payload = $this->displayScreenService->serializeForSettings($result['screen']);
        $payload['access_code'] = $result['access_code'];

        return new JsonResponse($payload, 201);
    }

    /**
     * Neuer Infoscreen im Department und sofortige Kopplung mit dem Fernseher (gescannter QR-Token).
     */
    #[Route('/pairing', name: 'create_and_pair', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createAndPair(string $departmentId, Request $request): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $token = is_array($data) ? trim((string) ($data['token'] ?? '')) : '';
        $name = is_array($data) ? trim((string) ($data['name'] ?? '')) : '';
        if ($token === '' || $name === '' || mb_strlen($name) > 120) {
            return new JsonResponse(['error' => 'token und name sind erforderlich'], 400);
        }

        $deviceName = is_array($data) ? trim((string) ($data['device_name'] ?? '')) : '';
        $outcome = $this->pairingService->createScreenAndApprove($token, $user, $departmentId, $name, $deviceName);
        if ($outcome['result'] !== DisplayPairingService::APPROVE_OK) {
            return match ($outcome['result']) {
                DisplayPairingService::APPROVE_FORBIDDEN => new JsonResponse(['error' => 'Keine Berechtigung'], 403),
                DisplayPairingService::APPROVE_NOT_FOUND => new JsonResponse(['error' => 'Screen nicht gefunden'], 404),
                default => new JsonResponse(['error' => 'Kopplungsanfrage abgelaufen oder bereits verwendet'], 410),
            };
        }

        return new JsonResponse($this->displayScreenService->serializeForSettings($outcome['screen']), 201);
    }

    /** Kartendaten für die Vorschau/den Editor (Verwalter): dieselben Daten wie auf dem Gerät, Pläne über die normale Medienroute. */
    #[Route('/{screenId}/map-data', name: 'map_data', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function mapDataPreview(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        return new JsonResponse($this->mapData->forScreen($screen, false));
    }

    /** Live-Daten für die Editor-Live-Vorschau (Verwalter): dieselben Daten wie auf dem Gerät. */
    #[Route('/{screenId}/live-data', name: 'live_data', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function liveDataPreview(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        return new JsonResponse($this->liveData->forScreen($screen, true));
    }

    /**
     * Vorschau für Verwalter: gleicher Payload wie der echte Infoscreen, aber über die normale
     * User-Berechtigung und ohne Display-Sitzung/Cookie.
     */
    #[Route('/{screenId}/preview-data', name: 'preview_data', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function previewData(string $departmentId, string $screenId, Request $request): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }
        if ($screen->isRevoked()) {
            return new JsonResponse(['error' => 'Screen ist widerrufen.'], 410);
        }

        // Vorschau zeigt standardmässig den Entwurf; `source=published` die aktive Revision (nie ein Gerätezustand).
        $source = $request->query->get('source') === 'published' ? 'published' : 'draft';
        $variant = $request->query->get('variant_id');

        return new JsonResponse($this->displayDataService->buildPayloadForScreen(
            $screen,
            null,
            $source,
            \is_string($variant) && $variant !== '' ? $variant : null,
        ));
    }

    #[Route('/{screenId}', name: 'update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function update(string $departmentId, string $screenId, Request $request): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $screen = $this->displayScreenService->updateSettings($screen, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return new JsonResponse($this->displayScreenService->serializeForSettings($screen));
    }

    #[Route('/{screenId}/rotate-code', name: 'rotate_code', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function rotateCode(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        try {
            $result = $this->displayScreenService->rotateAccessCode($screen);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        $payload = $this->displayScreenService->serializeForSettings($result['screen']);
        $payload['access_code'] = $result['access_code'];

        return new JsonResponse($payload);
    }

    #[Route('/{screenId}/revoke', name: 'revoke', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function revoke(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        try {
            $this->displayScreenService->revoke($screen);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return new JsonResponse($this->displayScreenService->serializeForSettings($screen));
    }

    #[Route('/{screenId}/reactivate', name: 'reactivate', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reactivate(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        try {
            $result = $this->displayScreenService->reactivate($screen);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        $payload = $this->displayScreenService->serializeForSettings($result['screen']);
        $payload['access_code'] = $result['access_code'];

        return new JsonResponse($payload);
    }

    #[Route('/{screenId}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function delete(string $departmentId, string $screenId): JsonResponse
    {
        $user = $this->requireManager($departmentId);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        $screen = $this->findScreen($departmentId, $screenId);
        if ($screen instanceof JsonResponse) {
            return $screen;
        }

        try {
            $this->displayScreenService->deletePermanently($screen, $user);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 409);
        }

        return new JsonResponse(null, 204);
    }

    private function requireManager(string $departmentId): User|JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Unauthorized'], 403);
        }

        if (!$this->displayScreenService->canManageDepartment($user, $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return $user;
    }

    private function findScreen(string $departmentId, string $screenId): DepartmentDisplayScreen|JsonResponse
    {
        $screen = $this->entityManager->getRepository(DepartmentDisplayScreen::class)->find($screenId);
        if (!$screen || $screen->getDepartmentId() !== $departmentId) {
            return new JsonResponse(['error' => 'Screen nicht gefunden'], 404);
        }

        return $screen;
    }
}
