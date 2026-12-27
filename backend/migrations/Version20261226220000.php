<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Bewegungsbuch: Tabelle material_movement und eine Eröffnungsbuchung je bestehender Charge mit ihrer heutigen Menge
 * (knowledge/02_core/07_Material-Bestand-und-Chargen.md). material_batch.qty bleibt unverändert.
 */
final class Version20261226220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'material_movement: Bewegungsbuch mit Eröffnungsbuchungen';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE material_movement (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, material_batch_id VARCHAR(25) NOT NULL, reverses_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, kind VARCHAR(20) NOT NULL, qty INT NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, reason TEXT DEFAULT NULL, ref_type VARCHAR(32) DEFAULT NULL, ref_id VARCHAR(40) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_material_movement_item ON material_movement (material_item_id, created_at)');
        $this->addSql('CREATE INDEX idx_material_movement_batch ON material_movement (material_batch_id, created_at)');
        $this->addSql('CREATE INDEX idx_material_movement_department ON material_movement (department_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_material_movement_user ON material_movement (created_by_user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_material_movement_reverses ON material_movement (reverses_id)');
        $this->addSql("COMMENT ON COLUMN material_movement.occurred_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN material_movement.created_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_department FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_item FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_batch FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_reverses FOREIGN KEY (reverses_id) REFERENCES material_movement (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE material_movement ADD CONSTRAINT fk_material_movement_user FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        // ID nach dem Präfix-Register: mmv + Jahr + 13 Zeichen; der Bezug auf b.id erzwingt neue Zufallszeichen je Zeile
        $this->addSql(<<<'SQL'
            INSERT INTO material_movement (id, department_id, material_item_id, material_batch_id, kind, qty, occurred_at, created_at)
            SELECT 'mmv' || to_char(now() AT TIME ZONE 'UTC', 'YYYY')
                    || (SELECT string_agg(substr('0123456789abcdefghjkmnpqrstvwxyz', 1 + floor(random() * 32)::int, 1), '')
                        FROM generate_series(1, 13) WHERE b.id IS NOT NULL),
                m.department_id, m.id, b.id, 'opening', b.qty, now() AT TIME ZONE 'UTC', now() AT TIME ZONE 'UTC'
            FROM material_batch b
            JOIN material_item m ON m.id = b.material_item_id
            WHERE b.qty <> 0
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE material_movement');
    }
}
