<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Layouteditor: eigene Masse, gespeicherte Schrift und Standard je Verwendungszweck
 * (Issue #583, knowledge/02_core/14_Drucken.md).
 */
final class Version20270102120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'print_layout: default_for, text_bold, text_align, eigene Etikettenmasse';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE print_layout ADD COLUMN IF NOT EXISTS default_for VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE print_layout ADD COLUMN IF NOT EXISTS text_bold BOOLEAN NOT NULL DEFAULT false');
        $this->addSql("ALTER TABLE print_layout ADD COLUMN IF NOT EXISTS text_align VARCHAR(10) NOT NULL DEFAULT 'left'");
        $this->addSql('ALTER TABLE print_layout ADD COLUMN IF NOT EXISTS label_width_mm NUMERIC(8, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE print_layout ADD COLUMN IF NOT EXISTS label_height_mm NUMERIC(8, 2) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_print_layout_default_for ON print_layout (department_id, default_for) WHERE default_for IS NOT NULL AND department_id IS NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS uniq_print_layout_default_for');
        $this->addSql('ALTER TABLE print_layout DROP COLUMN IF EXISTS default_for');
        $this->addSql('ALTER TABLE print_layout DROP COLUMN IF EXISTS text_bold');
        $this->addSql('ALTER TABLE print_layout DROP COLUMN IF EXISTS text_align');
        $this->addSql('ALTER TABLE print_layout DROP COLUMN IF EXISTS label_width_mm');
        $this->addSql('ALTER TABLE print_layout DROP COLUMN IF EXISTS label_height_mm');
    }
}