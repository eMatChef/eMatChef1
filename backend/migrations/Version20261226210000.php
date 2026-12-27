<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Zugriffsschlüssel der Firmen-API (docs/supplier/firmen-api.md). */
final class Version20261226210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'supplier_api_key: Zugriffsschlüssel je Firma';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE supplier_api_key (id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, created_by_user_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, key_hash VARCHAR(64) NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_supplier_api_key_hash ON supplier_api_key (key_hash)');
        $this->addSql('CREATE INDEX idx_supplier_api_key_company ON supplier_api_key (supplier_company_id)');
        $this->addSql('CREATE INDEX idx_supplier_api_key_created_by ON supplier_api_key (created_by_user_id)');
        $this->addSql("COMMENT ON COLUMN supplier_api_key.last_used_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN supplier_api_key.revoked_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN supplier_api_key.created_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql('ALTER TABLE supplier_api_key ADD CONSTRAINT fk_supplier_api_key_company FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE supplier_api_key ADD CONSTRAINT fk_supplier_api_key_created_by FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE supplier_api_key');
    }
}
