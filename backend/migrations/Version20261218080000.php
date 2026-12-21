<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reparaturauftrag mit mehreren Tickets (repair_order, workshop_ticket.repair_order_id)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE repair_order (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) NOT NULL, delivery_method VARCHAR(20) DEFAULT NULL, return_address TEXT DEFAULT NULL, cost_cap NUMERIC(10, 2) DEFAULT NULL, note TEXT DEFAULT NULL, estimated_total NUMERIC(10, 2) DEFAULT NULL, final_amount NUMERIC(10, 2) DEFAULT NULL, invoice JSON DEFAULT NULL, submitted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_55F65734F66AD73F ON repair_order (supplier_company_id)');
        $this->addSql('CREATE INDEX IDX_55F657347D182D95 ON repair_order (created_by_user_id)');
        $this->addSql('CREATE INDEX idx_repair_order_department ON repair_order (department_id)');
        foreach (['submitted_at', 'completed_at', 'created_at', 'updated_at'] as $column) {
            $this->addSql("COMMENT ON COLUMN repair_order.$column IS '(DC2Type:datetime_immutable)'");
        }
        $this->addSql('ALTER TABLE repair_order ADD CONSTRAINT FK_55F65734AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE repair_order ADD CONSTRAINT FK_55F65734F66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE repair_order ADD CONSTRAINT FK_55F657347D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE workshop_ticket ADD repair_order_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68AE4071493 FOREIGN KEY (repair_order_id) REFERENCES repair_order (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_6A2AD68AE4071493 ON workshop_ticket (repair_order_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workshop_ticket DROP CONSTRAINT FK_6A2AD68AE4071493');
        $this->addSql('DROP INDEX IDX_6A2AD68AE4071493');
        $this->addSql('ALTER TABLE workshop_ticket DROP repair_order_id');
        $this->addSql('DROP TABLE repair_order');
    }
}
