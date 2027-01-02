<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Druckkorb: Anzahl physischer Kopien je Eintrag (#581). */
final class Version20270102074752 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'print_task_item: Spalte print_quantity (Standard 1)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE print_task_item ADD COLUMN print_quantity INT NOT NULL DEFAULT 1');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE print_task_item DROP COLUMN print_quantity');
    }
}
