<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Verkauf im Bewegungsbuch: Wert je Stück, Verkaufspreis und Käufer (knowledge/02_core/07_Material-Bestand-und-Chargen.md). */
final class Version20261227230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'material_movement: unit_value, sale_price und buyer_address_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE material_movement ADD unit_value NUMERIC(12, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE material_movement ADD sale_price NUMERIC(12, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE material_movement ADD buyer_address_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_material_movement_buyer ON material_movement (buyer_address_id)');
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_buyer FOREIGN KEY (buyer_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE material_movement DROP CONSTRAINT fk_material_movement_buyer');
        $this->addSql('DROP INDEX idx_material_movement_buyer');
        $this->addSql('ALTER TABLE material_movement DROP unit_value');
        $this->addSql('ALTER TABLE material_movement DROP sale_price');
        $this->addSql('ALTER TABLE material_movement DROP buyer_address_id');
    }
}
