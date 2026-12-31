<?php

namespace App\Service;

use App\Entity\Activity;

/**
 * SQL-Bausteine für Material-Reservierungen in der Verfügbarkeits-API.
 *
 * Zwei Ebenen (siehe docs/activities/material-pipeline.md):
 * 1. Bestell-Reservierung (draft…approved): activity_item.quantity, nur bei Zeitraum-Overlap
 * 2. Physische Sperre (packing…returned): GREATEST(packed, returned, issued) − stored.
 *    Bei Zeitraum-Abfrage nur wenn Planungszeitraum der blockierenden Aktivität überlappt
 *    (Material von früherem Event zählt für spätere Events nicht, sobald Planung nicht kollidiert).
 *    Ohne Zeitraum-Abfrage: alle offenen Pipeline-Mengen.
 *    Aktivitäts-Status «completed» beeinflusst die Verfügbarkeit nicht.
 */
final class MaterialAvailabilityReservationQuery
{
    /** @return list<string> */
    public static function orderReservationStatuses(): array
    {
        return [
            Activity::STATUS_DRAFT,
            Activity::STATUS_SUBMITTED,
            Activity::STATUS_APPROVED,
        ];
    }

    /** @return list<string> */
    public static function pipelineLockStatuses(): array
    {
        return [
            Activity::STATUS_PACKING,
            Activity::STATUS_PACKED,
            Activity::STATUS_AT_EVENT,
            Activity::STATUS_RETURNED,
        ];
    }

    /**
     * LATERAL-Subquery: reserved_qty pro material_item.
     *
     * @param bool $withPeriodOverlap Bestell-Reservierung nur wenn Abfrage einen Zeitraum hat
     * @param string $excludeGuestShareSql optionale Bedingung auf `gs`, um eine Gast-Zusage selbst nicht mitzuzählen
     */
    public static function lateralReservedQtySql(bool $withPeriodOverlap, string $excludeActivitySql, string $excludeGuestShareSql = ''): string
    {
        $orderStatuses = self::sqlInList(self::orderReservationStatuses());
        $pipelineStatuses = self::sqlInList(self::pipelineLockStatuses());

        $periodOverlapSql = $withPeriodOverlap
            ? 'AND (COALESCE(a.planning_start, a.usage_start) < :end_date)
               AND (COALESCE(a.planning_end, a.usage_end) > :start_date)'
            : 'AND FALSE';

        $pipelinePeriodOverlapSql = $withPeriodOverlap
            ? $periodOverlapSql
            : '';

        $pipelineLockQty = self::pipelineLockQtyCaseSql('pi');

        // Angenommene Gast-Zusagen eines Grossanlasses (Leihe) blockieren die Menge im Eigentümer-Department, solange die
        // Charge besteht und nicht zurückgegeben ist. Ohne Fenster an der Zusage gilt sie unbegrenzt; Löschen der Charge
        // (FK SET NULL) oder Rückgabe an die Firma gibt die Menge frei. Dieselbe Rechnung für Aktivitäten und Grossanlass.
        $guestPeriodSql = $withPeriodOverlap
            ? 'AND (gs.starts_at IS NULL OR gs.starts_at < :end_date) AND (gs.ends_at IS NULL OR gs.ends_at > :start_date)'
            : '';

        return <<<SQL
LEFT JOIN LATERAL (
    SELECT COALESCE(SUM(part.qty), 0) AS reserved_qty
    FROM (
        SELECT ai.quantity AS qty
        FROM activity_item ai
        INNER JOIN activity a ON a.id = ai.activity_id
        WHERE ai.material_item_id = mi.id
          AND a.deleted_at IS NULL
          AND COALESCE(a.onboarding_sandbox, false) = false
          AND a.status IN ({$orderStatuses})
          {$periodOverlapSql}
          {$excludeActivitySql}

        UNION ALL

        SELECT
            {$pipelineLockQty} AS qty
        FROM activity_pack_item pi
        INNER JOIN activity a ON a.id = pi.activity_id
        WHERE pi.material_item_id = mi.id
          AND a.deleted_at IS NULL
          AND COALESCE(a.onboarding_sandbox, false) = false
          AND a.status IN ({$pipelineStatuses})
          AND (
              pi.quantity_packed > 0
              OR pi.quantity_returned > 0
              OR pi.quantity_issued > 0
              OR (a.status = 'packing' AND pi.quantity_ordered > 0)
          )
          AND ({$pipelineLockQty}) > 0
          {$pipelinePeriodOverlapSql}
          {$excludeActivitySql}

        UNION ALL

        SELECT gs.qty AS qty
        FROM department_grossanlass_guest_share gs
        INNER JOIN department_grossanlass_commitment gc ON gc.id = gs.commitment_id
        WHERE gs.material_item_id = mi.id
          AND gs.kind = 'offer'
          AND gs.status = 'accepted'
          AND gc.returned_to_firm = FALSE
          {$guestPeriodSql}
          {$excludeGuestShareSql}
    ) part
) reserved ON TRUE
SQL;
    }

