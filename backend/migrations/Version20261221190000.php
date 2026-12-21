<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Materialverlauf ins gemeinsame Protokoll: Tabelle log_dep_material und Übernahme von material_history
 * (IDs bleiben, Aktion mit Bereich, gesetzte Felder des Snapshots eines «Erstellt» als Änderungen null → Wert, `reason` als Notiz,
 * Charge in `related`). material_history bleibt bestehen und wird nicht mehr beschrieben.
 */
final class Version20261221190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabelle log_dep_material, Übernahme aus material_history';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE log_dep_material (id VARCHAR(25) NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, actor_user_id VARCHAR(25) DEFAULT NULL, actor_kind VARCHAR(16) NOT NULL, action VARCHAR(64) NOT NULL, subject_type VARCHAR(32) NOT NULL, subject_id VARCHAR(25) NOT NULL, related JSONB NOT NULL, organisation_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) DEFAULT NULL, target_user_id VARCHAR(25) DEFAULT NULL, changes JSON NOT NULL, note TEXT DEFAULT NULL, request_id VARCHAR(32) DEFAULT NULL, PRIMARY KEY(id))");
        $this->addSql('CREATE INDEX idx_log_dep_material_subject ON log_dep_material (subject_type, subject_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_log_dep_material_department ON log_dep_material (department_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_log_dep_material_actor ON log_dep_material (actor_user_id, occurred_at)');
        $this->addSql("COMMENT ON COLUMN log_dep_material.occurred_at IS '(DC2Type:datetime_immutable)'");

        // created_at ist UTC (Container-TZ und date.timezone = UTC)
        $this->addSql(<<<'SQL'
            INSERT INTO log_dep_material (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, changes, note)
            SELECT h.id,
                h.created_at,
                h.user_id,
                CASE WHEN h.user_id IS NULL THEN 'system' ELSE 'user' END,
                CASE h.action
                    WHEN 'batch_added' THEN 'batch.added'
                    WHEN 'batch_updated' THEN 'batch.updated'
                    WHEN 'batch_moved' THEN 'batch.moved'
                    WHEN 'split_serialized' THEN 'batch.split'
                    ELSE 'material.' || h.action
                END,
                'material',
                h.material_item_id,
                CASE WHEN b.batch_id IS NULL THEN '[]'::jsonb
                    ELSE jsonb_build_array(jsonb_build_object('type', 'batch', 'id', b.batch_id)) END,
                d.organisation_id,
                m.department_id,
                CASE
                    WHEN h.action = 'created' AND h.changes::jsonb = '[]'::jsonb AND jsonb_typeof(h.snapshot::jsonb) = 'object'
                        THEN COALESCE((SELECT jsonb_object_agg(s.key, jsonb_build_object('old', NULL, 'new', s.value))
                            FROM jsonb_each(h.snapshot::jsonb) s WHERE s.value <> 'null'::jsonb), '{}'::jsonb)::json
                    WHEN jsonb_typeof(h.changes::jsonb) = 'object' THEN (h.changes::jsonb - 'reason')::json
                    ELSE h.changes
                END,
                CASE WHEN jsonb_typeof(h.changes::jsonb -> 'reason') = 'string' THEN h.changes::jsonb ->> 'reason' END
            FROM material_history h
            JOIN material_item m ON m.id = h.material_item_id
            LEFT JOIN department d ON d.id = m.department_id
            CROSS JOIN LATERAL (SELECT COALESCE(
                h.changes::jsonb #>> '{batch_id,new}',
                CASE WHEN jsonb_typeof(h.changes::jsonb -> 'batch_id') = 'string' THEN h.changes::jsonb ->> 'batch_id' END,
                h.changes::jsonb #>> '{source_batch_id,new}'
            ) AS batch_id) b
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE log_dep_material');
    }
}
