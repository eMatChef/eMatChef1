<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Verlauf eines Objekts aus dem gemeinsamen Protokoll (knowledge/02_core/11_Protokoll-und-Verlauf.md).
 * Wer das Objekt sehen darf, sieht seinen Verlauf.
 */
#[Route('/api/log', name: 'api_log_')]
class LogController extends AbstractController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
        private DepartmentPermissionChecker $permissions,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        [$type, $id] = array_pad(explode(':', (string) $request->query->get('subject', ''), 2), 2, '');
        if (!isset(LogService::SUBJECT_TABLES[$type]) || $id === '') {
            return new JsonResponse(['error' => 'Parameter subject=<typ>:<id> fehlt oder Typ unbekannt'], 400);
        }

        $departmentId = $this->departmentOf($type, $id);
        if ($departmentId === null) {
            return new JsonResponse(['error' => 'Objekt nicht gefunden'], 404);
        }
        // Material und Charge sieht, wer Mitglied im Department ist (wie MaterialController::get)
        if ($this->permissions->membershipRole($user, $departmentId) === null) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer dieses Department'], 403);
        }

        try {
            return new JsonResponse($this->logService->forSubject($type, $id, $departmentId, $request->query->get('cursor'), self::PAGE_SIZE));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    private function departmentOf(string $type, string $id): ?string
    {
        return match ($type) {
            'material' => $this->entityManager->find(MaterialItem::class, $id)?->getDepartmentId(),
            'batch' => $this->entityManager->find(MaterialBatch::class, $id)?->getMaterialItem()->getDepartmentId(),
            default => null,
        };
    }
}
