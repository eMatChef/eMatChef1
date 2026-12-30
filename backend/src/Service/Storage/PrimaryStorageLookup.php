<?php

declare(strict_types=1);

namespace App\Service\Storage;

use Doctrine\ORM\EntityManagerInterface;

/** Hauptlagerplatz je Material für Packliste (Bildschirm) und A4-Blätter. */
class PrimaryStorageLookup
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Primärer Lagerplatz (Gestell/Fach) pro Material — gleiche Logik wie früher ActivityController::listItems.
     *
     * @param list<string> $materialIds
     *
     * @return array<string, array{rack_name: ?string, slot_name: ?string}>
     */
    public function byMaterialIds(array $materialIds): array
    {
        $materialIds = array_values(array_unique(array_filter($materialIds)));
        if ($materialIds === []) {
            return [];
        }

        $conn = $this->entityManager->getConnection();
        $placeholders = implode(',', array_fill(0, count($materialIds), '?'));
        $out = [];

        $sql1 = "SELECT mb.material_item_id, r.name AS rack_name, s.name AS slot_name
FROM material_batch mb
LEFT JOIN storage_rack r ON r.id = mb.rack_id
LEFT JOIN storage_slot s ON s.id = mb.slot_id
WHERE mb.status = 'active'
AND mb.material_item_id IN ($placeholders)
AND (mb.rack_id IS NOT NULL OR mb.slot_id IS NOT NULL)
ORDER BY mb.material_item_id ASC, mb.id ASC";
        foreach ($conn->executeQuery($sql1, $materialIds)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        $missing = array_values(array_diff($materialIds, array_keys($out)));
        if ($missing === []) {
            return $out;
        }

        $ph2 = implode(',', array_fill(0, count($missing), '?'));
        $sql2 = "SELECT DISTINCT ON (mb.material_item_id)
  mb.material_item_id,
  r.name AS rack_name,
  s.name AS slot_name
FROM material_batch mb
INNER JOIN batch_storage_allocation a ON a.batch_id = mb.id
LEFT JOIN material_batch cb ON cb.id = a.container_batch_id
LEFT JOIN LATERAL (
    SELECT alloc.rack_id AS eff_rack_id, alloc.slot_id AS eff_slot_id
    FROM batch_storage_allocation alloc
    WHERE alloc.batch_id = cb.id
      AND alloc.container_batch_id IS NULL
      AND (alloc.rack_id IS NOT NULL OR alloc.slot_id IS NOT NULL)
    ORDER BY alloc.qty DESC
    LIMIT 1
) cb_loc ON a.container_batch_id IS NOT NULL
LEFT JOIN storage_rack r ON r.id = COALESCE(cb_loc.eff_rack_id, cb.rack_id, a.rack_id)
LEFT JOIN storage_slot s ON s.id = COALESCE(cb_loc.eff_slot_id, cb.slot_id, a.slot_id)
WHERE mb.status = 'active'
AND mb.material_item_id IN ($ph2)
AND (COALESCE(cb_loc.eff_rack_id, cb.rack_id, a.rack_id) IS NOT NULL OR COALESCE(cb_loc.eff_slot_id, cb.slot_id, a.slot_id) IS NOT NULL)
ORDER BY mb.material_item_id ASC, mb.id ASC";

        foreach ($conn->executeQuery($sql2, $missing)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        $missing = array_values(array_diff($materialIds, array_keys($out)));
        if ($missing === []) {
            return $out;
        }

        // Phys.-Kombi: Lagerplatz oft über verknüpfte Referenz-Kiste (linked_container_batch_id).
        $ph3 = implode(',', array_fill(0, count($missing), '?'));
        $sql3 = "SELECT mi.id AS material_item_id,
  r.name AS rack_name,
  s.name AS slot_name
FROM material_item mi
INNER JOIN material_batch cb ON cb.id = mi.linked_container_batch_id AND cb.status = 'active'
LEFT JOIN LATERAL (
    SELECT alloc.rack_id AS eff_rack_id, alloc.slot_id AS eff_slot_id
    FROM batch_storage_allocation alloc
    WHERE alloc.batch_id = cb.id
      AND alloc.container_batch_id IS NULL
      AND (alloc.rack_id IS NOT NULL OR alloc.slot_id IS NOT NULL)
    ORDER BY alloc.qty DESC
    LIMIT 1
) cb_loc ON true
LEFT JOIN storage_rack r ON r.id = COALESCE(cb_loc.eff_rack_id, cb.rack_id)
LEFT JOIN storage_slot s ON s.id = COALESCE(cb_loc.eff_slot_id, cb.slot_id)
WHERE mi.id IN ($ph3)
AND mi.linked_container_batch_id IS NOT NULL
AND (r.id IS NOT NULL OR s.id IS NOT NULL)";

        foreach ($conn->executeQuery($sql3, $missing)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        return $out;
    }
}
