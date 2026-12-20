<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Department zusammenführen (Entscheid PO 2026-12-18, knowledge/03_department/10_Abschluss.md): Die leere, archivierte
 * Quelle zeigt auf das Ziel. Bestehende Zeilen bleiben unverändert (NULL).
 */
final class Version20261220170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'department.merged_into_id für zusammengeführte Departments';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE department ADD merged_into_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE department ADD CONSTRAINT fk_department_merged_into FOREIGN KEY (merged_into_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_department_merged_into ON department (merged_into_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_department_merged_into');
        $this->addSql('ALTER TABLE department DROP CONSTRAINT fk_department_merged_into');
        $this->addSql('ALTER TABLE department DROP merged_into_id');
    }
}
