<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\AuditEvent;
use App\Entity\User;
use App\Service\AuditLogger;
use App\Service\Mail\MailSendLogStore;
use App\Service\VerificationEmailService;
use App\Util\UserAgentSummary;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sicherheitsmails (docs/authentication-security.md §19): bei Sicherheitsänderungen, Anmeldung auf neuem Gerät und
 * gegriffener Login-Drosselung. Auslöser sind die Ereignisse des AuditLoggers ({@see \App\EventListener\SecurityNotificationListener});
 * eine eigene Ereignistabelle gibt es nicht. Versandfehler blockieren die auslösende Aktion nie.
 * Zeit: reale Systemzeit (nie Geschäftszeit).
 */
class SecurityNotificationService
{
    /** Audit-Aktion => Ereignis der Mail (Vorlage security.notification, Felder event_<ereignis>_title/_text). */
    public const ACTION_EVENTS = [
        'login_success' => 'new_device',
        'user_password_changed' => 'password_changed',
        'user_password_reset' => 'password_reset',
        'profile_email_verified' => 'email_added',
        'profile_email_removed' => 'email_removed',
        'profile_primary_email_changed' => 'primary_email_changed',
        'profile_email_change_confirmed' => 'primary_email_changed',
        'passkey_added' => 'passkey_added',
        'passkey_removed' => 'passkey_removed',
        'totp_enabled' => 'totp_enabled',
        'totp_reset' => 'totp_reset',
        'totp_disabled' => 'totp_disabled',
        'external_identity_linked' => 'identity_linked',
        'external_identity_unlinked' => 'identity_unlinked',
        'recovery_code_used' => 'recovery_code_used',
        'recovery_codes_regenerated' => 'recovery_codes_regenerated',
    ];

    public const EVENT_LOGIN_THROTTLED = 'login_throttled';

    /** Gleiche Mail an denselben Empfänger höchstens einmal in diesem Fenster. */
    public const DEDUP_MINUTES = 5;

    /** Mail zu Fehlversuchen höchstens einmal pro Stunde. */
    public const THROTTLED_DEDUP_MINUTES = 60;

