<?php

declare(strict_types=1);

namespace App\Service\Demo\Reset;

use App\Entity\Department;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Media\MediaStorageService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Leert den Inhalt des Demo-Departments «Grossanlass Event» (alles, was die Zeitleisten-Schritte anlegen), damit ein Reset oder ein
 * Rückwärtssprung wieder bis zu einem Zeitpunkt neu aufgebaut werden kann. Gelöscht wird nur in diesem Demo-Department; die Struktur aus
 * dem Katalog (Department, Mitglieder, Katalog-Ressorts, Konfiguration, Adressen, Kalender, Budgets, Benutzerkarten) bleibt.
 *
 * Sicherheit (alles oder nichts, der Aufrufer hält die Transaktion):
 *  - nur wo {@see DemoEnvironmentGuard::scenarioResetDenial()} es erlaubt (lokal und Develop, nie Staging und Production),
 *  - nur ein Demo-Department mit dem Szenario-Schlüssel des Events,
 *  - jede Tabelle mit Department-Bezug ist BEHALTEN, INHALT (wird geleert) oder, wenn sie Zeilen enthält und nicht eingeordnet ist,
 *    BLOCKIEREND: dann wird nichts gelöscht.
 * Fremdschlüssel sind im Schema überwiegend CASCADE oder SET NULL; die RESTRICT-Fälle (Antworten vor Formularen, Kosten vor Gruppen,
 * Touren vor Fahrzeugen) deckt die Reihenfolge unten ab.
 */
class DemoEventContentPurger
{
    /** Tabellen mit Department-Bezug, die der Seed als Grundausstattung führt und die nie geleert werden. */
    private const KEEP = [
        'accounting_cost_center', 'accounting_cost_center_rule', 'activity', 'activity_grossanlass_procurement_category',
        'activity_grossanlass_procurement_finance', 'address', 'audit_event', 'category', 'demo_seed_record', 'department_calendar_period',
        'department_grossanlass_budget', 'department_grossanlass_budget_area', 'department_grossanlass_config', 'department_grossanlass_helper',
        'department_grossanlass_mail_template', 'department_grossanlass_participant', 'department_grossanlass_user_card', 'department_setting',
        'log_dep_activity', 'log_dep_material', 'log_dep_member', 'log_dep_workshop', 'log_system_mail', 'log_system_security',
        'membership',
    ];

