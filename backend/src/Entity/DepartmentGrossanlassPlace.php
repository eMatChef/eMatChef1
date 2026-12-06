<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_place')]
#[ORM\Index(name: 'idx_ga_place_kind', columns: ['kind'])]
#[ORM\UniqueConstraint(name: 'uniq_ga_place_storage_address', columns: ['storage_address_id'], options: ['where' => "(storage_address_id IS NOT NULL)"])]
#[ORM\Index(name: 'idx_ga_place_dept', columns: ['department_id'])]
#[ORM\Index(name: 'idx_ga_place_map', columns: ['map_id'])]
class DepartmentGrossanlassPlace
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name = '';

    /**
     * @deprecated Übergangsspalte. Führend ist department_grossanlass_place_group.
     *             Wird nur gespiegelt (eine Gruppe = Wert, sonst NULL) und später entfernt.
     */
    #[ORM\Column(name: 'group_id', type: 'string', length: 25, nullable: true)]
    private ?string $legacyGroupId = null;

    #[ORM\Column(name: 'unterlager_id', type: 'string', length: 25, nullable: true)]
    private ?string $unterlagerId = null;

    /** bauprojekt | unterlager | anfahrt | poi | area — Event-Standort. lagerplatz = Lagerstandort (siehe storage_address_id). */
    #[ORM\Column(type: 'string', length: 16, options: ['default' => 'poi'])]
    private string $kind = 'poi';

    /** Führende Lageradresse (address.type=storage); 1:1 für Wareneingang und Bewegungen. */
    #[ORM\Column(name: 'storage_address_id', type: 'string', length: 25, nullable: true)]
    private ?string $storageAddressId = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'storage_address_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    private ?Address $storageAddress = null;

    #[ORM\Column(name: 'map_id', type: 'string', length: 25, nullable: true)]
    private ?string $mapId = null;

    #[ORM\ManyToOne(targetEntity: DepartmentGrossanlassMap::class)]
    #[ORM\JoinColumn(name: 'map_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DepartmentGrossanlassMap $map = null;

    #[ORM\Column(name: 'latitude', type: 'float', nullable: true)]
    private ?float $latitude = null;

    #[ORM\Column(name: 'longitude', type: 'float', nullable: true)]
    private ?float $longitude = null;

    public const SHAPE_POINT = 'point';
    public const SHAPE_LINE = 'line';
    public const SHAPE_POLYGON = 'polygon';

    /** Form des Kartenobjekts (Entscheid PO, 2026-10-26): Punkt, Linie oder Polygon. */
    #[ORM\Column(type: 'string', length: 8, options: ['default' => self::SHAPE_POINT])]
    private string $shape = self::SHAPE_POINT;

    /** WGS84-Eckpunkte von Linie oder Polygon (`[{lat, lng}, …]`); beim Punkt leer, dort gelten latitude/longitude. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $geometry = null;

    /** Wichtige Punkte (Abladezone, Anfahrt) auf Stammdaten */
    #[ORM\Column(name: 'starred', type: 'boolean', options: ['default' => false])]
    private bool $starred = false;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }

    public function getDepartmentId(): string { return $this->departmentId; }
    public function getDepartment(): Department { return $this->department; }
    public function setDepartment(Department $department): self
    {
        $this->department = $department;
        $this->departmentId = $department->getId();
        return $this;
    }

    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }

    /** @deprecated Nur Spiegel der Zuordnungstabelle, nie als Datenquelle lesen. */
    public function getLegacyGroupId(): ?string { return $this->legacyGroupId; }
    /** @deprecated Wird ausschliesslich von GrossanlassPlaceService gepflegt. */
    public function setLegacyGroupId(?string $groupId): self { $this->legacyGroupId = $groupId ?: null; return $this; }

    public function getUnterlagerId(): ?string { return $this->unterlagerId; }
    public function setUnterlagerId(?string $unterlagerId): self { $this->unterlagerId = $unterlagerId ?: null; return $this; }

    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): self { $this->kind = $kind; return $this; }

    public function getStorageAddressId(): ?string { return $this->storageAddressId; }

    public function setStorageAddress(?Address $address): self
    {
        $this->storageAddress = $address;
        $this->storageAddressId = $address?->getId();

        return $this;
    }

    public function getStorageAddress(): ?Address { return $this->storageAddress; }

    public function getMapId(): ?string { return $this->mapId; }
    public function getMap(): ?DepartmentGrossanlassMap { return $this->map; }
    public function setMap(?DepartmentGrossanlassMap $map): self
    {
        $this->map = $map;
        $this->mapId = $map?->getId();
        return $this;
    }

    public function getLatitude(): ?float { return $this->latitude; }
    public function setLatitude(?float $latitude): self { $this->latitude = $latitude; return $this; }

    public function getLongitude(): ?float { return $this->longitude; }
    public function setLongitude(?float $longitude): self { $this->longitude = $longitude; return $this; }

    /** @return list<array{lat: float, lng: float}>|null */
    public function getShape(): string { return $this->shape; }

    /** @return list<array{lat: float, lng: float}>|null */
    public function getGeometry(): ?array { return $this->geometry; }

    /** @param list<array{lat: float, lng: float}>|null $points bei SHAPE_POINT null */
    public function setGeometry(string $shape, ?array $points): self
    {
        $this->shape = $shape;
        $this->geometry = $shape === self::SHAPE_POINT ? null : $points;

        return $this;
    }

    /** Polygon-Eckpunkte; null, wenn das Objekt kein Polygon ist. */
    public function getPolygon(): ?array { return $this->shape === self::SHAPE_POLYGON ? $this->geometry : null; }

    /** @param list<array{lat: float, lng: float}>|null $polygon */
    public function setPolygon(?array $polygon): self
    {
        if ($polygon !== null) {
            return $this->setGeometry(self::SHAPE_POLYGON, $polygon);
        }

        return $this->shape === self::SHAPE_POLYGON ? $this->setGeometry(self::SHAPE_POINT, null) : $this;
    }

    public function isStarred(): bool { return $this->starred; }
    public function setStarred(bool $starred): self { $this->starred = $starred; return $this; }

}
