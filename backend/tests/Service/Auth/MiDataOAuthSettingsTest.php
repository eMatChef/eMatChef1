<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Entity\OAuthProviderSetting;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\Auth\GoogleOAuthSettings;
use App\Service\Auth\MiDataOAuthSettings;
use App\Service\Crypto\SecretBox;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class MiDataOAuthSettingsTest extends TestCase
{
    private SecretBox $secretBox;
    private ?OAuthProviderSetting $stored = null;
    /** @var list<array<string, mixed>> */
    private array $auditChanges = [];

    protected function setUp(): void
    {
        $this->secretBox = new SecretBox('test-app-secret');
        $this->stored = null;
        $this->auditChanges = [];
    }

    public function testFallsBackToEnvironmentWithoutStoredSetting(): void
    {
        $config = $this->settings()->effective();

        self::assertSame(MiDataOAuthSettings::SOURCE_ENV, $config->source);
        self::assertTrue($config->enabled);
        self::assertSame('https://db.scout.ch', $config->issuer);
        self::assertSame('env-client', $config->clientId);
        self::assertSame('env-secret', $config->clientSecret);
    }

    public function testStoredSettingReplacesEnvironmentAndDecryptsSecret(): void
    {
        $this->stored = (new OAuthProviderSetting('midata'))
            ->setEnabled(true)
            ->setIssuer('https://pbs.puzzle.ch/')
            ->setClientId('test-client')
            ->setClientSecretEncrypted($this->secretBox->encrypt('test-secret'));

        $config = $this->settings()->effective();

        self::assertSame(MiDataOAuthSettings::SOURCE_DATABASE, $config->source);
        self::assertSame('https://pbs.puzzle.ch', $config->issuer);
        self::assertSame('test-client', $config->clientId);
        self::assertSame('test-secret', $config->clientSecret);
        self::assertTrue($config->hasCredentials());
    }

    public function testPublicArrayNeverContainsTheSecret(): void
    {
        $this->stored = (new OAuthProviderSetting('midata'))
            ->setEnabled(true)
            ->setIssuer('https://pbs.puzzle.ch')
            ->setClientId('test-client')
            ->setClientSecretEncrypted($this->secretBox->encrypt('very-secret-value'));

        $config = $this->settings()->effective();
        $public = $config->toPublicArray();

        self::assertTrue($public['client_secret_configured']);
        self::assertStringNotContainsString('very-secret-value', (string) json_encode($public));
        self::assertStringNotContainsString('very-secret-value', print_r($config, true));
    }

    public function testUnreadableSecretIsReportedInsteadOfUsed(): void
    {
        $this->stored = (new OAuthProviderSetting('midata'))
            ->setEnabled(true)
            ->setIssuer('https://pbs.puzzle.ch')
            ->setClientId('test-client')
            ->setClientSecretEncrypted((new SecretBox('other-app-secret'))->encrypt('test-secret'));

        $config = $this->settings()->effective();

        self::assertSame('', $config->clientSecret);
        self::assertTrue($config->secretUnreadable);
        self::assertFalse($config->hasCredentials());
    }

    public function testSaveEncryptsSecretAndAuditsWithoutValue(): void
    {
        $config = $this->settings()->save(true, 'https://pbs.puzzle.ch/', ' test-client ', 'new-secret', '', $this->actor());

        self::assertNotNull($this->stored);
        self::assertNotSame('new-secret', $this->stored->getClientSecretEncrypted());
        self::assertSame('new-secret', $this->secretBox->decrypt((string) $this->stored->getClientSecretEncrypted()));
        self::assertSame('https://pbs.puzzle.ch', $this->stored->getIssuer());
        self::assertSame('test-client', $config->clientId);
        self::assertSame(MiDataOAuthSettings::SOURCE_DATABASE, $config->source);
        self::assertCount(1, $this->auditChanges);
        self::assertArrayHasKey('client_secret', $this->auditChanges[0]);
        self::assertStringNotContainsString('new-secret', (string) json_encode($this->auditChanges));
    }

    public function testSaveWithoutSecretKeepsStoredSecret(): void
    {
        $encrypted = $this->secretBox->encrypt('kept-secret');
        $this->stored = (new OAuthProviderSetting('midata'))
            ->setEnabled(true)
            ->setIssuer('https://pbs.puzzle.ch')
            ->setClientId('test-client')
            ->setClientSecretEncrypted($encrypted);

        $config = $this->settings()->save(true, 'https://db.scout.ch', 'prod-client', null, '', $this->actor());

        self::assertSame($encrypted, $this->stored->getClientSecretEncrypted());
        self::assertSame('kept-secret', $config->clientSecret);
        self::assertSame('https://db.scout.ch', $config->issuer);
        self::assertArrayNotHasKey('client_secret', $this->auditChanges[0]);
    }

    public function testEnablingRequiresCompleteCredentials(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->settings()->save(true, 'https://pbs.puzzle.ch', 'test-client', null, '', $this->actor());
    }

    public function testDisabledConfigurationMayBeIncomplete(): void
    {
        $config = $this->settings()->save(false, 'https://pbs.puzzle.ch', '', null, '', $this->actor());

        self::assertFalse($config->enabled);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidUrls(): iterable
    {
        yield 'http issuer' => ['http://pbs.puzzle.ch', ''];
        yield 'issuer with path' => ['https://pbs.puzzle.ch/de', ''];
        yield 'issuer with credentials' => ['https://user:pass@pbs.puzzle.ch', ''];
        yield 'http redirect' => ['https://pbs.puzzle.ch', 'http://app.ematchef.test/api/auth/midata/callback'];
        yield 'redirect with query' => ['https://pbs.puzzle.ch', 'https://app.ematchef.test/cb?x=1'];
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidUrls(string $issuer, string $redirect): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->settings()->save(false, $issuer, 'client', null, $redirect, $this->actor());
    }

    public function testGoogleNeedsNoIssuerAndAllowsLoopbackRedirect(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('find')->willReturnCallback(fn (): ?OAuthProviderSetting => $this->stored);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            if ($entity instanceof OAuthProviderSetting) {
                $this->stored = $entity;
            }
        });
        $google = new GoogleOAuthSettings($entityManager, $this->secretBox, $this->createMock(AuditLogger::class), new NullLogger(), 'env-google', 'env-google-secret', '');

        self::assertSame('env-google', $google->effective()->clientId);
        self::assertSame('', $google->effective()->issuer);

        $config = $google->save(true, 'https://ignored.example', 'google-client', 'google-secret', 'http://127.0.0.1:8081/api/auth/google/callback', $this->actor());

        self::assertSame('google', $this->stored?->getProvider());
        self::assertSame('', $config->issuer);
        self::assertSame('google-client', $config->clientId);
        self::assertSame('http://127.0.0.1:8081/api/auth/google/callback', $config->redirectUri);
    }

    private function settings(): MiDataOAuthSettings
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('find')->willReturnCallback(fn (): ?OAuthProviderSetting => $this->stored);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            if ($entity instanceof OAuthProviderSetting) {
                $this->stored = $entity;
            }
        });
        $audit = $this->createMock(AuditLogger::class);
        $audit->method('log')->willReturnCallback(function (string $type, string $id, string $action, ?User $actor = null, ?User $target = null, mixed $department = null, array $changes = []): void {
            $this->auditChanges[] = $changes;
        });

        return new MiDataOAuthSettings(
            $entityManager,
            $this->secretBox,
            $audit,
            new NullLogger(),
            'https://db.scout.ch/',
            'env-client',
            'env-secret',
            '',
        );
    }

    private function actor(): User
    {
        return (new User())->setId('superadmin001');
    }
}
