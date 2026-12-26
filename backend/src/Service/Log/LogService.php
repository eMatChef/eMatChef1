<?php

declare(strict_types=1);

namespace App\Service\Log;

use App\Entity\Department;
use App\Entity\Log\AbstractLogEntry;
use App\Entity\LogDepMaterial;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\DBAL\ArrayParameterType;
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

    /** Lesbare Tabellen je Objekttyp der API: Typ => Tabelle. */
    public const SUBJECT_TABLES = [
        'material' => 'log_dep_material',
        'batch' => 'log_dep_material',
    ];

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

    /** Ohne `$actor` gilt der angemeldete Benutzer, sonst `system`; die Organisation folgt aus dem Department. */
    public function complete(AbstractLogEntry $entry, ?string $departmentId, ?User $actor = null, ?string $actorKind = null): void
    {
        $department = $departmentId !== null ? $this->entityManager->find(Department::class, $departmentId) : null;
        $actor ??= $this->security?->getUser() instanceof User ? $this->security->getUser() : null;
        $entry->setActor($actor?->getId(), $actorKind ?? ($actor !== null ? AbstractLogEntry::ACTOR_USER : AbstractLogEntry::ACTOR_SYSTEM));
        $entry->setScope($department?->getOrganisationId(), $departmentId);
        $entry->setRequestId($this->requestId());
        $this->entityManager->persist($entry);
    }

    /**
     * Einträge, in denen das Objekt Hauptobjekt ist oder in `related` steht, neueste zuerst.
     * Keine Rechteprüfung: das tut der Aufrufer anhand des Objekts.
     *
     * @return array{items: list<array<string, mixed>>, names: object, next_cursor: ?string}
     */
    public function forSubject(string $type, string $id, string $departmentId, ?string $cursor, int $limit = 50): array
    {
        $table = self::SUBJECT_TABLES[$type] ?? throw new \InvalidArgumentException('Unbekannter Objekttyp: ' . $type);
        $conn = $this->entityManager->getConnection();
        $qb = $conn->createQueryBuilder()
            ->select('l.id', 'l.occurred_at', 'l.actor_user_id', 'l.actor_kind', 'l.action', 'l.subject_type', 'l.subject_id', 'l.related', 'l.changes', 'l.note')
            ->from($table, 'l')
            // related @> nur mit Department-Filter, damit der Department-Index greift
            ->where('(l.subject_type = :type AND l.subject_id = :id) OR (l.department_id = :dep AND l.related @> CAST(:rel AS jsonb))')
            ->setParameter('type', $type)
            ->setParameter('id', $id)
            ->setParameter('dep', $departmentId)
            ->setParameter('rel', json_encode([['type' => $type, 'id' => $id]], JSON_THROW_ON_ERROR))
            ->orderBy('l.occurred_at', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setMaxResults($limit + 1);

        if ($cursor !== null && $cursor !== '') {
            [$at, $cursorId] = self::decodeCursor($cursor);
            $qb->andWhere('(l.occurred_at, l.id) < (:cAt, :cId)')
                ->setParameter('cAt', $at)
                ->setParameter('cId', $cursorId);
        }

        $rows = $qb->executeQuery()->fetchAllAssociative();
        $next = null;
        if (count($rows) > $limit) {
            $rows = array_slice($rows, 0, $limit);
            $last = $rows[$limit - 1];
            $next = base64_encode($last['occurred_at'] . '|' . $last['id']);
        }

        $names = $this->actorNames(array_values(array_unique(array_filter(array_column($rows, 'actor_user_id')))));
        $items = array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'occurred_at' => (new \DateTimeImmutable($r['occurred_at'], new \DateTimeZone('UTC')))->format('c'),
            'actor' => $r['actor_user_id'] !== null ? ['id' => $r['actor_user_id'], 'name' => $names[$r['actor_user_id']] ?? null] : null,
            'actor_kind' => $r['actor_kind'],
            'action' => $r['action'],
            'subject' => ['type' => $r['subject_type'], 'id' => $r['subject_id']],
            'related' => json_decode((string) $r['related'], true) ?: [],
            'changes' => json_decode((string) $r['changes'], true) ?: (object) [],
            'note' => $r['note'],
        ], $rows);

        return ['items' => $items, 'names' => (object) $this->locationNames($items), 'next_cursor' => $next];
    }

    /**
     * Heutige Namen der Regale, Fächer und Kisten, die in den Änderungen als ID stehen; Gelöschtes fehlt.
     *
     * @param list<array<string, mixed>> $items
     * @return array<string, string> ID => Name
     */
    private function locationNames(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            foreach ((array) $item['changes'] as $field => $change) {
                if (is_array($change) && preg_match('/(rack|slot|container_batch)_id$/', (string) $field, $m) === 1) {
                    foreach (['old', 'new'] as $side) {
                        if (is_string($change[$side] ?? null) && $change[$side] !== '') {
                            $ids[$m[1]][$change[$side]] = true;
                        }
                    }
                }
            }
        }
        $names = [];
        foreach ([
            'rack' => 'SELECT id, name FROM storage_rack WHERE id IN (?)',
            'slot' => 'SELECT id, name FROM storage_slot WHERE id IN (?)',
            'container_batch' => 'SELECT b.id, m.name FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE b.id IN (?)',
        ] as $kind => $sql) {
            if (isset($ids[$kind])) {
                $names += $this->entityManager->getConnection()->executeQuery($sql, [array_map('strval', array_keys($ids[$kind]))], [ArrayParameterType::STRING])->fetchAllKeyValue();
            }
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
