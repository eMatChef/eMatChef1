<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Vom Superadmin gepflegte OAuth/OIDC-Konfiguration eines Login-Anbieters (aktuell nur «midata»).
 * Existiert eine Zeile, gilt sie anstelle der MIDATA_OAUTH_*-Umgebungsvariablen. Das Client-Secret liegt nur
 * verschlüsselt (SecretBox) vor und verlässt den Server nie.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_provider_setting')]
class OAuthProviderSetting
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 32)]
    private string $provider;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $enabled = false;

    #[ORM\Column(type: 'string', length: 255)]
    private string $issuer = '';

    #[ORM\Column(name: 'client_id', type: 'string', length: 255)]
    private string $clientId = '';

    #[ORM\Column(name: 'client_secret_encrypted', type: 'text', nullable: true)]
    private ?string $clientSecretEncrypted = null;

    /** Leer = APP_FRONTEND_URL + /api/auth/<provider>/callback */
    #[ORM\Column(name: 'redirect_uri', type: 'string', length: 255)]
    private string $redirectUri = '';

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'updated_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    public function __construct(string $provider)
    {
        $this->provider = $provider;
        $this->updatedAt = new \DateTime();
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getIssuer(): string
    {
        return $this->issuer;
    }

    public function setIssuer(string $issuer): self
    {
        $this->issuer = $issuer;

        return $this;
    }

    public function getClientId(): string
    {
        return $this->clientId;
    }

    public function setClientId(string $clientId): self
    {
        $this->clientId = $clientId;

        return $this;
    }

    public function getClientSecretEncrypted(): ?string
    {
        return $this->clientSecretEncrypted;
    }

    public function setClientSecretEncrypted(?string $clientSecretEncrypted): self
    {
        $this->clientSecretEncrypted = $clientSecretEncrypted;

        return $this;
    }

    public function getRedirectUri(): string
    {
        return $this->redirectUri;
    }

    public function setRedirectUri(string $redirectUri): self
    {
        $this->redirectUri = $redirectUri;

        return $this;
    }

    public function getUpdatedAt(): \DateTime
    {
        return $this->updatedAt;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function touch(?User $by): self
    {
        $this->updatedAt = new \DateTime();
        $this->updatedBy = $by;

        return $this;
    }
}
