<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\User;

/**
 * Wirksame OAuth-Konfiguration eines Anbieters (siehe OAuthProviderSettings). Enthält das Secret im Klartext:
 * nie serialisieren, nie loggen. Für Ausgaben nur toPublicArray() verwenden.
 */
final class OAuthProviderConfig
{
    public function __construct(
        public readonly string $source,
        public readonly bool $enabled,
        public readonly string $issuer,
        public readonly string $clientId,
        #[\SensitiveParameter]
        public readonly string $clientSecret,
        public readonly string $redirectUri,
        public readonly bool $secretUnreadable = false,
        public readonly ?\DateTimeInterface $updatedAt = null,
        public readonly ?User $updatedBy = null,
    ) {}

    public function hasCredentials(): bool
    {
        return $this->issuer !== '' && $this->clientId !== '' && $this->clientSecret !== '';
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'source' => $this->source,
            'enabled' => $this->enabled,
            'issuer' => $this->issuer,
            'client_id' => $this->clientId,
            'client_secret_configured' => $this->clientSecret !== '',
            'client_secret_unreadable' => $this->secretUnreadable,
            'redirect_uri' => $this->redirectUri,
            'updated_at' => $this->updatedAt?->format(\DateTimeInterface::ATOM),
            'updated_by' => $this->updatedBy?->getProfile()?->getDisplayName(),
        ];
    }

    public function __debugInfo(): array
    {
        return ['clientSecret' => '***'] + get_object_vars($this);
    }
}
