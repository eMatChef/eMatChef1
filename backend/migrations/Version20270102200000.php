<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * View log_all: alle log_*-Tabellen mit gleichen Spalten und dem Bereich (`area`), nur zum Lesen (LogService::overview).
 * Ändert eine spätere Migration den Typ einer dieser Spalten, muss sie die View vorher löschen und neu anlegen.
 */
final class Version20270102200000 extends AbstractMigration
{
    private const COLUMNS = 'id, occurred_at, actor_user_id, actor_kind, action, subject_type, subject_id, related, organisation_id, department_id, target_user_id, changes, note';

    public function getDescription(): string
    {
        return 'View log_all über alle Protokolltabellen';
    }

    public function up(Schema $schema): void
    {
        $tables = ['material' => 'log_dep_material', 'activity' => 'log_dep_activity', 'workshop' => 'log_dep_workshop', 'member' => 'log_dep_member', 'security' => 'log_system_security'];
        $parts = [];
        foreach ($tables as $area => $table) {
            $parts[] = "SELECT '$area'::text AS area, " . self::COLUMNS . " FROM $table";
        }
        // Mails haben eigene Spalten; `mail_kind` braucht LogService, um persönliche Mails im Department auszublenden
        $parts[] = "SELECT 'mail'::text, id, occurred_at, NULL::varchar(25), 'system'::varchar(16), ('mail.' || status)::varchar(64), 'mail'::varchar(32), id, '[]'::jsonb,
            organisation_id, department_id, target_user_id, json_build_object('mail_kind', kind, 'recipient', recipient, 'mail_subject', subject), NULL::text FROM log_system_mail";
        $this->addSql('CREATE VIEW log_all AS ' . implode(' UNION ALL ', $parts));
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP VIEW log_all');
    }
}
