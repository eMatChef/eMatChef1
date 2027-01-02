<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\AddressController;
use App\Entity\Address;
use App\Entity\Membership;
use App\Entity\User;
use App\Service\ActivitySharedVenueService;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Grossanlass\GrossanlassStorageLagerplatzService;
use App\Service\MaterialWizardSupplierService;
use App\Service\Onboarding\OnboardingSandboxService;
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

/** Kontakte: lesen nur Mitglieder und Verwaltungszuständige, schreiben nur Mitglieder; Basisrollen nur ausgewählte Typen. */
final class AddressControllerAccessTest extends TestCase
{
    private const DEPARTMENT = 'dep-1';

    /** @return iterable<string, array{string}> */
    public static function endpoints(): iterable
    {
        foreach (['list', 'get', 'create', 'update', 'delete', 'setPrimary', 'restore', 'permanentDelete', 'materialWizardSuppliers'] as $endpoint) {
            yield $endpoint => [$endpoint];
        }
    }

    #[DataProvider('endpoints')]
    public function testNonMemberIsDenied(string $endpoint): void
    {
        $address = $this->address('customer');

        self::assertSame(403, $this->call($endpoint, $address, null)->getStatusCode());
        self::assertFalse($address->isDeleted());
        self::assertSame('Kontakt', $address->getName());
    }

    /** @return iterable<string, array{string, string|null, bool, string, int}> */
    public static function rules(): iterable
    {
        yield 'Verwaltung liest' => ['get', null, true, 'customer', 200];
        yield 'Verwaltung liest Liste' => ['list', null, true, 'customer', 200];
        yield 'Verwaltung ändert nicht' => ['update', null, true, 'customer', 403];
        yield 'Verwaltung löscht nicht' => ['delete', null, true, 'customer', 403];
        yield 'Materialwart liest Benutzeradresse' => ['get', 'dep-mw', false, 'user', 200];
        yield 'Materialwart löscht' => ['delete', 'dep-mw', false, 'customer', 200];
        foreach (['dep-u', 'dep-l1', 'ga-u', 'ga-h'] as $role) {
            yield "$role liest Eventstandort" => ['get', $role, false, 'event_poi', 200];
            yield "$role liest keine Benutzeradresse" => ['get', $role, false, 'user', 403];
            yield "$role liest keine Kunden" => ['get', $role, false, 'customer', 403];
            yield "$role legt keine Kunden an" => ['create', $role, false, 'customer', 403];
            yield "$role löscht kein Lager" => ['delete', $role, false, 'storage', 403];
            yield "$role löscht Treffpunkt" => ['delete', $role, false, 'meeting', 200];
        }
    }

    #[DataProvider('rules')]
    public function testRules(string $endpoint, ?string $role, bool $admin, string $type, int $status): void
    {
        self::assertSame($status, $this->call($endpoint, $this->address($type), $role, $admin)->getStatusCode());
    }

    private function address(string $type): Address
    {
        $address = new Address();
        $address->setId('adr-1');
        $address->setScope(Address::SCOPE_DEPARTMENT);
        $address->setDepartmentId(self::DEPARTMENT);
        $address->setType($type);
        $address->setName('Kontakt');

        return $address;
    }

    private function call(string $endpoint, Address $address, ?string $role, bool $admin = false): JsonResponse
    {
        $membership = $role === null ? null : (new Membership())->setRole($role);
        $memberships = $this->createStub(EntityRepository::class);
        $memberships->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?Membership => $criteria === ['userId' => 'usr-1', 'departmentId' => self::DEPARTMENT] ? $membership : null,
        );
        $addresses = $this->createStub(EntityRepository::class);
        $addresses->method('find')->willReturn($address);

        $query = $this->createStub(Query::class);
        $query->method('getResult')->willReturn([$address]);
        $builder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'from', 'where', 'andWhere', 'setParameter', 'orderBy', 'addOrderBy'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getQuery')->willReturn($query);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('createQueryBuilder')->willReturn($builder);
        $departments = $this->createStub(EntityRepository::class);
        $departments->method('find')->willReturn(new \App\Entity\Department());
        $em->method('getRepository')->willReturnCallback(static fn (string $class): EntityRepository => match ($class) {
            Membership::class => $memberships,
            Address::class => $addresses,
            default => $departments,
        });
        $admins = $this->createStub(AdminCapabilityChecker::class);
        $admins->method('canAdministerDepartment')->willReturn($admin);
        $storage = $this->createStub(GrossanlassStorageLagerplatzService::class);
        $storage->method('deletionBlockers')->willReturn([]);

        $controller = new AddressController(
            $em,
            $this->createStub(MaterialWizardSupplierService::class),
            $this->createStub(ActivitySharedVenueService::class),
            $this->createStub(OnboardingSandboxService::class),
            $storage,
            new DepartmentAccessGuard($em, $admins),
        );
        $user = (new User())->setId('usr-1')->setProfileId('prf-1');
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', ['ROLE_USER']));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $controller->setContainer($container);

        $query = Request::create('/api/addresses', 'GET', ['department_id' => self::DEPARTMENT]);
        $body = Request::create('/api/addresses', 'POST', content: json_encode(
            ['department_id' => self::DEPARTMENT, 'type' => $address->getType(), 'name' => 'Neu'],
            \JSON_THROW_ON_ERROR,
        ));

        return match ($endpoint) {
            'list' => $controller->list($query),
            'materialWizardSuppliers' => $controller->materialWizardSuppliers($query),
            'create' => $controller->create($body),
            'update' => $controller->update('adr-1', $body),
            'get' => $controller->get('adr-1'),
            'delete' => $controller->delete('adr-1'),
            'setPrimary' => $controller->setPrimary('adr-1'),
            'restore' => $controller->restore('adr-1'),
            default => $controller->permanentDelete('adr-1'),
        };
    }
}
