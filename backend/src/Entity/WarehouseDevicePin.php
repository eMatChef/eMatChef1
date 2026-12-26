<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Persönlicher 6-stelliger PIN einer Person für genau ein Lager-Gerät (password_hash, nie im Klartext). */
#[ORM\Entity]
#[ORM\Table(name: 'warehouse_device_pin')]
#[ORM\UniqueConstraint(name: 'uniq_warehouse_device_pin', columns: ['warehouse_device_id', 'user_id'])]
#[ORM\Index(name: 'idx_warehouse_device_pin_user', columns: ['user_id'])]
class WarehouseDevicePin
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: WarehouseDevice::class)]
    #[ORM\JoinColumn(name: 'warehouse_device_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private WarehouseDevice $device;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'pin_hash', type: 'string', length: 255)]
    private string $pinHash;

    public function __construct(WarehouseDevice $device, User $user, string $pinHash)
    {
        $this->device = $device;
        $this->user = $user;
        $this->pinHash = $pinHash;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getDevice(): WarehouseDevice
    {
        return $this->device;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getPinHash(): string
    {
        return $this->pinHash;
    }

    public function setPinHash(string $pinHash): self
    {
        $this->pinHash = $pinHash;

        return $this;
    }
}
