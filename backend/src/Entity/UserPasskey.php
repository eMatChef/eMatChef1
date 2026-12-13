<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Passkey (WebAuthn-Credential) als zweiter Faktor. Gespeichert wird nur der öffentliche Schlüssel samt Zähler
 * (normalisierter CredentialRecord der webauthn-lib), kein Geheimnis.
 */
#[ORM\Entity]
#[ORM\Table(name: 'user_passkey')]
#[ORM\UniqueConstraint(name: 'uniq_user_passkey_credential', columns: ['credential'])]
#[ORM\Index(name: 'idx_user_passkey_user', columns: ['user_id'])]
class UserPasskey
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Credential-ID base64url (ohne Padding). */
    #[ORM\Column(name: 'credential', type: 'string', length: 1400)]
    private string $credentialId;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $record;

    #[ORM\Column(type: 'string', length: 80)]
    private string $name;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'last_used_at', type: 'datetime', nullable: true)]
    private ?\DateTime $lastUsedAt = null;

    /** @param array<string, mixed> $record */
    public function __construct(User $user, string $credentialId, array $record, string $name)
    {
        $this->user = $user;
        $this->credentialId = $credentialId;
        $this->record = $record;
        $this->setName($name);
        $this->createdAt = new \DateTime();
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

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCredentialId(): string
    {
        return $this->credentialId;
    }

    /** @return array<string, mixed> */
    public function getRecord(): array
    {
        return $this->record;
    }

    /** @param array<string, mixed> $record */
    public function markUsed(array $record): self
    {
        $this->record = $record;
        $this->lastUsedAt = new \DateTime();

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $name = trim($name);
        $this->name = mb_substr($name === '' ? 'Passkey' : $name, 0, 80);

        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getLastUsedAt(): ?\DateTime
    {
        return $this->lastUsedAt;
    }
}
