<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Änderung an einem Hilfetext (Entscheid PO 2026-12-08, knowledge/02_core/09). Jede Speicherung ist eine neue Zeile (Verlauf).
 * `file` = `app` (Schlüssel in frontend/src/locales/de.json) oder `detail` (frontend/src/locales/help/de.json).
 * `base` = der ausgelieferte Text, den der Bearbeiter vor sich hatte; damit erkennen App und Export, ob die Änderung noch gilt.
 */
#[ORM\Entity]
#[ORM\Table(name: 'help_text_edit')]
#[ORM\UniqueConstraint(name: 'uniq_help_text_edit_revision', columns: ['file', 'text_key', 'revision'])]
class HelpTextEdit
{
    public const FILE_APP = 'app';
    public const FILE_DETAIL = 'detail';
    /** Menü von docs.ematchef.ch (frontend/src/config/docsMenu.json): Reihenfolge und eingeklappte Gruppen, nur Superadmin. */
    public const FILE_MENU = 'menu';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(type: 'string', length: 16)]
    private string $file;

    #[ORM\Column(name: 'text_key', type: 'string', length: 190)]
    private string $key;

    /** Fortlaufende Nummer je Text (1, 2, …); bestimmt die Reihenfolge des Verlaufs. */
    #[ORM\Column(type: 'integer')]
    private int $revision;

    #[ORM\Column(type: 'text')]
    private string $value;

    #[ORM\Column(type: 'text')]
    private string $base;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(string $file, string $key, int $revision, string $value, string $base, ?string $createdByUserId)
    {
        $this->file = $file;
        $this->key = $key;
        $this->revision = $revision;
        $this->value = $value;
        $this->base = $base;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getFile(): string { return $this->file; }
    public function getKey(): string { return $this->key; }
    public function getRevision(): int { return $this->revision; }
    public function getValue(): string { return $this->value; }
    public function getBase(): string { return $this->base; }
    public function getCreatedByUserId(): ?string { return $this->createdByUserId; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
}
