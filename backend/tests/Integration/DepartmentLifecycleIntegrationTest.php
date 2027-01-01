<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Service\AuditLogger;
use App\Service\Department\DepartmentLifecycleService;
use App\Service\Log\LogService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Löschen nach Frist und Zusammenführen gegen die echte Datenbank (Katalog, eindeutige Indizes, ON DELETE CASCADE).
 * Läuft gegen eine isolierte Test-Datenbank (EMATCHEF_TEST_DB_URL, siehe IsolatedDatabase); jeder Test endet mit Rollback.
 */
final class DepartmentLifecycleIntegrationTest extends TestCase
{
    use IsolatedDatabase;

    private const SRC = 'deptlcsrc001';
    private const TGT = 'deptlctgt001';
    private const CHILD = 'deptlcchd001';

    private EntityManagerInterface $em;
    private Connection $conn;
    private DepartmentLifecycleService $service;

    protected function setUp(): void
    {
        $this->em = $this->isolatedEntityManager([self::SRC, self::TGT, self::CHILD]);
        $this->conn = $this->em->getConnection();
        $this->service = new DepartmentLifecycleService($this->em, new AuditLogger($this->em, new LogService($this->em)));
        $this->conn->executeStatement('UPDATE department SET parent_id = ? WHERE id = ?', [self::SRC, self::CHILD]);
    }

    protected function tearDown(): void
    {
        $this->releaseIsolatedDatabase($this->em ?? null);
    }

    public function testDeletingWaitsTwelveMonthsAfterArchivingAndRemovesMemberships(): void
    {
        $this->user('ulc000000001', [[self::TGT, 'dep-u', false, false]]);
        $this->user('ulc000000002', [[self::TGT, 'dep-mw', true, false]]);
        $target = $this->department(self::TGT);

        self::assertSame(['not_archived'], $this->service->deletionState($target)['blockers']);

        $this->conn->executeStatement("UPDATE department SET archived_at = now() - interval '11 months' WHERE id = ?", [self::TGT]);
        $target = $this->department(self::TGT);
        $state = $this->service->deletionState($target);
        self::assertSame(['archive_period'], $state['blockers']);
        self::assertNotNull($state['deletable_from']);

        $this->conn->executeStatement("UPDATE department SET archived_at = now() - interval '12 months 1 day' WHERE id = ?", [self::TGT]);
        $target = $this->department(self::TGT);
        $state = $this->service->deletionState($target);
        self::assertTrue($state['can_delete'], 'Mitglieder blockieren nicht mehr');
        self::assertSame(2, $state['counts']['members']);

        $this->service->delete($target, null, $state['counts']);
        self::assertFalse($this->conn->fetchOne('SELECT 1 FROM department WHERE id = ?', [self::TGT]));
        self::assertSame(0, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM membership WHERE department_id = ?', [self::TGT]));
        self::assertSame(2, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM \"user\" WHERE id IN ('ulc000000001','ulc000000002')"), 'Konten bleiben');
    }

