<?php

declare(strict_types=1);

namespace App\Tests\Service\Supplier;

use App\Entity\Department;
use App\Entity\Organisation;
use App\Entity\Profile;
use App\Entity\SupplierCompany;
use App\Entity\User;
use App\Repository\SupplierCompanyRepository;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Admin\AdminCapabilityDepartmentScope;
use App\Service\Supplier\SupplierCompanyFactory;
use App\Service\Supplier\SupplierCompanyManagementService;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Firmen anlegen, bearbeiten und sperren: Superadmin alles, Org-/Suborg-Admin nur Firmen der eigenen Organisation.
 */
final class SupplierCompanyManagementServiceTest extends TestCase
{
    private const ORG_A = 'orga00000001';
    private const ORG_B = 'orga00000002';
    private const KV = 'dept00000kv1';
    private const SUED = 'dept0000sued';
    private const FOREIGN = 'dept0000fore';

    /** @var array<string, Organisation> */
    private array $organisations = [];
    /** @var array<string, Department> */
    private array $departments = [];

    protected function setUp(): void
    {
        $this->organisations = [
            self::ORG_A => (new Organisation())->setId(self::ORG_A)->setName('Org A'),
            self::ORG_B => (new Organisation())->setId(self::ORG_B)->setName('Org B'),
        ];
        $this->departments = [
            self::KV => $this->department(self::KV, self::ORG_A),
            self::SUED => $this->department(self::SUED, self::ORG_A, self::KV),
            self::FOREIGN => $this->department(self::FOREIGN, self::ORG_B),
        ];
    }

