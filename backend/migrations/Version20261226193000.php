<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** PIN je Person und Gerät statt eines PIN für alle Geräte (Entscheid PO, 2026-12-26). Bisherige PINs entfallen und werden neu gesetzt. */
final class Version20261226193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lager-Geräte: warehouse_device_pin (PIN je Person und Gerät) ersetzt user.devices_pin_hash';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE warehouse_device_pin (id VARCHAR(25) NOT NULL, warehouse_device_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, pin_hash VARCHAR(255) NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_warehouse_device_pin ON warehouse_device_pin (warehouse_device_id, user_id)');
        $this->addSql('CREATE INDEX idx_warehouse_device_pin_user ON warehouse_device_pin (user_id)');
        $this->addSql('ALTER TABLE warehouse_device_pin ADD CONSTRAINT FK_49ACC39AB31896B FOREIGN KEY (warehouse_device_id) REFERENCES warehouse_device (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE warehouse_device_pin ADD CONSTRAINT FK_49ACC39A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE "user" DROP devices_pin_hash');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD devices_pin_hash VARCHAR(255) DEFAULT NULL');
        $this->addSql('DROP TABLE warehouse_device_pin');
    }
}
