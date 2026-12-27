<?php

declare(strict_types=1);

namespace App\Service\Inventory;

use App\Entity\Activity;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Liest {@see WarehouseStock}. Aktivitäten ändern den Bestand nicht; unterwegs ist, was gepackt oder ausgegeben und noch nicht
 * wieder eingelagert ist. An welchem Lagerort es fehlt, steht nur bei Kisten und bei Zeilen mit Charge fest, sonst wird es
 * zuerst losem Material am Ort mit der grössten Menge zugerechnet ({@see self::applyAway()}).
 *
 * @phpstan-import-type Row from WarehouseStock
 * @phpstan-import-type Place from WarehouseStock
 */
class WarehouseStockReader
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function read(string $departmentId): WarehouseStock
    {
        $conn = $this->entityManager->getConnection();
        $batches = $conn->fetchAllAssociative(<<<'SQL'
            SELECT b.id, b.qty, b.rack_id, b.slot_id, COALESCE(b.storage_address_id, m.storage_address_id) AS address_id, b.serial_number, b.label,
                   m.id AS material_id, m.name AS material_name, m.tracking_type, m.category_id, m.linked_container_batch_id,
                   CASE WHEN b.owner_kind <> 'self' THEN COALESCE(od.name, oa.name, '?') END AS owner
            FROM material_batch b
            JOIN material_item m ON m.id = b.material_item_id
            LEFT JOIN department od ON od.id = b.owner_department_id
            LEFT JOIN address oa ON oa.id = b.owner_address_id
            WHERE m.department_id = :dep AND m.deleted_at IS NULL AND m.material_type <> 'virtual_combo' AND b.status = 'active'
            ORDER BY b.expiry_date NULLS LAST, b.acquired_on, b.id
            SQL, ['dep' => $departmentId]);
        $allocations = [];
        foreach ($conn->fetchAllAssociative(<<<'SQL'
            SELECT a.id, a.batch_id, a.container_batch_id, a.rack_id, a.slot_id, a.qty
            FROM batch_storage_allocation a
            JOIN material_batch b ON b.id = a.batch_id
            JOIN material_item m ON m.id = b.material_item_id
            WHERE m.department_id = :dep AND b.status = 'active' AND a.qty > 0
            ORDER BY a.id
            SQL, ['dep' => $departmentId]) as $a) {
            $allocations[$a['batch_id']][] = $a;
        }

        $rows = [];
        $negative = [];
        $containerPlace = [];
        foreach ($batches as $b) {
            $direct = self::placeKey(null, $b['slot_id'], $b['rack_id'], $b['address_id']);
            $base = [
                'material_id' => $b['material_id'], 'material_name' => $b['material_name'], 'category_id' => $b['category_id'], 'batch_id' => $b['id'],
                'allocation_id' => null, 'serial' => $b['serial_number'] ?? $b['label'], 'serialized' => $b['tracking_type'] === 'serialized',
                'owner' => $b['owner'], 'place' => $direct, 'qty' => (int) $b['qty'], 'away' => 0, 'activities' => [],
            ];
            $rest = (int) $b['qty'];
            foreach ($allocations[$b['id']] ?? [] as $a) {
                $qty = min((int) $a['qty'], max(0, $rest));
                $place = self::placeKey($a['container_batch_id'], $a['slot_id'], $a['rack_id'], $b['address_id']);
                $containerPlace[$b['id']] ??= $place;
                if ($qty > 0) {
                    $rows[] = ['allocation_id' => $a['id'], 'place' => $place, 'qty' => $qty] + $base;
                    $rest -= $qty;
                }
            }
            if ($rest > 0) {
                $rows[] = ['qty' => $rest] + $base;
            } elseif ($rest < 0) {
                $negative[] = $base;
            }
            // Wie MaterialBatch::getEffectiveRackId(): der direkte Platz der Kiste geht vor
            if ($b['slot_id'] !== null || $b['rack_id'] !== null || !isset($containerPlace[$b['id']])) {
                $containerPlace[$b['id']] = $direct;
            }
        }
        $rows = self::absorbNegative($rows, $negative);
        $places = $this->places($departmentId, $batches, $containerPlace);

        $linkedContainers = array_filter(array_column($batches, 'linked_container_batch_id', 'material_id'));
        $rows = self::applyAway($rows, $linkedContainers, ...$this->activityQuantities($departmentId));

        return new WarehouseStock($rows, $places);
    }

    /**
     * Rechnet die unterwegs-Mengen auf die Lagerorte an, je Aktivität:
     * 1. Ist eine Kiste unterwegs, ist ihr ganzer Inhalt unterwegs.
     * 2. Zeilen mit Charge gehen auf diese Charge.
     * 3. Der Rest geht auf loses Material, grösste Menge zuerst, zuletzt auf Material in Kisten.
     * Kisteninhalt steht auch in der Packposition des Artikels (`$packs`) und wird nur einmal abgezogen.
     *
     * @param list<Row> $rows
     * @param array<string, string> $linkedContainers Kombo => Charge ihrer Kiste
     * @param list<array{activity_id: string, activity: string, material_id: string, away: int|string}> $packs
     * @param list<array{activity_id: string, activity: string, container_batch_id: string, shell_material_id: string, material_id: string|null, batch_id: string|null, away: int|string|null}> $contents
     * @return list<Row>
     */
    public static function applyAway(array $rows, array $linkedContainers, array $packs, array $contents): array
    {
        $activities = [];
        foreach ($packs as $p) {
            $activities[$p['activity_id']]['name'] = $p['activity'];
            $activities[$p['activity_id']]['open'][$p['material_id']] = ($activities[$p['activity_id']]['open'][$p['material_id']] ?? 0) + (int) $p['away'];
        }
        $loose = [];
        $shells = [];
        $comboOf = array_flip($linkedContainers);
        foreach ($contents as $c) {
            $activity = &$activities[$c['activity_id']];
            $activity['name'] = $c['activity'];
            // Bei der Kiste einer Kombo entscheidet die Packposition der Kombo, nicht der Inhalt
            if (isset($comboOf[$c['container_batch_id']], $activity['open'][$comboOf[$c['container_batch_id']]])) {
                if ($c['material_id'] !== null) {
                    $activity['inside'][] = ['container' => $c['container_batch_id'], 'material' => $c['material_id'], 'batch' => $c['batch_id'], 'away' => (int) $c['away']];
                }
                unset($activity);
                continue;
            }
            $shells[$c['activity_id']][$c['shell_material_id']][$c['container_batch_id']] = ($shells[$c['activity_id']][$c['shell_material_id']][$c['container_batch_id']] ?? 0) + (int) $c['away'];
            if ($c['material_id'] !== null && (int) $c['away'] > 0) {
                $activity['inside'][] = ['container' => $c['container_batch_id'], 'material' => $c['material_id'], 'batch' => $c['batch_id'], 'away' => (int) $c['away']];
                $loose[$c['activity_id']][$c['material_id']] = ($loose[$c['activity_id']][$c['material_id']] ?? 0) + (int) $c['away'];
            }
            unset($activity);
        }
        // Inhalt ohne eigene Packposition
        foreach ($loose as $activityId => $materials) {
            foreach ($materials as $materialId => $away) {
                $activities[$activityId]['open'][$materialId] ??= $away;
            }
        }

        foreach ($activities as $activityId => $activity) {
            $name = $activity['name'];
            $open = $activity['open'] ?? [];
            $inside = $activity['inside'] ?? [];
            /** @var array<string, true> $out */
            $out = [];
            foreach ($linkedContainers as $comboId => $containerId) {
                if (($open[$comboId] ?? 0) > 0) {
                    $out[$containerId] = true;
                }
            }
            foreach ($shells[$activityId] ?? [] as $shellMaterialId => $containers) {
                arsort($containers);
                // Ohne Packposition der Kiste entscheidet ihr Inhalt
                $count = $open[$shellMaterialId] ?? \count(array_filter($containers));
                foreach (\array_slice(array_keys($containers), 0, $count) as $containerId) {
                    $out[$containerId] = true;
                }
            }
            // Kisten in Kisten
            do {
                $before = \count($out);
                foreach ($rows as $row) {
                    if (str_starts_with($row['place'], 'c:') && isset($out[substr($row['place'], 2)]) && self::isContainer($rows, $row['batch_id'])) {
                        $out[$row['batch_id']] = true;
                    }
                }
            } while (\count($out) > $before);

            $take = static function (int $i, int $wanted) use (&$rows, $name): int {
                $qty = min($wanted, $rows[$i]['qty'] - $rows[$i]['away']);
                if ($qty > 0) {
                    $rows[$i]['away'] += $qty;
                    $rows[$i]['activities'][$name] = true;
                }

                return max(0, $qty);
            };
            foreach ($rows as $i => $row) {
                if (isset($out[$row['batch_id']])) {
                    $open[$row['material_id']] = max(0, ($open[$row['material_id']] ?? 0) - $take($i, 1));
                } elseif (str_starts_with($row['place'], 'c:') && isset($out[substr($row['place'], 2)])) {
                    $qty = $take($i, $row['qty']);
                    if (isset($linkedContainers[$row['material_id']])) {
                        $open[$row['material_id']] = max(0, ($open[$row['material_id']] ?? 0) - $qty);
                    }
                    foreach ($inside as $k => $content) {
                        if ($content['container'] === substr($row['place'], 2) && $content['material'] === $row['material_id']) {
                            $mirrored = min($qty, $content['away']);
                            $inside[$k]['away'] -= $mirrored;
                            $open[$row['material_id']] = max(0, ($open[$row['material_id']] ?? 0) - $mirrored);
                            $qty -= $mirrored;
                        }
                    }
                }
            }
            foreach ($inside as $content) {
                foreach ($rows as $i => $row) {
                    if ($content['batch'] !== null && $row['batch_id'] === $content['batch'] && $content['away'] > 0) {
                        $qty = $take($i, min($content['away'], $open[$content['material']] ?? 0));
                        $content['away'] -= $qty;
                        $open[$content['material']] = ($open[$content['material']] ?? 0) - $qty;
                    }
                }
            }
            foreach (array_filter($open, static fn (int $qty): bool => $qty > 0) as $materialId => $qty) {
                $candidates = array_keys(array_filter($rows, static fn (array $r): bool => $r['material_id'] === $materialId));
                usort($candidates, static fn (int $a, int $b): int => [str_starts_with($rows[$a]['place'], 'c:'), -$rows[$a]['qty'], $a] <=> [str_starts_with($rows[$b]['place'], 'c:'), -$rows[$b]['qty'], $b]);
                foreach ($candidates as $i) {
                    $qty -= $take($i, $qty);
                }
            }
        }

        return $rows;
    }

    /** @param list<Row> $rows */
    private static function isContainer(array $rows, string $batchId): bool
    {
        foreach ($rows as $row) {
            if ($row['place'] === 'c:' . $batchId) {
                return true;
            }
        }

        return false;
    }

    private static function placeKey(?string $containerId, ?string $slotId, ?string $rackId, ?string $addressId): string
    {
        return match (true) {
            $containerId !== null => 'c:' . $containerId,
            $slotId !== null => 's:' . $slotId,
            $rackId !== null => 'r:' . $rackId,
            $addressId !== null => 'a:' . $addressId,
            default => WarehouseStock::NOWHERE,
        };
    }

    /**
     * Abschreibungen aus der Zeit vor dem Bewegungsbuch sind eigene Chargen mit negativer Menge: vom selben Artikel abziehen,
     * zuerst am selben Ort.
     *
     * @param list<Row> $rows
     * @param list<Row> $negative
     * @return list<Row>
     */
    private static function absorbNegative(array $rows, array $negative): array
    {
        foreach ($negative as $n) {
            $missing = -$n['qty'];
            foreach ([true, false] as $samePlace) {
                foreach ($rows as $i => $row) {
                    if ($row['material_id'] === $n['material_id'] && ($row['place'] === $n['place']) === $samePlace) {
                        $part = min($missing, $row['qty']);
                        $rows[$i]['qty'] -= $part;
                        $missing -= $part;
                    }
                }
            }
        }

        return array_values(array_filter($rows, static fn (array $r): bool => $r['qty'] > 0));
    }

    /**
     * @param list<array<string, mixed>> $batches
     * @param array<string, string> $containerPlace
     * @return array<string, Place>
     */
    private function places(string $departmentId, array $batches, array $containerPlace): array
    {
        $conn = $this->entityManager->getConnection();
        $places = [WarehouseStock::NOWHERE => ['key' => WarehouseStock::NOWHERE, 'kind' => 'none', 'name' => 'Ohne Lagerort', 'label' => 'Ohne Lagerort', 'parents' => []]];
        $add = static function (string $key, string $kind, string $name, ?string $parent) use (&$places): void {
            $up = $parent !== null ? ($places[$parent] ?? null) : null;
            $places[$key] = [
                'key' => $key, 'kind' => $kind, 'name' => $name,
                'label' => $up !== null && $up['kind'] !== 'none' ? $up['label'] . ' · ' . $name : $name,
                'parents' => $up !== null ? [...$up['parents'], $up['key']] : [],
            ];
        };
        $racks = $conn->fetchAllAssociative('SELECT id, name, storage_address_id FROM storage_rack WHERE department_id = ?', [$departmentId]);
        $addressIds = array_values(array_unique(array_filter([...array_column($racks, 'storage_address_id'), ...array_column($batches, 'address_id')])));
        foreach ($conn->fetchAllAssociative("SELECT id, name FROM address WHERE id IN (?) OR (department_id = ? AND type = 'storage')", [$addressIds, $departmentId], [ArrayParameterType::STRING, \PDO::PARAM_STR]) as $a) {
            $add('a:' . $a['id'], 'address', trim((string) $a['name']) ?: 'Lager', null);
        }
        foreach ($racks as $r) {
            $add('r:' . $r['id'], 'rack', $r['name'], 'a:' . $r['storage_address_id']);
        }
        foreach ($conn->fetchAllAssociative('SELECT s.id, s.name, s.rack_id FROM storage_slot s JOIN storage_rack r ON r.id = s.rack_id WHERE r.department_id = ?', [$departmentId]) as $s) {
            $add('s:' . $s['id'], 'slot', $s['name'], 'r:' . $s['rack_id']);
        }

        // Kisten: alles, worin etwas liegt oder was als Kiste geführt ist
        $containers = $conn->fetchAllAssociative(<<<'SQL'
            SELECT b.id, m.name, COALESCE(NULLIF(b.serial_number, ''), NULLIF(b.label, '')) AS code, combo.name AS combo, combo.id AS combo_id
            FROM material_batch b
            JOIN material_item m ON m.id = b.material_item_id
            LEFT JOIN LATERAL (SELECT c.id, c.name FROM material_item c WHERE c.linked_container_batch_id = b.id AND c.deleted_at IS NULL ORDER BY c.id LIMIT 1) combo ON true
            WHERE m.department_id = :dep AND (b.is_container OR m.is_container OR combo.name IS NOT NULL
                OR EXISTS (SELECT 1 FROM batch_storage_allocation a WHERE a.container_batch_id = b.id))
            SQL, ['dep' => $departmentId]);
        $byId = array_column($containers, null, 'id');
        $resolve = static function (string $id, int $depth) use (&$resolve, $add, &$places, $byId, $containerPlace): void {
            if (isset($places['c:' . $id]) || !isset($byId[$id])) {
                return;
            }
            $parent = $containerPlace[$id] ?? WarehouseStock::NOWHERE;
            // Kiste in Kiste; ein Kreis bricht nach wenigen Stufen ab
            if (str_starts_with($parent, 'c:')) {
                if ($depth < 5) {
                    $resolve(substr($parent, 2), $depth + 1);
                }
                $parent = isset($places[$parent]) ? $parent : WarehouseStock::NOWHERE;
            }
            $c = $byId[$id];
            $name = $c['combo'] ?? $c['name'];
            $add('c:' . $id, 'container', $c['code'] !== null && $c['code'] !== $name ? $name . ' (' . $c['code'] . ')' : $name, $parent);
            $places['c:' . $id]['combo_id'] = $c['combo_id'];
        };
        foreach (array_keys($byId) as $id) {
            $resolve((string) $id, 0);
        }

        return $places;
    }

    /**
     * Offene Mengen laufender Aktivitäten, auch von fremden Departments mit unserem Material.
     *
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>} Packpositionen, Kisten mit Inhalt
     */
    private function activityQuantities(string $departmentId): array
    {
        $conn = $this->entityManager->getConnection();
        $away = 'GREATEST(GREATEST(p.quantity_packed, p.quantity_issued) - p.quantity_stored, 0)';
        $params = ['dep' => $departmentId, 'done' => [Activity::STATUS_COMPLETED, Activity::STATUS_CANCELLED]];
        $types = ['done' => ArrayParameterType::STRING];
        $packs = $conn->fetchAllAssociative(<<<SQL
            SELECT p.activity_id, a.name AS activity, p.material_item_id AS material_id, $away AS away
            FROM activity_pack_item p
            JOIN activity a ON a.id = p.activity_id
            JOIN material_item m ON m.id = p.material_item_id
            WHERE m.department_id = :dep AND a.deleted_at IS NULL AND a.status NOT IN (:done)
            ORDER BY p.activity_id, p.id
            SQL, $params, $types);
        // Nur Lagerkisten: bei virtuellen Kombos ist quantity_packed die Sollmenge je Set, der Fortschritt steht in der Packposition
        $contents = $conn->fetchAllAssociative(<<<SQL
            SELECT c.activity_id, a.name AS activity, c.container_batch_id, sb.material_item_id AS shell_material_id,
                   p.material_item_id AS material_id, p.material_batch_id AS batch_id, $away AS away
            FROM activity_pack_container c
            JOIN activity a ON a.id = c.activity_id
            JOIN material_batch sb ON sb.id = c.container_batch_id
            JOIN material_item sm ON sm.id = sb.material_item_id
            LEFT JOIN activity_pack_container_item p ON p.pack_container_id = c.id AND p.material_item_id <> sb.material_item_id
            WHERE sm.department_id = :dep AND a.deleted_at IS NULL AND a.status NOT IN (:done)
            ORDER BY c.activity_id, c.id, p.id
            SQL, $params, $types);

        return [$packs, $contents];
    }
}
