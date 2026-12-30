<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Beschriftete Etiketten im Shop: Vorlage am Produkt, Positionen, Herkunft des Etiketts am Code (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'label_product.template, label_order.named_codes, label_item, public_code.label_origin';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_product ADD template VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE label_order ADD named_codes INT DEFAULT NULL');
        $this->addSql('CREATE TABLE label_item (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, order_id VARCHAR(25) DEFAULT NULL, product_id VARCHAR(25) NOT NULL, entity_type VARCHAR(32) NOT NULL, entity_id VARCHAR(25) NOT NULL, copies INT NOT NULL, snapshot JSON DEFAULT NULL, public_code VARCHAR(18) DEFAULT NULL, previous_origin VARCHAR(16) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_label_item_order ON label_item (order_id)');
        $this->addSql('CREATE INDEX idx_label_item_product ON label_item (product_id)');
        $this->addSql('CREATE UNIQUE INDEX uq_label_item_cart ON label_item (department_id, entity_type, entity_id, product_id) WHERE (order_id IS NULL)');
        $this->addSql('ALTER TABLE label_item ADD CONSTRAINT fk_label_item_order FOREIGN KEY (order_id) REFERENCES label_order (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE label_item ADD CONSTRAINT fk_label_item_product FOREIGN KEY (product_id) REFERENCES label_product (id) NOT DEFERRABLE');
        // Bestehende Codes bleiben ohne Angabe («unbekannt»); nur ein zugeordnetes Vorratsetikett ist sicher geliefert.
        $this->addSql('ALTER TABLE public_code ADD label_origin VARCHAR(16) DEFAULT NULL');
        $this->addSql("UPDATE public_code SET label_origin = 'delivered' WHERE block_id IS NOT NULL AND status = 'active'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public_code DROP label_origin');
        $this->addSql('DROP TABLE label_item');
        $this->addSql('ALTER TABLE label_order DROP named_codes');
        $this->addSql('ALTER TABLE label_product DROP template');
    }
}
