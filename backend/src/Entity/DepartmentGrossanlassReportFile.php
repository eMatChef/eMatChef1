<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Eine abgelegte Fassung eines PDF-Berichts des Grossanlasses (Abschlussbericht, Zwischenstand, Einzelauftrag). Jede Erzeugung legt eine
 * neue Version an (Entscheid PO 2026-10-30); die Datei liegt im Dateispeicher unter documents/grossanlass-report/{Serie}/. Eine Serie ist
 * Art + Stand (+ Auftrag); die letzte Version einer Serie erscheint im Dokumentenbaum.
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_report_file')]
#[ORM\UniqueConstraint(name: 'uniq_ga_report_version', columns: ['department_id', 'series', 'version'])]
#[ORM\Index(name: 'idx_ga_report_dept', columns: ['department_id', 'series'])]
class DepartmentGrossanlassReportFile
{
    /** Stände: Abschlussbericht, Zwischenstand, Einzelauftrag (Unterordner im Dokumentenbaum). */
    public const SCOPE_CLOSURE = 'abschluss';
    public const SCOPE_INTERIM = 'zwischenstand';
    public const SCOPE_ORDER = 'auftraege';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    /** Serie: `{scope}-{kind}` bzw. `auftrag-{groupId}`; zugleich der Ordner im Dateispeicher. */
    #[ORM\Column(type: 'string', length: 64)]
    private string $series;

    /** `closure.short`, `closure.full` oder `order`. */
    #[ORM\Column(type: 'string', length: 24)]
    private string $kind;

    #[ORM\Column(type: 'string', length: 16)]
    private string $scope;

    #[ORM\Column(name: 'group_id', type: 'string', length: 25, nullable: true)]
    private ?string $groupId;

    #[ORM\Column(type: 'integer')]
    private int $version;

    #[ORM\Column(type: 'string', length: 255)]
    private string $filename;

    #[ORM\Column(name: 'original_filename', type: 'string', length: 255)]
    private string $originalFilename;

    #[ORM\Column(type: 'integer')]
    private int $bytes;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(string $departmentId, string $series, string $kind, string $scope, ?string $groupId, int $version, string $filename, string $originalFilename, int $bytes, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->series = $series;
        $this->kind = $kind;
        $this->scope = $scope;
        $this->groupId = $groupId;
        $this->version = $version;
        $this->filename = $filename;
        $this->originalFilename = $originalFilename;
        $this->bytes = $bytes;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getSeries(): string { return $this->series; }
    public function getKind(): string { return $this->kind; }
    public function getScope(): string { return $this->scope; }
    public function getGroupId(): ?string { return $this->groupId; }
    public function getVersion(): int { return $this->version; }
    public function getFilename(): string { return $this->filename; }
    public function getOriginalFilename(): string { return $this->originalFilename; }
    public function getBytes(): int { return $this->bytes; }
    public function getCreatedByUserId(): ?string { return $this->createdByUserId; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
}
