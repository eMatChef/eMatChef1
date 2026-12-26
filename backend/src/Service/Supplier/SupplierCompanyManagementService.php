<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\Address;
use App\Entity\Department;
use App\Entity\Organisation;
use App\Entity\SupplierCompany;
use App\Entity\User;
use App\Repository\SupplierCompanyRepository;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Supplier-Firmen anlegen und pflegen (docs/supplier/reparaturen-firmen.md, Abschnitt 3).
 *
 * Superadmin: alle Firmen, alle Felder. Org-/Suborg-Admin: legt Firmen an (sofort aktiv, plattformweit sichtbar) und
 * bearbeitet bzw. sperrt nur Firmen, die eine Organisation seines Scopes angelegt hat. Entsperren, Hersteller-Schlüssel,
 * Department-Verknüpfung (operator) und Mitglieder bleiben beim Superadmin.
 */
class SupplierCompanyManagementService
{
    private const ORG_ADMIN_CAPABILITIES = [
        SupplierCompany::CAPABILITY_CATALOG,
        SupplierCompany::CAPABILITY_DELIVERY,
        SupplierCompany::CAPABILITY_TEMPLATES,
        SupplierCompany::CAPABILITY_REPAIRS,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SupplierCompanyFactory $supplierCompanyFactory,
        private SupplierCompanyRepository $supplierCompanyRepository,
        private AdminCapabilityChecker $adminCapabilityChecker,
    ) {
    }

    public function canCreate(User $user): bool
    {
        return $this->adminCapabilityChecker->isSuperAdmin($user) || $this->organisationIds($user) !== [];
    }

    public function canManage(User $user, SupplierCompany $company): bool
    {
        if ($this->adminCapabilityChecker->isSuperAdmin($user)) {
            return true;
        }
        $organisationId = $company->getCreatedByOrganisation()?->getId();

        return $organisationId !== null && \in_array($organisationId, $this->organisationIds($user), true);
    }

