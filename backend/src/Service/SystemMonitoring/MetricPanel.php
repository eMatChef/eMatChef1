<?php

declare(strict_types=1);

namespace App\Service\SystemMonitoring;

/**
 * Ein Feld der Anzeige: `stat` = ein Wert, `series` = Verlauf, `table` = eine Zeile je Kombination der `labels`,
 * eine Spalte je Abfrage. Der Titel steht im Frontend unter `systemMonitoring.panels.<id>`.
 */
final readonly class MetricPanel
{
    public const KIND_STAT = 'stat';
    public const KIND_SERIES = 'series';
    public const KIND_TABLE = 'table';

    /**
     * @param list<MetricQuery> $queries
     * @param list<string>      $labels Labels, die an den Browser gehen; alle anderen werden verworfen
     * @param list<string>      $hiddenLabels Unterscheiden Zeilen, werden aber nicht angezeigt
     * @param int               $minRange Kürzester Zeitraum für `{range}`, z. B. bei stündlich verdichteten Werten
     * @param int|null          $maxRange Längster Zeitraum für `{range}` in Sekunden, damit teure Abfragen schnell bleiben
     */
    public function __construct(
        public string $id,
        public string $kind,
        public array $queries,
        public array $labels = [],
        public array $hiddenLabels = [],
        public ?int $maxRange = null,
        public int $minRange = 60,
    ) {
    }
}
