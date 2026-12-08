<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Konto ohne eMatChef-Passwort: password nullable, unbekannte Zufallspasswörter (Google/MiData/GA-Helfer) entfernen';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ALTER password DROP NOT NULL');
        // Diese Konten bekamen bei der Anlage ein Zufallspasswort, das niemand kennt. Wer es seither geändert
        // oder zurückgesetzt hat, behält sein Passwort.
        $this->addSql(<<<'SQL'
            UPDATE "user" u SET password = NULL
            WHERE EXISTS (
                SELECT 1 FROM audit_event c
                WHERE c.entity_type = 'user' AND c.entity_id = u.id
                  AND c.action IN ('user_created_self', 'user_created')
                  AND c.changes::jsonb #>> '{source,new}' IN ('google_oauth', 'midata_oauth', 'grossanlass_helper')
            )
            AND NOT EXISTS (
                SELECT 1 FROM audit_event p
                WHERE p.entity_type = 'user' AND p.entity_id = u.id
                  AND p.action IN ('user_password_changed', 'user_password_reset')
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        // Konten ohne Passwort bekommen einen nicht nutzbaren Platzhalter (kein gültiger Hash).
        $this->addSql("UPDATE \"user\" SET password = '!' WHERE password IS NULL");
        $this->addSql('ALTER TABLE "user" ALTER password SET NOT NULL');
    }
}
