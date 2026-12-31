<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\LabelOrder;
use App\Entity\Log\AbstractLogEntry;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\Log\LogService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Etiketten im Verlauf des Materials (knowledge/02_core/11): je Vorgang und Material ein Eintrag mit allen Chargen.
 * Erscheint auch bei der Kombo, deren Kiste das Etikett trägt. Persistiert nur, der Aufrufer flusht.
 */
final class LabelLog
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LogService $logs,
    ) {
    }

    /** Beschriftete Bestellung, schon gespeichert; `$byService` nennt dem Department keine Person des Etikettenservice. */
    public function order(LabelOrder $order, string $action, User $actor, bool $byService = false): void
    {
        $this->write($action, $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT i.entity_id AS batch_id, i.public_code, i.copies, p.name AS product FROM label_item i JOIN label_product p ON p.id = i.product_id WHERE i.order_id = ? AND i.entity_type = 'batch' ORDER BY i.id",
            [$order->getId()],
        ), ['order_number' => $order->getNumber()], $actor, $byService);
    }

    /**
     * @param list<array<string, mixed>> $labels je `batch_id` und `public_code`, dazu die Angaben des Vorgangs
     * @param array<string, mixed> $changes
     */
    public function write(string $action, array $labels, array $changes, User $actor, bool $byService = false): void
    {
        if ($labels === []) {
            return;
        }
        $places = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT b.id AS batch_id, b.material_item_id, k.id AS combo_id FROM material_batch b LEFT JOIN material_item k ON k.linked_container_batch_id = b.id AND k.deleted_at IS NULL WHERE b.id IN (?)',
            [array_column($labels, 'batch_id')],
            [ArrayParameterType::STRING],
        );
        $materialOf = array_column($places, 'material_item_id', 'batch_id');
        $combos = [];
        foreach ($places as $place) {
            if ($place['combo_id'] !== null) {
                $combos[$place['batch_id']][] = ['type' => 'material', 'id' => (string) $place['combo_id']];
            }
        }
        $grouped = [];
        foreach ($labels as $label) {
            if (isset($materialOf[$label['batch_id']])) {
                $grouped[$materialOf[$label['batch_id']]][] = $label;
            }
        }
        foreach ($this->entityManager->getRepository(MaterialItem::class)->findBy(['id' => array_map(strval(...), array_keys($grouped))]) as $material) {
            $rows = $grouped[$material->getId()];
            $batchIds = array_values(array_unique(array_column($rows, 'batch_id')));
            $related = array_map(static fn (string $id): array => ['type' => 'batch', 'id' => $id], $batchIds);
            foreach ($batchIds as $id) {
                $related = [...$related, ...$combos[$id] ?? []];
            }
            $entry = $this->logs->material($material, $action, $changes + ['labels' => $rows], $related, actor: $actor);
            if ($byService) {
                $entry->setActor(null, AbstractLogEntry::ACTOR_LABEL_SERVICE);
            }
        }
    }
}
