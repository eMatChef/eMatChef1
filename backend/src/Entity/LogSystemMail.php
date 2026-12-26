<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Protokoll jeder System-Mail (ohne Inhalt). Die ID ist die Mail-ID im Header `X-eMatChef-Mail-ID` und im Mail-Fuss.
 * `occurred_at` ist reale Systemzeit in UTC, nie Geschäftszeit. Geschrieben von {@see \App\Service\Mail\MailSendLogStore}.
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_system_mail')]
#[ORM\Index(name: 'idx_log_system_mail_occurred', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_log_system_mail_user', columns: ['target_user_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_mail_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_system_mail_organisation', columns: ['organisation_id', 'occurred_at'])]
class LogSystemMail
{
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(type: 'string', length: 64)]
    private string $kind = '';

    #[ORM\Column(type: 'string', length: 190)]
    private string $recipient = '';

    #[ORM\Column(type: 'string', length: 200)]
    private string $subject = '';

    #[ORM\Column(type: 'string', length: 16)]
    private string $status = self::STATUS_SENT;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(name: 'target_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $targetUserId = null;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25, nullable: true)]
    private ?string $departmentId = null;

    #[ORM\Column(name: 'organisation_id', type: 'string', length: 25, nullable: true)]
    private ?string $organisationId = null;

    public function __construct()
    {
        $this->occurredAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getRecipient(): string
    {
        return $this->recipient;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getTargetUserId(): ?string
    {
        return $this->targetUserId;
    }

    public function getDepartmentId(): ?string
    {
        return $this->departmentId;
    }

    public function getOrganisationId(): ?string
    {
        return $this->organisationId;
    }
}
