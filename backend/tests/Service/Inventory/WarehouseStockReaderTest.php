<?php

declare(strict_types=1);

namespace App\Tests\Service\Inventory;

use App\Service\Inventory\WarehouseStockReader;
use PHPUnit\Framework\TestCase;

/** An welchem Lagerort fehlt, was gerade an Aktivitäten unterwegs ist? */
final class WarehouseStockReaderTest extends TestCase
{
    public function testContentOfACrateIsTakenOnlyOnce(): void
    {
        $rows = [
            self::row('kiste', 'k1', 's:1', 1),
            self::row('teller', 't1', 'c:k1', 20),
            self::row('teller', 't1', 's:1', 30),
            self::row('teller', 't2', 's:2', 5),
        ];
        // 25 Teller gepackt, 20 davon in der Kiste
        $away = self::away($rows, [], [['kiste', 1], ['teller', 25]], [['k1', 'kiste', 'teller', 20]]);
        self::assertSame([1, 20, 5, 0], $away);
    }

    public function testComboTakesItsCrateAndContent(): void
    {
        $rows = [self::row('kombo', 'ko', 's:1', 1), self::row('kiste', 'k1', 's:1', 1), self::row('topf', 'p1', 'c:k1', 2), self::row('topf', 'p1', 's:3', 4)];
        self::assertSame([1, 1, 2, 0], self::away($rows, ['kombo' => 'k1'], [['kombo', 1]], [['k1', 'kiste', 'topf', 2]]));
        // Kombo wieder eingelagert: nichts mehr unterwegs
        self::assertSame([0, 0, 0, 0], self::away($rows, ['kombo' => 'k1'], [['kombo', 0]], [['k1', 'kiste', 'topf', 0]]));
    }

    public function testNeverMoreAwayThanThereIs(): void
    {
        self::assertSame([3, 2], self::away([self::row('seil', 'a', 's:1', 3), self::row('seil', 'b', 's:2', 2)], [], [['seil', 9]], []));
    }

    /** @return array<string, mixed> */
    private static function row(string $material, string $batch, string $place, int $qty): array
    {
        return ['material_id' => $material, 'material_name' => $material, 'category_id' => null, 'batch_id' => $batch, 'allocation_id' => null, 'serial' => null, 'serialized' => false, 'owner' => null, 'place' => $place, 'qty' => $qty, 'away' => 0, 'activities' => []];
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<string, string> $combos
     * @param list<array{0: string, 1: int}> $packs
     * @param list<array{0: string, 1: string, 2: string, 3: int}> $contents
     * @return list<int>
     */
    private static function away(array $rows, array $combos, array $packs, array $contents): array
    {
        $result = WarehouseStockReader::applyAway(
            $rows,
            $combos,
            array_map(static fn (array $p): array => ['activity_id' => 'a1', 'activity' => 'Lager', 'material_id' => $p[0], 'away' => $p[1]], $packs),
            array_map(static fn (array $c): array => ['activity_id' => 'a1', 'activity' => 'Lager', 'container_batch_id' => $c[0], 'shell_material_id' => $c[1], 'material_id' => $c[2], 'batch_id' => null, 'away' => $c[3]], $contents),
        );

        return array_column($result, 'away');
    }
}
