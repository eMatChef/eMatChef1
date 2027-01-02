<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20270102064537 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE department_print_queue_job (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, preset_id VARCHAR(25) NOT NULL, status VARCHAR(16) NOT NULL, title VARCHAR(200) NOT NULL, item_count INT NOT NULL, pdf_path VARCHAR(255) NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, claimed_by_station_id VARCHAR(25) DEFAULT NULL, claimed_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, os_printer_name VARCHAR(255) DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, result_message VARCHAR(500) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_print_queue_job_status ON department_print_queue_job (department_id, status, created_at)');
        $this->addSql('CREATE TABLE department_print_station (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, credential_hash CHAR(64) NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_print_station_department ON department_print_station (department_id, revoked_at)');
        $this->addSql('CREATE TABLE print_station_printer (id VARCHAR(25) NOT NULL, station_id VARCHAR(25) NOT NULL, preset_id VARCHAR(25) NOT NULL, os_printer_name VARCHAR(255) NOT NULL, enabled BOOLEAN DEFAULT true NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_print_station_printer ON print_station_printer (station_id, preset_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('DROP TABLE department_print_queue_job');
        $this->addSql('DROP TABLE department_print_station');
        $this->addSql('DROP TABLE print_station_printer');
    }
}
