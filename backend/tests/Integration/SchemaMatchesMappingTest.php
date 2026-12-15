<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Doctrine\KnownExpressionIndexSchemaManagerFactory;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

/**
 * Die Basismigration und das Mapping der Entities beschreiben dasselbe Schema (Task 4, knowledge/06_development/02).
 * Die Ausdrucksindizes über lower(name) blendet `KnownExpressionIndexSchemaManagerFactory` aus; sie müssen in der DB
 * trotzdem bestehen bleiben. Die Fremdschlüssel auf Spalten ohne Beziehung in der Entity trägt `MigrationForeignKeySchemaListener` ins Soll-Schema ein.
 */
final class SchemaMatchesMappingTest extends TestCase
{
    use IsolatedDatabase;

    public function testSchemaIsInSyncWithMapping(): void
    {
        $em = $this->isolatedEntityManager();
        try {
            $tool = new SchemaTool($em);
            $statements = $tool->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

            self::assertSame([], array_values(array_filter(
                $statements,
                static fn (string $sql): bool => $sql !== 'DROP TABLE doctrine_migration_versions',
            )));

            $indexes = $em->getConnection()->fetchAllKeyValue(
                'SELECT indexname, indexdef FROM pg_indexes WHERE indexname IN (?)',
                [KnownExpressionIndexSchemaManagerFactory::EXPRESSION_INDEXES],
                [ArrayParameterType::STRING],
            );
            self::assertEqualsCanonicalizing(KnownExpressionIndexSchemaManagerFactory::EXPRESSION_INDEXES, array_keys($indexes));
            foreach ($indexes as $name => $definition) {
                self::assertStringContainsString('lower(', (string) $definition, $name);
                self::assertStringContainsString('UNIQUE', (string) $definition, $name);
            }
        } finally {
            $this->releaseIsolatedDatabase($em);
        }
    }
}
