<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\OAuthProviderSetting;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\Crypto\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Wirksame OAuth-Konfiguration eines Login-Anbieters: Hat der Superadmin eine Konfiguration gespeichert (Tabelle
 * oauth_provider_setting), gilt diese vollständig; sonst die Umgebungsvariablen des Anbieters.
 *
 * Das Client-Secret wird nur verschlüsselt gespeichert, nie zurückgegeben und nie geloggt.
 */
abstract class OAuthProviderSettings implements ResetInterface
{
    public const SOURCE_DATABASE = 'database';
    public const SOURCE_ENV = 'env';

    private ?OAuthProviderConfig $cached = null;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretBox $secretBox,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        private readonly string $envIssuer = '',
        private readonly string $envClientId = '',
        #[\SensitiveParameter]
        private readonly string $envClientSecret = '',
        private readonly string $envRedirectUri = '',
    ) {}

    /** Schlüssel in oauth_provider_setting und Audit-Log, z. B. «midata». */
    abstract public function provider(): string;

    /** Anbieter mit frei wählbarer Instanz (hitobito) brauchen eine Issuer-URL; Google nicht. */
    public function usesIssuer(): bool
    {
        return true;
    }

    /**
     * Vorschläge für das Admin-UI (URL => Bezeichnung).
     *
     * @return array<string, string>
     */
    public function knownIssuers(): array
    {
        return [];
    }

    public function effective(): OAuthProviderConfig
    {
        if ($this->cached !== null) {
            return $this->cached;
        }

        $stored = $this->find();
        if ($stored === null) {
            return $this->cached = new OAuthProviderConfig(
                self::SOURCE_ENV,
                true,
                $this->usesIssuer() ? self::normalizeUrl($this->envIssuer) : '',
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
                $this->logger->error('OAuth client secret cannot be decrypted; re-enter it in the superadmin settings', ['provider' => $this->provider()]);
            }
        }

        return $this->cached = new OAuthProviderConfig(
            self::SOURCE_DATABASE,
            $stored->isEnabled(),
            $this->usesIssuer() ? self::normalizeUrl($stored->getIssuer()) : '',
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
    public function save(bool $enabled, string $issuer, string $clientId, ?string $clientSecret, string $redirectUri, User $actor): OAuthProviderConfig
    {
        $issuer = $this->usesIssuer() ? self::normalizeUrl($issuer) : '';
        $clientId = trim($clientId);
        $redirectUri = trim($redirectUri);
        if ($issuer !== '' && !self::isPlainHttpsUrl($issuer, false)) {
            throw new \InvalidArgumentException('Die Issuer-URL muss eine https-URL ohne Pfad, Query und Zugangsdaten sein (z. B. https://pbs.puzzle.ch).');
        }
        if ($redirectUri !== '' && !self::isPlainHttpsUrl($redirectUri, true) && !self::isLoopbackHttpUrl($redirectUri)) {
            throw new \InvalidArgumentException('Die Redirect-URI muss eine https-URL sein (lokal auch http://localhost oder http://127.0.0.1), oder leer für den Standard.');
        }
        if (\strlen($clientId) > 255 || \strlen($issuer) > 255 || \strlen($redirectUri) > 255) {
            throw new \InvalidArgumentException('Ein Feld ist zu lang (max. 255 Zeichen).');
        }

        $setting = $this->find();
        $isNew = $setting === null;
        $setting ??= new OAuthProviderSetting($this->provider());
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
        if ($enabled && (($this->usesIssuer() && $issuer === '') || $clientId === '' || !$hasSecret)) {
            throw new \InvalidArgumentException($this->usesIssuer()
                ? 'Zum Aktivieren braucht es Issuer-URL, Client-ID und Client-Secret.'
                : 'Zum Aktivieren braucht es Client-ID und Client-Secret.');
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
        $this->auditLogger->log('oauth_provider_setting', $this->provider(), $isNew ? 'create' : 'update', $actor, null, null, $changes);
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
        $this->auditLogger->log('oauth_provider_setting', $this->provider(), 'delete', $actor, null, null, ['source' => ['old' => self::SOURCE_DATABASE, 'new' => self::SOURCE_ENV]]);
        $this->entityManager->flush();
    }

    private function find(): ?OAuthProviderSetting
    {
        try {
            return $this->entityManager->find(OAuthProviderSetting::class, $this->provider());
        } catch (\Throwable $exception) {
            // z. B. Migration noch nicht gelaufen: Login fällt auf die Umgebungsvariablen zurück.
            $this->logger->warning('OAuth provider settings could not be loaded, falling back to environment', ['provider' => $this->provider(), 'exception' => $exception::class]);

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

    private static function isLoopbackHttpUrl(string $url): bool
    {
        $parts = parse_url($url);

        return \is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'http'
            && \in_array(strtolower((string) ($parts['host'] ?? '')), ['localhost', '127.0.0.1'], true)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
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
