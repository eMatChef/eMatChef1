<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department_calendar_period')]
#[ORM\Index(name: 'idx_department_calendar_period_dept_dates', columns: ['department_id', 'start_date', 'end_date'])]
class DepartmentCalendarPeriod
{
    public const LABEL_SCHOOL_VACATION = 'school_vacation';
    public const LABEL_DEPARTMENT_BREAK = 'department_break';
    public const LABEL_CAMP_WEEK = 'camp_week';
    public const LABEL_OTHER = 'other';
    public const LABEL_GROSSANLASS = 'grossanlass';
    public const LABEL_AUFBAU = 'aufbau';
    public const LABEL_ABBAU = 'abbau';

    /** @var list<string> */
    public const ALLOWED_LABELS = [
        self::LABEL_SCHOOL_VACATION,
        self::LABEL_DEPARTMENT_BREAK,
        self::LABEL_CAMP_WEEK,
        self::LABEL_OTHER,
        self::LABEL_GROSSANLASS,
        self::LABEL_AUFBAU,
        self::LABEL_ABBAU,
    ];

    /** @var list<string> Zeitmodule nur in Grossanlass-Departments. */
    public const GROSSANLASS_MODULE_LABELS = [
        self::LABEL_GROSSANLASS,
        self::LABEL_AUFBAU,
        self::LABEL_ABBAU,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'string', length: 32)]
    private string $label;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'start_date', type: 'date')]
    private \DateTimeInterface $startDate;

    #[ORM\Column(name: 'end_date', type: 'date')]
    private \DateTimeInterface $endDate;

    #[ORM\Column(name: 'start_time', type: 'time', options: ['default' => '00:00:00'])]
    private \DateTimeInterface $startTime;

    #[ORM\Column(name: 'end_time', type: 'time', options: ['default' => '23:59:00'])]
    private \DateTimeInterface $endTime;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->startTime = new \DateTime('00:00:00');
        $this->endTime = new \DateTime('23:59:00');
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function setDepartmentId(string $departmentId): self
    {
        $this->departmentId = $departmentId;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): self
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): \DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeInterface $endDate): self
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getStartTime(): \DateTimeInterface
    {
        return $this->startTime;
    }

    public function setStartTime(\DateTimeInterface $startTime): self
    {
        $this->startTime = $startTime;

        return $this;
    }

    public function getEndTime(): \DateTimeInterface
    {
        return $this->endTime;
    }

    public function setEndTime(\DateTimeInterface $endTime): self
    {
        $this->endTime = $endTime;

        return $this;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function setCreatedByUserId(?string $createdByUserId): self
    {
        $this->createdByUserId = $createdByUserId;

        return $this;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): self
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): self
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
}