    /** Bekanntes Gerät: Anmeldung mit gleichem Browser und Betriebssystem in diesem Zeitraum. */
    public const KNOWN_DEVICE_DAYS = 90;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly VerificationEmailService $mails,
        private readonly MailSendLogStore $mailLog,
        private readonly SecurityAlertToken $tokens,
        private readonly UserSessionManager $sessions,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private readonly string $frontendBaseUrl,
    ) {}

    /** Nach dem Speichern eines Audit-Ereignisses: Mail, falls die Aktion eine Sicherheitsmail auslöst. */
    public function notifyForAuditEvent(AuditEvent $event): void
    {
        $action = $event->getAction();
        $mailEvent = self::ACTION_EVENTS[$action] ?? null;
        $userId = $event->getTargetUserId();
        if ($mailEvent === null || $userId === null) {
            return;
        }
        $user = $this->entityManager->find(User::class, $userId);
        if (!$user instanceof User) {
            return;
        }

        $changes = $event->getChanges();
        $new = static fn (string $field): string => (string) (($changes[$field]['new'] ?? null) ?? ($changes[$field]['old'] ?? ''));
        $device = UserAgentSummary::describe($event->getUserAgent());
        $facts = [
            'occurred_at' => $event->getCreatedAt(),
            'device' => $event->getUserAgent() !== null ? $this->deviceLabel($device) : null,
            'auth_method' => null,
        ];

        if ($mailEvent === 'new_device') {
            if (!$user->isNotifyNewDeviceLogin() || !$this->isNewDevice($user, $event, $device)) {
                return;
            }
            $facts['auth_method'] = $new('auth_method') ?: null;
        }

        $vars = ['detail' => match ($mailEvent) {
            'passkey_added', 'passkey_removed' => $new('passkey'),
            'identity_linked', 'identity_unlinked' => $this->providerLabel($new('provider')),
            default => '',
        }];

        if ($mailEvent === 'primary_email_changed') {
            $old = (string) ($changes['email']['old'] ?? '');
            $newEmail = (string) ($changes['email']['new'] ?? '');
            $vars['email'] = $newEmail;
            // Bisherige und neue Adresse informieren.
            foreach (array_unique(array_filter([$old, $newEmail])) as $to) {
                $this->send($user, $to, $mailEvent, $vars, $facts);
            }

            return;
        }
        if (\in_array($mailEvent, ['email_added', 'email_removed'], true)) {
            $vars['email'] = $new('email');
        }

        $this->send($user, $this->primaryEmail($user), $mailEvent, $vars, $facts);
    }

    /** Login-Drosselung hat gegriffen: höchstens eine Mail pro Stunde, mit der Zahl der Fehlversuche. */
    public function notifyLoginThrottled(User $user, int $failedAttempts, ?string $userAgent): void
    {
        $this->send($user, $this->primaryEmail($user), self::EVENT_LOGIN_THROTTLED, ['count' => (string) $failedAttempts], [
            'occurred_at' => new \DateTimeImmutable(),
            'device' => $userAgent !== null && $userAgent !== '' ? $this->deviceLabel(UserAgentSummary::describe($userAgent)) : null,
            'auth_method' => null,
        ], self::THROTTLED_DEDUP_MINUTES, false);
    }

    /**
     * Klick auf «Das war ich nicht»: protokollieren, alle Sitzungen und vertrauten Geräte sofort beenden.
     *
     * @return bool false bei ungültigem oder abgelaufenem Link
     */
    public function report(string $token): bool
    {
        $data = $this->tokens->verify($token);
        if ($data === null) {
            return false;
        }
        $user = $this->entityManager->find(User::class, $data['user_id']);
        if (!$user instanceof User) {
            return false;
        }
        $kind = $this->mailLog->getRecent(1, $data['mail_id'])[0]['kind'] ?? null;

        $this->auditLogger->log('user', (string) $user->getId(), 'security_alert_reported', null, $user, null, [
            'mail_id' => ['old' => null, 'new' => $data['mail_id']],
            'mail_kind' => ['old' => null, 'new' => $kind],
        ]);
        $this->sessions->revokeAllForUser($user, UserSessionManager::REASON_SECURITY_ALERT);
        $this->entityManager->flush();

        return true;
    }

    /**
     * @param array<string, string> $vars
     * @param array{occurred_at: \DateTimeInterface, device: ?string, auth_method: ?string} $facts
     */
    private function send(User $user, string $to, string $event, array $vars, array $facts, int $dedupMinutes = self::DEDUP_MINUTES, bool $withReportLink = true): void
    {
        $userId = (string) $user->getId();
        if ($to === '') {
            return;
        }
        try {
            if ($this->mailLog->countRecentSent('security.' . $event, $userId, $to, $dedupMinutes) > 0) {
                return;
            }
            $mailId = $this->mailLog->newMailId();
            $reportUrl = $withReportLink
                ? rtrim($this->frontendBaseUrl, '/') . '/sicherheit/das-war-ich-nicht?' . http_build_query(['token' => $this->tokens->issue($mailId, $userId)])
                : null;
            $this->mails->sendSecurityNotification($user, $to, $event, $vars, $facts, $reportUrl, $mailId);
        } catch (\Throwable $e) {
            // Versandfehler blockieren die Aktion nicht; AppMailer hat den Fehler bereits in log_system_mail geschrieben.
            $this->logger->warning('Sicherheitsmail nicht versendet', ['event' => $event, 'user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Neues Gerät = keine frühere Anmeldung mit gleichem Browser und Betriebssystem in 90 Tagen; nie bei der ersten
     * Anmeldung überhaupt (z. B. nach der Registrierung).
     *
     * @param array{browser: string|null, os: string|null, label: string} $device
     */
    private function isNewDevice(User $user, AuditEvent $current, array $device): bool
    {
        $prior = fn () => $this->entityManager->createQueryBuilder()
            ->from(AuditEvent::class, 'e')
            ->where('e.targetUserId = :user')
            ->andWhere('e.action = :action')
            ->andWhere('e.id <> :current')
            ->setParameter('user', $user->getId())
            ->setParameter('action', 'login_success')
            ->setParameter('current', (string) $current->getId());

        $recent = $prior()
            ->select('DISTINCT e.userAgent')
            ->andWhere('e.createdAt >= :since')
            ->andWhere('e.userAgent IS NOT NULL')
            ->setParameter('since', (new \DateTime())->modify('-' . self::KNOWN_DEVICE_DAYS . ' days'))
            ->getQuery()
            ->getSingleColumnResult();
        foreach ($recent as $userAgent) {
            $known = UserAgentSummary::describe((string) $userAgent);
            if ($known['browser'] === $device['browser'] && $known['os'] === $device['os']) {
                return false;
            }
        }

        return $prior()->select('e.id')->setMaxResults(1)->getQuery()->getOneOrNullResult() !== null;
    }

    /** @param array{browser: string|null, os: string|null, label: string} $device «Android, Chrome» */
    private function deviceLabel(array $device): string
    {
        $parts = array_filter([$device['os'], $device['browser']]);

        return $parts !== [] ? implode(', ', $parts) : $device['label'];
    }

    private function providerLabel(string $provider): string
    {
        return match ($provider) {
            'google' => 'Google',
            'midata' => 'MiData',
            default => $provider,
        };
    }

    private function primaryEmail(User $user): string
    {
        return (string) $user->getProfile()?->getEmail();
    }
}
