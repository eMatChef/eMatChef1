<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Service\AuditLogger;
use App\Service\Crypto\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** MiData (hitobito der PBS): Superadmin-Einstellung, sonst MIDATA_OAUTH_*. */
class MiDataOAuthSettings extends OAuthProviderSettings
{
    public const PROVIDER = 'midata';

    /** Bekannte Instanzen als Vorschlag im Admin-UI; andere https-URLs sind ebenfalls erlaubt. */
    public const KNOWN_ISSUERS = [
        'https://db.scout.ch' => 'MiData Produktion',
        'https://pbs.puzzle.ch' => 'MiData Testinstanz (Puzzle)',
    ];

    public function __construct(
        EntityManagerInterface $entityManager,
        SecretBox $secretBox,
        AuditLogger $auditLogger,
        LoggerInterface $logger,
        #[Autowire('%env(MIDATA_OAUTH_ISSUER)%')]
        string $envIssuer = '',
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_ID)%')]
        string $envClientId = '',
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_SECRET)%')]
        #[\SensitiveParameter]
        string $envClientSecret = '',
        #[Autowire('%env(MIDATA_OAUTH_REDIRECT_URI)%')]
        string $envRedirectUri = '',
    ) {
        parent::__construct($entityManager, $secretBox, $auditLogger, $logger, $envIssuer, $envClientId, $envClientSecret, $envRedirectUri);
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function knownIssuers(): array
    {
        return self::KNOWN_ISSUERS;
    }
}
