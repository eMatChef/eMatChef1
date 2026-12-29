<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Inventur mit eigenen Positionen statt `inventory_task.lines_json` und Kontrollen von Kisten und Kombos (material_check).
 * Bestehende Positionen werden übernommen; sie hatten keinen Lagerort und gelten darum für alle Orte (`place_key = 'all'`).
 * Frühere Kistenchecks aus activity_history werden zu Kontrollen und stehen im Verlauf des Materials.
 */
final class Version20261227190000 extends AbstractMigration
{
    /** Nach dem Präfix 17 Zeichen, mit Jahr 4 Stellen Jahr und 13 Zeichen (IdRegistry); der Bezug auf die Zeile erzwingt neue Zufallszeichen. */
    private const RANDOM = "(SELECT string_agg(substr('0123456789abcdefghjkmnpqrstvwxyz', 1 + floor(random() * 32)::int, 1), '') FROM generate_series(1, %d) WHERE %s IS NOT NULL)";

    public function getDescription(): string
    {
        return 'inventory_task_line statt lines_json, material_check mit früheren Kistenchecks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory_task_line (id VARCHAR(25) NOT NULL, inventory_task_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) DEFAULT NULL, material_batch_id VARCHAR(25) DEFAULT NULL, counted_by_user_id VARCHAR(25) DEFAULT NULL, material_name VARCHAR(160) NOT NULL, place_key VARCHAR(40) NOT NULL, place_label VARCHAR(400) NOT NULL, expected_qty INT NOT NULL, away_qty INT DEFAULT 0 NOT NULL, counted_qty INT DEFAULT NULL, put_back_qty INT DEFAULT 0 NOT NULL, counted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, reason VARCHAR(20) DEFAULT NULL, reason_note TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_inventory_task_line_task ON inventory_task_line (inventory_task_id)');
        $this->addSql('CREATE INDEX idx_inventory_task_line_item ON inventory_task_line (material_item_id)');
        $this->addSql('CREATE INDEX idx_inventory_task_line_batch ON inventory_task_line (material_batch_id)');
        $this->addSql('CREATE INDEX idx_inventory_task_line_user ON inventory_task_line (counted_by_user_id)');
        $this->addSql("COMMENT ON COLUMN inventory_task_line.counted_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql('ALTER TABLE inventory_task_line ADD CONSTRAINT fk_inventory_task_line_task FOREIGN KEY (inventory_task_id) REFERENCES inventory_task (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inventory_task_line ADD CONSTRAINT fk_inventory_task_line_item FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inventory_task_line ADD CONSTRAINT fk_inventory_task_line_batch FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE inventory_task_line ADD CONSTRAINT fk_inventory_task_line_user FOREIGN KEY (counted_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql('ALTER TABLE inventory_task ADD scope JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE inventory_task ADD completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN inventory_task.completed_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("UPDATE inventory_task SET completed_at = updated_at WHERE status = 'completed'");
        // Wer gezählt hat, stand bisher nicht in der Zeile; bekannt ist nur der letzte Stand der Aufgabe
        $this->addSql(sprintf(<<<'SQL'
            INSERT INTO inventory_task_line (id, inventory_task_id, material_item_id, material_name, place_key, place_label, expected_qty, counted_qty, counted_at, reason, reason_note)
            SELECT 'mil' || %s, t.id, m.id,
                LEFT(COALESCE(NULLIF(l.line ->> 'material_name', ''), m.name, '–'), 160), 'all', 'Alle Lagerorte',
                ROUND(COALESCE((l.line ->> 'expected_qty')::numeric, 0))::int,
                ROUND((l.line ->> 'counted_qty')::numeric)::int,
                CASE WHEN l.line ->> 'counted_qty' IS NOT NULL THEN t.updated_at END,
                CASE WHEN NULLIF(l.line ->> 'notes', '') IS NOT NULL THEN 'other' END,
                NULLIF(l.line ->> 'notes', '')
            FROM inventory_task t
            CROSS JOIN LATERAL jsonb_array_elements(CASE WHEN jsonb_typeof(t.lines_json::jsonb -> 'lines') = 'array' THEN t.lines_json::jsonb -> 'lines' ELSE '[]'::jsonb END) AS l(line)
            LEFT JOIN material_item m ON m.id = l.line ->> 'material_item_id'
            SQL, sprintf(self::RANDOM, 17, 'l.line')));
        $this->addSql('ALTER TABLE inventory_task DROP lines_json');

        $this->addSql('CREATE TABLE material_check (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, container_batch_id VARCHAR(25) DEFAULT NULL, activity_id VARCHAR(25) DEFAULT NULL, inventory_task_id VARCHAR(25) DEFAULT NULL, checked_by_user_id VARCHAR(25) DEFAULT NULL, occasion VARCHAR(20) NOT NULL, result VARCHAR(20) NOT NULL, lightweight BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_material_check_department ON material_check (department_id)');
        $this->addSql('CREATE INDEX idx_material_check_item ON material_check (material_item_id, created_at)');
        $this->addSql('CREATE INDEX idx_material_check_container ON material_check (container_batch_id)');
        $this->addSql('CREATE INDEX idx_material_check_activity ON material_check (activity_id)');
        $this->addSql('CREATE INDEX idx_material_check_task ON material_check (inventory_task_id)');
        $this->addSql('CREATE INDEX idx_material_check_user ON material_check (checked_by_user_id)');
        $this->addSql("COMMENT ON COLUMN material_check.created_at IS '(DC2Type:datetime_immutable)'");
        foreach ([
            'department' => ['department_id', 'department', 'CASCADE'],
            'item' => ['material_item_id', 'material_item', 'CASCADE'],
            'container' => ['container_batch_id', 'material_batch', 'CASCADE'],
            'activity' => ['activity_id', 'activity', 'SET NULL'],
            'task' => ['inventory_task_id', 'inventory_task', 'SET NULL'],
            'user' => ['checked_by_user_id', '"user"', 'SET NULL'],
        ] as $name => [$column, $table, $onDelete]) {
            $this->addSql(sprintf('ALTER TABLE material_check ADD CONSTRAINT fk_material_check_%s FOREIGN KEY (%s) REFERENCES %s (id) ON DELETE %s NOT DEFERRABLE INITIALLY IMMEDIATE', $name, $column, $table, $onDelete));
        }

        $this->addSql(sprintf(<<<'SQL'
            INSERT INTO material_check (id, department_id, material_item_id, container_batch_id, activity_id, checked_by_user_id, occasion, result, created_at)
            SELECT 'mck' || to_char(h.created_at, 'YYYY') || %s, m.department_id, m.id, b.id, h.activity_id, h.user_id,
                CASE h.changes::jsonb ->> 'check_leg' WHEN 'return' THEN 'return' WHEN 'warehouse_store' THEN 'store' ELSE 'issue' END,
                CASE WHEN h.changes::jsonb ->> 'result' = 'ok' THEN 'complete' ELSE 'deviations' END,
                h.created_at
            FROM activity_history h
            JOIN material_item m ON m.id = h.changes::jsonb ->> 'shell_material_item_id'
            LEFT JOIN material_batch b ON b.id = h.changes::jsonb ->> 'container_batch_id'
            WHERE h.action = 'pack_crate_check'
            SQL, sprintf(self::RANDOM, 13, 'h.id')));
        $this->addSql(sprintf(<<<'SQL'
            INSERT INTO log_dep_material (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related, organisation_id, department_id, changes)
            SELECT 'mlg' || to_char(c.created_at, 'YYYY') || %s, c.created_at, c.checked_by_user_id,
                CASE WHEN c.checked_by_user_id IS NULL THEN 'system' ELSE 'user' END,
                'material.checked', 'material', c.material_item_id,
                CASE WHEN c.container_batch_id IS NULL THEN '[]'::jsonb ELSE jsonb_build_array(jsonb_build_object('type', 'batch', 'id', c.container_batch_id)) END
                    || CASE WHEN c.activity_id IS NULL THEN '[]'::jsonb ELSE jsonb_build_array(jsonb_build_object('type', 'activity', 'id', c.activity_id)) END,
                d.organisation_id, c.department_id,
                json_build_object('check.occasion', json_build_object('old', NULL, 'new', c.occasion), 'check.result', json_build_object('old', NULL, 'new', c.result))
            FROM material_check c
            JOIN department d ON d.id = c.department_id
            SQL, sprintf(self::RANDOM, 13, 'c.id')));
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM log_dep_material WHERE action IN ('material.checked', 'material.unchecked')");
        $this->addSql('DROP TABLE material_check');
        $this->addSql("ALTER TABLE inventory_task ADD lines_json JSON DEFAULT '{\"lines\": []}' NOT NULL");
        $this->addSql(<<<'SQL'
            UPDATE inventory_task t SET lines_json = json_build_object('lines', (
                SELECT json_agg(json_strip_nulls(json_build_object('id', l.id, 'material_item_id', l.material_item_id, 'material_name', l.material_name,
                    'expected_qty', l.expected_qty, 'counted_qty', l.counted_qty, 'notes', l.reason_note)))
                FROM inventory_task_line l WHERE l.inventory_task_id = t.id))
            WHERE EXISTS (SELECT 1 FROM inventory_task_line l WHERE l.inventory_task_id = t.id)
            SQL);
        $this->addSql('ALTER TABLE inventory_task ALTER lines_json DROP DEFAULT');
        $this->addSql('ALTER TABLE inventory_task DROP scope');
        $this->addSql('ALTER TABLE inventory_task DROP completed_at');
        $this->addSql('DROP TABLE inventory_task_line');
    }
}
