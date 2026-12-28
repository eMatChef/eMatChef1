<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\Activity;
use App\Entity\ActivityPackContainer;
use App\Entity\ActivityPackContainerItem;
use App\Entity\ActivityPackItem;
use App\Entity\InventoryTask;
use App\Entity\MaterialBatch;
use App\Entity\MaterialCheck;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Log\LogService;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Wann wurde der Inhalt einer Kiste oder physischen Kombo zuletzt kontrolliert, und kam sie seither ungeprüft zurück?
 * Persistiert nur, der Aufrufer flusht.
 */
class MaterialCheckService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
        private DepartmentPermissionChecker $permissions,
        private ?Security $security = null,
    ) {
    }

    public function record(MaterialItem $shell, ?MaterialBatch $container, string $occasion, bool $complete, ?User $user, ?Activity $activity = null, ?InventoryTask $task = null, ?\DateTimeImmutable $at = null): MaterialCheck
    {
        return $this->persist(new MaterialCheck(
            $shell,
            $container,
            $occasion,
            $complete ? MaterialCheck::RESULT_COMPLETE : MaterialCheck::RESULT_DEVIATIONS,
            $user,
            $activity,
            $task,
            !$this->permissions->can($user, $shell->getDepartmentId(), DepartmentPermission::INVENTORY_MANAGE),
            $at,
        ), 'material.checked', $user);
    }

    /**
     * Kistencheck einer Aktivität. `$containerBatchId` fehlt, wenn der Client die Kiste nicht kennt; dann gilt die Kiste der
     * Kombo oder die einzige Packkiste dieses Artikels.
     */
    public function recordCrateCheck(Activity $activity, MaterialItem $shell, ?string $containerBatchId, string $leg, bool $complete, ?User $user): void
    {
        $container = $containerBatchId !== null ? $this->entityManager->find(MaterialBatch::class, $containerBatchId) : $shell->getLinkedContainerBatch();
        if ($container === null) {
            $own = array_values(array_filter(
                $this->entityManager->getRepository(ActivityPackContainer::class)->findBy(['activityId' => $activity->getId()]),
                static fn (ActivityPackContainer $c): bool => $c->getContainerBatch()?->getMaterialItemId() === $shell->getId(),
            ));
            $container = \count($own) === 1 ? $own[0]->getContainerBatch() : null;
        }
        if ($container !== null && $container->getMaterialItem()->getDepartmentId() !== $shell->getDepartmentId()) {
            $container = null;
        }
        $occasion = match ($leg) {
            'return' => MaterialCheck::OCCASION_RETURN,
            'warehouse_store' => MaterialCheck::OCCASION_STORE,
            default => MaterialCheck::OCCASION_ISSUE,
        };
        $this->record($shell, $container, $occasion, $complete, $user, $activity);
    }

    /**
     * Zurückgekommene Kisten und Kombos ohne Kontrolle durch den Materialchef markieren (Rücknahme oder Einlagern);
     * wird die Rücknahme rückgängig gemacht, fällt die Markierung weg.
     */
    public function syncReturns(Activity $activity): void
    {
        $handled = [];
        $markers = [];
        /** @var list<MaterialCheck> $checks */
        $checks = $this->entityManager->getRepository(MaterialCheck::class)->findBy(['activity' => $activity]);
        foreach ($checks as $check) {
            $key = self::key($check->getMaterialItem(), $check->getContainerBatch());
            if ($check->getResult() === MaterialCheck::RESULT_UNCHECKED) {
                $markers[$key] = $check;
            }
            if ($check->getResult() === MaterialCheck::RESULT_UNCHECKED
                || (!$check->isLightweight() && $check->getOccasion() !== MaterialCheck::OCCASION_ISSUE)) {
                $handled[$key] = true;
            }
        }

        $user = $this->security?->getUser();
        $user = $user instanceof User ? $user : null;
        foreach ($this->shells($activity) as $key => [$shell, $container, $returned]) {
            if ($returned && !isset($handled[$key])) {
                $this->persist(new MaterialCheck($shell, $container, MaterialCheck::OCCASION_RETURN, MaterialCheck::RESULT_UNCHECKED, $user, $activity), 'material.unchecked', $user);
            } elseif (!$returned && isset($markers[$key])) {
                $this->entityManager->remove($markers[$key]);
            }
        }
    }

    /**
     * Stand je Kiste und Kombo: letzte Kontrolle und, falls offen, seit welcher Rückgabe sie ungeprüft ist.
     *
     * @return list<array<string, mixed>>
     */
    public function latest(string $departmentId): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(<<<'SQL'
            WITH c AS (
                SELECT k.*, COALESCE(k.container_batch_id, k.material_item_id) AS subject FROM material_check k WHERE k.department_id = :dep
            ), checked AS (
                SELECT DISTINCT ON (subject) * FROM c WHERE result <> 'unchecked' ORDER BY subject, created_at DESC, id DESC
            ), returned AS (
                SELECT DISTINCT ON (subject) * FROM c WHERE result = 'unchecked'
                    AND NOT EXISTS (SELECT 1 FROM c n WHERE n.subject = c.subject AND n.result <> 'unchecked' AND NOT n.lightweight AND n.created_at >= c.created_at)
                ORDER BY subject, created_at DESC, id DESC
            )
            SELECT COALESCE(checked.material_item_id, returned.material_item_id) AS material_item_id,
                   COALESCE(checked.container_batch_id, returned.container_batch_id) AS container_batch_id,
                   b.material_item_id AS container_material_id, COALESCE(NULLIF(b.serial_number, ''), b.label) AS container_code,
                   checked.created_at AS checked_at, checked.occasion, checked.result, checked.activity_id, a.name AS activity_name,
                   checked.inventory_task_id, t.title AS inventory_title, NULLIF(TRIM(CONCAT(p.first_name, ' ', p.last_name)), '') AS checked_by,
                   returned.created_at AS unchecked_since, returned.activity_id AS returned_activity_id, ra.name AS returned_activity_name
            FROM checked
            FULL JOIN returned ON returned.subject = checked.subject
            LEFT JOIN material_batch b ON b.id = COALESCE(checked.container_batch_id, returned.container_batch_id)
            LEFT JOIN activity a ON a.id = checked.activity_id
            LEFT JOIN activity ra ON ra.id = returned.activity_id
            LEFT JOIN inventory_task t ON t.id = checked.inventory_task_id
            LEFT JOIN "user" u ON u.id = checked.checked_by_user_id
            LEFT JOIN profile p ON p.id = u.profile_id
            SQL, ['dep' => $departmentId]);
        foreach ($rows as &$row) {
            foreach (['checked_at', 'unchecked_since'] as $field) {
                $row[$field] = $row[$field] !== null ? (new \DateTimeImmutable($row[$field], new \DateTimeZone('UTC')))->format('c') : null;
            }
        }

        return $rows;
    }

    private function persist(MaterialCheck $check, string $action, ?User $user): MaterialCheck
    {
        $this->entityManager->persist($check);
        $container = $check->getContainerBatch();
        $activity = $check->getActivity();
        $task = $check->getInventoryTask();
        $this->logService->material(
            $check->getMaterialItem(),
            $action,
            [
                'check.occasion' => ['old' => null, 'new' => $check->getOccasion()],
                'check.result' => ['old' => null, 'new' => $check->getResult()],
            ],
            [
                ...($container !== null ? [['type' => 'batch', 'id' => (string) $container->getId()]] : []),
                // Bei einer Kombo steht die Kontrolle auch im Verlauf ihrer Kiste
                ...($container !== null && $container->getMaterialItem() !== $check->getMaterialItem() ? [['type' => 'material', 'id' => (string) $container->getMaterialItem()->getId()]] : []),
                ...($activity !== null ? [['type' => 'activity', 'id' => (string) $activity->getId()]] : []),
                ...($task !== null ? [['type' => 'inventory_task', 'id' => (string) $task->getId()]] : []),
            ],
            $activity?->getName() ?? ($task !== null ? 'Inventur «' . $task->getTitle() . '»' : null),
            $user,
        );

        return $check;
    }

    /** @return array<string, array{0: MaterialItem, 1: MaterialBatch|null, 2: bool}> Kisten und Kombos der Aktivität; zurück? */
    private function shells(Activity $activity): array
    {
        $shells = [];
        $packItems = [];
        $comboContainers = [];
        foreach ($this->entityManager->getRepository(ActivityPackItem::class)->findBy(['activityId' => $activity->getId()]) as $item) {
            $material = $item->getMaterialItem();
            $packItems[$item->getMaterialItemId()] = $item;
            if ($material?->getMaterialType() === 'physical_combo') {
                $container = $material->getLinkedContainerBatch();
                $shells[self::key($material, $container)] = [$material, $container, self::isBack($item)];
                if ($container !== null) {
                    $comboContainers[$container->getId()] = true;
                }
            }
        }

        $crates = [];
        foreach ($this->entityManager->getRepository(ActivityPackContainer::class)->findBy(['activityId' => $activity->getId()]) as $container) {
            $batch = $container->getContainerBatch();
            if ($batch !== null && !isset($comboContainers[$batch->getId()])) {
                $crates[$batch->getMaterialItemId()][] = [$batch, $container];
            }
        }
        foreach ($crates as $materialId => $containers) {
            $packItem = $packItems[$materialId] ?? null;
            $allBack = $packItem !== null && max($packItem->getQuantityReturned(), $packItem->getQuantityStored()) >= \count($containers);
            foreach ($containers as [$batch, $container]) {
                // Erst ein Teil der gleichen Kisten ist zurück: welche, sagt ihr Inhalt
                $back = $allBack || array_filter(
                    $this->entityManager->getRepository(ActivityPackContainerItem::class)->findBy(['packContainerId' => $container->getId()]),
                    self::isBack(...),
                ) !== [];
                $shells[self::key($batch->getMaterialItem(), $batch)] = [$batch->getMaterialItem(), $batch, $back];
            }
        }

        return $shells;
    }

    private static function isBack(ActivityPackItem|ActivityPackContainerItem $item): bool
    {
        return $item->getQuantityReturned() > 0 || $item->getQuantityStored() > 0;
    }

    private static function key(MaterialItem $shell, ?MaterialBatch $container): string
    {
        return (string) ($container?->getId() ?? $shell->getId());
    }
}
