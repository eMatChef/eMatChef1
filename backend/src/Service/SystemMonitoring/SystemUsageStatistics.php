<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

use App\Entity\LogSystemMail;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Zählwerte dieser Installation aus der eigenen Datenbank, zwischengespeichert. Nur Summen, nie Personen.
 * Direktes SQL, weil es reine Zählungen über mehrere grosse Tabellen sind.
 */
final class SystemUsageStatistics
{
    /** Eine Person gilt als aktiv, wenn eine ihrer nicht widerrufenen Sitzungen höchstens so alt ist. */
    private const ACTIVE_MINUTES = 10;
    private const DEPARTMENT_LIMIT = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /** @return array{generated_at: int, users: int, active_users: int, departments: int} */
    public function overview(): array
    {
        return $this->cached('overview', 60, fn (): array => $this->count(<<<'SQL'
            SELECT (SELECT COUNT(*) FROM "user") AS users,
                   (SELECT COUNT(DISTINCT user_id) FROM user_session WHERE revoked_at IS NULL AND last_seen_at >= :active) AS active_users,
                   (SELECT COUNT(*) FROM department WHERE archived_at IS NULL) AS departments
            SQL, ['active' => gmdate('Y-m-d H:i:s', time() - self::ACTIVE_MINUTES * 60)]));
    }

    /** @return array<string, mixed> */
    public function usage(MonitoringRange $range): array
    {
        return $this->overview() + [
            'period' => $this->cached('period.' . $range->start . '.' . $range->end, 300, fn (): array => $this->count(<<<'SQL'
                SELECT COUNT(*) AS logins,
                       COUNT(DISTINCT s.user_id) AS users,
                       (SELECT COUNT(DISTINCT a.department_id) FROM log_dep_activity a WHERE a.occurred_at >= :start AND a.occurred_at < :end) AS departments
                FROM user_session s WHERE s.created_at >= :start AND s.created_at < :end
                SQL, $this->bounds($range))),
            'inventory' => $this->cached('inventory', 3600, fn (): array => $this->count(<<<'SQL'
                SELECT (SELECT COUNT(*) FROM material_item WHERE deleted_at IS NULL) AS materials,
                       (SELECT COUNT(*) FROM material_batch) AS batches,
                       (SELECT COUNT(*) FROM public_code) AS codes
                SQL)),
            'by_department' => $this->cached('by_department', 3600, fn (): array => $this->byDepartment()),
        ];
    }

    /** @return array{generated_at: int, rows: list<array{kind: string, sent: int, failed: int, last_failed_at: int|null}>} */
    public function mail(MonitoringRange $range): array
    {
        return $this->cached('mail.' . $range->start . '.' . $range->end, 60, function () use ($range): array {
            $rows = $this->entityManager->getConnection()->fetchAllAssociative(<<<'SQL'
                SELECT kind,
                       COUNT(*) FILTER (WHERE status = :sent) AS sent,
                       COUNT(*) FILTER (WHERE status = :failed) AS failed,
                       EXTRACT(EPOCH FROM MAX(occurred_at) FILTER (WHERE status = :failed))::bigint AS last_failed_at
                FROM log_system_mail WHERE occurred_at >= :start AND occurred_at < :end
                GROUP BY kind ORDER BY failed DESC, sent DESC, kind
                SQL, ['sent' => LogSystemMail::STATUS_SENT, 'failed' => LogSystemMail::STATUS_FAILED] + $this->bounds($range));

            return ['generated_at' => time(), 'rows' => array_map(static fn (array $row): array => [
                'kind' => (string) $row['kind'],
                'sent' => (int) $row['sent'],
                'failed' => (int) $row['failed'],
                'last_failed_at' => $row['last_failed_at'] === null ? null : (int) $row['last_failed_at'],
            ], $rows)];
        });
    }

    /** @return array{generated_at: int, limit: int, rows: list<array{name: string, members: int, materials: int, batches: int, codes: int}>} */
    private function byDepartment(): array
    {
        $connection = $this->entityManager->getConnection();
        $departments = $connection->fetchAllAssociative(<<<'SQL'
            SELECT d.id, d.name, COUNT(m.id) AS materials
            FROM department d LEFT JOIN material_item m ON m.department_id = d.id AND m.deleted_at IS NULL
            WHERE d.archived_at IS NULL GROUP BY d.id, d.name ORDER BY materials DESC, d.name LIMIT :limit
            SQL, ['limit' => self::DEPARTMENT_LIMIT]);
        $ids = array_column($departments, 'id');
        $counts = static fn (string $sql): array => $ids === [] ? [] : $connection->fetchAllKeyValue($sql, ['ids' => $ids], ['ids' => ArrayParameterType::STRING]);
        $members = $counts('SELECT department_id, COUNT(DISTINCT user_id) FROM membership WHERE department_id IN (:ids) GROUP BY department_id');
        $batches = $counts('SELECT m.department_id, COUNT(*) FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE m.department_id IN (:ids) GROUP BY m.department_id');
        $codes = $counts('SELECT department_id, COUNT(*) FROM public_code WHERE department_id IN (:ids) GROUP BY department_id');

        return ['generated_at' => time(), 'limit' => self::DEPARTMENT_LIMIT, 'rows' => array_map(static fn (array $row): array => [
            'name' => (string) $row['name'],
            'members' => (int) ($members[$row['id']] ?? 0),
            'materials' => (int) $row['materials'],
            'batches' => (int) ($batches[$row['id']] ?? 0),
            'codes' => (int) ($codes[$row['id']] ?? 0),
        ], $departments)];
    }

    /**
     * @param array<string, string> $params
     *
     * @return array<string, int>
     */
    private function count(string $sql, array $params = []): array
    {
        $row = $this->entityManager->getConnection()->fetchAssociative($sql, $params);

        return ['generated_at' => time()] + array_map('intval', $row === false ? [] : $row);
    }

    /** @return array{start: string, end: string} */
    private function bounds(MonitoringRange $range): array
    {
        return ['start' => gmdate('Y-m-d H:i:s', $range->start), 'end' => gmdate('Y-m-d H:i:s', $range->end)];
    }

    /**
     * @param callable(): array<string, mixed> $load
     *
     * @return array<string, mixed>
     */
    private function cached(string $key, int $ttl, callable $load): array
    {
        $item = $this->cache->getItem('system_usage_' . hash('xxh128', $key));
        if ($item->isHit()) {
            return $item->get();
        }
        $value = $load();
        $this->cache->save($item->set($value)->expiresAfter($ttl));

        return $value;
    }
}
