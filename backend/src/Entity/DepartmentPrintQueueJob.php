<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department_print_queue_job')]
#[ORM\Index(name: 'idx_print_queue_job_status', columns: ['department_id', 'status', 'created_at'])]
class DepartmentPrintQueueJob
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_DONE = 'done';
    public const STATUS_FAILED = 'failed';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(name: 'preset_id', type: 'string', length: 25)]
    private string $presetId;

    #[ORM\Column(type: 'string', length: 16)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(type: 'string', length: 200)]
    private string $title;

    #[ORM\Column(name: 'item_count', type: 'integer')]
    private int $itemCount;

    #[ORM\Column(name: 'pdf_path', type: 'string', length: 255)]
    private string $pdfPath;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'claimed_by_station_id', type: 'string', length: 25, nullable: true)]
    private ?string $claimedByStationId = null;

    #[ORM\Column(name: 'claimed_until', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $claimedUntil = null;

    #[ORM\Column(name: 'os_printer_name', type: 'string', length: 255, nullable: true)]
    private ?string $osPrinterName = null;

    #[ORM\Column(name: 'completed_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $completedAt = null;

    #[ORM\Column(name: 'result_message', type: 'string', length: 500, nullable: true)]
    private ?string $resultMessage = null;

    public function __construct(
        string $departmentId,
        string $presetId,
        string $title,
        int $itemCount,
        string $pdfPath,
        ?string $createdByUserId,
    ) {
        $this->departmentId = $departmentId;
        $this->presetId = $presetId;
        $this->title = $title;
        $this->itemCount = $itemCount;
        $this->pdfPath = $pdfPath;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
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

    public function getPresetId(): string
    {
        return $this->presetId;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getItemCount(): int
    {
        return $this->itemCount;
    }

    public function getPdfPath(): string
    {
        return $this->pdfPath;
    }

    public function setPdfPath(string $pdfPath): self
    {
        $this->pdfPath = $pdfPath;

        return $this;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getClaimedByStationId(): ?string
    {
        return $this->claimedByStationId;
    }

    public function getClaimedUntil(): ?\DateTimeInterface
    {
        return $this->claimedUntil;
    }

    public function getOsPrinterName(): ?string
    {
        return $this->osPrinterName;
    }

    public function getCompletedAt(): ?\DateTimeInterface
    {
        return $this->completedAt;
    }

    public function getResultMessage(): ?string
    {
        return $this->resultMessage;
    }

    public function claim(string $stationId, string $osPrinterName, \DateTimeInterface $until): void
    {
        $this->status = self::STATUS_CLAIMED;
        $this->claimedByStationId = $stationId;
        $this->claimedUntil = $until;
        $this->osPrinterName = $osPrinterName;
    }

    public function complete(bool $success, ?string $message): void
    {
        $this->status = $success ? self::STATUS_DONE : self::STATUS_FAILED;
        $this->completedAt = new \DateTime();
        $this->resultMessage = $message !== null && $message !== '' ? mb_substr($message, 0, 500) : null;
        $this->claimedUntil = null;
    }

    public function releaseToPending(): void
    {
        $this->status = self::STATUS_PENDING;
        $this->claimedByStationId = null;
        $this->claimedUntil = null;
        $this->osPrinterName = null;
    }
}