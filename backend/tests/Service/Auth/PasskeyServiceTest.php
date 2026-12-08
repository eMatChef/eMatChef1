<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Entity\PasskeyLoginChallenge;
use App\Entity\Profile;
use App\Entity\User;
use App\Entity\UserPasskey;
use App\Entity\UserSession;
use App\Enum\AuthMethod;
use App\Service\AuditLogger;
use App\Service\Auth\PasskeyService;
use App\Service\Auth\TotpException;
use App\Service\Auth\TotpService;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use ParagonIE\ConstantTime\Base64UrlSafe;
use PHPUnit\Framework\TestCase;

/**
 * Echte WebAuthn-Prüfung (webauthn-lib) gegen einen Software-Authenticator (P-256, Attestation «none»).
 */
final class PasskeyServiceTest extends TestCase
{
    private const ORIGIN = 'https://app.ematchef.test';
    private const RP_ID = 'app.ematchef.test';

    /** @var list<UserPasskey> */
    private array $store = [];

    /** @var list<string> */
    private array $audits = [];

    private bool $totpEnabled = true;

    /** @var array<int, PasskeyLoginChallenge> */
    private array $loginChallenges = [];

    private PasskeyService $service;

    private \OpenSSLAsymmetricKey $key;

    private string $credentialId;

    private int $signCount = 0;

    private string $userHandle = '';

    protected function setUp(): void
    {
        $this->store = [];
        $this->loginChallenges = [];
        $this->audits = [];
        $this->totpEnabled = true;
        $this->signCount = 0;
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        self::assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);
        $this->key = $key;
        $this->credentialId = random_bytes(16);

        $totp = $this->createMock(TotpService::class);
        $totp->method('isEnabled')->willReturnCallback(fn (): bool => $this->totpEnabled);
        $audit = $this->createMock(AuditLogger::class);
        $audit->method('log')->willReturnCallback(function (string $type, string $id, string $action): void {
            $this->audits[] = $action;
        });

        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->willReturnCallback(function (): EntityRepository {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('findBy')->willReturnCallback(fn (array $c): array => $this->match($c));
            $repo->method('findOneBy')->willReturnCallback(fn (array $c): ?UserPasskey => $this->match($c)[0] ?? null);

            return $repo;
        });
        $em->method('persist')->willReturnCallback(function (object $o): void {
            \App\Tests\Support\IdAssigningPersist::assign($o);
            if ($o instanceof PasskeyLoginChallenge) {
                $this->loginChallenges[] = $o;
            } else {
                $this->store[] = $o;
            }
        });
        $connection = $this->createMock(\Doctrine\DBAL\Connection::class);
        $connection->method('executeStatement')->willReturnCallback(function (string $sql, array $params): int {
            if (!str_contains($sql, 'challenge_hash')) {
                return 0;
            }
            foreach ($this->loginChallenges as $i => $c) {
                if ((new \ReflectionProperty($c, 'challengeHash'))->getValue($c) === $params[0]) {
                    unset($this->loginChallenges[$i]);

                    return 1;
                }
            }

            return 0;
        });
        $em->method('getConnection')->willReturn($connection);
        $em->method('remove')->willReturnCallback(function (object $o): void {
            $this->store = array_values(array_filter($this->store, static fn (object $s): bool => $s !== $o));
        });

