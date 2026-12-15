<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Hilfe bearbeiten: Verlauf der Änderungen an Hilfetexten';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE help_text_edit (id VARCHAR(25) NOT NULL, file VARCHAR(16) NOT NULL, text_key VARCHAR(190) NOT NULL, revision INT NOT NULL, value TEXT NOT NULL, base TEXT NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_help_text_edit_revision ON help_text_edit (file, text_key, revision)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE help_text_edit');
    }
}
