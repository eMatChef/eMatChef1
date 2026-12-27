<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\SupplierApiKey;
use App\Entity\SupplierCompany;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Zugriffsschlüssel der Firmen-API. Wer sie verwalten darf (Firmen-Admin), prüft der Controller. */
class SupplierApiKeyService
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** @return array{id: ?string, name: string, key: string} Klartext nur hier, danach nicht mehr abrufbar */
    public function create(SupplierCompany $company, User $user, string $name): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('Name des Schlüssels ist erforderlich (höchstens 120 Zeichen)');
        }
        $key = 'sak_' . bin2hex(random_bytes(32));
        $row = new SupplierApiKey($company, $user, $name, hash('sha256', $key));
        $this->entityManager->persist($row);
        $this->entityManager->flush();

        return ['id' => $row->getId(), 'name' => $name, 'key' => $key];
    }

    /** @return list<array<string, mixed>> */
    public function list(string $companyId): array
    {
        return array_map(static fn (SupplierApiKey $row): array => [
            'id' => $row->getId(),
            'name' => $row->getName(),
            'active' => $row->isActive(),
            'created_at' => $row->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'last_used_at' => $row->getLastUsedAt()?->format(\DateTimeInterface::ATOM),
        ], $this->entityManager->getRepository(SupplierApiKey::class)->findBy(['supplierCompany' => $companyId], ['createdAt' => 'DESC']));
    }

    public function revoke(string $companyId, string $keyId): void
    {
        $row = $this->entityManager->getRepository(SupplierApiKey::class)->findOneBy(['id' => $keyId, 'supplierCompany' => $companyId]);
        if (!$row instanceof SupplierApiKey) {
            throw new \OutOfBoundsException('Schlüssel nicht gefunden');
        }
        $row->revoke();
        $this->entityManager->flush();
    }

    /** Gültiger Schlüssel einer aktiven Reparaturfirma, sonst null (der Grund wird nicht unterschieden). */
    public function resolve(string $key): ?SupplierApiKey
    {
        $row = $key === '' ? null : $this->entityManager->getRepository(SupplierApiKey::class)->findOneBy(['keyHash' => hash('sha256', $key)]);
        if (!$row instanceof SupplierApiKey || !$row->isActive()
            || !$row->getSupplierCompany()->isActive()
            || !$row->getSupplierCompany()->hasCapability(SupplierCompany::CAPABILITY_REPAIRS)) {
            return null;
        }
        $row->touch();
        $this->entityManager->flush();

        return $row;
    }
}
