<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Aktivitätsnummern sind pro Department eindeutig. Doppelte Nummern werden nie still geändert, die Migration bricht dann ab. */
final class Version20261230210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'activity: eindeutige Nummer pro Department';
    }

    public function up(Schema $schema): void
    {
        $duplicates = $this->connection->fetchFirstColumn(
            "SELECT 'Department ' || department_id || ', Nr. ' || no || ': ' || STRING_AGG(id, ', ' ORDER BY created_at, id)
             FROM activity WHERE no IS NOT NULL GROUP BY department_id, no HAVING COUNT(*) > 1 ORDER BY department_id, no",
        );
        $this->abortIf($duplicates !== [], "Doppelte Aktivitätsnummern, bitte zuerst bereinigen:\n" . implode("\n", $duplicates));

        $this->addSql('CREATE UNIQUE INDEX uniq_activity_department_no ON activity (department_id, no)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_activity_department_no');
    }
}
