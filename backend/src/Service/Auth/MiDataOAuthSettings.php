<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\OAuthProviderSetting;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\Crypto\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Wirksame MiData-OIDC-Konfiguration: Hat der Superadmin eine Konfiguration gespeichert (Tabelle
 * oauth_provider_setting), gilt diese vollständig; sonst die MIDATA_OAUTH_*-Umgebungsvariablen.
 *
 * Das Client-Secret wird nur verschlüsselt gespeichert, nie zurückgegeben und nie geloggt.
 */
class MiDataOAuthSettings implements ResetInterface
{
    public const PROVIDER = 'midata';
    public const SOURCE_DATABASE = 'database';
    public const SOURCE_ENV = 'env';

    /** Bekannte Instanzen als Vorschlag im Admin-UI; andere https-URLs sind ebenfalls erlaubt. */
    public const KNOWN_ISSUERS = [
        'https://db.scout.ch' => 'MiData Produktion',
        'https://pbs.puzzle.ch' => 'MiData Testinstanz (Puzzle)',
    ];

    private ?MiDataOAuthConfig $cached = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretBox $secretBox,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(MIDATA_OAUTH_ISSUER)%')]
        private readonly string $envIssuer = '',
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_ID)%')]
        private readonly string $envClientId = '',
        #[Autowire('%env(MIDATA_OAUTH_CLIENT_SECRET)%')]
        private readonly string $envClientSecret = '',
        #[Autowire('%env(MIDATA_OAUTH_REDIRECT_URI)%')]
        private readonly string $envRedirectUri = '',
    ) {}

    public function effective(): MiDataOAuthConfig
    {
        if ($this->cached !== null) {
            return $this->cached;
        }

        $stored = $this->find();
        if ($stored === null) {
            return $this->cached = new MiDataOAuthConfig(
                self::SOURCE_ENV,
                true,
                self::normalizeUrl($this->envIssuer),
                trim($this->envClientId),
                trim($this->envClientSecret),
                trim($this->envRedirectUri),
            );
        }

        $secret = '';
        $secretUnreadable = false;
        $encrypted = $stored->getClientSecretEncrypted();
        if ($encrypted !== null && $encrypted !== '') {
            try {
                $secret = $this->secretBox->decrypt($encrypted);
            } catch (\Throwable) {
                // Typisch nach geändertem APP_SECRET: Secret muss im Admin-UI neu gesetzt werden.
                $secretUnreadable = true;
                $this->logger->error('MiData OAuth client secret cannot be decrypted; re-enter it in the superadmin settings');
            }
        }

        return $this->cached = new MiDataOAuthConfig(
            self::SOURCE_DATABASE,
            $stored->isEnabled(),
            self::normalizeUrl($stored->getIssuer()),
            trim($stored->getClientId()),
            $secret,
            trim($stored->getRedirectUri()),
            $secretUnreadable,
            $stored->getUpdatedAt(),
            $stored->getUpdatedBy(),
        );
    }

    /**
     * Speichert die Konfiguration. $clientSecret null = bisheriges Secret behalten, '' = Secret löschen.
     *
     * @throws \InvalidArgumentException bei ungültigen Werten (Meldung ist für das Admin-UI gedacht)
     */
    public function save(bool $enabled, string $issuer, string $clientId, ?string $clientSecret, string $redirectUri, User $actor): MiDataOAuthConfig
    {
        $issuer = self::normalizeUrl($issuer);
        $clientId = trim($clientId);
        $redirectUri = trim($redirectUri);
        if ($issuer !== '' && !self::isPlainHttpsUrl($issuer, false)) {
            throw new \InvalidArgumentException('Die Issuer-URL muss eine https-URL ohne Pfad, Query und Zugangsdaten sein (z. B. https://pbs.puzzle.ch).');
        }
        if ($redirectUri !== '' && !self::isPlainHttpsUrl($redirectUri, true)) {
            throw new \InvalidArgumentException('Die Redirect-URI muss eine https-URL sein (oder leer für den Standard).');
        }
        if (\strlen($clientId) > 255 || \strlen($issuer) > 255 || \strlen($redirectUri) > 255) {
            throw new \InvalidArgumentException('Ein Feld ist zu lang (max. 255 Zeichen).');
        }

        $setting = $this->find();
        $isNew = $setting === null;
        $setting ??= new OAuthProviderSetting(self::PROVIDER);
        $before = $isNew ? null : $this->auditSnapshot($setting);

        $setting->setIssuer($issuer)
            ->setClientId($clientId)
            ->setRedirectUri($redirectUri);
        $secretChanged = false;
        if ($clientSecret !== null) {
            $clientSecret = trim($clientSecret);
            $setting->setClientSecretEncrypted($clientSecret === '' ? null : $this->secretBox->encrypt($clientSecret));
            $secretChanged = true;
        }
        $hasSecret = $setting->getClientSecretEncrypted() !== null;
        if ($enabled && ($issuer === '' || $clientId === '' || !$hasSecret)) {
            throw new \InvalidArgumentException('Zum Aktivieren braucht es Issuer-URL, Client-ID und Client-Secret.');
        }
        $setting->setEnabled($enabled)->touch($actor);
        if ($isNew) {
            $this->entityManager->persist($setting);
        }

        $after = $this->auditSnapshot($setting);
        $changes = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            if ($old !== $value) {
                $changes[$key] = ['old' => $old, 'new' => $value];
            }
        }
        if ($secretChanged) {
            // Nur die Tatsache, nie der Wert.
            $changes['client_secret'] = ['old' => null, 'new' => $hasSecret ? 'geändert' : 'entfernt'];
        }
        $this->auditLogger->log('oauth_provider_setting', self::PROVIDER, $isNew ? 'create' : 'update', $actor, null, null, $changes);
        $this->entityManager->flush();
        $this->cached = null;

        return $this->effective();
    }

    public function reset(): void
    {
        $this->cached = null;
    }

    /** Gespeicherte Konfiguration entfernen: danach gelten wieder die Umgebungsvariablen. */
    public function deleteStored(User $actor): void
    {
        $this->cached = null;
        $setting = $this->find();
        if ($setting === null) {
            return;
        }
        $this->entityManager->remove($setting);
        $this->auditLogger->log('oauth_provider_setting', self::PROVIDER, 'delete', $actor, null, null, ['source' => ['old' => self::SOURCE_DATABASE, 'new' => self::SOURCE_ENV]]);
        $this->entityManager->flush();
    }

    private function find(): ?OAuthProviderSetting
    {
        try {
            return $this->entityManager->find(OAuthProviderSetting::class, self::PROVIDER);
        } catch (\Throwable $exception) {
            // z. B. Migration noch nicht gelaufen: Login fällt auf die Umgebungsvariablen zurück.
            $this->logger->warning('MiData OAuth settings could not be loaded, falling back to environment', ['exception' => $exception::class]);

            return null;
        }
    }

    /** @return array<string, string|bool> */
    private function auditSnapshot(OAuthProviderSetting $setting): array
    {
        return [
            'enabled' => $setting->isEnabled(),
            'issuer' => $setting->getIssuer(),
            'client_id' => $setting->getClientId(),
            'redirect_uri' => $setting->getRedirectUri(),
        ];
    }

    public static function normalizeUrl(string $url): string
    {
        return rtrim(trim($url), '/');
    }

    private static function isPlainHttpsUrl(string $url, bool $allowPath): bool
    {
        $parts = parse_url($url);

        return \is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && \is_string($parts['host'] ?? null)
            && $parts['host'] !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment'])
            && ($allowPath || (($parts['path'] ?? '') === ''));
    }
}
