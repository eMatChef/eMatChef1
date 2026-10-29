<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassApiKey;
use App\Entity\DepartmentGrossanlassHelper;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Zugriffsschlüssel je Anlass für Fremdtools. Ein Schlüssel darf nur die Verfügbarkeit der Helfer seines Anlasses lesen und
 * erfassen; er ist kein Benutzerkonto. Der Klartext erscheint einmal bei der Erstellung, gespeichert wird nur der Hash.
 */
final class GrossanlassApiKeyService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassHelperPoolService $helpers,
    ) {
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /** @return array{id: string, name: string, key: string} */
    public function create(Department $department, User $actor, string $name): array
    {
        $this->assertManage($department, $actor);
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Name des Schlüssels ist erforderlich (höchstens 120 Zeichen)');
        }
        $key = 'gak_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $row = new DepartmentGrossanlassApiKey($department->getId(), $name, self::hash($key), $actor->getId());
        $this->entityManager->persist($row);
        $this->entityManager->flush();

        return ['id' => $row->getId(), 'name' => $row->getName(), 'key' => $key];
    }

    /** @return list<array<string, mixed>> */
    public function list(Department $department, User $actor): array
    {
        $this->assertManage($department, $actor);
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassApiKey::class)->findBy(['departmentId' => $department->getId()], ['createdAt' => 'DESC']) as $row) {
            $out[] = [
                'id' => $row->getId(),
                'name' => $row->getName(),
                'active' => $row->isActive(),
                'created_at' => $row->getCreatedAt()->format(\DateTimeInterface::ATOM),
                'last_used_at' => $row->getLastUsedAt()?->format(\DateTimeInterface::ATOM),
            ];
        }

        return $out;
    }

    public function revoke(Department $department, User $actor, string $keyId): void
    {
        $this->assertManage($department, $actor);
        $row = $this->entityManager->find(DepartmentGrossanlassApiKey::class, $keyId);
        if (!$row instanceof DepartmentGrossanlassApiKey || $row->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Schlüssel nicht gefunden');
        }
        $row->revoke();
        $this->entityManager->flush();
    }

    /** Löst den Schlüssel auf; unbekannt und widerrufen sind nicht zu unterscheiden. */
    public function resolve(string $key): DepartmentGrossanlassApiKey
    {
        $row = $key === '' ? null : $this->entityManager->getRepository(DepartmentGrossanlassApiKey::class)->findOneBy(['keyHash' => self::hash($key)]);
        if (!$row instanceof DepartmentGrossanlassApiKey || !$row->isActive()) {
            throw new \RuntimeException('Ungültiger Schlüssel');
        }
        $row->touch();
        $this->entityManager->flush();

        return $row;
    }

    /** @return list<array<string, mixed>> Helfer des Anlasses mit ihrer Verfügbarkeit (nur Name und Fenster). */
    public function helpersWithAvailability(DepartmentGrossanlassApiKey $key): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassHelper::class)->findBy(['departmentId' => $key->getDepartmentId(), 'status' => 'active']) as $helper) {
            $out[] = [
                'id' => $helper->getId(),
                'name' => trim($helper->getFirstName() . ' ' . $helper->getLastName()),
                'availability' => $this->helpers->availabilityOfHelper($helper->getId()),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function addAvailability(DepartmentGrossanlassApiKey $key, string $helperId, mixed $from, mixed $to): array
    {
        return $this->helpers->addAvailabilityUnchecked($this->department($key), $helperId, $from, $to);
    }

    public function removeAvailability(DepartmentGrossanlassApiKey $key, string $availabilityId): void
    {
        $this->helpers->removeAvailabilityUnchecked($this->department($key), $availabilityId, null);
    }

    private function department(DepartmentGrossanlassApiKey $key): Department
    {
        $department = $this->entityManager->find(Department::class, $key->getDepartmentId());
        if (!$department instanceof Department) {
            throw new \RuntimeException('Ungültiger Schlüssel');
        }

        return $department;
    }

    private function assertManage(Department $department, User $actor): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageStaffing($actor, $department)) {
            throw new \RuntimeException('Keine Berechtigung für den Helferpool');
        }
    }
}
