<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Etikettenbestellung: Zeitpunkt von «gedruckt» und «storniert» (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261230080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'label_order.printed_at und cancelled_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_order ADD printed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE label_order ADD cancelled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE label_order DROP printed_at');
        $this->addSql('ALTER TABLE label_order DROP cancelled_at');
    }
}
