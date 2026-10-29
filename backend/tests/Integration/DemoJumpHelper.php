<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoTimelineJump;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerInterface;

/** Seed-Tests: erst zum Zeitpunkt des Anlass-Departments springen (Schritte bis dahin abspielen), dann prüfen. */
final class DemoJumpHelper
{
    public const END = '2027-12-31T00:00:00';

    public static function to(ContainerInterface $c, string $at = self::END): void
    {
        /** @var EntityManagerInterface $em */
        $em = $c->get('doctrine')->getManager();
        $id = $em->getConnection()->fetchOne("SELECT id FROM department WHERE demo_scenario_key=?", [DemoScenarioKey::GROSSANLASS_EVENT]);
        $department = $id ? $em->find(Department::class, $id) : null;
        if ($department === null) {
            return;
        }
        $target = new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
        $c->get(DemoTimelineJump::class)->jump($department, $target, false);
        $c->get(BusinessClock::class)->travelTo($department, $target);
        $em->clear();
    }
}
