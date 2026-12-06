<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Helfer im Helferpool eines Grossanlasses (`department_id` = GA-Host). Kein eMatChef-Login nötig;
 * `user_id` verknüpft optional ein Konto. Archivieren statt löschen. Fremdschlüssel, Check- und
 * Teilindizes stehen in der Migration `Version20261018090000`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_helper')]
#[ORM\UniqueConstraint(name: 'uniq_ga_helper_ext', columns: ['ext_source_id', 'ext_key'], options: ['where' => "(ext_source_id IS NOT NULL)"])]
#[ORM\UniqueConstraint(name: 'uniq_ga_helper_id_dept', columns: ['id', 'department_id'])]
#[ORM\UniqueConstraint(name: 'uniq_ga_helper_user', columns: ['department_id', 'user_id'], options: ['where' => "(user_id IS NOT NULL)"])]
#[ORM\Index(name: 'idx_ga_helper_dept_status_name', columns: ['department_id', 'status', 'last_name', 'first_name'])]
class DepartmentGrossanlassHelper
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_IMPORT = 'import';
    public const SOURCE_API = 'api';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    /** Herkunfts-Department des Helfers (optional, z. B. Pfadi-Abteilung). */
    #[ORM\Column(name: 'origin_department_id', type: 'string', length: 25, nullable: true)]
    private ?string $originDepartmentId = null;

    #[ORM\Column(name: 'user_id', type: 'string', length: 25, nullable: true)]
    private ?string $userId = null;

    #[ORM\Column(name: 'first_name', type: 'string', length: 100, options: ['default' => ''])]
    private string $firstName = '';

    #[ORM\Column(name: 'last_name', type: 'string', length: 100, options: ['default' => ''])]
    private string $lastName = '';

    #[ORM\Column(type: 'string', length: 180, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(type: 'string', length: 40, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(type: 'string', length: 10, options: ['default' => self::SOURCE_MANUAL])]
    private string $source = self::SOURCE_MANUAL;

    #[ORM\Column(type: 'string', length: 10, options: ['default' => self::STATUS_ACTIVE])]
    private string $status = self::STATUS_ACTIVE;

    #[ORM\Column(name: 'archived_at', type: 'datetime', nullable: true)]
    private ?\DateTime $archivedAt = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: 'string', length: 120, nullable: true)]
    private ?string $occupation = null;

    /** Ressort / Bereich (Freitext). */
    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    private ?string $area = null;

    /** @var list<string> Namen aus dem Fähigkeitenkatalog (GA-spezifisch, ergänzt das zentrale Profil nicht). */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $skills = [];

    /** @var list<string> Führerausweis-/Bedienklassen externer Helfer; bei verknüpftem Konto gilt das zentrale Profil. */
    #[ORM\Column(name: 'drive_classes', type: 'json', options: ['default' => '[]'])]
    private array $driveClasses = [];

    #[ORM\Column(name: 'drive_valid_until', type: 'date', nullable: true)]
    private ?\DateTime $driveValidUntil = null;

    /** @var list<array{label: string, valid_until: ?string}> */
    #[ORM\Column(type: 'json', options: ['default' => '[]'])]
    private array $qualifications = [];

    /** Externe Datenquelle (API-Daten) und Schlüssel der Person dort; nie per Namen zusammengeführt. */
    #[ORM\Column(name: 'ext_source_id', type: 'string', length: 25, nullable: true)]
    private ?string $extSourceId = null;

    #[ORM\Column(name: 'ext_key', type: 'string', length: 190, nullable: true)]
    private ?string $extKey = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    public function __construct(string $departmentId)
    {
        $this->departmentId = $departmentId;
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getOriginDepartmentId(): ?string { return $this->originDepartmentId; }
    public function setOriginDepartmentId(?string $id): self { $this->originDepartmentId = $id; return $this->touch(); }
    public function getUserId(): ?string { return $this->userId; }
    public function setUserId(?string $userId): self { $this->userId = $userId; return $this->touch(); }
    public function getFirstName(): string { return $this->firstName; }
    public function setFirstName(string $v): self { $this->firstName = $v; return $this->touch(); }
    public function getLastName(): string { return $this->lastName; }
    public function setLastName(string $v): self { $this->lastName = $v; return $this->touch(); }
    public function getEmail(): ?string { return $this->email; }
    public function setEmail(?string $v): self { $this->email = $v; return $this->touch(); }
    public function getPhone(): ?string { return $this->phone; }
    public function setPhone(?string $v): self { $this->phone = $v; return $this->touch(); }
    public function getSource(): string { return $this->source; }
    public function setSource(string $v): self { $this->source = $v; return $this; }
    public function getStatus(): string { return $this->status; }
    public function isArchived(): bool { return $this->status === self::STATUS_ARCHIVED; }
    public function getArchivedAt(): ?\DateTime { return $this->archivedAt; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $v): self { $this->note = $v; return $this->touch(); }
    public function getOccupation(): ?string { return $this->occupation; }
    public function setOccupation(?string $v): self { $this->occupation = $v; return $this->touch(); }
    public function getArea(): ?string { return $this->area; }
    public function setArea(?string $v): self { $this->area = $v; return $this->touch(); }
    /** @return list<string> */
    public function getSkills(): array { return $this->skills; }
    /** @param list<string> $v */
    public function setSkills(array $v): self { $this->skills = $v; return $this->touch(); }
    /** @return list<string> */
    public function getDriveClasses(): array { return $this->driveClasses; }
    /** @param list<string> $v */
    public function setDriveClasses(array $v): self { $this->driveClasses = $v; return $this->touch(); }
    public function getDriveValidUntil(): ?\DateTime { return $this->driveValidUntil; }
    public function setDriveValidUntil(?\DateTime $v): self { $this->driveValidUntil = $v; return $this->touch(); }
    /** @return list<array{label: string, valid_until: ?string}> */
    public function getQualifications(): array { return $this->qualifications; }
    /** @param list<array{label: string, valid_until: ?string}> $v */
    public function setQualifications(array $v): self { $this->qualifications = $v; return $this->touch(); }
    public function getExtSourceId(): ?string { return $this->extSourceId; }
    public function getExtKey(): ?string { return $this->extKey; }
    public function setExternal(?string $sourceId, ?string $key): self { $this->extSourceId = $sourceId; $this->extKey = $key; return $this; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
    public function getUpdatedAt(): \DateTime { return $this->updatedAt; }

    public function archive(): self
    {
        $this->status = self::STATUS_ARCHIVED;
        $this->archivedAt = new \DateTime();

        return $this->touch();
    }

    public function restore(): self
    {
        $this->status = self::STATUS_ACTIVE;
        $this->archivedAt = null;

        return $this->touch();
    }

    private function touch(): self
    {
        $this->updatedAt = new \DateTime();

        return $this;
    }
}
