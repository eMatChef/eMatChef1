<?php

namespace App\Service\Auth;

use App\Entity\User;
use App\Service\VerificationEmailService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sicherheitscode per Mail für «Passwort vergessen» und «Passwort festlegen»: ausstellen (mit Cooldown und
 * Stundenlimit) und prüfen (mit Fehlversuchs-Sperre). Ein Code pro Konto, an die angegebene Login-Adresse.
 */
final class PasswordResetCodeService
{
    public const RESULT_OK = 'ok';
    public const RESULT_INVALID = 'invalid';
    public const RESULT_LOCKED = 'locked';

    private const CODE_TTL_MINUTES = 10;
    private const REQUEST_COOLDOWN_SECONDS = 60;
    private const MAX_REQUESTS_PER_HOUR = 5;
    private const MAX_ATTEMPTS = 5;
    private const LOCK_MINUTES = 15;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VerificationEmailService $verificationEmailService,
        #[Autowire('%kernel.secret%')]
        private readonly string $appSecret,
    ) {}

    /**
     * Stellt einen Code aus und schickt ihn an $toEmail (eine Login-Adresse des Kontos). Bei Sperre, Cooldown oder
     * Stundenlimit geschieht still nichts (keine Account-Enumeration); Rückgabe nur für eingeloggte Aufrufer.
     */
    public function issue(User $user, string $toEmail): bool
    {
        $now = new \DateTime();
        $lockedUntil = $user->getPasswordResetLockedUntil();
        if ($lockedUntil && $lockedUntil > $now) {
            return false;
        }

        $windowStartedAt = $user->getPasswordResetWindowStartedAt();
        if (!$windowStartedAt || $windowStartedAt < (clone $now)->modify('-1 hour')) {
            $user->setPasswordResetWindowStartedAt(clone $now);
            $user->setPasswordResetRequestCount(0);
        }

        if ($user->getPasswordResetRequestCount() >= self::MAX_REQUESTS_PER_HOUR) {
            $user->setPasswordResetLockedUntil((clone $now)->modify('+1 hour'));
            $this->entityManager->flush();

            return false;
        }

        $lastRequestedAt = $user->getPasswordResetLastRequestedAt();
        if ($lastRequestedAt && $lastRequestedAt > (clone $now)->modify('-' . self::REQUEST_COOLDOWN_SECONDS . ' seconds')) {
            return false;
        }

        $code = strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $expiresAt = (clone $now)->modify('+' . self::CODE_TTL_MINUTES . ' minutes');

        $user->setPasswordResetCodeHash($this->hash($user, $code));
        $user->setPasswordResetExpiresAt($expiresAt);
        $user->setPasswordResetLastRequestedAt(clone $now);
        $user->setPasswordResetAttemptCount(0);
        $user->setPasswordResetLockedUntil(null);
        $user->setPasswordResetRequestCount($user->getPasswordResetRequestCount() + 1);
        $this->entityManager->flush();

        try {
            $this->verificationEmailService->sendPasswordResetCode($user, $code, $expiresAt, $toEmail);
        } catch (\Throwable) {
            // Keine Details an Client geben, um Account-Enumeration zu vermeiden.
        }

        return true;
    }

    /**
     * Prüft den Code. Bei Erfolg ist er verbraucht (Felder zurückgesetzt, noch nicht geflusht), damit der Aufrufer
     * ihn atomar mit dem neuen Passwort speichert. Fehlversuche werden sofort gespeichert.
     *
     * @return self::RESULT_*
     */
    public function verify(User $user, string $code): string
    {
        $now = new \DateTime();
        $lockedUntil = $user->getPasswordResetLockedUntil();
        if ($lockedUntil && $lockedUntil > $now) {
            return self::RESULT_LOCKED;
        }

        $expiresAt = $user->getPasswordResetExpiresAt();
        $storedHash = $user->getPasswordResetCodeHash();
        if (!$storedHash || !$expiresAt || $expiresAt < $now) {
            return self::RESULT_INVALID;
        }

        if ($user->getPasswordResetAttemptCount() >= self::MAX_ATTEMPTS) {
            $this->lock($user, $now);
            $this->entityManager->flush();

            return self::RESULT_LOCKED;
        }

        if (!hash_equals($storedHash, $this->hash($user, $code))) {
            $attempts = $user->getPasswordResetAttemptCount() + 1;
            $user->setPasswordResetAttemptCount($attempts);
            if ($attempts >= self::MAX_ATTEMPTS) {
                $this->lock($user, $now);
            }
            $this->entityManager->flush();

            return self::RESULT_INVALID;
        }

        $user->setPasswordResetCodeHash(null);
        $user->setPasswordResetExpiresAt(null);
        $user->setPasswordResetAttemptCount(0);
        $user->setPasswordResetLockedUntil(null);
        $user->setPasswordResetLastRequestedAt(null);
        $user->setPasswordResetWindowStartedAt(null);
        $user->setPasswordResetRequestCount(0);

        return self::RESULT_OK;
    }

    private function lock(User $user, \DateTime $now): void
    {
        $user->setPasswordResetCodeHash(null);
        $user->setPasswordResetExpiresAt(null);
        $user->setPasswordResetLockedUntil((clone $now)->modify('+' . self::LOCK_MINUTES . ' minutes'));
    }

    /** Gebunden an das Konto (Primary), damit ein Code nach Adresswechsel nicht weiter gilt. */
    private function hash(User $user, string $code): string
    {
        $email = strtolower((string) ($user->getProfile()?->getEmail() ?? ''));

        return hash('sha256', $email . '|' . strtoupper($code) . '|' . $this->appSecret);
    }
}
