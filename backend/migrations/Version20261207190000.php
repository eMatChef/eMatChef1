<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Passkeys als zweiter Faktor: Tabelle user_passkey, offene WebAuthn-Challenge je Sitzung';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_passkey (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, credential VARCHAR(1400) NOT NULL, record JSON NOT NULL, name VARCHAR(80) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_user_passkey_user ON user_passkey (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_passkey_credential ON user_passkey (credential)');
        $this->addSql('ALTER TABLE user_passkey ADD CONSTRAINT FK_58882A76A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE user_session ADD webauthn_challenge VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE user_session ADD webauthn_challenge_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_session DROP webauthn_challenge_expires_at');
        $this->addSql('ALTER TABLE user_session DROP webauthn_challenge');
        $this->addSql('DROP TABLE user_passkey');
    }
}
