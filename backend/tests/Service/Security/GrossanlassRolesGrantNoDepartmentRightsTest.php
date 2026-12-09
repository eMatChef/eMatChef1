<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\Organisation;
use App\Entity\Profile;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Admin\AdminCapabilityDepartmentScope;
use App\Service\GroupAccessService;
use App\Service\MembershipRoleCatalog;
use App\Service\Security\DepartmentAccessGuard;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

/**
 * GA-Fachrollen geben keine Rechte in normalen Departments: weder im Parent, unter dem der Grossanlass angelegt ist
 * (`GrossanlassDepartmentCreateService` setzt nur `parent`), noch im Geschwister-Department oder in einer fremden
 * Organisation. Eine zusätzliche Department-Rolle bringt genau ihre eigenen Rechte, die GA-Rolle addiert nichts.
 */
final class GrossanlassRolesGrantNoDepartmentRightsTest extends TestCase
{
    private const PARENT = 'dept000parent';
    private const GA = 'dept000000ga0';
    private const SIBLING = 'dept00sibling';
    private const FOREIGN = 'dept00foreign';
    private const NOT_GA = [self::PARENT, self::SIBLING, self::FOREIGN];

    /** @var array<string, Department> */
    private array $departments = [];
    /** @var list<Membership> */
    private array $memberships = [];

    protected function setUp(): void
    {
        $org = (new Organisation())->setId('orga00000001');
        $foreign = (new Organisation())->setId('orga00000002');
        $parent = (new Department())->setId(self::PARENT)->setName('Abteilung')->setOrganisation($org);
        $this->departments = [
            self::PARENT => $parent,
            self::GA => (new Department())->setId(self::GA)->setName('Lager 2027')->setOrganisation($org)->setIsGrossanlass(true)->setParent($parent),
            self::SIBLING => (new Department())->setId(self::SIBLING)->setName('Materialstelle')->setOrganisation($org)->setParent($parent),
            self::FOREIGN => (new Department())->setId(self::FOREIGN)->setName('Fremd')->setOrganisation($foreign),
        ];
    }

    public function testNoGaRoleGrantsAnythingOutsideTheGrossanlass(): void
    {
        $users = [];
        foreach (MembershipRoleCatalog::GA_ROLES as $role) {
            $users[$role] = $this->user('u' . $role);
            $this->memberships[] = $this->membership($users[$role], self::GA, $role);
        }
        [$checker, $guard, $groups, $capabilities] = $this->services();

        foreach ($users as $role => $user) {
            foreach (self::NOT_GA as $departmentId) {
                foreach (DepartmentPermission::all() as $permission) {
                    self::assertFalse($checker->can($user, $departmentId, $permission), "$role in $departmentId: $permission");
                    self::assertSame(403, $checker->deny($user, $departmentId, $permission)?->getStatusCode(), "$role in $departmentId: $permission");
                }
                self::assertFalse($guard->canAccess($user, $departmentId), "$role liest $departmentId");
                self::assertFalse($guard->canManage($user, $departmentId), "$role verwaltet $departmentId");
                self::assertSame(403, $guard->deny($user, $departmentId)?->getStatusCode());
                self::assertSame(403, $guard->denyManage($user, $departmentId)?->getStatusCode());
                self::assertFalse($groups->userHasDepartmentMembership($user->getId(), $departmentId));
                self::assertFalse($groups->canFullyManageDepartmentGroups($user, $departmentId), "$role Gruppen in $departmentId");
                self::assertFalse($capabilities->canAdministerDepartment($user, $departmentId));
            }
            self::assertSame([self::GA], $capabilities->getAccessibleDepartmentIds($user), $role);
            self::assertTrue($guard->canAccess($user, self::GA), $role);
        }
    }

    public function testGaRoleAddsNothingToAnAdditionalDepartmentRole(): void
    {
        foreach (MembershipRoleCatalog::GA_ROLES as $gaRole) {
            $this->memberships = [];
            $user = $this->user('d' . $gaRole);
            $this->memberships[] = $this->membership($user, self::GA, $gaRole);
            $this->memberships[] = $this->membership($user, self::PARENT, 'dep-u');
            [$checker, $guard] = $this->services();

            foreach (DepartmentPermission::all() as $permission) {
                self::assertSame(
                    \in_array('dep-u', DepartmentPermissionMatrix::rolesFor($permission, false), true),
                    $checker->can($user, self::PARENT, $permission),
                    "$gaRole + dep-u im Parent: $permission",
                );
                self::assertFalse($checker->can($user, self::SIBLING, $permission), "$gaRole + dep-u im Geschwister: $permission");
            }
            self::assertTrue($guard->canAccess($user, self::PARENT));
            self::assertSame(DepartmentPermissionMatrix::allows('dep-u', DepartmentPermission::DEPARTMENT_MANAGE), $guard->canManage($user, self::PARENT));
            self::assertFalse($guard->canAccess($user, self::SIBLING));
        }
    }

    /** @return array{DepartmentPermissionChecker, DepartmentAccessGuard, GroupAccessService, AdminCapabilityChecker} */
    private function services(): array
    {
        $em = $this->entityManager();
        $capabilities = new AdminCapabilityChecker($em, new AdminCapabilityDepartmentScope($em));

        return [
            new DepartmentPermissionChecker($em, $capabilities),
            new DepartmentAccessGuard($em, $capabilities),
            new GroupAccessService($em),
            $capabilities,
        ];
    }

    private function entityManager(): EntityManagerInterface
    {
        $departments = new class($this->departments) extends EntityRepository {
            /** @param array<string, Department> $departments */
            public function __construct(private array $departments)
            {
            }

            public function find(mixed $id, $lockMode = null, $lockVersion = null): ?object
            {
                return $this->departments[$id] ?? null;
            }

            public function findAll(): array
            {
                return array_values($this->departments);
            }

            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
            {
                $organisation = $criteria['organisationId'] ?? null;

                return array_values(array_filter(
                    $this->departments,
                    static fn (Department $d): bool => $organisation === null || $d->getOrganisationId() === $organisation,
                ));
            }
        };
        $memberships = new class($this->memberships) extends EntityRepository {
            /** @param list<Membership> $memberships */
            public function __construct(private array $memberships)
            {
            }

            public function findOneBy(array $criteria, ?array $orderBy = null): ?object
            {
                foreach ($this->memberships as $m) {
                    if ($m->getUserId() === $criteria['userId'] && $m->getDepartmentId() === $criteria['departmentId']) {
                        return $m;
                    }
                }

                return null;
            }

            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
            {
                return array_values(array_filter($this->memberships, static fn (Membership $m): bool => $m->getUserId() === ($criteria['userId'] ?? null)));
            }
        };
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => match ($class) {
            Department::class => $departments,
            Membership::class => $memberships,
            default => new class extends EntityRepository {
                public function __construct()
                {
                }

                public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
                {
                    return [];
                }
            },
        });

        return $em;
    }

    private function user(string $id): User
    {
        $user = (new User())->setId(substr(str_pad(preg_replace('/[^a-z0-9]/', '', $id) ?? $id, 12, '0'), 0, 12));
        $user->setProfile((new Profile())->setId('p' . substr((string) $user->getId(), 1))->setRoles(['ROLE_USER']));

        return $user;
    }

    private function membership(User $user, string $departmentId, string $role): Membership
    {
        $membership = (new Membership())->setUser($user)->setDepartment($this->departments[$departmentId])->setRole($role);
        $membership->setDepartmentId($departmentId);

        return $membership;
    }
}
