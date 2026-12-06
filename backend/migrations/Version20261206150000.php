<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'OAuth-Anbieter-Konfiguration (MiData) durch Superadmin, Secret verschlüsselt';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE oauth_provider_setting (provider VARCHAR(32) NOT NULL, enabled BOOLEAN DEFAULT false NOT NULL, issuer VARCHAR(255) NOT NULL, client_id VARCHAR(255) NOT NULL, client_secret_encrypted TEXT DEFAULT NULL, redirect_uri VARCHAR(255) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_by_user_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(provider))');
        $this->addSql('CREATE INDEX IDX_40E72C8A2793CC5E ON oauth_provider_setting (updated_by_user_id)');
        $this->addSql('ALTER TABLE oauth_provider_setting ADD CONSTRAINT FK_40E72C8A2793CC5E FOREIGN KEY (updated_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE oauth_provider_setting');
    }
}