    /**
     * Inhalt, in Abhängigkeitsfolge (Kinder zuerst). Schlüssel = Tabelle, Wert = DELETE ohne Department-Teil; `:d` ist die Department-ID,
     * `:s` der Szenario-Schlüssel.
     *
     * @var array<string, string>
     */
    private const CONTENT = [
        'department_grossanlass_staffing_log' => 'DELETE FROM department_grossanlass_staffing_log WHERE department_id = :d',
        'department_grossanlass_staffing_assignment' => 'DELETE FROM department_grossanlass_staffing_assignment WHERE department_id = :d',
        'department_grossanlass_staffing_need' => 'DELETE FROM department_grossanlass_staffing_need WHERE department_id = :d',
        'department_grossanlass_helper_availability' => 'DELETE FROM department_grossanlass_helper_availability WHERE department_id = :d',
        // Helfer aus dem Mitgliederbestand bleiben; gelöscht werden nur die der Zeitleiste (Ledger-Familie «helfer»).
        'department_grossanlass_helper' => 'DELETE FROM department_grossanlass_helper WHERE department_id = :d AND id IN (SELECT entity_id FROM demo_seed_record WHERE scenario_key = :s AND seed_key LIKE :h)',
        // Benachrichtigungen entstehen als Folge der Schritte und der Bedienung (Inbox): abgeleiteter Inhalt, kein Blocker
        'inbox_message' => 'DELETE FROM inbox_message WHERE department_id = :d',
        'department_grossanlass_dispatch_event' => 'DELETE FROM department_grossanlass_dispatch_event WHERE department_id = :d',
        'department_grossanlass_charge_movement' => 'DELETE FROM department_grossanlass_charge_movement WHERE department_id = :d',
        'department_grossanlass_pack' => 'DELETE FROM department_grossanlass_pack WHERE department_id = :d',
        'department_grossanlass_tour' => 'DELETE FROM department_grossanlass_tour WHERE department_id = :d',
        'department_grossanlass_einsatz' => 'DELETE FROM department_grossanlass_einsatz WHERE department_id = :d',
        'department_grossanlass_vehicle_need' => 'DELETE FROM department_grossanlass_vehicle_need WHERE department_id = :d',
        'department_grossanlass_task' => 'DELETE FROM department_grossanlass_task WHERE department_id = :d',
        'department_grossanlass_workshop_case' => 'DELETE FROM department_grossanlass_workshop_case WHERE department_id = :d',
        'department_grossanlass_cost' => 'DELETE FROM department_grossanlass_cost WHERE department_id = :d',
        // Shop der Zeitleiste (Schritt «shop-oeffentlich»); Reservierungen vor den Angeboten.
        'department_grossanlass_offer_reservation' => 'DELETE FROM department_grossanlass_offer_reservation WHERE department_id = :d',
        'department_grossanlass_offer' => 'DELETE FROM department_grossanlass_offer WHERE department_id = :d',
        'department_grossanlass_commitment' => 'DELETE FROM department_grossanlass_commitment WHERE department_id = :d',
        // Artikel und Chargen der Zusagen.
        'material_movement' => 'DELETE FROM material_movement WHERE department_id = :d',
        'material_batch' => 'DELETE FROM material_batch WHERE material_item_id IN (SELECT id FROM material_item WHERE department_id = :d)',
        'material_item' => 'DELETE FROM material_item WHERE department_id = :d',
        'department_grossanlass_inquiry' => 'DELETE FROM department_grossanlass_inquiry WHERE department_id = :d',
        'activity_grossanlass_procurement_line' => 'DELETE FROM activity_grossanlass_procurement_line WHERE department_id = :d',
        'activity_grossanlass_wish_response' => 'DELETE FROM activity_grossanlass_wish_response WHERE round_id IN (SELECT r.id FROM activity_grossanlass_round r JOIN activity a ON a.id = r.activity_id WHERE a.department_id = :d)',
        'activity_grossanlass_wish_line' => 'DELETE FROM activity_grossanlass_wish_line WHERE round_id IN (SELECT r.id FROM activity_grossanlass_round r JOIN activity a ON a.id = r.activity_id WHERE a.department_id = :d)',
        'activity_grossanlass_round' => 'DELETE FROM activity_grossanlass_round WHERE activity_id IN (SELECT id FROM activity WHERE department_id = :d)',
        // Infoscreens der Zeitleiste: Revisionen und Geräte hängen nur über die Bildschirm-ID am Bildschirm (kein Fremdschlüssel).
        'department_display_layout_revision' => 'DELETE FROM department_display_layout_revision WHERE screen_id IN (SELECT id FROM department_display_screen WHERE department_id = :d)',
        'department_display_device' => 'DELETE FROM department_display_device WHERE screen_id IN (SELECT id FROM department_display_screen WHERE department_id = :d)',
        'department_display_screen' => 'DELETE FROM department_display_screen WHERE department_id = :d',
        'department_grossanlass_place' => 'DELETE FROM department_grossanlass_place WHERE department_id = :d',
        'department_grossanlass_map' => 'DELETE FROM department_grossanlass_map WHERE department_id = :d',
        'public_code' => "DELETE FROM public_code WHERE department_id = :d AND entity_type IN ('ga_place', 'ga_pack', 'storage_rack', 'storage_slot', 'offer')",
        'storage_rack' => 'DELETE FROM storage_rack WHERE department_id = :d',
        'department_vehicle' => 'DELETE FROM department_vehicle WHERE department_id = :d',
        'group' => 'DELETE FROM "group" WHERE department_id = :d AND id NOT IN (SELECT entity_id FROM demo_seed_record WHERE scenario_key = :s AND seed_key LIKE :g)',
    ];

    /** Erzeugte Berichte (PDF-Dateien, versioniert): abgeleiteter Inhalt, Zeilen und Dateien werden mitgelöscht. */
    public const REPORT_TABLE = 'department_grossanlass_report_file';

    /** Seed-Schlüssel-Familien der Struktur (Ledger-Einträge bleiben); alles andere gehört zum Inhalt und verliert den Ledger-Eintrag. */
    private const STRUCTURE_FAMILIES = [
        'department', 'department-organisation', 'adminscope', 'membership', 'group', 'groupmember', 'config', 'stammdaten', 'venue-address',
        'delivery-address', 'storage-address', 'participant', 'phase', 'clock', 'clock-presets', 'budget', 'fahrerkarte',
    ];

