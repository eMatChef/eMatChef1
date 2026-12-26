<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\Address;
use App\Entity\Department;
use App\Entity\MaterialBatch;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Eigentümer, Herkunft, Beleg und geplanter Verkaufspreis einer Charge (knowledge/02_core/07_Material-Bestand-und-Chargen.md):
 * Eingaben prüfen und setzen, Ausgabe für API und Verlauf.
 */
class MaterialBatchOwnershipService
{
    private const OWNERSHIP_KEYS = ['origin', 'owner_kind', 'owner_department_id', 'owner_address_id'];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Ändert die Eingabe Eigentümer oder Herkunft? Das darf nachträglich nur der Materialchef.
     *
     * @param array<string, mixed> $data
     */
    public function changesOwnership(MaterialBatch $batch, array $data): bool
    {
        $current = $this->serialize($batch);
        foreach (self::OWNERSHIP_KEYS as $key) {
            if (array_key_exists($key, $data) && ($data[$key] ?: null) !== $current[$key]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Setzt nur, was in `$data` steht.
     *
     * @param array<string, mixed> $data
     * @return string|null Fehlermeldung; dann ist die Charge unverändert
     */
    public function apply(MaterialBatch $batch, array $data, string $departmentId): ?string
    {
        $current = $this->serialize($batch);
        $origin = ($data['origin'] ?? null) ?: $batch->getOrigin();
        if (!\in_array($origin, MaterialBatch::ORIGINS, true)) {
            return 'Ungültige Herkunft';
        }

        // Ohne Angabe bleibt der Eigentümer, auch wenn seine Adresse inzwischen gelöscht ist
        $ownershipGiven = array_intersect_key($data, array_flip(self::OWNERSHIP_KEYS)) !== [];
        $ownerKind = ($data['owner_kind'] ?? null) ?: $batch->getOwnerKind();
        $owner = null;
        if (!$ownershipGiven) {
            $foreign = $batch->isReturnRequired();
        } elseif ($ownerKind === MaterialBatch::OWNER_DEPARTMENT) {
            $id = (string) ($data['owner_department_id'] ?? $current['owner_department_id'] ?? '');
            $owner = $id !== '' && $id !== $departmentId ? $this->entityManager->find(Department::class, $id) : null;
            if ($owner === null) {
                return 'Eigentümer: anderes Department wählen';
            }
        } elseif ($ownerKind === MaterialBatch::OWNER_EXTERNAL) {
            $id = (string) ($data['owner_address_id'] ?? $current['owner_address_id'] ?? '');
            $owner = $id !== '' ? $this->entityManager->find(Address::class, $id) : null;
            if ($owner === null || !\in_array($owner->getDepartmentId(), [$departmentId, null], true)) {
                return 'Eigentümer: Firma oder Person aus dem Adressbuch wählen';
            }
        } elseif ($ownerKind !== MaterialBatch::OWNER_SELF) {
            return 'Ungültiger Eigentümer';
        }
        $foreign ??= $owner !== null;
        if ($ownershipGiven && $origin === MaterialBatch::ORIGIN_LOAN && !$foreign) {
            return 'Bei einer Leihe muss der Eigentümer angegeben sein';
        }

        $resale = array_key_exists('resale_price', $data) ? $data['resale_price'] : ($foreign ? null : $batch->getResalePrice());
        $resale = $resale === '' ? null : $resale;
        if ($resale !== null) {
            if (!is_numeric($resale) || (float) $resale < 0 || (float) $resale >= 1e10) {
                return 'Ungültiger Verkaufspreis';
            }
            if ($foreign) {
                return 'Material, das jemand anderem gehört, kann nicht verkauft werden';
            }
            $resale = number_format((float) $resale, 2, '.', '');
        }
        $receipt = array_key_exists('receipt_ref', $data) ? trim((string) $data['receipt_ref']) : (string) $batch->getReceiptRef();
        if (mb_strlen($receipt) > 100) {
            return 'Beleg-Nr.: höchstens 100 Zeichen';
        }

        // Herkunft nur setzen, wenn angegeben: neue Chargen leiten sie sonst beim Speichern ab
        if (!empty($data['origin'])) {
            $batch->setOrigin($origin);
        }
        if ($ownershipGiven) {
            $batch->setOwner($owner);
        }
        $batch->setResalePrice($resale)->setReceiptRef($receipt !== '' ? $receipt : null);

        return null;
    }

    /** @return array<string, string|bool|null> */
    public function serialize(MaterialBatch $batch): array
    {
        return [
            'origin' => $batch->getOrigin(),
            'owner_kind' => $batch->getOwnerKind(),
            'owner_department_id' => $batch->getOwnerDepartment()?->getId(),
            'owner_address_id' => $batch->getOwnerAddress()?->getId(),
            'owner_name' => $this->ownerName($batch),
            'return_required' => $batch->isReturnRequired(),
            'currency' => $batch->getCurrency(),
            'value_kind' => $batch->getValueKind(),
            'receipt_ref' => $batch->getReceiptRef(),
            'resale_price' => $batch->getResalePrice(),
        ];
    }

    /** @return array<string, string|null> Felder für den Vergleich im Verlauf */
    public function historyValues(MaterialBatch $batch): array
    {
        return [
            'origin' => $batch->getOrigin(),
            'owner_kind' => $batch->getOwnerKind(),
            'owner' => $this->ownerName($batch),
            'receipt_ref' => $batch->getReceiptRef(),
            'resale_price' => $batch->getResalePrice(),
        ];
    }

    private function ownerName(MaterialBatch $batch): ?string
    {
        $address = $batch->getOwnerAddress();

        return $batch->getOwnerDepartment()?->getName() ?? ($address !== null ? ($address->getName() ?: $address->getCompany()) : null);
    }
}
