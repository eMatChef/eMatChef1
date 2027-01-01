<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Log\AbstractLogEntry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sicherheitsprotokoll (ersetzt `audit_event`): Anmeldung, 2FA, Passkeys, Sitzungen, Konto, Login-Anbieter.
 * Geschrieben über {@see \App\Service\AuditLogger}, gelesen vom Betroffenen ({@see \App\Service\Auth\SecurityActivityService}).
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_system_security')]
#[ORM\Index(name: 'idx_log_system_security_subject', columns: ['subject_type', 'subject_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_security_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_security_actor', columns: ['actor_user_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_security_target', columns: ['target_user_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_security_occurred', columns: ['occurred_at'])]
class LogSystemSecurity extends AbstractLogEntry
{
    /** Nur serverseitig ermittelt (Trusted-Proxy-geprüft); nach der Aufbewahrungsfrist geleert. */
    #[ORM\Column(name: 'ip_address', type: 'string', length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(name: 'user_agent', type: 'string', length: 255, nullable: true)]
    private ?string $userAgent = null;

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setRequestContext(?string $ipAddress, ?string $userAgent): void
    {
        $this->ipAddress = $ipAddress;
        $this->userAgent = $userAgent;
    }
}
