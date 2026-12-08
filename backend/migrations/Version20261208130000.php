<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Login mit Passkey ohne Passwort: einmalige WebAuthn-Challenges';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE passkey_login_challenge (id VARCHAR(25) NOT NULL, challenge_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_passkey_login_challenge ON passkey_login_challenge (challenge_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE passkey_login_challenge');
    }
}
