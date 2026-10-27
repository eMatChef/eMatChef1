<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;

/**
 * Die Basismigration und das Mapping der Entities beschreiben dasselbe Schema (Task 4, knowledge/06_development/02).
 * Bekannte Abweichungen: zwei Eindeutigkeitsindizes über lower(name) (Ausdrucksindizes kennt das Mapping nicht) und
 * Fremdschlüssel auf Spalten ohne Beziehung in der Entity (nur in der Basismigration).
 */
final class SchemaMatchesMappingTest extends TestCase
{
    use IsolatedDatabase;

    private const KNOWN_DIFFERENCES = [
        'DROP INDEX uniq_ga_ext_source_name',
        'DROP INDEX uniq_ga_skill_dept_name',
        'ALTER TABLE activity_grossanlass_round DROP CONSTRAINT fk_grossanlass_round_created_by',
        'ALTER TABLE activity_grossanlass_wish_line DROP CONSTRAINT fk_grossanlass_wish_created_by',
        'ALTER TABLE activity_grossanlass_wish_response DROP CONSTRAINT fk_grossanlass_wish_response_created_by',
        'ALTER TABLE activity_grossanlass_wish_response DROP CONSTRAINT fk_grossanlass_wish_response_updated_by',
        'ALTER TABLE address DROP CONSTRAINT fk_address_department',
        'ALTER TABLE address DROP CONSTRAINT fk_address_supplier_company',
        'ALTER TABLE batch_storage_allocation DROP CONSTRAINT fk_batch_alloc_department',
        'ALTER TABLE department_grossanlass_budget_area DROP CONSTRAINT fk_ga_budget_area_dept',
        'ALTER TABLE department_grossanlass_ext_change DROP CONSTRAINT fk_ga_ext_change_record',
        'ALTER TABLE department_grossanlass_ext_change DROP CONSTRAINT fk_ga_ext_change_run',
        'ALTER TABLE department_grossanlass_ext_payload DROP CONSTRAINT fk_ga_ext_payload_source',
        'ALTER TABLE department_grossanlass_ext_record DROP CONSTRAINT fk_ga_ext_record_helper',
        'ALTER TABLE department_grossanlass_ext_record DROP CONSTRAINT fk_ga_ext_record_payload',
        'ALTER TABLE department_grossanlass_ext_record DROP CONSTRAINT fk_ga_ext_record_source',
        'ALTER TABLE department_grossanlass_ext_run DROP CONSTRAINT fk_ga_ext_run_payload',
        'ALTER TABLE department_grossanlass_ext_run DROP CONSTRAINT fk_ga_ext_run_source',
        'ALTER TABLE department_grossanlass_ext_source DROP CONSTRAINT fk_ga_ext_source_dept',
        'ALTER TABLE department_grossanlass_group_helper_need DROP CONSTRAINT fk_ga_helper_need_group',
        'ALTER TABLE department_grossanlass_group_share DROP CONSTRAINT fk_ga_group_share_group',
        'ALTER TABLE department_grossanlass_group_share DROP CONSTRAINT fk_ga_group_share_target',
        'ALTER TABLE department_grossanlass_helper_availability DROP CONSTRAINT fk_ga_helper_avail_dept',
        'ALTER TABLE department_grossanlass_helper_availability DROP CONSTRAINT fk_ga_helper_avail_ext',
        'ALTER TABLE department_grossanlass_helper_availability DROP CONSTRAINT fk_ga_helper_avail_helper',
        'ALTER TABLE department_grossanlass_helper DROP CONSTRAINT fk_ga_helper_dept',
        'ALTER TABLE department_grossanlass_helper DROP CONSTRAINT fk_ga_helper_ext_source',
        'ALTER TABLE department_grossanlass_helper DROP CONSTRAINT fk_ga_helper_origin_dept',
        'ALTER TABLE department_grossanlass_helper DROP CONSTRAINT fk_ga_helper_user',
        'ALTER TABLE department_grossanlass_skill DROP CONSTRAINT fk_ga_skill_dept',
        'ALTER TABLE department_grossanlass_staffing_assignment DROP CONSTRAINT fk_ga_staffing_assign_dept',
        'ALTER TABLE department_grossanlass_staffing_assignment DROP CONSTRAINT fk_ga_staffing_assign_helper',
        'ALTER TABLE department_grossanlass_staffing_assignment DROP CONSTRAINT fk_ga_staffing_assign_need',
        'ALTER TABLE department_grossanlass_staffing_log DROP CONSTRAINT fk_ga_staffing_log_dept',
        'ALTER TABLE department_grossanlass_staffing_need DROP CONSTRAINT fk_ga_staffing_need_dept',
        'ALTER TABLE department_grossanlass_staffing_need DROP CONSTRAINT fk_ga_staffing_need_task',
        'ALTER TABLE department_grossanlass_task_event DROP CONSTRAINT fk_ga_task_event_task',
        'ALTER TABLE department_grossanlass_task_helper_need DROP CONSTRAINT fk_ga_task_helper_need_task',
        'ALTER TABLE department_grossanlass_task_step DROP CONSTRAINT fk_ga_task_step_task',
    ];

    public function testSchemaIsInSyncWithMapping(): void
    {
        $em = $this->isolatedEntityManager();
        try {
            $tool = new SchemaTool($em);
            $statements = $tool->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

            self::assertEqualsCanonicalizing(self::KNOWN_DIFFERENCES, array_values(array_filter(
                $statements,
                // «DROP INDEX IDX_…» ist Rauschen des Vergleichs zu Fremdschlüsseln ohne Mapping: die Indizes gibt es nicht.
                static fn (string $sql): bool => !in_array($sql, ['DROP TABLE display_deleted_id', 'DROP TABLE doctrine_migration_versions'], true)
                    && !str_starts_with($sql, 'DROP INDEX IDX_'),
            )));
        } finally {
            $this->releaseIsolatedDatabase($em);
        }
    }
}
