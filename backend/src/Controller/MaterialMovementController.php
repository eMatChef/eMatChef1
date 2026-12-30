<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Address;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Service\Material\InsufficientStockException;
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
                SELECT v.id, v.kind, v.qty, v.occurred_at, v.reason, v.ref_type, v.ref_id, v.reverses_id, v.material_batch_id, v.sale_price,
                       COALESCE(NULLIF(a.name, ''), a.company) AS buyer_name,
                       SUM(v.qty) OVER (ORDER BY v.created_at, v.id) AS balance,
                       b.label, b.serial_number, b.acquired_on, r.id AS reversed_by_id,
                       NULLIF(TRIM(CONCAT(p.first_name, ' ', p.last_name)), '') AS user_name
                FROM material_movement v
                JOIN material_batch b ON b.id = v.material_batch_id
                LEFT JOIN material_movement r ON r.reverses_id = v.id
                LEFT JOIN address a ON a.id = v.buyer_address_id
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
                'sale_price' => $r['sale_price'],
                'buyer_name' => $r['buyer_name'],
                'user_name' => $r['user_name'],
                'reversed' => $r['reversed_by_id'] !== null,
                'reversible' => $r['reversed_by_id'] === null && \in_array($r['kind'], MaterialMovement::REVERSIBLE, true),
            ], \array_slice($rows, 0, self::PAGE_SIZE)),
            'sales' => $this->sales($materialId),
            'next_offset' => $more ? $offset + self::PAGE_SIZE : null,
        ]);
    }

    /** Verkauf, Entsorgung, Verbrauch oder Verlust buchen, auch über mehrere Chargen. */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(string $materialId, Request $request): JsonResponse
    {
        $material = $this->entityManager->find(MaterialItem::class, $materialId);
        if (!$material instanceof MaterialItem) {
            return new JsonResponse(['error' => 'Material nicht gefunden'], 404);
        }
        $user = $this->getUser();
        $denied = $this->permissions->deny($user instanceof User ? $user : null, $material->getDepartmentId(), DepartmentPermission::MATERIAL_REMOVAL_BOOK);
        if ($denied instanceof JsonResponse) {
            return $denied;
        }

        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $parts = [];
        foreach (\is_array($data['parts'] ?? null) ? $data['parts'] : [] as $part) {
            $id = \is_array($part) ? ($part['batch_id'] ?? null) : null;
            $qty = \is_array($part) ? ($part['qty'] ?? null) : null;
            if (!\is_string($id) || !\is_int($qty) || isset($parts[$id])) {
                return new JsonResponse(['error' => 'Ungültige Charge oder Menge'], 400);
            }
            $parts[$id] = $qty;
        }
        $price = $data['sale_price'] ?? null;
        if ($price !== null && (!is_numeric($price) || (float) $price < 0 || (float) $price >= 1e10)) {
            return new JsonResponse(['error' => 'Ungültiger Verkaufspreis'], 400);
        }
        $buyerId = $data['buyer_address_id'] ?? null;
        $buyer = \is_string($buyerId) ? $this->entityManager->find(Address::class, $buyerId) : null;
        if ($buyer !== null && !\in_array($buyer->getDepartmentId(), [$material->getDepartmentId(), null], true)) {
            $buyer = null;
        }

        try {
            $this->stock->transactional(function () use ($material, $data, $parts, $price, $buyer): void {
                $this->stock->remove(
                    $material,
                    \is_string($data['kind'] ?? null) ? $data['kind'] : '',
                    $parts,
                    \is_string($data['reason'] ?? null) ? (trim($data['reason']) ?: null) : null,
                    $price !== null ? number_format((float) $price, 2, '.', '') : null,
                    $buyer,
                );
                $this->entityManager->flush();
            });
        } catch (\InvalidArgumentException|InsufficientStockException $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e instanceof \InvalidArgumentException ? 400 : 409);
        }

        return new JsonResponse(['ok' => true], 201);
    }

    /**
     * Verkäufe des Artikels ohne aufgehobene; `cost` ist null, sobald bei einem Teil der Einkaufswert fehlt.
     *
     * @return array{qty: int, cost: ?string, revenue: string, difference: ?string}|null
     */
    private function sales(string $materialId): ?array
    {
        $row = $this->entityManager->getConnection()->fetchAssociative(
            <<<'SQL'
                SELECT -SUM(v.qty) AS qty, -SUM(v.qty * v.sale_price) AS revenue,
                       CASE WHEN COUNT(v.unit_value) = COUNT(*) THEN -SUM(v.qty * v.unit_value) END AS cost
                FROM material_movement v
                WHERE v.material_item_id = :item AND v.kind = 'sold'
                  AND NOT EXISTS (SELECT 1 FROM material_movement r WHERE r.reverses_id = v.id)
                SQL,
            ['item' => $materialId],
        );
        if ($row === false || $row['qty'] === null) {
            return null;
        }
        $money = static fn (float $value): string => number_format($value, 2, '.', '');

        return [
            'qty' => (int) $row['qty'],
            'cost' => $row['cost'] !== null ? $money((float) $row['cost']) : null,
            'revenue' => $money((float) $row['revenue']),
            'difference' => $row['cost'] !== null ? $money((float) $row['revenue'] - (float) $row['cost']) : null,
        ];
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
            $reversal = $this->stock->transactional(function () use ($movement, $reason): MaterialMovement {
                $reversal = $this->stock->reverse($movement, \is_string($reason) ? $reason : '');
                $this->entityManager->flush();

                return $reversal;
            });
        } catch (\InvalidArgumentException|\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e instanceof \InvalidArgumentException ? 400 : 409);
        }

        return new JsonResponse(['id' => $reversal->getId(), 'batch_qty' => $movement->getBatch()->getQty()], 201);
    }
}
