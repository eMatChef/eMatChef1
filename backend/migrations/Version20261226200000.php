<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Konditionen der Firma je Favorit (docs/supplier/reparaturen-firmen.md, 4.1). */
final class Version20261226200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'supplier_favorite: Rabatt in % und Standard-Kostendach';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_favorite ADD discount_percent NUMERIC(5, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE supplier_favorite ADD default_cost_cap NUMERIC(10, 2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_favorite DROP discount_percent');
        $this->addSql('ALTER TABLE supplier_favorite DROP default_cost_cap');
    }
}
