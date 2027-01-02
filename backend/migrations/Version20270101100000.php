<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Verlauf für Mitglieder, Department und Sicherheit ins gemeinsame Protokoll: Tabellen log_dep_member und log_system_security, Übernahme
 * von audit_event und admin_join_request_event (ID behält Jahr und Zufallsteil, das Kürzel wird olg bzw. slg, damit app:integrity:check
 * stimmt). Mitgliedschaft und Department gehen nach log_dep_member (ohne IP und Browser),
 * alles andere nach log_system_security. audit_event wird danach nicht mehr beschrieben; admin_join_request_event bleibt, die App rechnet damit.
 */
final class Version20270101100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabellen log_dep_member und log_system_security, Übernahme aus audit_event und admin_join_request_event';
    }

    public function up(Schema $schema): void
    {
        foreach (['log_dep_member' => '', 'log_system_security' => ' ip_address VARCHAR(45) DEFAULT NULL, user_agent VARCHAR(255) DEFAULT NULL,'] as $table => $columns) {
            $this->addSql("CREATE TABLE $table (id VARCHAR(25) NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, actor_user_id VARCHAR(25) DEFAULT NULL, actor_kind VARCHAR(16) NOT NULL, action VARCHAR(64) NOT NULL, subject_type VARCHAR(32) NOT NULL, subject_id VARCHAR(25) NOT NULL, related JSONB NOT NULL, organisation_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) DEFAULT NULL, target_user_id VARCHAR(25) DEFAULT NULL, changes JSON NOT NULL, note TEXT DEFAULT NULL, request_id VARCHAR(25) DEFAULT NULL,$columns PRIMARY KEY(id))");
            $this->addSql("CREATE INDEX idx_{$table}_subject ON $table (subject_type, subject_id, occurred_at)");
            $this->addSql("CREATE INDEX idx_{$table}_department ON $table (department_id, occurred_at)");
            $this->addSql("CREATE INDEX idx_{$table}_actor ON $table (actor_user_id, occurred_at)");
            $this->addSql("CREATE INDEX idx_{$table}_target ON $table (target_user_id, occurred_at)");
            $this->addSql("COMMENT ON COLUMN $table.occurred_at IS '(DC2Type:datetime_immutable)'");
        }
        $this->addSql('CREATE INDEX idx_log_system_security_occurred ON log_system_security (occurred_at)');

        // created_at ist UTC (Container-TZ und date.timezone = UTC); Schlüssel der Mitgliedschaft ist «user:department»
        $this->addSql(<<<'SQL'
            INSERT INTO log_dep_member (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, target_user_id, changes)
            SELECT 'olg' || SUBSTR(e.id, 4), e.created_at, e.actor_user_id, CASE WHEN e.actor_user_id IS NULL THEN 'system' ELSE 'user' END,
                REPLACE(REPLACE(e.action, 'membership_', 'member.'), 'department_', 'department.'),
                CASE e.entity_type WHEN 'membership' THEN 'member' ELSE 'department' END,
                LEFT(SPLIT_PART(e.entity_id, ':', 1), 25), '[]'::jsonb, d.organisation_id, e.department_id, e.target_user_id, e.changes
            FROM audit_event e
            LEFT JOIN department d ON d.id = e.department_id
            WHERE e.entity_type IN ('membership', 'department')
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO log_system_security (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, target_user_id, changes, ip_address, user_agent)
            SELECT 'slg' || SUBSTR(e.id, 4), e.created_at, e.actor_user_id, CASE WHEN e.actor_user_id IS NULL THEN 'system' ELSE 'user' END,
                e.action, LEFT(e.entity_type, 32), LEFT(e.entity_id, 25), '[]'::jsonb, d.organisation_id, e.department_id, e.target_user_id,
                e.changes, e.ip_address, e.user_agent
            FROM audit_event e
            LEFT JOIN department d ON d.id = e.department_id
            WHERE e.entity_type NOT IN ('membership', 'department')
            SQL);
        $this->addSql(<<<'SQL'
            INSERT INTO log_dep_member (id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related,
                organisation_id, department_id, target_user_id, changes)
            SELECT 'olg' || SUBSTR(e.id, 4), e.created_at, e.user_id, 'user', 'admin_join_request.' || e.action, 'admin_join_request', r.id,
                jsonb_build_array(jsonb_build_object('type', 'member', 'id', r.user_id)),
                d.organisation_id, r.assigned_department_id, r.user_id,
                CASE WHEN jsonb_typeof(e.payload::jsonb) = 'object' THEN e.payload ELSE '{}'::json END
            FROM admin_join_request_event e
            JOIN admin_join_request r ON r.id = e.admin_join_request_id
            LEFT JOIN department d ON d.id = r.assigned_department_id
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE log_dep_member');
        $this->addSql('DROP TABLE log_system_security');
    }
}
