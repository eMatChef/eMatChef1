<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Druckaufträge einer Person zuweisen (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'label_order.assigned_user_id und assigned_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_order ADD assigned_user_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE label_order ADD assigned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_label_order_assigned ON label_order (assigned_user_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_label_order_assigned');
        $this->addSql('ALTER TABLE label_order DROP assigned_user_id');
        $this->addSql('ALTER TABLE label_order DROP assigned_at');
    }
}
