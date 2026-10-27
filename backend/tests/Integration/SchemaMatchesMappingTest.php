<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

/**
 * Die Basismigration und das Mapping der Entities beschreiben dasselbe Schema (Task 4, knowledge/06_development/02).
 * Bekannte Abweichung: zwei Eindeutigkeitsindizes über lower(name) (Ausdrucksindizes kennt das Mapping nicht). Die
 * Fremdschlüssel auf Spalten ohne Beziehung in der Entity trägt `MigrationForeignKeySchemaListener` ins Soll-Schema ein.
 */
final class SchemaMatchesMappingTest extends TestCase
{
    use IsolatedDatabase;

    private const KNOWN_DIFFERENCES = [
        'DROP INDEX uniq_ga_ext_source_name',
        'DROP INDEX uniq_ga_skill_dept_name',
    ];

    public function testSchemaIsInSyncWithMapping(): void
    {
        $em = $this->isolatedEntityManager();
        try {
            $tool = new SchemaTool($em);
            $statements = $tool->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

            self::assertEqualsCanonicalizing(self::KNOWN_DIFFERENCES, array_values(array_filter(
                $statements,
                static fn (string $sql): bool => !in_array($sql, ['DROP TABLE display_deleted_id', 'DROP TABLE doctrine_migration_versions'], true),
            )));
        } finally {
            $this->releaseIsolatedDatabase($em);
        }
    }
}
