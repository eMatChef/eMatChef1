<?php

declare(strict_types=1);

namespace App\Service\Storage;

use App\Entity\Address;
use App\Entity\Department;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Neues Material erst, wenn das Department einen Lagerstandort mit Gestell und Fach hat. */
final class StorageSetupGuard
{
    public const CODE = 'storage_setup_required';

    private const MESSAGES = [
        'address' => 'Es fehlt ein Lagerstandort. Lege zuerst Lagerstandort, Gestell und Fach an.',
        'rack' => 'Es fehlt ein Gestell. Lege zuerst ein Gestell mit mindestens einem Fach an.',
        'slot' => 'Es fehlt ein Fach. Lege zuerst im Gestell mindestens ein Fach an.',
    ];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Was je Lagerstandort und im ganzen Department noch fehlt (null = Material kann erfasst werden).
     *
     * @return array{missing: ?string, addresses: list<array{id: string, missing: ?string}>}
     */
    public function status(string $departmentId): array
    {
        /** @var list<array{id: string, racks: int|string, slots: int|string}> $rows */
        $rows = $this->entityManager->createQuery(
            'SELECT a.id AS id, COUNT(DISTINCT r.id) AS racks, COUNT(DISTINCT s.id) AS slots'
            . ' FROM ' . Address::class . ' a'
            . ' LEFT JOIN ' . StorageRack::class . ' r WITH r.storageAddressId = a.id AND r.isActive = true'
            . ' LEFT JOIN ' . StorageSlot::class . ' s WITH s.rackId = r.id AND s.isActive = true'
            . " WHERE a.departmentId = :department AND a.type = 'storage' AND a.deletedAt IS NULL"
            . ' GROUP BY a.id ORDER BY a.id',
        )->setParameter('department', $departmentId)->getArrayResult();

        $addresses = array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'missing' => match (true) {
                (int) $row['slots'] > 0 => null,
                (int) $row['racks'] > 0 => 'slot',
                default => 'rack',
            },
        ], $rows);
        $states = array_column($addresses, 'missing');

        return [
            'missing' => match (true) {
                $states === [] => 'address',
                \in_array(null, $states, true) => null,
                \in_array('slot', $states, true) => 'slot',
                default => 'rack',
            },
            'addresses' => $addresses,
        ];
    }

    /** Im Grossanlass gilt die Regel nicht: sein Lager wird über die Lagerplätze des Anlasses geführt. */
    public function deny(string $departmentId): ?JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if ($department instanceof Department && $department->isGrossanlass()) {
            return null;
        }
        $missing = $this->status($departmentId)['missing'];

        return $missing === null
            ? null
            : new JsonResponse(['error' => self::MESSAGES[$missing], 'code' => self::CODE, 'missing' => $missing], 409);
    }
}
