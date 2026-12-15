<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Startseite (Entscheid PO 2026-12-15): Die Texte stehen neu in de.json unter `public.landing` und werden in Weblate übersetzt;
 * bearbeitet wird über den Weg von «Hilfe bearbeiten». Der Datenbankeintrag `landing` behält nur Einstellungen ohne Text
 * (Link des zweiten Buttons, Icons der Karten). Auf prod, staging und dev war der Inhalt noch die unveränderte Vorlage
 * vom 2026-10-26; die Texte gehen also nicht verloren, sie stehen gleichlautend in de.json.
 */
final class Version20261215080000 extends AbstractMigration
{
    private const ICONS = [
        'features.f1' => 'mdi-clipboard-check-outline',
        'features.f2' => 'mdi-account-group-outline',
        'features.f3' => 'mdi-book-sync-outline',
        'features.f4' => 'mdi-warehouse',
        'features.f5' => 'mdi-qrcode-scan',
        'features.f6' => 'mdi-laptop',
        'audiences.a1' => 'mdi-tent',
        'audiences.a2' => 'mdi-flag-outline',
        'audiences.a3' => 'mdi-wrench-outline',
    ];

    public function getDescription(): string
    {
        return 'Startseite: Texte nach de.json (Weblate), site_page landing nur noch Link und Icons';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "UPDATE site_page SET content = json_build_object("
            . "'secondaryCtaPath', COALESCE(content::jsonb -> 'locales' -> 'de' ->> 'secondaryCtaPath', content::jsonb ->> 'secondaryCtaPath', '/faq'),"
            . " 'icons', CAST(:icons AS json)"
            . ") WHERE slug = 'landing' AND content::jsonb -> 'icons' IS NULL",
            ['icons' => json_encode(self::ICONS, \JSON_THROW_ON_ERROR)],
        );
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Die Texte der Startseite stehen jetzt in de.json; die alte Fassung liegt in Version20261026120000.');
    }
}
