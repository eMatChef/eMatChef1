<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Activity;
use App\Entity\Address;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\StorageRack;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Security\Permission\DepartmentPermission;
use App\Service\ActivityAccessService;
use App\Service\Admin\AdminCapabilityChecker;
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
        private AdminCapabilityChecker $adminCapabilities,
        private ActivityAccessService $activityAccess,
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
        if ($type === 'member') {
            // Eine Person hat je Department einen eigenen Verlauf: member:<user>:<department>
            [$id, $departmentId] = array_pad(explode(':', $id, 2), 2, null);
        }
        if ($departmentId === null) {
            return new JsonResponse(['error' => 'Objekt nicht gefunden'], 404);
        }
        // Aktivitäten eines Departments sieht nicht jedes Mitglied; das gilt auch für ihre Einträge am Material
        $visible = [];
        $canSeeActivity = function (string $activityId) use ($user, &$visible): bool {
            if (!isset($visible[$activityId])) {
                $activity = $this->entityManager->find(Activity::class, $activityId);
                $visible[$activityId] = $activity !== null && $this->activityAccess->canUserViewActivity($user, $activity);
            }

            return $visible[$activityId];
        };
        $allowed = match ($type) {
            'activity' => $canSeeActivity($id), // wie ActivityController::history
            'workshop_ticket' => $this->permissions->membershipRole($user, $departmentId) !== null // wie WorkshopController
                || $this->adminCapabilities->canAdministerDepartment($user, $departmentId),
            'member' => $user->getId() === $id || $this->permissions->can($user, $departmentId, DepartmentPermission::MEMBERS_MANAGE),
            'group' => $this->permissions->can($user, $departmentId, DepartmentPermission::GROUPS_VIEW_ALL)
                || $this->permissions->can($user, $departmentId, DepartmentPermission::GROUPS_MANAGE_ALL)
                || $this->entityManager->getRepository(GroupMembership::class)->findOneBy(['userId' => $user->getId(), 'groupId' => $id]) !== null,
            // Lagerort: wer ihn bearbeiten darf; andere Adressen nur mit dem Recht auf Adressen
            'address' => $this->permissions->can($user, $departmentId, DepartmentPermission::ADDRESSES_MANAGE)
                || ($this->entityManager->find(Address::class, $id)?->getType() === 'storage' && $this->permissions->can($user, $departmentId, DepartmentPermission::MATERIAL_MANAGE)),
            default => $this->permissions->membershipRole($user, $departmentId) !== null, // wie MaterialController::get
        };
        if (!$allowed) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer dieses Department'], 403);
        }

        try {
            return new JsonResponse($this->logService->forSubject($type, $id, $departmentId, $request->query->get('cursor'), self::PAGE_SIZE, (string) $request->query->get('action', ''), $canSeeActivity));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    private function departmentOf(string $type, string $id): ?string
    {
        return match ($type) {
            'material' => $this->entityManager->find(MaterialItem::class, $id)?->getDepartmentId(),
            'batch' => $this->entityManager->find(MaterialBatch::class, $id)?->getMaterialItem()->getDepartmentId(),
            'activity' => $this->entityManager->find(Activity::class, $id)?->getDepartmentId(),
            'workshop_ticket' => $this->entityManager->find(WorkshopTicket::class, $id)?->getDepartment()->getId(),
            'group' => $this->entityManager->find(Group::class, $id)?->getDepartmentId(),
            'rack' => $this->entityManager->find(StorageRack::class, $id)?->getDepartmentId(),
            'address' => $this->entityManager->find(Address::class, $id)?->getDepartmentId(),
            default => null,
        };
    }
}
