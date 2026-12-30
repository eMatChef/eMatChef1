<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Etiketten auf Vorrat drucken: Zeitpunkt des Drucks je Code, damit ein zweiter Druck nur bewusst entsteht (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20261229221500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'public_code.printed_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public_code ADD printed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public_code DROP printed_at');
    }
}
