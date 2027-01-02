<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Entity\Department;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\Membership;
use App\Entity\Organisation;
use App\Entity\Profile;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Security\Permission\GrossanlassPermission;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Admin\AdminCapabilityDepartmentScope;
use App\Service\MembershipRoleCatalog;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class DepartmentPermissionCheckerTest extends TestCase
{
    private const PLAIN = 'dept0000plain';
    private const GA = 'dept000000ga0';
    private const OTHER = 'dept0000other';

    /** @var array<string, Department> */
    private array $departments = [];
    /** @var list<Membership> */
    private array $memberships = [];
    /** @var list<GroupMembership> */
    private array $groupMemberships = [];

    protected function setUp(): void
    {
        $org = (new Organisation())->setId('orga00000001');
        $foreign = (new Organisation())->setId('orga00000002');
        $this->departments = [
            self::PLAIN => (new Department())->setId(self::PLAIN)->setName('Abt')->setOrganisation($org),
            self::GA => (new Department())->setId(self::GA)->setName('GA')->setOrganisation($org)->setIsGrossanlass(true),
            self::OTHER => (new Department())->setId(self::OTHER)->setName('Fremd')->setOrganisation($foreign),
        ];
    }

    public function testEveryRoleOfBothAreasMatchesTheMatrix(): void
    {
        $users = [];
        foreach ([[self::PLAIN, false, MembershipRoleCatalog::DEPARTMENT_ROLES], [self::GA, true, MembershipRoleCatalog::GA_ROLES]] as [$departmentId, $ga, $roles]) {
            foreach ($roles as $role) {
                $user = $this->user('u' . $role);
                $this->memberships[] = $this->membership($user, $departmentId, $role);
                $users[] = [$user, $departmentId, $ga, $role];
            }
        }
        $checker = $this->checker();
        foreach ($users as [$user, $departmentId, $ga, $role]) {
            foreach (DepartmentPermission::all() as $permission) {
                self::assertSame(
                    \in_array($role, DepartmentPermissionMatrix::rolesFor($permission, $ga), true),
                    $checker->can($user, $departmentId, $permission),
                    "$role / $permission",
                );
            }
        }
    }

    public function testRoleOfTheOtherAreaNeverGrants(): void
    {
        $user = $this->user('mix');
        $this->memberships[] = $this->membership($user, self::GA, 'dep-mw');
        $this->memberships[] = $this->membership($user, self::PLAIN, 'ga-mw');
        $checker = $this->checker();

        self::assertFalse($checker->can($user, self::GA, DepartmentPermission::DEPARTMENT_MANAGE));
        self::assertFalse($checker->can($user, self::PLAIN, DepartmentPermission::DEPARTMENT_MANAGE));
    }

    public function testNonMemberEmptyIdAndAnonymousAreDenied(): void
    {
        $user = $this->user('non');
        $this->memberships[] = $this->membership($user, self::PLAIN, 'dep-mw');
        $checker = $this->checker();

        self::assertFalse($checker->can($user, self::OTHER, DepartmentPermission::INVENTORY_MANAGE));
        self::assertFalse($checker->can($user, '', DepartmentPermission::INVENTORY_MANAGE));
        self::assertFalse($checker->can($user, null, DepartmentPermission::INVENTORY_MANAGE));
        self::assertFalse($checker->can(null, self::PLAIN, DepartmentPermission::INVENTORY_MANAGE));
        self::assertSame(401, $checker->deny(null, self::PLAIN, DepartmentPermission::INVENTORY_MANAGE)?->getStatusCode());
        self::assertSame(403, $checker->deny($user, self::OTHER, DepartmentPermission::INVENTORY_MANAGE)?->getStatusCode());
        self::assertNull($checker->deny($user, self::PLAIN, DepartmentPermission::INVENTORY_MANAGE));
    }

    public function testSuperadminWithoutMembershipHasOnlyStructureAndMemberRights(): void
    {
        $sa = $this->user('sa', ['ROLE_USER', 'ROLE_SUPERADMIN']);
        $checker = $this->checker();
        foreach (DepartmentPermission::all() as $permission) {
            $grants = DepartmentPermissionMatrix::adminScopeGrants($permission);
            self::assertSame($grants, $checker->can($sa, self::GA, $permission), $permission);
            self::assertSame($grants, $checker->can($sa, self::OTHER, $permission), $permission);
        }
        self::assertFalse($checker->can($sa, self::PLAIN, DepartmentPermission::ACCOUNTING_MANAGE));
        self::assertFalse($checker->can($sa, self::PLAIN, DepartmentPermission::DEPARTMENT_INBOX_MANAGE));
        self::assertFalse($checker->can($sa, self::PLAIN, DepartmentPermission::ACTIVITIES_MANAGE_ALL));
        self::assertTrue($checker->can($sa, self::PLAIN, DepartmentPermission::MEMBERS_MANAGE));
        self::assertFalse($checker->can($sa, '', DepartmentPermission::DEPARTMENT_MANAGE));
    }

    public function testSuperadminAsMemberHasTheRoleRightsPlusStructure(): void
    {
        $sa = $this->user('sa', ['ROLE_USER', 'ROLE_SUPERADMIN']);
        $this->memberships[] = $this->membership($sa, self::PLAIN, 'dep-mw');
        $this->memberships[] = $this->membership($sa, self::GA, 'ga-u');
        $checker = $this->checker();
        foreach (DepartmentPermission::all() as $permission) {
            $admin = DepartmentPermissionMatrix::adminScopeGrants($permission);
            self::assertSame(
                $admin || \in_array('dep-mw', DepartmentPermissionMatrix::rolesFor($permission, false), true),
                $checker->can($sa, self::PLAIN, $permission),
                "dep-mw: $permission",
            );
            self::assertSame(
                $admin || \in_array('ga-u', DepartmentPermissionMatrix::rolesFor($permission, true), true),
                $checker->can($sa, self::GA, $permission),
                "ga-u: $permission",
            );
        }
    }

    public function testAdminInScopeWithoutMembershipFollowsTheMatrixAndStopsAtTheScope(): void
    {
        $admin = $this->user('adm', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], ['orga00000001']);
        $checker = $this->checker();
        foreach (DepartmentPermission::all() as $permission) {
            self::assertSame(
                DepartmentPermissionMatrix::adminScopeGrants($permission),
                $checker->can($admin, self::PLAIN, $permission),
                "im Scope: $permission",
            );
            self::assertFalse($checker->can($admin, self::OTHER, $permission), "ausser Scope: $permission");
        }
    }

    public function testAdminRoleWithoutScopeGrantsNothing(): void
    {
        $admin = $this->user('nos', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF']);

        self::assertFalse($this->checker()->can($admin, self::PLAIN, DepartmentPermission::DEPARTMENT_MANAGE));
    }

    public function testMembershipRoleIsNormalised(): void
    {
        $user = $this->user('mw');
        $this->memberships[] = $this->membership($user, self::PLAIN, 'dep-mw');

        self::assertSame('dep-mw', $this->checker()->membershipRole($user, self::PLAIN));
        self::assertNull($this->checker()->membershipRole($user, self::GA));
    }

    /** Erwartete `ga.*`-Schlüssel je GA-Rolle (Default-Regeln aus GrossanlassAccessRoles), ohne Präfix `ga.`. */
    private const GA_EXPECTED = [
        'ga-mw' => ['ausgabe.operate', 'closure.view', 'company_contacts.view', 'desk_shift.manage', 'drive_card.verify', 'drive_details.view', 'einsatz.approve', 'gmail.connect', 'inquiry.take', 'mail.draft', 'mail.send', 'mail_settings.view', 'mailbox.work', 'material.view', 'overview.view', 'procurement.manage', 'setup.manage', 'setup.release', 'staffing.manage', 'staffing.view', 'struktur.manage', 'trip.release'],
        'ga-cmw' => ['ausgabe.operate', 'closure.view', 'company_contacts.view', 'desk_shift.manage', 'drive_card.verify', 'drive_details.view', 'einsatz.approve', 'gmail.connect', 'inquiry.take', 'mail_settings.view', 'mailbox.work', 'material.view', 'overview.view', 'procurement.manage', 'setup.manage', 'staffing.view', 'struktur.manage', 'trip.release'],
        'ga-dc' => ['closure.view', 'company_contacts.view', 'drive_card.verify', 'drive_details.view', 'gmail.connect', 'mail_settings.view', 'material.view', 'overview.view', 'setup.manage', 'setup.release', 'staffing.manage', 'staffing.view', 'struktur.manage'],
        'ga-komm' => ['company_contacts.view', 'gmail.connect', 'mail_settings.view', 'mailbox.work'],
        'ga-spon' => ['company_contacts.view', 'gmail.connect', 'mail_settings.view', 'mailbox.work'],
        'ga-lw' => ['closure.view', 'desk_shift.manage', 'drive_card.verify', 'drive_details.view', 'einsatz.approve', 'gmail.connect', 'material.view', 'overview.view', 'staffing.view', 'trip.release'],
        'ga-clw' => ['closure.view', 'desk_shift.manage', 'drive_card.verify', 'drive_details.view', 'einsatz.approve', 'gmail.connect', 'material.view', 'overview.view', 'staffing.view', 'trip.release'],
        'ga-bl' => ['gmail.connect', 'material.view'],
        'ga-hv' => ['closure.view', 'drive_card.verify', 'gmail.connect', 'staffing.manage', 'staffing.view'],
        'ga-subhv' => ['closure.view', 'drive_card.verify', 'gmail.connect', 'staffing.manage', 'staffing.view'],
        'ga-u' => ['gmail.connect', 'own_assignments.view'],
        'ga-b' => ['gmail.connect', 'own_assignments.view'],
        'ga-h' => ['gmail.connect', 'own_assignments.view'],
        'ga-archiveviewer' => ['gmail.connect'],
    ];

    public function testGrantedForListsExactlyTheRightsOfEveryRole(): void
    {
        $users = [];
        foreach ([[self::PLAIN, MembershipRoleCatalog::DEPARTMENT_ROLES], [self::GA, MembershipRoleCatalog::GA_ROLES]] as [$departmentId, $roles]) {
            foreach ($roles as $role) {
                $user = $this->user('g' . $role);
                $this->memberships[] = $this->membership($user, $departmentId, $role);
                $users[] = [$user, $departmentId, $role];
            }
        }
        $checker = $this->checker();
        foreach ($users as [$user, $departmentId, $role]) {
            $expected = array_values(array_filter(DepartmentPermission::all(), static fn (string $p): bool => $checker->can($user, $departmentId, $p)));
            if ($departmentId === self::GA) {
                $expected = [...$expected, ...array_map(static fn (string $k): string => 'ga.' . $k, self::GA_EXPECTED[$role])];
            }
            sort($expected);
            self::assertSame($expected, $checker->grantedFor($user, $departmentId), $role);
        }
        self::assertSame(MembershipRoleCatalog::GA_ROLES, array_keys(self::GA_EXPECTED), 'jede GA-Rolle steht in der Tabelle');
    }

    public function testGrantedForSuperadminWithoutMembershipHasOnlyStructureAndMemberRights(): void
    {
        $sa = $this->user('sa', ['ROLE_USER', 'ROLE_SUPERADMIN']);

        self::assertSame(DepartmentPermissionMatrix::adminScopePermissions(), $this->checker()->grantedFor($sa, self::GA));
        self::assertSame([], $this->checker()->grantedFor($sa, 'unbekannt0001'));

        $this->memberships[] = $this->membership($sa, self::PLAIN, 'dep-mw');
        $checker = $this->checker();
        $expected = array_values(array_filter(DepartmentPermission::all(), static fn (string $p): bool => $checker->can($sa, self::PLAIN, $p)));
        sort($expected);
        self::assertSame($expected, $checker->grantedFor($sa, self::PLAIN));
        self::assertContains(DepartmentPermission::ACCOUNTING_MANAGE, $expected);
    }

    public function testGrantedForAdminInScopeWithoutMembershipAndAsMember(): void
    {
        $admin = $this->user('adm', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], ['orga00000001']);
        self::assertSame(DepartmentPermissionMatrix::adminScopePermissions(), $this->checker()->grantedFor($admin, self::PLAIN));
        self::assertSame([], $this->checker()->grantedFor($admin, self::OTHER));

        $this->memberships[] = $this->membership($admin, self::GA, 'ga-komm');
        $granted = $this->checker()->grantedFor($admin, self::GA);
        foreach ([...DepartmentPermissionMatrix::adminScopePermissions(), GrossanlassPermission::MAILBOX_WORK, DepartmentPermission::MATERIAL_MANAGE] as $permission) {
            self::assertContains($permission, $granted);
        }
        self::assertNotContains(GrossanlassPermission::SETUP_MANAGE, $granted);
    }

    public function testRoleOfTheOtherAreaGrantsNothingInGrantedFor(): void
    {
        $user = $this->user('mix2');
        $this->memberships[] = $this->membership($user, self::GA, 'dep-mw');

        self::assertSame([], $this->checker()->grantedFor($user, self::GA));
    }

    public function testProcurementDelegateKeyComesFromCanProcureInThisGrossanlass(): void
    {
        $delegate = $this->user('del');
        $plain = $this->user('pla');
        foreach ([$delegate, $plain] as $user) {
            $this->memberships[] = $this->membership($user, self::GA, 'ga-u');
        }
        $group = (new Group())->setId('grp000000001')->setName('Bau')->setDepartment($this->departments[self::GA]);
        $foreignGroup = (new Group())->setId('grp000000002')->setName('Fremd')->setDepartment($this->departments[self::PLAIN]);
        $this->groupMemberships[] = (new GroupMembership())->setUser($delegate)->setGroup($group)->setCanProcure(true);
        $this->groupMemberships[] = (new GroupMembership())->setUser($plain)->setGroup($group)->setCanProcure(false);
        $this->groupMemberships[] = (new GroupMembership())->setUser($plain)->setGroup($foreignGroup)->setCanProcure(true);
        $checker = $this->checker();

        self::assertContains(GrossanlassPermission::PROCUREMENT_DELEGATE, $checker->grantedFor($delegate, self::GA));
        self::assertNotContains(GrossanlassPermission::PROCUREMENT_DELEGATE, $checker->grantedFor($plain, self::GA));
        self::assertNotContains(GrossanlassPermission::PROCUREMENT_MANAGE, $checker->grantedFor($delegate, self::GA));
    }

    /**
     * Gruppenleiter ohne `can_procure` dürfen laut canProcureInGroup beschaffen, aber resolveProcurementGroupScope (Offerten-Liste)
     * liefert ihnen nichts: darum kein Delegierten-Schlüssel, solange das Backend das so hält.
     */
    public function testGroupLeaderWithoutCanProcureIsNoProcurementDelegate(): void
    {
        $leader = $this->user('lea');
        $this->memberships[] = $this->membership($leader, self::GA, 'ga-u');
        $group = (new Group())->setId('grp000000003')->setName('Bau')->setDepartment($this->departments[self::GA]);
        $this->groupMemberships[] = (new GroupMembership())->setUser($leader)->setGroup($group)->setRole('leader')->setCanProcure(false);

        self::assertNotContains(GrossanlassPermission::PROCUREMENT_DELEGATE, $this->checker()->grantedFor($leader, self::GA));
    }

    private function checker(): DepartmentPermissionChecker
    {
        $em = $this->entityManager();

        return new DepartmentPermissionChecker($em, new AdminCapabilityChecker($em, new AdminCapabilityDepartmentScope($em)));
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
        $groupMemberships = new class($this->groupMemberships) extends EntityRepository {
            /** @param list<GroupMembership> $memberships */
            public function __construct(private array $memberships)
            {
            }

            public function findBy(array $criteria, ?array $orderBy = null, $limit = null, $offset = null): array
            {
                return array_values(array_filter(
                    $this->memberships,
                    static fn (GroupMembership $m): bool => $m->getUserId() === $criteria['userId'] && $m->getCanProcure() === $criteria['canProcure'],
                ));
            }
        };
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => match ($class) {
            Department::class => $departments,
            Membership::class => $memberships,
            GroupMembership::class => $groupMemberships,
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

    /**
     * @param list<string> $roles
     * @param list<string> $organisations Scope: ganze Organisationen
     */
    private function user(string $id, array $roles = ['ROLE_USER'], array $organisations = []): User
    {
        $profile = (new Profile())->setId(str_pad('p' . $id, 12, '0'))->setRoles($roles);
        if ($organisations !== []) {
            $profile->setAdminCapabilities(['scope' => ['organisation_ids' => $organisations, 'department_root_ids' => []]]);
        }
        $user = (new User())->setId(str_pad($id, 12, '0'));
        $user->setProfile($profile);

        return $user;
    }

    private function membership(User $user, string $departmentId, string $role): Membership
    {
        $membership = (new Membership())->setUser($user)->setDepartment($this->departments[$departmentId])->setRole($role);
        $membership->setDepartmentId($departmentId);

        return $membership;
    }
}
