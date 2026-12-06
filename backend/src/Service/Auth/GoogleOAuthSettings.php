<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Service\AuditLogger;
use App\Service\Crypto\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Google (Login und Gmail-Anbindung der Grossanlässe nutzen denselben OAuth-Client):
 * Superadmin-Einstellung, sonst GOOGLE_OAUTH_*. Die Gmail-Redirect-URI bleibt GOOGLE_GMAIL_REDIRECT_URI.
 */
class GoogleOAuthSettings extends OAuthProviderSettings
{
    public const PROVIDER = 'google';

    public function __construct(
        EntityManagerInterface $entityManager,
        SecretBox $secretBox,
        AuditLogger $auditLogger,
        LoggerInterface $logger,
        #[Autowire('%env(GOOGLE_OAUTH_CLIENT_ID)%')]
        string $envClientId = '',
        #[Autowire('%env(GOOGLE_OAUTH_CLIENT_SECRET)%')]
        #[\SensitiveParameter]
        string $envClientSecret = '',
        #[Autowire('%env(GOOGLE_OAUTH_REDIRECT_URI)%')]
        string $envRedirectUri = '',
    ) {
        parent::__construct($entityManager, $secretBox, $auditLogger, $logger, '', $envClientId, $envClientSecret, $envRedirectUri);
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function usesIssuer(): bool
    {
        return false;
    }
}
