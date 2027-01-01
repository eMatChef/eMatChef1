<?php

namespace App\Service;

use App\Entity\Department;
use App\Entity\Log\AbstractLogEntry;
use App\Entity\LogSystemSecurity;
use App\Entity\User;
use App\Service\Auth\SecurityActivityService;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Protokoll für Konto, Sicherheit, Mitgliedschaft und Department-Lebenszyklus. Schreibt über den {@see LogService}: Mitgliedschaft und
 * Department nach `log_dep_member`, alles andere nach `log_system_security`. Persistiert nur, der Aufrufer flusht.
 */
class AuditLogger
{
    /** Änderungsfelder, deren Wert nie ins Audit-Log gehört (Teilstring-Treffer, Gross-/Kleinschreibung egal). */
    private const SENSITIVE_KEY_PATTERN = '/password|passwd|secret|token|hash|otp_|credential/i';

    /** Aktionen, bei denen nur die Namen der geänderten Felder, nie deren Werte gespeichert werden. */
    private const FIELD_NAMES_ONLY_ACTIONS = ['profile_updated'];

    /** Eine Passwortänderung erledigt eine offene Meldung «Das war ich nicht» aus einer Sicherheitsmail. */
    private const RESOLVES_SECURITY_ALERT = ['user_password_changed', 'user_password_reset'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logs,
        private ?RequestStack $requestStack = null,
    ) {
    }

    public function log(
        string $entityType,
        string $entityId,
        string $action,
        ?User $actor = null,
        ?User $targetUser = null,
        ?Department $department = null,
        array $changes = []
    ): void {
        if (\in_array($entityType, ['membership', 'department'], true)) {
            // Schlüssel der Mitgliedschaft ist «user:department», Hauptobjekt ist die Person
            $entry = $this->logs->member(
                self::memberAction($action),
                $entityType === 'membership' ? 'member' : 'department',
                explode(':', $entityId, 2)[0],
                $department,
                $changes,
                targetUserId: $targetUser?->getId(),
                actor: $actor,
            );
        } else {
            $entry = $this->logs->security($action, $entityType, $entityId, $department, $changes, $targetUser?->getId(), $actor);
            if (SecurityActivityService::isSecurityAction($action)) {
                $this->applyRequestContext($entry);
            }
        }
        // Ohne Person gilt der Eintrag als System, auch wenn jemand angemeldet ist (z. B. «Das war ich nicht» aus der Mail)
        $entry->setActor($actor?->getId(), $actor !== null ? AbstractLogEntry::ACTOR_USER : AbstractLogEntry::ACTOR_SYSTEM);

        if ($targetUser !== null && \in_array($action, self::RESOLVES_SECURITY_ALERT, true) && $this->hasOpenSecurityAlert($targetUser)) {
            $this->log('user', (string) $targetUser->getId(), 'security_alert_resolved', $actor, $targetUser, null, [
                'resolved_by' => ['old' => null, 'new' => $action],
            ]);
        }
    }

    /** Letzte Meldung «Das war ich nicht» ist noch nicht durch eine Passwortänderung erledigt. */
    private function hasOpenSecurityAlert(User $user): bool
    {
        $last = $this->entityManager->createQueryBuilder()
            ->select('e.action')
            ->from(LogSystemSecurity::class, 'e')
            ->where('e.targetUserId = :user')
            ->andWhere('e.action IN (:actions)')
            ->setParameter('user', $user->getId())
            ->setParameter('actions', ['security_alert_reported', 'security_alert_resolved'])
            ->orderBy('e.occurredAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return \is_array($last) && $last['action'] === 'security_alert_reported';
    }

    /** Schlüssel in `log_dep_member`: `membership_role_changed` → `member.role_changed`, `department_merged` → `department.merged`. */
    public static function memberAction(string $action): string
    {
        return str_replace(['membership_', 'department_'], ['member.', 'department.'], $action);
    }

    public static function buildMembershipEntityId(string $userId, string $departmentId): string
    {
        return $userId . ':' . $departmentId;
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    public static function redact(string $action, array $changes): array
    {
        $result = [];
        foreach ($changes as $field => $change) {
            $field = (string) $field;
            if (\in_array($action, self::FIELD_NAMES_ONLY_ACTIONS, true)) {
                $result[$field] = ['changed' => true];
            } elseif (preg_match(self::SENSITIVE_KEY_PATTERN, $field) === 1) {
                $result[$field] = ['old' => null, 'new' => '[redacted]'];
            } else {
                $result[$field] = $change;
            }
        }

        return $result;
    }

    /** IP kommt ausschliesslich von Request::getClientIp() (beachtet nur konfigurierte Trusted Proxies). */
    private function applyRequestContext(LogSystemSecurity $entry): void
    {
        $request = $this->requestStack?->getCurrentRequest();
        if ($request === null) {
            return;
        }
        $ip = $request->getClientIp();
        $userAgent = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $request->headers->get('User-Agent')));
        $entry->setRequestContext(
            \is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null,
            $userAgent !== '' ? mb_substr($userAgent, 0, 255) : null,
        );
    }
}
