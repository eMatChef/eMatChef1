<?php

declare(strict_types=1);

namespace App\Service\Log;

use App\Entity\Activity;
use App\Entity\Department;
use App\Entity\Log\AbstractLogEntry;
use App\Entity\LogDepActivity;
use App\Entity\LogDepMaterial;
use App\Entity\LogDepMember;
use App\Entity\LogDepWorkshop;
use App\Entity\LogSystemSecurity;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\AuditLogger;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Schreibt und liest das gemeinsame Protokoll (`log_*`-Tabellen, knowledge/02_core/11_Protokoll-und-Verlauf.md).
 * Setzt Actor, Department, Organisation, Zeit und Request-ID selbst; persistiert nur, der Aufrufer flusht.
 */
class LogService
{
    private const REQUEST_ATTRIBUTE = '_log_request_id';

    /** Gelesene Tabellen je Objekttyp der API: Material und Charge erscheinen über `related` auch in Aktivität und Werkstatt. */
    public const SUBJECT_TABLES = [
        'material' => ['log_dep_material', 'log_dep_activity', 'log_dep_workshop'],
        'batch' => ['log_dep_material', 'log_dep_activity', 'log_dep_workshop'],
        'activity' => ['log_dep_activity'],
        'workshop_ticket' => ['log_dep_workshop'],
        'member' => ['log_dep_member'],
        'group' => ['log_dep_member'],
        'rack' => ['log_dep_member'],
        'address' => ['log_dep_member'],
    ];

    /** Bereiche der View `log_all` */
    public const AREAS = ['material', 'activity', 'workshop', 'member', 'mail', 'security'];

    private const COLUMNS = 'id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, department_id, related, changes, note';

