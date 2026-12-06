<?php

declare(strict_types=1);

namespace App\EventListener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;

/**
 * Die Basismigration legt Fremdschlüssel auf Spalten an, die in den Entities keine Beziehung haben (Grossanlass,
 * Adressen, Chargenzuteilung). Doctrine kennt sie sonst nicht und meldet sie bei `doctrine:schema:validate` als überzählig.
 * Dieser Listener trägt sie ins Soll-Schema ein; neue Fremdschlüssel dieser Art gehören sowohl in die Migration als auch hierher
 * (geprüft von `tests/Integration/SchemaMatchesMappingTest.php`).
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchema)]
final class MigrationForeignKeySchemaListener
{
    /** @var list<array{0: string, 1: string, 2: list<string>, 3: string, 4: list<string>, 5: ?string}> Tabelle, Name, Spalten, Zieltabelle, Zielspalten, ON DELETE */
    private const FOREIGN_KEYS = [
        ['address', 'fk_address_department', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['address', 'fk_address_supplier_company', ['supplier_company_id'], 'supplier_company', ['id'], 'CASCADE'],
        ['batch_storage_allocation', 'fk_batch_alloc_department', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_budget_area', 'fk_ga_budget_area_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_ext_change', 'fk_ga_ext_change_record', ['record_id'], 'department_grossanlass_ext_record', ['id'], 'CASCADE'],
        ['department_grossanlass_ext_change', 'fk_ga_ext_change_run', ['run_id'], 'department_grossanlass_ext_run', ['id'], 'SET NULL'],
        ['department_grossanlass_ext_payload', 'fk_ga_ext_payload_source', ['source_id', 'department_id'], 'department_grossanlass_ext_source', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_ext_record', 'fk_ga_ext_record_helper', ['helper_id'], 'department_grossanlass_helper', ['id'], 'SET NULL'],
        ['department_grossanlass_ext_record', 'fk_ga_ext_record_payload', ['payload_id'], 'department_grossanlass_ext_payload', ['id'], 'SET NULL'],
        ['department_grossanlass_ext_record', 'fk_ga_ext_record_source', ['source_id', 'department_id'], 'department_grossanlass_ext_source', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_ext_run', 'fk_ga_ext_run_payload', ['payload_id'], 'department_grossanlass_ext_payload', ['id'], 'SET NULL'],
        ['department_grossanlass_ext_run', 'fk_ga_ext_run_source', ['source_id', 'department_id'], 'department_grossanlass_ext_source', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_ext_source', 'fk_ga_ext_source_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_group_helper_need', 'fk_ga_helper_need_group', ['group_id'], 'group', ['id'], 'CASCADE'],
        ['department_grossanlass_group_share', 'fk_ga_group_share_group', ['group_id'], 'group', ['id'], 'CASCADE'],
        ['department_grossanlass_group_share', 'fk_ga_group_share_target', ['target_group_id'], 'group', ['id'], 'CASCADE'],
        ['department_grossanlass_helper_availability', 'fk_ga_helper_avail_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_helper_availability', 'fk_ga_helper_avail_ext', ['ext_record_id'], 'department_grossanlass_ext_record', ['id'], 'SET NULL'],
        ['department_grossanlass_helper_availability', 'fk_ga_helper_avail_helper', ['helper_id', 'department_id'], 'department_grossanlass_helper', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_helper', 'fk_ga_helper_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_helper', 'fk_ga_helper_ext_source', ['ext_source_id'], 'department_grossanlass_ext_source', ['id'], 'SET NULL'],
        ['department_grossanlass_helper', 'fk_ga_helper_origin_dept', ['origin_department_id'], 'department', ['id'], 'SET NULL'],
        ['department_grossanlass_helper', 'fk_ga_helper_user', ['user_id'], 'user', ['id'], 'SET NULL'],
        ['department_grossanlass_skill', 'fk_ga_skill_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_staffing_assignment', 'fk_ga_staffing_assign_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_staffing_assignment', 'fk_ga_staffing_assign_helper', ['helper_id', 'department_id'], 'department_grossanlass_helper', ['id', 'department_id'], null],
        ['department_grossanlass_staffing_assignment', 'fk_ga_staffing_assign_need', ['need_id', 'department_id'], 'department_grossanlass_staffing_need', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_staffing_log', 'fk_ga_staffing_log_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_staffing_need', 'fk_ga_staffing_need_dept', ['department_id'], 'department', ['id'], 'CASCADE'],
        ['department_grossanlass_staffing_need', 'fk_ga_staffing_need_task', ['task_id', 'department_id'], 'department_grossanlass_task', ['id', 'department_id'], 'CASCADE'],
        ['department_grossanlass_task_event', 'fk_ga_task_event_task', ['task_id'], 'department_grossanlass_task', ['id'], 'CASCADE'],
        ['department_grossanlass_task_helper_need', 'fk_ga_task_helper_need_task', ['task_id'], 'department_grossanlass_task', ['id'], 'CASCADE'],
        ['department_grossanlass_task_step', 'fk_ga_task_step_task', ['task_id'], 'department_grossanlass_task', ['id'], 'CASCADE'],
    ];

    /** Tabellen, deren Eindeutigkeitsindex über `lower(name)` (department_id, …) die Fremdschlüsselspalte schon abdeckt: kein eigener Index. */
    private const WITHOUT_OWN_INDEX = ['department_grossanlass_skill', 'department_grossanlass_ext_source'];

    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        $schema = $args->getSchema();
        foreach (self::FOREIGN_KEYS as [$table, $name, $columns, $foreignTable, $foreignColumns, $onDelete]) {
            if (!$schema->hasTable($table) || !$schema->hasTable($foreignTable)) {
                continue;
            }
            $target = $schema->getTable($table);
            $indexesBefore = array_keys($target->getIndexes());
            $target->addForeignKeyConstraint(
                $foreignTable,
                $columns,
                $foreignColumns,
                $onDelete === null ? [] : ['onDelete' => $onDelete],
                $name,
            );
            if (in_array($table, self::WITHOUT_OWN_INDEX, true)) {
                foreach (array_diff(array_keys($target->getIndexes()), $indexesBefore) as $added) {
                    $target->dropIndex($added);
                }
            }
        }
    }
}