    public function testMergeMovesEverythingAndTheTargetWinsOnDuplicates(): void
    {
        // u1: in beiden, Quelle primär; u2: Chef derselben Rolle im Ziel; u3: nur in der Quelle, Chef einer anderen Rolle; u4: Chef derselben Rolle in der Quelle
        $this->user('ulc000000001', [[self::SRC, 'dep-mw', false, true], [self::TGT, 'dep-u', false, false]]);
        $this->user('ulc000000002', [[self::TGT, 'dep-mw', true, true]]);
        $this->user('ulc000000003', [[self::SRC, 'dep-dc', true, true]]);
        $this->user('ulc000000004', [[self::SRC, 'dep-mw', true, true]]);
        foreach ([[self::SRC, 'theme', 'dunkel'], [self::TGT, 'theme', 'hell'], [self::SRC, 'only_src', 'x']] as $i => [$dept, $key, $value]) {
            $this->conn->executeStatement('INSERT INTO department_setting (id, department_id, setting_key, setting_value, updated_at) VALUES (?,?,?,?,now())', ['dslc0000000' . $i, $dept, $key, $value]);
        }
        $this->conn->executeStatement("INSERT INTO category (id, department_id, name, created_at, updated_at) VALUES ('catlc0000001', ?, 'Zelte', now(), now())", [self::SRC]);
        $this->conn->executeStatement("INSERT INTO audit_event (id, entity_type, entity_id, action, department_id, changes, created_at) VALUES ('auditlc00001', 'department', ?, 'x', ?, '{}', now())", [self::SRC, self::SRC]);

        $source = $this->department(self::SRC);
        $target = $this->department(self::TGT);
        $state = $this->service->mergeState($source, $target);
        self::assertTrue($state['can_merge'], implode(',', $state['blockers']));
        self::assertSame(1, $state['conflicts']['memberships']);
        self::assertSame(1, $state['conflicts']['chiefs']);
        self::assertSame(1, $state['conflicts']['other'], 'doppelte Einstellung');

        self::assertContains('target_below_source', $this->service->mergeState($source, $this->department(self::CHILD))['blockers']);
        self::assertContains('same_department', $this->service->mergeState($source, $source)['blockers']);

        $this->service->merge($source, $target, null);

        foreach ($this->departmentColumns() as [$table, $column]) {
            if ($table === 'audit_event') {
                continue;
            }
            $left = (int) $this->conn->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s = ?', $this->conn->quoteIdentifier($table), $this->conn->quoteIdentifier($column)), [self::SRC]);
            self::assertSame($table === 'log_dep_member' ? 1 : 0, $left, "$table.$column zeigt noch auf die Quelle"); // im Verlauf nur das Zusammenführen selbst
        }
        // Mitglieder
        self::assertSame(['ulc000000001' => 'dep-u', 'ulc000000002' => 'dep-mw', 'ulc000000003' => 'dep-dc', 'ulc000000004' => 'dep-mw'], $this->conn->fetchAllKeyValue('SELECT user_id, role FROM membership WHERE department_id = ? ORDER BY user_id', [self::TGT]));
        self::assertTrue((bool) $this->conn->fetchOne('SELECT is_primary FROM membership WHERE department_id = ? AND user_id = ?', [self::TGT, 'ulc000000001']), 'Ziel wird primär');
        self::assertSame(['ulc000000002', 'ulc000000003'], $this->conn->fetchFirstColumn('SELECT user_id FROM membership WHERE department_id = ? AND is_role_chief ORDER BY user_id', [self::TGT]));
        // Daten
        self::assertSame(['only_src' => 'x', 'theme' => 'hell'], $this->conn->fetchAllKeyValue('SELECT setting_key, setting_value FROM department_setting WHERE department_id = ? ORDER BY setting_key', [self::TGT]));
        self::assertSame(self::TGT, $this->conn->fetchOne("SELECT department_id FROM category WHERE id = 'catlc0000001'"));
        self::assertSame(self::TGT, $this->conn->fetchOne('SELECT parent_id FROM department WHERE id = ?', [self::CHILD]));
        // Quelle leer, archiviert, verweist aufs Ziel; alte Logs bleiben, neue bei beiden
        $row = $this->conn->fetchAssociative('SELECT archived_at, merged_into_id FROM department WHERE id = ?', [self::SRC]);
        self::assertNotNull($row['archived_at']);
        self::assertSame(self::TGT, $row['merged_into_id']);
        self::assertSame(self::SRC, $this->conn->fetchOne("SELECT department_id FROM audit_event WHERE id = 'auditlc00001'"));
        self::assertSame(2, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM log_dep_member WHERE action = 'department.merged'"));
    }

    private function department(string $id): Department
    {
        $this->em->clear();
        $department = $this->em->find(Department::class, $id);
        self::assertInstanceOf(Department::class, $department);

        return $department;
    }

    /** @param list<array{0: string, 1: string, 2: bool, 3: bool}> $memberships [department, role, chief, primary] */
    private function user(string $id, array $memberships): void
    {
        $profile = 'p' . substr($id, 1);
        $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?, 'T','T','T','[\"ROLE_USER\"]',now(),now())", [$profile, $id . '@example.org']);
        $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?, 'active','pw',true,now(),now())", [$id, $profile]);
        foreach ($memberships as [$dept, $role, $chief, $primary]) {
            $this->conn->executeStatement(
                'INSERT INTO membership (user_id,department_id,role,is_role_chief,is_primary) VALUES (?,?,?,?,?)',
                [$id, $dept, $role, $chief ? 'true' : 'false', $primary ? 'true' : 'false'],
            );
        }
    }

    /** @return list<array{0: string, 1: string}> */
    private function departmentColumns(): array
    {
        return array_map(
            static fn (array $r): array => [(string) $r['tbl'], (string) $r['col']],
            $this->conn->fetchAllAssociative(<<<'SQL'
                SELECT cl.relname AS tbl, a.attname AS col FROM pg_constraint c
                JOIN pg_class cl ON cl.oid = c.conrelid
                JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = c.conkey[1]
                WHERE c.contype = 'f' AND c.confrelid = 'department'::regclass AND cardinality(c.conkey) = 1
                SQL),
        );
    }
}
