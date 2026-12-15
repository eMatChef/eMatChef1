<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Startseite: Bereich «Für wen ist eMatChef?» in den gespeicherten Landing-Inhalt ergänzen
 * (ersetzt den fest codierten Block «Öffentliche QR-Seiten»). Bestehende Texte bleiben unverändert;
 * nur wo der Block fehlt, wird die Vorlage eingetragen.
 */
final class Version20261215080000 extends AbstractMigration
{
    private const AUDIENCES = [
        'de' => [
            'title' => 'Für wen ist eMatChef?',
            'items' => [
                ['icon' => 'mdi-tent', 'title' => 'Abteilungen und Vereine', 'text' => 'Material, Lagerorte und Buchungen der ganzen Abteilung an einem Ort — vom Samstagnachmittag bis zum Sommerlager.'],
                ['icon' => 'mdi-flag-outline', 'title' => 'Grossanlässe', 'text' => 'Helfer einteilen, Ausweise mit QR drucken und Bauprojekte mit Material und Transport planen.'],
                ['icon' => 'mdi-wrench-outline', 'title' => 'Werkstatt', 'text' => 'Reparaturen erfassen und verfolgen: Der Code klebt am Teil, der Status ist jederzeit sichtbar.'],
            ],
        ],
        'en' => [
            'title' => 'Who is eMatChef for?',
            'items' => [
                ['icon' => 'mdi-tent', 'title' => 'Groups and clubs', 'text' => 'Materials, storage locations and bookings of the whole group in one place — from Saturday activities to summer camp.'],
                ['icon' => 'mdi-flag-outline', 'title' => 'Large events', 'text' => 'Assign helpers, print badges with QR codes and plan build projects with materials and transport.'],
                ['icon' => 'mdi-wrench-outline', 'title' => 'Workshop', 'text' => 'Record and track repairs: the code sits on the item, the status is always visible.'],
            ],
        ],
        'fr' => [
            'title' => 'Pour qui est eMatChef ?',
            'items' => [
                ['icon' => 'mdi-tent', 'title' => 'Groupes et associations', 'text' => 'Matériel, emplacements et réservations de tout le groupe au même endroit — du samedi après-midi au camp d’été.'],
                ['icon' => 'mdi-flag-outline', 'title' => 'Grandes manifestations', 'text' => 'Répartir les bénévoles, imprimer des badges avec QR et planifier les chantiers avec matériel et transport.'],
                ['icon' => 'mdi-wrench-outline', 'title' => 'Atelier', 'text' => 'Saisir et suivre les réparations : le code est collé sur la pièce, le statut est toujours visible.'],
            ],
        ],
    ];

    public function getDescription(): string
    {
        return 'Startseite: Bereich «Für wen ist eMatChef?» im Landing-Inhalt ergänzen';
    }

    public function up(Schema $schema): void
    {
        $de = json_encode(self::AUDIENCES['de'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        // Oberste Ebene (Legacy-Leser) und jede vorhandene Sprache, nur wo «audiences» noch fehlt.
        $this->addSql(
            "UPDATE site_page SET content = (content::jsonb || jsonb_build_object('audiences', CAST(:de AS jsonb)))::json WHERE slug = 'landing' AND content::jsonb -> 'audiences' IS NULL",
            ['de' => $de],
        );
        foreach (self::AUDIENCES as $locale => $block) {
            $this->addSql(
                "UPDATE site_page SET content = jsonb_set(content::jsonb, ARRAY['locales', CAST(:loc AS text), 'audiences'], CAST(:block AS jsonb))::json"
                . " WHERE slug = 'landing' AND jsonb_typeof(content::jsonb -> 'locales' -> CAST(:loc AS text)) = 'object'"
                . " AND content::jsonb -> 'locales' -> CAST(:loc AS text) -> 'audiences' IS NULL",
                ['loc' => $locale, 'block' => json_encode($block, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE site_page SET content = (content::jsonb - 'audiences')::json WHERE slug = 'landing'");
        foreach (array_keys(self::AUDIENCES) as $locale) {
            $this->addSql(
                "UPDATE site_page SET content = (content::jsonb #- ARRAY['locales', CAST(:loc AS text), 'audiences'])::json WHERE slug = 'landing'",
                ['loc' => $locale],
            );
        }
    }
}
