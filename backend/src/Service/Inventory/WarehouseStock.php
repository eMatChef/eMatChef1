<?php

declare(strict_types=1);

namespace App\Service\Inventory;

/**
 * Was liegt wo: Bestand eines Departments je Charge und Lagerort, dazu was davon gerade an Aktivitäten unterwegs ist
 * (Momentaufnahme von {@see WarehouseStockReader}).
 *
 * @phpstan-type Row array{material_id: string, material_name: string, category_id: string|null, batch_id: string, allocation_id: string|null, serial: string|null, serialized: bool, owner: string|null, place: string, qty: int, away: int, activities: array<string, true>}
 * @phpstan-type Place array{key: string, kind: string, name: string, label: string, parents: list<string>, combo_id?: string|null}
 * @phpstan-type Position array{material_id: string, material_name: string, batch_id: string|null, serial: string|null, place: string, qty: int, away: int, owners: list<string>, activities: list<string>}
 */
final class WarehouseStock
{
    public const NOWHERE = 'none';

    /**
     * @param list<Row> $rows früher ablaufende Chargen zuerst, sonst älteste
     * @param array<string, Place> $places
     */
    public function __construct(
        public readonly array $rows,
        public readonly array $places,
    ) {
    }

    /**
     * Zählpositionen: je Artikel und Ort eine, bei Seriennummern je Stück eine.
     *
     * @param (callable(Row): bool)|null $filter
     * @return array<string, Position>
     */
    public function positions(?callable $filter = null): array
    {
        $positions = [];
        foreach ($this->rows as $row) {
            if ($filter !== null && !$filter($row)) {
                continue;
            }
            $batchId = $row['serialized'] ? $row['batch_id'] : null;
            $key = self::positionKey($row['material_id'], $batchId, $row['place']);
            $positions[$key] ??= [
                'material_id' => $row['material_id'], 'material_name' => $row['material_name'], 'batch_id' => $batchId,
                'serial' => $batchId !== null ? $row['serial'] : null, 'place' => $row['place'], 'qty' => 0, 'away' => 0, 'owners' => [], 'activities' => [],
            ];
            $positions[$key]['qty'] += $row['qty'];
            $positions[$key]['away'] += $row['away'];
            if ($row['owner'] !== null && !\in_array($row['owner'], $positions[$key]['owners'], true)) {
                $positions[$key]['owners'][] = $row['owner'];
            }
            $positions[$key]['activities'] = array_values(array_unique([...$positions[$key]['activities'], ...array_map('strval', array_keys($row['activities']))]));
        }

        return $positions;
    }

    /**
     * Zeilen eines Artikels (oder Stücks) an einem Ort; `all` = alle Orte.
     *
     * @return list<Row>
     */
    public function at(string $materialId, ?string $batchId, string $place): array
    {
        return array_values(array_filter($this->rows, static fn (array $r): bool => $r['material_id'] === $materialId
            && ($batchId === null || $r['batch_id'] === $batchId)
            && ($place === 'all' || $r['place'] === $place)));
    }

    /** Liegt der Ort im gewählten Ort (Gestell enthält Fächer, Fach enthält Kisten)? */
    public function isWithin(string $place, string $selected): bool
    {
        return $place === $selected || \in_array($selected, $this->places[$place]['parents'] ?? [], true);
    }

    public function label(string $place): string
    {
        return $this->places[$place]['label'] ?? $place;
    }

    public static function positionKey(string $materialId, ?string $batchId, string $place): string
    {
        return $materialId . '|' . $batchId . '|' . $place;
    }
}
