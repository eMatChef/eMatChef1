<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\GroupController;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\Membership;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\GroupAccessService;
use App\Service\GroupDeletionService;
use App\Service\Security\DepartmentAccessGuard;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Gruppen und ihre Mitglieder lesen nur Mitglieder des Departments und Verwaltungszuständige. */
final class GroupControllerAccessTest extends TestCase
{
    private const DEPARTMENT = 'dep-1';
    private const EMAIL = 'mitglied@example.org';

    /** @return iterable<string, array{string, string|null, bool, int}> */
    public static function readers(): iterable
    {
        foreach (['list', 'get'] as $endpoint) {
            yield "$endpoint: Mitglied eines anderen Departments" => [$endpoint, 'dep-2', false, 403];
            yield "$endpoint: Mitglied des Departments" => [$endpoint, self::DEPARTMENT, false, 200];
            yield "$endpoint: verwaltungszuständig ohne Mitgliedschaft" => [$endpoint, null, true, 200];
        }
    }

    #[DataProvider('readers')]
    public function testReadAccess(string $endpoint, ?string $memberOf, bool $admin, int $status): void
    {
        $response = $this->call($endpoint, $memberOf, $admin);
        $body = (string) $response->getContent();

        self::assertSame($status, $response->getStatusCode());
        if ($status === 403) {
            self::assertSame(['error' => 'Kein Zugriff auf dieses Department'], json_decode($body, true));

            return;
        }
        $data = json_decode($body, true);
        $group = $endpoint === 'list' ? $data[0] : $data;
        self::assertSame('grp-1', $group['id']);
        self::assertSame([self::EMAIL], array_column($group['members'], 'email'));
    }

    private function call(string $endpoint, ?string $memberOf, bool $admin): JsonResponse
    {
        $group = (new Group())->setId('grp-1')->setDepartmentId(self::DEPARTMENT)->setName('Gruppe');
        $member = (new User())->setId('usr-2')->setProfile((new Profile())->setId('prf-2')->setEmail(self::EMAIL));
        $groupMembership = (new GroupMembership())->setUser($member)->setGroup($group)->setRole('member');

        $memberships = $this->createStub(EntityRepository::class);
        $memberships->method('findOneBy')->willReturnCallback(
            fn (array $criteria): ?Membership => $criteria === ['userId' => 'usr-1', 'departmentId' => $memberOf]
                ? $this->createStub(Membership::class)
                : null,
        );
        $repositories = [
            Membership::class => $memberships,
            Group::class => $this->repository($group),
            GroupMembership::class => $this->repository($groupMembership),
        ];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class): EntityRepository => $repositories[$class]);
        $admins = $this->createStub(AdminCapabilityChecker::class);
        $admins->method('canAdministerDepartment')->willReturn($admin);

        $controller = new GroupController(
            $em,
            new GroupAccessService($em),
            (new \ReflectionClass(GroupDeletionService::class))->newInstanceWithoutConstructor(),
            new DepartmentAccessGuard($em, $admins),
        );
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken((new User())->setId('usr-1'), 'main', ['ROLE_USER']));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $controller->setContainer($container);

        return $endpoint === 'list'
            ? $controller->list(Request::create('/api/groups', 'GET', ['department_id' => self::DEPARTMENT]))
            : $controller->get('grp-1');
    }

    /** @return EntityRepository<object> */
    private function repository(object $entity): EntityRepository
    {
        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn([$entity]);
        $builder = $this->createStub(QueryBuilder::class);
        foreach (['where', 'setParameter', 'orderBy', 'addOrderBy', 'innerJoin', 'addSelect'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getQuery')->willReturn($query);
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('find')->willReturn($entity);
        $repository->method('createQueryBuilder')->willReturn($builder);

        return $repository;
    }
}
