<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Bestellanfragen an Lieferantenfirmen (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'supplier_order: Bestellanfragen an Lieferantenfirmen';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE supplier_order (id VARCHAR(25) NOT NULL, status VARCHAR(20) NOT NULL, shipping_cents INT DEFAULT 0 NOT NULL, reply TEXT DEFAULT NULL, delivery_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, department_id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, lines JSON NOT NULL, contact JSON NOT NULL, note TEXT DEFAULT NULL, checkout_key VARCHAR(36) NOT NULL, created_by_user_id VARCHAR(25) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_supplier_order_department ON supplier_order (department_id)');
        $this->addSql('CREATE INDEX idx_supplier_order_company ON supplier_order (supplier_company_id)');
        $this->addSql('CREATE UNIQUE INDEX uq_supplier_order_checkout ON supplier_order (checkout_key, supplier_company_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE supplier_order');
    }
}
