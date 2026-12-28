<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\InventoryTask;
use App\Entity\Membership;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Security\Permission\DepartmentPermission;
use App\Service\Inventory\InventoryCountService;
use App\Service\Inventory\InventoryTaskView;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Inventur: lesen dürfen alle Mitglieder, anlegen, zählen und abschliessen braucht `inventory.manage`. */
#[Route('/api/inventory-tasks', name: 'api_inventory_tasks_')]
#[IsGranted('ROLE_USER')]
class InventoryTaskController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private InventoryCountService $inventory,
        private InventoryTaskView $view,
        private DepartmentPermissionChecker $permissions,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $departmentId = $request->query->getString('department_id');
        if ($departmentId === '') {
            return new JsonResponse(['error' => 'department_id ist erforderlich'], 400);
        }
        if ($denied = $this->denyRead($departmentId)) {
            return $denied;
        }
        $criteria = array_filter([
            'departmentId' => $departmentId,
            'status' => $request->query->getString('status'),
            'workshopTicketId' => $request->query->getString('workshop_ticket_id'),
        ], static fn (string $v): bool => $v !== '');

        return new JsonResponse(['tasks' => $this->view->list($this->entityManager->getRepository(InventoryTask::class)->findBy($criteria, ['updatedAt' => 'DESC']))]);
    }

    #[Route('/places', name: 'places', methods: ['GET'])]
    public function places(Request $request): JsonResponse
    {
        $departmentId = $request->query->getString('department_id');

        return $this->denyRead($departmentId) ?? new JsonResponse(['places' => $this->view->places($departmentId)]);
    }

    #[Route('/preview', name: 'preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        $data = self::body($request);
        $departmentId = self::text($data, 'department_id');
        if ($denied = $this->permissions->deny($this->user(), $departmentId, DepartmentPermission::INVENTORY_MANAGE)) {
            return $denied;
        }
        try {
            return new JsonResponse(['preview' => $this->inventory->preview((string) $departmentId, $data['scope'] ?? null)]);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $task = $this->entityManager->find(InventoryTask::class, $id);
        if ($task === null) {
            return self::notFound();
        }

        return $this->denyRead($task->getDepartmentId()) ?? new JsonResponse(['task' => $this->view->detail($task)]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $data = self::body($request);
        $departmentId = self::text($data, 'department_id');
        $user = $this->user();
        if ($denied = $this->permissions->deny($user, $departmentId, DepartmentPermission::INVENTORY_MANAGE)) {
            return $denied;
        }
        $task = new InventoryTask();
        try {
            $task->setDepartment($this->entityManager->find(Department::class, $departmentId) ?? throw new \InvalidArgumentException('Department nicht gefunden'));
            $task->setTitle(self::title($data));
            $task->setWorkshopTicket($this->ticket($data, $task));
            $this->inventory->fill($task, $data['scope'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
        $task->setCreatedByUserId($user?->getId());
        $this->entityManager->persist($task);
        $this->entityManager->flush();

        return new JsonResponse(['task' => $this->view->detail($task)], 201);
    }

    /** Titel, verknüpftes Ticket und Abbruch; gezählt und abgeschlossen wird über eigene Endpunkte. */
    #[Route('/{id}', name: 'update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $data = self::body($request);

        return $this->change($id, function (InventoryTask $task) use ($data): void {
            if (!$task->isEditable()) {
                throw new \DomainException('Diese Inventur ist abgeschlossen oder abgebrochen');
            }
            if (\array_key_exists('title', $data)) {
                $task->setTitle(self::title($data));
            }
            if (\array_key_exists('workshop_ticket_id', $data)) {
                $task->setWorkshopTicket($this->ticket($data, $task));
            }
            if (\array_key_exists('status', $data)) {
                if ($data['status'] !== InventoryTask::STATUS_CANCELLED) {
                    throw new \InvalidArgumentException('Ungültiger Status');
                }
                $task->setStatus(InventoryTask::STATUS_CANCELLED);
            }
            $task->updateTimestamps();
            $this->entityManager->flush();
        });
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $task = $this->entityManager->find(InventoryTask::class, $id);
        if ($task === null) {
            return self::notFound();
        }
        if ($denied = $this->permissions->deny($this->user(), $task->getDepartmentId(), DepartmentPermission::INVENTORY_MANAGE)) {
            return $denied;
        }
        if ($task->getStatus() === InventoryTask::STATUS_COMPLETED) {
            return new JsonResponse(['error' => 'Eine abgeschlossene Inventur kann nicht gelöscht werden'], 409);
        }
        $this->entityManager->remove($task);
        $this->entityManager->flush();

        return new JsonResponse(['message' => 'Inventur gelöscht']);
    }

    #[Route('/{id}/locate', name: 'locate', methods: ['GET'])]
    public function locate(string $id, Request $request): JsonResponse
    {
        $task = $this->entityManager->find(InventoryTask::class, $id);
        if ($task === null) {
            return self::notFound();
        }

        return $this->denyRead($task->getDepartmentId())
            ?? new JsonResponse(['positions' => $this->view->locate($task, $request->query->getString('material_item_id'))]);
    }

    #[Route('/{id}/lines', name: 'add_line', methods: ['POST'])]
    public function addLine(string $id, Request $request): JsonResponse
    {
        $data = self::body($request);

        return $this->change($id, fn (InventoryTask $task) => $this->inventory->add(
            $task, (string) self::text($data, 'material_item_id'), self::text($data, 'batch_id'), (string) self::text($data, 'place_key'),
        ));
    }

    #[Route('/{id}/lines/{lineId}/count', name: 'count', methods: ['PUT'])]
    public function count(string $id, string $lineId, Request $request): JsonResponse
    {
        $data = self::body($request);

        return $this->change($id, function (InventoryTask $task, User $user) use ($data, $lineId): void {
            if (!\array_key_exists('qty', $data) || ($data['qty'] !== null && !\is_int($data['qty']))) {
                throw new \InvalidArgumentException('Menge muss eine ganze Zahl sein');
            }
            $this->inventory->count($task, $lineId, $data['qty'], $user);
        });
    }

    #[Route('/{id}/lines/{lineId}/reason', name: 'reason', methods: ['PUT'])]
    public function reason(string $id, string $lineId, Request $request): JsonResponse
    {
        $data = self::body($request);

        return $this->change($id, fn (InventoryTask $task) => $this->inventory->setReason($task, $lineId, self::text($data, 'reason'), self::text($data, 'note')));
    }

    #[Route('/{id}/misplaced', name: 'misplaced', methods: ['POST'])]
    public function misplaced(string $id, Request $request): JsonResponse
    {
        $data = self::body($request);

        return $this->change($id, fn (InventoryTask $task, User $user) => $this->inventory->misplaced(
            $task,
            (string) self::text($data, 'action'),
            (string) self::text($data, 'material_item_id'),
            self::text($data, 'batch_id'),
            (string) self::text($data, 'registered_place'),
            (string) self::text($data, 'found_place'),
            \is_int($data['qty'] ?? null) ? $data['qty'] : 0,
            $user,
        ));
    }

    #[Route('/{id}/complete', name: 'complete', methods: ['POST'])]
    public function complete(string $id): JsonResponse
    {
        return $this->change($id, fn (InventoryTask $task, User $user) => $this->inventory->complete($task, $user));
    }

    /** @param callable(InventoryTask, User): mixed $change */
    private function change(string $id, callable $change): JsonResponse
    {
        $task = $this->entityManager->find(InventoryTask::class, $id);
        if ($task === null) {
            return self::notFound();
        }
        $user = $this->user();
        if ($user === null || $denied = $this->permissions->deny($user, $task->getDepartmentId(), DepartmentPermission::INVENTORY_MANAGE)) {
            return $denied ?? new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        try {
            $change($task, $user);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 409);
        }

        return new JsonResponse(['task' => $this->view->detail($task)]);
    }

    private function user(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }

    private function denyRead(string $departmentId): ?JsonResponse
    {
        $member = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $this->user()?->getId(), 'departmentId' => $departmentId]);

        return $member !== null ? null : new JsonResponse(['error' => 'Kein Zugriff auf dieses Department'], 403);
    }

    /** @param array<string, mixed> $data */
    private function ticket(array $data, InventoryTask $task): ?WorkshopTicket
    {
        $id = self::text($data, 'workshop_ticket_id');
        if ($id === null) {
            return null;
        }
        $ticket = $this->entityManager->find(WorkshopTicket::class, $id);
        if ($ticket === null || $ticket->getDepartmentId() !== $task->getDepartmentId()) {
            throw new \InvalidArgumentException('Werkstatt-Ticket nicht gefunden');
        }
        if ($ticket->getStrategy() !== WorkshopTicket::STRATEGY_INSPECTION) {
            throw new \InvalidArgumentException('Nur Inspektions-Tickets können verknüpft werden');
        }

        return $ticket;
    }

    /** @param array<string, mixed> $data */
    private static function title(array $data): string
    {
        $title = self::text($data, 'title') ?? throw new \InvalidArgumentException('Titel ist erforderlich');
        if (mb_strlen($title) > 200) {
            throw new \InvalidArgumentException('Titel darf höchstens 200 Zeichen haben');
        }

        return $title;
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** @param array<string, mixed> $data */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function notFound(): JsonResponse
    {
        return new JsonResponse(['error' => 'Inventur nicht gefunden'], 404);
    }
}
