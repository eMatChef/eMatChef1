<?php

declare(strict_types=1);

namespace App\Tests\Service\Log;

use App\Entity\Department;
use App\Entity\Log\AbstractLogEntry;
use App\Entity\LogDepMaterial;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class LogServiceTest extends TestCase
{
    public function testMaterialEntrySetsScopeActorRequestAndRedacts(): void
    {
        $department = $this->createMock(Department::class);
        $department->method('getOrganisationId')->willReturn('org0000000000000000a');
        $persisted = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->with(Department::class, 'odp0000000000000000a')->willReturn($department);
        $em->method('persist')->willReturnCallback(static function (object $o) use (&$persisted): void {
            $persisted[] = $o;
        });
        $requests = new RequestStack();
        $requests->push(new Request());
        $service = new LogService($em, null, $requests);

        $material = $this->createMock(MaterialItem::class);
        $material->method('getId')->willReturn('mit0000000000000000a');
        $material->method('getDepartmentId')->willReturn('odp0000000000000000a');
        $actor = $this->createMock(User::class);
        $actor->method('getId')->willReturn('ous0000000000000000a');

        $first = $service->material($material, 'batch.updated', [
            'qty' => ['old' => 1, 'new' => 2],
            'api_token' => ['old' => 'a', 'new' => 'b'],
        ], [['type' => 'batch', 'id' => 'mba0000000000000000a']], 'Grund', $actor);
        $second = $service->material($material, 'material.updated');

        self::assertSame([$first, $second], $persisted);
        self::assertInstanceOf(LogDepMaterial::class, $first);
        self::assertSame('material', $first->getSubjectType());
        self::assertSame('mit0000000000000000a', $first->getSubjectId());
        self::assertSame('odp0000000000000000a', $first->getDepartmentId());
        self::assertSame('org0000000000000000a', $first->getOrganisationId());
        self::assertSame('ous0000000000000000a', $first->getActorUserId());
        self::assertSame(AbstractLogEntry::ACTOR_USER, $first->getActorKind());
        self::assertSame(['old' => 1, 'new' => 2], $first->getChanges()['qty']);
        self::assertSame(['old' => null, 'new' => '[redacted]'], $first->getChanges()['api_token']);
        self::assertSame([['type' => 'batch', 'id' => 'mba0000000000000000a']], $first->getRelated());
        self::assertSame('Grund', $first->getNote());
        self::assertSame('UTC', $first->getOccurredAt()->getTimezone()->getName());

        // ohne angemeldeten Benutzer: System; gleiche Anfrage, gleiche Request-ID
        self::assertNull($second->getActorUserId());
        self::assertSame(AbstractLogEntry::ACTOR_SYSTEM, $second->getActorKind());
        self::assertNotNull($first->getRequestId());
        self::assertSame($first->getRequestId(), $second->getRequestId());
    }

    public function testForSubjectRejectsUnknownType(): void
    {
        $service = new LogService($this->createMock(EntityManagerInterface::class));

        $this->expectException(\InvalidArgumentException::class);
        $service->forSubject('unknown', 'x', 'odp0000000000000000a', null);
    }
}
