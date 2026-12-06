<?php

declare(strict_types=1);

namespace App\Tests\Util\Id;

use App\Entity\Department;
use App\Entity\MaterialBatch;
use App\Entity\Membership;
use App\Util\IdGenerator;
use PHPUnit\Framework\TestCase;

class IdGeneratorV2Test extends TestCase
{
    private const RANDOM = '[0-9a-hjkmnp-tv-z]';

    public function testMasterDataIdIsPrefixPlusSeventeenRandomChars(): void
    {
        $id = IdGenerator::forEntity(new Department());

        self::assertSame(20, strlen($id));
        self::assertMatchesRegularExpression('/^odp' . self::RANDOM . '{17}$/', $id);
    }

    public function testYearIdContainsResolvedYear(): void
    {
        $id = IdGenerator::forEntity(new MaterialBatch(), 2027);

        self::assertSame(20, strlen($id));
        self::assertMatchesRegularExpression('/^mba2027' . self::RANDOM . '{13}$/', $id);
    }

    public function testYearIdWithoutYearThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdGenerator::forEntity(new MaterialBatch());
    }

    public function testYearOutsideFourDigitsThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdGenerator::forEntity(new MaterialBatch(), 999);
    }

    public function testExceptedEntityThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        IdGenerator::forEntity(new Membership());
    }

    public function testOneMillionIdsWithoutDuplicate(): void
    {
        $seen = [];
        $entity = new MaterialBatch();
        for ($i = 0; $i < 1_000_000; ++$i) {
            $seen[IdGenerator::forEntity($entity, 2027)] = true;
        }

        self::assertCount(1_000_000, $seen);
    }
}
