<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\DepartmentGrossanlassMap;
use App\Entity\DepartmentGrossanlassPlace;
use App\Entity\DepartmentGrossanlassPlaceTask;
use App\Entity\DepartmentGrossanlassTask;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/** Kartenmodell im Ausgangsschema: Form, Verknüpfung zu Aufgaben, Plan-Einpassung, keine gespeicherte Planposition. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class GrossanlassMapModelIntegrationTest extends TestCase
{
    private const D = 'deptsa000001';

    public function testPlaceShapeTaskLinksAndMapAnchoringArePersisted(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $conn->executeStatement("INSERT INTO department_grossanlass_place (id,department_id,name,kind,shape,geometry,latitude,longitude,starred,created_at) VALUES ('plsa00000001',?, 'Leitung Nord','poi','line','[{\"lat\":47.0,\"lng\":8.0},{\"lat\":47.1,\"lng\":8.1}]',47.05,8.05,false,now())", [self::D]);
                $conn->executeStatement("INSERT INTO department_grossanlass_place (id,department_id,name,kind,latitude,longitude,starred,created_at) VALUES ('plsa00000002',?, 'Eingang','poi',47.0,8.0,false,now())", [self::D]);
                $conn->executeStatement("INSERT INTO department_grossanlass_place_task (place_id,task_id) VALUES ('plsa00000001','gtsa00000001'), ('plsa00000002','gtsa00000001')");
                $conn->executeStatement("INSERT INTO department_grossanlass_map (id,department_id,name,image_width,image_height,overlay_opacity,corners,control_points,created_at,updated_at) VALUES ('mpsa00000001',?, 'Plan',100,50,0.9,'[{\"lat\":47.1,\"lng\":8.0},{\"lat\":47.1,\"lng\":8.2},{\"lat\":47.0,\"lng\":8.2},{\"lat\":47.0,\"lng\":8.0}]','[{\"x\":0,\"y\":0,\"lat\":47.1,\"lng\":8.0}]',now(),now())", [self::D]);
                $em->clear();

                $line = $em->find(DepartmentGrossanlassPlace::class, 'plsa00000001');
                self::assertSame('line', $line->getShape());
                self::assertCount(2, $line->getGeometry());
                self::assertNull($line->getPolygon());
                self::assertSame('point', $em->find(DepartmentGrossanlassPlace::class, 'plsa00000002')->getShape());

                $task = $em->find(DepartmentGrossanlassTask::class, 'gtsa00000001');
                $links = $em->getRepository(DepartmentGrossanlassPlaceTask::class)->findBy(['task' => $task]);
                self::assertCount(2, $links, 'eine Aufgabe, zwei Objekte; ein Objekt kann mehreren Aufgaben dienen');

                $map = $em->find(DepartmentGrossanlassMap::class, 'mpsa00000001');
                self::assertCount(4, $map->getCorners());
                self::assertSame(47.1, $map->getControlPoints()[0]['lat']);

                // Löschen der Aufgabe entfernt nur die Zuordnung, nicht die Objekte.
                $conn->executeStatement("DELETE FROM department_grossanlass_task WHERE id = 'gtsa00000001'");
                self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM department_grossanlass_place_task'));
                self::assertSame(2, (int) $conn->fetchOne("SELECT count(*) FROM department_grossanlass_place WHERE department_id = ?", [self::D]));
                self::assertSame(0, (int) $conn->fetchOne("SELECT count(*) FROM information_schema.columns WHERE table_name = 'department_grossanlass_place' AND column_name IN ('map_x','map_y','polygon')"));
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), []);
    }
}
