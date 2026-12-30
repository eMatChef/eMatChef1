<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Etikettenbestellung: mehrere Etiketten mit demselben Code (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'label_order.copies';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_order ADD copies INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_order DROP copies');
    }
}
