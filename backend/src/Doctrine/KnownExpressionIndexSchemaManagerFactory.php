<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\PostgreSQLSchemaManager;
use Doctrine\DBAL\Schema\SchemaManagerFactory;

/**
 * Die Basismigration legt Eindeutigkeitsindizes über `(department_id, lower(name))` an. Ausdrucksindizes kennt das
 * Mapping nicht; ohne diese Factory meldet `doctrine:schema:validate` sie als überzählig und `schema:update` würde sie
 * löschen. Die hier gelieferte Schema-Manager-Variante lässt genau diese Indizes bei der Introspektion weg (die Datenbank
 * behält sie). Neue Ausdrucksindizes gehören sowohl in die Migration als auch in {@see EXPRESSION_INDEXES}
 * (geprüft von `tests/Integration/SchemaMatchesMappingTest.php`).
 */
final class KnownExpressionIndexSchemaManagerFactory implements SchemaManagerFactory
{
    /** Kleingeschriebene Indexnamen, nur in Migrationen gepflegt. */
    public const EXPRESSION_INDEXES = ['uniq_ga_ext_source_name', 'uniq_ga_skill_dept_name'];

    public function createSchemaManager(Connection $connection): AbstractSchemaManager
    {
        $platform = $connection->getDatabasePlatform();
        if (!$platform instanceof PostgreSQLPlatform) {
            return $platform->createSchemaManager($connection);
        }

        return new class($connection, $platform) extends PostgreSQLSchemaManager {
            protected function _getPortableTableIndexesList($tableIndexes, $tableName = null)
            {
                return parent::_getPortableTableIndexesList(array_values(array_filter(
                    $tableIndexes,
                    static fn (array $row): bool => !in_array(strtolower((string) $row['relname']), KnownExpressionIndexSchemaManagerFactory::EXPRESSION_INDEXES, true),
                )), $tableName);
            }
        };
    }
}
