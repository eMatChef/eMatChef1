<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\PasskeyLoginChallenge;
use App\Entity\User;
use App\Entity\UserPasskey;
use App\Entity\UserSession;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\Serializer;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AttestationStatement\NoneAttestationStatementSupport;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Passkeys (WebAuthn) als zweiter Faktor neben TOTP (Login-MFA und Step-up) und für den Login ohne Passwort
 * (Besitz des Geräts + Fingerabdruck/PIN gelten zusammen als starke Anmeldung). TOTP bleibt Voraussetzung und Ersatz
 * (docs/authentication-security.md §10): ohne aktives TOTP lässt sich kein Passkey hinzufügen und keiner wird akzeptiert.
 *
 * Relying Party ist der Host von APP_FRONTEND_URL; nur dieser Origin wird akzeptiert.
 * Challenges sind einmal verwendbar: Login-MFA über die MFA-Challenge, Registrierung/Step-up über die Sitzung,
 * Login ohne Passwort über passkey_login_challenge.
 */
class PasskeyService
{
    public const CHALLENGE_TTL = '+5 minutes';
    private const TIMEOUT_MS = 120000;

    private readonly Serializer $serializer;
    private readonly string $rpId;
    private readonly string $origin;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TotpService $totpService,
        private readonly AuditLogger $auditLogger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        string $frontendUrl,
    ) {
        $serializer = (new WebauthnSerializerFactory(AttestationStatementSupportManager::create([new NoneAttestationStatementSupport()])))->create();
        \assert($serializer instanceof Serializer);
        $this->serializer = $serializer;
        $parts = parse_url($frontendUrl);
        $this->rpId = (string) ($parts['host'] ?? 'localhost');
        $this->origin = ($parts['scheme'] ?? 'https') . '://' . $this->rpId . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    public function hasPasskeys(User $user): bool
    {
        return $this->passkeys($user) !== [];
    }

    /** @return list<UserPasskey> */
    public function passkeys(User $user): array
    {
        return $this->entityManager->getRepository(UserPasskey::class)->findBy(['user' => $user], ['createdAt' => 'ASC']);
    }

    /** @return list<array{id: string, name: string, created_at: string, last_used_at: ?string}> */
    public function list(User $user): array
    {
        return array_map(static fn (UserPasskey $p): array => [
            'id' => $p->getId(),
            'name' => $p->getName(),
            'created_at' => $p->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'last_used_at' => $p->getLastUsedAt()?->format(\DateTimeInterface::ATOM),
        ], $this->passkeys($user));
    }

    /**
     * Optionen für navigator.credentials.create() als JSON-Objekt; die Challenge liegt in der Sitzung.
     *
     * @return array<string, mixed>
     *
     * @throws TotpException NOT_ACTIVE
     */
    public function startRegistration(User $user, UserSession $session): array
    {
        if (!$this->totpService->isEnabled($user)) {
            throw new TotpException(TotpException::NOT_ACTIVE, 'Richte zuerst die Authenticator-App ein; sie bleibt der Ersatz für den Passkey.');
        }
        $challenge = random_bytes(32);
        $session->setWebauthnChallenge(Base64UrlSafe::encodeUnpadded($challenge), new \DateTime(self::CHALLENGE_TTL));
        $this->entityManager->flush();

        return $this->toArray($this->creationOptions($user, $challenge));
    }

    /**
     * @param array<string, mixed> $credential PublicKeyCredential-JSON aus dem Browser
     *
     * @throws TotpException INVALID_CODE (ungültig/abgelaufen), NOT_ACTIVE
     */
    public function finishRegistration(User $user, UserSession $session, array $credential, string $name): UserPasskey
    {
        if (!$this->totpService->isEnabled($user)) {
            throw new TotpException(TotpException::NOT_ACTIVE, 'Richte zuerst die Authenticator-App ein; sie bleibt der Ersatz für den Passkey.');
        }
        $challenge = $session->takeWebauthnChallenge();
        $this->entityManager->flush();
        if ($challenge === null) {
            throw new TotpException(TotpException::INVALID_CODE, 'Die Passkey-Anfrage ist abgelaufen. Bitte versuche es erneut.');
        }

        try {
            $response = $this->deserialize($credential)->response;
            if (!$response instanceof AuthenticatorAttestationResponse) {
                throw new \InvalidArgumentException('not an attestation');
            }
            $record = AuthenticatorAttestationResponseValidator::create($this->ceremonies()->creationCeremony())
                ->check($response, $this->creationOptions($user, Base64UrlSafe::decodeNoPadding($challenge)), $this->rpId);
        } catch (\Throwable) {
            throw new TotpException(TotpException::INVALID_CODE, 'Der Passkey konnte nicht hinzugefügt werden.');
        }

        $passkey = new UserPasskey($user, Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId), $this->normalize($record), $name);
        $this->entityManager->persist($passkey);
        $this->auditLogger->log('user', $user->getId(), 'passkey_added', $user, $user, null, ['passkey' => ['old' => null, 'new' => $passkey->getName()]]);
        $this->entityManager->flush();

        return $passkey;
    }

    /**
     * Optionen für navigator.credentials.get() zu einer vorgegebenen Challenge (Login: aus der MFA-Challenge abgeleitet).
     *
     * @return array<string, mixed>
     */
    public function requestOptions(User $user, string $challenge): array
    {
        return $this->toArray($this->assertionOptions($user, $challenge));
    }

    /** Step-up: Challenge in der Sitzung ablegen und Optionen liefern. @return array<string, mixed> */
    public function startStepUp(User $user, UserSession $session): array
    {
        $challenge = random_bytes(32);
        $session->setWebauthnChallenge(Base64UrlSafe::encodeUnpadded($challenge), new \DateTime(self::CHALLENGE_TTL));
        $this->entityManager->flush();

        return $this->requestOptions($user, $challenge);
    }

    /** Step-up: verbraucht die Sitzungs-Challenge. @param array<string, mixed> $credential */
    public function verifyForSession(User $user, UserSession $session, array $credential): bool
    {
        $challenge = $session->takeWebauthnChallenge();
        $this->entityManager->flush();

        return $challenge !== null && $this->verify($user, $credential, Base64UrlSafe::decodeNoPadding($challenge));
    }

    /**
     * Prüft eine Assertion eines Passkeys dieses Users gegen die Challenge; aktualisiert Zähler und «zuletzt verwendet».
     *
     * @param array<string, mixed> $credential
     */
    public function verify(User $user, array $credential, string $challenge): bool
    {
        return $this->check($user, $credential, $challenge) !== null;
    }

    /**
     * Login nur mit Passkey (ohne Passwort): Optionen ohne vorgegebenen User; der Browser bietet die Passkeys dieser Seite an.
     *
     * @return array<string, mixed>
     */
    public function startLogin(): array
    {
        $challenge = random_bytes(32);
        $this->entityManager->getConnection()->executeStatement('DELETE FROM passkey_login_challenge WHERE expires_at < ?', [(new \DateTime())->format('Y-m-d H:i:s')]);
        $this->entityManager->persist(new PasskeyLoginChallenge(hash('sha256', $challenge), new \DateTime(self::CHALLENGE_TTL)));
        $this->entityManager->flush();

        return $this->toArray($this->assertionOptions(null, $challenge));
    }

    /**
     * Prüft eine Login-Assertion (Besitz + Fingerabdruck/PIN, user verification Pflicht) und verbraucht die Challenge.
     *
     * @param array<string, mixed> $credential
     */
    public function authenticate(array $credential): ?User
    {
        try {
            $response = $this->deserialize($credential)->response;
        } catch (\Throwable) {
            return null;
        }
        if (!$response instanceof AuthenticatorAssertionResponse) {
            return null;
        }
        $challenge = $response->clientDataJSON->challenge;
        // Atomar einmal verwendbar: nur der Request, der die Zeile löscht, darf weiter.
        $consumed = $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM passkey_login_challenge WHERE challenge_hash = ? AND expires_at > ?',
            [hash('sha256', $challenge), (new \DateTime())->format('Y-m-d H:i:s')],
        );

        return $consumed === 1 ? $this->check(null, $credential, $challenge)?->getUser() : null;
    }

    /**
     * Prüft eine Assertion gegen die Challenge ($user null = Login, dann ist user verification Pflicht);
     * aktualisiert Zähler und «zuletzt verwendet».
     *
     * @param array<string, mixed> $credential
     */
    private function check(?User $user, array $credential, string $challenge): ?UserPasskey
    {
        try {
            $publicKeyCredential = $this->deserialize($credential);
            $response = $publicKeyCredential->response;
            if (!$response instanceof AuthenticatorAssertionResponse) {
                return null;
            }
            $passkey = $this->entityManager->getRepository(UserPasskey::class)->findOneBy(
                ['credentialId' => Base64UrlSafe::encodeUnpadded($publicKeyCredential->rawId)] + ($user !== null ? ['user' => $user] : []),
            );
            // Passkeys gelten nur zusammen mit TOTP als Ersatz.
            if (!$passkey instanceof UserPasskey || !$this->totpService->isEnabled($passkey->getUser())) {
                return null;
            }
            $record = $this->serializer->denormalize($passkey->getRecord(), CredentialRecord::class);
            $updated = AuthenticatorAssertionResponseValidator::create($this->ceremonies()->requestCeremony())
                ->check($record, $response, $this->assertionOptions($user, $challenge), $this->rpId, $record->userHandle);
        } catch (\Throwable) {
            return null;
        }

        $passkey->markUsed($this->normalize($updated));
        $this->entityManager->flush();

        return $passkey;
    }

    public function rename(User $user, string $passkeyId, string $name): ?UserPasskey
    {
        $passkey = $this->find($user, $passkeyId);
        $passkey?->setName($name);
        $this->entityManager->flush();

        return $passkey;
    }

    public function remove(User $user, string $passkeyId): bool
    {
        $passkey = $this->find($user, $passkeyId);
        if ($passkey === null) {
            return false;
        }
        $this->entityManager->remove($passkey);
        $this->auditLogger->log('user', $user->getId(), 'passkey_removed', $user, $user, null, ['passkey' => ['old' => $passkey->getName(), 'new' => null]]);
        $this->entityManager->flush();

        return true;
    }


    private function find(User $user, string $passkeyId): ?UserPasskey
    {
        return $this->entityManager->getRepository(UserPasskey::class)->findOneBy(['id' => $passkeyId, 'user' => $user]);
    }

    private function creationOptions(User $user, string $challenge): PublicKeyCredentialCreationOptions
    {
        return PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create('eMatChef', $this->rpId),
            PublicKeyCredentialUserEntity::create($user->getUserIdentifier(), $user->getId(), $user->getUserIdentifier()),
            $challenge,
            [PublicKeyCredentialParameters::createPk(-7), PublicKeyCredentialParameters::createPk(-257)],
            AuthenticatorSelectionCriteria::create(
                userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
                residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED,
            ),
            PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
            array_map(fn (UserPasskey $p): PublicKeyCredentialDescriptor => $this->descriptor($p), $this->passkeys($user)),
            self::TIMEOUT_MS,
        );
    }

    /** $user null = Login ohne Passwort: keine Credential-Liste, user verification (Fingerabdruck/PIN) Pflicht. */
    private function assertionOptions(?User $user, string $challenge): PublicKeyCredentialRequestOptions
    {
        return PublicKeyCredentialRequestOptions::create(
            $challenge,
            $this->rpId,
            $user === null ? [] : array_map(fn (UserPasskey $p): PublicKeyCredentialDescriptor => $this->descriptor($p), $this->passkeys($user)),
            $user === null ? PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED : PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            self::TIMEOUT_MS,
        );
    }

    private function descriptor(UserPasskey $passkey): PublicKeyCredentialDescriptor
    {
        return PublicKeyCredentialDescriptor::create(
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            Base64UrlSafe::decodeNoPadding($passkey->getCredentialId()),
            $passkey->getRecord()['transports'] ?? [],
        );
    }

    private function ceremonies(): CeremonyStepManagerFactory
    {
        $factory = new CeremonyStepManagerFactory();
        $factory->setAllowedOrigins([$this->origin]);

        return $factory;
    }

    /** @param array<string, mixed> $credential */
    private function deserialize(array $credential): PublicKeyCredential
    {
        return $this->serializer->deserialize(json_encode($credential, \JSON_THROW_ON_ERROR), PublicKeyCredential::class, 'json');
    }

    /** @return array<string, mixed> */
    private function normalize(CredentialRecord $record): array
    {
        return json_decode($this->serializer->serialize($record, 'json'), true, 512, \JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function toArray(object $options): array
    {
        return json_decode($this->serializer->serialize($options, 'json', [
            'skip_null_values' => true,
            'json_encode_options' => \JSON_THROW_ON_ERROR,
        ]), true, 512, \JSON_THROW_ON_ERROR);
    }
}
