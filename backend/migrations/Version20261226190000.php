<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Materialumbau M1 (knowledge/06_development/09): Eigentümer, Herkunft und Wert an der Charge. unit_price und invoice_number werden
 * umbenannt (Werte bleiben), die Herkunft folgt aus batch_type; batch_type bleibt bis M2, weil es auch die Buchungsart trägt.
 */
final class Version20261226190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'material_batch: Eigentümer, Herkunft, Wertart, Beleg und geplanter Verkaufspreis';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE material_batch RENAME COLUMN unit_price TO unit_value');
        $this->addSql('ALTER TABLE material_batch RENAME COLUMN invoice_number TO receipt_ref');
        $this->addSql("ALTER TABLE material_batch ADD currency VARCHAR(3) DEFAULT 'CHF' NOT NULL");
        $this->addSql("ALTER TABLE material_batch ADD value_kind VARCHAR(20) DEFAULT 'purchase' NOT NULL");
        $this->addSql('ALTER TABLE material_batch ADD resale_price NUMERIC(12, 2) DEFAULT NULL');
        $this->addSql("ALTER TABLE material_batch ADD owner_kind VARCHAR(20) DEFAULT 'self' NOT NULL");
        $this->addSql('ALTER TABLE material_batch ADD owner_department_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE material_batch ADD owner_address_id VARCHAR(25) DEFAULT NULL');
        $this->addSql("ALTER TABLE material_batch ADD origin VARCHAR(20) DEFAULT 'own' NOT NULL");

        // gleiche Regel wie MaterialBatch::getOrigin()
        $this->addSql(<<<'SQL'
            UPDATE material_batch SET origin = CASE
                WHEN batch_type IN ('loan', 'donation') THEN batch_type
                WHEN batch_type = 'purchase' OR unit_value > 0 OR supplier_id IS NOT NULL THEN 'purchase'
                ELSE 'own' END
            SQL);
        $this->addSql("UPDATE material_batch b SET origin = s.origin FROM material_batch s WHERE b.batch_type = 'split' AND s.id = b.source_batch_id");
        $this->addSql("UPDATE material_batch SET value_kind = CASE origin WHEN 'loan' THEN 'loan' ELSE 'gift' END WHERE origin IN ('loan', 'donation')");
        // Leihen gehören dem bisher erfassten Lieferanten
        $this->addSql("UPDATE material_batch SET owner_kind = 'external', owner_address_id = supplier_id WHERE origin = 'loan'");

        $this->addSql('ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9AD53503B3 FOREIGN KEY (owner_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9AA7DD3630 FOREIGN KEY (owner_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_AEECFE9AD53503B3 ON material_batch (owner_department_id)');
        $this->addSql('CREATE INDEX IDX_AEECFE9AA7DD3630 ON material_batch (owner_address_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE material_batch DROP CONSTRAINT FK_AEECFE9AD53503B3');
        $this->addSql('ALTER TABLE material_batch DROP CONSTRAINT FK_AEECFE9AA7DD3630');
        foreach (['currency', 'value_kind', 'resale_price', 'owner_kind', 'owner_department_id', 'owner_address_id', 'origin'] as $column) {
            $this->addSql("ALTER TABLE material_batch DROP $column");
        }
        $this->addSql('ALTER TABLE material_batch RENAME COLUMN unit_value TO unit_price');
        $this->addSql('ALTER TABLE material_batch RENAME COLUMN receipt_ref TO invoice_number');
    }
}
