<?php

namespace App\Service\Public;

use App\Entity\Activity;
use App\Entity\Address;
use App\Entity\Department;
use App\Entity\DepartmentSetting;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\PublicCode;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Entity\WorkshopTicket;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class PublicCodeService
{
    public const ENTITY_MATERIAL = 'material';
    public const ENTITY_BATCH = 'batch';
    public const ENTITY_ACTIVITY = 'activity';
    public const ENTITY_WORKSHOP = 'workshop';
    public const ENTITY_STORAGE_ADDRESS = 'storage_address';
    public const ENTITY_STORAGE_RACK = 'storage_rack';
    public const ENTITY_STORAGE_SLOT = 'storage_slot';

    private string $publicQrBaseUrl;

    public function __construct(
        private EntityManagerInterface $entityManager,
        #[Autowire('%env(APP_FRONTEND_URL)%')] private string $appFrontendUrl,
        #[Autowire('%env(APP_PUBLIC_QR_URL)%')] private string $appPublicQrUrl,
        private LogService $logService,
    ) {
        $trimmedQr = trim($this->appPublicQrUrl);
        $this->publicQrBaseUrl = $trimmedQr !== ''
            ? rtrim($trimmedQr, '/')
            : rtrim($this->appFrontendUrl, '/');
    }

    /**
     * Öffentliche Angaben eines Codes (externe Ansicht) für Material, Charge, Aktivität und Werkstatt-Ticket;
     * null, wenn das Ziel nicht mehr existiert. Zählt keinen Scan (siehe {@see QrResolver}).
     *
     * @return array<string, mixed>|null
     */
    public function externalPayload(PublicCode $entry): ?array
    {
        return match ($entry->getEntityType()) {
            self::ENTITY_MATERIAL => $this->materialPayload($entry),
            self::ENTITY_BATCH => $this->batchPayload($entry),
            self::ENTITY_ACTIVITY => $this->activityPayload($entry),
            self::ENTITY_WORKSHOP => $this->workshopPayload($entry),
            default => null,
        };
    }

    /** @return array<string, mixed>|null */
    private function materialPayload(PublicCode $codeEntry): ?array
    {
        /** @var MaterialItem|null $material */
        $material = $this->entityManager->getRepository(MaterialItem::class)->find($codeEntry->getEntityId());
        if (!$material || $material->getDeletedAt() !== null) {
            return null;
        }

        $department = $material->getDepartment();
        $publicSettings = $this->resolvePublicSettings($department->getId());
        $recipientEmail = $this->getPublicRecipientEmailFromSettings($department, $publicSettings);

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => 'material',
            'material' => [
                'id' => $material->getId(),
                'name' => $material->getName(),
                'description' => $material->getDescription(),
                'manufacturer' => $material->getManufacturer(),
                'model' => $material->getModel(),
            ],
            'department' => [
                'id' => $department->getId(),
                'name' => $department->getName(),
            ],
            'contact' => ($recipientEmail && $publicSettings['show_contact_email']) ? [
                'email' => $recipientEmail,
            ] : null,
            'contact_note' => ($publicSettings['show_contact_note'] && ($publicSettings['contact_note'] ?? '')) ? $publicSettings['contact_note'] : null,
            'public_ui' => $this->buildPublicUiPayload($department->getId(), $publicSettings, $recipientEmail),
        ];
    }

    /** @return array<string, mixed>|null */
    private function batchPayload(PublicCode $codeEntry): ?array
    {
        /** @var MaterialBatch|null $batch */
        $batch = $this->entityManager->getRepository(MaterialBatch::class)->find($codeEntry->getEntityId());
        if (!$batch) {
            return null;
        }
        $material = $batch->getMaterialItem();
        if (!$material || $material->getDeletedAt() !== null) {
            return null;
        }

        $department = $material->getDepartment();
        $publicSettings = $this->resolvePublicSettings($department->getId());
        $recipientEmail = $this->getPublicRecipientEmailFromSettings($department, $publicSettings);

        return $this->buildBatchLookupPayload($codeEntry, $batch, $material, $department, $publicSettings, $recipientEmail);
    }

    /** @return array<string, mixed>|null */
    private function activityPayload(PublicCode $codeEntry): ?array
    {
        /** @var Activity|null $activity */
        $activity = $this->entityManager->getRepository(Activity::class)->find($codeEntry->getEntityId());
        if (!$activity || $activity->isDeleted()) {
            return null;
        }

        $department = $activity->getDepartment();
        $publicSettings = $this->resolvePublicSettings($department->getId());
        $recipientEmail = $this->getPublicRecipientEmailFromSettings($department, $publicSettings);

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_ACTIVITY,
            'activity' => [
                'id' => $activity->getId(),
                'name' => $activity->getName(),
                'type' => $activity->getType(),
                'usage_start' => $activity->getUsageStart()?->format(\DateTimeInterface::ATOM),
                'usage_end' => $activity->getUsageEnd()?->format(\DateTimeInterface::ATOM),
                'planning_start' => $activity->getPlanningStart()?->format(\DateTimeInterface::ATOM),
                'planning_end' => $activity->getPlanningEnd()?->format(\DateTimeInterface::ATOM),
            ],
            'department' => [
                'id' => $department->getId(),
                'name' => $department->getName(),
            ],
            'contact' => ($recipientEmail && $publicSettings['show_contact_email']) ? [
                'email' => $recipientEmail,
            ] : null,
            'contact_note' => ($publicSettings['show_contact_note'] && ($publicSettings['contact_note'] ?? '')) ? $publicSettings['contact_note'] : null,
            'public_ui' => $this->buildPublicUiPayload($department->getId(), $publicSettings, $recipientEmail),
        ];
    }

    /** @return array<string, mixed>|null */
    private function workshopPayload(PublicCode $codeEntry): ?array
    {
        /** @var WorkshopTicket|null $ticket */
        $ticket = $this->entityManager->getRepository(WorkshopTicket::class)->find($codeEntry->getEntityId());
        if (!$ticket) {
            return null;
        }

        $department = $ticket->getDepartment();
        $material = $ticket->getMaterialItem();
        if ($material->getDeletedAt() !== null) {
            return null;
        }

        $publicSettings = $this->resolvePublicSettings($department->getId());
        $recipientEmail = $this->getPublicRecipientEmailFromSettings($department, $publicSettings);

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_WORKSHOP,
            'workshop' => [
                'id' => $ticket->getId(),
                'title' => $ticket->getTitle(),
                'type' => $ticket->getType(),
                'status' => $ticket->getStatus(),
                'material_name' => $material->getName(),
            ],
            'department' => [
                'id' => $department->getId(),
                'name' => $department->getName(),
            ],
            'contact' => ($recipientEmail && $publicSettings['show_contact_email']) ? [
                'email' => $recipientEmail,
            ] : null,
            'contact_note' => ($publicSettings['show_contact_note'] && ($publicSettings['contact_note'] ?? '')) ? $publicSettings['contact_note'] : null,
            'public_ui' => $this->buildPublicUiPayload($department->getId(), $publicSettings, $recipientEmail),
        ];
    }

    /** Eintrag zu einem Code (unabhängig von Typ und Status); der Code muss bereits normalisiert sein. */
    public function findEntryByCode(string $code): ?PublicCode
    {
        $entry = $this->entityManager->getRepository(PublicCode::class)->findOneBy(['publicCode' => $code]);

        return $entry instanceof PublicCode ? $entry : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildBatchLookupPayload(
        PublicCode $codeEntry,
        MaterialBatch $batch,
        MaterialItem $material,
        Department $department,
        array $publicSettings,
        ?string $recipientEmail,
    ): array {
        $payload = [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_BATCH,
            'batch' => [
                'id' => $batch->getId(),
                'serial_number' => $batch->getSerialNumber(),
                'label' => $batch->getLabel(),
                'status' => $batch->getStatus(),
                'is_container' => $batch->getIsContainer() || $material->getIsContainer(),
            ],
            'material' => [
                'id' => $material->getId(),
                'name' => $material->getName(),
                'description' => $material->getDescription(),
                'manufacturer' => $material->getManufacturer(),
                'model' => $material->getModel(),
                'is_container' => $material->getIsContainer(),
            ],
            'department' => [
                'id' => $department->getId(),
                'name' => $department->getName(),
            ],
            'contact' => ($recipientEmail && $publicSettings['show_contact_email']) ? [
                'email' => $recipientEmail,
            ] : null,
            'contact_note' => ($publicSettings['show_contact_note'] && ($publicSettings['contact_note'] ?? '')) ? $publicSettings['contact_note'] : null,
            'public_ui' => $this->buildPublicUiPayload($department->getId(), $publicSettings, $recipientEmail),
        ];

        return $payload;
    }

    /** Gedruckte URL eines Codes: `{APP_PUBLIC_QR_URL}/{CODE}` für alle Typen. */
    public function buildQrUrl(string $code): string
    {
        return $this->publicQrBaseUrl . '/' . rawurlencode($code);
    }

    /**
     * Versandart: email | in_app | both.
     */
    public function getPublicFoundContactDelivery(string $departmentId): string
    {
        /** @var DepartmentSetting[] $settings */
        $settings = $this->entityManager->getRepository(DepartmentSetting::class)->findBy([
            'departmentId' => $departmentId,
        ]);
        $map = [];
        foreach ($settings as $setting) {
            $map[$setting->getSettingKey()] = $setting->getSettingValue();
        }
        $defaults = DepartmentSetting::getGeneralDefaults();
        $raw = strtolower(trim((string) ($map['general.public_found_contact_delivery'] ?? $defaults['general.public_found_contact_delivery'] ?? 'both')));
        if (!in_array($raw, ['email', 'in_app', 'both'], true)) {
            return 'both';
        }

        return $raw;
    }

    private function canDeliverPublicMessage(string $departmentId, ?string $recipientEmail): bool
    {
        $delivery = $this->getPublicFoundContactDelivery($departmentId);
        $storeInApp = in_array($delivery, ['in_app', 'both'], true);
        $sendEmail = in_array($delivery, ['email', 'both'], true);
        $hasEmail = $recipientEmail !== null && trim((string) $recipientEmail) !== '';

        if ($storeInApp) {
            return true;
        }

        return $hasEmail && $sendEmail;
    }

    /**
     * Erfolgreicher öffentlicher Aufruf (Lookup): Scan-Statistik, Fehler unterdrücken damit der Lookup nicht scheitert.
     */
    public function recordScan(PublicCode $code): void
    {
        try {
            $code->setScanCount($code->getScanCount() + 1);
            $code->setLastScannedAt(new \DateTime());
            $this->entityManager->flush();
        } catch (\Throwable) {
            // Lookup-Antwort hat Vorrang
        }
    }

    /** Legt einen Code-Eintrag mit neuem, eindeutigem 18-stelligem Code an (Format: PublicCodeFormat). */
    public function createEntry(string $entityType, string $entityId, string $departmentId, bool $isPublic, ?string $createdByUserId = null, ?string $code = null): PublicCode
    {
        $entry = new PublicCode();
        $entry->setEntityType($entityType);
        $entry->setEntityId($entityId);
        $entry->setDepartmentId($departmentId);
        $entry->setIsPublic($isPublic);
        $entry->setPublicCode($code ?? $this->newUniqueCode());
        if ($createdByUserId !== null && $createdByUserId !== '') {
            $entry->setCreatedByUserId($createdByUserId);
        }
        $this->entityManager->persist($entry);

        return $entry;
    }

    private function newUniqueCode(): string
    {
        do {
            $code = PublicCodeFormat::generate();
        } while ($this->entityManager->getRepository(PublicCode::class)->findOneBy(['publicCode' => $code]) !== null);

        return $code;
    }

    /**
     * Code für ein beliebiges Objekt (GA-Ort, -Pack, -Benutzerkarte u. a.): vorhandenen aktiven Code liefern, sonst anlegen.
     * Die Benutzerkarte hat einen zusammengesetzten Schlüssel (Department + Benutzer): entityId ist die Benutzer-ID,
     * das Department gehört zur Suche.
     */
    public function ensureCode(string $entityType, string $entityId, string $departmentId, bool $isPublic = true, ?string $createdByUserId = null): PublicCode
    {
        return $this->findActivePublicCodeForEntity($entityType, $entityId, $this->scopeFor($entityType, $departmentId))
            ?? $this->createEntry($entityType, $entityId, $departmentId, $isPublic, $createdByUserId);
    }

    /**
     * Seeds/Demo: dem Objekt einen vorgegebenen (reproduzierbaren) Code geben. Vergebene Codes anderer Objekte werden nie übernommen.
     * Mit $replaceExisting ersetzt der Wert einen bereits vorhandenen Code des Objekts, sonst bleibt dieser unverändert.
     */
    public function assignStableCode(string $entityType, string $entityId, string $departmentId, string $code, bool $isPublic, bool $replaceExisting, ?string $createdByUserId = null): ?PublicCode
    {
        $existing = $this->findActivePublicCodeForEntity($entityType, $entityId, $this->scopeFor($entityType, $departmentId));
        if ($existing !== null && (!$replaceExisting || $existing->getPublicCode() === $code)) {
            return $existing;
        }
        $taken = $this->entityManager->getRepository(PublicCode::class)->findOneBy(['publicCode' => $code]);
        if ($taken !== null) {
            // Der Wert gehörte einem inzwischen gelöschten Seed-Objekt (Demo-Reset): frei geben, damit der QR gleich bleibt.
            if ($taken === $existing || !$this->targetIsGone($taken)) {
                return $existing;
            }
            $this->entityManager->remove($taken);
            $this->entityManager->flush();
        }
        if ($existing !== null) {
            return $existing->setPublicCode($code);
        }

        return $this->createEntry($entityType, $entityId, $departmentId, $isPublic, $createdByUserId, $code);
    }

    /** Aktiver Code-String des Objekts; null, wenn keiner existiert. */
    public function codeFor(string $entityType, string $entityId, ?string $departmentId = null): ?string
    {
        return $this->findActivePublicCodeForEntity($entityType, $entityId, $this->scopeFor($entityType, $departmentId))?->getPublicCode();
    }

    /**
     * Codes mehrerer Objekte in einer Abfrage (nicht für Benutzerkarten).
     *
     * @param list<string> $entityIds
     *
     * @return array<string, string> entityId → Code
     */
    public function codesFor(string $entityType, array $entityIds): array
    {
        if ($entityIds === []) {
            return [];
        }
        $rows = $this->entityManager->getRepository(PublicCode::class)->findBy([
            'entityType' => $entityType,
            'entityId' => $entityIds,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);
        $codes = [];
        foreach ($rows as $row) {
            $codes[(string) $row->getEntityId()] = $row->getPublicCode();
        }

        return $codes;
    }

    /** Aktiver, öffentlich auflösbarer Eintrag zu einem Code des Typs. */
    public function activeEntryForCode(string $entityType, string $publicCode): ?PublicCode
    {
        return $this->findActivePublicCodeEntry($entityType, $publicCode);
    }

    /** Nur für Seeds: Ziel-Objekt eines Codes existiert nicht mehr. */
    private function targetIsGone(PublicCode $code): bool
    {
        $tables = [
            PublicCode::TYPE_GA_PLACE => 'department_grossanlass_place',
            PublicCode::TYPE_GA_PACK => 'department_grossanlass_pack',
            PublicCode::TYPE_OFFER => 'department_grossanlass_offer',
            self::ENTITY_STORAGE_ADDRESS => 'address',
            self::ENTITY_STORAGE_RACK => 'storage_rack',
            self::ENTITY_STORAGE_SLOT => 'storage_slot',
            self::ENTITY_MATERIAL => 'material_item',
            self::ENTITY_BATCH => 'material_batch',
        ];
        if ($code->getEntityType() === null) {
            return false; // Code auf Vorrat: nie freigeben
        }
        $connection = $this->entityManager->getConnection();
        if ($code->getEntityType() === PublicCode::TYPE_GA_USER_CARD) {
            return $connection->fetchOne('SELECT 1 FROM department_grossanlass_user_card WHERE department_id = ? AND user_id = ?', [$code->getDepartmentId(), $code->getEntityId()]) === false;
        }
        $table = $tables[$code->getEntityType()] ?? null;

        return $table !== null && $connection->fetchOne('SELECT 1 FROM ' . $table . ' WHERE id = ?', [$code->getEntityId()]) === false;
    }

    private function scopeFor(string $entityType, ?string $departmentId): ?string
    {
        return $entityType === PublicCode::TYPE_GA_USER_CARD ? $departmentId : null;
    }

    /** Serialisierte Charge ohne Seriennummer: kein Code, sonst gäbe es ein Etikett ohne Einheit. */
    public static function batchCanHaveCode(MaterialBatch $batch): bool
    {
        return $batch->getMaterialItem()?->getTrackingType() !== 'serialized' || trim((string) $batch->getSerialNumber()) !== '';
    }

    /**
     * Stellt sicher, dass ein Material einen aktiven Public-Code besitzt.
     * Erstellt nur dann einen neuen Code, wenn noch keiner vorhanden ist.
     *
     * @param string|null $createdByUserId Symfony-User-ID (12), wenn aus authentifiziertem Request
     */
    public function ensureMaterialPublicCode(MaterialItem $material, ?string $createdByUserId = null): PublicCode
    {
        $materialId = $material->getId();
        if (!$materialId) {
            throw new \InvalidArgumentException('Material muss eine ID besitzen, bevor ein Public-Code erzeugt wird.');
        }

        $existing = $this->findActivePublicCodeForEntity('material', $materialId);
        if ($existing !== null) {
            return $existing;
        }

        $entry = $this->createEntry('material', $materialId, $material->getDepartmentId(), true, $createdByUserId);
        $this->logService->material($material, 'material.qr_created', ['public_code' => ['old' => null, 'new' => $entry->getPublicCode()]]);

        return $entry;
    }

    /**
     * Öffentlicher QR pro Charge (Etikett: kanonische URL mit Material- + Batch-Code).
     * Ausnahme: serialisierte Charge ohne Seriennummer — kein Batch-QR.
     *
     * @param string|null $createdByUserId Symfony-User-ID (12), wenn aus authentifiziertem Request
     */
    public function ensureBatchPublicCode(MaterialBatch $batch, ?string $createdByUserId = null): PublicCode
    {
        $batchId = $batch->getId();
        if (!$batchId) {
            throw new \InvalidArgumentException('Batch muss eine ID besitzen, bevor ein Public-Code erzeugt wird.');
        }

        $existing = $this->findActivePublicCodeForEntity('batch', $batchId);
        if ($existing !== null) {
            return $existing;
        }

        if (!self::batchCanHaveCode($batch)) {
            throw new \InvalidArgumentException(
                'Bei serialisierten Artikeln gibt es einen öffentlichen QR-Code nur pro Seriennummer (Einheit), nicht für eine Charge ohne Seriennummer.'
            );
        }

        $entry = $this->createEntry('batch', $batchId, $batch->getMaterialItem()->getDepartmentId(), true, $createdByUserId);
        $this->logService->material($batch->getMaterialItem(), 'batch.qr_created', ['public_code' => ['old' => null, 'new' => $entry->getPublicCode()]], [['type' => 'batch', 'id' => $batchId]]);

        return $entry;
    }

    /**
     * Interner QR für Lagerstandort (Address type=storage) — is_public=false.
     *
     * @param string|null $createdByUserId Symfony-User-ID (12)
     */
    public function ensureStorageAddressPublicCode(Address $address, ?string $createdByUserId = null): PublicCode
    {
        $addressId = $address->getId();
        if (!$addressId) {
            throw new \InvalidArgumentException('Adresse muss eine ID besitzen.');
        }
        if ($address->getType() !== 'storage') {
            throw new \InvalidArgumentException('Nur Lagerstandorte (type=storage) erhalten einen Lager-QR.');
        }
        if ($address->getDeletedAt() !== null) {
            throw new \InvalidArgumentException('Gelöschte Adresse kann keinen QR erhalten.');
        }

        return $this->ensureInternalPublicCode(
            self::ENTITY_STORAGE_ADDRESS,
            $addressId,
            $address->getDepartmentId(),
            $createdByUserId,
        );
    }

    /**
     * @param string|null $createdByUserId Symfony-User-ID (12)
     */
    public function ensureStorageRackPublicCode(StorageRack $rack, ?string $createdByUserId = null): PublicCode
    {
        $rackId = $rack->getId();
        if (!$rackId) {
            throw new \InvalidArgumentException('Regal muss eine ID besitzen.');
        }
        if (!$rack->getIsActive()) {
            throw new \InvalidArgumentException('Inaktives Regal kann keinen QR erhalten.');
        }

        return $this->ensureInternalPublicCode(
            self::ENTITY_STORAGE_RACK,
            $rackId,
            $rack->getDepartmentId(),
            $createdByUserId,
        );
    }

    /**
     * @param string|null $createdByUserId Symfony-User-ID (12)
     */
    public function ensureStorageSlotPublicCode(StorageSlot $slot, ?string $createdByUserId = null): PublicCode
    {
        $slotId = $slot->getId();
        if (!$slotId) {
            throw new \InvalidArgumentException('Fach muss eine ID besitzen.');
        }
        if (!$slot->getIsActive()) {
            throw new \InvalidArgumentException('Inaktives Fach kann keinen QR erhalten.');
        }

        $rack = $slot->getRack();

        return $this->ensureInternalPublicCode(
            self::ENTITY_STORAGE_SLOT,
            $slotId,
            $rack->getDepartmentId(),
            $createdByUserId,
        );
    }

    /**
     * @param string|null $createdByUserId Symfony-User-ID (12)
     */
    private function ensureInternalPublicCode(
        string $entityType,
        string $entityId,
        string $departmentId,
        ?string $createdByUserId = null,
    ): PublicCode {
        $existing = $this->findActivePublicCodeForEntity($entityType, $entityId);
        if ($existing !== null) {
            return $existing;
        }

        return $this->createEntry($entityType, $entityId, $departmentId, false, $createdByUserId);
    }

    /** Objekt gelöscht oder ausgemustert: Code bleibt reserviert, zeigt «nicht mehr aktiv». */
    public function retireCodesForEntity(string $entityType, string $entityId): void
    {
        /** @var PublicCode[] $entries */
        $entries = $this->entityManager->getRepository(PublicCode::class)->findBy([
            'entityType' => $entityType,
            'entityId' => $entityId,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);
        foreach ($entries as $entry) {
            $entry->setStatus(PublicCode::STATUS_INACTIVE);
        }
    }

    /** Etikett verloren oder missbraucht: alter Code ist «nicht mehr gültig», das Objekt erhält einen neuen Code. */
    public function revokeAndReissue(PublicCode $entry, ?string $createdByUserId = null): PublicCode
    {
        if ($entry->getEntityType() === null || $entry->getEntityId() === null) {
            throw new \InvalidArgumentException('Ein Code ohne Ziel hat kein Objekt für einen neuen Code.');
        }
        $entry->setStatus(PublicCode::STATUS_REVOKED);
        $entry->setRevokedAt(new \DateTime());

        return $this->createEntry($entry->getEntityType(), $entry->getEntityId(), $entry->getDepartmentId(), $entry->getIsPublic(), $createdByUserId);
    }

    /**
     * Angaben eines Lager-Codes für die interne Ansicht; null, wenn Standort, Regal oder Fach nicht mehr aktiv sind.
     *
     * @return array<string, mixed>|null
     */
    public function internalStoragePayload(PublicCode $codeEntry): ?array
    {
        return match ($codeEntry->getEntityType()) {
            self::ENTITY_STORAGE_ADDRESS => $this->resolveInternalStorageAddressEntry($codeEntry),
            self::ENTITY_STORAGE_RACK => $this->resolveInternalStorageRackEntry($codeEntry),
            self::ENTITY_STORAGE_SLOT => $this->resolveInternalStorageSlotEntry($codeEntry),
            default => null,
        };
    }

    private function resolveInternalStorageAddressEntry(PublicCode $codeEntry): ?array
    {
        /** @var Address|null $address */
        $address = $this->entityManager->getRepository(Address::class)->find($codeEntry->getEntityId());
        if (!$address || $address->getDeletedAt() !== null || $address->getType() !== 'storage') {
            return null;
        }

        $label = trim((string) ($address->getName() ?: $address->getFullAddress()));
        if ($label === '') {
            $label = $address->getId();
        }

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_STORAGE_ADDRESS,
            'entity_id' => $address->getId(),
            'department_id' => $address->getDepartmentId(),
            'name' => $label,
            'label' => $label,
            'public_url' => $this->buildQrUrl($codeEntry->getPublicCode()),
        ];
    }

    private function resolveInternalStorageRackEntry(PublicCode $codeEntry): ?array
    {
        /** @var StorageRack|null $rack */
        $rack = $this->entityManager->getRepository(StorageRack::class)->find($codeEntry->getEntityId());
        if (!$rack || !$rack->getIsActive()) {
            return null;
        }

        $address = $rack->getStorageAddress();
        $locationName = $address
            ? trim((string) ($address->getName() ?: $address->getFullAddress()))
            : '';

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_STORAGE_RACK,
            'entity_id' => $rack->getId(),
            'department_id' => $rack->getDepartmentId(),
            'name' => $rack->getName(),
            'storage_address_id' => $rack->getStorageAddressId(),
            'storage_address_name' => $locationName !== '' ? $locationName : null,
            'label' => $this->buildStorageRackLabel($locationName, $rack->getName()),
            'public_url' => $this->buildQrUrl($codeEntry->getPublicCode()),
        ];
    }

    private function resolveInternalStorageSlotEntry(PublicCode $codeEntry): ?array
    {
        /** @var StorageSlot|null $slot */
        $slot = $this->entityManager->getRepository(StorageSlot::class)->find($codeEntry->getEntityId());
        if (!$slot || !$slot->getIsActive()) {
            return null;
        }

        $rack = $slot->getRack();
        if (!$rack->getIsActive()) {
            return null;
        }

        $address = $rack->getStorageAddress();
        $locationName = $address
            ? trim((string) ($address->getName() ?: $address->getFullAddress()))
            : '';

        return [
            'code' => $codeEntry->getPublicCode(),
            'entity_type' => self::ENTITY_STORAGE_SLOT,
            'entity_id' => $slot->getId(),
            'department_id' => $rack->getDepartmentId(),
            'name' => $slot->getName(),
            'rack_id' => $rack->getId(),
            'rack_name' => $rack->getName(),
            'storage_address_id' => $rack->getStorageAddressId(),
            'storage_address_name' => $locationName !== '' ? $locationName : null,
            'label' => $this->buildStorageSlotLabel($locationName, $rack->getName(), $slot->getName()),
            'public_url' => $this->buildQrUrl($codeEntry->getPublicCode()),
        ];
    }

    public function buildStorageAddressLabel(Address $address): string
    {
        $label = trim((string) ($address->getName() ?: $address->getFullAddress()));

        return $label !== '' ? $label : $address->getId();
    }

    public function buildStorageRackLabel(string $locationName, string $rackName): string
    {
        $rackName = trim($rackName);
        if ($locationName === '') {
            return $rackName;
        }

        return trim($locationName) . ' · ' . $rackName;
    }

    public function buildStorageSlotLabel(string $locationName, string $rackName, string $slotName): string
    {
        $parts = array_values(array_filter([
            $locationName !== '' ? trim($locationName) : null,
            trim($rackName),
            trim($slotName),
        ], static fn ($p) => $p !== null && $p !== ''));

        return implode(' · ', $parts);
    }

    /**
     * Payload für Druckkorb / ensure-Response.
     *
     * @return array{entity_type: string, entity_id: string, public_code: string, public_url: string, label: string}
     */
    public function buildStorageQrPayload(string $entityType, PublicCode $codeEntry, string $label): array
    {
        $publicCode = $codeEntry->getPublicCode();
        if (!in_array($entityType, [self::ENTITY_STORAGE_ADDRESS, self::ENTITY_STORAGE_RACK, self::ENTITY_STORAGE_SLOT], true)) {
            throw new \InvalidArgumentException('Unbekannter Lager-entity_type: ' . $entityType);
        }
        $publicUrl = $this->buildQrUrl($publicCode);

        return [
            'entity_type' => $entityType,
            'entity_id' => $codeEntry->getEntityId(),
            'public_code' => $publicCode,
            'public_url' => $publicUrl,
            'label' => $label,
        ];
    }

    /**
     * @param string|null $createdByUserId Symfony-User-ID (12), wenn aus authentifiziertem Request
     */
    public function ensureActivityPublicCode(Activity $activity, ?string $createdByUserId = null): PublicCode
    {
        $activityId = $activity->getId();
        if (!$activityId) {
            throw new \InvalidArgumentException('Aktivität muss eine ID besitzen, bevor ein Public-Code erzeugt wird.');
        }

        $existing = $this->findActivePublicCodeForEntity(self::ENTITY_ACTIVITY, $activityId);
        if ($existing !== null) {
            return $existing;
        }

        return $this->createEntry(self::ENTITY_ACTIVITY, $activityId, $activity->getDepartmentId(), true, $createdByUserId);
    }

    /**
     * @param string|null $createdByUserId Symfony-User-ID (12), wenn aus authentifiziertem Request
     */
    public function ensureWorkshopPublicCode(WorkshopTicket $ticket, ?string $createdByUserId = null): PublicCode
    {
        $ticketId = $ticket->getId();
        if (!$ticketId) {
            throw new \InvalidArgumentException('Werkstatt-Ticket muss eine ID besitzen, bevor ein Public-Code erzeugt wird.');
        }

        $existing = $this->findActivePublicCodeForEntity(self::ENTITY_WORKSHOP, $ticketId);
        if ($existing !== null) {
            return $existing;
        }

        return $this->createEntry(self::ENTITY_WORKSHOP, $ticketId, $ticket->getDepartmentId(), true, $createdByUserId);
    }

    /**
     * Aktiven Public-Code laden — inkl. noch nicht geflusher persistierter Einträge derselben Transaktion.
     */
    private function findActivePublicCodeForEntity(string $entityType, string $entityId, ?string $departmentId = null): ?PublicCode
    {
        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if (
                $entity instanceof PublicCode
                && $entity->getEntityType() === $entityType
                && $entity->getEntityId() === $entityId
                && $entity->getIsActive()
                && ($departmentId === null || $entity->getDepartmentId() === $departmentId)
            ) {
                return $entity;
            }
        }

        $criteria = ['entityType' => $entityType, 'entityId' => $entityId, 'status' => PublicCode::STATUS_ACTIVE];
        if ($departmentId !== null) {
            $criteria['departmentId'] = $departmentId;
        }
        /** @var PublicCode|null $existing */
        $existing = $this->entityManager->getRepository(PublicCode::class)->findOneBy($criteria);

        return $existing;
    }

    public function getActiveActivityPublicCode(string $activityId): ?PublicCode
    {
        return $this->getActiveEntityPublicCode(self::ENTITY_ACTIVITY, $activityId);
    }

    public function getActiveWorkshopPublicCode(string $workshopTicketId): ?PublicCode
    {
        return $this->getActiveEntityPublicCode(self::ENTITY_WORKSHOP, $workshopTicketId);
    }

    private function getActiveEntityPublicCode(string $entityType, string $entityId): ?PublicCode
    {
        /** @var PublicCode|null $entry */
        $entry = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
            'entityType' => $entityType,
            'entityId' => $entityId,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);

        if (!$entry || !$entry->getIsPublic() || $entry->getRevokedAt() !== null) {
            return null;
        }

        $expiresAt = $entry->getExpiresAt();
        if ($expiresAt !== null && $expiresAt <= new \DateTime()) {
            return null;
        }

        return $entry;
    }

    public function getActiveMaterialPublicCode(string $materialId): ?PublicCode
    {
        /** @var PublicCode|null $entry */
        $entry = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
            'entityType' => 'material',
            'entityId' => $materialId,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);

        if (!$entry || !$entry->getIsPublic() || $entry->getRevokedAt() !== null) {
            return null;
        }

        $expiresAt = $entry->getExpiresAt();
        if ($expiresAt !== null && $expiresAt <= new \DateTime()) {
            return null;
        }

        return $entry;
    }

    /** Gedruckte URL der Charge (der Code der Charge ist das Etikett). */
    public function buildBatchQrUrl(string $batchId): ?string
    {
        $entry = $this->getActiveBatchPublicCode($batchId);

        return $entry === null ? null : $this->buildQrUrl($entry->getPublicCode());
    }

    /**
     * Charge in eine andere Charge überführt: der alte Code leitet auf den Code der neuen Charge weiter.
     */
    public function redirectBatchCode(string $fromBatchId, string $toBatchId): void
    {
        if ($fromBatchId === '' || $toBatchId === '' || $fromBatchId === $toBatchId) {
            return;
        }
        $from = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
            'entityType' => self::ENTITY_BATCH,
            'entityId' => $fromBatchId,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);
        $toBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($toBatchId);
        if (!$from instanceof PublicCode || !$toBatch instanceof MaterialBatch) {
            return;
        }
        $to = $this->ensureBatchPublicCode($toBatch);
        $from->setStatus(PublicCode::STATUS_INACTIVE);
        $from->setRedirectToCode($to->getPublicCode());
    }

    public function getActiveBatchPublicCode(string $batchId): ?PublicCode
    {
        /** @var PublicCode|null $entry */
        $entry = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
            'entityType' => 'batch',
            'entityId' => $batchId,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);

        if (!$entry || !$entry->getIsPublic() || $entry->getRevokedAt() !== null) {
            return null;
        }

        $expiresAt = $entry->getExpiresAt();
        if ($expiresAt !== null && $expiresAt <= new \DateTime()) {
            return null;
        }

        return $entry;
    }

    /**
     * Public-Kontaktmail:
     * 1) allgemeine Adresse (type=general, is_primary=true)
     * 2) allgemeine Adresse (type=general, beliebig)
     */
    private function resolvePublicEmail(Department $department): ?string
    {
        /** @var Address|null $generalPrimary */
        $generalPrimary = $this->entityManager->getRepository(Address::class)->findOneBy([
            'departmentId' => $department->getId(),
            'type' => 'general',
            'isPrimary' => true,
            'deletedAt' => null,
        ]);
        $generalPrimaryEmail = $generalPrimary?->getEmail();
        if ($generalPrimaryEmail && trim($generalPrimaryEmail) !== '') {
            return trim($generalPrimaryEmail);
        }

        /** @var Address|null $generalAny */
        $generalAny = $this->entityManager->getRepository(Address::class)->findOneBy([
            'departmentId' => $department->getId(),
            'type' => 'general',
            'deletedAt' => null,
        ]);
        $generalAnyEmail = $generalAny?->getEmail();
        if ($generalAnyEmail && trim($generalAnyEmail) !== '') {
            return trim($generalAnyEmail);
        }

        return null;
    }

    /**
     * Public-Material-Settings aus department_setting laden.
     *
     * @return array{
     *   contact_email: string,
     *   contact_note: string,
     *   show_contact_form: bool,
     *   show_contact_email: bool,
     *   show_contact_note: bool
     * }
     */
    private function resolvePublicSettings(string $departmentId): array
    {
        /** @var DepartmentSetting[] $settings */
        $settings = $this->entityManager->getRepository(DepartmentSetting::class)->findBy([
            'departmentId' => $departmentId,
        ]);

        $map = [];
        foreach ($settings as $setting) {
            $map[$setting->getSettingKey()] = $setting->getSettingValue();
        }

        $defaults = DepartmentSetting::getGeneralDefaults();
        $email = trim((string) ($map['general.public_contact_email'] ?? $defaults['general.public_contact_email']));
        $note = trim((string) ($map['general.public_contact_note'] ?? $defaults['general.public_contact_note']));

        return [
            'contact_email' => $email,
            'contact_note' => $note,
            'show_contact_form' => $this->parsePublicBoolSetting($map, 'general.public_show_contact_form', true),
            'show_contact_email' => $this->parsePublicBoolSetting($map, 'general.public_show_contact_email', true),
            'show_contact_note' => $this->parsePublicBoolSetting($map, 'general.public_show_contact_note', true),
        ];
    }

    /**
     * Öffentliche Kontakt-E-Mail für Versand (unabhängig von „E-Mail auf Seite anzeigen“).
     */
    public function getPublicRecipientEmailForDepartmentId(string $departmentId): ?string
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department) {
            return null;
        }
        $publicSettings = $this->resolvePublicSettings($departmentId);

        return $this->getPublicRecipientEmailFromSettings($department, $publicSettings);
    }

    private function getPublicRecipientEmailFromSettings(Department $department, array $publicSettings): ?string
    {
        $fromSettings = trim((string) ($publicSettings['contact_email'] ?? ''));
        if ($fromSettings !== '') {
            return $fromSettings;
        }

        return $this->resolvePublicEmail($department);
    }

    /**
     * Default true wenn Key fehlt (Abwärtskompatibilität). "0", "false", "no", "off" = aus.
     */
    private function parsePublicBoolSetting(array $map, string $key, bool $defaultIfMissing): bool
    {
        if (!array_key_exists($key, $map)) {
            return $defaultIfMissing;
        }
        $raw = strtolower(trim((string) $map[$key]));
        if ($raw === '') {
            return $defaultIfMissing;
        }
        if (in_array($raw, ['0', 'false', 'no', 'off', 'nein'], true)) {
            return false;
        }
        if (in_array($raw, ['1', 'true', 'yes', 'on', 'ja'], true)) {
            return true;
        }

        return $defaultIfMissing;
    }

    private function findActivePublicCodeEntry(string $entityType, string $publicCode): ?PublicCode
    {
        $normalized = trim($publicCode);
        if ($normalized === '') {
            return null;
        }

        /** @var PublicCode|null $codeEntry */
        $codeEntry = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
            'entityType' => $entityType,
            'publicCode' => $normalized,
        ]);
        if (!$codeEntry || !$codeEntry->getIsPublic() || !$codeEntry->getIsActive()) {
            return null;
        }
        if ($codeEntry->getRevokedAt() !== null) {
            return null;
        }
        $expiresAt = $codeEntry->getExpiresAt();
        if ($expiresAt !== null && $expiresAt <= new \DateTime()) {
            return null;
        }

        return $codeEntry;
    }

    /**
     * @param array{
     *   contact_email: string,
     *   contact_note: string,
     *   show_contact_form: bool,
     *   show_contact_email: bool,
     *   show_contact_note: bool
     * } $publicSettings
     *
     * @return array{
     *   show_contact_form: bool,
     *   show_contact_email: bool,
     *   show_contact_note: bool,
     *   can_deliver_message: bool
     * }
     */
    private function buildPublicUiPayload(string $departmentId, array $publicSettings, ?string $recipientEmail): array
    {
        return [
            'show_contact_form' => $publicSettings['show_contact_form'],
            'show_contact_email' => $publicSettings['show_contact_email'],
            'show_contact_note' => $publicSettings['show_contact_note'],
            'can_deliver_message' => $this->canDeliverPublicMessage($departmentId, $recipientEmail),
        ];
    }

}

