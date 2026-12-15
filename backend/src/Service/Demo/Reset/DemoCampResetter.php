<?php

declare(strict_types=1);

namespace App\Service\Demo\Reset;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioInterface;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Demo\Scenario\SeedResult;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reset des Demo-Szenarios «Grossanlass Camp» (nur dieses Department, nur über den Runner): Das Camp besteht aus der Katalog-Struktur;
 * die Zeitleiste ergänzt Ressorts und Stammdaten. Der Reset löscht deshalb nur Gruppen, die nicht zum Katalog gehören (samt
 * Mitgliedern), setzt die verwalteten Werte über den Sync im Reset-Modus zurück und stellt die Uhr auf den Ausgangspunkt.
 *
 * Sicherheit: nur wo {@see DemoEnvironmentGuard::scenarioResetDenial()} es erlaubt (lokal und Develop); jede andere Tabelle mit Department-Bezug, die nicht zur
 * Grundausstattung gehört, blockiert den Reset, ohne etwas zu löschen. Der Aufrufer (Runner) hält Lock und Transaktion.
 */
class DemoCampResetter
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BusinessClock $clock,
        private DemoEnvironmentGuard $guard,
        private DemoEventContentPurger $inventory,
    ) {
    }

    public function apply(SeedContext $context, DemoScenarioInterface $scenario): SeedResult
    {
        $department = $context->requireDepartment();
        if ($scenario->key() !== DemoScenarioKey::GROSSANLASS_CAMP || $department->getDemoScenarioKey() !== DemoScenarioKey::GROSSANLASS_CAMP
            || !$department->isDemoMode() || !$department->isGrossanlass()) {
            throw new DemoScenarioException('Reset ist nur für das Demo-Department «Grossanlass Camp» zulässig.');
        }
        if (($denial = $this->guard->scenarioResetDenial()) !== null) {
            throw new DemoScenarioException($denial);
        }
        $id = (string) $department->getId();
        $blocked = $this->blockers($id);
        if ($blocked !== []) {
            // Wirft, damit der Runner alles zurückrollt (auch das Vergessen der Zeitleisten-Schritte durch den Aufrufer).
            throw new DemoScenarioException('Reset nicht möglich, nichts wurde gelöscht: ' . implode(' ', $blocked));
        }

        $key = $scenario->key();
        $deleted = (int) $this->connection()->executeStatement(
            'DELETE FROM "group" WHERE department_id = :d AND id NOT IN (SELECT entity_id FROM demo_seed_record WHERE scenario_key = :s AND seed_key LIKE :g)',
            ['d' => $id, 's' => $key, 'g' => $key . ':group:%'],
        );
        $deleted += $this->inventory->purgeReportFiles($id);
        // Benachrichtigungen (Inbox) sind abgeleiteter Inhalt der Schritte und der Bedienung
        $deleted += (int) $this->connection()->executeStatement('DELETE FROM inbox_message WHERE department_id = :d', ['d' => $id]);
        // Infoscreens der Zeitleiste (Revisionen und Geräte hängen nur über die Bildschirm-ID an).
        foreach (['department_display_layout_revision', 'department_display_device'] as $table) {
            $this->connection()->executeStatement(sprintf('DELETE FROM %s WHERE screen_id IN (SELECT id FROM department_display_screen WHERE department_id = :d)', $table), ['d' => $id]);
        }
        $deleted += (int) $this->connection()->executeStatement('DELETE FROM department_display_screen WHERE department_id = :d', ['d' => $id]);
        // Shop der Zeitleiste (Schritt «shop-intern»): Reservierungen, Angebote, ihre Public Codes und Ledger-Einträge, damit der Schritt neu anlegt.
        $this->connection()->executeStatement('DELETE FROM department_grossanlass_offer_reservation WHERE department_id = :d', ['d' => $id]);
        $deleted += (int) $this->connection()->executeStatement('DELETE FROM department_grossanlass_offer WHERE department_id = :d', ['d' => $id]);
        $this->connection()->executeStatement("DELETE FROM public_code WHERE department_id = :d AND entity_type = 'offer'", ['d' => $id]);
        $this->connection()->executeStatement('DELETE FROM demo_seed_record WHERE scenario_key = :s AND seed_key LIKE :a', ['s' => $key, 'a' => $key . ':angebot:%']);
        $this->entityManager->clear();
        $department = $this->entityManager->find(Department::class, $id) ?? throw new DemoScenarioException('Department nach dem Löschen nicht auffindbar; zurückgerollt.');
        $this->clock->reset($department);
        $this->entityManager->flush();
        $context = $context->withDepartment($department);

        $sync = $scenario->sync($context->withForcedManaged());
        $violations = $scenario->verify($context);
        if ($violations !== []) {
            throw new DemoScenarioException('Verify nach dem Reset meldet Verstösse (zurückgerollt): ' . implode('; ', $violations));
        }
        $plan = [
            'scenario' => $key,
            'department' => ['id' => $id, 'name' => $department->getName()],
            'delete' => array_filter(['group' => $deleted]),
            'restore' => ['managed' => array_values(array_map(static fn (string $n): string => substr($n, \strlen(DemoSetupResetter::RESTORED_PREFIX)), array_filter($sync->notes, static fn (string $n): bool => str_starts_with($n, DemoSetupResetter::RESTORED_PREFIX)))), 'recreated' => $sync->created],
            'blocked' => [],
        ];
        sort($plan['restore']['managed']);

        return SeedResult::okWithData('Demo «Grossanlass Camp» zurückgesetzt.', $plan, $sync->notes);
    }

    /** @return list<string> Tabellen mit Zeilen dieses Departments, die weder Grundausstattung noch die Gruppen der Zeitleiste sind */
    private function blockers(string $departmentId): array
    {
        $kept = array_merge(DemoEventContentPurger::keptTables(), ['group', 'group_membership', 'department_display_screen', 'inbox_message', 'department_grossanlass_offer', 'department_grossanlass_offer_reservation', DemoEventContentPurger::REPORT_TABLE]);
        $blocked = [];
        foreach ($this->inventory->departmentScopedTables() as $table) {
            if (\in_array($table, $kept, true)) {
                continue;
            }
            foreach (['department_id', 'host_department_id', 'guest_department_id', 'owner_department_id'] as $column) {
                $has = $this->connection()->fetchOne('SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?', [$table, $column]);
                // Codes der Shop-Angebote löscht der Reset selbst; andere Codes blockieren weiter.
                $extra = $table === 'public_code' ? " AND entity_type <> 'offer'" : '';
                $count = $has ? (int) $this->connection()->fetchOne(sprintf('SELECT count(*) FROM "%s" WHERE "%s" = ?%s', $table, $column, $extra), [$departmentId]) : 0;
                if ($count > 0) {
                    $blocked[] = sprintf('Tabelle «%s» enthält %d Datensatz/Datensätze dieses Departments, die der Reset nicht sicher zuordnen kann.', $table, $count);
                    break;
                }
            }
        }

        return $blocked;
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
