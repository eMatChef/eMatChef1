<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sicherheitsmails: Die Mail bei Anmeldung auf einem neuen Gerät lässt sich im Profil abschalten (Standard an,
 * auch für bestehende Benutzer). Die übrigen Sicherheitsmails sind nicht abschaltbar und brauchen keine Spalte.
 */
final class Version20261220180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Benutzer: notify_new_device_login (Sicherheitsmail bei neuem Gerät, Standard an)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD notify_new_device_login BOOLEAN DEFAULT true NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP notify_new_device_login');
    }
}
