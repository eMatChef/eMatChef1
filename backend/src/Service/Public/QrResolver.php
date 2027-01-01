<?php

declare(strict_types=1);

namespace App\Service\Public;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassOffer;
use App\Entity\DepartmentGrossanlassPack;
use App\Entity\DepartmentGrossanlassPlace;
use App\Entity\DepartmentGrossanlassUserCard;
use App\Entity\Membership;
use App\Entity\PublicCode;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\GrossanlassPermission;
use App\Service\Security\DepartmentAccessGuard;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Zentrale Auflösung eines QR-Codes für alle Kanäle (Handykamera, App-Scanner, Handeingabe):
 * Format und Prüfzeichen, Lebenszyklus (widerrufen, nicht mehr aktiv, Weiterleitung), dann externe oder interne
 * Ansicht je nach Anmeldung und Zugriff auf das Department (knowledge/02_core/02_Public-Codes-und-QR.md).
 */
final class QrResolver
{
    private const MAX_REDIRECTS = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicCodeService $publicCodes,
        private readonly DepartmentAccessGuard $access,
        private readonly DepartmentPermissionChecker $permissions,
    ) {
    }

    public function resolve(string $input, ?User $user): QrResolution
    {
        $code = PublicCodeFormat::normalize($input);
        if ($code === null) {
            return new QrResolution(QrResolution::INVALID);
        }
        if (!PublicCodeFormat::isValid($code)) {
            return new QrResolution(
                QrResolution::INVALID,
                code: $code,
                faultyBlock: PublicCodeFormat::faultyBlock($code),
                suggestions: $user instanceof User ? $this->suggestions($code, $user) : null,
            );
        }

        $entry = $this->publicCodes->findEntryByCode($code);
        if ($entry === null) {
            return new QrResolution(QrResolution::UNKNOWN, code: $code);
        }

        $redirectedFrom = null;
        for ($hops = 0; $entry->getRedirectToCode() !== null; ++$hops) {
            $next = $hops < self::MAX_REDIRECTS ? $this->publicCodes->findEntryByCode($entry->getRedirectToCode()) : null;
            if ($next === null) {
                return new QrResolution(QrResolution::INACTIVE, code: $code);
            }
            $redirectedFrom ??= $code;
            $entry = $next;
        }

        if ($entry->getStatus() === PublicCode::STATUS_REVOKED || $this->expired($entry)) {
            return new QrResolution(QrResolution::REVOKED, code: $code);
        }
        if ($entry->getStatus() === PublicCode::STATUS_RESERVED) {
            return $this->reserved($entry, $user);
        }
        if ($entry->getStatus() !== PublicCode::STATUS_ACTIVE) {
            return new QrResolution(QrResolution::INACTIVE, code: $code);
        }

        $department = $this->entityManager->find(Department::class, $entry->getDepartmentId());
        if (!$department instanceof Department) {
            return new QrResolution(QrResolution::INACTIVE, code: $code);
        }

        $internal = $this->access->canAccess($user, $department->getId())
            && (!$this->isGaMaterial($entry, $department) || $this->maySeeGaMaterial($user, $department));
        $view = $internal ? $this->internalView($entry, $department) : $this->externalView($entry, $department);
        if ($view === null) {
            return new QrResolution(QrResolution::INACTIVE, code: $code);
        }

        $this->publicCodes->recordScan($entry);

        return new QrResolution(
            QrResolution::OK,
            code: $entry->getPublicCode(),
            type: $entry->getEntityType(),
            view: $view['view'],
            department: $view['view'] === QrResolution::VIEW_LOGIN_REQUIRED && $view['data'] === null
                ? null
                : ['id' => $department->getId(), 'name' => $department->getName()],
            data: $view['data'],
            redirectedFrom: $redirectedFrom,
        );
    }

    /** Etikett auf Vorrat: das Department erfährt nur, wer den Code dort zuordnen darf. Zählt keinen Scan. */
    private function reserved(PublicCode $entry, ?User $user): QrResolution
    {
        $assignable = $entry->getBlock()?->getReleasedAt() !== null
            && $this->permissions->can($user, $entry->getDepartmentId(), DepartmentPermission::MATERIAL_MANAGE);
        $department = $assignable ? $this->entityManager->find(Department::class, $entry->getDepartmentId()) : null;

        return new QrResolution(
            QrResolution::RESERVED,
            code: $entry->getPublicCode(),
            department: $department instanceof Department ? ['id' => $department->getId(), 'name' => $department->getName()] : null,
        );
    }

    private function expired(PublicCode $entry): bool
    {
        $expiresAt = $entry->getExpiresAt();

        return $expiresAt !== null && $expiresAt <= new \DateTime();
    }

    /**
     * Vorschläge bei einem einzelnen falschen Zeichen: nur bestehende, aktive Codes aus Departments des Benutzers.
     *
     * @return list<array{code: string, type: string}>
     */
    private function suggestions(string $code, User $user): array
    {
        $candidates = PublicCodeFormat::singleErrorCandidates($code);
        if ($candidates === []) {
            return [];
        }
        $departmentIds = array_map(
            static fn (Membership $m): string => $m->getDepartmentId(),
            $this->entityManager->getRepository(Membership::class)->findBy(['userId' => $user->getId()]),
        );
        if ($departmentIds === []) {
            return [];
        }
        $rows = $this->entityManager->getRepository(PublicCode::class)->findBy([
            'publicCode' => $candidates,
            'departmentId' => $departmentIds,
            'status' => PublicCode::STATUS_ACTIVE,
        ]);

        return array_values(array_map(
            static fn (PublicCode $row): array => ['code' => $row->getPublicCode(), 'type' => (string) $row->getEntityType()],
            $rows,
        ));
    }

    /**
     * Interne Ansicht: Verweise auf das Objekt, damit die Oberfläche die zuständige Seite öffnet; Details lädt sie
     * über die bestehenden, berechtigten Endpunkte.
     *
     * @return array{view: string, data: array<string, mixed>|null}|null null = Ziel nicht mehr vorhanden
     */
    private function internalView(PublicCode $entry, Department $department): ?array
    {
        $type = $entry->getEntityType();
        $id = (string) $entry->getEntityId();
        $data = match ($type) {
            PublicCodeService::ENTITY_STORAGE_ADDRESS, PublicCodeService::ENTITY_STORAGE_RACK, PublicCodeService::ENTITY_STORAGE_SLOT
                => $this->publicCodes->internalStoragePayload($entry),
            PublicCodeService::ENTITY_MATERIAL, PublicCodeService::ENTITY_BATCH, PublicCodeService::ENTITY_ACTIVITY, PublicCodeService::ENTITY_WORKSHOP
                => $this->internalFromExternal($entry, $department),
            PublicCode::TYPE_GA_PLACE => $this->gaPlace($id) === null ? null : ['place_id' => $id, 'name' => $this->gaPlace($id)->getName()],
            PublicCode::TYPE_GA_PACK => $this->gaPack($id) === null ? null : ['pack_id' => $id, 'einsatz_id' => $this->gaPack($id)->getEinsatzId()],
            PublicCode::TYPE_GA_USER_CARD => $this->gaCard($entry) === null ? null : ['user_id' => $id],
            PublicCode::TYPE_OFFER => $this->offer($id) === null ? null : ['offer_id' => $id, 'department_id' => $entry->getDepartmentId()],
            default => null,
        };

        return $data === null ? null : ['view' => QrResolution::VIEW_INTERNAL, 'data' => $data];
    }

    /**
     * Interne Ansicht von Material, Charge, Aktivität und Werkstatt: dieselben Angaben wie extern (Scan-Abläufe
     * brauchen sie) plus die Verweise auf das Objekt.
     *
     * @return array<string, mixed>|null
     */
    private function internalFromExternal(PublicCode $entry, Department $department): ?array
    {
        $payload = $this->publicCodes->externalPayload($entry);
        if ($payload === null) {
            return null;
        }
        unset($payload['code'], $payload['entity_type'], $payload['department']);

        $ids = match ($entry->getEntityType()) {
            PublicCodeService::ENTITY_MATERIAL => ['material_id' => $payload['material']['id']],
            PublicCodeService::ENTITY_BATCH => ['batch_id' => $payload['batch']['id'], 'material_id' => $payload['material']['id']],
            PublicCodeService::ENTITY_ACTIVITY => ['activity_id' => $payload['activity']['id']],
            default => ['workshop_ticket_id' => $payload['workshop']['id']],
        };
        if ($entry->getEntityType() === PublicCodeService::ENTITY_BATCH && $department->isGrossanlass()) {
            // Die Charge wird im Grossanlass geöffnet, nicht auf der Materialseite des Departments.
            $commitment = $this->entityManager->getRepository(DepartmentGrossanlassCommitment::class)->findOneBy(['materialBatch' => $entry->getEntityId()]);
            $ids['commitment_id'] = $commitment?->getId();
        }

        return $payload + $ids;
    }

    /**
     * Externe Ansicht je Typ (Entscheide PO, 2026-10-25 und 2026-12-27): GA-Charge nur Artikelname, Anlass und Kontakt, Lager nur «bitte anmelden», GA-Pack nur der Anlassname,
     * GA-Ort Orts- und Anlassname, GA-Benutzerkarte nur der Anlass (ohne Personendaten, bis die GA-Feindefinition steht).
     *
     * @return array{view: string, data: array<string, mixed>|null}|null
     */
    private function externalView(PublicCode $entry, Department $department): ?array
    {
        switch ($entry->getEntityType()) {
            case PublicCodeService::ENTITY_STORAGE_ADDRESS:
            case PublicCodeService::ENTITY_STORAGE_RACK:
            case PublicCodeService::ENTITY_STORAGE_SLOT:
                return $this->publicCodes->internalStoragePayload($entry) === null
                    ? null
                    : ['view' => QrResolution::VIEW_LOGIN_REQUIRED, 'data' => null];
            case PublicCode::TYPE_GA_PLACE:
                $place = $this->gaPlace((string) $entry->getEntityId());

                return $place === null ? null : ['view' => QrResolution::VIEW_EXTERNAL, 'data' => ['place_name' => $place->getName(), 'event_name' => $department->getName()]];
            case PublicCode::TYPE_GA_PACK:
                return $this->gaPack((string) $entry->getEntityId()) === null
                    ? null
                    : ['view' => QrResolution::VIEW_LOGIN_REQUIRED, 'data' => ['event_name' => $department->getName()]];
            case PublicCode::TYPE_OFFER:
                return $this->offerExternal($entry, $department);
            case PublicCode::TYPE_GA_USER_CARD:
                return $this->gaCard($entry) === null
                    ? null
                    : ['view' => QrResolution::VIEW_EXTERNAL, 'data' => ['event_name' => $department->getName()]];
        }

        $payload = $this->publicCodes->externalPayload($entry);
        if ($payload === null) {
            return null;
        }
        unset($payload['code'], $payload['entity_type'], $payload['department']);
        if ($this->isGaMaterial($entry, $department)) {
            // Entscheid PO, 2026-12-27: nur Artikelname, Grossanlass und Kontakt. Positivliste, damit neue Felder nie mitkommen.
            $payload = [
                'event_name' => $department->getName(),
                'material' => ['name' => $payload['material']['name']],
                'contact' => $payload['contact'],
                'contact_note' => $payload['contact_note'],
                'public_ui' => $payload['public_ui'],
            ];
        }

        return ['view' => QrResolution::VIEW_EXTERNAL, 'data' => $payload];
    }

    private function isGaMaterial(PublicCode $entry, Department $department): bool
    {
        return $department->isGrossanlass()
            && in_array($entry->getEntityType(), [PublicCodeService::ENTITY_BATCH, PublicCodeService::ENTITY_MATERIAL], true);
    }

    /** Dieselbe Regel wie die Materialübersicht des Grossanlasses; ohne sie gilt die externe Ansicht. */
    private function maySeeGaMaterial(?User $user, Department $department): bool
    {
        return $user instanceof User
            && in_array(GrossanlassPermission::MATERIAL_VIEW, $this->permissions->grantedFor($user, $department->getId()), true);
    }

    private function gaPlace(string $id): ?DepartmentGrossanlassPlace
    {
        $row = $this->entityManager->find(DepartmentGrossanlassPlace::class, $id);

        return $row instanceof DepartmentGrossanlassPlace ? $row : null;
    }

    private function gaPack(string $id): ?DepartmentGrossanlassPack
    {
        $row = $this->entityManager->find(DepartmentGrossanlassPack::class, $id);

        return $row instanceof DepartmentGrossanlassPack ? $row : null;
    }

    /**
     * Angebot für Besucher (QR-Aktion): Anlassname, Titel, Zustand und Preis, ohne Personen- und Kontaktdaten. Nicht öffentliche oder
     * nicht veröffentlichte Angebote verhalten sich wie «gibt es nicht»; ausserhalb des Angebotsfensters nur der Zustand `closed`.
     *
     * @return array{view: string, data: array<string, mixed>}|null
     */
    private function offerExternal(PublicCode $entry, Department $department): ?array
    {
        $offer = $this->offer((string) $entry->getEntityId());
        if ($offer === null || $offer->getVisibility() !== DepartmentGrossanlassOffer::VISIBILITY_PUBLIC || $offer->getStatus() === DepartmentGrossanlassOffer::STATUS_DRAFT) {
            return null;
        }
        $now = new \DateTime();
        $config = $department->getGrossanlassConfig();
        $closed = $offer->getStatus() === DepartmentGrossanlassOffer::STATUS_CLOSED
            || ($offer->getAvailableUntil() !== null && $offer->getAvailableUntil() < $now)
            || ($config?->getShopOpensAt() !== null && $config->getShopOpensAt() > $now)
            || ($config?->getShopClosesAt() !== null && $config->getShopClosesAt() < $now);
        $data = ['event_name' => $department->getName(), 'state' => $closed ? 'closed' : 'open'];
        if (!$closed) {
            $data += ['offer_title' => $offer->getTitle(), 'price_chf' => $offer->getPriceChf()];
        }

        return ['view' => QrResolution::VIEW_EXTERNAL, 'data' => $data];
    }

    private function offer(string $id): ?DepartmentGrossanlassOffer
    {
        $row = $this->entityManager->find(DepartmentGrossanlassOffer::class, $id);

        return $row instanceof DepartmentGrossanlassOffer ? $row : null;
    }

    private function gaCard(PublicCode $entry): ?DepartmentGrossanlassUserCard
    {
        $row = $this->entityManager->getRepository(DepartmentGrossanlassUserCard::class)->find([
            'departmentId' => $entry->getDepartmentId(),
            'userId' => $entry->getEntityId(),
        ]);

        return $row instanceof DepartmentGrossanlassUserCard ? $row : null;
    }
}
