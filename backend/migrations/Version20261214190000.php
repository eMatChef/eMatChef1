<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reparaturvorlagen: Besitzer-Firma und Hersteller (bestehende Vorlagen bleiben Plattform-Vorlagen)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE repair_template ADD manufacturer VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE repair_template ADD owner_supplier_company_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE repair_template ADD CONSTRAINT FK_FEF866283C2084FA FOREIGN KEY (owner_supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_repair_template_owner_supplier ON repair_template (owner_supplier_company_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE repair_template DROP CONSTRAINT FK_FEF866283C2084FA');
        $this->addSql('DROP INDEX idx_repair_template_owner_supplier');
        $this->addSql('ALTER TABLE repair_template DROP owner_supplier_company_id');
        $this->addSql('ALTER TABLE repair_template DROP manufacturer');
    }
}
