<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AuthMethod;
use Doctrine\ORM\Mapping as ORM;

/**
 * Serverseitige logische Login-Sitzung. Die ID ist die `sid` im JWT; Refresh-Tokens hängen daran.
 * Ein widerrufener Datensatz macht JWT und Refresh-Tokens der Sitzung sofort ungültig.
 */
#[ORM\Entity(repositoryClass: \App\Repository\UserSessionRepository::class)]
#[ORM\Table(name: 'user_session')]
#[ORM\Index(name: 'idx_user_session_user', columns: ['user_id', 'revoked_at'])]
class UserSession
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid')]
    private string $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'auth_method', type: 'string', length: 32, enumType: AuthMethod::class)]
    private AuthMethod $authMethod;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'last_seen_at', type: 'datetime')]
    private \DateTime $lastSeenAt;

    /** Roh-User-Agent (gekürzt), nur für spätere Geräteanzeige; kein Fingerprinting. */
    #[ORM\Column(name: 'user_agent', type: 'string', length: 255, nullable: true)]
    private ?string $userAgent;

    #[ORM\Column(name: 'mfa_verified_at', type: 'datetime', nullable: true)]
    private ?\DateTime $mfaVerifiedAt = null;

    /** Womit die Sitzung MFA-verifiziert wurde: totp, recovery_code, passkey oder trusted_device (nie ein Step-up). */
    #[ORM\Column(name: 'mfa_source', type: 'string', length: 24, nullable: true)]
    private ?string $mfaSource = null;

    #[ORM\ManyToOne(targetEntity: TrustedDevice::class)]
    #[ORM\JoinColumn(name: 'trusted_device_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?TrustedDevice $trustedDevice = null;

    #[ORM\Column(name: 'step_up_at', type: 'datetime', nullable: true)]
    private ?\DateTime $stepUpAt = null;

    /** Offene Passkey-Challenge (Registrierung oder Step-up), base64url; einmal verwendbar. */
    #[ORM\Column(name: 'webauthn_challenge', type: 'string', length: 64, nullable: true)]
    private ?string $webauthnChallenge = null;

    #[ORM\Column(name: 'webauthn_challenge_expires_at', type: 'datetime', nullable: true)]
    private ?\DateTime $webauthnChallengeExpiresAt = null;

    /** Gesetzt, wenn die Sitzung durch Entsperren auf einem gekoppelten Lager-Gerät entstand (Audit User + Gerät). */
    #[ORM\Column(name: 'warehouse_device_id', type: 'string', length: 25, nullable: true)]
    private ?string $warehouseDeviceId = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTime $revokedAt = null;

    #[ORM\Column(name: 'revoked_reason', type: 'string', length: 32, nullable: true)]
    private ?string $revokedReason = null;

    public function __construct(User $user, AuthMethod $authMethod, ?string $userAgent = null)
    {
        $this->id = self::generateId();
        $this->user = $user;
        $this->authMethod = $authMethod;
        $this->createdAt = new \DateTime();
        $this->lastSeenAt = new \DateTime();
        $userAgent = $userAgent !== null ? trim($userAgent) : '';
        $this->userAgent = $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null;
    }

    public function getWarehouseDeviceId(): ?string
    {
        return $this->warehouseDeviceId;
    }

    public function setWarehouseDeviceId(?string $warehouseDeviceId): self
    {
        $this->warehouseDeviceId = $warehouseDeviceId;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getAuthMethod(): AuthMethod
    {
        return $this->authMethod;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getLastSeenAt(): \DateTime
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(\DateTime $lastSeenAt): self
    {
        $this->lastSeenAt = $lastSeenAt;

        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    /**
     * Frische MFA-Bestätigung innerhalb dieser Sitzung (Step-up). Hat die Sitzung noch keinen MFA-Nachweis,
     * gilt derselbe Faktor auch als MFA-Nachweis der Sitzung. Gilt nur für diese Sitzung.
     */
    public function markStepUp(): self
    {
        $now = new \DateTime();
        $this->stepUpAt = $now;
        $this->mfaVerifiedAt ??= clone $now;

        return $this;
    }

    /**
     * Step-up für genau eine Aktion verbrauchen: die nächste Step-up-pflichtige Aktion fragt den zweiten Faktor neu ab.
     * mfaVerifiedAt bleibt (die Sitzung bleibt MFA-verifiziert).
     */
    public function consumeStepUp(): self
    {
        $this->stepUpAt = null;

        return $this;
    }

    /** Sitzung ist kürzlich durch eine echte Anmeldung entstanden (nicht Legacy-Übernahme per Refresh). */
    public function hasRecentLogin(int $seconds, ?\DateTime $now = null): bool
    {
        return $this->authMethod !== AuthMethod::LEGACY
            && $this->createdAt >= (clone ($now ?? new \DateTime()))->modify('-' . $seconds . ' seconds');
    }

    public function setWebauthnChallenge(string $challenge, \DateTime $expiresAt): self
    {
        $this->webauthnChallenge = $challenge;
        $this->webauthnChallengeExpiresAt = $expiresAt;

        return $this;
    }

    /** Liefert die noch gültige Passkey-Challenge und verbraucht sie (einmal verwendbar). */
    public function takeWebauthnChallenge(): ?string
    {
        $challenge = $this->webauthnChallengeExpiresAt !== null && $this->webauthnChallengeExpiresAt > new \DateTime()
            ? $this->webauthnChallenge
            : null;
        $this->webauthnChallenge = null;
        $this->webauthnChallengeExpiresAt = null;

        return $challenge;
    }

    public function hasFreshStepUp(int $seconds, ?\DateTime $now = null): bool
    {
        return $this->stepUpAt !== null
            && $this->stepUpAt >= (clone ($now ?? new \DateTime()))->modify('-' . $seconds . ' seconds');
    }

    /** Beim Login mit bestandener MFA-Challenge gesetzt; gilt nur für diese Sitzung. */
    public function markMfaVerified(?string $source = null): self
    {
        $this->mfaVerifiedAt = new \DateTime();
        $this->mfaSource = $source;

        return $this;
    }

    /**
     * Login ohne MFA-Challenge dank Trusted Device: gilt als MFA-verifiziert (für den Admin-Guard),
     * ist aber als solcher erkennbar und setzt nie step_up_at.
     */
    public function markMfaViaTrustedDevice(TrustedDevice $device): self
    {
        $this->mfaVerifiedAt = new \DateTime();
        $this->mfaSource = 'trusted_device';
        $this->trustedDevice = $device;

        return $this;
    }

    public function getMfaSource(): ?string
    {
        return $this->mfaSource;
    }

    public function getTrustedDevice(): ?TrustedDevice
    {
        return $this->trustedDevice;
    }

    public function setTrustedDevice(?TrustedDevice $device): self
    {
        $this->trustedDevice = $device;

        return $this;
    }

    public function getMfaVerifiedAt(): ?\DateTime
    {
        return $this->mfaVerifiedAt;
    }

    public function getStepUpAt(): ?\DateTime
    {
        return $this->stepUpAt;
    }

    public function getRevokedAt(): ?\DateTime
    {
        return $this->revokedAt;
    }

    public function getRevokedReason(): ?string
    {
        return $this->revokedReason;
    }

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
    }

    public function revoke(string $reason): self
    {
        if ($this->revokedAt === null) {
            $this->revokedAt = new \DateTime();
            $this->revokedReason = $reason;
        }

        return $this;
    }

    /** UUID v4 (RFC 4122) ohne zusätzliche Abhängigkeit. */
    private static function generateId(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
