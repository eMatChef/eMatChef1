<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Werkstatt-Ticket an einer Kombo: nur einzelne Unterartikel sind betroffen (die Kombo ist bis dahin unvollständig). */
final class Version20261227070000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'workshop_ticket: combo_parts und combo_parts_replaced_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workshop_ticket ADD combo_parts JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE workshop_ticket ADD combo_parts_replaced_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql("COMMENT ON COLUMN workshop_ticket.combo_parts_replaced_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workshop_ticket DROP combo_parts');
        $this->addSql('ALTER TABLE workshop_ticket DROP combo_parts_replaced_at');
    }
}
