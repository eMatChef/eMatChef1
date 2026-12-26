<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Service\Material\MaterialStockService;
use App\Security\Permission\DepartmentPermission;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Bewegungsbuch eines Artikels: lesen und Buchungen aufheben (knowledge/02_core/07_Material-Bestand-und-Chargen.md). */
#[Route('/api/materials/{materialId}/movements', name: 'api_material_movements_')]
#[IsGranted('ROLE_USER')]
class MaterialMovementController extends AbstractController
{
    private const PAGE_SIZE = 50;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialStockService $stock,
        private DepartmentPermissionChecker $permissions,
    ) {
    }

    /** Neueste zuerst; `balance` ist der Bestand (Artikel bzw. Charge) nach der Buchung. */
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $materialId, Request $request): JsonResponse
    {
        $material = $this->entityManager->find(MaterialItem::class, $materialId);
        if (!$material instanceof MaterialItem) {
            return new JsonResponse(['error' => 'Material nicht gefunden'], 404);
        }
        $user = $this->getUser();
        // Wie der Verlauf: sichtbar für alle Mitglieder des Departments
        if (!$user instanceof User || $this->permissions->membershipRole($user, $material->getDepartmentId()) === null) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer dieses Department'], 403);
        }

        $offset = max(0, $request->query->getInt('offset'));
        $batchId = (string) $request->query->get('batch_id', '');
        $params = ['item' => $materialId, 'limit' => self::PAGE_SIZE + 1, 'offset' => $offset];
        if ($batchId !== '') {
            $params['batch'] = $batchId;
        }
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(sprintf(
            <<<'SQL'
                SELECT v.id, v.kind, v.qty, v.occurred_at, v.reason, v.ref_type, v.ref_id, v.reverses_id, v.material_batch_id,
                       SUM(v.qty) OVER (ORDER BY v.created_at, v.id) AS balance,
                       b.label, b.serial_number, b.acquired_on, r.id AS reversed_by_id,
                       NULLIF(TRIM(CONCAT(p.first_name, ' ', p.last_name)), '') AS user_name
                FROM material_movement v
                JOIN material_batch b ON b.id = v.material_batch_id
                LEFT JOIN material_movement r ON r.reverses_id = v.id
                LEFT JOIN "user" u ON u.id = v.created_by_user_id
                LEFT JOIN profile p ON p.id = u.profile_id
                WHERE v.material_item_id = :item %s
                ORDER BY v.created_at DESC, v.id DESC
                LIMIT :limit OFFSET :offset
                SQL,
            $batchId !== '' ? 'AND v.material_batch_id = :batch' : '',
        ), $params);
        $more = \count($rows) > self::PAGE_SIZE;

        return new JsonResponse([
            'items' => array_map(static fn (array $r): array => [
                'id' => $r['id'],
                'kind' => $r['kind'],
                'qty' => (int) $r['qty'],
                'balance' => (int) $r['balance'],
                'occurred_at' => (new \DateTimeImmutable($r['occurred_at'], new \DateTimeZone('UTC')))->format('c'),
                'reason' => $r['reason'],
                'ref_type' => $r['ref_type'],
                'ref_id' => $r['ref_id'],
                'batch' => ['id' => $r['material_batch_id'], 'label' => $r['label'], 'serial_number' => $r['serial_number'], 'acquired_on' => $r['acquired_on']],
                'user_name' => $r['user_name'],
                'reversed' => $r['reversed_by_id'] !== null,
                'reversible' => $r['reversed_by_id'] === null && \in_array($r['kind'], MaterialMovement::REVERSIBLE, true),
            ], \array_slice($rows, 0, self::PAGE_SIZE)),
            'next_offset' => $more ? $offset + self::PAGE_SIZE : null,
        ]);
    }

    #[Route('/{movementId}/reverse', name: 'reverse', methods: ['POST'])]
    public function reverse(string $materialId, string $movementId, Request $request): JsonResponse
    {
        $movement = $this->entityManager->find(MaterialMovement::class, $movementId);
        if (!$movement instanceof MaterialMovement || $movement->getMaterialItem()->getId() !== $materialId) {
            return new JsonResponse(['error' => 'Buchung nicht gefunden'], 404);
        }
        $user = $this->getUser();
        $denied = $this->permissions->deny($user instanceof User ? $user : null, (string) $movement->getDepartment()->getId(), DepartmentPermission::MATERIAL_MANAGE);
        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        try {
            $reason = json_decode($request->getContent(), true)['reason'] ?? '';
            $reversal = $this->stock->reverse($movement, \is_string($reason) ? $reason : '');
        } catch (\InvalidArgumentException|\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e instanceof \InvalidArgumentException ? 400 : 409);
        }
        $this->entityManager->flush();

        return new JsonResponse(['id' => $reversal->getId(), 'batch_qty' => $movement->getBatch()->getQty()], 201);
    }
}