    public function testWhoMayCreate(): void
    {
        $service = $this->service();

        self::assertTrue($service->canCreate($this->superadmin()));
        self::assertTrue($service->canCreate($this->orgchef(self::ORG_A)));
        self::assertTrue($service->canCreate($this->suborgchef(self::SUED)));
        self::assertFalse($service->canCreate($this->user('plain', ['ROLE_USER'])), 'normaler Benutzer');
        self::assertFalse($service->canCreate($this->user('noscope', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'])), 'Orgchef ohne Zuweisung');
    }

    public function testPlainUserCannotCreate(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->service()->create($this->user('plain', ['ROLE_USER']), ['name' => 'Zeltbau AG']);
    }

    public function testOrgchefCreatesActiveCompanyForOwnOrganisationWithoutPrivilegedFields(): void
    {
        $orgchef = $this->orgchef(self::ORG_A);
        $company = $this->service()->create($orgchef, [
            'name' => 'Zeltbau AG',
            'status' => 'pending',
            'manufacturer_key' => 'zeltbau',
            'linked_department_id' => self::KV,
            'capabilities' => ['repairs', 'operator'],
        ]);

        self::assertSame(SupplierCompany::STATUS_ACTIVE, $company->getStatus());
        self::assertNull($company->getManufacturerKey());
        self::assertNull($company->getLinkedDepartmentId());
        self::assertSame(['repairs'], $company->getCapabilities());
        self::assertSame($orgchef, $company->getCreatedBy());
        self::assertSame(self::ORG_A, $company->getCreatedByOrganisation()?->getId());
    }

    public function testSuborgchefCreatesForTheOrganisationOfItsDepartmentRoot(): void
    {
        $company = $this->service()->create($this->suborgchef(self::SUED), ['name' => 'Blachen GmbH']);

        self::assertSame(self::ORG_A, $company->getCreatedByOrganisation()?->getId());
    }

    public function testOrgchefCannotCreateForForeignOrganisation(): void
    {
        $this->expectException(AccessDeniedHttpException::class);
        $this->service()->create($this->orgchef(self::ORG_A), ['name' => 'X', 'organisation_id' => self::ORG_B]);
    }

    public function testManageOnlyCompaniesOfOwnOrganisation(): void
    {
        $service = $this->service();
        $own = $this->company(self::ORG_A);
        $foreign = $this->company(self::ORG_B);
        $legacy = $this->company(null);

        self::assertTrue($service->canManage($this->orgchef(self::ORG_A), $own));
        self::assertTrue($service->canManage($this->suborgchef(self::SUED), $own));
        self::assertFalse($service->canManage($this->orgchef(self::ORG_A), $foreign), 'fremde Organisation');
        self::assertFalse($service->canManage($this->orgchef(self::ORG_A), $legacy), 'vom Superadmin angelegt');
        self::assertFalse($service->canManage($this->user('plain', ['ROLE_USER']), $own));
        foreach ([$own, $foreign, $legacy] as $company) {
            self::assertTrue($service->canManage($this->superadmin(), $company));
        }
    }

    public function testOrgchefCannotEditForeignCompany(): void
    {
        $foreign = $this->company(self::ORG_B);
        $this->expectException(AccessDeniedHttpException::class);
        $this->service()->update($this->orgchef(self::ORG_A), $foreign, ['name' => 'Übernommen']);
    }

    public function testOrgchefEditsAndSuspendsOwnCompanyButCannotReactivate(): void
    {
        $service = $this->service();
        $orgchef = $this->orgchef(self::ORG_A);
        $own = $this->company(self::ORG_A);
        $own->setCapabilities([SupplierCompany::CAPABILITY_OPERATOR]);

        $service->update($orgchef, $own, [
            'name' => 'Neuer Name',
            'capabilities' => ['repairs'],
            'manufacturer_key' => 'ignoriert',
            'status' => 'suspended',
        ]);

        self::assertSame('Neuer Name', $own->getName());
        self::assertSame(['repairs', 'operator'], $own->getCapabilities(), 'operator bleibt beim Superadmin');
        self::assertNull($own->getManufacturerKey());
        self::assertSame(SupplierCompany::STATUS_SUSPENDED, $own->getStatus());

        try {
            $service->update($orgchef, $own, ['status' => 'active']);
            self::fail('Entsperren ist dem Superadmin vorbehalten');
        } catch (AccessDeniedHttpException) {
            self::assertSame(SupplierCompany::STATUS_SUSPENDED, $own->getStatus());
        }

        $service->update($this->superadmin(), $own, ['status' => 'active']);
        self::assertSame(SupplierCompany::STATUS_ACTIVE, $own->getStatus());
    }

    public function testOnlySuperadminSetsBillingFields(): void
    {
        $service = $this->service();
        $own = $this->company(self::ORG_A);
        $billing = ['billing_tier' => 'contribution', 'contract_until' => '2027-12-31', 'billing_note' => 'Pilot'];

        $service->update($this->orgchef(self::ORG_A), $own, $billing);
        self::assertSame(['billing_tier' => null, 'contract_until' => null, 'billing_note' => null], $own->billingToArray());

        $service->update($this->superadmin(), $own, $billing);
        self::assertSame($billing, $own->billingToArray());

        foreach ([['billing_tier' => 'gratis'], ['contract_until' => '31.12.2027'], ['contract_until' => '2027-02-30']] as $invalid) {
            try {
                $service->update($this->superadmin(), $own, $invalid);
                self::fail('ungültig: ' . json_encode($invalid));
            } catch (\InvalidArgumentException) {
            }
        }

        $service->update($this->superadmin(), $own, ['billing_tier' => '', 'contract_until' => null, 'billing_note' => ' ']);
        self::assertSame(['billing_tier' => null, 'contract_until' => null, 'billing_note' => null], $own->billingToArray());
    }

    private function service(): SupplierCompanyManagementService
    {
        $em = $this->entityManager();
        $factory = $this->createMock(SupplierCompanyFactory::class);
        $factory->method('createWithAddress')->willReturnCallback(
            static fn (string $name, array $addressData = [], ?string $manufacturerKey = null, array $capabilities = [], string $status = SupplierCompany::STATUS_PENDING, ?string $linkedDepartmentId = null): SupplierCompany => (new SupplierCompany())
                ->setId('supc00000001')
                ->setName($name)
                ->setManufacturerKey($manufacturerKey)
                ->setCapabilities($capabilities)
                ->setStatus($status)
                ->setLinkedDepartmentId($linkedDepartmentId),
        );

        return new SupplierCompanyManagementService(
            $em,
            $factory,
            $this->createMock(SupplierCompanyRepository::class),
            new AdminCapabilityChecker($em, new AdminCapabilityDepartmentScope($em)),
        );
    }

    private function entityManager(): EntityManagerInterface
    {
        $departments = $this->createMock(EntityRepository::class);
        $departments->method('findAll')->willReturn(array_values($this->departments));

        // wrapInTransaction steht in dieser ORM-Version nicht im Interface, nur in der Klasse.
        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->willReturn($departments);
        $em->method('find')->willReturnCallback(fn (string $class, string $id): ?object => match ($class) {
            Organisation::class => $this->organisations[$id] ?? null,
            Department::class => $this->departments[$id] ?? null,
            default => null,
        });
        $em->method('wrapInTransaction')->willReturnCallback(static fn (callable $fn): mixed => $fn());

        return $em;
    }

    private function company(?string $organisationId): SupplierCompany
    {
        return (new SupplierCompany())
            ->setId('supc' . ($organisationId ?? 'legacy'))
            ->setName('Firma')
            ->setStatus(SupplierCompany::STATUS_ACTIVE)
            ->setCreatedByOrganisation($organisationId !== null ? $this->organisations[$organisationId] : null);
    }

    private function department(string $id, string $organisationId, ?string $parentId = null): Department
    {
        $department = (new Department())->setId($id)->setName($id)->setOrganisation($this->organisations[$organisationId]);
        $department->setParentId($parentId);

        return $department;
    }

    private function superadmin(): User
    {
        return $this->user('sa', ['ROLE_USER', 'ROLE_SUPERADMIN']);
    }

    private function orgchef(string $organisationId): User
    {
        return $this->user('org' . $organisationId, ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], [], [$organisationId]);
    }

    private function suborgchef(string $rootDepartmentId): User
    {
        return $this->user('sub' . $rootDepartmentId, ['ROLE_USER', 'ROLE_SUBORGCHEF'], [$rootDepartmentId]);
    }

    /**
     * @param list<string> $roles
     * @param list<string> $roots
     * @param list<string> $organisations
     */
    private function user(string $id, array $roles, array $roots = [], array $organisations = []): User
    {
        $profile = (new Profile())->setId(substr(str_pad('p' . $id, 12, '0'), 0, 12))->setRoles($roles);
        if ($roots !== [] || $organisations !== []) {
            $profile->setAdminCapabilities(['scope' => ['organisation_ids' => $organisations, 'department_root_ids' => $roots]]);
        }
        $user = (new User())->setId(substr(str_pad($id, 12, '0'), 0, 12));
        $user->setProfile($profile);

        return $user;
    }
}
