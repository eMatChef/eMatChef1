<?php

declare(strict_types=1);

namespace App\Service\Department;

use App\Entity\Department;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lebenszyklus eines Departments (Entscheid PO 2026-12-18, knowledge/03_department/10_Abschluss.md):
 * Löschen erst 12 Monate nach dem Archivieren; Zusammenführen überführt alle Daten der Quelle ins Ziel.
 *
 * Zusammenführen arbeitet über den DB-Katalog: Jede Spalte mit Fremdschlüssel auf `department(id)` und jede weitere
 * Spalte `*department_id` wechselt von der Quelle aufs Ziel; so geht keine neue Tabelle vergessen. Ausnahme ist das
 * Audit-Log und das Mail-Protokoll (Historie bleibt bei der Quelle). Würde ein eindeutiger Index verletzt, gewinnt die Zeile des Ziels und die
 * doppelte Zeile der Quelle fällt weg. Sonderfälle vorher: Chef-Markierung, primäres Department, Gestellnamen.
 */
final class DepartmentLifecycleService
{
    public const DELETE_AFTER_MONTHS = 12;

    /** Spalten, die beim Zusammenführen bei der Quelle bleiben. */
    private const KEEP_WITH_SOURCE = ['audit_event.department_id', 'log_system_mail.department_id', 'log_system_security.department_id'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    public static function deletableFrom(Department $department): ?\DateTimeImmutable
    {
        $archivedAt = $department->getArchivedAt();
        if ($archivedAt === null) {
            return null;
        }

        return \DateTimeImmutable::createFromInterface($archivedAt)->modify(sprintf('+%d months', self::DELETE_AFTER_MONTHS));
    }

    /**
     * @return array{archived: bool, archived_at: ?string, deletable_from: ?string, merged_into_id: ?string, can_delete: bool, blockers: list<string>, counts: array<string, int>}
     */
    public function deletionState(Department $department, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $counts = $this->counts($department->getId());
        $deletableFrom = self::deletableFrom($department);

        $blockers = [];
        if (!$department->isArchived()) {
            $blockers[] = 'not_archived';
        } elseif ($deletableFrom !== null && $deletableFrom > $now) {
            $blockers[] = 'archive_period';
        }
        // Mitgliedschaften blockieren nicht mehr (Entscheid PO 2026-12-18): sie fallen mit weg, die Konten bleiben.
        foreach (['sub_departments', 'deliveries'] as $key) {
            if ($counts[$key] > 0) {
                $blockers[] = $key;
            }
        }

        return [
            'archived' => $department->isArchived(),
            'archived_at' => $department->getArchivedAt()?->format(\DATE_ATOM),
            'deletable_from' => $deletableFrom?->format(\DATE_ATOM),
            'merged_into_id' => $department->getMergedIntoId(),
            'can_delete' => $blockers === [],
            'blockers' => $blockers,
            'counts' => $counts,
        ];
    }

    /** @param array<string, int> $counts */
    public function delete(Department $department, ?User $actor, array $counts): void
    {
        $id = $department->getId();
        $name = $department->getName();
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('DELETE FROM department WHERE id = ?', [$id]);
            $this->auditLogger->log('department', $id, 'department_deleted', $actor, null, null, [
                'name' => $name,
                'counts' => $counts,
            ]);
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        $this->entityManager->clear();
    }

    /**
     * Vorschau: was wechselt, was fällt als doppelt weg, was verhindert das Zusammenführen.
     *
     * @return array{can_merge: bool, blockers: list<string>, counts: array<string, int>, conflicts: array{memberships: int, chiefs: int, racks_renamed: int, other: int}, moved_rows: int}
     */
    public function mergeState(Department $source, Department $target): array
    {
        $blockers = [];
        if ($source->getId() === $target->getId()) {
            $blockers[] = 'same_department';
        }
        if ($source->isGrossanlass() || $target->isGrossanlass()) {
            $blockers[] = 'grossanlass';
        }
        if ($target->isArchived()) {
            $blockers[] = 'target_archived';
        }
        if ($this->isBelow($target, $source)) {
            $blockers[] = 'target_below_source';
        }

        $connection = $this->connection();
        $src = $source->getId();
        $tgt = $target->getId();
        $movedRows = 0;
        $otherConflicts = 0;
        foreach ($this->departmentColumns() as [$table, $column]) {
            $movedRows += (int) $connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $this->q($table), $this->q($column)), [$src]);
            if ($table === 'membership' || $table === 'storage_rack') {
                continue;
            }
            foreach ($this->uniqueKeys($table, $column) as $key) {
                $otherConflicts += (int) $connection->fetchOne('SELECT COUNT(*) ' . $this->conflictSql($table, $column, $key), ['src' => $src, 'tgt' => $tgt]);
            }
        }
        if ($this->hasCompositeLinkedRows($src)) {
            $blockers[] = 'linked_records';
        }

