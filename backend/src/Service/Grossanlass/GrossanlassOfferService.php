<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassChargeMovement;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassOffer;
use App\Entity\PublicCode;
use App\Entity\DepartmentGrossanlassOfferReservation;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Weiterverkaufs-Shop eines Anlasses: Angebote und Reservierungen. Verwaltung durch `ga-mw` (und `ga-cmw`); öffentlich sind
 * nur veröffentlichte Angebote mit Sichtbarkeit «öffentlich», solange das Shop-Fenster offen ist. Reservierungen sperren die
 * Menge und verfallen nach 7 Tagen ohne Reaktion. Verkauft (`sold_handover`) ist erst, was übergeben wurde; die Übergabe
 * und die Preise der Zahlungsart gehören zu den folgenden Schritten.
 */
final class GrossanlassOfferService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassCostService $costs,
        private readonly \App\Service\Public\PublicCodeService $publicCodes,
        private readonly GrossanlassStockService $stock,
    ) {
    }

    private function assertManage(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!GrossanlassAccessRoles::isOneOf($this->access->membershipRole($user, $department) ?? '', ['mw', 'cmw'])) {
            throw new \RuntimeException('Den Shop verwalten ga-mw und ga-cmw');
        }
    }

    /**
     * Vorschau für die Verwaltung: so sieht der öffentliche Shop aus, auch vor dem Fenster und mit Entwürfen (öffentliche Sichtbarkeit).
     *
     * @return array<string, mixed>
     */
    public function preview(Department $department, User $user): array
    {
        $this->assertManage($department, $user);

        return $this->publicOffers((string) $department->getId(), true);
    }

    /** @return list<array<string, mixed>> */
    public function list(Department $department, User $user): array
    {
        $this->assertManage($department, $user);
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOffer::class)->findBy(['departmentId' => $department->getId()], ['createdAt' => 'DESC']) as $offer) {
            $out[] = $this->serialize($offer);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function save(Department $department, User $user, ?string $offerId, array $data): array
    {
        $this->assertManage($department, $user);
        $offer = $offerId === null ? new DepartmentGrossanlassOffer($department->getId()) : $this->find($department, $offerId);
        if ($offerId === null) {
            $offer->setCreatedByUserId($user->getId());
            $this->entityManager->persist($offer);
        } elseif ($offer->getStatus() === DepartmentGrossanlassOffer::STATUS_CLOSED) {
            throw new \InvalidArgumentException('Ein beendetes Angebot lässt sich nicht ändern');
        }
        if (array_key_exists('title', $data) || $offerId === null) {
            $title = trim((string) ($data['title'] ?? ''));
            if ($title === '' || mb_strlen($title) > 255) {
                throw new \InvalidArgumentException('Der Titel ist erforderlich (höchstens 255 Zeichen)');
            }
            $offer->setTitle($title);
        }
        if (array_key_exists('description', $data)) {
            $offer->setDescription(mb_substr(trim((string) $data['description']), 0, 4000));
        }
        if (array_key_exists('price_chf', $data) || $offerId === null) {
            $price = $data['price_chf'] ?? null;
            if (!is_numeric($price) || (float) $price < 0 || (float) $price >= 10000000) {
                throw new \InvalidArgumentException('Der Preis ist ungültig');
            }
            $offer->setPriceChf(number_format((float) $price, 2, '.', ''));
        }
        if (array_key_exists('quantity', $data) || $offerId === null) {
            $quantity = (int) ($data['quantity'] ?? 0);
            if ($quantity < 1) {
                throw new \InvalidArgumentException('Die Menge muss mindestens 1 sein');
            }
            if ($offerId !== null && $quantity < $this->reservedQuantity($offer)) {
                throw new \InvalidArgumentException('Die Menge liegt unter den bereits reservierten Stücken');
            }
            $offer->setQuantity($quantity);
        }
        if (array_key_exists('condition', $data)) {
            $condition = (string) $data['condition'];
            if (!in_array($condition, [DepartmentGrossanlassOffer::CONDITION_NEW, DepartmentGrossanlassOffer::CONDITION_GOOD, DepartmentGrossanlassOffer::CONDITION_USED], true)) {
                throw new \InvalidArgumentException('Der Zustand ist ungültig');
            }
            $offer->setCondition($condition);
        }
        if (array_key_exists('visibility', $data)) {
            $visibility = (string) $data['visibility'];
            if (!in_array($visibility, [DepartmentGrossanlassOffer::VISIBILITY_ORGANISATION, DepartmentGrossanlassOffer::VISIBILITY_EMATCHEF, DepartmentGrossanlassOffer::VISIBILITY_PUBLIC], true)) {
                throw new \InvalidArgumentException('Die Sichtbarkeit ist ungültig');
            }
            $offer->setVisibility($visibility);
        }
        if (array_key_exists('commitment_id', $data)) {
            $commitmentId = trim((string) ($data['commitment_id'] ?? ''));
            if ($commitmentId === '') {
                $offer->setCommitmentId(null);
            } else {
                $commitment = $this->entityManager->find(DepartmentGrossanlassCommitment::class, $commitmentId);
                if (!$commitment instanceof DepartmentGrossanlassCommitment || $commitment->getDepartmentId() !== $department->getId()) {
                    throw new \InvalidArgumentException('Charge nicht gefunden');
                }
                $this->assertSellable($commitment);
                $offer->setCommitmentId($commitment->getId());
            }
        }
        if (array_key_exists('pickup_place', $data)) {
            $offer->setPickupPlace(mb_substr(trim((string) $data['pickup_place']), 0, 255));
        }
        if (array_key_exists('available_until', $data)) {
            $raw = $data['available_until'];
            $offer->setAvailableUntil($raw === null || $raw === '' ? null : new \DateTime((string) $raw));
        }
        $this->assertWithinShopWindow($department, $offer);
        $offer->touch();
        $this->entityManager->flush();

        return $this->serialize($offer);
    }

    /** @return array<string, mixed> */
    public function setStatus(Department $department, User $user, string $offerId, string $status): array
    {
        $this->assertManage($department, $user);
        $offer = $this->find($department, $offerId);
        if (!in_array($status, [DepartmentGrossanlassOffer::STATUS_PUBLISHED, DepartmentGrossanlassOffer::STATUS_CLOSED], true)) {
            throw new \InvalidArgumentException('Ungültiger Status');
        }
        if ($offer->getStatus() === DepartmentGrossanlassOffer::STATUS_CLOSED) {
            throw new \InvalidArgumentException('Ein beendetes Angebot bleibt beendet');
        }
        if ($status === DepartmentGrossanlassOffer::STATUS_PUBLISHED) {
            $config = $department->getGrossanlassConfig();
            if ($config === null || $config->getShopOpensAt() === null || $config->getShopClosesAt() === null) {
                throw new \InvalidArgumentException('Zuerst das Shop-Fenster (von/bis) in den Stammdaten festlegen');
            }
            $this->assertWithinShopWindow($department, $offer);
        }
        $offer->setStatus($status);
        $offer->touch();
        if ($status === DepartmentGrossanlassOffer::STATUS_PUBLISHED) {
            $this->publicCodes->ensureCode(PublicCode::TYPE_OFFER, $offer->getId(), $offer->getDepartmentId(), true, $user->getId());
        }
        $this->entityManager->flush();

        return $this->serialize($offer);
    }

    /** @return list<array<string, mixed>> */
    public function reservations(Department $department, User $user, string $offerId): array
    {
        $this->assertManage($department, $user);
        $this->find($department, $offerId);
        $now = new \DateTime();
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOfferReservation::class)->findBy(['offerId' => $offerId], ['createdAt' => 'DESC']) as $row) {
            $out[] = [
                'id' => $row->getId(),
                'quantity' => $row->getQuantity(),
                'buyer_name' => $row->getBuyerName(),
                'buyer_email' => $row->getBuyerEmail(),
                'buyer_phone' => $row->getBuyerPhone(),
                'buyer_address' => $row->getBuyerAddress(),
                'status' => $row->getStatus() === DepartmentGrossanlassOfferReservation::STATUS_RESERVED && !$row->isActive($now) ? 'expired' : $row->getStatus(),
                'expires_at' => $row->getExpiresAt()->format(\DateTimeInterface::ATOM),
                'created_at' => $row->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ];
        }

        return $out;
    }

    private function assertSellable(DepartmentGrossanlassCommitment $commitment): void
    {
        if ($commitment->getOwnerKind() !== DepartmentGrossanlassCommitment::OWNER_GROSSANLASS) {
            throw new \InvalidArgumentException('Geliehenes Material gehört jemand anderem und kann nicht verkauft werden');
        }
    }

    /** Bestätigen oder ablehnen; abgelehnte und verfallene Reservierungen geben die Menge wieder frei. */
    public function decide(Department $department, User $user, string $reservationId, bool $confirm): array
    {
        $this->assertManage($department, $user);
        $row = $this->entityManager->find(DepartmentGrossanlassOfferReservation::class, $reservationId);
        if (!$row instanceof DepartmentGrossanlassOfferReservation || $row->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Reservierung nicht gefunden');
        }
        if ($row->getStatus() !== DepartmentGrossanlassOfferReservation::STATUS_RESERVED || !$row->isActive(new \DateTime())) {
            throw new \InvalidArgumentException('Die Reservierung ist nicht mehr offen');
        }
        $row->decide($confirm ? DepartmentGrossanlassOfferReservation::STATUS_CONFIRMED : DepartmentGrossanlassOfferReservation::STATUS_REJECTED, $user->getId());
        $this->entityManager->flush();

        return ['id' => $row->getId(), 'status' => $row->getStatus()];
    }

    /**
     * Übergabe bestätigen: erst jetzt gilt die Menge als verkauft. Ist eine Charge am Angebot, bucht das eine Bewegung
     * «verkauft/übergeben» und den Erlös in die Kosten des Anlasses (Anlass-Topf); ohne Charge bleibt es beim Status.
     *
     * @return array<string, mixed>
     */
    public function handOver(Department $department, User $user, string $reservationId): array
    {
        $this->assertManage($department, $user);
        $row = $this->entityManager->find(DepartmentGrossanlassOfferReservation::class, $reservationId);
        if (!$row instanceof DepartmentGrossanlassOfferReservation || $row->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Reservierung nicht gefunden');
        }
        if ($row->getStatus() !== DepartmentGrossanlassOfferReservation::STATUS_CONFIRMED) {
            throw new \InvalidArgumentException('Nur bestätigte Reservierungen lassen sich übergeben');
        }
        $offer = $this->find($department, $row->getOfferId());
        $revenue = round((float) $offer->getPriceChf() * $row->getQuantity(), 2);
        $commitment = $offer->getCommitmentId() !== null ? $this->entityManager->find(DepartmentGrossanlassCommitment::class, $offer->getCommitmentId()) : null;
        if ($commitment instanceof DepartmentGrossanlassCommitment) {
            $this->assertSellable($commitment);
        }

        $this->entityManager->wrapInTransaction(function () use ($row, $offer, $user, $revenue, $commitment): void {
            if ($commitment instanceof DepartmentGrossanlassCommitment) {
                $this->entityManager->lock($commitment, LockMode::PESSIMISTIC_WRITE);
            }
            $this->entityManager->refresh($row, LockMode::PESSIMISTIC_WRITE);
            if ($row->getStatus() !== DepartmentGrossanlassOfferReservation::STATUS_CONFIRMED) {
                throw new \InvalidArgumentException('Nur bestätigte Reservierungen lassen sich übergeben');
            }
            if ($commitment instanceof DepartmentGrossanlassCommitment) {
                $movement = new DepartmentGrossanlassChargeMovement();
                $movement->setCommitment($commitment);
                $movement->setKind(DepartmentGrossanlassChargeMovement::KIND_SOLD_HANDOVER);
                $movement->setQuantity($row->getQuantity());
                $movement->setCreatedByUser($user);
                $movement->setNote('Weiterverkauf: ' . $offer->getTitle());
                $this->stock->record($movement, $offer->getPriceChf());
                $this->costs->recordGuestSaleProceeds($commitment, $revenue);
            }
            $row->decide(DepartmentGrossanlassOfferReservation::STATUS_HANDED_OVER, $user->getId());
            $this->entityManager->flush();
        });

        return ['id' => $row->getId(), 'status' => $row->getStatus(), 'revenue_chf' => $revenue, 'booked' => $offer->getCommitmentId() !== null];
    }

    /**
     * Angebote eines Anlasses im Shop: nur bei offenem Shop-Fenster und veröffentlicht. Ohne Anmeldung nur öffentlich sichtbare;
     * angemeldet zusätzlich «eMatChef-weit» (mit irgendeiner Mitgliedschaft) und «organisationsweit» (mit Mitgliedschaft in
     * derselben Organisation wie der Anlass).
     *
     * @return array{open: bool, shop_name: ?string, closes_at: ?string, offers: list<array<string, mixed>>}
     */
    public function publicOffers(string $departmentId, bool $preview = false, ?User $viewer = null): array
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        $config = $department instanceof Department && $department->isGrossanlass() && !$department->isArchived() ? $department->getGrossanlassConfig() : null;
        $now = new \DateTime();
        if ($config === null || (!$preview && !$config->isShopOpen($now))) {
            return ['open' => false, 'shop_name' => null, 'closes_at' => null, 'offers' => []];
        }
        \assert($department instanceof Department);
        $offers = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOffer::class)->findBy([
            'departmentId' => $departmentId,
            'status' => $preview ? [DepartmentGrossanlassOffer::STATUS_DRAFT, DepartmentGrossanlassOffer::STATUS_PUBLISHED] : DepartmentGrossanlassOffer::STATUS_PUBLISHED,
            'visibility' => $preview ? DepartmentGrossanlassOffer::VISIBILITY_PUBLIC : $this->visibilitiesFor($department, $viewer),
        ], ['title' => 'ASC']) as $offer) {
            if (!$preview && $offer->getAvailableUntil() !== null && $offer->getAvailableUntil() < $now) {
                continue;
            }
            $offers[] = [
                'id' => $offer->getId(),
                'title' => $offer->getTitle(),
                'description' => $offer->getDescription(),
                'price_chf' => (float) $offer->getPriceChf(),
                'condition' => $offer->getCondition(),
                'pickup_place' => $offer->getPickupPlace(),
                'visibility' => $offer->getVisibility(),
                'available' => max(0, $offer->getQuantity() - $this->reservedQuantity($offer)),
                'path' => $this->publicPath($config->getShopName(), $offer),
            ];
        }

        return ['open' => true, 'preview' => $preview, 'live' => $config->isShopOpen($now), 'shop_name' => $config->getShopName(), 'closes_at' => $config->getShopClosesAt()?->format(\DateTimeInterface::ATOM), 'offers' => $offers];
    }

    /**
     * Startseite des Shop-Hosts: die Shops mit gerade offenem Fenster zur Auswahl. Nur Name, Fenster und Adresse; keine Personen, keine
     * internen Angaben, keine Anlässe ohne Fenster oder archivierte.
     *
     * @return array{shops: list<array{id: string, name: string, opens_at: string, closes_at: string}>}
     */
    public function openShops(): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT d.id, d.name, c.shop_name, c.shop_opens_at, c.shop_closes_at
             FROM department_grossanlass_config c JOIN department d ON d.id = c.department_id
             WHERE d.is_grossanlass = TRUE AND d.archived_at IS NULL AND c.shop_opens_at <= now() AND c.shop_closes_at >= now()
             ORDER BY c.shop_closes_at, d.name',
        );

        return ['shops' => array_map(static fn (array $r): array => [
            'id' => trim((string) $r['id']),
            'name' => trim((string) ($r['shop_name'] ?? '')) !== '' ? trim((string) $r['shop_name']) : (string) $r['name'],
            'opens_at' => (new \DateTime((string) $r['shop_opens_at']))->format(\DateTimeInterface::ATOM),
            'closes_at' => (new \DateTime((string) $r['shop_closes_at']))->format(\DateTimeInterface::ATOM),
        ], $rows)];
    }

    /**
     * Angebot über seinen Public Code (shop.ematchef.ch/{shop-name}/{angebotsname}-{code}). Massgebend ist allein der Code;
     * nicht öffentliche, nicht veröffentlichte oder fremde Angebote sehen aus wie «gibt es nicht» (offer = null). `path` ist
     * die richtige Adresse, auf die der Aufrufer bei abweichendem Namen weiterleitet.
     *
     * @return array<string, mixed>
     */
    public function publicOfferByCode(string $code): array
    {
        $none = ['open' => false, 'department_id' => null, 'shop_name' => null, 'closes_at' => null, 'offer' => null, 'path' => null];
        $entry = \App\Service\Public\PublicCodeFormat::isValid($code) ? $this->publicCodes->findEntryByCode($code) : null;
        if (!$entry instanceof PublicCode || $entry->getEntityType() !== PublicCode::TYPE_OFFER || $entry->getStatus() !== PublicCode::STATUS_ACTIVE) {
            return $none;
        }
        $shop = $this->publicOffers($entry->getDepartmentId());
        $match = array_values(array_filter($shop['offers'], static fn (array $o): bool => $o['id'] === $entry->getEntityId()));
        if (!$shop['open'] || $match === []) {
            return ['department_id' => $entry->getDepartmentId()] + $shop + ['offer' => null, 'path' => null];
        }

        return ['open' => true, 'department_id' => $entry->getDepartmentId(), 'shop_name' => $shop['shop_name'], 'closes_at' => $shop['closes_at'], 'offer' => $match[0], 'path' => $match[0]['path']];
    }

    /** Adresse des Angebots: /shop/{shop-name}/{angebotsname}-{code}; ohne Code (Entwurf) null. */
    private function publicPath(?string $shopName, DepartmentGrossanlassOffer $offer): ?string
    {
        $code = $this->publicCodes->codeFor(PublicCode::TYPE_OFFER, $offer->getId());

        return $code === null ? null : sprintf('/shop/%s/%s-%s', self::slug($shopName ?? '', 'shop'), self::slug($offer->getTitle(), 'angebot'), $code);
    }

    public static function slug(string $text, string $fallback): string
    {
        $text = strtr(mb_strtolower(trim($text)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'ç' => 'c']);
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');

        return $slug === '' ? $fallback : mb_substr($slug, 0, 60);
    }

    /**
     * Pflichtangaben eines Käufers: Name, E-Mail, Telefon und Adresse.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array{name: string, email: string, phone: string, address: string}
     */
    public static function contact(array $data): array
    {
        $text = static fn (string $key): string => \is_string($data[$key] ?? null) ? trim($data[$key]) : '';
        $contact = ['name' => mb_substr($text('name'), 0, 255), 'email' => $text('email'), 'phone' => mb_substr($text('phone'), 0, 64), 'address' => mb_substr($text('address'), 0, 500)];
        if ($contact['name'] === '' || $contact['phone'] === '' || $contact['address'] === '' || mb_strlen($contact['email']) > 180 || !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Bitte Name, Adresse, Telefon und eine gültige E-Mail angeben');
        }

        return $contact;
    }

    /**
     * Käufer reserviert über den Shop: ein oder mehrere Angebote eines Anlasses, alle oder keines.
     *
     * @param array<string, int> $quantities Angebot => Menge
     * @param array<array-key, mixed> $data Kontakt, siehe {@see contact()}
     *
     * @return array<string, array{id: string, expires_at: string}> je Angebot
     */
    public function reserve(string $departmentId, array $quantities, array $data, ?User $viewer = null, ?string $checkoutKey = null): array
    {
        $contact = self::contact($data);
        $public = $this->publicOffers($departmentId, false, $viewer);
        if (!$public['open'] || $quantities === [] || array_diff(array_keys($quantities), array_column($public['offers'], 'id')) !== []) {
            throw new \InvalidArgumentException('Das Angebot ist nicht (mehr) verfügbar');
        }
        ksort($quantities);

        // Kein wrapInTransaction: Es schliesst bei einer Absage den EntityManager, der Checkout macht aber mit dem nächsten Anbieter weiter.
        return $this->entityManager->getConnection()->transactional(function () use ($departmentId, $quantities, $contact, $checkoutKey): array {
            $rows = [];
            foreach ($quantities as $offerId => $quantity) {
                // Sperre auf das Angebot, damit zwei gleichzeitige Reservierungen die Menge nicht überbuchen.
                $offer = $this->entityManager->find(DepartmentGrossanlassOffer::class, $offerId);
                if ($offer instanceof DepartmentGrossanlassOffer) {
                    $this->entityManager->refresh($offer, LockMode::PESSIMISTIC_WRITE);
                }
                if (!$offer instanceof DepartmentGrossanlassOffer || $quantity < 1 || $quantity > $offer->getQuantity() - $this->reservedQuantity($offer)) {
                    throw new \InvalidArgumentException('Die gewünschte Menge ist nicht mehr verfügbar');
                }
                $rows[$offerId] = (new DepartmentGrossanlassOfferReservation($offerId, $departmentId, $quantity, $contact['name'], $contact['email'], $checkoutKey))->setContact($contact['phone'], $contact['address']);
            }
            // Erst wenn alles aufgeht, wird gespeichert.
            array_walk($rows, $this->entityManager->persist(...));
            $this->entityManager->flush();

            return array_map(static fn (DepartmentGrossanlassOfferReservation $row): array => ['id' => $row->getId(), 'expires_at' => $row->getExpiresAt()->format(\DateTimeInterface::ATOM)], $rows);
        });
    }

    /**
     * Sichtbarkeitsstufen, die ein Besucher sieht: öffentlich immer; eMatChef-weit mit irgendeiner Mitgliedschaft; organisationsweit
     * mit einer Mitgliedschaft in der Organisation des Anlasses.
     *
     * @return list<string>
     */
    private function visibilitiesFor(Department $department, ?User $viewer): array
    {
        $levels = [DepartmentGrossanlassOffer::VISIBILITY_PUBLIC];
        if ($viewer === null) {
            return $levels;
        }
        $organisationIds = array_map('trim', $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT DISTINCT d.organisation_id FROM membership m JOIN department d ON d.id = m.department_id WHERE m.user_id = ?',
            [$viewer->getId()],
        ));
        if ($organisationIds !== []) {
            $levels[] = DepartmentGrossanlassOffer::VISIBILITY_EMATCHEF;
        }
        if (in_array(trim($department->getOrganisationId()), $organisationIds, true)) {
            $levels[] = DepartmentGrossanlassOffer::VISIBILITY_ORGANISATION;
        }

        return $levels;
    }

    private function reservedQuantity(DepartmentGrossanlassOffer $offer): int
    {
        $now = new \DateTime();
        $sum = 0;
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOfferReservation::class)->findBy(['offerId' => $offer->getId()]) as $row) {
            if ($row->isActive($now)) {
                $sum += $row->getQuantity();
            }
        }

        return $sum;
    }

    /** Ein Angebot endet nicht später als das Shop-Fenster. */
    private function assertWithinShopWindow(Department $department, DepartmentGrossanlassOffer $offer): void
    {
        $closes = $department->getGrossanlassConfig()?->getShopClosesAt();
        if ($closes !== null && $offer->getAvailableUntil() !== null && $offer->getAvailableUntil() > $closes) {
            throw new \InvalidArgumentException('Ein Angebot endet nicht später als das Shop-Fenster');
        }
    }

    private function find(Department $department, string $offerId): DepartmentGrossanlassOffer
    {
        $offer = $this->entityManager->find(DepartmentGrossanlassOffer::class, $offerId);
        if (!$offer instanceof DepartmentGrossanlassOffer || $offer->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Angebot nicht gefunden');
        }

        return $offer;
    }

    /** @return array<string, mixed> */
    private function serialize(DepartmentGrossanlassOffer $offer): array
    {
        return [
            'id' => $offer->getId(),
            'title' => $offer->getTitle(),
            'description' => $offer->getDescription(),
            'price_chf' => (float) $offer->getPriceChf(),
            'quantity' => $offer->getQuantity(),
            'reserved' => $this->reservedQuantity($offer),
            'condition' => $offer->getCondition(),
            'pickup_place' => $offer->getPickupPlace(),
            'commitment_id' => $offer->getCommitmentId(),
            'visibility' => $offer->getVisibility(),
            'status' => $offer->getStatus(),
            'available_until' => $offer->getAvailableUntil()?->format(\DateTimeInterface::ATOM),
            'public_code' => $this->publicCodes->codeFor(PublicCode::TYPE_OFFER, $offer->getId()),
        ];
    }
}
