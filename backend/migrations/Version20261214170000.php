<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Supplier-Firmen: anlegender Benutzer und anlegende Organisation (nullable, Altdaten bleiben leer)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_company ADD created_by_user_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE supplier_company ADD created_by_organisation_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE supplier_company ADD CONSTRAINT FK_CEDA7D507D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE supplier_company ADD CONSTRAINT FK_CEDA7D50B414DD25 FOREIGN KEY (created_by_organisation_id) REFERENCES organisation (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_supplier_company_created_by_user ON supplier_company (created_by_user_id)');
        $this->addSql('CREATE INDEX idx_supplier_company_created_by_org ON supplier_company (created_by_organisation_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_company DROP CONSTRAINT FK_CEDA7D507D182D95');
        $this->addSql('ALTER TABLE supplier_company DROP CONSTRAINT FK_CEDA7D50B414DD25');
        $this->addSql('DROP INDEX idx_supplier_company_created_by_user');
        $this->addSql('DROP INDEX idx_supplier_company_created_by_org');
        $this->addSql('ALTER TABLE supplier_company DROP created_by_user_id');
        $this->addSql('ALTER TABLE supplier_company DROP created_by_organisation_id');
    }
}
