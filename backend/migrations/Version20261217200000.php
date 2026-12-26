<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lager-Geräte auf devices. (Entscheid PO, 2026-12-17): gekoppeltes Gerät, persönlicher PIN, Sitzung mit Geräte-Bezug.
 * Kopplungsanfragen teilen die Tabelle der Infoscreens (kind = display | warehouse).
 */
final class Version20261217200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Lager-Geräte: warehouse_device, user.devices_pin_hash, user_session.warehouse_device_id, display_pairing_request.kind/department_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE warehouse_device (
                id VARCHAR(25) NOT NULL,
                department_id VARCHAR(25) NOT NULL,
                name VARCHAR(120) NOT NULL,
                credential_hash CHAR(64) NOT NULL,
                created_by_user_id VARCHAR(25) DEFAULT NULL,
                created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
                last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                last_unlock_user_id VARCHAR(25) DEFAULT NULL,
                last_unlock_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
                PRIMARY KEY(id)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_warehouse_device_department ON warehouse_device (department_id, revoked_at)');
        $this->addSql('ALTER TABLE "user" ADD devices_pin_hash VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE user_session ADD warehouse_device_id VARCHAR(25) DEFAULT NULL');
        $this->addSql("ALTER TABLE display_pairing_request ADD kind VARCHAR(16) DEFAULT 'display' NOT NULL");
        $this->addSql('ALTER TABLE display_pairing_request ADD department_id VARCHAR(25) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE display_pairing_request DROP department_id');
        $this->addSql('ALTER TABLE display_pairing_request DROP kind');
        $this->addSql('ALTER TABLE user_session DROP warehouse_device_id');
        $this->addSql('ALTER TABLE "user" DROP devices_pin_hash');
        $this->addSql('DROP TABLE warehouse_device');
    }
}
