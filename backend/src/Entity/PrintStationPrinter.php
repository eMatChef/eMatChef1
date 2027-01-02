<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'print_station_printer')]
#[ORM\UniqueConstraint(name: 'uniq_print_station_printer', columns: ['station_id', 'preset_id'])]
class PrintStationPrinter
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'station_id', type: 'string', length: 25)]
    private string $stationId;

    #[ORM\Column(name: 'preset_id', type: 'string', length: 25)]
    private string $presetId;

    #[ORM\Column(name: 'os_printer_name', type: 'string', length: 255)]
    private string $osPrinterName;

    #[ORM\Column(name: 'enabled', type: 'boolean', options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct(string $stationId, string $presetId, string $osPrinterName)
    {
        $this->stationId = $stationId;
        $this->presetId = $presetId;
        $this->osPrinterName = $osPrinterName;
        $this->updatedAt = new \DateTime();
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

    public function getStationId(): string
    {
        return $this->stationId;
    }

    public function getPresetId(): string
    {
        return $this->presetId;
    }

    public function getOsPrinterName(): string
    {
        return $this->osPrinterName;
    }

    public function setOsPrinterName(string $osPrinterName): self
    {
        $this->osPrinterName = $osPrinterName;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;
        $this->updatedAt = new \DateTime();

        return $this;
    }
}