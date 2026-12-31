<?php

declare(strict_types=1);

namespace App\Entity\Log;

use Doctrine\ORM\Mapping as ORM;

/**
 * Gemeinsame Spalten aller `log_*`-Tabellen (knowledge/02_core/11_Protokoll-und-Verlauf.md).
 * Einträge werden nur angehängt, nie geändert; geschrieben ausschliesslich über {@see \App\Service\Log\LogService}.
 * Ohne Fremdschlüssel: der Verlauf bleibt, wenn Objekt, Benutzer oder Department gelöscht werden.
 */
#[ORM\MappedSuperclass]
abstract class AbstractLogEntry
{
    public const ACTOR_USER = 'user';
    public const ACTOR_SYSTEM = 'system';
    public const ACTOR_CRON = 'cron';
    public const ACTOR_IMPORT = 'import';
    public const ACTOR_GUEST = 'guest';
    /** Etikettenservice von eMatChef, für das Department ohne Person */
    public const ACTOR_LABEL_SERVICE = 'label_service';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    protected ?string $id = null;

    /** Reale Systemzeit in UTC, nie BusinessClock; Ausnahme: Zeitleiste der Demo ({@see setOccurredAt()}). */
    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    protected \DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'actor_user_id', type: 'string', length: 25, nullable: true)]
    protected ?string $actorUserId = null;

    #[ORM\Column(name: 'actor_kind', type: 'string', length: 16)]
    protected string $actorKind = self::ACTOR_SYSTEM;

    #[ORM\Column(type: 'string', length: 64)]
    protected string $action;

    #[ORM\Column(name: 'subject_type', type: 'string', length: 32)]
    protected string $subjectType;

    #[ORM\Column(name: 'subject_id', type: 'string', length: 25)]
    protected string $subjectId;

    /** @var list<array{type: string, id: string}> */
    #[ORM\Column(type: 'json', options: ['jsonb' => true])]
    protected array $related = [];

    #[ORM\Column(name: 'organisation_id', type: 'string', length: 25, nullable: true)]
    protected ?string $organisationId = null;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25, nullable: true)]
    protected ?string $departmentId = null;

    #[ORM\Column(name: 'target_user_id', type: 'string', length: 25, nullable: true)]
    protected ?string $targetUserId = null;

    /** @var array<string, mixed> `{feld: {old, new}}`, geschwärzt */
    #[ORM\Column(type: 'json')]
    protected array $changes = [];

    #[ORM\Column(type: 'text', nullable: true)]
    protected ?string $note = null;

    #[ORM\Column(name: 'request_id', type: 'string', length: 25, nullable: true)]
    protected ?string $requestId = null;

    /**
     * @param list<array{type: string, id: string}> $related
     * @param array<string, mixed> $changes
     */
    public function __construct(
        string $action,
        string $subjectType,
        string $subjectId,
        array $related = [],
        array $changes = [],
        ?string $note = null,
    ) {
        $this->occurredAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->action = $action;
        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
        $this->related = $related;
        $this->changes = $changes;
        $this->note = $note;
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /** Nur für die Zeitleiste der Demo-Seeds, vor dem Speichern: der Verlauf zeigt dort die Zeit des Schritts. */
    public function setOccurredAt(\DateTimeImmutable $occurredAt): void
    {
        $this->occurredAt = $occurredAt->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getActorUserId(): ?string
    {
        return $this->actorUserId;
    }

    public function getActorKind(): string
    {
        return $this->actorKind;
    }

    public function setActor(?string $userId, string $kind): void
    {
        $this->actorUserId = $userId;
        $this->actorKind = $kind;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getSubjectType(): string
    {
        return $this->subjectType;
    }

    public function getSubjectId(): string
    {
        return $this->subjectId;
    }

    /** @return list<array{type: string, id: string}> */
    public function getRelated(): array
    {
        return $this->related;
    }

    public function getOrganisationId(): ?string
    {
        return $this->organisationId;
    }

    public function getDepartmentId(): ?string
    {
        return $this->departmentId;
    }

    public function setScope(?string $organisationId, ?string $departmentId): void
    {
        $this->organisationId = $organisationId;
        $this->departmentId = $departmentId;
    }

    public function getTargetUserId(): ?string
    {
        return $this->targetUserId;
    }

    public function setTargetUserId(?string $targetUserId): void
    {
        $this->targetUserId = $targetUserId;
    }

    /** @return array<string, mixed> */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    public function setRequestId(?string $requestId): void
    {
        $this->requestId = $requestId;
    }
}