    /** Request-ID ausserhalb einer HTTP-Anfrage (Command, Worker): eine je Prozess. */
    private ?string $processRequestId = null;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ?Security $security = null,
        private ?RequestStack $requestStack = null,
    ) {
    }

    /**
     * Eintrag im Materialverlauf; Hauptobjekt ist das Material, Chargen u. a. gehören in `$related`.
     *
     * @param array<string, mixed> $changes
     * @param list<array{type: string, id: string}> $related
     */
    public function material(MaterialItem $material, string $action, array $changes = [], array $related = [], ?string $note = null, ?User $actor = null): LogDepMaterial
    {
        $entry = new LogDepMaterial($action, 'material', (string) $material->getId(), $related, AuditLogger::redact($action, $changes), $note);
        $this->complete($entry, $material->getDepartmentId(), $actor);

        return $entry;
    }

    /**
     * Eintrag im Verlauf der Aktivität; Materialien und Chargen aus `$changes` kommen automatisch in `related`.
     *
     * @param array<string, mixed> $changes
     */
    public function activity(Activity $activity, string $action, array $changes = [], ?string $note = null, ?User $actor = null, array $related = []): LogDepActivity
    {
        $entry = new LogDepActivity($action, 'activity', (string) $activity->getId(), self::unique([...$related, ...self::materialRefs($changes)]), AuditLogger::redact($action, $changes), $note);
        $this->complete($entry, $activity->getDepartmentId(), $actor);

        return $entry;
    }

    /**
     * Eintrag im Verlauf des Werkstatt-Tickets; `related` enthält Material, Charge und Aktivität des Tickets sowie
     * Materialien und Chargen aus `$changes` (verbrauchte Ersatzteile, Abschreibung), dazu Kombos mit diesem Teil bzw. die Teile der Kombo.
     *
     * @param array<string, mixed> $changes
     */
    public function workshop(WorkshopTicket $ticket, string $action, array $changes = [], ?string $note = null, ?User $actor = null): LogDepWorkshop
    {
        $related = [['type' => 'material', 'id' => (string) $ticket->getMaterialItem()->getId()]];
        if ($ticket->getMaterialBatch() !== null) {
            $related[] = ['type' => 'batch', 'id' => (string) $ticket->getMaterialBatch()->getId()];
        }
        if ($ticket->getActivity() !== null) {
            $related[] = ['type' => 'activity', 'id' => (string) $ticket->getActivity()->getId()];
        }
        $entry = new LogDepWorkshop($action, 'workshop_ticket', (string) $ticket->getId(), self::unique([...$related, ...$this->comboRefs($ticket), ...self::materialRefs($changes)]), AuditLogger::redact($action, $changes), $note);
        $this->complete($entry, $ticket->getDepartment()->getId(), $actor);

        return $entry;
    }

    /**
     * Eintrag im Verlauf des Departments (Mitglied, Gruppe, Lagerort, Einstellung, …). Betrifft er eine Person, erscheint er auch bei ihr.
     *
     * @param array<string, mixed> $changes
     * @param list<array{type: string, id: string}> $related
     */
    public function member(string $action, string $subjectType, string $subjectId, Department|string|null $department, array $changes = [], array $related = [], ?string $targetUserId = null, ?User $actor = null, ?string $note = null): LogDepMember
    {
        if ($targetUserId !== null && $subjectType !== 'member') {
            $related[] = ['type' => 'member', 'id' => $targetUserId];
        }
        $entry = new LogDepMember($action, $subjectType, $subjectId, $related, AuditLogger::redact($action, $changes), $note);
        $entry->setTargetUserId($targetUserId);
        $this->complete($entry, $department, $actor);

        return $entry;
    }

    /**
     * Eintrag im Sicherheitsprotokoll; IP und Browser setzt der {@see AuditLogger}.
     *
     * @param array<string, mixed> $changes
     */
    public function security(string $action, string $subjectType, string $subjectId, ?Department $department = null, array $changes = [], ?string $targetUserId = null, ?User $actor = null): LogSystemSecurity
    {
        $entry = new LogSystemSecurity($action, $subjectType, $subjectId, [], AuditLogger::redact($action, $changes));
        $entry->setTargetUserId($targetUserId);
        $this->complete($entry, $department, $actor);

        return $entry;
    }

    /**
     * Kombos, zu denen das Material des Tickets gehört, bzw. die Teile, wenn es selbst eine Kombo ist (Zusammensetzung beim Eintrag).
     * Ist einer Kombo eine bestimmte Charge zugewiesen, zählt nur diese; selbst mitgebrachte Teile zählen nicht.
     *
     * @return list<array{type: string, id: string}>
     */
    private function comboRefs(WorkshopTicket $ticket): array
    {
        $material = (string) $ticket->getMaterialItem()->getId();
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT parent_material_id, component_material_id, component_batch_id FROM material_combo_component
             WHERE component_source = 'stock' AND (parent_material_id = :material
                OR (component_material_id = :material AND (component_batch_id IS NULL OR component_batch_id = COALESCE(CAST(:batch AS VARCHAR), component_batch_id))))
             ORDER BY sort_order, id",
            ['material' => $material, 'batch' => $ticket->getMaterialBatch()?->getId()],
        );
        $refs = [];
        foreach ($rows as $row) {
            if ($row['parent_material_id'] !== $material) {
                $refs[] = ['type' => 'material', 'id' => (string) $row['parent_material_id']];
                continue;
            }
            $refs[] = ['type' => 'material', 'id' => (string) $row['component_material_id']];
            if ($row['component_batch_id'] !== null) {
                $refs[] = ['type' => 'batch', 'id' => (string) $row['component_batch_id']];
            }
        }

        return $refs;
    }

    /**
     * @param array<string, mixed> $changes
     * @return list<array{type: string, id: string}>
     */
    private static function materialRefs(array $changes): array
    {
        $refs = [];
        array_walk_recursive($changes, static function (mixed $value, int|string $key) use (&$refs): void {
            if (is_string($value) && $value !== '' && preg_match('/(?:^|_)(?:(material)_(?:item_)?|(batch)_)id$/', (string) $key, $m) === 1) {
                $refs[] = ['type' => $m[1] !== '' ? 'material' : 'batch', 'id' => $value];
            }
        });

        return $refs;
    }

    /**
     * @param list<array{type: string, id: string}> $refs
     * @return list<array{type: string, id: string}>
     */
    private static function unique(array $refs): array
    {
        return array_values(array_unique($refs, SORT_REGULAR));
    }

    /** Ohne `$actor` gilt der angemeldete Benutzer, sonst `system`; die Organisation folgt aus dem Department. */
    public function complete(AbstractLogEntry $entry, Department|string|null $department, ?User $actor = null, ?string $actorKind = null): void
    {
        $departmentId = $department instanceof Department ? $department->getId() : $department;
        if (is_string($department)) {
            $department = $this->entityManager->find(Department::class, $department);
        }
        $actor ??= $this->security?->getUser() instanceof User ? $this->security->getUser() : null;
        $entry->setActor($actor?->getId(), $actorKind ?? ($actor !== null ? AbstractLogEntry::ACTOR_USER : AbstractLogEntry::ACTOR_SYSTEM));
        $entry->setScope($department?->getOrganisationId(), $departmentId);
        $entry->setRequestId($this->requestId());
        $this->entityManager->persist($entry);
    }

    /**
     * Einträge, in denen das Objekt Hauptobjekt ist oder in `related` steht, neueste zuerst.
     * Keine Rechteprüfung am Objekt: das tut der Aufrufer. `$canSeeActivity` blendet fremde Einträge aus Aktivitäten aus,
     * die der Benutzer nicht sehen darf.
     *
     * @param (callable(string): bool)|null $canSeeActivity
     * @return array{items: list<array<string, mixed>>, names: object, next_cursor: ?string}
     */
    public function forSubject(string $type, string $id, string $departmentId, ?string $cursor, int $limit = 50, string $actionPrefix = '', ?callable $canSeeActivity = null): array
    {
        $tables = self::SUBJECT_TABLES[$type] ?? throw new \InvalidArgumentException('Unbekannter Objekttyp: ' . $type);
        $union = implode(' UNION ALL ', array_map(static fn (string $table): string => 'SELECT ' . self::COLUMNS . ' FROM ' . $table, $tables));
        $qb = $this->entityManager->getConnection()->createQueryBuilder()
            ->select('l.*')
            ->from('(' . $union . ')', 'l')
            // related @> nur mit Department-Filter, damit der Department-Index greift
            ->where('(l.subject_type = :type AND l.subject_id = :id) OR (l.department_id = :dep AND l.related @> CAST(:rel AS jsonb))')
            ->setParameter('type', $type)
            ->setParameter('id', $id)
            ->setParameter('dep', $departmentId)
            ->setParameter('rel', json_encode([['type' => $type, 'id' => $id]], JSON_THROW_ON_ERROR))
            ->orderBy('l.occurred_at', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit + 1);

        if ($type === 'member') {
            // Eine Person kann in mehreren Departments sein: nur Einträge dieses Departments
            $qb->andWhere('l.department_id = :dep');
        }
        if ($actionPrefix !== '') {
            $qb->andWhere('starts_with(l.action, :prefix)')->setParameter('prefix', $actionPrefix);
        }

        return $this->page($qb, $cursor, $limit, $canSeeActivity === null ? null : static fn (array $r): bool => $r['subject_type'] !== 'activity' || $r['subject_id'] === $id || $canSeeActivity($r['subject_id']));
    }

    /**
     * Protokoll über alle Bereiche, neueste zuerst: entweder eines Departments oder einer Person (`userId`: eigene Aktionen und
     * was sie betrifft). Keine Rechteprüfung: das tut der Aufrufer. Im Department fehlen Anmeldungen und persönliche Mails
     * (Sicherheit, Konto) der Mitglieder; die sieht nur die Person selbst. Ebenso fehlen die Arbeitsschritte des Etikettenservice
     * mit den Namen seiner Mitarbeitenden; Bestellung und Lieferung stehen als `batch.label_*` am Material.
     *
     * @param array{departmentId?: string, userId?: string, area?: string, actorId?: string, action?: string, from?: ?\DateTimeImmutable, to?: ?\DateTimeImmutable} $filter `to` ausschliesslich
     * @return array{items: list<array<string, mixed>>, names: object, next_cursor: ?string}
     */
    public function overview(array $filter, ?string $cursor, int $limit = 50): array
    {
        $qb = $this->entityManager->getConnection()->createQueryBuilder()
            ->select('l.area, ' . preg_replace('/(\w+)/', 'l.$1', self::COLUMNS))
            ->from('log_all', 'l')
            ->orderBy('l.occurred_at', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit + 1);

        if (isset($filter['departmentId'])) {
            $qb->where("l.department_id = :dep AND l.area <> 'security' AND l.subject_type NOT IN ('label_order', 'public_code_block', 'label_service') AND NOT (l.area = 'mail' AND l.changes->>'mail_kind' ~ '^(security|auth)\\.')")
                ->setParameter('dep', $filter['departmentId']);
        } elseif (isset($filter['userId'])) {
            // target_user_id ist nur in diesen Bereichen gesetzt und mit Index versehen
            $qb->where("l.actor_user_id = :me OR (l.area IN ('member', 'security', 'mail') AND l.target_user_id = :me)")->setParameter('me', $filter['userId']);
        } else {
            throw new \InvalidArgumentException('departmentId oder userId fehlt');
        }
        if (($filter['area'] ?? '') !== '') {
            $qb->andWhere('l.area = :area')->setParameter('area', $filter['area']);
        }
        if (($filter['actorId'] ?? '') !== '') {
            $qb->andWhere('l.actor_user_id = :actor')->setParameter('actor', $filter['actorId']);
        }
        if (($filter['action'] ?? '') !== '') {
            $qb->andWhere('l.action = :action')->setParameter('action', $filter['action']);
        }
        foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
            if (isset($filter[$key])) {
                $qb->andWhere("l.occurred_at $operator :$key")->setParameter($key, $filter[$key]->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
            }
        }

        return $this->page($qb, $cursor, $limit);
    }

    /**
     * @param (callable(array<string, mixed>): bool)|null $visible
     * @return array{items: list<array<string, mixed>>, names: object, next_cursor: ?string}
     */
    private function page(QueryBuilder $qb, ?string $cursor, int $limit, ?callable $visible = null): array
    {
        $next = $cursor;
        do {
            if ($next !== null && $next !== '') {
                [$at, $cursorId] = self::decodeCursor($next);
                $qb->andWhere('(l.occurred_at, l.id) < (:cAt, :cId)')->setParameter('cAt', $at)->setParameter('cId', $cursorId);
            }
            $rows = $qb->executeQuery()->fetchAllAssociative();
            $next = null;
            if (count($rows) > $limit) {
                $rows = array_slice($rows, 0, $limit);
                $last = $rows[$limit - 1];
                $next = base64_encode($last['occurred_at'] . '|' . $last['id']);
            }
            if ($visible !== null) {
                $rows = array_values(array_filter($rows, $visible));
            }
        } while ($rows === [] && $next !== null); // Seite nur aus ausgeblendeten Einträgen: weiterblättern

        $names = $this->actorNames(array_values(array_unique(array_filter(array_column($rows, 'actor_user_id')))));
        $items = array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'occurred_at' => (new \DateTimeImmutable($r['occurred_at'], new \DateTimeZone('UTC')))->format('c'),
            'actor' => $r['actor_user_id'] !== null ? ['id' => $r['actor_user_id'], 'name' => $names[$r['actor_user_id']] ?? null] : null,
            'actor_kind' => $r['actor_kind'],
            'action' => $r['action'],
            'subject' => ['type' => $r['subject_type'], 'id' => $r['subject_id']],
            'related' => json_decode((string) $r['related'], true) ?: [],
            // Rohdaten der Sicherheitsereignisse zeigt nur das Sicherheitsprotokoll, geprüft und gekürzt (SecurityActivityService)
            'changes' => ($r['area'] ?? '') === 'security' ? (object) [] : (json_decode((string) $r['changes'], true) ?: (object) []),
            'note' => $r['note'],
        ] + (isset($r['area']) ? ['area' => $r['area'], 'department_id' => $r['department_id']] : []), $rows);

        return ['items' => $items, 'names' => (object) $this->names($items), 'next_cursor' => $next];
    }

    /** Heutige Namen zu IDs in den Änderungen: Endung des Feldnamens => SQL; `subject:` gilt für das Hauptobjekt. */
    private const NAME_QUERIES = [
        'rack_id' => 'SELECT id, name FROM storage_rack WHERE id IN (?)',
        'slot_id' => 'SELECT id, name FROM storage_slot WHERE id IN (?)',
        'batch_id' => 'SELECT b.id, m.name FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE b.id IN (?)',
        'material_item_id' => 'SELECT id, name FROM material_item WHERE id IN (?)',
        'user_id' => "SELECT u.id, TRIM(COALESCE(p.first_name, '') || ' ' || COALESCE(p.last_name, '')) FROM \"user\" u JOIN profile p ON p.id = u.profile_id WHERE u.id IN (?)",
        'group_id' => 'SELECT id, name FROM "group" WHERE id IN (?)',
        'department_id' => 'SELECT id, name FROM department WHERE id IN (?)',
        'address_id' => 'SELECT id, name FROM address WHERE id IN (?) AND name IS NOT NULL',
        'supplier_company_id' => 'SELECT id, name FROM supplier_company WHERE id IN (?)',
        'repair_order_id' => "SELECT id, to_char(created_at, 'DD.MM.YYYY') FROM repair_order WHERE id IN (?)",
        'subject:activity' => 'SELECT id, name FROM activity WHERE id IN (?)',
        'subject:workshop_ticket' => 'SELECT id, title FROM workshop_ticket WHERE id IN (?)',
        'subject:group' => 'SELECT id, name FROM "group" WHERE id IN (?)',
        'subject:rack' => 'SELECT id, name FROM storage_rack WHERE id IN (?)',
        'subject:slot' => 'SELECT id, name FROM storage_slot WHERE id IN (?)',
    ];

    /**
     * Heutige Namen der Objekte, die in den Änderungen als ID stehen, und der Hauptobjekte; Gelöschtes fehlt.
     * Chargen aus `related` stehen unter `batch:<id>` mit Seriennummer oder Bezeichnung.
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, string> ID => Name
     */
    private function names(array $items): array
    {
        $pattern = '/(' . implode('|', array_filter(array_keys(self::NAME_QUERIES), static fn (string $k): bool => !str_starts_with($k, 'subject:'))) . ')$/';
        $ids = [];
        foreach ($items as $item) {
            $ids['subject:' . $item['subject']['type']][$item['subject']['id']] = true;
            if (isset($item['area'])) {
                // Im Protokoll steht das Objekt nicht fest: auch Material, Person und Department benennen
                $ids['department_id'][(string) $item['department_id']] = true;
                $kind = ['material' => 'material_item_id', 'batch' => 'batch_id', 'member' => 'user_id', 'address' => 'address_id'][$item['subject']['type']] ?? null;
                if ($kind !== null) {
                    $ids[$kind][$item['subject']['id']] = true;
                }
            }
            foreach ((array) $item['changes'] as $field => $change) {
                if (preg_match($pattern, (string) $field, $m) !== 1) {
                    continue;
                }
                foreach (is_array($change) ? [$change['old'] ?? null, $change['new'] ?? null] : [$change] as $value) {
                    if (is_string($value) && $value !== '') {
                        $ids[$m[1]][$value] = true;
                    }
                }
            }
        }
        $names = [];
        foreach (array_intersect_key(self::NAME_QUERIES, $ids) as $kind => $sql) {
            $names += $this->entityManager->getConnection()->executeQuery($sql, [array_map('strval', array_keys($ids[$kind]))], [ArrayParameterType::STRING])->fetchAllKeyValue();
        }

        // Chargen in `related` unter eigenem Schlüssel: Seriennummer oder Bezeichnung statt des Materialnamens
        $batches = [];
        foreach ($items as $item) {
            foreach ($item['related'] as $ref) {
                if ($ref['type'] === 'batch') {
                    $batches[$ref['id']] = true;
                }
            }
        }
        if ($batches !== []) {
            $names += $this->entityManager->getConnection()->executeQuery("SELECT 'batch:' || id, COALESCE(NULLIF(TRIM(serial_number), ''), NULLIF(TRIM(label), '')) FROM material_batch WHERE id IN (?) AND COALESCE(NULLIF(TRIM(serial_number), ''), NULLIF(TRIM(label), '')) IS NOT NULL", [array_map('strval', array_keys($batches))], [ArrayParameterType::STRING])->fetchAllKeyValue();
        }

        return $names;
    }

    /** @return array{0: string, 1: string} */
    private static function decodeCursor(string $cursor): array
    {
        $parts = explode('|', (string) base64_decode($cursor, true), 2);
        if (count($parts) !== 2 || strtotime($parts[0]) === false) {
            throw new \InvalidArgumentException('Ungültiger Cursor');
        }

        return [$parts[0], $parts[1]];
    }

    /**
     * @param list<string> $userIds
     * @return array<string, string>
     */
    private function actorNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }
        $users = $this->entityManager->getRepository(User::class)->createQueryBuilder('u')
            ->leftJoin('u.profile', 'p')->addSelect('p')
            ->where('u.id IN (:ids)')->setParameter('ids', $userIds)
            ->getQuery()->getResult();
        $names = [];
        foreach ($users as $user) {
            $profile = $user->getProfile();
            $names[$user->getId()] = $profile !== null ? trim($profile->getFirstName() . ' ' . $profile->getLastName()) : '';
        }

        return $names;
    }

    private function requestId(): string
    {
        $request = $this->requestStack?->getMainRequest();
        if ($request === null) {
            return $this->processRequestId ??= bin2hex(random_bytes(8));
        }
        $id = $request->attributes->get(self::REQUEST_ATTRIBUTE);
        if (!is_string($id)) {
            $id = bin2hex(random_bytes(8));
            $request->attributes->set(self::REQUEST_ATTRIBUTE, $id);
        }

        return $id;
    }
}
