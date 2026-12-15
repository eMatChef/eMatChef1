<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\MfaChallenge;
use App\Entity\User;
use App\Enum\AuthMethod;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Zweiter Faktor beim Login: statt Sitzung und Tokens gibt es nach der primären Authentifizierung
 * zuerst eine kurzlebige Einmal-Challenge (5 Minuten); erst deren erfolgreiche TOTP-/Recovery-Code-Prüfung
 * führt zu Sitzung (mit mfa_verified_at) und Tokens.
 *
 * Provider-MFA: Weder Google (unsere Integration liest nur den Userinfo-Endpoint, `amr` gibt es dort nicht)
 * noch MiData/Hitobito (kein dokumentiertes amr/acr/auth_time) liefert einen belastbaren Nachweis, dass bei
 * genau diesem Login MFA stattfand. Deshalb ist $providerMfaConfirmed für alle Wege false.
 */
class MfaChallengeService
{
    public const TTL = '+5 minutes';
    public const TTL_SECONDS = 300;
    public const METHOD_TOTP = 'totp';
    public const METHOD_RECOVERY_CODE = 'recovery_code';
    public const METHOD_PASSKEY = 'passkey';

    private const MAX_FAILED_ATTEMPTS = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TotpService $totpService,
        private readonly TrustedDeviceService $trustedDevices,
        private readonly TrustedDevicePolicy $trustPolicy,
        private readonly PasskeyService $passkeys,
    ) {}

    /**
     * @return array{mfa_required: true, challenge: string, methods: list<string>, expires_in: int, trust_days: int}|null
     *         null = kein zweiter Faktor nötig (kein aktives TOTP, belastbar bestätigte Provider-MFA oder
     *         gültiges Trusted Device dieses Users im $request)
     */
    public function issueIfRequired(User $user, AuthMethod $authMethod, bool $providerMfaConfirmed = false, ?Request $request = null): ?array
    {
        if ($providerMfaConfirmed || !$this->totpService->isEnabled($user)) {
            return null;
        }
        // Trusted Device überspringt nur diese Login-MFA, nie ein Step-up.
        if ($request instanceof Request && $this->trustedDevices->authenticate($user, $request) !== null) {
            return null;
        }

        $token = bin2hex(random_bytes(32));
        $challenge = new MfaChallenge($user,
            hash('sha256', $token),
            $authMethod,
            new \DateTime(self::TTL),
        );
        $this->entityManager->persist($challenge);
        $this->purgeExpired($user);
        $this->entityManager->flush();

        return [
            'mfa_required' => true,
            'challenge' => $token,
            'methods' => [self::METHOD_TOTP, self::METHOD_RECOVERY_CODE],
            'expires_in' => self::TTL_SECONDS,
            'trust_days' => $this->trustPolicy->daysFor($user),
        ];
    }

    /**
     * Passkey-Optionen zu einer offenen Login-Challenge; null, wenn die Challenge ungültig ist oder der User keinen Passkey hat.
     *
     * @return array<string, mixed>|null
     */
    public function passkeyOptions(string $token): ?array
    {
        $token = trim($token);
        $challenge = $token === '' ? null : $this->entityManager->getRepository(MfaChallenge::class)
            ->findOneBy(['tokenHash' => hash('sha256', $token)]);
        if (!$challenge instanceof MfaChallenge || !$challenge->isUsable() || !$this->passkeys->hasPasskeys($challenge->getUser())) {
            return null;
        }

        return $this->passkeys->requestOptions($challenge->getUser(), self::passkeyChallenge($token));
    }

    /**
     * Prüft Challenge und zweiten Faktor und verbraucht die Challenge.
     *
     * @throws MfaException
     *
     * @param string|array<string, mixed> $code Code, bei METHOD_PASSKEY die PublicKeyCredential-JSON des Browsers
     */
    public function verify(string $token, string $method, string|array $code): MfaChallenge
    {
        $token = trim($token);
        $challenge = $token === '' ? null : $this->entityManager->getRepository(MfaChallenge::class)
            ->findOneBy(['tokenHash' => hash('sha256', $token)]);
        if (!$challenge instanceof MfaChallenge || !$challenge->isUsable()) {
            throw new MfaException(MfaException::INVALID_CHALLENGE, 'Die Anmeldung ist abgelaufen. Bitte melde dich erneut an.');
        }

        $user = $challenge->getUser();
        if ($method === self::METHOD_PASSKEY) {
            $valid = \is_array($code) && $this->passkeys->verify($user, $code, self::passkeyChallenge($token));
        } else {
            $normalized = \is_string($code) ? str_replace(' ', '', trim($code)) : '';
            $isSixDigits = preg_match('/^\d{6}$/', $normalized) === 1;
            $matchesMethod = match ($method) {
                self::METHOD_TOTP => $isSixDigits,
                self::METHOD_RECOVERY_CODE => !$isSixDigits && $normalized !== '',
                default => false,
            };

            try {
                $valid = $matchesMethod && \is_string($code) && $this->totpService->verifySecondFactor($user, $code);
            } catch (TotpException $e) {
                throw new MfaException(MfaException::LOCKED, $e->getMessage());
            }
        }
        if (!$valid) {
            if ($challenge->registerFailure() >= self::MAX_FAILED_ATTEMPTS) {
                $challenge->markUsed();
            }
            $this->entityManager->flush();

            throw new MfaException(MfaException::INVALID_CODE, $method === self::METHOD_PASSKEY ? 'Der Passkey konnte nicht bestätigt werden.' : 'Der Code ist ungültig.');
        }

        // Einmalig auch bei parallelen Requests: unter Zeilensperre neu prüfen, nur ein Request darf verbrauchen.
        $this->entityManager->wrapInTransaction(function () use ($challenge): void {
            $this->entityManager->refresh($challenge, LockMode::PESSIMISTIC_WRITE);
            if (!$challenge->isUsable()) {
                throw new MfaException(MfaException::INVALID_CHALLENGE, 'Die Anmeldung ist abgelaufen. Bitte melde dich erneut an.');
            }
            $challenge->markUsed();
            $this->entityManager->flush();
        });

        return $challenge;
    }

    /** WebAuthn-Challenge der Login-MFA: aus dem einmaligen Challenge-Token abgeleitet, daher ebenso einmalig. */
    private static function passkeyChallenge(string $token): string
    {
        return hash('sha256', 'passkey|' . trim($token), true);
    }

    private function purgeExpired(User $user): void
    {
        $cutoff = new \DateTime('-1 day');
        foreach ($this->entityManager->getRepository(MfaChallenge::class)->findBy(['user' => $user]) as $old) {
            if ($old->getExpiresAt() < $cutoff) {
                $this->entityManager->remove($old);
            }
        }
    }
}
