<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Versandprotokoll der System-Mails als Tabelle (ersetzt var/app/mail_send_log.json; alte Einträge werden nicht übernommen).
 * Ohne Fremdschlüssel: das Protokoll bleibt, wenn Benutzer, Department oder Organisation gelöscht werden; Löschen nach 180 Tagen.
 */
final class Version20261220170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabelle log_system_mail (Versandprotokoll der System-Mails mit Mail-ID)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE log_system_mail (id VARCHAR(25) NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, kind VARCHAR(64) NOT NULL, recipient VARCHAR(190) NOT NULL, subject VARCHAR(200) NOT NULL, status VARCHAR(16) NOT NULL, error VARCHAR(255) DEFAULT NULL, target_user_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) DEFAULT NULL, organisation_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_log_system_mail_occurred ON log_system_mail (occurred_at)');
        $this->addSql('CREATE INDEX idx_log_system_mail_user ON log_system_mail (target_user_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_log_system_mail_department ON log_system_mail (department_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_log_system_mail_organisation ON log_system_mail (organisation_id, occurred_at)');
        $this->addSql("COMMENT ON COLUMN log_system_mail.occurred_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE log_system_mail');
    }
}
