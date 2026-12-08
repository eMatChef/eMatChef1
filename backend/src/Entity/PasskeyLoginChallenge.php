<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Offene WebAuthn-Challenge für den Login mit Passkey (noch kein User bekannt). Einmal verwendbar; nur der Hash liegt vor.
 */
#[ORM\Entity]
#[ORM\Table(name: 'passkey_login_challenge')]
#[ORM\UniqueConstraint(name: 'uniq_passkey_login_challenge', columns: ['challenge_hash'])]
class PasskeyLoginChallenge
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'challenge_hash', type: 'string', length: 64)]
    private string $challengeHash;

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTime $expiresAt;

    public function __construct(string $challengeHash, \DateTime $expiresAt)
    {
        $this->challengeHash = $challengeHash;
        $this->expiresAt = $expiresAt;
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
}
