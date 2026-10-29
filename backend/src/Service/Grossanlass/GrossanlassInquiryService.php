<?php

namespace App\Service\Grossanlass;

use App\Entity\ActivityGrossanlassProcurementCategory;
use App\Entity\ActivityGrossanlassProcurementLine;
use App\Entity\ActivityGrossanlassProcurementQuote;
use App\Entity\Department;
use App\Entity\DepartmentGrossanlassGmailAccount;
use App\Entity\DepartmentGrossanlassInquiry;
use App\Entity\User;
use App\Service\Grossanlass\Mailbox\GrossanlassMailboxRegistry;
use Doctrine\ORM\EntityManagerInterface;

class GrossanlassInquiryService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GrossanlassAccessService $access,
        private GrossanlassCommitmentService $commitments,
        private GrossanlassProcurementService $procurement,
        private GrossanlassAnswerCollectorService $collector,
        private GrossanlassMailMergeService $merge,
        private GrossanlassPlaceGeocoder $geocoder,
        private GrossanlassInquiryWebLookup $contactLookup,
        private GrossanlassMailboxRegistry $mailboxes,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(Department $department, User $user): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canSeeCompanyContacts($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Anfragen');
        }
        if ($this->access->canTakeInquiry($user, $department)) {
            try {
                $this->collector->importPendingTips($department, $user);
            } catch (\Throwable) {
                // Offene Wünsche sollen die Firmenliste nicht blockieren.
            }
            $this->ensureInquiriesFromQuotes($department);
        }

        $rows = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->createQueryBuilder('i')
            ->leftJoin('i.tipWish', 'w')
            ->leftJoin('w.createdByUser', 'u')
            ->leftJoin('u.profile', 'p')
            ->addSelect('w', 'u', 'p')
            ->where('i.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->orderBy('i.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        // Hinweis, wenn dieselbe Firma (gleiche E-Mail) schon angeschrieben wurde: Doppelanfragen vermeiden.
        $contacted = [];
        foreach ($rows as $row) {
            if ($row instanceof DepartmentGrossanlassInquiry && $row->getEmail() !== ''
                && in_array($row->getStatus(), [
                    DepartmentGrossanlassInquiry::STATUS_GESENDET,
                    DepartmentGrossanlassInquiry::STATUS_ANTWORT,
                    DepartmentGrossanlassInquiry::STATUS_ZUSAGE,
                ], true)) {
                $contacted[mb_strtolower(trim($row->getEmail()))][] = $row->getId();
            }
        }

        $out = [];
        foreach ($rows as $row) {
            if ($row instanceof DepartmentGrossanlassInquiry) {
                $data = $this->serialize($row);
                $others = array_values(array_diff($contacted[mb_strtolower(trim($row->getEmail()))] ?? [], [$row->getId()]));
                $data['already_in_contact'] = $row->getEmail() !== '' && $others !== []
                    && in_array($row->getStatus(), [DepartmentGrossanlassInquiry::STATUS_VORSCHLAG, DepartmentGrossanlassInquiry::STATUS_ENTWURF], true);
                $data['contact_inquiry_ids'] = $data['already_in_contact'] ? $others : [];
                $out[] = $data;
            }
        }

        return $out;
    }

    /**
     * Vorschlag, welche Firmen für eine Bedarfsposition anzufragen sind: Firmen, deren Kategorien zur Kategorie der Position
     * passen (die Kategorie selbst oder eine übergeordnete). Schon für diese Position Angefragte stehen am Ende.
     *
     * @return list<array<string, mixed>>
     */
    public function suggestForLine(Department $department, User $user, string $lineId): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canSeeCompanyContacts($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Anfragen');
        }
        $line = $this->entityManager->getRepository(\App\Entity\ActivityGrossanlassProcurementLine::class)->find($lineId);
        if (!$line instanceof \App\Entity\ActivityGrossanlassProcurementLine || $line->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Position nicht gefunden');
        }
        // Kategorie der Position und alle ihre Eltern.
        $accepted = [];
        $category = $line->getCategory();
        while ($category !== null && !isset($accepted[$category->getId()])) {
            $accepted[$category->getId()] = true;
            $category = $category->getParent();
        }
        if ($accepted === []) {
            return [];
        }

        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->findBy(['departmentId' => $department->getId()]) as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry || array_intersect_key($accepted, array_flip($inquiry->getCategoryIds())) === []) {
                continue;
            }
            $asked = in_array($lineId, $inquiry->getLineIds(), true);
            $out[] = ['asked' => $asked, 'inquiry' => $this->serialize($inquiry)];
        }
        usort($out, static fn (array $a, array $b): int => [$a['asked'], $a['inquiry']['name']] <=> [$b['asked'], $b['inquiry']['name']]);

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function create(Department $department, User $user, array $data): array
    {
        $this->assertTake($department, $user);
        $inquiry = $this->newInquiry($department);
        $this->applyFields($inquiry, $data, true);
        $this->entityManager->persist($inquiry);
        $this->entityManager->flush();

        return $this->serialize($inquiry);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function update(Department $department, User $user, string $inquiryId, array $data): array
    {
        $takeStatuses = [
            DepartmentGrossanlassInquiry::STATUS_ZUSAGE,
            DepartmentGrossanlassInquiry::STATUS_ABSAGE,
        ];
        if (isset($data['status']) && in_array((string) $data['status'], $takeStatuses, true)) {
            $this->assertTake($department, $user);
        } else {
            $this->assertMailbox($department, $user);
        }
        $inquiry = $this->find($department, $inquiryId);
        $this->applyFields($inquiry, $data, false);
        if (($data['status'] ?? null) === DepartmentGrossanlassInquiry::STATUS_ZUSAGE) {
            try {
                $this->commitments->ensureFromInquiry($department, $user, $inquiry->getId());
            } catch (\InvalidArgumentException $e) {
                // Keine Zusage möglich (z. B. ohne Bedarfsposition): Anfrage bleibt unverändert, Meldung geht an den Aufrufer.
                $this->entityManager->refresh($inquiry);
                throw $e;
            }
            $inquiry = $this->find($department, $inquiryId);
            $this->procurement->freezeAskedFromInquiry($department, $inquiry);
        }
        $this->entityManager->flush();

        return $this->serialize($inquiry);
    }

    /**
     * @return array{ok: true, id: string}
     */
    public function delete(Department $department, User $user, string $inquiryId): array
    {
        $this->assertTake($department, $user);
        $inquiry = $this->find($department, $inquiryId);
        $id = $inquiry->getId();
        $this->entityManager->remove($inquiry);
        $this->entityManager->flush();

        return ['ok' => true, 'id' => $id];
    }

    /**
     * @param list<mixed> $ids
     * @return array{ok: true, deleted: list<string>}
     */
    public function deleteMany(Department $department, User $user, array $ids): array
    {
        $this->assertTake($department, $user);
        if (count($ids) > 2000) {
            throw new \InvalidArgumentException('Höchstens 2000 Firmen auf einmal löschen');
        }
        $deleted = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '') {
                continue;
            }
            $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($id);
            if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
                continue;
            }
            $deleted[] = $inquiry->getId();
            $this->entityManager->remove($inquiry);
        }
        $this->entityManager->flush();

        return ['ok' => true, 'deleted' => $deleted];
    }

    /**
     * @param list<string> $ids
     * @return list<array<string, mixed>>
     */
    public function markSent(Department $department, User $user, array $ids, bool $manual = false, ?string $via = null): array
    {
        $this->assertSend($department, $user);
        $via = $via ?? ($manual ? 'phone' : 'mail');
        if (!in_array($via, ['phone', 'mail'], true)) {
            throw new \InvalidArgumentException('Ungültiger Kanal');
        }
        $updated = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '') {
                continue;
            }
            $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($id);
            if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
                continue;
            }
            if (!$manual && !$inquiry->isReadyForMail()) {
                throw new \InvalidArgumentException(
                    'E-Mail oder Kategorie fehlt für ' . $inquiry->getName(),
                );
            }
            if (in_array($inquiry->getStatus(), [
                DepartmentGrossanlassInquiry::STATUS_ZUSAGE,
                DepartmentGrossanlassInquiry::STATUS_ABSAGE,
            ], true)) {
                continue;
            }
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_GESENDET);
            if ($inquiry->getAskedVia() === null) {
                $inquiry->setAskedVia($via);
                $inquiry->setAskedAt(new \DateTime());
                $inquiry->setAskedLines($this->snapshotAskedLines($inquiry));
            }
            $inquiry->appendThread([
                'who' => 'ok',
                'via' => $via,
                'text' => $via === 'phone'
                    ? 'Anruf: als angefragt gemerkt.'
                    : 'Mail: als gesendet gemerkt.',
            ]);
            $updated[] = $this->serialize($inquiry);
        }
        $this->entityManager->flush();

        return $updated;
    }

    /**
     * Hält einen Anruf oder eine analoge Mail fest, inklusive Abmachung (Leih, Miete, Kauf).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function recordChannelNote(Department $department, User $user, string $inquiryId, array $data): array
    {
        $this->assertSend($department, $user);
        $inquiry = $this->find($department, $inquiryId);
        $via = ($data['via'] ?? '') === 'mail' ? 'mail' : 'phone';
        $agreement = $this->sanitizeAgreement($data['agreement'] ?? null);
        if ($agreement !== null) {
            $deal = $this->agreementDeal($agreement);
            $text = $this->agreementText($agreement, $via);
        } else {
            $deal = (string) ($data['deal'] ?? 'open');
            if (!in_array($deal, ['open', 'loan', 'rental', 'purchase', 'no'], true)) {
                $deal = 'open';
            }
            $text = trim((string) ($data['text'] ?? ''));
            if ($text === '') {
                $text = $via === 'phone' ? 'Anruf festgehalten.' : 'Mail festgehalten.';
            }
        }
        if ($inquiry->getAskedVia() === null && !in_array($inquiry->getStatus(), [
            DepartmentGrossanlassInquiry::STATUS_ZUSAGE,
            DepartmentGrossanlassInquiry::STATUS_ABSAGE,
        ], true)) {
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_GESENDET);
            $inquiry->setAskedVia($via);
            $inquiry->setAskedAt(new \DateTime());
            $inquiry->setAskedLines($this->snapshotAskedLines($inquiry));
        }
        $entry = [
            'who' => 'ok',
            'via' => $via,
            'deal' => $deal,
            'text' => $text,
        ];
        if ($agreement !== null) {
            $entry['agreement'] = $agreement;
        }
        $inquiry->appendThread($entry);
        $reply = trim((string) ($data['reply'] ?? ''));
        if ($reply !== '') {
            $inquiry->appendThread(['who' => 'firm', 'via' => $via, 'text' => $reply]);
            if (in_array($inquiry->getStatus(), [
                DepartmentGrossanlassInquiry::STATUS_GESENDET,
                DepartmentGrossanlassInquiry::STATUS_ENTWURF,
                DepartmentGrossanlassInquiry::STATUS_VORSCHLAG,
            ], true)) {
                $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ANTWORT);
            }
        }
        if ($deal === 'no' && $inquiry->getStatus() !== DepartmentGrossanlassInquiry::STATUS_ZUSAGE) {
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ABSAGE);
        }
        $this->entityManager->flush();
        if ($agreement !== null) {
            $this->syncPurchaseQuotes($department, $user, $inquiry, $agreement, $via);
        }

        return $this->serialize($inquiry);
    }

    /**
     * Kauf vom Telefon oder von der Mail wird zur Offerte an der Position.
     *
     * @param array{collaborate: bool|null, reason: string, items: list<array<string, mixed>>} $agreement
     */
    private function syncPurchaseQuotes(
        Department $department,
        User $user,
        DepartmentGrossanlassInquiry $inquiry,
        array $agreement,
        string $via,
    ): void {
        $marker = 'anfrage:'.$inquiry->getId();
        $wanted = [];
        if ($agreement['collaborate'] === true) {
            foreach ($agreement['items'] as $item) {
                if (($item['yes'] ?? null) !== true || ($item['kind'] ?? '') !== 'purchase') {
                    continue;
                }
                $lineId = trim((string) ($item['id'] ?? ''));
                if ($lineId === '') {
                    continue;
                }
                $wanted[$lineId] = $item;
            }
        }

        $existing = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)
            ->createQueryBuilder('q')
            ->where('q.notes LIKE :marker')
            ->setParameter('marker', '%'.$marker.'%')
            ->getQuery()
            ->getResult();

        $byLine = [];
        foreach ($existing as $quote) {
            if (!$quote instanceof ActivityGrossanlassProcurementQuote) {
                continue;
            }
            $byLine[$quote->getProcurementLineId()] = $quote;
        }

        $supplier = trim($inquiry->getName());
        if ($supplier === '') {
            $supplier = 'Firma';
        }
        $source = $via === 'mail' ? 'Von der Mail' : 'Vom Telefon';

        foreach ($wanted as $lineId => $item) {
            $line = $this->entityManager->find(ActivityGrossanlassProcurementLine::class, $lineId);
            if (!$line instanceof ActivityGrossanlassProcurementLine || $line->getDepartmentId() !== $department->getId()) {
                continue;
            }
            $notes = $this->purchaseQuoteNotes($source, $marker, $item);
            $amount = $this->parseLooseChf((string) ($item['price'] ?? ''));
            $schedule = $this->scheduleForKind('purchase', $item);
            $payload = [
                'supplier' => $supplier,
                'amount_chf' => $amount,
                'notes' => $notes,
                'delivery_at' => $this->quoteDateTime($schedule['delivery_at']),
                'lead_days' => $schedule['lead_days'],
                'inbound_mode' => $schedule['inbound_mode'] !== '' ? $schedule['inbound_mode'] : null,
                'return_needed' => $schedule['return_needed'],
                'return_at' => $schedule['return_needed'] ? $this->quoteDateTime($schedule['return_at']) : null,
            ];
            try {
                $quote = $byLine[$lineId] ?? null;
                if ($quote instanceof ActivityGrossanlassProcurementQuote) {
                    $this->procurement->updateQuote($department, $user, $lineId, $quote->getId(), $payload);
                } else {
                    $this->procurement->createQuote($department, $user, $lineId, $payload);
                }
            } catch (\Throwable) {
                // Die Absprache bleibt stehen, auch wenn die Position keine Offerte mehr annimmt.
            }
        }

        foreach ($byLine as $lineId => $quote) {
            if (isset($wanted[$lineId]) || $quote->isSelected()) {
                continue;
            }
            try {
                $this->procurement->deleteQuote($department, $user, (string) $lineId, $quote->getId());
            } catch (\Throwable) {
            }
        }
    }

    /**
     * Offerte und Absprache bleiben dieselben Angaben: Anzahl, Einheit, Grösse, Preis, Notiz.
     *
     * @param array<string, mixed> $fields
     */
    public function applyQuoteToAgreement(Department $department, string $lineId, string $notes, array $fields): void
    {
        if (!preg_match('/anfrage:([A-Za-z0-9]{12})/', $notes, $match)) {
            return;
        }
        $inquiry = $this->entityManager->find(DepartmentGrossanlassInquiry::class, $match[1]);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            return;
        }

        $count = max(0, (int) ($fields['count'] ?? 0));
        $unit = strtolower(trim((string) ($fields['unit'] ?? ''))) === 'm' ? 'm' : 'Stk';
        $size = substr(trim((string) ($fields['size'] ?? '')), 0, 160);
        $note = substr(trim((string) ($fields['note'] ?? '')), 0, 400);
        $price = $this->formatAgreementPrice((string) ($fields['price'] ?? ''));

        $thread = $inquiry->getThread();
        for ($i = count($thread) - 1; $i >= 0; --$i) {
            $agreement = $thread[$i]['agreement'] ?? null;
            if (!is_array($agreement) || ($agreement['collaborate'] ?? null) !== true || !is_array($agreement['items'] ?? null)) {
                continue;
            }
            $hit = false;
            foreach ($agreement['items'] as $index => $item) {
                if (!is_array($item) || (string) ($item['id'] ?? '') !== $lineId) {
                    continue;
                }
                $item['count'] = $count;
                $item['unit'] = $unit;
                $item['size'] = $size;
                $item['price'] = $price;
                $item['note'] = $note;
                $item['yes'] = true;
                $item['kind'] = 'purchase';
                $item = array_merge($item, $this->sanitizeSchedule($fields));
                $agreement['items'][$index] = $item;
                $hit = true;
            }
            if (!$hit) {
                return;
            }
            $via = ($thread[$i]['via'] ?? '') === 'mail' ? 'mail' : 'phone';
            $thread[$i]['agreement'] = $agreement;
            $thread[$i]['text'] = $this->agreementText($agreement, $via);
            $thread[$i]['deal'] = $this->agreementDeal($agreement);
            $encoded = json_encode(array_values($thread));
            if (!is_string($encoded)) {
                return;
            }
            /** @var list<array<string, mixed>> $copy */
            $copy = json_decode($encoded, true);
            $inquiry->setThread($copy);
            $this->entityManager->flush();

            return;
        }
    }

    private function formatAgreementPrice(string $raw): string
    {
        $clean = str_replace(["'", '’', ' '], '', trim($raw));
        if ($clean === '' || !is_numeric(str_replace(',', '.', $clean))) {
            return substr(trim($raw), 0, 40);
        }
        $amount = (float) str_replace(',', '.', $clean);
        $formatted = number_format($amount, 2, '.', '');
        if (str_ends_with($formatted, '.00')) {
            $formatted = substr($formatted, 0, -3);
        }

        return $formatted;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{delivery_at: string, inbound_mode: string, return_needed: bool, return_at: string, lead_days: int|null}
     */
    private function sanitizeSchedule(array $row): array
    {
        $delivery = substr(trim((string) ($row['delivery_at'] ?? '')), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $delivery)) {
            $delivery = '';
        }
        $mode = (string) ($row['inbound_mode'] ?? '');
        if (!in_array($mode, ['pickup', 'delivery'], true)) {
            $mode = '';
        }
        $returnNeeded = filter_var($row['return_needed'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $returnAt = substr(trim((string) ($row['return_at'] ?? '')), 0, 10);
        if (!$returnNeeded || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnAt)) {
            $returnAt = '';
        }
        $leadRaw = $row['lead_days'] ?? null;
        $lead = ($leadRaw === null || $leadRaw === '') ? null : max(0, (int) $leadRaw);

        return [
            'delivery_at' => $delivery,
            'inbound_mode' => $mode,
            'return_needed' => $returnNeeded,
            'return_at' => $returnAt,
            'lead_days' => $lead,
        ];
    }

    /**
     * Kauf bleibt beim Partner. Zurückbringen gilt nur für Leih und Miete.
     *
     * @param array<string, mixed> $row
     *
     * @return array{delivery_at: string, inbound_mode: string, return_needed: bool, return_at: string, lead_days: int|null}
     */
    private function scheduleForKind(string $kind, array $row): array
    {
        $schedule = $this->sanitizeSchedule($row);
        if ($kind === 'purchase') {
            $schedule['return_needed'] = false;
            $schedule['return_at'] = '';
        }

        return $schedule;
    }

    private function quoteDateTime(string $day): ?string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
            return null;
        }

        return $day.'T12:00:00';
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return list<string>
     */
    private function scheduleBits(array $item): array
    {
        $bits = [];
        $delivery = trim((string) ($item['delivery_at'] ?? ''));
        if ($delivery !== '') {
            $bits[] = 'auf Platz '.$delivery;
        }
        $mode = (string) ($item['inbound_mode'] ?? '');
        if ($mode === 'pickup') {
            $bits[] = 'wir holen ab';
        } elseif ($mode === 'delivery') {
            $bits[] = 'Firma bringt es';
        }
        if (($item['return_needed'] ?? false) === true) {
            $returnAt = trim((string) ($item['return_at'] ?? ''));
            $bits[] = $returnAt !== '' ? 'zurück '.$returnAt : 'zurückbringen';
        }
        $lead = $item['lead_days'] ?? null;
        if ($lead !== null && $lead !== '' && (int) $lead > 0) {
            $bits[] = (int) $lead.' Tage Lieferzeit';
        }

        return $bits;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function purchaseQuoteNotes(string $source, string $marker, array $item): string
    {
        $bits = [];
        $count = (int) ($item['count'] ?? $item['quantity'] ?? 0);
        $unit = (string) ($item['unit'] ?? 'Stk');
        if ($count > 0) {
            $bits[] = $count.' '.$unit;
        }
        $size = trim((string) ($item['size'] ?? ''));
        if ($size !== '') {
            $bits[] = 'Grösse '.$size;
        }
        $lines = [$source];
        if ($bits !== []) {
            $lines[] = implode(' · ', $bits);
        }
        $lines[] = $marker;

        return implode("\n", $lines);
    }

    private function parseLooseChf(string $raw): float
    {
        $clean = str_replace(["'", '’', ' '], '', $raw);
        if (!preg_match('/\d+(?:[.,]\d+)?/', $clean, $match)) {
            return 0.0;
        }

        return max(0, (float) str_replace(',', '.', $match[0]));
    }

    /**
     * @return array{collaborate: bool|null, reason: string, items: list<array<string, mixed>>}|null
     */
    private function sanitizeAgreement(mixed $raw): ?array
    {
        if (!is_array($raw) || !array_key_exists('collaborate', $raw)) {
            return null;
        }
        $collaborate = $raw['collaborate'];
        if ($collaborate !== true && $collaborate !== false) {
            $collaborate = null;
        }
        $items = [];
        if ($collaborate === true) {
            foreach (array_slice((array) ($raw['items'] ?? []), 0, 40) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $kind = (string) ($row['kind'] ?? '');
                if (!in_array($kind, ['loan', 'rental', 'purchase'], true)) {
                    $kind = '';
                }
                $yes = $row['yes'] ?? null;
                if ($yes !== true && $yes !== false) {
                    $yes = null;
                }
                $unit = strtolower(trim((string) ($row['unit'] ?? ''))) === 'm' ? 'm' : 'Stk';
                $items[] = [
                    'id' => substr((string) ($row['id'] ?? ''), 0, 64),
                    'label' => substr(trim((string) ($row['label'] ?? '')), 0, 180),
                    'quantity' => max(0, (int) ($row['quantity'] ?? 0)),
                    'category_name' => substr(trim((string) ($row['category_name'] ?? '')), 0, 180),
                    'yes' => $yes,
                    'count' => max(0, (int) ($row['count'] ?? $row['quantity'] ?? 0)),
                    'unit' => $unit,
                    'period' => substr(trim((string) ($row['period'] ?? '')), 0, 180),
                    'size' => substr(trim((string) ($row['size'] ?? '')), 0, 160),
                    'price' => substr(trim((string) ($row['price'] ?? '')), 0, 40),
                    'kind' => $kind,
                    'note' => substr(trim((string) ($row['note'] ?? '')), 0, 400),
                    ...$this->scheduleForKind($kind, $row),
                ];
            }
        }

        return [
            'collaborate' => $collaborate,
            'reason' => $collaborate === false ? substr(trim((string) ($raw['reason'] ?? '')), 0, 400) : '',
            'items' => $items,
        ];
    }

    /**
     * @param array{collaborate: bool|null, reason: string, items: list<array<string, mixed>>} $agreement
     */
    private function agreementDeal(array $agreement): string
    {
        if ($agreement['collaborate'] === false) {
            return 'no';
        }
        if ($agreement['collaborate'] !== true) {
            return 'open';
        }
        $kinds = [];
        foreach ($agreement['items'] as $item) {
            if (($item['yes'] ?? null) === true && ($item['kind'] ?? '') !== '') {
                $kinds[] = $item['kind'];
            }
        }
        if ($kinds !== [] && count(array_unique($kinds)) === 1) {
            return (string) $kinds[0];
        }

        return 'open';
    }

    /**
     * @param array{collaborate: bool|null, reason: string, items: list<array<string, mixed>>} $agreement
     */
    private function agreementText(array $agreement, string $via): string
    {
        if ($agreement['collaborate'] === false) {
            $reason = trim($agreement['reason']);
            $line = 'Zusammenarbeit: Nein';

            return $reason !== '' ? $line."\n".$reason : $line;
        }
        if ($agreement['collaborate'] !== true) {
            return $via === 'phone' ? 'Anruf festgehalten.' : 'Mail festgehalten.';
        }
        $kinds = ['loan' => 'Leih', 'rental' => 'Miete', 'purchase' => 'Kauf'];
        $lines = ['Zusammenarbeit: Ja'];
        foreach ($agreement['items'] as $item) {
            $count = (int) ($item['count'] ?? $item['quantity'] ?? 0);
            $unit = (string) ($item['unit'] ?? 'Stk');
            $name = trim(($count > 0 ? $count.' '.$unit.' ' : '').(string) ($item['label'] ?? ''));
            if (($item['yes'] ?? null) === true) {
                $bits = [];
                $kind = (string) ($item['kind'] ?? '');
                if ($kind !== '' && isset($kinds[$kind])) {
                    $bits[] = $kinds[$kind];
                }
                $price = trim((string) ($item['price'] ?? ''));
                if ($price !== '') {
                    $bits[] = $price.' CHF';
                }
                foreach (['period', 'size', 'note'] as $field) {
                    $value = trim((string) ($item[$field] ?? ''));
                    if ($value !== '') {
                        $bits[] = $value;
                    }
                }
                $bits = array_merge($bits, $this->scheduleBits($item));
                $lines[] = $name.': Ja'.($bits !== [] ? ' — '.implode(', ', $bits) : '');
            } elseif (($item['yes'] ?? null) === false) {
                $lines[] = $name.': Nein';
            } else {
                $lines[] = $name.': offen';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    public function recordReply(Department $department, User $user, string $inquiryId, array $data): array
    {
        $this->assertMailbox($department, $user);
        $inquiry = $this->find($department, $inquiryId);
        $text = trim((string) ($data['text'] ?? 'Antwort der Firma erfasst.'));
        $inquiry->appendThread(['who' => 'firm', 'text' => $text]);
        if ($inquiry->getStatus() === DepartmentGrossanlassInquiry::STATUS_GESENDET
            || $inquiry->getStatus() === DepartmentGrossanlassInquiry::STATUS_ENTWURF
            || $inquiry->getStatus() === DepartmentGrossanlassInquiry::STATUS_VORSCHLAG
        ) {
            $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ANTWORT);
        }
        $this->entityManager->flush();

        return $this->serialize($inquiry);
    }

    /**
     * Übernimmt offene Firmenvorschläge aus company_tip-Runden.
     *
     * @return list<array<string, mixed>>
     */
    public function importTips(Department $department, User $user): array
    {
        $this->assertTake($department, $user);

        return $this->collector->importPendingTips($department, $user);
    }

    /**
     * @return array{created: list<array<string, mixed>>, skipped: int, errors: list<array{line: int, message: string}>}
     */
    public function importCsv(Department $department, User $user, string $csv): array
    {
        $this->assertTake($department, $user);
        $parsed = GrossanlassInquiryCsv::parse($csv);
        $existingEmails = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()]) as $row) {
            if (!$row instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            $email = $row->getEmail();
            if ($email !== '') {
                $existingEmails[$email] = true;
            }
        }
        $created = [];
        $skipped = 0;
        $errors = [];
        foreach ($parsed as $row) {
            $email = $row['email'];
            if ($email !== '' && isset($existingEmails[$email])) {
                ++$skipped;
                continue;
            }
            try {
                $inquiry = $this->newInquiry($department);
                $this->applyFields($inquiry, [
                    'name' => $row['name'],
                    'email' => $email,
                    'place' => $row['place'],
                    'website' => $row['website'],
                    'offering' => $row['offering'],
                    'notes' => $row['notes'],
                    ...($row['contact_first_name'] !== '' || $row['contact_last_name'] !== ''
                        ? [
                            'contact_first_name' => $row['contact_first_name'],
                            'contact_last_name' => $row['contact_last_name'],
                        ]
                        : ['contact_name' => $row['contact_name']]),
                    'contact_salutation' => $row['contact_salutation'],
                    'phone' => $row['phone'],
                    'category_ids' => $this->mapCategoryTokens($department, $row['categories']),
                ], true, false);
                $this->entityManager->persist($inquiry);
                if ($email !== '') {
                    $existingEmails[$email] = true;
                }
                $created[] = $inquiry;
            } catch (\InvalidArgumentException $e) {
                $errors[] = ['line' => $row['line'], 'message' => $e->getMessage()];
            }
        }
        $this->entityManager->flush();

        return [
            'created' => array_map(fn (DepartmentGrossanlassInquiry $row) => $this->serialize($row), $created),
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Fehlende Orte geocoden (Wellen, nicht alle 750 in einem Request).
     *
     * @return array{updated: list<array<string, mixed>>, geocoded: int, remaining: int}
     */
    public function geocodeMissing(Department $department, User $user, int $limit = 50): array
    {
        $this->assertMailbox($department, $user);
        $limit = max(1, min(80, $limit));
        $rows = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()], ['createdAt' => 'DESC']);
        $updated = [];
        $attempted = 0;
        $stillMissing = 0;
        foreach ($rows as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            if ($inquiry->hasCoordinates() || $inquiry->getPlace() === '') {
                continue;
            }
            if ($attempted >= $limit) {
                ++$stillMissing;
                continue;
            }
            ++$attempted;
            $this->applyPlaceCoords($inquiry, true);
            if ($inquiry->hasCoordinates()) {
                $updated[] = $this->serialize($inquiry);
            } else {
                ++$stillMissing;
            }
        }
        $this->entityManager->flush();

        return [
            'updated' => $updated,
            'geocoded' => count($updated),
            'remaining' => $stillMissing,
        ];
    }

    /**
     * Öffentliche Kontaktdaten vorschlagen (Webseite, E-Mail, Telefon).
     * Übernehmen bleibt in der UI — hier wird nichts gespeichert.
     *
     * @param array<string, mixed> $data
     * @return array{
     *   query: string,
     *   search_url: string,
     *   website: string|null,
     *   emails: list<array{value: string, source: string}>,
     *   phones: list<array{value: string, source: string}>
     * }
     */
    public function webLookup(Department $department, User $user, array $data): array
    {
        $this->assertMailbox($department, $user);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Firmenname fehlt');
        }

        return $this->contactLookup->lookup(
            $name,
            (string) ($data['place'] ?? ''),
            (string) ($data['website'] ?? ''),
        );
    }

    /**
     * @param list<string> $tokens
     * @return list<string>
     */
    private function mapCategoryTokens(Department $department, array $tokens): array
    {
        $byId = [];
        $byName = [];
        $rows = $this->entityManager->getRepository(ActivityGrossanlassProcurementCategory::class)
            ->findBy(['departmentId' => $department->getId()]);
        foreach ($rows as $row) {
            if (!$row instanceof ActivityGrossanlassProcurementCategory) {
                continue;
            }
            $byId[$row->getId()] = $row->getId();
            $byName[mb_strtolower($row->getName(), 'UTF-8')] = $row->getId();
        }
        $ids = [];
        foreach ($tokens as $token) {
            $value = trim($token);
            if ($value === '') {
                continue;
            }
            if (isset($byId[$value])) {
                $ids[] = $byId[$value];
                continue;
            }
            $ids[] = $byName[mb_strtolower($value, 'UTF-8')] ?? $value;
        }

        return array_values(array_unique($ids));
    }

    /**
     * Lieferant einer Offerte ist dieselbe Firma wie in den Anfragen.
     * Der Bereich der Bedarfsposition hängt an der Firma, damit die Wünsche dort zuordenbar sind.
     */
    private function ensureInquiriesFromQuotes(Department $department): void
    {
        $quotes = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)
            ->createQueryBuilder('q')
            ->innerJoin('q.procurementLine', 'l')
            ->addSelect('l')
            ->where('l.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->getQuery()
            ->getResult();

        /** @var array<string, DepartmentGrossanlassInquiry> $byName */
        $byName = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->findBy([
            'departmentId' => $department->getId(),
        ]) as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            $byName[mb_strtolower(trim($inquiry->getName()))] = $inquiry;
        }

        $changed = false;
        foreach ($quotes as $quote) {
            if (!$quote instanceof ActivityGrossanlassProcurementQuote) {
                continue;
            }
            $line = $quote->getProcurementLine();
            if (!$line instanceof ActivityGrossanlassProcurementLine || $line->getDepartmentId() !== $department->getId()) {
                continue;
            }
            $name = trim($quote->getSupplier());
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            $inquiry = $byName[$key] ?? null;
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                $inquiry = $this->newInquiry($department);
                $inquiry->setName($name);
                $inquiry->setStatus(DepartmentGrossanlassInquiry::STATUS_ENTWURF);
                $inquiry->appendThread([
                    'who' => 'ok',
                    'text' => 'Aus der Offerte zu «' . $line->getLabel() . '» übernommen.',
                ]);
                $this->entityManager->persist($inquiry);
                $byName[$key] = $inquiry;
                $changed = true;
            }
            $categoryId = $line->getCategoryId();
            if ($categoryId !== null && $categoryId !== '' && !in_array($categoryId, $inquiry->getCategoryIds(), true)) {
                $ids = $inquiry->getCategoryIds();
                $ids[] = $categoryId;
                $inquiry->setCategoryIds(array_values(array_unique($ids)));
                $changed = true;
            }
        }

        if ($changed) {
            $this->entityManager->flush();
        }
    }

    private function newInquiry(Department $department): DepartmentGrossanlassInquiry
    {
        $inquiry = new DepartmentGrossanlassInquiry();
        $inquiry->setDepartment($department);

        return $inquiry;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyFields(DepartmentGrossanlassInquiry $inquiry, array $data, bool $creating, bool $geocodePlace = true): void
    {
        if ($creating || array_key_exists('name', $data)) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '') {
                throw new \InvalidArgumentException('Name ist erforderlich');
            }
            $inquiry->setName($name);
        }
        if (array_key_exists('email', $data) || $creating) {
            $email = strtolower(trim((string) ($data['email'] ?? '')));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('Ungültige E-Mail-Adresse');
            }
            $inquiry->setEmail($email);
        }
        if (array_key_exists('place', $data) || $creating) {
            $place = trim((string) ($data['place'] ?? ''));
            $placeChanged = $creating || $place !== $inquiry->getPlace();
            $inquiry->setPlace($place);
            $hasExplicit = array_key_exists('latitude', $data) || array_key_exists('longitude', $data);
            if ($hasExplicit) {
                $lat = $data['latitude'] ?? null;
                $lng = $data['longitude'] ?? null;
                $inquiry->setLatitude(is_numeric($lat) ? (float) $lat : null);
                $inquiry->setLongitude(is_numeric($lng) ? (float) $lng : null);
            } elseif ($placeChanged && $geocodePlace) {
                $this->applyPlaceCoords($inquiry, true);
            }
        }
        if (!(array_key_exists('place', $data) || $creating) && (array_key_exists('latitude', $data) || array_key_exists('longitude', $data))) {
            $lat = $data['latitude'] ?? $inquiry->getLatitude();
            $lng = $data['longitude'] ?? $inquiry->getLongitude();
            $inquiry->setLatitude(is_numeric($lat) ? (float) $lat : null);
            $inquiry->setLongitude(is_numeric($lng) ? (float) $lng : null);
        }
        if (array_key_exists('website', $data) || $creating) {
            $inquiry->setWebsite(mb_substr(trim((string) ($data['website'] ?? '')), 0, 500));
        }
        if (array_key_exists('offering', $data) || $creating) {
            $inquiry->setOffering(trim((string) ($data['offering'] ?? '')));
        }
        if (array_key_exists('notes', $data) || $creating) {
            $inquiry->setNotes(trim((string) ($data['notes'] ?? '')));
        }
        if (array_key_exists('contact_first_name', $data) || array_key_exists('contact_last_name', $data)) {
            if (array_key_exists('contact_first_name', $data) || $creating) {
                $inquiry->setContactFirstName(trim((string) ($data['contact_first_name'] ?? '')));
            }
            if (array_key_exists('contact_last_name', $data) || $creating) {
                $inquiry->setContactLastName(trim((string) ($data['contact_last_name'] ?? '')));
            }
        } elseif (array_key_exists('contact_name', $data) || $creating) {
            $inquiry->setContactName(trim((string) ($data['contact_name'] ?? '')));
        }
        if (array_key_exists('contact_salutation', $data) || $creating) {
            $inquiry->setContactSalutation(trim((string) ($data['contact_salutation'] ?? '')));
        }
        if (array_key_exists('phone', $data) || $creating) {
            $inquiry->setPhone(mb_substr(trim((string) ($data['phone'] ?? '')), 0, 64));
        }
        if (array_key_exists('category_ids', $data) || $creating) {
            $raw = $data['category_ids'] ?? [];
            if (is_string($raw)) {
                $raw = preg_split('/[,;]+/', $raw) ?: [];
            }
            $ids = [];
            if (is_array($raw)) {
                foreach ($raw as $item) {
                    $value = trim((string) $item);
                    if ($value !== '') {
                        $ids[] = $value;
                    }
                }
            }
            $inquiry->setCategoryIds($ids);
        }
        if (array_key_exists('line_ids', $data)) {
            $rawLines = $data['line_ids'];
            $lineIds = [];
            if (is_array($rawLines)) {
                foreach ($rawLines as $item) {
                    $value = trim((string) $item);
                    if ($value !== '') {
                        $lineIds[] = $value;
                    }
                }
            }
            $inquiry->setLineIds($lineIds);
        }
        if (array_key_exists('status', $data)) {
            $status = (string) $data['status'];
            if (!in_array($status, DepartmentGrossanlassInquiry::STATUSES, true)) {
                throw new \InvalidArgumentException('Ungültiger Status');
            }
            $inquiry->setStatus($status);
        }
    }

    private function find(Department $department, string $inquiryId): DepartmentGrossanlassInquiry
    {
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Anfrage nicht gefunden');
        }

        return $inquiry;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(DepartmentGrossanlassInquiry $inquiry): array
    {
        return [
            'id' => $inquiry->getId(),
            'reference' => $this->merge->displayReference($inquiry->getDepartment(), $inquiry->getId()),
            'name' => $inquiry->getName(),
            'email' => $inquiry->getEmail(),
            'place' => $inquiry->getPlace(),
            'latitude' => $inquiry->getLatitude(),
            'longitude' => $inquiry->getLongitude(),
            'website' => $inquiry->getWebsite(),
            'offering' => $inquiry->getOffering(),
            'notes' => $inquiry->getNotes(),
            ...$inquiry->serializeContact(),
            'phone' => $inquiry->getPhone(),
            'category_ids' => $inquiry->getCategoryIds(),
            'line_ids' => $inquiry->getLineIds(),
            'asked_via' => $inquiry->getAskedVia() ?? $this->inferAskedVia($inquiry),
            'asked_at' => ($inquiry->getAskedAt() ?? $this->inferAskedAt($inquiry))?->format(\DateTimeInterface::ATOM),
            'asked_lines' => $inquiry->getAskedLines(),
            'status' => $inquiry->getStatus(),
            'tip_from' => $inquiry->getTipFrom(),
            'tip_wish_id' => $inquiry->getTipWishId(),
            'tip_submitted_by' => $inquiry->serializeTipSubmitter(),
            'thread' => $inquiry->getThread(),
            'gmail_draft_id' => $inquiry->getGmailDraftId(),
            'gmail_thread_id' => $inquiry->getGmailThreadId(),
            'gmail_message_id' => $inquiry->getGmailMessageId(),
            'gmail_open_url' => $this->gmailOpenUrl($inquiry),
            'created_at' => $inquiry->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $inquiry->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return list<array{id: string, label: string, quantity: int}>
     */
    private function snapshotAskedLines(DepartmentGrossanlassInquiry $inquiry): array
    {
        $ids = $inquiry->getLineIds();
        if ($ids === []) {
            return [];
        }
        $rows = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->findBy(['id' => $ids]);
        $byId = [];
        foreach ($rows as $row) {
            if (!$row instanceof ActivityGrossanlassProcurementLine || $row->getDepartmentId() !== $inquiry->getDepartmentId()) {
                continue;
            }
            $byId[$row->getId()] = [
                'id' => $row->getId(),
                'label' => $row->getLabel(),
                'quantity' => $row->getQuantity(),
            ];
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }

        return $out;
    }

    private function inferAskedVia(DepartmentGrossanlassInquiry $inquiry): ?string
    {
        if (in_array($inquiry->getStatus(), [
            DepartmentGrossanlassInquiry::STATUS_ENTWURF,
            DepartmentGrossanlassInquiry::STATUS_VORSCHLAG,
        ], true)) {
            return null;
        }
        foreach ($inquiry->getThread() as $entry) {
            $text = (string) ($entry['text'] ?? '');
            if (str_contains($text, 'Im Postfach')) {
                return 'mailbox';
            }
            if (str_contains($text, 'Anruf') || str_contains($text, 'Manuell')) {
                return 'phone';
            }
            if (str_contains($text, 'Mail') || str_contains($text, 'gesendet')) {
                return 'mail';
            }
        }
        if ($inquiry->getGmailThreadId() || $inquiry->getGmailMessageId()) {
            return 'mailbox';
        }

        return null;
    }

    private function inferAskedAt(DepartmentGrossanlassInquiry $inquiry): ?\DateTime
    {
        if (in_array($inquiry->getStatus(), [
            DepartmentGrossanlassInquiry::STATUS_ENTWURF,
            DepartmentGrossanlassInquiry::STATUS_VORSCHLAG,
        ], true)) {
            return null;
        }
        foreach ($inquiry->getThread() as $entry) {
            $at = (string) ($entry['at'] ?? '');
            if ($at === '') {
                continue;
            }
            try {
                return new \DateTime($at);
            } catch (\Exception) {
                continue;
            }
        }

        return null;
    }

    private function gmailOpenUrl(DepartmentGrossanlassInquiry $inquiry): ?string
    {
        $account = $this->entityManager->getRepository(DepartmentGrossanlassGmailAccount::class)
            ->findOneBy(['departmentId' => $inquiry->getDepartmentId(), 'userId' => $inquiry->getMailboxUserId()])
            ?? $this->entityManager->getRepository(DepartmentGrossanlassGmailAccount::class)->findOneBy(['departmentId' => $inquiry->getDepartmentId()]);
        $providerId = $account instanceof DepartmentGrossanlassGmailAccount ? $account->getProvider() : 'gmail';

        return $this->mailboxes->get($providerId)->openUrl(
            $inquiry->getGmailThreadId(),
            $inquiry->getGmailMessageId() ?: $inquiry->getGmailDraftId(),
        );
    }

    private function assertMailbox(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canWorkMailbox($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Anfragen');
        }
    }

    private function assertTake(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canTakeInquiry($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung, Anfragen zu nehmen');
        }
    }

    private function assertSend(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canSendMail($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung zum Senden');
        }
    }

    private function applyPlaceCoords(DepartmentGrossanlassInquiry $inquiry, bool $overwrite): void
    {
        if (!$overwrite && $inquiry->hasCoordinates()) {
            return;
        }
        $coords = $this->geocoder->geocode($inquiry->getPlace());
        $inquiry->setLatitude($coords['lat'] ?? null);
        $inquiry->setLongitude($coords['lng'] ?? null);
    }
}
