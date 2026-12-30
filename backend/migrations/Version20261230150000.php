<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Ein Warenkorb und ein Checkout für den ganzen Shop (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'shop_cart_item, checkout_key an label_order und department_grossanlass_offer_reservation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE shop_cart_item (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, kind VARCHAR(10) NOT NULL, ref_id VARCHAR(25) NOT NULL, quantity INT NOT NULL, copies INT DEFAULT 1 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uq_shop_cart_item ON shop_cart_item (department_id, kind, ref_id, copies)');
        $this->addSql('ALTER TABLE label_order ADD checkout_key VARCHAR(36) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_label_order_checkout ON label_order (checkout_key)');
        $this->addSql('ALTER TABLE department_grossanlass_offer_reservation ADD checkout_key VARCHAR(36) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uq_ga_offer_reservation_checkout ON department_grossanlass_offer_reservation (checkout_key, offer_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uq_ga_offer_reservation_checkout');
        $this->addSql('ALTER TABLE department_grossanlass_offer_reservation DROP checkout_key');
        $this->addSql('DROP INDEX idx_label_order_checkout');
        $this->addSql('ALTER TABLE label_order DROP checkout_key');
        $this->addSql('DROP TABLE shop_cart_item');
    }
}