        $this->service = new PasskeyService($em, $totp, $audit, self::ORIGIN);
    }

    public function testRegisterAndConfirmStepUpWithPasskey(): void
    {
        [$user, $session] = $this->userWithSession();
        $this->register($user, $session, 'Laptop');

        self::assertSame(['passkey_added'], $this->audits);
        self::assertSame('Laptop', $this->service->list($user)[0]['name']);

        $options = $this->service->startStepUp($user, $session);
        self::assertSame(self::RP_ID, $options['rpId']);
        self::assertSame(Base64UrlSafe::encodeUnpadded($this->credentialId), $options['allowCredentials'][0]['id']);

        self::assertTrue($this->service->verifyForSession($user, $session, $this->assertion($options['challenge'])));
        self::assertNotNull($this->service->list($user)[0]['last_used_at']);
        // Challenge ist verbraucht: dieselbe Assertion gilt kein zweites Mal
        self::assertFalse($this->service->verifyForSession($user, $session, $this->assertion($options['challenge'])));
    }

    public function testLoginChallengeAndRejections(): void
    {
        [$user, $session] = $this->userWithSession();
        $this->register($user, $session, '');
        self::assertSame('Passkey', $this->service->list($user)[0]['name']);

        $challenge = random_bytes(32);
        $b64 = Base64UrlSafe::encodeUnpadded($challenge);
        self::assertTrue($this->service->verify($user, $this->assertion($b64), $challenge));

        self::assertFalse($this->service->verify($user, $this->assertion($b64), random_bytes(32)), 'andere Challenge');
        self::assertFalse($this->service->verify($user, $this->assertion($b64, 'https://evil.test'), $challenge), 'anderer Origin');
        [$other] = $this->userWithSession();
        self::assertFalse($this->service->verify($other, $this->assertion($b64), $challenge), 'Passkey eines anderen Users');
        $this->totpEnabled = false;
        self::assertFalse($this->service->verify($user, $this->assertion($b64), $challenge), 'ohne TOTP kein Passkey');
    }

    public function testLoginWithoutPasswordNeedsUserVerificationAndIsOneTime(): void
    {
        [$user, $session] = $this->userWithSession();
        $this->register($user, $session, 'Laptop');

        $options = $this->service->startLogin();
        self::assertSame('required', $options['userVerification']);
        self::assertArrayNotHasKey('allowCredentials', array_filter($options));
        $assertion = $this->assertion($options['challenge']);
        self::assertSame($user, $this->service->authenticate($assertion));
        self::assertNull($this->service->authenticate($assertion), 'Challenge verbraucht');

        $options = $this->service->startLogin();
        self::assertNull($this->service->authenticate($this->assertion($options['challenge'], flags: "\x01")), 'ohne Fingerabdruck/PIN');
        $options = $this->service->startLogin();
        $this->totpEnabled = false;
        self::assertNull($this->service->authenticate($this->assertion($options['challenge'])), 'ohne TOTP');
        self::assertNull($this->service->authenticate($this->assertion(Base64UrlSafe::encodeUnpadded(random_bytes(32)))), 'unbekannte Challenge');
    }

    public function testRegistrationNeedsTotpAndAValidChallenge(): void
    {
        [$user, $session] = $this->userWithSession();
        $this->totpEnabled = false;
        try {
            $this->service->startRegistration($user, $session);
            self::fail('ohne TOTP');
        } catch (TotpException $e) {
            self::assertSame(TotpException::NOT_ACTIVE, $e->reason);
        }

        $this->totpEnabled = true;
        $options = $this->service->startRegistration($user, $session);
        try {
            $this->service->finishRegistration($user, $session, $this->attestation(Base64UrlSafe::encodeUnpadded(random_bytes(32))), 'x');
            self::fail('falsche Challenge');
        } catch (TotpException $e) {
            self::assertSame(TotpException::INVALID_CODE, $e->reason);
        }
        // Challenge nach Fehlversuch verbraucht
        $this->expectException(TotpException::class);
        $this->service->finishRegistration($user, $session, $this->attestation($options['challenge']), 'x');
    }

    public function testRemoveOnlyOwnPasskey(): void
    {
        [$user, $session] = $this->userWithSession();
        $this->register($user, $session, 'Handy');
        [$other] = $this->userWithSession();
        $id = $this->service->list($user)[0]['id'];

        self::assertFalse($this->service->remove($other, $id));
        self::assertTrue($this->service->remove($user, $id));
        self::assertSame([], $this->service->list($user));
        self::assertContains('passkey_removed', $this->audits);
    }

    private function register(User $user, UserSession $session, string $name): void
    {
        $this->userHandle = $user->getId();
        $options = $this->service->startRegistration($user, $session);
        self::assertSame(self::RP_ID, $options['rp']['id']);
        $this->service->finishRegistration($user, $session, $this->attestation($options['challenge']), $name);
    }

    /** @return array<string, mixed> */
    private function attestation(string $challenge): array
    {
        $details = openssl_pkey_get_details($this->key)['ec'];
        $x = str_pad($details['x'], 32, "\0", \STR_PAD_LEFT);
        $y = str_pad($details['y'], 32, "\0", \STR_PAD_LEFT);
        $cose = "\xa5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . $x . "\x22\x58\x20" . $y;
        $authData = hash('sha256', self::RP_ID, true) . "\x45" . pack('N', 0) . str_repeat("\0", 16)
            . pack('n', \strlen($this->credentialId)) . $this->credentialId . $cose;
        $attestationObject = "\xa3\x63fmt\x64none\x67attStmt\xa0\x68authData\x59" . pack('n', \strlen($authData)) . $authData;

        return $this->credential(['clientDataJSON' => $this->clientData('webauthn.create', $challenge, self::ORIGIN), 'attestationObject' => Base64UrlSafe::encodeUnpadded($attestationObject), 'transports' => ['internal']]);
    }

    /** @return array<string, mixed> */
    private function assertion(string $challenge, string $origin = self::ORIGIN, string $flags = "\x05"): array
    {
        $authData = hash('sha256', self::RP_ID, true) . $flags . pack('N', ++$this->signCount);
        $clientData = $this->clientData('webauthn.get', $challenge, $origin);
        openssl_sign($authData . hash('sha256', Base64UrlSafe::decodeNoPadding($clientData), true), $signature, $this->key, \OPENSSL_ALGO_SHA256);

        return $this->credential([
            'clientDataJSON' => $clientData,
            'authenticatorData' => Base64UrlSafe::encodeUnpadded($authData),
            'signature' => Base64UrlSafe::encodeUnpadded($signature),
            'userHandle' => Base64UrlSafe::encodeUnpadded($this->userHandle),
        ]);
    }

    private function clientData(string $type, string $challenge, string $origin): string
    {
        return Base64UrlSafe::encodeUnpadded(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false], \JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, mixed> $response @return array<string, mixed> */
    private function credential(array $response): array
    {
        $id = Base64UrlSafe::encodeUnpadded($this->credentialId);

        return ['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => $response];
    }

    /** @return array{User, UserSession} */
    private function userWithSession(): array
    {
        static $n = 0;
        ++$n;
        $profile = new Profile();
        $profile->setId('p_pk' . $n);
        $profile->setEmail("pk$n@x.test");
        $user = new User();
        $user->setId('upk' . $n);
        $user->setProfileId('p_pk' . $n);
        $user->setProfile($profile);

        return [$user, new UserSession($user, AuthMethod::PASSWORD)];
    }

    /**
     * @param array<string, mixed> $criteria
     *
     * @return list<UserPasskey>
     */
    private function match(array $criteria): array
    {
        return array_values(array_filter($this->store, static function (UserPasskey $p) use ($criteria): bool {
            foreach ($criteria as $field => $value) {
                if ((new \ReflectionProperty($p, $field))->getValue($p) !== $value) {
                    return false;
                }
            }

            return true;
        }));
    }
}