    /** @return list<SupplierCompany> */
    public function listManageable(User $user): array
    {
        if ($this->adminCapabilityChecker->isSuperAdmin($user)) {
            return $this->supplierCompanyRepository->findBy([], ['name' => 'ASC']);
        }
        $organisationIds = $this->organisationIds($user);
        if ($organisationIds === []) {
            return [];
        }

        return $this->supplierCompanyRepository->findBy(['createdByOrganisation' => $organisationIds], ['name' => 'ASC']);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws AccessDeniedHttpException|NotFoundHttpException|\InvalidArgumentException
     */
    public function create(User $user, array $data): SupplierCompany
    {
        if (!$this->canCreate($user)) {
            throw new AccessDeniedHttpException('Zugriff verweigert');
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('name ist erforderlich');
        }

        $isSuperAdmin = $this->adminCapabilityChecker->isSuperAdmin($user);
        $organisation = $this->resolveCreatingOrganisation($user, $this->nullableString($data['organisation_id'] ?? null));
        $capabilities = SupplierCompanyFactory::normalizeCapabilities((array) ($data['capabilities'] ?? []));

        if ($isSuperAdmin) {
            $status = SupplierCompanyFactory::normalizeStatus((string) ($data['status'] ?? SupplierCompany::STATUS_ACTIVE));
            $manufacturerKey = $this->nullableString($data['manufacturer_key'] ?? null);
            $linkedDepartmentId = $this->resolveDepartmentId($data['linked_department_id'] ?? null);
        } else {
            $status = SupplierCompany::STATUS_ACTIVE;
            $manufacturerKey = null;
            $linkedDepartmentId = null;
            $capabilities = array_values(array_intersect($capabilities, self::ORG_ADMIN_CAPABILITIES));
        }

        return $this->entityManager->wrapInTransaction(function () use (
            $user,
            $data,
            $name,
            $organisation,
            $capabilities,
            $status,
            $manufacturerKey,
            $linkedDepartmentId,
        ): SupplierCompany {
            $company = $this->supplierCompanyFactory->createWithAddress(
                name: $name,
                addressData: \is_array($data['address'] ?? null) ? $data['address'] : [],
                manufacturerKey: $manufacturerKey,
                capabilities: $capabilities,
                status: $status,
                linkedDepartmentId: $linkedDepartmentId,
            );
            $company->setCreatedBy($user);
            $company->setCreatedByOrganisation($organisation);
            $this->entityManager->flush();

            return $company;
        });
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws AccessDeniedHttpException|NotFoundHttpException|\InvalidArgumentException
     */
    public function update(User $user, SupplierCompany $company, array $data): void
    {
        if (!$this->canManage($user, $company)) {
            throw new AccessDeniedHttpException('Zugriff verweigert');
        }
        $isSuperAdmin = $this->adminCapabilityChecker->isSuperAdmin($user);

        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            if ($name === '') {
                throw new \InvalidArgumentException('name darf nicht leer sein');
            }
            $company->setName($name);
        }
        if (array_key_exists('capabilities', $data)) {
            $capabilities = SupplierCompanyFactory::normalizeCapabilities((array) $data['capabilities']);
            if (!$isSuperAdmin) {
                // Fähigkeiten ausserhalb der Org-Admin-Liste (operator) bleiben, wie der Superadmin sie gesetzt hat.
                $capabilities = array_merge(
                    array_values(array_intersect($capabilities, self::ORG_ADMIN_CAPABILITIES)),
                    array_values(array_diff($company->getCapabilities(), self::ORG_ADMIN_CAPABILITIES)),
                );
            }
            $company->setCapabilities($capabilities);
        }
        if (array_key_exists('status', $data)) {
            $status = SupplierCompanyFactory::normalizeStatus((string) $data['status']);
            // Org-/Suborg-Admins dürfen sperren; entsperren nur der Superadmin, sonst wäre seine Sperre wirkungslos.
            if (!$isSuperAdmin && $status !== $company->getStatus() && $status !== SupplierCompany::STATUS_SUSPENDED) {
                throw new AccessDeniedHttpException('Entsperren darf nur der Plattform-Admin');
            }
            $company->setStatus($status);
        }
        if (\is_array($data['address'] ?? null)) {
            $address = $company->getSupplierAddress();
            if ($address === null && $company->getSupplierAddressId()) {
                $address = $this->entityManager->find(Address::class, $company->getSupplierAddressId());
            }
            if ($address instanceof Address) {
                $this->supplierCompanyFactory->applyAddressPatch($address, $data['address']);
            }
        }
        if ($isSuperAdmin) {
            if (array_key_exists('manufacturer_key', $data)) {
                $company->setManufacturerKey($this->nullableString($data['manufacturer_key']));
            }
            if (array_key_exists('linked_department_id', $data)) {
                $company->setLinkedDepartmentId($this->resolveDepartmentId($data['linked_department_id']));
            }
            $this->applyBilling($company, $data);
        }

        $company->updateTimestamps();
        $this->entityManager->flush();
    }

    /** @param array<string, mixed> $data */
    private function applyBilling(SupplierCompany $company, array $data): void
    {
        if (array_key_exists('billing_tier', $data)) {
            $tier = $this->nullableString($data['billing_tier']);
            if ($tier !== null && !\in_array($tier, SupplierCompany::BILLING_TIERS, true)) {
                throw new \InvalidArgumentException('billing_tier ist ungültig');
            }
            $company->setBillingTier($tier);
        }
        if (array_key_exists('contract_until', $data)) {
            $raw = $this->nullableString($data['contract_until']);
            $date = $raw === null ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
            if ($date === false || ($date !== null && $date->format('Y-m-d') !== $raw)) {
                throw new \InvalidArgumentException('contract_until muss ein Datum (JJJJ-MM-TT) sein');
            }
            $company->setContractUntil($date);
        }
        if (array_key_exists('billing_note', $data)) {
            $company->setBillingNote($this->nullableString($data['billing_note']));
        }
    }

    /**
     * Organisationen, in deren Namen der Benutzer Firmen anlegt und pflegt: beim Orgchef die zugewiesenen
     * Organisationen, beim Suborgchef die Organisationen seiner Department-Wurzeln (eine Suborg ist ein Department-
     * Teilbaum, keine eigene Organisation).
     *
     * @return list<string>
     */
    private function organisationIds(User $user): array
    {
        if (!$this->adminCapabilityChecker->hasGlobalAdminRole($user)) {
            return [];
        }

        return $this->adminCapabilityChecker->getAccessibleOrganisationIds($user) ?? [];
    }

    private function resolveCreatingOrganisation(User $user, ?string $requestedId): ?Organisation
    {
        if ($this->adminCapabilityChecker->isSuperAdmin($user)) {
            if ($requestedId === null) {
                return null;
            }
            $organisation = $this->entityManager->find(Organisation::class, $requestedId);
            if (!$organisation instanceof Organisation) {
                throw new NotFoundHttpException('organisation_id nicht gefunden');
            }

            return $organisation;
        }

        $allowed = $this->organisationIds($user);
        if ($requestedId === null) {
            if (\count($allowed) !== 1) {
                throw new \InvalidArgumentException('organisation_id ist erforderlich');
            }
            $requestedId = $allowed[0];
        }
        if (!\in_array($requestedId, $allowed, true)) {
            throw new AccessDeniedHttpException('Organisation ausserhalb des eigenen Bereichs');
        }
        $organisation = $this->entityManager->find(Organisation::class, $requestedId);
        if (!$organisation instanceof Organisation) {
            throw new NotFoundHttpException('organisation_id nicht gefunden');
        }

        return $organisation;
    }

    private function resolveDepartmentId(mixed $value): ?string
    {
        $departmentId = $this->nullableString($value);
        if ($departmentId !== null && !$this->entityManager->find(Department::class, $departmentId)) {
            throw new NotFoundHttpException('linked_department_id nicht gefunden');
        }

        return $departmentId;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }
}
