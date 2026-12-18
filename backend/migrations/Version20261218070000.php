<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tarif der Firma (Kostenbeitrag): billing_tier, contract_until, billing_note an supplier_company';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_company ADD billing_tier VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE supplier_company ADD contract_until DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE supplier_company ADD billing_note TEXT DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN supplier_company.contract_until IS '(DC2Type:date_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_company DROP billing_note');
        $this->addSql('ALTER TABLE supplier_company DROP contract_until');
        $this->addSql('ALTER TABLE supplier_company DROP billing_tier');
    }
}
