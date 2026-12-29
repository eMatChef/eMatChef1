<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Verlauf für Aktivität und Werkstatt ins gemeinsame Protokoll: Tabellen log_dep_activity und log_dep_workshop, Übernahme von
 * activity_history und workshop_ticket_history (IDs bleiben, Aktion mit Bereich, Kommentare als Notiz, Material und Charge in `related`).
 * Die alten Tabellen bleiben; activity_history führt nur noch den Stand der Kistenchecks, workshop_ticket_history wird nicht mehr beschrieben.
 */
final class Version20261226180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabellen log_dep_activity und log_dep_workshop, Übernahme aus activity_history und workshop_ticket_history';
    }

    public function up(Schema $schema): void
    {
        foreach (['log_dep_activity', 'log_dep_workshop'] as $table) {
            $this->addSql("CREATE TABLE $table (id VARCHAR(25) NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, actor_user_id VARCHAR(25) DEFAULT NULL, actor_kind VARCHAR(16) NOT NULL, action VARCHAR(64) NOT NULL, subject_type VARCHAR(32) NOT NULL, subject_id VARCHAR(25) NOT NULL, related JSONB NOT NULL, organisation_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) DEFAULT NULL, target_user_id VARCHAR(25) DEFAULT NULL, changes JSON NOT NULL, note TEXT DEFAULT NULL, request_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(id))");
            $this->addSql("CREATE INDEX idx_{$table}_subject ON $table (subject_type, subject_id, occurred_at)");
            $this->addSql("CREATE INDEX idx_{$table}_department ON $table (department_id, occurred_at)");
            $this->addSql("CREATE INDEX idx_{$table}_actor ON $table (actor_user_id, occurred_at)");
            $this->addSql("COMMENT ON COLUMN $table.occurred_at IS '(DC2Type:datetime_immutable)'");
        }

        // created_at ist UTC (Container-TZ und date.timezone = UTC)
        $this->addSql(<<<'SQL'
            INSERT INTO log_dep_activity (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, changes, note)
            SELECT h.id,
                h.created_at,
                h.user_id,
                CASE WHEN h.user_id IS NULL THEN 'system' ELSE 'user' END,
                'activity.' || CASE h.action WHEN 'material_items_changed' THEN 'material_changed' ELSE h.action END,
                'activity',
                h.activity_id,
                COALESCE((SELECT jsonb_agg(DISTINCT jsonb_build_object('type', r.type, 'id', r.ref #>> '{}'))
                    FROM (
                        SELECT 'material' AS type, jsonb_path_query(h.changes::jsonb, '$.**.material_item_id') AS ref
                        UNION ALL SELECT 'material', jsonb_path_query(h.changes::jsonb, '$.**.shell_material_item_id')
                        UNION ALL SELECT 'batch', jsonb_path_query(h.changes::jsonb, '$.**.container_batch_id')
                    ) r WHERE jsonb_typeof(r.ref) = 'string' AND r.ref #>> '{}' <> ''), '[]'::jsonb),
                d.organisation_id,
                a.department_id,
                CASE
                    WHEN h.action = 'created' AND h.changes::jsonb IN ('[]'::jsonb, '{}'::jsonb) AND jsonb_typeof(h.snapshot::jsonb) = 'object'
                        THEN COALESCE((SELECT jsonb_object_agg(s.key, jsonb_build_object('old', NULL, 'new', s.value))
                            FROM jsonb_each(h.snapshot::jsonb) s WHERE s.value <> 'null'::jsonb), '{}'::jsonb)::json
                    WHEN h.action = 'consumption_updated' AND jsonb_typeof(h.changes::jsonb) = 'object'
                        THEN (h.changes::jsonb - 'quantity_old' - 'quantity_new' || jsonb_build_object('quantity',
                            jsonb_build_object('old', h.changes::jsonb -> 'quantity_old', 'new', h.changes::jsonb -> 'quantity_new')))::json
                    WHEN h.action = 'status_changed' AND jsonb_typeof(h.changes::jsonb) = 'object' THEN (h.changes::jsonb - 'comment')::json
                    WHEN h.action = 'issue_reported' AND jsonb_typeof(h.changes::jsonb) = 'object' THEN (h.changes::jsonb - 'description')::json
                    ELSE h.changes
                END,
                CASE h.action
                    WHEN 'status_changed' THEN NULLIF(h.changes::jsonb ->> 'comment', '')
                    WHEN 'issue_reported' THEN NULLIF(h.changes::jsonb ->> 'description', '')
                END
            FROM activity_history h
            JOIN activity a ON a.id = h.activity_id
            LEFT JOIN department d ON d.id = a.department_id
            SQL);

        // Abschlüsse haben bisher zusätzlich eigene Einträge im Materialverlauf («Workshop-Ticket #…»): dort nicht doppelt zeigen
        $this->addSql(<<<'SQL'
            INSERT INTO log_dep_workshop (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, changes, note)
            SELECT h.id,
                h.created_at,
                h.user_id,
                CASE WHEN h.user_id IS NULL THEN 'system' ELSE 'user' END,
                'workshop.' || CASE WHEN h.action = 'updated' AND jsonb_exists(h.changes::jsonb, 'strategy') THEN 'triaged' ELSE h.action END,
                'workshop_ticket',
                h.workshop_ticket_id,
                CASE WHEN h.action = 'completed' AND EXISTS (SELECT 1 FROM log_dep_material m
                        WHERE m.subject_type = 'material' AND m.subject_id = t.material_item_id AND m.note LIKE 'Workshop-Ticket #' || t.id || ' %')
                    THEN '[]'::jsonb
                    ELSE jsonb_build_array(jsonb_build_object('type', 'material', 'id', t.material_item_id))
                        || CASE WHEN t.material_batch_id IS NULL THEN '[]'::jsonb ELSE jsonb_build_array(jsonb_build_object('type', 'batch', 'id', t.material_batch_id)) END
                END || CASE WHEN t.activity_id IS NULL THEN '[]'::jsonb ELSE jsonb_build_array(jsonb_build_object('type', 'activity', 'id', t.activity_id)) END,
                d.organisation_id,
                t.department_id,
                CASE WHEN jsonb_typeof(h.changes::jsonb -> 'resolution_notes') = 'string' THEN (h.changes::jsonb - 'resolution_notes')::json ELSE h.changes END,
                CASE WHEN jsonb_typeof(h.changes::jsonb -> 'resolution_notes') = 'string' THEN NULLIF(h.changes::jsonb ->> 'resolution_notes', '') END
            FROM workshop_ticket_history h
            JOIN workshop_ticket t ON t.id = h.workshop_ticket_id
            LEFT JOIN department d ON d.id = t.department_id
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE log_dep_activity');
        $this->addSql('DROP TABLE log_dep_workshop');
    }
}
