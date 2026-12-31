<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ränder und Abstände von vier Avery-Bogen im globalen Katalog (knowledge/02_core/14_Drucken.md).
 *
 * Quellen: encodelabel.com/paper (avery-l7160, avery-l7654, avery-l4743rev, avery-l4716rev), keine Angaben von Avery.
 */
final class Version20261231070000 extends AbstractMigration
{
    /** catalog_key => [bisherige Vorgabe, neue Werte], je oben / links / Abstand waagrecht / Abstand senkrecht in mm */
    private const SHEETS = [
        'avery_l7160' => [[15.15, 9.75, 0, 0], [15.15, 7.20, 2.54, 0]],
        'avery_l6140' => [[21.50, 13.60, 0, 0], [21.43, 9.75, 2.56, 0]],
        'avery_l6107' => [[21.60, 5.90, 0, 0], [21.44, 4.67, 2.50, 0.03]],
        'avery_l4716' => [[28.50, 15.00, 0, 0], [14.43, 7.50, 3.00, 4.00]],
    ];

    public function getDescription(): string
    {
        return 'print_media: Masse der Bogen L7160, L6140, L6107, L4716; Artikelnummer 3424 statt 3655';
    }

    public function up(Schema $schema): void
    {
        foreach (self::SHEETS as $key => [$old, $new]) {
            $this->setGeometry($key, $old, $new);
        }
        $this->rename('3655', '3424');
    }

    public function down(Schema $schema): void
    {
        foreach (self::SHEETS as $key => [$old, $new]) {
            $this->setGeometry($key, $new, $old);
        }
        $this->rename('3424', '3655');
    }

    /**
     * Ändert nur unveränderte Vorgaben, von Hand angepasste Werte bleiben.
     *
     * @param list<float|int> $from
     * @param list<float|int> $to
     */
    private function setGeometry(string $key, array $from, array $to): void
    {
        $this->addSql(
            "UPDATE print_media SET margin_top_mm = ?, margin_left_mm = ?, gap_x_mm = ?, gap_y_mm = ?
             WHERE catalog_key = ? AND scope = 'global'
               AND margin_top_mm = ? AND margin_left_mm = ? AND gap_x_mm = ? AND gap_y_mm = ?",
            [...$to, $key, ...$from],
        );
    }

    /** 105×48 mm mit 12 pro Blatt ist die Nummer 3424; der catalog_key bleibt, Drucker und Layouts hängen an der id. */
    private function rename(string $from, string $to): void
    {
        $this->addSql(
            "UPDATE print_media SET sku = ?, name = REPLACE(name, ?, ?)
             WHERE catalog_key = 'avery_3655' AND scope = 'global' AND sku = ?",
            [$to, $from, $to, $from],
        );
    }
}
