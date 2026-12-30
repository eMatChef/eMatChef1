<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Etikettenservice: Produkte mit Preisen und Bestellungen der Departments (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261229233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'label_product und label_order';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE label_product (id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, size VARCHAR(10) NOT NULL, prices JSON NOT NULL, shipping_cents INT NOT NULL, active BOOLEAN NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE TABLE label_order (id VARCHAR(25) NOT NULL, block_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) NOT NULL, product_name VARCHAR(120) NOT NULL, size VARCHAR(10) NOT NULL, quantity INT NOT NULL, price_cents INT NOT NULL, shipping_cents INT NOT NULL, address TEXT NOT NULL, status VARCHAR(20) NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, accepted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, shipped_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, received_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, paid_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_67372596E9ED820C ON label_order (block_id)');
        $this->addSql('CREATE INDEX idx_label_order_department ON label_order (department_id)');
        $this->addSql('CREATE INDEX idx_label_order_status ON label_order (status)');
        $this->addSql('ALTER TABLE label_order ADD CONSTRAINT FK_67372596E9ED820C FOREIGN KEY (block_id) REFERENCES public_code_block (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE label_order');
        $this->addSql('DROP TABLE label_product');
    }
}
