<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\DepartmentArchiveGateSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DepartmentArchiveGateSubscriberTest extends TestCase
{
    public function testDepartmentIdComesFromPathQueryOrJsonBody(): void
    {
        self::assertSame('dep1', DepartmentArchiveGateSubscriber::departmentIdOf(Request::create('/api/departments/dep1/members', 'POST')));
        self::assertSame('dep2', DepartmentArchiveGateSubscriber::departmentIdOf(Request::create('/api/materials?department_id=dep2', 'POST')));
        self::assertSame('dep3', DepartmentArchiveGateSubscriber::departmentIdOf(Request::create('/api/materials', 'POST', [], [], [], [], '{"department_id":"dep3"}')));
        self::assertSame('dep4', DepartmentArchiveGateSubscriber::departmentIdOf(Request::create('/api/activities', 'PATCH', [], [], [], [], '{"departmentId":"dep4"}')));
        self::assertNull(DepartmentArchiveGateSubscriber::departmentIdOf(Request::create('/api/materials', 'POST', [], [], [], [], 'kein json')));
    }
}
