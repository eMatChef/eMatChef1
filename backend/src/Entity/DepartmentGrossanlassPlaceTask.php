<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Zuordnung Kartenobjekt ↔ Aufgabe. Ein Objekt kann mehreren Aufgaben dienen und eine Aufgabe mehrere Objekte haben
 * (Entscheid PO, 2026-10-26); Bauprojekte und Aufträge laufen über {@see DepartmentGrossanlassPlaceGroup}.
 * Löschen von Objekt oder Aufgabe entfernt nur die Zuordnung.
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_place_task')]
#[ORM\Index(name: 'idx_ga_place_task_task', columns: ['task_id'])]
class DepartmentGrossanlassPlaceTask
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: DepartmentGrossanlassPlace::class)]
    #[ORM\JoinColumn(name: 'place_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private DepartmentGrossanlassPlace $place;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: DepartmentGrossanlassTask::class)]
    #[ORM\JoinColumn(name: 'task_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private DepartmentGrossanlassTask $task;

    #[ORM\Column(name: 'created_at', type: 'datetime', options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTime $createdAt;

    public function __construct(DepartmentGrossanlassPlace $place, DepartmentGrossanlassTask $task)
    {
        $this->place = $place;
        $this->task = $task;
        $this->createdAt = new \DateTime();
    }

    public function getPlace(): DepartmentGrossanlassPlace { return $this->place; }
    public function getTask(): DepartmentGrossanlassTask { return $this->task; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
}