    /** Gepackte/retournierte/ausgegebene Menge minus eingelagert — frei sobald quantity_stored aufgeholt hat. */
    private static function pipelineLockQtyCaseSql(string $alias): string
    {
        return <<<SQL
CASE
    WHEN a.status = 'packing'
         AND {$alias}.quantity_packed = 0
         AND {$alias}.quantity_returned = 0
         AND {$alias}.quantity_ordered > 0
        THEN {$alias}.quantity_ordered
    ELSE GREATEST(
        GREATEST({$alias}.quantity_packed, {$alias}.quantity_returned),
        {$alias}.quantity_issued
    ) - COALESCE({$alias}.quantity_stored, 0) - COALESCE({$alias}.quantity_wet, 0)
END
SQL;
    }

    /** @param list<string> $values */
    private static function sqlInList(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", $values));
    }

    /**
     * Je Material und physischer Kombo die fest gebundene Menge (mid, combo_id, qty): Stückliste, mindestens aber was in
     * der Referenz-Kiste liegt. Gilt für Materialseite und Buchung. Virtuelle Kombos binden nichts.
     * Nicht dabei: der Referenz-Sack selbst (linkedRefContainersSql) und fest zugewiesene Chargen in Reparatur/defekt,
     * die schon im aktiven Bestand fehlen.
     */
    public static function boundInPhysicalCombosSql(): string
    {
        return <<<SQL
SELECT part.mid, part.combo_id, MAX(part.qty) AS qty
FROM (
    SELECT cc.component_material_id AS mid, combo.id AS combo_id, SUM(cc.qty) AS qty
    FROM material_combo_component cc
    INNER JOIN material_item combo ON combo.id = cc.parent_material_id
        AND combo.material_type = 'physical_combo'
        AND combo.deleted_at IS NULL
    LEFT JOIN material_batch fixed ON fixed.id = cc.component_batch_id
    WHERE cc.component_source = 'stock'
      AND (fixed.id IS NULL OR fixed.status = 'active')
      AND (fixed.id IS NULL OR combo.linked_container_batch_id IS DISTINCT FROM fixed.id OR combo.combo_status = 'draft')
    GROUP BY cc.component_material_id, combo.id

    UNION ALL

    SELECT b.material_item_id AS mid, combo.id AS combo_id, SUM(a.qty) AS qty
    FROM batch_storage_allocation a
    INNER JOIN material_batch b ON a.batch_id = b.id AND b.status = 'active'
    INNER JOIN material_item combo ON combo.linked_container_batch_id = a.container_batch_id
        AND combo.material_type = 'physical_combo'
        AND combo.deleted_at IS NULL
        AND combo.id <> b.material_item_id
    GROUP BY b.material_item_id, combo.id
) part
GROUP BY part.mid, part.combo_id
SQL;
    }

    /** LEFT JOIN: Summe aus boundInPhysicalCombosSql() pro Material. */
    public static function stockInPhysComboJoinSql(): string
    {
        $bound = self::boundInPhysicalCombosSql();

        return <<<SQL
LEFT JOIN (
    SELECT bound.mid, SUM(bound.qty) AS qty_in_phys_combo
    FROM ({$bound}) bound
    GROUP BY bound.mid
) stock_in_phys_combo ON stock_in_phys_combo.mid = mi.id
SQL;
    }

    /** Chargen, die einer phys. Kombo als Referenz-Sack/Kiste dienen (mid, combo_id, qty). */
    public static function linkedRefContainersSql(): string
    {
        return <<<SQL
SELECT b.material_item_id AS mid, combo.id AS combo_id, b.qty
FROM material_batch b
INNER JOIN material_item combo ON combo.linked_container_batch_id = b.id
    AND combo.material_type = 'physical_combo'
    AND combo.deleted_at IS NULL
    AND combo.combo_status <> 'draft'
WHERE b.status = 'active'
SQL;
    }

    /**
     * LEFT JOIN: Chargen, die als linked_container_batch einer phys. Kombo dienen (Referenz-Sack/Kiste).
     * Nicht lose buchbar — gehört zum Set, nicht zum freien Bestand.
     */
    public static function stockAsLinkedRefContainerJoinSql(string $alias = 'stock_as_linked_ref'): string
    {
        $linked = self::linkedRefContainersSql();

        return <<<SQL
LEFT JOIN (
    SELECT ref.mid, SUM(ref.qty) AS qty_as_linked_ref
    FROM ({$linked}) ref
    GROUP BY ref.mid
) {$alias} ON {$alias}.mid = mi.id
SQL;
    }
}
