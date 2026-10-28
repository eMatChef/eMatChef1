<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\DepartmentGrossanlassPlace;
use PHPUnit\Framework\TestCase;

final class DepartmentGrossanlassPlaceGeometryTest extends TestCase
{
    private const SQUARE = [['lat' => 47.0, 'lng' => 8.0], ['lat' => 47.0, 'lng' => 8.1], ['lat' => 47.1, 'lng' => 8.1]];

    public function testPlaceIsAPointByDefault(): void
    {
        $place = new DepartmentGrossanlassPlace();
        self::assertSame(DepartmentGrossanlassPlace::SHAPE_POINT, $place->getShape());
        self::assertNull($place->getGeometry());
        self::assertNull($place->getPolygon());
    }

    public function testPolygonAndLineKeepTheirPoints(): void
    {
        $place = new DepartmentGrossanlassPlace();
        $place->setPolygon(self::SQUARE);
        self::assertSame('polygon', $place->getShape());
        self::assertSame(self::SQUARE, $place->getPolygon());

        $place->setGeometry(DepartmentGrossanlassPlace::SHAPE_LINE, self::SQUARE);
        self::assertSame('line', $place->getShape());
        self::assertSame(self::SQUARE, $place->getGeometry());
        self::assertNull($place->getPolygon(), 'eine Linie ist kein Polygon');
    }

    public function testClearingThePolygonTurnsItBackIntoAPoint(): void
    {
        $place = (new DepartmentGrossanlassPlace())->setPolygon(self::SQUARE);
        $place->setPolygon(null);
        self::assertSame('point', $place->getShape());
        self::assertNull($place->getGeometry());

        $line = (new DepartmentGrossanlassPlace())->setGeometry('line', self::SQUARE);
        $line->setPolygon(null);
        self::assertSame('line', $line->getShape(), 'das Löschen des Polygons lässt eine Linie unberührt');
    }

    public function testPointDropsAnyGeometry(): void
    {
        $place = (new DepartmentGrossanlassPlace())->setGeometry('point', self::SQUARE);
        self::assertNull($place->getGeometry());
    }
}