        return [
            'can_merge' => $blockers === [],
            'blockers' => $blockers,
            'counts' => $this->counts($src),
            'conflicts' => [
                'memberships' => (int) $connection->fetchOne('SELECT COUNT(*) FROM membership s WHERE s.department_id = ? AND EXISTS (SELECT 1 FROM membership x WHERE x.department_id = ? AND x.user_id = s.user_id)', [$src, $tgt]),
                'chiefs' => (int) $connection->fetchOne('SELECT COUNT(*) FROM membership s WHERE s.department_id = ? AND s.is_role_chief AND EXISTS (SELECT 1 FROM membership x WHERE x.department_id = ? AND x.role = s.role AND x.is_role_chief)', [$src, $tgt]),
                'racks_renamed' => (int) $connection->fetchOne('SELECT COUNT(*) FROM storage_rack s WHERE s.department_id = ? AND EXISTS (SELECT 1 FROM storage_rack x WHERE x.department_id = ? AND x.storage_address_id = s.storage_address_id AND x.name = s.name)', [$src, $tgt]),
                'other' => $otherConflicts,
            ],
            'moved_rows' => $movedRows,
        ];
    }

    /**
     * Führt die Quelle ins Ziel über, in einer Transaktion. Die Quelle bleibt leer und archiviert zurück.
     *
     * @return array<string, mixed> Vorschau-Zustand vor dem Zusammenführen (für Audit und Antwort)
     */
    public function merge(Department $source, Department $target, ?User $actor): array
    {
        $state = $this->mergeState($source, $target);
        if (!$state['can_merge']) {
            throw new \DomainException('Department kann nicht zusammengeführt werden');
        }
        $src = $source->getId();
        $tgt = $target->getId();
        $connection = $this->connection();
        $this->entityManager->flush();
        $connection->beginTransaction();
        try {
            $this->resolveMembershipConflicts($src, $tgt);
            // Gleicher Gestellname am selben Lagerort: Gestell der Quelle bekommt deren Namen als Zusatz.
            $connection->executeStatement(
                "UPDATE storage_rack s SET name = LEFT(s.name || ' (' || :name || ')', 80) WHERE s.department_id = :src"
                . ' AND EXISTS (SELECT 1 FROM storage_rack x WHERE x.department_id = :tgt AND x.storage_address_id = s.storage_address_id AND x.name = s.name)',
                ['name' => $source->getName(), 'src' => $src, 'tgt' => $tgt],
            );

            foreach ($this->departmentColumns() as [$table, $column]) {
                foreach ($this->uniqueKeys($table, $column) as $key) {
                    $connection->executeStatement('DELETE ' . $this->conflictSql($table, $column, $key), ['src' => $src, 'tgt' => $tgt]);
                }
                $connection->executeStatement(sprintf('UPDATE %s SET %s = :tgt WHERE %s = :src', $this->q($table), $this->q($column), $this->q($column)), ['src' => $src, 'tgt' => $tgt]);
            }

            // Neu laden: die Objekte des Aufrufers können nach einem clear() losgelöst sein.
            $source = $this->entityManager->find(Department::class, $src) ?? throw new \LogicException('Quelle fehlt');
            $target = $this->entityManager->find(Department::class, $tgt) ?? throw new \LogicException('Ziel fehlt');
            $this->entityManager->refresh($source);
            $this->entityManager->refresh($target);
            $source->markMergedInto($target, new \DateTime(), $actor, 'Zusammengeführt in ' . $target->getName());
            $audit = ['source_id' => $src, 'source_name' => $source->getName(), 'target_id' => $tgt, 'target_name' => $target->getName(), 'counts' => $state['counts'], 'conflicts' => $state['conflicts']];
            $this->auditLogger->log('department', $src, 'department_merged', $actor, null, $source, $audit);
            $this->auditLogger->log('department', $tgt, 'department_merged', $actor, null, $target, $audit);
            $this->entityManager->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
        $this->entityManager->clear();

        return $state;
    }

    /** Liegt `$candidate` unterhalb von `$ancestor` (oder ist es selbst)? */
    private function isBelow(Department $candidate, Department $ancestor): bool
    {
        $seen = [];
        $current = $candidate;
        while ($current instanceof Department && !isset($seen[$current->getId()])) {
            if ($current->getId() === $ancestor->getId()) {
                return true;
            }
            $seen[$current->getId()] = true;
            $current = $current->getParent();
        }

        return false;
    }

    /**
     * Mitglied in beiden: die Mitgliedschaft im Ziel bleibt (Rolle des Ziels). War die Quelle das primäre Department,
     * wird das Ziel primär. Chef derselben Rolle in beiden: der Chef des Ziels bleibt, der der Quelle wird normales Mitglied.
     */
    private function resolveMembershipConflicts(string $src, string $tgt): void
    {
        $connection = $this->connection();
        $connection->executeStatement(
            'UPDATE membership s SET is_role_chief = false WHERE s.department_id = :src AND s.is_role_chief'
            . ' AND EXISTS (SELECT 1 FROM membership x WHERE x.department_id = :tgt AND x.role = s.role AND x.is_role_chief)',
            ['src' => $src, 'tgt' => $tgt],
        );
        $primaryUsers = $connection->fetchFirstColumn(
            'SELECT s.user_id FROM membership s WHERE s.department_id = :src AND s.is_primary'
            . ' AND EXISTS (SELECT 1 FROM membership x WHERE x.department_id = :tgt AND x.user_id = s.user_id)',
            ['src' => $src, 'tgt' => $tgt],
        );
        foreach ($primaryUsers as $userId) {
            $connection->executeStatement('UPDATE membership SET is_primary = false WHERE department_id = ? AND user_id = ?', [$src, $userId]);
            $connection->executeStatement('UPDATE membership SET is_primary = true WHERE department_id = ? AND user_id = ?', [$tgt, $userId]);
        }
    }

    /** @return array<string, int> */
    private function counts(string $departmentId): array
    {
        $connection = $this->connection();
        $count = static fn (string $sql): int => (int) $connection->fetchOne($sql, [$departmentId]);

        return [
            'members' => $count('SELECT COUNT(*) FROM membership WHERE department_id = ?'),
            'sub_departments' => $count('SELECT COUNT(*) FROM department WHERE parent_id = ?'),
            'deliveries' => $count('SELECT COUNT(*) FROM supplier_delivery WHERE department_id = ?'),
            'materials' => $count('SELECT COUNT(*) FROM material_item WHERE department_id = ?'),
            'activities' => $count('SELECT COUNT(*) FROM activity WHERE department_id = ?'),
            'groups' => $count('SELECT COUNT(*) FROM "group" WHERE department_id = ?'),
        ];
    }

    /**
     * Alle Spalten, die auf ein Department zeigen: Fremdschlüssel auf `department(id)` (einspaltig) und weitere
     * `*department_id`-Spalten ohne Fremdschlüssel.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function departmentColumns(): array
    {
        $rows = $this->connection()->fetchAllAssociative(<<<'SQL'
            SELECT cl.relname AS tbl, a.attname AS col
            FROM pg_constraint c
            JOIN pg_class cl ON cl.oid = c.conrelid
            JOIN pg_namespace n ON n.oid = cl.relnamespace AND n.nspname = current_schema()
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
            WHERE c.contype = 'f' AND c.confrelid = 'department'::regclass AND cardinality(c.conkey) = 1
            UNION
            SELECT col.table_name, col.column_name
            FROM information_schema.columns col
            JOIN information_schema.tables t ON t.table_schema = col.table_schema AND t.table_name = col.table_name AND t.table_type = 'BASE TABLE'
            WHERE col.table_schema = current_schema() AND col.column_name ~ '(^|_)department_id$'
              AND col.data_type IN ('character varying', 'text')
            ORDER BY 1, 2
            SQL);
        $columns = [];
        foreach ($rows as $row) {
            $table = (string) $row['tbl'];
            $column = (string) $row['col'];
            if (\in_array($table . '.' . $column, self::KEEP_WITH_SOURCE, true)) {
                continue;
            }
            $columns[] = [$table, $column];
        }

        return $columns;
    }

    /**
     * Eindeutige Indizes einer Tabelle, die die Department-Spalte enthalten: übrige Schlüsselausdrücke und Bedingung.
     *
     * @return list<array{keys: list<string>, predicate: ?string}>
     */
    private function uniqueKeys(string $table, string $column): array
    {
        $connection = $this->connection();
        $indexes = $connection->fetchAllAssociative(<<<'SQL'
            SELECT i.indexrelid AS oid, i.indnkeyatts AS n, pg_get_expr(i.indpred, i.indrelid) AS pred
            FROM pg_index i
            JOIN pg_class cl ON cl.oid = i.indrelid
            JOIN pg_namespace ns ON ns.oid = cl.relnamespace AND ns.nspname = current_schema()
            JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attname = :col
            WHERE cl.relname = :tbl AND i.indisunique AND a.attnum = ANY (i.indkey::int2[])
            SQL, ['tbl' => $table, 'col' => $column]);
        $result = [];
        foreach ($indexes as $index) {
            $keys = [];
            for ($k = 1; $k <= (int) $index['n']; ++$k) {
                $expr = (string) $connection->fetchOne('SELECT pg_get_indexdef(?::oid, ?::int, true)', [$index['oid'], $k]);
                if ($expr !== $column && $expr !== $this->q($column)) {
                    $keys[] = $expr;
                }
            }
            $result[] = ['keys' => $keys, 'predicate' => $index['pred'] !== null ? (string) $index['pred'] : null];
        }

        return $result;
    }

    /**
     * `FROM … WHERE …` für die Zeilen der Quelle, die nach dem Wechsel einen eindeutigen Index verletzen würden.
     * Unqualifizierte Spalten im Unterabfrage-Teil beziehen sich auf die innere Tabelle (Zeilen des Ziels).
     *
     * @param array{keys: list<string>, predicate: ?string} $key
     */
    private function conflictSql(string $table, string $column, array $key): string
    {
        $t = $this->q($table);
        $c = $this->q($column);
        $pred = $key['predicate'] !== null ? ' AND (' . $key['predicate'] . ')' : '';
        if ($key['keys'] === []) {
            return sprintf('FROM %s WHERE %s = :src%s AND EXISTS (SELECT 1 FROM %s WHERE %s = :tgt%s)', $t, $c, $pred, $t, $c, $pred);
        }
        $tuple = '(' . implode(', ', $key['keys']) . ')';

        return sprintf('FROM %s WHERE %s = :src%s AND %s IN (SELECT %s FROM %s WHERE %s = :tgt%s)', $t, $c, $pred, $tuple, implode(', ', $key['keys']), $t, $c, $pred);
    }

    /**
     * Zusammengesetzte Fremdschlüssel (z. B. `(need_id, department_id)` im Grossanlass-Personalplan) lassen sich nicht
     * spaltenweise umhängen. Hat die Quelle solche Zeilen, wird nicht zusammengeführt.
     */
    private function hasCompositeLinkedRows(string $departmentId): bool
    {
        $connection = $this->connection();
        $tables = $connection->fetchAllAssociative(<<<'SQL'
            SELECT DISTINCT cl.relname AS tbl, a.attname AS col
            FROM pg_constraint c
            JOIN pg_class cl ON cl.oid IN (c.conrelid, c.confrelid)
            JOIN pg_namespace n ON n.oid = cl.relnamespace AND n.nspname = current_schema()
            JOIN pg_attribute a ON a.attrelid = cl.oid AND a.attnum = ANY (CASE WHEN cl.oid = c.conrelid THEN c.conkey ELSE c.confkey END)
            WHERE c.contype = 'f' AND cardinality(c.conkey) > 1 AND a.attname ~ '(^|_)department_id$'
            SQL);
        foreach ($tables as $row) {
            $sql = sprintf('SELECT 1 FROM %s WHERE %s = ? LIMIT 1', $this->q((string) $row['tbl']), $this->q((string) $row['col']));
            if ($connection->fetchOne($sql, [$departmentId]) !== false) {
                return true;
            }
        }

        return false;
    }

    private function q(string $identifier): string
    {
        return $this->connection()->quoteIdentifier($identifier);
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