    /** Tabellen, in denen Zeilen vor dem Löschen auf nicht gelöschte Verweise geprüft werden müssen. */
    private const DEPARTMENT_COLUMNS = ['department_id', 'host_department_id', 'guest_department_id', 'owner_department_id'];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemoEnvironmentGuard $guard,
        private ?MediaStorageService $media = null,
    ) {
    }

    /** @return list<string> Tabellen mit Department-Bezug laut Schema */
    public function departmentScopedTables(): array
    {
        $in = implode(',', array_map(static fn (string $c): string => "'" . $c . "'", self::DEPARTMENT_COLUMNS));

        return array_map('strval', $this->connection()->fetchFirstColumn(
            "SELECT DISTINCT c.table_name FROM information_schema.columns c JOIN information_schema.tables t ON t.table_name = c.table_name AND t.table_schema = c.table_schema AND t.table_type = 'BASE TABLE' WHERE c.table_schema = current_schema() AND c.column_name IN ({$in}) ORDER BY 1",
        ));
    }

    /** @return list<string> */
    public static function contentTables(): array
    {
        return array_keys(self::CONTENT);
    }

    /** @return list<string> */
    public static function keptTables(): array
    {
        return self::KEEP;
    }

    /**
     * Tabellen, die Zeilen dieses Departments enthalten, aber weder BEHALTEN noch INHALT sind.
     *
     * @return list<string> Meldungen (leer = nichts blockiert)
     */
    public function blockers(string $departmentId): array
    {
        $known = array_merge(self::KEEP, array_keys(self::CONTENT), [self::REPORT_TABLE]);
        $blocked = [];
        foreach ($this->departmentScopedTables() as $table) {
            if (\in_array($table, $known, true)) {
                continue;
            }
            $count = 0;
            foreach (self::DEPARTMENT_COLUMNS as $column) {
                if ($this->hasColumn($table, $column)) {
                    $count += (int) $this->connection()->fetchOne(sprintf('SELECT count(*) FROM "%s" WHERE "%s" = ?', $table, $column), [$departmentId]);
                }
            }
            if ($count > 0) {
                $blocked[] = sprintf('Tabelle «%s» enthält %d Datensatz/Datensätze dieses Departments, die der Reset nicht sicher zuordnen kann.', $table, $count);
            }
        }
        // Touren der Aktivitäten verweisen auf Fahrzeuge (RESTRICT): vorher prüfen statt am Fremdschlüssel zu scheitern.
        $tours = (int) $this->connection()->fetchOne('SELECT count(*) FROM activity_transport_tour WHERE vehicle_id IN (SELECT id FROM department_vehicle WHERE department_id = ?)', [$departmentId]);
        if ($tours > 0) {
            $blocked[] = sprintf('%d Aktivitäts-Transporttour(en) verwenden Fahrzeuge dieses Departments.', $tours);
        }

        return $blocked;
    }

    /**
     * Leert den Inhalt. Wirft {@see DemoScenarioException}, ohne etwas zu löschen, wenn die Umgebung es verbietet oder eine Tabelle blockiert.
     *
     * @return array<string, int> gelöschte Zeilen je Tabelle
     */
    public function purge(Department $department): array
    {
        if (($denial = $this->guard->scenarioResetDenial()) !== null) {
            throw new DemoScenarioException($denial);
        }
        if ($department->getDemoScenarioKey() !== DemoScenarioKey::GROSSANLASS_EVENT || !$department->isDemoMode() || !$department->isGrossanlass()) {
            throw new DemoScenarioException('Leeren ist nur für das Demo-Department «Grossanlass Event» zulässig.');
        }
        $id = (string) $department->getId();
        if (($blocked = $this->blockers($id)) !== []) {
            throw new DemoScenarioException('Leeren nicht möglich, nichts wurde gelöscht: ' . implode(' ', $blocked));
        }

        $key = DemoScenarioKey::GROSSANLASS_EVENT;
        $deleted = [];
        $deleted[self::REPORT_TABLE] = $this->purgeReportFiles($id);
        foreach (self::CONTENT as $table => $sql) {
            $params = ['d' => $id];
            if (str_contains($sql, ':s')) {
                $params += ['s' => $key];
            }
            if (str_contains($sql, ':g')) {
                $params += ['g' => $key . ':group:%'];
            }
            if (str_contains($sql, ':h')) {
                $params += ['h' => $key . ':helfer:%'];
            }
            $deleted[$table] = (int) $this->connection()->executeStatement($sql, $params);
        }
        $families = implode(',', array_map(static fn (string $f): string => "'" . $f . "'", self::STRUCTURE_FAMILIES));
        $deleted['demo_seed_record'] = (int) $this->connection()->executeStatement(
            "DELETE FROM demo_seed_record WHERE scenario_key = :s AND split_part(seed_key, ':', 2) NOT IN ({$families})",
            ['s' => $key],
        );
        // Direkte SQL-Löschungen: den Unit of Work verwerfen, damit nichts Gelöschtes wieder geschrieben wird.
        $this->entityManager->clear();

        return $deleted;
    }

    /**
     * Löscht die erzeugten Berichte eines Departments (Zeilen und Dateien unter `documents/grossanlass-report`). Die Dateien werden nach dem
     * Löschen der Zeilen entfernt; wird die umgebende Transaktion danach zurückgerollt, fehlen die Dateien (Berichte lassen sich neu erzeugen).
     */
    public function purgeReportFiles(string $departmentId): int
    {
        $rows = $this->connection()->fetchAllAssociative(sprintf('SELECT series, filename FROM %s WHERE department_id = ?', self::REPORT_TABLE), [$departmentId]);
        if ($rows === []) {
            return 0;
        }
        $count = (int) $this->connection()->executeStatement(sprintf('DELETE FROM %s WHERE department_id = :d', self::REPORT_TABLE), ['d' => $departmentId]);
        foreach ($rows as $row) {
            $this->media?->deleteStoredFile(MediaStorageService::CONTEXT_GROSSANLASS_REPORT, $departmentId, (string) $row['series'], (string) $row['filename']);
        }

        return $count;
    }

    private function hasColumn(string $table, string $column): bool
    {
        return (bool) $this->connection()->fetchOne(
            'SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
            [$table, $column],
        );
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
