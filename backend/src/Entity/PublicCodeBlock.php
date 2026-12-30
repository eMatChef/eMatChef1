<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Vorab reservierte Public Codes eines Departments (Etiketten auf Vorrat, knowledge/02_core/02_Public-Codes-und-QR.md).
 * Die Codes sind zufällig, kein Nummernbereich; freie, zugeordnete und gesperrte Mengen ergeben sich aus `public_code.block_id`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'public_code_block')]
#[ORM\Index(name: 'idx_public_code_block_department', columns: ['department_id'])]
class PublicCodeBlock
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'string', length: 120)]
    private string $label;

    /** Ursprünglich reservierte Anzahl. */
    #[ORM\Column(type: 'integer')]
    private int $quantity;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    /** Ab dann darf das Department die Codes zuordnen. */
    #[ORM\Column(name: 'released_at', type: 'datetime', nullable: true)]
    private ?\DateTime $releasedAt = null;

    public function __construct(string $departmentId, string $label, int $quantity, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->label = $label;
        $this->quantity = $quantity;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getReleasedAt(): ?\DateTime
    {
        return $this->releasedAt;
    }

    public function release(): void
    {
        $this->releasedAt ??= new \DateTime();
    }
}
