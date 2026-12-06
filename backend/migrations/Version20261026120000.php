<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ausgangsschema des Neuaufbaus (2026-10-26): ID-Spalten VARCHAR(25), zentrale Tabelle `public_code` mit Status und
 * Weiterleitung, GA-Orte/-Packs/-Benutzerkarten ohne eigene Codespalte. Ersetzt die bisherigen Migrationen
 * (Archiv: backend/migrations-archive/, nicht Teil von `migrations_paths`).
 */
final class Version20261026120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ausgangsschema Neuaufbau (IDs mit 25 Zeichen, zentrale QR-Codes)';
    }

    public function up(Schema $schema): void
    {
        // Tabellen, Indizes und Fremdschlüssel aus den Entities (doctrine:schema:create)
        $this->addSql(<<<'SQL'
CREATE SEQUENCE refresh_tokens_id_seq INCREMENT BY 1 MINVALUE 1 START 1
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_transport_tour (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, vehicle_id VARCHAR(25) NOT NULL, label VARCHAR(80) NOT NULL, lending_department_id VARCHAR(25) DEFAULT NULL, direction VARCHAR(16) NOT NULL, status VARCHAR(16) DEFAULT 'planned' NOT NULL, sort_order INT DEFAULT 0 NOT NULL, notes TEXT DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_2B097A8C545317D1 ON activity_transport_tour (vehicle_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_transport_tour_direction ON activity_transport_tour (activity_id, direction)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_transport_tour_status ON activity_transport_tour (activity_id, direction, status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_transport_tour_activity ON activity_transport_tour (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_finance (department_id VARCHAR(25) NOT NULL, rahmen_chf NUMERIC(12, 2) DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(department_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_einsatz (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, commitment_id VARCHAR(25) DEFAULT NULL, group_id VARCHAR(25) DEFAULT NULL, wish_line_id VARCHAR(25) DEFAULT NULL, vehicle_need_id VARCHAR(25) DEFAULT NULL, kind VARCHAR(16) DEFAULT 'einsatz' NOT NULL, qty INT DEFAULT 1 NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, status VARCHAR(20) DEFAULT 'planned' NOT NULL, place VARCHAR(16) DEFAULT 'assigned' NOT NULL, who VARCHAR(120) DEFAULT '' NOT NULL, delivery VARCHAR(16) DEFAULT 'pickup' NOT NULL, trip_released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, chauffeur_user_id VARCHAR(25) DEFAULT NULL, destination_place_id VARCHAR(25) DEFAULT NULL, issued_to_user_id VARCHAR(25) DEFAULT NULL, packed BOOLEAN DEFAULT false NOT NULL, pack_phase VARCHAR(16) DEFAULT 'anlass' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_378DEF75FE54D947 ON department_grossanlass_einsatz (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_einsatz_dept ON department_grossanlass_einsatz (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_einsatz_commitment ON department_grossanlass_einsatz (commitment_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_ga_einsatz_vehicle_need ON department_grossanlass_einsatz (vehicle_need_id) WHERE (vehicle_need_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_inquiry (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, tip_wish_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, email VARCHAR(180) DEFAULT '' NOT NULL, place VARCHAR(255) DEFAULT '' NOT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, website VARCHAR(500) DEFAULT '' NOT NULL, offering TEXT DEFAULT '' NOT NULL, notes TEXT DEFAULT '' NOT NULL, contact_name VARCHAR(255) DEFAULT '' NOT NULL, contact_first_name VARCHAR(128) DEFAULT '' NOT NULL, contact_last_name VARCHAR(128) DEFAULT '' NOT NULL, contact_salutation VARCHAR(16) DEFAULT '' NOT NULL, phone VARCHAR(64) DEFAULT '' NOT NULL, category_ids JSON NOT NULL, line_ids JSON DEFAULT NULL, asked_via VARCHAR(16) DEFAULT NULL, asked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, asked_lines JSON DEFAULT NULL, status VARCHAR(20) DEFAULT 'entwurf' NOT NULL, tip_from VARCHAR(255) DEFAULT NULL, thread JSON NOT NULL, gmail_draft_id VARCHAR(128) DEFAULT NULL, gmail_thread_id VARCHAR(128) DEFAULT NULL, mailbox_user_id VARCHAR(25) DEFAULT NULL, gmail_message_id VARCHAR(128) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_EBB34DB2ABFF747E ON department_grossanlass_inquiry (tip_wish_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_inquiry_dept ON department_grossanlass_inquiry (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_inquiry_status ON department_grossanlass_inquiry (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_round_form (id VARCHAR(25) NOT NULL, round_id VARCHAR(25) NOT NULL, intro_text VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_CF87EF08A6005CA0 ON activity_grossanlass_round_form (round_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE accounting_budget_line (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, cost_center_id VARCHAR(25) NOT NULL, calendar_year INT NOT NULL, amount_chf NUMERIC(12, 2) NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D76F0C76AE80F5DF ON accounting_budget_line (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D76F0C76E28F9437 ON accounting_budget_line (cost_center_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_abl_dept_year ON accounting_budget_line (department_id, calendar_year)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uk_abl_dept_cc_year ON accounting_budget_line (department_id, cost_center_id, calendar_year)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_item (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, category_id VARCHAR(25) DEFAULT NULL, storage_address_id VARCHAR(25) DEFAULT NULL, linked_container_batch_id VARCHAR(25) DEFAULT NULL, no INT DEFAULT NULL, name VARCHAR(160) NOT NULL, description TEXT DEFAULT NULL, location VARCHAR(160) DEFAULT NULL, condition VARCHAR(20) DEFAULT 'ok' NOT NULL, color VARCHAR(120) DEFAULT NULL, material VARCHAR(120) DEFAULT NULL, size_length VARCHAR(120) DEFAULT NULL, size_width VARCHAR(120) DEFAULT NULL, size_height VARCHAR(120) DEFAULT NULL, weight VARCHAR(120) DEFAULT NULL, is_container BOOLEAN DEFAULT false NOT NULL, tent_type VARCHAR(40) DEFAULT NULL, tent_capacity INT DEFAULT NULL, repair_template_key VARCHAR(50) DEFAULT NULL, material_type VARCHAR(20) DEFAULT 'physical' NOT NULL, tracking_type VARCHAR(20) DEFAULT NULL, combo_status VARCHAR(20) DEFAULT 'ready' NOT NULL, manufacturer VARCHAR(255) DEFAULT NULL, model VARCHAR(100) DEFAULT NULL, warranty_until DATE DEFAULT NULL, is_rentable BOOLEAN DEFAULT true NOT NULL, rental_external_allowed BOOLEAN DEFAULT false NOT NULL, rental_scope VARCHAR(32) DEFAULT NULL, rental_requires_approval BOOLEAN DEFAULT false NOT NULL, rental_price_day NUMERIC(10, 2) DEFAULT NULL, rental_price_week NUMERIC(12, 2) DEFAULT NULL, rental_price_month NUMERIC(12, 2) DEFAULT NULL, rental_deposit NUMERIC(12, 2) DEFAULT NULL, rental_lead_days INT DEFAULT NULL, rental_max_days INT DEFAULT NULL, rental_notes TEXT DEFAULT NULL, rental_calc_params JSON DEFAULT NULL, is_js_material BOOLEAN DEFAULT false NOT NULL, external_source VARCHAR(50) DEFAULT NULL, pack_size INT DEFAULT NULL, pack_unit VARCHAR(40) DEFAULT NULL, packaging_unit VARCHAR(40) DEFAULT NULL, pack_sale_price_chf NUMERIC(10, 2) DEFAULT NULL, pack_weight VARCHAR(120) DEFAULT NULL, pack_size_length VARCHAR(120) DEFAULT NULL, pack_size_width VARCHAR(120) DEFAULT NULL, pack_size_height VARCHAR(120) DEFAULT NULL, is_consumable BOOLEAN DEFAULT false NOT NULL, is_food BOOLEAN DEFAULT false NOT NULL, sale_price NUMERIC(10, 2) DEFAULT NULL, external_sale_price_chf NUMERIC(10, 2) DEFAULT NULL, reference_purchase_unit_chf NUMERIC(10, 2) DEFAULT NULL, min_stock INT DEFAULT NULL, photos JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, onboarding_sandbox BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4B73482BAE80F5DF ON material_item (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4B73482B12469DE2 ON material_item (category_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4B73482B65E0A9FB ON material_item (storage_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4B73482B98AEC03A ON material_item (linked_container_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_external_source ON material_item (external_source)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_is_js ON material_item (is_js_material)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_item_deleted ON material_item (deleted_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_item_name ON material_item (name)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_onboarding_sandbox ON material_item (department_id, onboarding_sandbox)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_repair_template_key ON material_item (repair_template_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template_option_group (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, selection_type VARCHAR(20) DEFAULT 'exclusive' NOT NULL, min_select INT DEFAULT 0 NOT NULL, max_select INT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_optgroup_template ON material_template_option_group (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE user_email_alias (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, email VARCHAR(180) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, login_enabled BOOLEAN DEFAULT true NOT NULL, verification_token_hash VARCHAR(64) DEFAULT NULL, verification_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, verification_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D53AE38EA76ED395 ON user_email_alias (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_user_email_alias_email ON user_email_alias (email)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_user_email_alias_verification_token ON user_email_alias (verification_token_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_order (id VARCHAR(25) NOT NULL, procurement_line_id VARCHAR(25) NOT NULL, quote_id VARCHAR(25) DEFAULT NULL, ordered_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, cost_chf NUMERIC(12, 2) NOT NULL, order_ref VARCHAR(255) DEFAULT NULL, delivery_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, supplier VARCHAR(255) DEFAULT NULL, basis_kind VARCHAR(16) DEFAULT 'quote' NOT NULL, no_quote_reason VARCHAR(255) DEFAULT NULL, approval_status VARCHAR(16) DEFAULT 'approved' NOT NULL, approved_by_user_id VARCHAR(25) DEFAULT NULL, approved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, status VARCHAR(16) DEFAULT 'confirmed' NOT NULL, return_needed BOOLEAN DEFAULT NULL, inbound_mode VARCHAR(16) DEFAULT NULL, cancelled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, cancel_reason TEXT DEFAULT NULL, quantity INT DEFAULT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_297DC52F4F9C0A6E ON activity_grossanlass_procurement_order (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_297DC52FDB805178 ON activity_grossanlass_procurement_order (quote_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE public_found_item_message (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, entity_type VARCHAR(8) NOT NULL, material_id VARCHAR(25) DEFAULT NULL, batch_id VARCHAR(25) DEFAULT NULL, public_code VARCHAR(64) NOT NULL, material_name VARCHAR(512) NOT NULL, department_name VARCHAR(512) NOT NULL, serial_line VARCHAR(512) DEFAULT NULL, message TEXT NOT NULL, sender_name VARCHAR(120) DEFAULT NULL, sender_email VARCHAR(255) DEFAULT NULL, public_url VARCHAR(512) NOT NULL, read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, read_by_user_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'open' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D776B154AE80F5DF ON public_found_item_message (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pfim_dept_unread ON public_found_item_message (department_id, read_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pfim_dept_status ON public_found_item_message (department_id, status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE external_identity (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, provider VARCHAR(32) NOT NULL, external_user_id VARCHAR(255) NOT NULL, email VARCHAR(180) DEFAULT NULL, display_name VARCHAR(180) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_85995B37A76ED395 ON external_identity (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_external_identity_provider_external_user_id ON external_identity (provider, external_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_js_order (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, js_coach_user_id VARCHAR(25) DEFAULT NULL, ordered_by_user_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, form_data JSON DEFAULT NULL, participant_count INT DEFAULT NULL, delivery_type VARCHAR(20) DEFAULT 'franko' NOT NULL, ordered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, submitted_to_coach_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, submitted_by_user_id VARCHAR(25) DEFAULT NULL, coach_email_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, return_confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, generated_pdf_media_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_9750C70581C06096 ON activity_js_order (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_9750C705543DCE1F ON activity_js_order (js_coach_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_9750C705BD37EBDB ON activity_js_order (ordered_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_js_order_status ON activity_js_order (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template_option_delta (id VARCHAR(25) NOT NULL, option_id VARCHAR(25) NOT NULL, component_type VARCHAR(60) NOT NULL, name VARCHAR(160) NOT NULL, qty_delta INT DEFAULT 0 NOT NULL, tracking VARCHAR(20) DEFAULT 'bulk' NOT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, is_generic BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_optdelta_option ON material_template_option_delta (option_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_pack_session_presence (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, display_name VARCHAR(120) NOT NULL, shelf VARCHAR(80) DEFAULT NULL, container_id VARCHAR(25) DEFAULT NULL, journey_step VARCHAR(32) DEFAULT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B666F77B81C06096 ON activity_pack_session_presence (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_presence_activity ON activity_pack_session_presence (activity_id, last_seen_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_pack_presence_activity_user ON activity_pack_session_presence (activity_id, user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE demo_seed_record (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) DEFAULT NULL, scenario_key VARCHAR(40) NOT NULL, seed_key VARCHAR(190) NOT NULL, entity_class VARCHAR(190) NOT NULL, entity_id VARCHAR(64) NOT NULL, managed_hash VARCHAR(64) DEFAULT NULL, catalog_version VARCHAR(20) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_demo_seed_record_department ON demo_seed_record (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_demo_seed_record_key ON demo_seed_record (scenario_key, seed_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_history (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, action VARCHAR(20) NOT NULL, snapshot JSON NOT NULL, changes JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_27E806ABA76ED395 ON activity_history (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_history_activity ON activity_history (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_history_created ON activity_history (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department (id VARCHAR(25) NOT NULL, organisation_id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, billing_address_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, is_grossanlass BOOLEAN DEFAULT false NOT NULL, demo_mode BOOLEAN DEFAULT false NOT NULL, demo_scenario_key VARCHAR(40) DEFAULT NULL, demo_clock_offset_seconds INT DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CD1DE18A9E6B1585 ON department (organisation_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CD1DE18A727ACA70 ON department (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CD1DE18A79D0C0E4 ON department (billing_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_department_demo_scenario_key ON department (demo_scenario_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template_component (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, component_type VARCHAR(60) NOT NULL, name VARCHAR(160) NOT NULL, required_qty INT DEFAULT 1 NOT NULL, is_optional BOOLEAN DEFAULT false NOT NULL, tracking VARCHAR(20) DEFAULT 'bulk' NOT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, repair_types JSON DEFAULT NULL, is_generic BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_comp_template ON material_template_component (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_replenishment_wish (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, quantity_requested INT NOT NULL, notes TEXT DEFAULT NULL, status VARCHAR(16) DEFAULT 'pending' NOT NULL, requested_by_user_id VARCHAR(25) NOT NULL, requested_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, decided_by_user_id VARCHAR(25) DEFAULT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, rejection_reason TEXT DEFAULT NULL, fulfilled_activity_item_id VARCHAR(25) DEFAULT NULL, availability_snapshot JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AA2CB95BA3F589F1 ON activity_replenishment_wish (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_replenishment_wish_status ON activity_replenishment_wish (activity_id, status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_replenishment_wish_activity ON activity_replenishment_wish (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_setting (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, setting_key VARCHAR(100) NOT NULL, setting_value TEXT NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_22DD507BAE80F5DF ON department_setting (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_department_setting_key ON department_setting (department_id, setting_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_company (id VARCHAR(25) NOT NULL, supplier_address_id VARCHAR(25) DEFAULT NULL, linked_department_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, manufacturer_key VARCHAR(120) DEFAULT NULL, join_code VARCHAR(8) DEFAULT NULL, capabilities JSON DEFAULT '[]' NOT NULL, status VARCHAR(20) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CEDA7D5025907470 ON supplier_company (linked_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_supplier_company_status ON supplier_company (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_supplier_company_join_code ON supplier_company (join_code)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_supplier_company_address ON supplier_company (supplier_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_supplier_company_manufacturer_key ON supplier_company (manufacturer_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE audit_event (id VARCHAR(25) NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id VARCHAR(64) NOT NULL, action VARCHAR(64) NOT NULL, actor_user_id VARCHAR(25) DEFAULT NULL, target_user_id VARCHAR(25) DEFAULT NULL, department_id VARCHAR(25) DEFAULT NULL, changes JSON NOT NULL, ip_address VARCHAR(45) DEFAULT NULL, user_agent VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_audit_entity ON audit_event (entity_type, entity_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_audit_actor ON audit_event (actor_user_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_audit_target ON audit_event (target_user_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_audit_department ON audit_event (department_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_audit_created ON audit_event (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE accounting_cost_center (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(255) NOT NULL, account_code VARCHAR(32) DEFAULT NULL, description TEXT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_acc_cc_department ON accounting_cost_center (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_helper (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, origin_department_id VARCHAR(25) DEFAULT NULL, user_id VARCHAR(25) DEFAULT NULL, first_name VARCHAR(100) DEFAULT '' NOT NULL, last_name VARCHAR(100) DEFAULT '' NOT NULL, email VARCHAR(180) DEFAULT NULL, phone VARCHAR(40) DEFAULT NULL, source VARCHAR(10) DEFAULT 'manual' NOT NULL, status VARCHAR(10) DEFAULT 'active' NOT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, note TEXT DEFAULT NULL, occupation VARCHAR(120) DEFAULT NULL, area VARCHAR(100) DEFAULT NULL, skills JSON DEFAULT '[]' NOT NULL, drive_classes JSON DEFAULT '[]' NOT NULL, drive_valid_until DATE DEFAULT NULL, qualifications JSON DEFAULT '[]' NOT NULL, ext_source_id VARCHAR(25) DEFAULT NULL, ext_key VARCHAR(190) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_helper_dept_status_name ON department_grossanlass_helper (department_id, status, last_name, first_name)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_helper_ext ON department_grossanlass_helper (ext_source_id, ext_key) WHERE (ext_source_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_helper_id_dept ON department_grossanlass_helper (id, department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_helper_user ON department_grossanlass_helper (department_id, user_id) WHERE (user_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE accounting_booking (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, cost_center_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) DEFAULT NULL, material_item_id VARCHAR(25) DEFAULT NULL, amount NUMERIC(12, 2) NOT NULL, booked_at DATE NOT NULL, entry_type VARCHAR(32) NOT NULL, payment_method VARCHAR(32) DEFAULT NULL, payment_status VARCHAR(16) DEFAULT 'paid' NOT NULL, receipt_label VARCHAR(255) DEFAULT NULL, notes TEXT DEFAULT NULL, receipts JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D98410E9AE80F5DF ON accounting_booking (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D98410E9FE54D947 ON accounting_booking (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D98410E9A3F589F1 ON accounting_booking (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ab_payment_status ON accounting_booking (department_id, payment_status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ab_department_booked ON accounting_booking (department_id, booked_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ab_cost_center ON accounting_booking (cost_center_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ab_material_item ON accounting_booking (department_id, material_item_id)
SQL);
        $this->addSql(<<<'SQL'
COMMENT ON COLUMN accounting_booking.booked_at IS '(DC2Type:date_immutable)'
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_change_request (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, einsatz_id VARCHAR(25) NOT NULL, requested_by_user_id VARCHAR(25) DEFAULT NULL, note TEXT DEFAULT '' NOT NULL, proposed_starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, proposed_ends_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, proposed_destination_place_id VARCHAR(25) DEFAULT NULL, status VARCHAR(12) DEFAULT 'open' NOT NULL, decision_note TEXT DEFAULT '' NOT NULL, decided_by_user_id VARCHAR(25) DEFAULT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_73CEA3B6AE80F5DF ON department_grossanlass_change_request (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_change_request_einsatz ON department_grossanlass_change_request (einsatz_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE public_code (id VARCHAR(25) NOT NULL, entity_type VARCHAR(32) NOT NULL, entity_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, public_code VARCHAR(18) NOT NULL, is_public BOOLEAN DEFAULT true NOT NULL, status VARCHAR(16) DEFAULT 'active' NOT NULL, redirect_to_code VARCHAR(18) DEFAULT NULL, version INT DEFAULT 1 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_scanned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, scan_count INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_C487249C487249 ON public_code (public_code)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_public_code_entity ON public_code (entity_type, entity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_public_code_department_type ON public_code (department_id, entity_type)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_public_code_active_per_entity ON public_code (entity_type, entity_id, department_id) WHERE ((status)::text = 'active'::text)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE trusted_device (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, credential_hash VARCHAR(64) NOT NULL, label VARCHAR(120) NOT NULL, trusted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_reason VARCHAR(32) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_F37E8F7BA76ED395 ON trusted_device (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_trusted_device_user ON trusted_device (user_id, revoked_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_trusted_device_credential ON trusted_device (credential_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_js_order_item (id VARCHAR(25) NOT NULL, js_order_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, quantity_ordered INT DEFAULT 0 NOT NULL, dotation_suggested INT DEFAULT NULL, order_confirmed BOOLEAN DEFAULT false NOT NULL, quantity_received INT DEFAULT 0 NOT NULL, quantity_returned INT DEFAULT 0 NOT NULL, notes TEXT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_js_order_item_order ON activity_js_order_item (js_order_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_js_order_item_material ON activity_js_order_item (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_commitment (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, inquiry_id VARCHAR(25) DEFAULT NULL, procurement_line_id VARCHAR(25) DEFAULT NULL, order_id VARCHAR(25) DEFAULT NULL, owner_department_id VARCHAR(25) DEFAULT NULL, return_required BOOLEAN DEFAULT false NOT NULL, owner_kind VARCHAR(16) DEFAULT 'grossanlass' NOT NULL, name VARCHAR(255) NOT NULL, family VARCHAR(16) DEFAULT 'material' NOT NULL, origin VARCHAR(16) DEFAULT 'loan' NOT NULL, source VARCHAR(255) NOT NULL, plate VARCHAR(32) DEFAULT NULL, barcode VARCHAR(64) DEFAULT NULL, category_id VARCHAR(64) DEFAULT NULL, released BOOLEAN DEFAULT false NOT NULL, present_from TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, present_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, handover_from TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, handover_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, return_from TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, return_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, wish_label VARCHAR(255) DEFAULT NULL, wish_from TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, wish_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, services JSON NOT NULL, item_details JSON DEFAULT '[]' NOT NULL, quantity INT DEFAULT 1 NOT NULL, packed BOOLEAN DEFAULT false NOT NULL, pack_phase VARCHAR(16) DEFAULT 'anlass' NOT NULL, returned_to_firm BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_commitment_dept ON department_grossanlass_commitment (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_commitment_inquiry ON department_grossanlass_commitment (inquiry_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_commitment_line ON department_grossanlass_commitment (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_commitment_owner_dept ON department_grossanlass_commitment (owner_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_commitment_order ON department_grossanlass_commitment (order_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE print_device_model (id VARCHAR(25) NOT NULL, catalog_key VARCHAR(64) NOT NULL, family VARCHAR(32) NOT NULL, brand VARCHAR(80) NOT NULL, name VARCHAR(120) NOT NULL, compatible_media_keys JSON NOT NULL, status VARCHAR(20) NOT NULL, scope VARCHAR(20) NOT NULL, organisation_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, reviewed_by_user_id VARCHAR(25) DEFAULT NULL, global_requested BOOLEAN DEFAULT false NOT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_print_device_model_key ON print_device_model (catalog_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template_related_accessory (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, name VARCHAR(160) NOT NULL, component_type VARCHAR(60) DEFAULT NULL, is_generic BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_related_accessory_template ON material_template_related_accessory (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_dispatch_event (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, subject_type VARCHAR(16) NOT NULL, subject_id VARCHAR(40) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, action VARCHAR(32) NOT NULL, note TEXT DEFAULT '' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AD0739E1AE80F5DF ON department_grossanlass_dispatch_event (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_dispatch_event_subject ON department_grossanlass_dispatch_event (department_id, subject_type, subject_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_gmail_unmatched (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, gmail_message_id VARCHAR(128) NOT NULL, gmail_thread_id VARCHAR(128) DEFAULT '' NOT NULL, from_email VARCHAR(180) DEFAULT '' NOT NULL, from_name VARCHAR(255) DEFAULT '' NOT NULL, subject VARCHAR(255) DEFAULT '' NOT NULL, body TEXT NOT NULL, received_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, discarded_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_gmail_unmatched_dept ON department_grossanlass_gmail_unmatched (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_gmail_unmatched_msg ON department_grossanlass_gmail_unmatched (department_id, gmail_message_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE accounting_acquisition_follow_up (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, material_batch_id VARCHAR(25) DEFAULT NULL, activity_id VARCHAR(25) DEFAULT NULL, material_item_id VARCHAR(25) DEFAULT NULL, accounting_booking_id VARCHAR(25) DEFAULT NULL, source_kind VARCHAR(32) DEFAULT NULL, source_ref_id VARCHAR(25) DEFAULT NULL, amount NUMERIC(12, 2) NOT NULL, suggested_date DATE NOT NULL, receipt_label VARCHAR(255) DEFAULT NULL, receipts JSON DEFAULT NULL, status VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3E7B4BD8AE80F5DF ON accounting_acquisition_follow_up (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3E7B4BD8B5469AD8 ON accounting_acquisition_follow_up (material_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3E7B4BD881C06096 ON accounting_acquisition_follow_up (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3E7B4BD8A3F589F1 ON accounting_acquisition_follow_up (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3E7B4BD860657BAE ON accounting_acquisition_follow_up (accounting_booking_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_aafu_source ON accounting_acquisition_follow_up (source_kind, source_ref_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_aafu_department_status ON accounting_acquisition_follow_up (department_id, status)
SQL);
        $this->addSql(<<<'SQL'
COMMENT ON COLUMN accounting_acquisition_follow_up.suggested_date IS '(DC2Type:date_immutable)'
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE "group" (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, grossanlass_kind VARCHAR(20) DEFAULT NULL, window_start DATE DEFAULT NULL, window_end DATE DEFAULT NULL, build_status VARCHAR(20) DEFAULT NULL, description TEXT DEFAULT NULL, archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, archived_by_user_id VARCHAR(25) DEFAULT NULL, archive_reason TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_group_department ON "group" (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_group_parent ON "group" (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_history (id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, action VARCHAR(20) DEFAULT 'updated' NOT NULL, snapshot JSON NOT NULL, changes JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_9620ABE4A76ED395 ON material_history (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_history_material ON material_history (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_history_created ON material_history (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_vehicle (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, vehicle_id VARCHAR(25) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1BD29266545317D1 ON activity_vehicle (vehicle_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_vehicle_activity ON activity_vehicle (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_activity_vehicle ON activity_vehicle (activity_id, vehicle_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_material_template (id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, name VARCHAR(160) NOT NULL, description TEXT DEFAULT NULL, manufacturer VARCHAR(255) DEFAULT NULL, model VARCHAR(100) DEFAULT NULL, material_type VARCHAR(20) DEFAULT 'physical_combo' NOT NULL, tent_type VARCHAR(40) DEFAULT NULL, capacity INT DEFAULT NULL, category_hint VARCHAR(255) DEFAULT NULL, unit_price NUMERIC(12, 2) DEFAULT NULL, currency VARCHAR(3) DEFAULT 'CHF' NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, visibility VARCHAR(20) DEFAULT 'private' NOT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, source VARCHAR(40) DEFAULT NULL, legacy_material_template_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1C383C04F66AD73F ON supplier_material_template (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE inbox_message (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, category VARCHAR(32) NOT NULL, type VARCHAR(64) NOT NULL, recipient_scope VARCHAR(20) NOT NULL, recipient_user_id VARCHAR(25) DEFAULT NULL, sender_user_id VARCHAR(25) DEFAULT NULL, activity_id VARCHAR(25) DEFAULT NULL, subject VARCHAR(512) DEFAULT NULL, body TEXT DEFAULT NULL, payload JSON NOT NULL, workflow_status VARCHAR(20) DEFAULT NULL, source_ref_id VARCHAR(32) DEFAULT NULL, read_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, read_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_83893680AE80F5DF ON inbox_message (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_category_workflow ON inbox_message (department_id, category, workflow_status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_source_ref ON inbox_message (source_ref_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_dept_recipient_unread ON inbox_message (department_id, recipient_user_id, read_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_dept_sender ON inbox_message (department_id, sender_user_id, category)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_dept_mw_unread ON inbox_message (department_id, recipient_scope, read_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inbox_activity ON inbox_message (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_return_item (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, returned_by_user_id VARCHAR(25) DEFAULT NULL, quantity_returned INT DEFAULT 0 NOT NULL, quantity_damaged INT DEFAULT 0 NOT NULL, quantity_missing INT DEFAULT 0 NOT NULL, condition_in VARCHAR(50) DEFAULT 'ok' NOT NULL, notes TEXT DEFAULT NULL, returned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_7063FFFB6284AAA2 ON activity_return_item (returned_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_return_item_activity ON activity_return_item (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_return_item_material ON activity_return_item (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_cost (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, procurement_line_id VARCHAR(25) DEFAULT NULL, commitment_id VARCHAR(25) DEFAULT NULL, requesting_group_id VARCHAR(25) DEFAULT NULL, payer_group_id VARCHAR(25) DEFAULT NULL, category_id VARCHAR(25) DEFAULT NULL, partner_address_id VARCHAR(25) DEFAULT NULL, cost_kind VARCHAR(16) NOT NULL, asset_treatment VARCHAR(16) DEFAULT NULL, label VARCHAR(255) NOT NULL, soll_chf NUMERIC(12, 2) DEFAULT NULL, cash_out_chf NUMERIC(12, 2) DEFAULT NULL, deposit_chf NUMERIC(12, 2) DEFAULT NULL, deposit_returned_chf NUMERIC(12, 2) DEFAULT NULL, proceeds_expected_chf NUMERIC(12, 2) DEFAULT NULL, proceeds_actual_chf NUMERIC(12, 2) DEFAULT NULL, status VARCHAR(16) NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4E6316ABC6BABE3 ON department_grossanlass_cost (requesting_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4E6316AB4F0956A ON department_grossanlass_cost (payer_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4E6316A12469DE2 ON department_grossanlass_cost (category_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_4E6316AEF46AC93 ON department_grossanlass_cost (partner_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_dept ON department_grossanlass_cost (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_dept_payer ON department_grossanlass_cost (department_id, payer_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_dept_requesting ON department_grossanlass_cost (department_id, requesting_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_dept_kind ON department_grossanlass_cost (department_id, cost_kind)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_line ON department_grossanlass_cost (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_cost_commitment ON department_grossanlass_cost (commitment_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_ext_payload (id VARCHAR(25) NOT NULL, source_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, origin VARCHAR(8) NOT NULL, http_status INT DEFAULT NULL, body_hash CHAR(64) NOT NULL, body TEXT NOT NULL, byte_size INT NOT NULL, fetched_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, seen_count INT DEFAULT 1 NOT NULL, fetched_by_user_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_ext_payload_source ON department_grossanlass_ext_payload (source_id, fetched_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE display_pairing_request (id VARCHAR(25) NOT NULL, token_hash CHAR(64) NOT NULL, poll_secret_hash CHAR(64) NOT NULL, user_code VARCHAR(8) NOT NULL, status VARCHAR(16) NOT NULL, screen_id VARCHAR(25) DEFAULT NULL, approved_by_user_id VARCHAR(25) DEFAULT NULL, device_name VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, approved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, consumed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_display_pairing_expires ON display_pairing_request (expires_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_display_pairing_token_hash ON display_pairing_request (token_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_repair_template (id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, template_key VARCHAR(50) NOT NULL, prices_json JSON NOT NULL, flat_rate_chf NUMERIC(10, 2) DEFAULT NULL, services_json JSON NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_supplier_repair_template_company ON supplier_repair_template (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_supplier_repair_template ON supplier_repair_template (supplier_company_id, template_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_delivery_line (id VARCHAR(25) NOT NULL, delivery_id VARCHAR(25) NOT NULL, catalog_item_id VARCHAR(25) NOT NULL, qty INT DEFAULT 1 NOT NULL, unit_price NUMERIC(12, 2) DEFAULT NULL, serial_numbers JSON DEFAULT '[]' NOT NULL, component_serials JSON DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1255FCAB12136921 ON supplier_delivery_line (delivery_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1255FCAB1DDDAF72 ON supplier_delivery_line (catalog_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE accounting_cost_center_rule (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, cost_center_id VARCHAR(25) NOT NULL, source_kind VARCHAR(32) NOT NULL, default_entry_type VARCHAR(32) DEFAULT NULL, default_payment_method VARCHAR(32) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_FE62F1CCE28F9437 ON accounting_cost_center_rule (cost_center_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_accr_dept ON accounting_cost_center_rule (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uk_accr_dept_source ON accounting_cost_center_rule (department_id, source_kind)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_workshop_case (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, title VARCHAR(255) NOT NULL, description TEXT DEFAULT '' NOT NULL, origin VARCHAR(16) DEFAULT 'loan' NOT NULL, owner_firm_name VARCHAR(255) DEFAULT '' NOT NULL, material_label VARCHAR(255) DEFAULT '' NOT NULL, path VARCHAR(24) DEFAULT 'repair' NOT NULL, status VARCHAR(24) DEFAULT 'open' NOT NULL, created_by_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_workshop_case_dept ON department_grossanlass_workshop_case (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_workshop_case_status ON department_grossanlass_workshop_case (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_display_screen (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, public_id VARCHAR(25) NOT NULL, access_code_hash VARCHAR(255) NOT NULL, access_code_hint VARCHAR(2) DEFAULT NULL, code_version INT DEFAULT 1 NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, subtitle_text VARCHAR(500) DEFAULT NULL, show_activities BOOLEAN DEFAULT true NOT NULL, show_workshop BOOLEAN DEFAULT true NOT NULL, activity_types JSON DEFAULT '["activity","camp","event","external"]' NOT NULL, activity_statuses JSON DEFAULT '["submitted","approved","packing","packed","at_event"]' NOT NULL, workshop_statuses JSON DEFAULT '["open","in_progress","waiting_parts"]' NOT NULL, show_statistics BOOLEAN DEFAULT false NOT NULL, layout_draft JSON DEFAULT NULL, layout_draft_version INT DEFAULT 0 NOT NULL, layout_draft_origin JSON DEFAULT NULL, layout_draft_updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, layout_published_number INT DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_department_display_department ON department_display_screen (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_department_display_public_id ON department_display_screen (public_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_skill (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(80) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_vehicle_need (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, procurement_line_id VARCHAR(25) DEFAULT NULL, purpose VARCHAR(16) DEFAULT 'site_use' NOT NULL, vehicle_label VARCHAR(255) DEFAULT '' NOT NULL, task_label VARCHAR(255) DEFAULT '' NOT NULL, category_label VARCHAR(255) DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, duration_minutes INT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_DCED7A90AE80F5DF ON department_grossanlass_vehicle_need (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_DCED7A904F9C0A6E ON department_grossanlass_vehicle_need (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_vehicle_need_group ON department_grossanlass_vehicle_need (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_print_preset (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, device_model_id VARCHAR(25) NOT NULL, media_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, cut_length_mm INT DEFAULT NULL, is_default BOOLEAN DEFAULT false NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_DBE5F842F741EEC7 ON department_print_preset (device_model_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_DBE5F842EA9FDD75 ON department_print_preset (media_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_dept_print_preset_dept ON department_print_preset (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE onboarding_sandbox_state (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) DEFAULT NULL, camp_id VARCHAR(25) DEFAULT NULL, venue_id VARCHAR(25) DEFAULT NULL, last_for_tour VARCHAR(64) DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6AA2A352A76ED395 ON onboarding_sandbox_state (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6AA2A35281C06096 ON onboarding_sandbox_state (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6AA2A35277075ABB ON onboarding_sandbox_state (camp_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6AA2A35240A73EBA ON onboarding_sandbox_state (venue_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_onboarding_sandbox_state_dept ON onboarding_sandbox_state (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_onboarding_sandbox_dept_user ON onboarding_sandbox_state (department_id, user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_ext_run (id VARCHAR(25) NOT NULL, source_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, payload_id VARCHAR(25) DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, finished_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, outcome VARCHAR(10) NOT NULL, created_count INT DEFAULT 0 NOT NULL, updated_count INT DEFAULT 0 NOT NULL, unchanged_count INT DEFAULT 0 NOT NULL, removed_count INT DEFAULT 0 NOT NULL, conflict_count INT DEFAULT 0 NOT NULL, errors JSON DEFAULT '[]' NOT NULL, user_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_ext_run_source ON department_grossanlass_ext_run (source_id, started_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE membership (user_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, role VARCHAR(20) NOT NULL, is_primary BOOLEAN DEFAULT false NOT NULL, is_js_coach BOOLEAN DEFAULT false NOT NULL, is_helper BOOLEAN DEFAULT false NOT NULL, notification_email VARCHAR(180) DEFAULT NULL, PRIMARY KEY(user_id, department_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_86FFD285A76ED395 ON membership (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_86FFD285AE80F5DF ON membership (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE refresh_tokens (id INT NOT NULL, session_id UUID DEFAULT NULL, refresh_token VARCHAR(128) NOT NULL, username VARCHAR(255) NOT NULL, valid TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_9BACE7E1C74F2195 ON refresh_tokens (refresh_token)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_refresh_tokens_session ON refresh_tokens (session_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE "user" (id VARCHAR(25) NOT NULL, profile_id VARCHAR(25) NOT NULL, created_by VARCHAR(25) DEFAULT NULL, last_used_department_id VARCHAR(25) DEFAULT NULL, last_used_supplier_company_id VARCHAR(25) DEFAULT NULL, state VARCHAR(16) DEFAULT 'active' NOT NULL, password VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, email_verified BOOLEAN DEFAULT false NOT NULL, email_verification_token VARCHAR(64) DEFAULT NULL, email_verification_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, pending_email VARCHAR(180) DEFAULT NULL, password_reset_code_hash VARCHAR(64) DEFAULT NULL, password_reset_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, password_reset_last_requested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, password_reset_window_started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, password_reset_request_count SMALLINT DEFAULT 0 NOT NULL, password_reset_attempt_count SMALLINT DEFAULT 0 NOT NULL, password_reset_locked_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, google_id VARCHAR(64) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_8D93D64976F5C865 ON "user" (google_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_8D93D649CCFA12B8 ON "user" (profile_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8D93D649DE12AB56 ON "user" (created_by)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8D93D649AE37D349 ON "user" (last_used_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8D93D649F3718EE6 ON "user" (last_used_supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_user_password_reset_expires ON "user" (password_reset_expires_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_user_email_verification_token ON "user" (email_verification_token)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_user_google_id ON "user" (google_id) WHERE (google_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_item (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, parent_activity_item_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, submitter_department_id VARCHAR(25) DEFAULT NULL, config_snapshot JSON DEFAULT NULL, quantity INT DEFAULT 1 NOT NULL, priority VARCHAR(20) DEFAULT 'normal' NOT NULL, status VARCHAR(20) DEFAULT 'requested' NOT NULL, notes TEXT DEFAULT NULL, is_consumable BOOLEAN DEFAULT false NOT NULL, is_replenishment BOOLEAN DEFAULT false NOT NULL, unit_price NUMERIC(10, 2) DEFAULT NULL, line_total NUMERIC(12, 2) DEFAULT NULL, price_type VARCHAR(20) DEFAULT 'free', created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1CDFFE8CA6A1568D ON activity_item (parent_activity_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1CDFFE8C7D182D95 ON activity_item (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_1CDFFE8CE1154775 ON activity_item (submitter_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_item_activity ON activity_item (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_item_material ON activity_item (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_round (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, created_by_user_id VARCHAR(25) NOT NULL, name VARCHAR(255) NOT NULL, round_type VARCHAR(32) DEFAULT 'ressort_wuensche' NOT NULL, form_purpose VARCHAR(32) DEFAULT 'material_wish' NOT NULL, status VARCHAR(20) DEFAULT 'scheduled' NOT NULL, opens_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, closes_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, use_auto_schedule BOOLEAN DEFAULT false NOT NULL, opened_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D65D18337D182D95 ON activity_grossanlass_round (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_round_activity ON activity_grossanlass_round (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_round_status ON activity_grossanlass_round (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_quote (id VARCHAR(25) NOT NULL, procurement_line_id VARCHAR(25) NOT NULL, supplier_address_id VARCHAR(25) DEFAULT NULL, inquiry_id VARCHAR(25) DEFAULT NULL, supplier VARCHAR(255) NOT NULL, pdf_filename VARCHAR(255) DEFAULT NULL, amount_chf NUMERIC(12, 2) NOT NULL, notes TEXT DEFAULT NULL, delivery_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, lead_days INT DEFAULT NULL, inbound_mode VARCHAR(16) DEFAULT NULL, return_needed BOOLEAN DEFAULT false NOT NULL, return_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, selected BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B7259D439446629C ON activity_grossanlass_procurement_quote (supplier_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B7259D43A7AD6D71 ON activity_grossanlass_procurement_quote (inquiry_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_procurement_quote_line ON activity_grossanlass_procurement_quote (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE batch_storage_allocation (id VARCHAR(25) NOT NULL, batch_id VARCHAR(25) NOT NULL, container_batch_id VARCHAR(25) DEFAULT NULL, rack_id VARCHAR(25) DEFAULT NULL, slot_id VARCHAR(25) DEFAULT NULL, qty INT NOT NULL, department_id VARCHAR(25) NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_951EF2B959E5119C ON batch_storage_allocation (slot_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_batch_alloc_batch ON batch_storage_allocation (batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_batch_alloc_department ON batch_storage_allocation (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_batch_alloc_rack ON batch_storage_allocation (rack_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_batch_alloc_container ON batch_storage_allocation (container_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_config (activity_id VARCHAR(25) NOT NULL, grossanlass_role VARCHAR(20) NOT NULL, PRIMARY KEY(activity_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_batch (id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, supplier_id VARCHAR(25) DEFAULT NULL, storage_address_id VARCHAR(25) DEFAULT NULL, rack_id VARCHAR(25) DEFAULT NULL, slot_id VARCHAR(25) DEFAULT NULL, source_batch_id VARCHAR(25) DEFAULT NULL, acquired_on DATE NOT NULL, label VARCHAR(80) DEFAULT NULL, qty INT NOT NULL, unit_price NUMERIC(12, 2) DEFAULT NULL, external_ref VARCHAR(120) DEFAULT NULL, notes TEXT DEFAULT NULL, is_initial BOOLEAN DEFAULT false NOT NULL, batch_type VARCHAR(20) DEFAULT 'purchase' NOT NULL, status VARCHAR(20) DEFAULT 'active' NOT NULL, invoice_number VARCHAR(100) DEFAULT NULL, serial_number VARCHAR(100) DEFAULT NULL, ean VARCHAR(13) DEFAULT NULL, barcode_tag VARCHAR(50) DEFAULT NULL, size_length VARCHAR(120) DEFAULT NULL, pack_size INT DEFAULT NULL, pack_unit VARCHAR(40) DEFAULT NULL, expiry_date DATE DEFAULT NULL, is_container BOOLEAN DEFAULT false NOT NULL, conversion_group_id VARCHAR(40) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9AA3F589F1 ON material_batch (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9A2ADD6D8C ON material_batch (supplier_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9A65E0A9FB ON material_batch (storage_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9A8E86A33E ON material_batch (rack_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9A59E5119C ON material_batch (slot_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AEECFE9AB0BE88A8 ON material_batch (source_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_batch_acquired ON material_batch (acquired_on)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_batch_conversion_group ON material_batch (conversion_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_material_batch_status ON material_batch (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_group_share (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, target_group_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_group_share_dept ON department_grossanlass_group_share (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_group_share_target ON department_grossanlass_group_share (target_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_group_share ON department_grossanlass_group_share (group_id, target_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE user_drive_license (user_id VARCHAR(25) NOT NULL, drive_classes JSON NOT NULL, valid_until DATE DEFAULT NULL, document_filename VARCHAR(255) DEFAULT '' NOT NULL, document_original_name VARCHAR(255) DEFAULT '' NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(user_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE user_recovery_code (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, code_hash VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_user_recovery_code_user ON user_recovery_code (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_guest_share (id VARCHAR(25) NOT NULL, host_department_id VARCHAR(25) NOT NULL, guest_department_id VARCHAR(25) NOT NULL, commitment_id VARCHAR(25) DEFAULT NULL, kind VARCHAR(16) DEFAULT 'offer' NOT NULL, status VARCHAR(16) DEFAULT 'offered' NOT NULL, name VARCHAR(255) NOT NULL, qty INT DEFAULT 1 NOT NULL, family VARCHAR(16) DEFAULT 'material' NOT NULL, material_item_id VARCHAR(25) DEFAULT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CCEBC9E9680FAE08 ON department_grossanlass_guest_share (commitment_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_guest_share_host ON department_grossanlass_guest_share (host_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_guest_share_guest ON department_grossanlass_guest_share (guest_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_map (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(255) NOT NULL, image_filename VARCHAR(255) DEFAULT NULL, image_width INT DEFAULT 0 NOT NULL, image_height INT DEFAULT 0 NOT NULL, bounds_north DOUBLE PRECISION DEFAULT NULL, bounds_south DOUBLE PRECISION DEFAULT NULL, bounds_east DOUBLE PRECISION DEFAULT NULL, bounds_west DOUBLE PRECISION DEFAULT NULL, overlay_opacity DOUBLE PRECISION DEFAULT '0.92' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_map_dept ON department_grossanlass_map (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_combo_option_delta (id VARCHAR(25) NOT NULL, option_id VARCHAR(25) NOT NULL, component_material_id VARCHAR(25) NOT NULL, qty_delta INT DEFAULT 0 NOT NULL, assignment_mode VARCHAR(20) DEFAULT 'bulk' NOT NULL, tracking VARCHAR(20) DEFAULT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_optdelta_option ON material_combo_option_delta (option_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_optdelta_component ON material_combo_option_delta (component_material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_repair_template (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, template_key VARCHAR(50) NOT NULL, prices_json JSON NOT NULL, flat_rate_chf NUMERIC(10, 2) DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_dept_repair_template_dept ON department_repair_template (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_dept_repair_template ON department_repair_template (department_id, template_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE security_alert_event (id VARCHAR(25) NOT NULL, alert_type VARCHAR(64) NOT NULL, severity VARCHAR(16) NOT NULL, source_key VARCHAR(190) NOT NULL, window_minutes INT NOT NULL, event_count INT NOT NULL, ip_address VARCHAR(64) DEFAULT NULL, identifier VARCHAR(190) DEFAULT NULL, path VARCHAR(190) NOT NULL, status_code INT DEFAULT NULL, context JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_security_alert_created ON security_alert_event (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_security_alert_type_created ON security_alert_event (alert_type, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_task_helper_need (task_id VARCHAR(25) NOT NULL, label VARCHAR(120) DEFAULT '' NOT NULL, required_count INT DEFAULT 0 NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(task_id, label))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_staffing_need (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, task_id VARCHAR(25) NOT NULL, label VARCHAR(120) DEFAULT '' NOT NULL, required_count INT DEFAULT 0 NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, origin VARCHAR(10) DEFAULT 'manual' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_need_task ON department_grossanlass_staffing_need (task_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_need_dept_window ON department_grossanlass_staffing_need (department_id, starts_at, ends_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_staffing_need_id_dept ON department_grossanlass_staffing_need (id, department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_staffing_need_migrated ON department_grossanlass_staffing_need (task_id, label) WHERE ((origin)::text = 'migrated'::text)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE workshop_ticket (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, material_batch_id VARCHAR(25) DEFAULT NULL, activity_id VARCHAR(25) DEFAULT NULL, issue_report_id VARCHAR(25) DEFAULT NULL, assigned_to_user_id VARCHAR(25) DEFAULT NULL, assigned_to_supplier_company_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, type VARCHAR(20) DEFAULT 'repair' NOT NULL, priority VARCHAR(20) DEFAULT 'normal' NOT NULL, status VARCHAR(20) DEFAULT 'open' NOT NULL, strategy VARCHAR(30) DEFAULT 'triage' NOT NULL, phase VARCHAR(30) DEFAULT NULL, repair_checklist JSON DEFAULT NULL, affected_quantity INT DEFAULT NULL, title VARCHAR(200) NOT NULL, description TEXT DEFAULT NULL, estimated_cost NUMERIC(10, 2) DEFAULT NULL, actual_cost NUMERIC(10, 2) DEFAULT NULL, parts_used JSON DEFAULT NULL, photos JSON DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, resolution_notes TEXT DEFAULT NULL, resolution_action VARCHAR(20) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68AB5469AD8 ON workshop_ticket (material_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68A81C06096 ON workshop_ticket (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68AA01768A ON workshop_ticket (issue_report_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68A11578D11 ON workshop_ticket (assigned_to_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68A10FB6567 ON workshop_ticket (assigned_to_supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6A2AD68A7D182D95 ON workshop_ticket (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_department ON workshop_ticket (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_status ON workshop_ticket (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_material ON workshop_ticket (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_type ON workshop_ticket (type)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_priority ON workshop_ticket (priority)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_strategy ON workshop_ticket (strategy)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_workshop_phase ON workshop_ticket (phase)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_combo_option_group (id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, selection_type VARCHAR(20) DEFAULT 'exclusive' NOT NULL, min_select INT DEFAULT 0 NOT NULL, max_select INT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_optgroup_material ON material_combo_option_group (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_closure_approval (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, role VARCHAR(8) NOT NULL, user_id VARCHAR(25) NOT NULL, approved_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_closure_approval_role ON department_grossanlass_closure_approval (department_id, role)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_offer (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, commitment_id VARCHAR(25) DEFAULT NULL, title VARCHAR(255) NOT NULL, description TEXT DEFAULT '' NOT NULL, price_chf NUMERIC(12, 2) NOT NULL, quantity INT NOT NULL, item_condition VARCHAR(12) DEFAULT 'good' NOT NULL, pickup_place VARCHAR(255) DEFAULT '' NOT NULL, visibility VARCHAR(16) DEFAULT 'public' NOT NULL, status VARCHAR(12) DEFAULT 'draft' NOT NULL, available_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_offer_dept ON department_grossanlass_offer (department_id, status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_offer_reservation (id VARCHAR(25) NOT NULL, offer_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, quantity INT NOT NULL, buyer_name VARCHAR(255) NOT NULL, buyer_email VARCHAR(180) NOT NULL, buyer_phone VARCHAR(64) DEFAULT '' NOT NULL, buyer_address VARCHAR(500) DEFAULT '' NOT NULL, status VARCHAR(12) DEFAULT 'reserved' NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, decided_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_offer_res_offer ON department_grossanlass_offer_reservation (offer_id, status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_api_key (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, key_hash VARCHAR(64) NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_api_key_hash ON department_grossanlass_api_key (key_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_api_key_dept ON department_grossanlass_api_key (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_helper_access (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, helper_id VARCHAR(25) NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_helper_access_hash ON department_grossanlass_helper_access (token_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_helper_access_helper ON department_grossanlass_helper_access (helper_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_helper_availability (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, helper_id VARCHAR(25) NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ext_record_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_helper_avail_helper ON department_grossanlass_helper_availability (helper_id, starts_at, ends_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_helper_avail_dept ON department_grossanlass_helper_availability (department_id, starts_at, ends_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_helper_avail_ext ON department_grossanlass_helper_availability (ext_record_id) WHERE (ext_record_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE repair_template (id VARCHAR(25) NOT NULL, template_key VARCHAR(50) NOT NULL, name VARCHAR(160) NOT NULL, material_class VARCHAR(30) DEFAULT 'tent' NOT NULL, structure_json JSON NOT NULL, diagram_json JSON DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_repair_template_active ON repair_template (is_active)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_repair_template_key ON repair_template (template_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE external_structure_identity (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) DEFAULT NULL, group_id VARCHAR(25) DEFAULT NULL, organisation_id VARCHAR(25) DEFAULT NULL, provider VARCHAR(32) NOT NULL, external_group_id VARCHAR(255) NOT NULL, external_type VARCHAR(128) DEFAULT NULL, external_name VARCHAR(255) DEFAULT NULL, external_parent_id VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_external_structure_department ON external_structure_identity (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_external_structure_group ON external_structure_identity (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_external_structure_organisation ON external_structure_identity (organisation_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_external_structure_provider_group ON external_structure_identity (provider, external_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE storage_rack (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, storage_address_id VARCHAR(25) NOT NULL, name VARCHAR(80) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_storage_rack_department ON storage_rack (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_storage_rack_address ON storage_rack (storage_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_storage_rack_name ON storage_rack (department_id, storage_address_id, name)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_category (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, name VARCHAR(100) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, rahmen_chf NUMERIC(12, 2) DEFAULT NULL, system_key VARCHAR(32) DEFAULT NULL, kind VARCHAR(16) DEFAULT 'package' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gpc_dept ON activity_grossanlass_procurement_category (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gpc_parent ON activity_grossanlass_procurement_category (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_gpc_dept_system_key ON activity_grossanlass_procurement_category (department_id, system_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_tour_event (id VARCHAR(25) NOT NULL, tour_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, action VARCHAR(24) NOT NULL, note TEXT DEFAULT '' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_tour_event_tour ON department_grossanlass_tour_event (tour_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE category (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, name VARCHAR(100) NOT NULL, description TEXT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_64C19C1AE80F5DF ON category (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_64C19C1727ACA70 ON category (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_line (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, category_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) NOT NULL, wish_kind VARCHAR(20) NOT NULL, label VARCHAR(255) NOT NULL, quantity INT NOT NULL, quantity_asked INT DEFAULT NULL, asked_wish_ids JSON DEFAULT NULL, location VARCHAR(255) NOT NULL, notes TEXT DEFAULT NULL, source_quantity_ack INT DEFAULT NULL, status VARCHAR(32) DEFAULT 'bedarf' NOT NULL, source VARCHAR(20) DEFAULT 'from_wish' NOT NULL, supply_mode VARCHAR(16) DEFAULT 'open' NOT NULL, self_organized BOOLEAN DEFAULT false NOT NULL, pickup_need VARCHAR(8) DEFAULT NULL, pickup_place VARCHAR(255) DEFAULT NULL, return_needed BOOLEAN DEFAULT false NOT NULL, quantity_unit VARCHAR(8) DEFAULT 'Stk' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_534FCCD87D182D95 ON activity_grossanlass_procurement_line (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gpl_source ON activity_grossanlass_procurement_line (source)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_procurement_dept ON activity_grossanlass_procurement_line (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_procurement_group ON activity_grossanlass_procurement_line (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_procurement_status ON activity_grossanlass_procurement_line (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gpl_category ON activity_grossanlass_procurement_line (category_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE user_session (id UUID NOT NULL, user_id VARCHAR(25) NOT NULL, trusted_device_id VARCHAR(25) DEFAULT NULL, auth_method VARCHAR(32) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, user_agent VARCHAR(255) DEFAULT NULL, mfa_verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, mfa_source VARCHAR(24) DEFAULT NULL, step_up_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_reason VARCHAR(32) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8849CBDEA76ED395 ON user_session (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8849CBDE35439ACD ON user_session (trusted_device_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_user_session_user ON user_session (user_id, revoked_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_transport_tour_item (id VARCHAR(25) NOT NULL, tour_id VARCHAR(25) NOT NULL, pack_container_id VARCHAR(25) DEFAULT NULL, pack_item_id VARCHAR(25) DEFAULT NULL, quantity INT DEFAULT NULL, measured_weight_kg NUMERIC(10, 2) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_transport_tour_item_tour ON activity_transport_tour_item (tour_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE midata_membership_candidate (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, provider VARCHAR(32) NOT NULL, external_group_id VARCHAR(255) NOT NULL, external_role_class VARCHAR(128) NOT NULL, display_name VARCHAR(255) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_44965A8DA76ED395 ON midata_membership_candidate (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_midata_candidate_user_group ON midata_membership_candidate (user_id, provider, external_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE profile (id VARCHAR(25) NOT NULL, email VARCHAR(180) NOT NULL, first_name VARCHAR(100) DEFAULT NULL, last_name VARCHAR(100) DEFAULT NULL, nickname VARCHAR(50) DEFAULT NULL, avatar_initials VARCHAR(2) DEFAULT NULL, language VARCHAR(5) DEFAULT 'de' NOT NULL, roles JSON NOT NULL, admin_capabilities JSON DEFAULT NULL, background_color VARCHAR(7) DEFAULT NULL, text_color VARCHAR(7) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_8157AA0FE7927C74 ON profile (email)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_gmail_account (department_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, email VARCHAR(180) NOT NULL, provider VARCHAR(16) DEFAULT 'gmail' NOT NULL, refresh_token_enc TEXT NOT NULL, access_token_enc TEXT DEFAULT NULL, access_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, label_map JSON NOT NULL, connected_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(department_id, user_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_tour (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, status VARCHAR(16) DEFAULT 'draft' NOT NULL, vehicle_id VARCHAR(25) DEFAULT NULL, chauffeur_user_id VARCHAR(25) DEFAULT NULL, trailer VARCHAR(80) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, confirmed_by_user_id VARCHAR(25) DEFAULT NULL, confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, closed_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_tour_dept ON department_grossanlass_tour (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_pack_container (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, container_batch_id VARCHAR(25) DEFAULT NULL, source_activity_item_id VARCHAR(25) DEFAULT NULL, label VARCHAR(120) NOT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_313497CD8549E218 ON activity_pack_container (source_activity_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_container_activity ON activity_pack_container (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_container_batch ON activity_pack_container (container_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_pack_container_activity_batch ON activity_pack_container (activity_id, container_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE inventory_task (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, workshop_ticket_id VARCHAR(25) DEFAULT NULL, title VARCHAR(200) NOT NULL, status VARCHAR(20) DEFAULT 'open' NOT NULL, lines_json JSON NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inventory_task_department ON inventory_task (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inventory_task_status ON inventory_task (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_inventory_task_workshop_ticket ON inventory_task (workshop_ticket_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_dependency (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, kind VARCHAR(8) NOT NULL, mode VARCHAR(16) DEFAULT 'sequential' NOT NULL, mode_changed_by_user_id VARCHAR(25) DEFAULT NULL, mode_changed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, successor_id VARCHAR(25) NOT NULL, predecessor_id VARCHAR(25) NOT NULL, created_by_user_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, released_by_user_id VARCHAR(25) DEFAULT NULL, released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, release_reason TEXT DEFAULT NULL, removed_by_user_id VARCHAR(25) DEFAULT NULL, removed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3FD104AFAE80F5DF ON department_grossanlass_dependency (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_dependency_successor ON department_grossanlass_dependency (department_id, kind, successor_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_dependency_predecessor ON department_grossanlass_dependency (department_id, kind, predecessor_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_staffing_assignment (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, need_id VARCHAR(25) NOT NULL, helper_id VARCHAR(25) NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ends_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, status VARCHAR(12) DEFAULT 'planned' NOT NULL, override_reason TEXT DEFAULT NULL, override_by_user_id VARCHAR(25) DEFAULT NULL, override_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, status_before_conflict VARCHAR(12) DEFAULT NULL, conflict_info JSON DEFAULT NULL, conflict_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, version INT DEFAULT 1 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_assign_helper ON department_grossanlass_staffing_assignment (helper_id, starts_at, ends_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_assign_need ON department_grossanlass_staffing_assignment (need_id, starts_at, ends_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_staffing_assign_id_dept ON department_grossanlass_staffing_assignment (id, department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_task (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, title VARCHAR(255) NOT NULL, description TEXT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, starts_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, duration_minutes INT DEFAULT NULL, assignee_user_id VARCHAR(25) DEFAULT NULL, is_default BOOLEAN DEFAULT false NOT NULL, status VARCHAR(16) DEFAULT 'open' NOT NULL, blocked_reason TEXT DEFAULT NULL, blocked_by_user_id VARCHAR(25) DEFAULT NULL, blocked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, rework_event_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_task_dept ON department_grossanlass_task (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_task_group ON department_grossanlass_task (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_task_rework_event ON department_grossanlass_task (rework_event_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_task_default_per_group ON department_grossanlass_task (group_id) WHERE is_default
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_task_id_dept ON department_grossanlass_task (id, department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_ext_change (id VARCHAR(25) NOT NULL, record_id VARCHAR(25) NOT NULL, run_id VARCHAR(25) DEFAULT NULL, change_type VARCHAR(12) NOT NULL, old_data JSON DEFAULT NULL, new_data JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_ext_change_record ON department_grossanlass_ext_change (record_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_ext_change_run ON department_grossanlass_ext_change (run_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_budget_area (department_id VARCHAR(25) NOT NULL, area VARCHAR(16) NOT NULL, limit_chf NUMERIC(12, 2) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(department_id, area))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE join_request (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, reviewed_by VARCHAR(25) DEFAULT NULL, status VARCHAR(16) DEFAULT 'pending' NOT NULL, message TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E932E4FFA76ED395 ON join_request (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E932E4FFAE80F5DF ON join_request (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E932E4FF85D7FB47 ON join_request (reviewed_by)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_join_request_status ON join_request (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) DEFAULT NULL, manufacturer_address_id VARCHAR(25) DEFAULT NULL, category_id VARCHAR(25) DEFAULT NULL, scope VARCHAR(20) DEFAULT 'global' NOT NULL, name VARCHAR(160) NOT NULL, description TEXT DEFAULT NULL, manufacturer VARCHAR(255) DEFAULT NULL, template_kind VARCHAR(20) DEFAULT NULL, template_domain VARCHAR(40) DEFAULT NULL, model VARCHAR(100) DEFAULT NULL, material_type VARCHAR(20) DEFAULT 'physical_combo' NOT NULL, tent_type VARCHAR(40) DEFAULT NULL, capacity INT DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, source VARCHAR(40) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D1B83B2122A39475 ON material_template (manufacturer_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D1B83B2112469DE2 ON material_template (category_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_template_department ON material_template (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_template_manufacturer ON material_template (manufacturer)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_template_scope ON material_template (scope)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_ext_source (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, base_url VARCHAR(500) DEFAULT '' NOT NULL, endpoint_path VARCHAR(300) DEFAULT '' NOT NULL, auth_type VARCHAR(12) DEFAULT 'none' NOT NULL, auth_header VARCHAR(80) DEFAULT NULL, auth_user VARCHAR(180) DEFAULT NULL, secret_enc TEXT DEFAULT NULL, mapping JSON DEFAULT '{}' NOT NULL, snapshot_complete BOOLEAN DEFAULT false NOT NULL, connection_status VARCHAR(12) DEFAULT 'never' NOT NULL, last_tested_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_error VARCHAR(500) DEFAULT NULL, last_success_sync_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_ext_source_id_dept ON department_grossanlass_ext_source (id, department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_pack_item (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, packed_by_user_id VARCHAR(25) DEFAULT NULL, quantity_ordered INT DEFAULT 0 NOT NULL, quantity_packed INT DEFAULT 0 NOT NULL, quantity_transport_to INT DEFAULT 0 NOT NULL, quantity_issued INT DEFAULT 0 NOT NULL, quantity_transport_back INT DEFAULT 0 NOT NULL, quantity_returned INT DEFAULT 0 NOT NULL, quantity_stored INT DEFAULT 0 NOT NULL, quantity_wet INT DEFAULT 0 NOT NULL, wet_hung BOOLEAN DEFAULT NULL, wet_drying_storage_address_id VARCHAR(25) DEFAULT NULL, wet_drying_rack_id VARCHAR(25) DEFAULT NULL, wet_drying_slot_id VARCHAR(25) DEFAULT NULL, wet_drying_location_label VARCHAR(255) DEFAULT NULL, wet_workshop_ticket_id VARCHAR(25) DEFAULT NULL, condition_out VARCHAR(50) DEFAULT 'ok' NOT NULL, batch_numbers TEXT DEFAULT NULL, notes TEXT DEFAULT NULL, packed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B1825B10460CE31C ON activity_pack_item (packed_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_item_activity ON activity_pack_item (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_item_material ON activity_pack_item (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_task_step (id VARCHAR(25) NOT NULL, task_id VARCHAR(25) NOT NULL, label VARCHAR(255) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, is_done BOOLEAN DEFAULT false NOT NULL, done_by_user_id VARCHAR(25) DEFAULT NULL, done_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_task_step_task ON department_grossanlass_task_step (task_id, sort_order)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_unterlager (id VARCHAR(25) NOT NULL, host_department_id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_unterlager_host ON department_grossanlass_unterlager (host_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_unterlager_parent ON department_grossanlass_unterlager (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_tour_item (id VARCHAR(25) NOT NULL, tour_id VARCHAR(25) NOT NULL, einsatz_id VARCHAR(25) DEFAULT NULL, vehicle_need_id VARCHAR(25) DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, outcome VARCHAR(16) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_tour_item_tour ON department_grossanlass_tour_item (tour_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_ga_tour_item_einsatz ON department_grossanlass_tour_item (einsatz_id) WHERE (outcome IS NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_ga_tour_item_vehicle_need ON department_grossanlass_tour_item (vehicle_need_id) WHERE (outcome IS NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_surplus_report (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, reported_by_user_id VARCHAR(25) DEFAULT NULL, material_item_id VARCHAR(25) DEFAULT NULL, resolved_batch_id VARCHAR(25) DEFAULT NULL, inventory_task_id VARCHAR(25) DEFAULT NULL, name_free_text VARCHAR(255) NOT NULL, qty INT DEFAULT 1 NOT NULL, kind VARCHAR(20) DEFAULT 'food' NOT NULL, expiry_date DATE DEFAULT NULL, status VARCHAR(20) DEFAULT 'open' NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B9750258B79DEF28 ON activity_surplus_report (reported_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B97502586AF142E7 ON activity_surplus_report (resolved_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B9750258CCB2A77A ON activity_surplus_report (inventory_task_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_surplus_report_activity ON activity_surplus_report (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_surplus_report_department ON activity_surplus_report (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_surplus_report_status ON activity_surplus_report (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_surplus_report_material ON activity_surplus_report (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_ext_record (id VARCHAR(25) NOT NULL, source_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, external_key VARCHAR(190) NOT NULL, state VARCHAR(12) DEFAULT 'active' NOT NULL, data JSON DEFAULT '{}' NOT NULL, content_hash CHAR(64) NOT NULL, payload_id VARCHAR(25) DEFAULT NULL, helper_id VARCHAR(25) DEFAULT NULL, first_imported_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_synced_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_ext_record_helper ON department_grossanlass_ext_record (helper_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_ext_record_key ON department_grossanlass_ext_record (source_id, external_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE address (id VARCHAR(25) NOT NULL, parent_id VARCHAR(25) DEFAULT NULL, scope VARCHAR(20) DEFAULT 'department' NOT NULL, department_id VARCHAR(25) DEFAULT NULL, supplier_company_id VARCHAR(25) DEFAULT NULL, type VARCHAR(50) DEFAULT 'general' NOT NULL, name VARCHAR(255) DEFAULT NULL, company VARCHAR(255) DEFAULT NULL, address_line2 VARCHAR(255) DEFAULT NULL, street VARCHAR(255) DEFAULT NULL, street_number VARCHAR(20) DEFAULT NULL, postal_code VARCHAR(20) DEFAULT NULL, city VARCHAR(255) DEFAULT NULL, canton VARCHAR(100) DEFAULT NULL, country VARCHAR(100) DEFAULT 'Schweiz' NOT NULL, latitude NUMERIC(10, 7) DEFAULT NULL, longitude NUMERIC(10, 7) DEFAULT NULL, contact_first_name VARCHAR(100) DEFAULT NULL, contact_last_name VARCHAR(100) DEFAULT NULL, contact_salutation VARCHAR(16) DEFAULT NULL, email VARCHAR(255) DEFAULT NULL, phone VARCHAR(50) DEFAULT NULL, mobile VARCHAR(50) DEFAULT NULL, additional_info TEXT DEFAULT NULL, is_primary BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, onboarding_sandbox BOOLEAN DEFAULT false NOT NULL, deleted_by_user_id VARCHAR(25) DEFAULT NULL, pin_color VARCHAR(7) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_D4E6F81727ACA70 ON address (parent_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_deleted_at ON address (deleted_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_onboarding_sandbox ON address (department_id, onboarding_sandbox)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_supplier_company ON address (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_department ON address (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_department_type ON address (department_id, type)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_scope ON address (scope)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_scope_type ON address (scope, type)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_address_postal_code ON address (postal_code)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE print_task_item (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, entity_type VARCHAR(32) NOT NULL, entity_id VARCHAR(25) NOT NULL, label VARCHAR(255) NOT NULL, public_code VARCHAR(64) DEFAULT NULL, public_url VARCHAR(512) NOT NULL, status VARCHAR(16) DEFAULT 'pending' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, printed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_print_task_dept_status_created ON print_task_item (department_id, status, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_print_task_pending_entity ON print_task_item (department_id, entity_type, entity_id) WHERE ((status)::text = 'pending'::text)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_participant (id VARCHAR(25) NOT NULL, host_department_id VARCHAR(25) NOT NULL, guest_department_id VARCHAR(25) NOT NULL, guest_group_id VARCHAR(25) DEFAULT NULL, guest_activity_id VARCHAR(25) DEFAULT NULL, unterlager_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'planned' NOT NULL, invited_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, decided_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E18CA8B68803B9D8 ON department_grossanlass_participant (host_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E18CA8B6817E1138 ON department_grossanlass_participant (guest_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E18CA8B66F5DB14 ON department_grossanlass_participant (guest_activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E18CA8B6783C725A ON department_grossanlass_participant (unterlager_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_participant_guest ON department_grossanlass_participant (guest_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_participant_host_guest ON department_grossanlass_participant (host_department_id, guest_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_related_accessory (id VARCHAR(25) NOT NULL, material_id VARCHAR(25) NOT NULL, accessory_material_id VARCHAR(25) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_related_accessory_material ON material_related_accessory (material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_related_accessory_accessory ON material_related_accessory (accessory_material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_related_accessory_pair ON material_related_accessory (material_id, accessory_material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_combo_component (id VARCHAR(25) NOT NULL, parent_material_id VARCHAR(25) NOT NULL, component_material_id VARCHAR(25) NOT NULL, component_batch_id VARCHAR(25) DEFAULT NULL, qty INT DEFAULT 1 NOT NULL, component_role VARCHAR(60) DEFAULT NULL, assignment_mode VARCHAR(20) DEFAULT 'bulk' NOT NULL, is_optional BOOLEAN DEFAULT false NOT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_parent ON material_combo_component (parent_material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_component ON material_combo_component (component_material_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_batch ON material_combo_component (component_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_vehicle (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, owner_address_id VARCHAR(25) DEFAULT NULL, name VARCHAR(120) NOT NULL, plate VARCHAR(32) DEFAULT NULL, length_m NUMERIC(6, 2) DEFAULT NULL, width_m NUMERIC(6, 2) DEFAULT NULL, height_m NUMERIC(6, 2) DEFAULT NULL, max_payload_kg NUMERIC(10, 2) DEFAULT NULL, max_volume_m3 NUMERIC(10, 2) DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, onboarding_sandbox BOOLEAN DEFAULT false NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_A6290C65A7DD3630 ON department_vehicle (owner_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_vehicle_onboarding_sandbox ON department_vehicle (department_id, onboarding_sandbox)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_department_vehicle_dept ON department_vehicle (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_delivery (id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, delivery_ref VARCHAR(120) DEFAULT NULL, invoice_ref VARCHAR(120) DEFAULT NULL, delivered_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_BA088491F66AD73F ON supplier_delivery (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_BA088491AE80F5DF ON supplier_delivery (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_supplier_delivery_status ON supplier_delivery (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_config (department_id VARCHAR(25) NOT NULL, main_activity_id VARCHAR(25) DEFAULT NULL, venue_address_id VARCHAR(25) DEFAULT NULL, logistics_group_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, published_by_user_id VARCHAR(25) DEFAULT NULL, struktur_modus VARCHAR(20) DEFAULT 'offen' NOT NULL, planned_event_start TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, planned_event_end TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, location_text VARCHAR(255) DEFAULT '' NOT NULL, notes TEXT DEFAULT '' NOT NULL, guest_activity_type VARCHAR(20) DEFAULT 'camp' NOT NULL, has_guest_departments BOOLEAN DEFAULT false NOT NULL, invite_group_ids JSON DEFAULT '[]' NOT NULL, staffing_mw_allowed BOOLEAN DEFAULT true NOT NULL, staffing_ok_allowed BOOLEAN DEFAULT true NOT NULL, setup_released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, setup_released_by_user_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(department_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_552D49475543A800 ON department_grossanlass_config (main_activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_552D4947BCE28A07 ON department_grossanlass_config (venue_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_552D494762D7AD8C ON department_grossanlass_config (logistics_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_wish_response (id VARCHAR(25) NOT NULL, round_id VARCHAR(25) NOT NULL, form_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) NOT NULL, updated_by_user_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'requested' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6C70EEE45FF69B7D ON activity_grossanlass_wish_response (form_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6C70EEE47D182D95 ON activity_grossanlass_wish_response (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6C70EEE42793CC5E ON activity_grossanlass_wish_response (updated_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_wish_response_round ON activity_grossanlass_wish_response (round_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_wish_response_group ON activity_grossanlass_wish_response (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE storage_slot (id VARCHAR(25) NOT NULL, rack_id VARCHAR(25) NOT NULL, name VARCHAR(80) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, is_active BOOLEAN DEFAULT true NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_storage_slot_rack ON storage_slot (rack_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_storage_slot_name ON storage_slot (rack_id, name)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_procurement_line_wish (procurement_line_id VARCHAR(25) NOT NULL, wish_line_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, received_quantity INT DEFAULT 0 NOT NULL, PRIMARY KEY(procurement_line_id, wish_line_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E5BAA59E4F9C0A6E ON activity_grossanlass_procurement_line_wish (procurement_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_grossanlass_procurement_wish ON activity_grossanlass_procurement_line_wish (wish_line_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE workshop_ticket_history (id VARCHAR(25) NOT NULL, workshop_ticket_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, action VARCHAR(30) NOT NULL, snapshot JSON NOT NULL, changes JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_2CAF77E7A76ED395 ON workshop_ticket_history (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_wt_history_ticket ON workshop_ticket_history (workshop_ticket_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_wt_history_created ON workshop_ticket_history (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_wt_history_action ON workshop_ticket_history (action)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_material_template_component (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, component_type VARCHAR(60) NOT NULL, name VARCHAR(160) NOT NULL, required_qty INT DEFAULT 1 NOT NULL, is_optional BOOLEAN DEFAULT false NOT NULL, tracking VARCHAR(20) DEFAULT 'bulk' NOT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, is_generic BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_sup_tpl_comp_template ON supplier_material_template_component (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_catalog_item (id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, name VARCHAR(255) NOT NULL, sku VARCHAR(120) DEFAULT NULL, manufacturer VARCHAR(120) DEFAULT NULL, tracking_type VARCHAR(20) DEFAULT 'bulk' NOT NULL, unit_price NUMERIC(12, 2) DEFAULT NULL, currency VARCHAR(3) DEFAULT 'CHF' NOT NULL, min_qty INT DEFAULT NULL, pack_size INT DEFAULT NULL, category_hint VARCHAR(255) DEFAULT NULL, description TEXT DEFAULT NULL, external_ref VARCHAR(120) DEFAULT NULL, is_active BOOLEAN DEFAULT true NOT NULL, visibility VARCHAR(20) DEFAULT 'private' NOT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_C70231F66AD73F ON supplier_catalog_item (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_supplier_catalog_sku ON supplier_catalog_item (supplier_company_id, sku)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_pack_line (id VARCHAR(25) NOT NULL, pack_id VARCHAR(25) NOT NULL, commitment_id VARCHAR(25) DEFAULT NULL, wish_line_id VARCHAR(25) DEFAULT NULL, label VARCHAR(255) DEFAULT '' NOT NULL, qty_needed INT DEFAULT 1 NOT NULL, qty_packed INT DEFAULT 0 NOT NULL, valid_from TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, valid_to TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_pack_line_pack ON department_grossanlass_pack_line (pack_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_budget (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, payer_group_id VARCHAR(25) DEFAULT NULL, rahmen_chf NUMERIC(12, 2) NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_F2559140B4F0956A ON department_grossanlass_budget (payer_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_budget_dept ON department_grossanlass_budget (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_ga_budget_dept_central ON department_grossanlass_budget (department_id) WHERE (payer_group_id IS NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_ga_budget_dept_payer ON department_grossanlass_budget (department_id, payer_group_id) WHERE (payer_group_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_staffing_log (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, assignment_id VARCHAR(25) DEFAULT NULL, helper_id VARCHAR(25) NOT NULL, action VARCHAR(16) NOT NULL, user_id VARCHAR(25) DEFAULT NULL, reason TEXT DEFAULT NULL, details JSON NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_log_dept ON department_grossanlass_staffing_log (department_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_staffing_log_assignment ON department_grossanlass_staffing_log (assignment_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_pack (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, einsatz_id VARCHAR(25) NOT NULL, status VARCHAR(16) DEFAULT 'staging' NOT NULL, current_place_id VARCHAR(25) DEFAULT NULL, trip_released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8B1EFBB5AE80F5DF ON department_grossanlass_pack (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_pack_einsatz ON department_grossanlass_pack (einsatz_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE admin_join_request_event (id VARCHAR(25) NOT NULL, admin_join_request_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, action VARCHAR(32) NOT NULL, payload JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ajre_request ON admin_join_request_event (admin_join_request_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ajre_user ON admin_join_request_event (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ajre_created ON admin_join_request_event (created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) DEFAULT NULL, address_id VARCHAR(25) DEFAULT NULL, venue_address_id VARCHAR(25) DEFAULT NULL, js_delivery_address_id VARCHAR(25) DEFAULT NULL, responsible_user_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, submitted_by_user_id VARCHAR(25) DEFAULT NULL, costs_released_by_user_id VARCHAR(25) DEFAULT NULL, collection_note_by_user_id VARCHAR(25) DEFAULT NULL, no INT DEFAULT NULL, name VARCHAR(255) NOT NULL, color VARCHAR(7) DEFAULT NULL, type VARCHAR(20) DEFAULT 'activity' NOT NULL, status VARCHAR(20) DEFAULT 'draft' NOT NULL, create_wizard_completed BOOLEAN DEFAULT true NOT NULL, submitted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, approved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, issued_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, returned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, rejection_comment TEXT DEFAULT NULL, planning_start TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, planning_end TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, usage_start TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, usage_end TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, pricing_mode VARCHAR(20) DEFAULT 'item_price', total_price NUMERIC(12, 2) DEFAULT NULL, deposit_amount NUMERIC(12, 2) DEFAULT NULL, deposit_paid BOOLEAN DEFAULT false NOT NULL, is_paid BOOLEAN DEFAULT false NOT NULL, costs_released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, collection_note VARCHAR(16) DEFAULT NULL, collection_note_amount NUMERIC(12, 2) DEFAULT NULL, collection_note_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, item_count INT DEFAULT 0 NOT NULL, notes TEXT DEFAULT NULL, invited_departments JSON DEFAULT NULL, wants_js_material BOOLEAN DEFAULT false NOT NULL, participant_count INT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, onboarding_sandbox BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095AF5B7AF75 ON activity (address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095ABCE28A07 ON activity (venue_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095AB6639D6E ON activity (js_delivery_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095ABDAD1998 ON activity (responsible_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095A7D182D95 ON activity (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095ADDBFAD6E ON activity (submitted_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095AFACE11E6 ON activity (costs_released_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AC74095AB08616C2 ON activity (collection_note_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_onboarding_sandbox ON activity (department_id, onboarding_sandbox)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_usage_start ON activity (usage_start)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_department ON activity (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_status ON activity (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_type ON activity (type)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_activity_group ON activity (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_round_form_field (id VARCHAR(25) NOT NULL, form_id VARCHAR(25) NOT NULL, sort_order INT DEFAULT 0 NOT NULL, role VARCHAR(10) NOT NULL, system_key VARCHAR(32) DEFAULT NULL, custom_type VARCHAR(20) DEFAULT NULL, label VARCHAR(255) NOT NULL, help_text TEXT DEFAULT NULL, required BOOLEAN DEFAULT false NOT NULL, enabled BOOLEAN DEFAULT true NOT NULL, options_json JSON DEFAULT NULL, config_json JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_7D6724585FF69B7D ON activity_grossanlass_round_form_field (form_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_form_field_form ON activity_grossanlass_round_form_field (form_id, sort_order)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE organisation (id VARCHAR(25) NOT NULL, name VARCHAR(255) NOT NULL, allowed_languages JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_order_event (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, seq INT NOT NULL, type VARCHAR(16) NOT NULL, user_id VARCHAR(25) NOT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8E23BDFDAE80F5DF ON department_grossanlass_order_event (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8E23BDFDFE54D947 ON department_grossanlass_order_event (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_order_event_seq ON department_grossanlass_order_event (group_id, seq)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_display_device (id VARCHAR(25) NOT NULL, screen_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, credential_hash CHAR(64) NOT NULL, previous_credential_hash CHAR(64) DEFAULT NULL, credential_rotated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, created_via VARCHAR(16) NOT NULL, approval_expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, approved_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_contact_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, reminder14_for TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, reminder3_for TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, display_profile JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_display_device_expires ON department_display_device (approval_expires_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_display_device_screen ON department_display_device (screen_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE mfa_challenge (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, token_hash VARCHAR(64) NOT NULL, auth_method VARCHAR(32) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, failed_attempts INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_mfa_challenge_user ON mfa_challenge (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_mfa_challenge_token ON mfa_challenge (token_hash)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE admin_join_request (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, requested_parent_department_id VARCHAR(25) DEFAULT NULL, reviewed_by VARCHAR(25) DEFAULT NULL, assigned_department_id VARCHAR(25) DEFAULT NULL, requested_department_name VARCHAR(255) NOT NULL, requested_affiliation VARCHAR(255) DEFAULT NULL, requested_organisation_id VARCHAR(25) DEFAULT NULL, requested_parent_department_name VARCHAR(255) DEFAULT NULL, message TEXT DEFAULT NULL, status VARCHAR(16) DEFAULT 'pending' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_90734612A76ED395 ON admin_join_request (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_90734612497ADA36 ON admin_join_request (requested_parent_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_9073461285D7FB47 ON admin_join_request (reviewed_by)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_9073461214B25C9A ON admin_join_request (assigned_department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_admin_join_request_status ON admin_join_request (status)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ajr_requested_org ON admin_join_request (requested_organisation_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_task_event (id VARCHAR(25) NOT NULL, task_id VARCHAR(25) NOT NULL, type VARCHAR(16) NOT NULL, user_id VARCHAR(25) NOT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_task_event_task ON department_grossanlass_task_event (task_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_membership (supplier_company_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, role VARCHAR(20) NOT NULL, is_primary BOOLEAN DEFAULT false NOT NULL, PRIMARY KEY(supplier_company_id, user_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E70E1F6CF66AD73F ON supplier_membership (supplier_company_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_E70E1F6CA76ED395 ON supplier_membership (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_combo_option (id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, option_group_id VARCHAR(25) DEFAULT NULL, name VARCHAR(120) NOT NULL, display_mode VARCHAR(20) DEFAULT 'toggle' NOT NULL, default_selected BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_option_material ON material_combo_option (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_combo_option_group ON material_combo_option (option_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_wish_line (id VARCHAR(25) NOT NULL, round_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, category_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) NOT NULL, response_id VARCHAR(25) DEFAULT NULL, wish_kind VARCHAR(20) NOT NULL, label VARCHAR(255) NOT NULL, quantity INT NOT NULL, location VARCHAR(255) NOT NULL, valid_from TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, valid_to TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, timeframe_notes TEXT DEFAULT NULL, notes TEXT DEFAULT NULL, pickup_need VARCHAR(8) DEFAULT NULL, pickup_place VARCHAR(255) DEFAULT NULL, return_needed BOOLEAN DEFAULT false NOT NULL, quantity_unit VARCHAR(8) DEFAULT 'Stk' NOT NULL, self_organized BOOLEAN DEFAULT false NOT NULL, procurement_responsibility VARCHAR(12) DEFAULT NULL, enough_on_hand BOOLEAN DEFAULT false NOT NULL, enough_on_hand_source VARCHAR(20) DEFAULT NULL, enough_on_hand_detail VARCHAR(255) DEFAULT NULL, enough_on_hand_ref_id VARCHAR(25) DEFAULT NULL, status VARCHAR(20) DEFAULT 'requested' NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AE9A56F17D182D95 ON activity_grossanlass_wish_line (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX UNIQ_AE9A56F1FBF32840 ON activity_grossanlass_wish_line (response_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_wish_round ON activity_grossanlass_wish_line (round_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_wish_group ON activity_grossanlass_wish_line (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_grossanlass_wish_category ON activity_grossanlass_wish_line (category_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_material_template_option_group (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, selection_type VARCHAR(20) DEFAULT 'exclusive' NOT NULL, min_select INT DEFAULT 0 NOT NULL, max_select INT DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_sup_tpl_optgroup_template ON supplier_material_template_option_group (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE print_layout (id VARCHAR(25) NOT NULL, media_id VARCHAR(25) NOT NULL, name VARCHAR(120) NOT NULL, department_id VARCHAR(25) DEFAULT NULL, organisation_id VARCHAR(25) DEFAULT NULL, fields JSON NOT NULL, template_filename VARCHAR(180) DEFAULT NULL, template_sha256 VARCHAR(64) DEFAULT NULL, include_template_on_print BOOLEAN DEFAULT false NOT NULL, status VARCHAR(20) NOT NULL, scope VARCHAR(20) NOT NULL, global_requested BOOLEAN DEFAULT false NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, reviewed_by_user_id VARCHAR(25) DEFAULT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_36FD1550EA9FDD75 ON print_layout (media_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_print_layout_org ON print_layout (organisation_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_print_layout_template_sha ON print_layout (template_sha256)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_tour_stop (id VARCHAR(25) NOT NULL, tour_id VARCHAR(25) NOT NULL, item_id VARCHAR(25) DEFAULT NULL, sort_order INT DEFAULT 0 NOT NULL, kind VARCHAR(10) NOT NULL, place_id VARCHAR(25) DEFAULT NULL, label VARCHAR(255) DEFAULT '' NOT NULL, planned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CB4D060C126F525E ON department_grossanlass_tour_stop (item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_tour_stop_tour ON department_grossanlass_tour_stop (tour_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE site_page (slug VARCHAR(64) NOT NULL, updated_by_id VARCHAR(25) DEFAULT NULL, content JSON NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(slug))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_2F900BD9896DBBDE ON site_page (updated_by_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_display_block (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, name VARCHAR(80) NOT NULL, kind VARCHAR(16) NOT NULL, content JSON NOT NULL, default_w INT NOT NULL, default_h INT NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_display_block_dept ON department_display_block (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_grossanlass_wish_response_value (id VARCHAR(25) NOT NULL, response_id VARCHAR(25) NOT NULL, field_id VARCHAR(25) NOT NULL, value_text TEXT DEFAULT NULL, value_number NUMERIC(18, 4) DEFAULT NULL, value_json JSON DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_A78C065AFBF32840 ON activity_grossanlass_wish_response_value (response_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_A78C065A443707B0 ON activity_grossanlass_wish_response_value (field_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uq_wish_response_value_field ON activity_grossanlass_wish_response_value (response_id, field_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE midata_department_onboarding (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, provider VARCHAR(32) NOT NULL, external_person_id VARCHAR(255) NOT NULL, external_department_group_id VARCHAR(255) NOT NULL, external_role_class VARCHAR(128) NOT NULL, department_name VARCHAR(255) NOT NULL, region_name VARCHAR(255) DEFAULT NULL, kantonalverband_name VARCHAR(255) NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_B1985FE5A76ED395 ON midata_department_onboarding (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_midata_onboarding_user_group ON midata_department_onboarding (user_id, provider, external_department_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_group_helper_need (group_id VARCHAR(25) NOT NULL, label VARCHAR(120) DEFAULT '' NOT NULL, required_count INT DEFAULT 0 NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(group_id, label))
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_user_card (department_id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, may_drive BOOLEAN DEFAULT false NOT NULL, drive_classes JSON DEFAULT '[]' NOT NULL, drive_proof_kind VARCHAR(16) DEFAULT 'none' NOT NULL, drive_verified BOOLEAN DEFAULT false NOT NULL, drive_verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, drive_verified_by_id VARCHAR(25) DEFAULT NULL, drive_document_filename VARCHAR(255) DEFAULT '' NOT NULL, drive_document_original_name VARCHAR(255) DEFAULT '' NOT NULL, card_printed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(department_id, user_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3FBE2480AE80F5DF ON department_grossanlass_user_card (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3FBE2480A76ED395 ON department_grossanlass_user_card (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_charge_movement (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, commitment_id VARCHAR(25) NOT NULL, place_id VARCHAR(25) DEFAULT NULL, einsatz_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, kind VARCHAR(24) NOT NULL, quantity INT NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, reverses_id VARCHAR(25) DEFAULT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_charge_movement_commitment ON department_grossanlass_charge_movement (commitment_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_charge_movement_dept ON department_grossanlass_charge_movement (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_charge_movement_place ON department_grossanlass_charge_movement (place_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_charge_movement_einsatz ON department_grossanlass_charge_movement (einsatz_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_charge_movement_user ON department_grossanlass_charge_movement (created_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_pack_container_item (id VARCHAR(25) NOT NULL, pack_container_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) NOT NULL, material_batch_id VARCHAR(25) DEFAULT NULL, quantity_packed INT DEFAULT 0 NOT NULL, quantity_transport_to INT DEFAULT 0 NOT NULL, quantity_issued INT DEFAULT 0 NOT NULL, quantity_transport_back INT DEFAULT 0 NOT NULL, quantity_returned INT DEFAULT 0 NOT NULL, quantity_stored INT DEFAULT 0 NOT NULL, quantity_wet INT DEFAULT 0 NOT NULL, wet_hung BOOLEAN DEFAULT NULL, wet_drying_storage_address_id VARCHAR(25) DEFAULT NULL, wet_drying_rack_id VARCHAR(25) DEFAULT NULL, wet_drying_slot_id VARCHAR(25) DEFAULT NULL, wet_drying_location_label VARCHAR(255) DEFAULT NULL, wet_workshop_ticket_id VARCHAR(25) DEFAULT NULL, condition_out VARCHAR(50) DEFAULT 'ok' NOT NULL, notes TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_container_item_container ON activity_pack_container_item (pack_container_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_container_item_material ON activity_pack_container_item (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_pack_container_item_batch ON activity_pack_container_item (material_batch_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_place (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, storage_address_id VARCHAR(25) DEFAULT NULL, map_id VARCHAR(25) DEFAULT NULL, name VARCHAR(255) NOT NULL, group_id VARCHAR(25) DEFAULT NULL, unterlager_id VARCHAR(25) DEFAULT NULL, kind VARCHAR(16) DEFAULT 'poi' NOT NULL, map_x DOUBLE PRECISION DEFAULT NULL, map_y DOUBLE PRECISION DEFAULT NULL, latitude DOUBLE PRECISION DEFAULT NULL, longitude DOUBLE PRECISION DEFAULT NULL, polygon JSON DEFAULT NULL, starred BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_6D6DA51965E0A9FB ON department_grossanlass_place (storage_address_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_kind ON department_grossanlass_place (kind)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_dept ON department_grossanlass_place (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_map ON department_grossanlass_place (map_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_place_storage_address ON department_grossanlass_place (storage_address_id) WHERE (storage_address_id IS NOT NULL)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_order_archive_log (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, type VARCHAR(16) NOT NULL, user_id VARCHAR(25) NOT NULL, note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CC42B7A2AE80F5DF ON department_grossanlass_order_archive_log (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CC42B7A2FE54D947 ON department_grossanlass_order_archive_log (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_order_archive_log_group ON department_grossanlass_order_archive_log (group_id, created_at)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_mail_template (department_id VARCHAR(25) NOT NULL, kind VARCHAR(32) NOT NULL, subject VARCHAR(255) NOT NULL, body TEXT NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(department_id, kind))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_A99C51FCAE80F5DF ON department_grossanlass_mail_template (department_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_display_layout_revision (id VARCHAR(25) NOT NULL, screen_id VARCHAR(25) NOT NULL, number INT NOT NULL, layout JSON NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, published_by_user_id VARCHAR(25) DEFAULT NULL, restored_from_number INT DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_display_layout_revision ON department_display_layout_revision (screen_id, number)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE group_membership (user_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, role VARCHAR(20) NOT NULL, is_primary BOOLEAN DEFAULT false NOT NULL, can_procure BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(user_id, group_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gm_group ON group_membership (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_gm_user ON group_membership (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_material_template_option (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, option_group_id VARCHAR(25) DEFAULT NULL, name VARCHAR(120) NOT NULL, display_mode VARCHAR(20) DEFAULT 'toggle' NOT NULL, default_selected BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_sup_tpl_option_template ON supplier_material_template_option (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_sup_tpl_option_group ON supplier_material_template_option (option_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE print_media (id VARCHAR(25) NOT NULL, catalog_key VARCHAR(64) NOT NULL, family VARCHAR(32) NOT NULL, brand VARCHAR(80) NOT NULL, sku VARCHAR(64) NOT NULL, name VARCHAR(160) NOT NULL, width_mm NUMERIC(8, 2) NOT NULL, height_mm NUMERIC(8, 2) DEFAULT NULL, cols INT DEFAULT 1 NOT NULL, rows INT DEFAULT 1 NOT NULL, is_continuous BOOLEAN DEFAULT false NOT NULL, default_cut_length_mm INT DEFAULT NULL, shape VARCHAR(16) DEFAULT 'rect' NOT NULL, sheet_width_mm NUMERIC(8, 2) DEFAULT NULL, sheet_height_mm NUMERIC(8, 2) DEFAULT NULL, margin_top_mm NUMERIC(8, 2) DEFAULT NULL, margin_left_mm NUMERIC(8, 2) DEFAULT NULL, gap_x_mm NUMERIC(8, 2) DEFAULT NULL, gap_y_mm NUMERIC(8, 2) DEFAULT NULL, status VARCHAR(20) NOT NULL, scope VARCHAR(20) NOT NULL, organisation_id VARCHAR(25) DEFAULT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, reviewed_by_user_id VARCHAR(25) DEFAULT NULL, global_requested BOOLEAN DEFAULT false NOT NULL, reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_print_media_key ON print_media (catalog_key)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE user_totp (id VARCHAR(25) NOT NULL, user_id VARCHAR(25) NOT NULL, secret_encrypted TEXT DEFAULT NULL, pending_secret_encrypted TEXT DEFAULT NULL, pending_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, activated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, last_used_step BIGINT DEFAULT NULL, failed_attempts INT DEFAULT 0 NOT NULL, locked_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_user_totp_user ON user_totp (user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE activity_issue_report (id VARCHAR(25) NOT NULL, activity_id VARCHAR(25) NOT NULL, material_item_id VARCHAR(25) DEFAULT NULL, reported_by_user_id VARCHAR(25) DEFAULT NULL, resolved_by_user_id VARCHAR(25) DEFAULT NULL, type VARCHAR(20) DEFAULT 'damage' NOT NULL, quantity INT DEFAULT 1 NOT NULL, description TEXT DEFAULT NULL, reported_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, photo_url VARCHAR(500) DEFAULT NULL, photos JSON DEFAULT NULL, resolved BOOLEAN DEFAULT false NOT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, notes TEXT DEFAULT NULL, repair_checklist JSON DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3F673FE2A3F589F1 ON activity_issue_report (material_item_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3F673FE2B79DEF28 ON activity_issue_report (reported_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_3F673FE2AC78F73B ON activity_issue_report (resolved_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_issue_report_activity ON activity_issue_report (activity_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_issue_report_type ON activity_issue_report (type)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_place_group (place_id VARCHAR(25) NOT NULL, group_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(place_id, group_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_group_group ON department_grossanlass_place_group (group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_group_place ON department_grossanlass_place_group (place_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE supplier_material_template_option_delta (id VARCHAR(25) NOT NULL, option_id VARCHAR(25) NOT NULL, component_type VARCHAR(60) NOT NULL, name VARCHAR(160) NOT NULL, qty_delta INT DEFAULT 0 NOT NULL, tracking VARCHAR(20) DEFAULT 'bulk' NOT NULL, component_source VARCHAR(20) DEFAULT 'stock' NOT NULL, is_generic BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_sup_tpl_optdelta_option ON supplier_material_template_option_delta (option_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE material_template_option (id VARCHAR(25) NOT NULL, template_id VARCHAR(25) NOT NULL, option_group_id VARCHAR(25) DEFAULT NULL, name VARCHAR(120) NOT NULL, display_mode VARCHAR(20) DEFAULT 'toggle' NOT NULL, default_selected BOOLEAN DEFAULT false NOT NULL, sort_order INT DEFAULT 0 NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_option_template ON material_template_option (template_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_tpl_option_group ON material_template_option (option_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE department_calendar_period (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, label VARCHAR(32) NOT NULL, name VARCHAR(120) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, start_time TIME(0) WITHOUT TIME ZONE DEFAULT '00:00:00' NOT NULL, end_time TIME(0) WITHOUT TIME ZONE DEFAULT '23:59:00' NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_department_calendar_period_dept_dates ON department_calendar_period (department_id, start_date, end_date)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_transport_tour ADD CONSTRAINT FK_2B097A8C81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_transport_tour ADD CONSTRAINT FK_2B097A8C545317D1 FOREIGN KEY (vehicle_id) REFERENCES department_vehicle (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_finance ADD CONSTRAINT FK_E7A4FA0AAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_einsatz ADD CONSTRAINT FK_378DEF75AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_einsatz ADD CONSTRAINT FK_378DEF75680FAE08 FOREIGN KEY (commitment_id) REFERENCES department_grossanlass_commitment (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_einsatz ADD CONSTRAINT FK_378DEF75FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_inquiry ADD CONSTRAINT FK_EBB34DB2AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_inquiry ADD CONSTRAINT FK_EBB34DB2ABFF747E FOREIGN KEY (tip_wish_id) REFERENCES activity_grossanlass_wish_line (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_round_form ADD CONSTRAINT FK_CF87EF08A6005CA0 FOREIGN KEY (round_id) REFERENCES activity_grossanlass_round (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_budget_line ADD CONSTRAINT FK_D76F0C76AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_budget_line ADD CONSTRAINT FK_D76F0C76E28F9437 FOREIGN KEY (cost_center_id) REFERENCES accounting_cost_center (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_item ADD CONSTRAINT FK_4B73482BAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_item ADD CONSTRAINT FK_4B73482B12469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_item ADD CONSTRAINT FK_4B73482B65E0A9FB FOREIGN KEY (storage_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_item ADD CONSTRAINT FK_4B73482B98AEC03A FOREIGN KEY (linked_container_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_option_group ADD CONSTRAINT FK_50B8E0CF5DA0FB8 FOREIGN KEY (template_id) REFERENCES material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_email_alias ADD CONSTRAINT FK_D53AE38EA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_order ADD CONSTRAINT FK_297DC52F4F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_order ADD CONSTRAINT FK_297DC52FDB805178 FOREIGN KEY (quote_id) REFERENCES activity_grossanlass_procurement_quote (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE public_found_item_message ADD CONSTRAINT FK_D776B154AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE external_identity ADD CONSTRAINT FK_85995B37A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_js_order ADD CONSTRAINT FK_9750C70581C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_js_order ADD CONSTRAINT FK_9750C705543DCE1F FOREIGN KEY (js_coach_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_js_order ADD CONSTRAINT FK_9750C705BD37EBDB FOREIGN KEY (ordered_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_option_delta ADD CONSTRAINT FK_AB3B5AD3A7C41D6F FOREIGN KEY (option_id) REFERENCES material_template_option (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_session_presence ADD CONSTRAINT FK_B666F77B81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE demo_seed_record ADD CONSTRAINT FK_C1097259AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_history ADD CONSTRAINT FK_27E806AB81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_history ADD CONSTRAINT FK_27E806ABA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD CONSTRAINT FK_CD1DE18A9E6B1585 FOREIGN KEY (organisation_id) REFERENCES organisation (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD CONSTRAINT FK_CD1DE18A727ACA70 FOREIGN KEY (parent_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD CONSTRAINT FK_CD1DE18A79D0C0E4 FOREIGN KEY (billing_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_component ADD CONSTRAINT FK_3EF3485DA0FB8 FOREIGN KEY (template_id) REFERENCES material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_replenishment_wish ADD CONSTRAINT FK_AA2CB95B81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_replenishment_wish ADD CONSTRAINT FK_AA2CB95BA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_setting ADD CONSTRAINT FK_22DD507BAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_company ADD CONSTRAINT FK_CEDA7D509446629C FOREIGN KEY (supplier_address_id) REFERENCES address (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_company ADD CONSTRAINT FK_CEDA7D5025907470 FOREIGN KEY (linked_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_cost_center ADD CONSTRAINT FK_3B79175BAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_booking ADD CONSTRAINT FK_D98410E9AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_booking ADD CONSTRAINT FK_D98410E9E28F9437 FOREIGN KEY (cost_center_id) REFERENCES accounting_cost_center (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_booking ADD CONSTRAINT FK_D98410E9FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_booking ADD CONSTRAINT FK_D98410E9A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_change_request ADD CONSTRAINT FK_73CEA3B6AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE trusted_device ADD CONSTRAINT FK_F37E8F7BA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_js_order_item ADD CONSTRAINT FK_33F83EA781D47D3D FOREIGN KEY (js_order_id) REFERENCES activity_js_order (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_js_order_item ADD CONSTRAINT FK_33F83EA7A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT FK_E3699D11AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT FK_E3699D11A7AD6D71 FOREIGN KEY (inquiry_id) REFERENCES department_grossanlass_inquiry (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT FK_E3699D114F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT FK_E3699D118D9F6D38 FOREIGN KEY (order_id) REFERENCES activity_grossanlass_procurement_order (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT FK_E3699D11D53503B3 FOREIGN KEY (owner_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_related_accessory ADD CONSTRAINT FK_5CAA86925DA0FB8 FOREIGN KEY (template_id) REFERENCES material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_dispatch_event ADD CONSTRAINT FK_AD0739E1AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_gmail_unmatched ADD CONSTRAINT FK_CB489CAAAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_acquisition_follow_up ADD CONSTRAINT FK_3E7B4BD8AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_acquisition_follow_up ADD CONSTRAINT FK_3E7B4BD8B5469AD8 FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_acquisition_follow_up ADD CONSTRAINT FK_3E7B4BD881C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_acquisition_follow_up ADD CONSTRAINT FK_3E7B4BD8A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_acquisition_follow_up ADD CONSTRAINT FK_3E7B4BD860657BAE FOREIGN KEY (accounting_booking_id) REFERENCES accounting_booking (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "group" ADD CONSTRAINT FK_6DC044C5AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "group" ADD CONSTRAINT FK_6DC044C5727ACA70 FOREIGN KEY (parent_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_history ADD CONSTRAINT FK_9620ABE4A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_history ADD CONSTRAINT FK_9620ABE4A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_vehicle ADD CONSTRAINT FK_1BD2926681C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_vehicle ADD CONSTRAINT FK_1BD29266545317D1 FOREIGN KEY (vehicle_id) REFERENCES department_vehicle (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template ADD CONSTRAINT FK_1C383C04F66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE inbox_message ADD CONSTRAINT FK_83893680AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_return_item ADD CONSTRAINT FK_7063FFFB81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_return_item ADD CONSTRAINT FK_7063FFFBA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_return_item ADD CONSTRAINT FK_7063FFFB6284AAA2 FOREIGN KEY (returned_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316AAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316A4F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316A680FAE08 FOREIGN KEY (commitment_id) REFERENCES department_grossanlass_commitment (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316ABC6BABE3 FOREIGN KEY (requesting_group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316AB4F0956A FOREIGN KEY (payer_group_id) REFERENCES "group" (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316A12469DE2 FOREIGN KEY (category_id) REFERENCES activity_grossanlass_procurement_category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_cost ADD CONSTRAINT FK_4E6316AEF46AC93 FOREIGN KEY (partner_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_repair_template ADD CONSTRAINT FK_97FBB65CF66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_delivery_line ADD CONSTRAINT FK_1255FCAB12136921 FOREIGN KEY (delivery_id) REFERENCES supplier_delivery (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_delivery_line ADD CONSTRAINT FK_1255FCAB1DDDAF72 FOREIGN KEY (catalog_item_id) REFERENCES supplier_catalog_item (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_cost_center_rule ADD CONSTRAINT FK_FE62F1CCAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE accounting_cost_center_rule ADD CONSTRAINT FK_FE62F1CCE28F9437 FOREIGN KEY (cost_center_id) REFERENCES accounting_cost_center (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_workshop_case ADD CONSTRAINT FK_A1A43F74AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_vehicle_need ADD CONSTRAINT FK_DCED7A90AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_vehicle_need ADD CONSTRAINT FK_DCED7A90FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_vehicle_need ADD CONSTRAINT FK_DCED7A904F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_print_preset ADD CONSTRAINT FK_DBE5F842AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_print_preset ADD CONSTRAINT FK_DBE5F842F741EEC7 FOREIGN KEY (device_model_id) REFERENCES print_device_model (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_print_preset ADD CONSTRAINT FK_DBE5F842EA9FDD75 FOREIGN KEY (media_id) REFERENCES print_media (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE onboarding_sandbox_state ADD CONSTRAINT FK_6AA2A352AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE onboarding_sandbox_state ADD CONSTRAINT FK_6AA2A352A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE onboarding_sandbox_state ADD CONSTRAINT FK_6AA2A35281C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE onboarding_sandbox_state ADD CONSTRAINT FK_6AA2A35277075ABB FOREIGN KEY (camp_id) REFERENCES activity (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE onboarding_sandbox_state ADD CONSTRAINT FK_6AA2A35240A73EBA FOREIGN KEY (venue_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE membership ADD CONSTRAINT FK_86FFD285A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE membership ADD CONSTRAINT FK_86FFD285AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE refresh_tokens ADD CONSTRAINT FK_9BACE7E1613FECDF FOREIGN KEY (session_id) REFERENCES user_session (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "user" ADD CONSTRAINT FK_8D93D649CCFA12B8 FOREIGN KEY (profile_id) REFERENCES profile (id) NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "user" ADD CONSTRAINT FK_8D93D649DE12AB56 FOREIGN KEY (created_by) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "user" ADD CONSTRAINT FK_8D93D649AE37D349 FOREIGN KEY (last_used_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE "user" ADD CONSTRAINT FK_8D93D649F3718EE6 FOREIGN KEY (last_used_supplier_company_id) REFERENCES supplier_company (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_item ADD CONSTRAINT FK_1CDFFE8C81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_item ADD CONSTRAINT FK_1CDFFE8CA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_item ADD CONSTRAINT FK_1CDFFE8CA6A1568D FOREIGN KEY (parent_activity_item_id) REFERENCES activity_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_item ADD CONSTRAINT FK_1CDFFE8C7D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_item ADD CONSTRAINT FK_1CDFFE8CE1154775 FOREIGN KEY (submitter_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_round ADD CONSTRAINT FK_D65D183381C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_round ADD CONSTRAINT FK_D65D18337D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_quote ADD CONSTRAINT FK_B7259D434F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_quote ADD CONSTRAINT FK_B7259D439446629C FOREIGN KEY (supplier_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_quote ADD CONSTRAINT FK_B7259D43A7AD6D71 FOREIGN KEY (inquiry_id) REFERENCES department_grossanlass_inquiry (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE batch_storage_allocation ADD CONSTRAINT FK_951EF2B9F39EBE7A FOREIGN KEY (batch_id) REFERENCES material_batch (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE batch_storage_allocation ADD CONSTRAINT FK_951EF2B9FB6DFBD3 FOREIGN KEY (container_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE batch_storage_allocation ADD CONSTRAINT FK_951EF2B98E86A33E FOREIGN KEY (rack_id) REFERENCES storage_rack (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE batch_storage_allocation ADD CONSTRAINT FK_951EF2B959E5119C FOREIGN KEY (slot_id) REFERENCES storage_slot (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_config ADD CONSTRAINT FK_4AFD092D81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9AA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9A2ADD6D8C FOREIGN KEY (supplier_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9A65E0A9FB FOREIGN KEY (storage_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9A8E86A33E FOREIGN KEY (rack_id) REFERENCES storage_rack (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9A59E5119C FOREIGN KEY (slot_id) REFERENCES storage_slot (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_batch ADD CONSTRAINT FK_AEECFE9AB0BE88A8 FOREIGN KEY (source_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_group_share ADD CONSTRAINT FK_8939759AAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_drive_license ADD CONSTRAINT FK_67F917F5A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_recovery_code ADD CONSTRAINT FK_C203A8D4A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_guest_share ADD CONSTRAINT FK_CCEBC9E98803B9D8 FOREIGN KEY (host_department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_guest_share ADD CONSTRAINT FK_CCEBC9E9FB86E227 FOREIGN KEY (guest_department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_guest_share ADD CONSTRAINT FK_CCEBC9E9680FAE08 FOREIGN KEY (commitment_id) REFERENCES department_grossanlass_commitment (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_map ADD CONSTRAINT FK_3F695EEAAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_option_delta ADD CONSTRAINT FK_A5DFFDE4A7C41D6F FOREIGN KEY (option_id) REFERENCES material_combo_option (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_option_delta ADD CONSTRAINT FK_A5DFFDE4B911C1EC FOREIGN KEY (component_material_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_repair_template ADD CONSTRAINT FK_15AC2059AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68AAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68AA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68AB5469AD8 FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68A81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68AA01768A FOREIGN KEY (issue_report_id) REFERENCES activity_issue_report (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68A11578D11 FOREIGN KEY (assigned_to_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68A10FB6567 FOREIGN KEY (assigned_to_supplier_company_id) REFERENCES supplier_company (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket ADD CONSTRAINT FK_6A2AD68A7D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_option_group ADD CONSTRAINT FK_5E5C47F8A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE external_structure_identity ADD CONSTRAINT FK_43E57BEAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE external_structure_identity ADD CONSTRAINT FK_43E57BEFE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE external_structure_identity ADD CONSTRAINT FK_43E57BE9E6B1585 FOREIGN KEY (organisation_id) REFERENCES organisation (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE storage_rack ADD CONSTRAINT FK_34FA5DBDAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE storage_rack ADD CONSTRAINT FK_34FA5DBD65E0A9FB FOREIGN KEY (storage_address_id) REFERENCES address (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_category ADD CONSTRAINT FK_46BA9EB7AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_category ADD CONSTRAINT FK_46BA9EB7727ACA70 FOREIGN KEY (parent_id) REFERENCES activity_grossanlass_procurement_category (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour_event ADD CONSTRAINT FK_10684B2515ED8D43 FOREIGN KEY (tour_id) REFERENCES department_grossanlass_tour (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE category ADD CONSTRAINT FK_64C19C1AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE category ADD CONSTRAINT FK_64C19C1727ACA70 FOREIGN KEY (parent_id) REFERENCES category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD CONSTRAINT FK_534FCCD8AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD CONSTRAINT FK_534FCCD8FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD CONSTRAINT FK_534FCCD812469DE2 FOREIGN KEY (category_id) REFERENCES activity_grossanlass_procurement_category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD CONSTRAINT FK_534FCCD87D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_session ADD CONSTRAINT FK_8849CBDEA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_session ADD CONSTRAINT FK_8849CBDE35439ACD FOREIGN KEY (trusted_device_id) REFERENCES trusted_device (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_transport_tour_item ADD CONSTRAINT FK_4B0B8E8815ED8D43 FOREIGN KEY (tour_id) REFERENCES activity_transport_tour (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE midata_membership_candidate ADD CONSTRAINT FK_44965A8DA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_gmail_account ADD CONSTRAINT FK_43810417AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_gmail_account ADD CONSTRAINT FK_43810417A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour ADD CONSTRAINT FK_76115CFFAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container ADD CONSTRAINT FK_313497CD81C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container ADD CONSTRAINT FK_313497CDFB6DFBD3 FOREIGN KEY (container_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container ADD CONSTRAINT FK_313497CD8549E218 FOREIGN KEY (source_activity_item_id) REFERENCES activity_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE inventory_task ADD CONSTRAINT FK_18D8140BAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE inventory_task ADD CONSTRAINT FK_18D8140B863AF043 FOREIGN KEY (workshop_ticket_id) REFERENCES workshop_ticket (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_dependency ADD CONSTRAINT FK_3FD104AFAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_task ADD CONSTRAINT FK_4EBE7EB3AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_task ADD CONSTRAINT FK_4EBE7EB3FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE join_request ADD CONSTRAINT FK_E932E4FFA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE join_request ADD CONSTRAINT FK_E932E4FFAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE join_request ADD CONSTRAINT FK_E932E4FF85D7FB47 FOREIGN KEY (reviewed_by) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template ADD CONSTRAINT FK_D1B83B21AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template ADD CONSTRAINT FK_D1B83B2122A39475 FOREIGN KEY (manufacturer_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template ADD CONSTRAINT FK_D1B83B2112469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_item ADD CONSTRAINT FK_B1825B1081C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_item ADD CONSTRAINT FK_B1825B10A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_item ADD CONSTRAINT FK_B1825B10460CE31C FOREIGN KEY (packed_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_unterlager ADD CONSTRAINT FK_F4FD25A98803B9D8 FOREIGN KEY (host_department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_unterlager ADD CONSTRAINT FK_F4FD25A9727ACA70 FOREIGN KEY (parent_id) REFERENCES department_grossanlass_unterlager (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour_item ADD CONSTRAINT FK_6D0035A415ED8D43 FOREIGN KEY (tour_id) REFERENCES department_grossanlass_tour (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B9750258AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B975025881C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B9750258B79DEF28 FOREIGN KEY (reported_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B9750258A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B97502586AF142E7 FOREIGN KEY (resolved_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_surplus_report ADD CONSTRAINT FK_B9750258CCB2A77A FOREIGN KEY (inventory_task_id) REFERENCES inventory_task (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE address ADD CONSTRAINT FK_D4E6F81727ACA70 FOREIGN KEY (parent_id) REFERENCES address (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_participant ADD CONSTRAINT FK_E18CA8B68803B9D8 FOREIGN KEY (host_department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_participant ADD CONSTRAINT FK_E18CA8B6FB86E227 FOREIGN KEY (guest_department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_participant ADD CONSTRAINT FK_E18CA8B6817E1138 FOREIGN KEY (guest_group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_participant ADD CONSTRAINT FK_E18CA8B66F5DB14 FOREIGN KEY (guest_activity_id) REFERENCES activity (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_participant ADD CONSTRAINT FK_E18CA8B6783C725A FOREIGN KEY (unterlager_id) REFERENCES department_grossanlass_unterlager (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_related_accessory ADD CONSTRAINT FK_FF331B92E308AC6F FOREIGN KEY (material_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_related_accessory ADD CONSTRAINT FK_FF331B92D187EBD1 FOREIGN KEY (accessory_material_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_component ADD CONSTRAINT FK_BC58E3C98824BE1F FOREIGN KEY (parent_material_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_component ADD CONSTRAINT FK_BC58E3C9B911C1EC FOREIGN KEY (component_material_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_component ADD CONSTRAINT FK_BC58E3C9B19C2A97 FOREIGN KEY (component_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_vehicle ADD CONSTRAINT FK_A6290C65AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_vehicle ADD CONSTRAINT FK_A6290C65A7DD3630 FOREIGN KEY (owner_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_delivery ADD CONSTRAINT FK_BA088491F66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_delivery ADD CONSTRAINT FK_BA088491AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D4947AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D49475543A800 FOREIGN KEY (main_activity_id) REFERENCES activity (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D4947BCE28A07 FOREIGN KEY (venue_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D494762D7AD8C FOREIGN KEY (logistics_group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response ADD CONSTRAINT FK_6C70EEE4A6005CA0 FOREIGN KEY (round_id) REFERENCES activity_grossanlass_round (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response ADD CONSTRAINT FK_6C70EEE45FF69B7D FOREIGN KEY (form_id) REFERENCES activity_grossanlass_round_form (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response ADD CONSTRAINT FK_6C70EEE4FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response ADD CONSTRAINT FK_6C70EEE47D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response ADD CONSTRAINT FK_6C70EEE42793CC5E FOREIGN KEY (updated_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE storage_slot ADD CONSTRAINT FK_A523EB728E86A33E FOREIGN KEY (rack_id) REFERENCES storage_rack (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line_wish ADD CONSTRAINT FK_E5BAA59E4F9C0A6E FOREIGN KEY (procurement_line_id) REFERENCES activity_grossanlass_procurement_line (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line_wish ADD CONSTRAINT FK_E5BAA59EA64A50D8 FOREIGN KEY (wish_line_id) REFERENCES activity_grossanlass_wish_line (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket_history ADD CONSTRAINT FK_2CAF77E7863AF043 FOREIGN KEY (workshop_ticket_id) REFERENCES workshop_ticket (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE workshop_ticket_history ADD CONSTRAINT FK_2CAF77E7A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template_component ADD CONSTRAINT FK_33DA2D845DA0FB8 FOREIGN KEY (template_id) REFERENCES supplier_material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_catalog_item ADD CONSTRAINT FK_C70231F66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_pack_line ADD CONSTRAINT FK_CBBE1DD51919B217 FOREIGN KEY (pack_id) REFERENCES department_grossanlass_pack (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_budget ADD CONSTRAINT FK_F2559140AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_budget ADD CONSTRAINT FK_F2559140B4F0956A FOREIGN KEY (payer_group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_pack ADD CONSTRAINT FK_8B1EFBB5AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_pack ADD CONSTRAINT FK_8B1EFBB56E1D2EA8 FOREIGN KEY (einsatz_id) REFERENCES department_grossanlass_einsatz (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request_event ADD CONSTRAINT FK_ACA25FC016CC7ABB FOREIGN KEY (admin_join_request_id) REFERENCES admin_join_request (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request_event ADD CONSTRAINT FK_ACA25FC0A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AFE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AF5B7AF75 FOREIGN KEY (address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095ABCE28A07 FOREIGN KEY (venue_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AB6639D6E FOREIGN KEY (js_delivery_address_id) REFERENCES address (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095ABDAD1998 FOREIGN KEY (responsible_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095A7D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095ADDBFAD6E FOREIGN KEY (submitted_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AFACE11E6 FOREIGN KEY (costs_released_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity ADD CONSTRAINT FK_AC74095AB08616C2 FOREIGN KEY (collection_note_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_round_form_field ADD CONSTRAINT FK_7D6724585FF69B7D FOREIGN KEY (form_id) REFERENCES activity_grossanlass_round_form (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_order_event ADD CONSTRAINT FK_8E23BDFDAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_order_event ADD CONSTRAINT FK_8E23BDFDFE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE mfa_challenge ADD CONSTRAINT FK_69813C88A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request ADD CONSTRAINT FK_90734612A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request ADD CONSTRAINT FK_90734612497ADA36 FOREIGN KEY (requested_parent_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request ADD CONSTRAINT FK_9073461285D7FB47 FOREIGN KEY (reviewed_by) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE admin_join_request ADD CONSTRAINT FK_9073461214B25C9A FOREIGN KEY (assigned_department_id) REFERENCES department (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_membership ADD CONSTRAINT FK_E70E1F6CF66AD73F FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_membership ADD CONSTRAINT FK_E70E1F6CA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_option ADD CONSTRAINT FK_88D322D1A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_combo_option ADD CONSTRAINT FK_88D322D1DE23A8E3 FOREIGN KEY (option_group_id) REFERENCES material_combo_option_group (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F1A6005CA0 FOREIGN KEY (round_id) REFERENCES activity_grossanlass_round (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F1FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F112469DE2 FOREIGN KEY (category_id) REFERENCES activity_grossanlass_procurement_category (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F17D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F1FBF32840 FOREIGN KEY (response_id) REFERENCES activity_grossanlass_wish_response (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template_option_group ADD CONSTRAINT FK_70D141285DA0FB8 FOREIGN KEY (template_id) REFERENCES supplier_material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE print_layout ADD CONSTRAINT FK_36FD1550EA9FDD75 FOREIGN KEY (media_id) REFERENCES print_media (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour_stop ADD CONSTRAINT FK_CB4D060C15ED8D43 FOREIGN KEY (tour_id) REFERENCES department_grossanlass_tour (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour_stop ADD CONSTRAINT FK_CB4D060C126F525E FOREIGN KEY (item_id) REFERENCES department_grossanlass_tour_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE site_page ADD CONSTRAINT FK_2F900BD9896DBBDE FOREIGN KEY (updated_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response_value ADD CONSTRAINT FK_A78C065AFBF32840 FOREIGN KEY (response_id) REFERENCES activity_grossanlass_wish_response (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_response_value ADD CONSTRAINT FK_A78C065A443707B0 FOREIGN KEY (field_id) REFERENCES activity_grossanlass_round_form_field (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE midata_department_onboarding ADD CONSTRAINT FK_B1985FE5A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_user_card ADD CONSTRAINT FK_3FBE2480AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_user_card ADD CONSTRAINT FK_3FBE2480A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_charge_movement ADD CONSTRAINT FK_BF35F4CAAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_charge_movement ADD CONSTRAINT FK_BF35F4CA680FAE08 FOREIGN KEY (commitment_id) REFERENCES department_grossanlass_commitment (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_charge_movement ADD CONSTRAINT FK_BF35F4CADA6A219 FOREIGN KEY (place_id) REFERENCES department_grossanlass_place (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_charge_movement ADD CONSTRAINT FK_BF35F4CA6E1D2EA8 FOREIGN KEY (einsatz_id) REFERENCES department_grossanlass_einsatz (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_charge_movement ADD CONSTRAINT FK_BF35F4CA7D182D95 FOREIGN KEY (created_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container_item ADD CONSTRAINT FK_9613EA8C43DA6BEF FOREIGN KEY (pack_container_id) REFERENCES activity_pack_container (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container_item ADD CONSTRAINT FK_9613EA8CA3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_pack_container_item ADD CONSTRAINT FK_9613EA8CB5469AD8 FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place ADD CONSTRAINT FK_6D6DA519AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place ADD CONSTRAINT FK_6D6DA51965E0A9FB FOREIGN KEY (storage_address_id) REFERENCES address (id) ON DELETE RESTRICT NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place ADD CONSTRAINT FK_6D6DA51953C55F64 FOREIGN KEY (map_id) REFERENCES department_grossanlass_map (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_order_archive_log ADD CONSTRAINT FK_CC42B7A2AE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_order_archive_log ADD CONSTRAINT FK_CC42B7A2FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_mail_template ADD CONSTRAINT FK_A99C51FCAE80F5DF FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE group_membership ADD CONSTRAINT FK_5132B337A76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE group_membership ADD CONSTRAINT FK_5132B337FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template_option ADD CONSTRAINT FK_AFDC1F965DA0FB8 FOREIGN KEY (template_id) REFERENCES supplier_material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template_option ADD CONSTRAINT FK_AFDC1F96DE23A8E3 FOREIGN KEY (option_group_id) REFERENCES supplier_material_template_option_group (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE user_totp ADD CONSTRAINT FK_E745E5CDA76ED395 FOREIGN KEY (user_id) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_issue_report ADD CONSTRAINT FK_3F673FE281C06096 FOREIGN KEY (activity_id) REFERENCES activity (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_issue_report ADD CONSTRAINT FK_3F673FE2A3F589F1 FOREIGN KEY (material_item_id) REFERENCES material_item (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_issue_report ADD CONSTRAINT FK_3F673FE2B79DEF28 FOREIGN KEY (reported_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_issue_report ADD CONSTRAINT FK_3F673FE2AC78F73B FOREIGN KEY (resolved_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place_group ADD CONSTRAINT FK_F2A59C41DA6A219 FOREIGN KEY (place_id) REFERENCES department_grossanlass_place (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place_group ADD CONSTRAINT FK_F2A59C41FE54D947 FOREIGN KEY (group_id) REFERENCES "group" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE supplier_material_template_option_delta ADD CONSTRAINT FK_8B52FB34A7C41D6F FOREIGN KEY (option_id) REFERENCES supplier_material_template_option (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_option ADD CONSTRAINT FK_1A9DBF5C5DA0FB8 FOREIGN KEY (template_id) REFERENCES material_template (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE material_template_option ADD CONSTRAINT FK_1A9DBF5CDE23A8E3 FOREIGN KEY (option_group_id) REFERENCES material_template_option_group (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        // Tabelle ohne Entity (Roh-SQL in DepartmentDisplayScreenService/DepartmentDisplayDeviceService): bereits vergebene Anzeige-IDs
        $this->addSql(<<<'SQL'
CREATE TABLE display_deleted_id (id VARCHAR(25) NOT NULL, kind VARCHAR(8) NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, deleted_by_user_id VARCHAR(25) DEFAULT NULL, PRIMARY KEY(id))
SQL);
        // Eindeutigkeit ohne Gross-/Kleinschreibung (Ausdrucksindizes lassen sich nicht im Mapping beschreiben)
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_ext_source_name ON department_grossanlass_ext_source (department_id, lower((name)::text))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_skill_dept_name ON department_grossanlass_skill (department_id, lower((name)::text))
SQL);
        // CHECK-Constraints (nicht im Mapping beschreibbar)
        $this->addSql(<<<'SQL'
ALTER TABLE address ADD CONSTRAINT chk_address_scope_context CHECK (((((scope)::text = 'department'::text) AND (department_id IS NOT NULL) AND (supplier_company_id IS NULL)) OR (((scope)::text = 'global'::text) AND (department_id IS NULL) AND (supplier_company_id IS NULL)) OR (((scope)::text = 'supplier'::text) AND (supplier_company_id IS NOT NULL) AND (department_id IS NULL))))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD CONSTRAINT chk_department_demo_scenario_requires_demo CHECK (((demo_scenario_key IS NULL) OR (demo_mode = true)))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE external_structure_identity ADD CONSTRAINT chk_external_structure_identity_target CHECK ((((organisation_id IS NOT NULL) AND (department_id IS NULL) AND (group_id IS NULL)) OR ((organisation_id IS NULL) AND (department_id IS NOT NULL) AND (group_id IS NULL)) OR ((organisation_id IS NULL) AND (department_id IS NULL) AND (group_id IS NOT NULL))))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_payload ADD CONSTRAINT chk_ga_ext_payload_origin CHECK (((origin)::text = ANY ((ARRAY['fetch'::character varying, 'import'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_record ADD CONSTRAINT chk_ga_ext_record_state CHECK (((state)::text = ANY ((ARRAY['active'::character varying, 'cancelled'::character varying, 'removed'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_run ADD CONSTRAINT chk_ga_ext_run_outcome CHECK (((outcome)::text = ANY ((ARRAY['ok'::character varying, 'partial'::character varying, 'failed'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_source ADD CONSTRAINT chk_ga_ext_source_auth CHECK (((auth_type)::text = ANY ((ARRAY['none'::character varying, 'bearer'::character varying, 'header'::character varying, 'basic'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_source ADD CONSTRAINT chk_ga_ext_source_status CHECK (((connection_status)::text = ANY ((ARRAY['never'::character varying, 'ok'::character varying, 'error'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper_availability ADD CONSTRAINT chk_ga_helper_avail_window CHECK ((ends_at > starts_at))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT chk_ga_helper_source CHECK (((source)::text = ANY ((ARRAY['manual'::character varying, 'import'::character varying, 'api'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT chk_ga_helper_status CHECK (((status)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT chk_ga_staffing_assign_override CHECK ((((override_reason IS NULL) = (override_by_user_id IS NULL)) AND ((override_reason IS NULL) = (override_at IS NULL))))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT chk_ga_staffing_assign_status CHECK (((status)::text = ANY ((ARRAY['planned'::character varying, 'confirmed'::character varying, 'cancelled'::character varying, 'conflict'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT chk_ga_staffing_assign_window CHECK ((ends_at > starts_at))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD CONSTRAINT chk_ga_staffing_need_count CHECK ((required_count >= 0))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD CONSTRAINT chk_ga_staffing_need_origin CHECK (((origin)::text = ANY ((ARRAY['manual'::character varying, 'migrated'::character varying])::text[])))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD CONSTRAINT chk_ga_staffing_need_window CHECK ((((starts_at IS NULL) AND (ends_at IS NULL)) OR ((starts_at IS NOT NULL) AND (ends_at IS NOT NULL) AND (ends_at > starts_at))))
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_tour_item ADD CONSTRAINT chk_ga_tour_item_one_need CHECK (((einsatz_id IS NOT NULL) <> (vehicle_need_id IS NOT NULL)))
SQL);
        // Fremdschlüssel, die das Mapping nicht beschreibt (Spalten ohne Beziehung in der Entity)
        $this->addSql(<<<'SQL'
ALTER TABLE address ADD CONSTRAINT fk_address_department FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE address ADD CONSTRAINT fk_address_supplier_company FOREIGN KEY (supplier_company_id) REFERENCES supplier_company(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE batch_storage_allocation ADD CONSTRAINT fk_batch_alloc_department FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_budget_area ADD CONSTRAINT fk_ga_budget_area_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_change ADD CONSTRAINT fk_ga_ext_change_record FOREIGN KEY (record_id) REFERENCES department_grossanlass_ext_record(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_change ADD CONSTRAINT fk_ga_ext_change_run FOREIGN KEY (run_id) REFERENCES department_grossanlass_ext_run(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_payload ADD CONSTRAINT fk_ga_ext_payload_source FOREIGN KEY (source_id, department_id) REFERENCES department_grossanlass_ext_source(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_record ADD CONSTRAINT fk_ga_ext_record_helper FOREIGN KEY (helper_id) REFERENCES department_grossanlass_helper(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_record ADD CONSTRAINT fk_ga_ext_record_payload FOREIGN KEY (payload_id) REFERENCES department_grossanlass_ext_payload(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_record ADD CONSTRAINT fk_ga_ext_record_source FOREIGN KEY (source_id, department_id) REFERENCES department_grossanlass_ext_source(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_run ADD CONSTRAINT fk_ga_ext_run_payload FOREIGN KEY (payload_id) REFERENCES department_grossanlass_ext_payload(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_run ADD CONSTRAINT fk_ga_ext_run_source FOREIGN KEY (source_id, department_id) REFERENCES department_grossanlass_ext_source(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_ext_source ADD CONSTRAINT fk_ga_ext_source_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_group_helper_need ADD CONSTRAINT fk_ga_helper_need_group FOREIGN KEY (group_id) REFERENCES "group"(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_group_share ADD CONSTRAINT fk_ga_group_share_group FOREIGN KEY (group_id) REFERENCES "group"(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_group_share ADD CONSTRAINT fk_ga_group_share_target FOREIGN KEY (target_group_id) REFERENCES "group"(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper_availability ADD CONSTRAINT fk_ga_helper_avail_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper_availability ADD CONSTRAINT fk_ga_helper_avail_ext FOREIGN KEY (ext_record_id) REFERENCES department_grossanlass_ext_record(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper_availability ADD CONSTRAINT fk_ga_helper_avail_helper FOREIGN KEY (helper_id, department_id) REFERENCES department_grossanlass_helper(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT fk_ga_helper_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT fk_ga_helper_ext_source FOREIGN KEY (ext_source_id) REFERENCES department_grossanlass_ext_source(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT fk_ga_helper_origin_dept FOREIGN KEY (origin_department_id) REFERENCES department(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_helper ADD CONSTRAINT fk_ga_helper_user FOREIGN KEY (user_id) REFERENCES "user"(id) ON DELETE SET NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_skill ADD CONSTRAINT fk_ga_skill_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT fk_ga_staffing_assign_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT fk_ga_staffing_assign_helper FOREIGN KEY (helper_id, department_id) REFERENCES department_grossanlass_helper(id, department_id)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_assignment ADD CONSTRAINT fk_ga_staffing_assign_need FOREIGN KEY (need_id, department_id) REFERENCES department_grossanlass_staffing_need(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_log ADD CONSTRAINT fk_ga_staffing_log_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD CONSTRAINT fk_ga_staffing_need_dept FOREIGN KEY (department_id) REFERENCES department(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD CONSTRAINT fk_ga_staffing_need_task FOREIGN KEY (task_id, department_id) REFERENCES department_grossanlass_task(id, department_id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_task_event ADD CONSTRAINT fk_ga_task_event_task FOREIGN KEY (task_id) REFERENCES department_grossanlass_task(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_task_helper_need ADD CONSTRAINT fk_ga_task_helper_need_task FOREIGN KEY (task_id) REFERENCES department_grossanlass_task(id) ON DELETE CASCADE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_task_step ADD CONSTRAINT fk_ga_task_step_task FOREIGN KEY (task_id) REFERENCES department_grossanlass_task(id) ON DELETE CASCADE
SQL);
        // Referenzdaten: Druckgeräte, Etikettenmedien, Reparaturvorlagen, Seiten
        $this->addSql(<<<'SQL'
INSERT INTO print_device_model (id, catalog_key, family, brand, name, compatible_media_keys, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested) VALUES ('pdm6ax0n4q72zx7wzrhf', 'brother_ql_820nwb', 'brother_ql', 'Brother', 'QL-820NWB', '["brother_dk_11208","brother_dk_11209","brother_dk_11219","brother_dk_11221","brother_dk_22205","brother_dk_22225"]', 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_device_model (id, catalog_key, family, brand, name, compatible_media_keys, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested) VALUES ('pdmzr92djf7jdtf98hy6', 'brother_ql_700', 'brother_ql', 'Brother', 'QL-700', '["brother_dk_11208","brother_dk_11209","brother_dk_11219","brother_dk_11221","brother_dk_22205","brother_dk_22225"]', 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_device_model (id, catalog_key, family, brand, name, compatible_media_keys, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested) VALUES ('pdmdt9j3cxdyjgpcfhs0', 'brother_ql_720nw', 'brother_ql', 'Brother', 'QL-720NW', '["brother_dk_11208","brother_dk_11209","brother_dk_11219","brother_dk_11221","brother_dk_22205","brother_dk_22225"]', 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_device_model (id, catalog_key, family, brand, name, compatible_media_keys, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested) VALUES ('pdm8apnnmhhgkfcwwjdp', 'office_a4_laser', 'office_a4', 'Büro', 'Laser / Inkjet A4', '["avery_l7160","avery_3652","avery_3655","avery_3425","avery_6122","avery_l6140","avery_l4716","avery_l6107","iso_a4","iso_a5","iso_a6","iso_a7","iso_a8"]', 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_device_model (id, catalog_key, family, brand, name, compatible_media_keys, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested) VALUES ('pdmg20yz4mvejzfy4t7g', 'tsc_da210', 'tsc_desktop', 'TSC', 'DA210', '["tsc_40x30","tsc_50x30","tsc_58x40","tsc_70x50","tsc_100x50","tsc_100x150","tsc_104_cont"]', 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme946dtpq20zgpqk30r', 'avery_3655', 'office_a4', 'Avery Zweckform', '3655', 'Avery 3655 105×48 mm (12/A4)', 105.00, 48.00, 2, 6, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, NULL, NULL, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme0gqq5dm8pd2fk48hq', 'avery_3425', 'office_a4', 'Avery Zweckform', '3425', 'Avery 3425 105×57 mm (10/A4)', 105.00, 57.00, 2, 5, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 6.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme0evd55dha7j3gxdj1', 'avery_6122', 'office_a4', 'Avery Zweckform', '6122', 'Avery 6122 70×36 mm (24/A4)', 70.00, 36.00, 3, 8, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 4.50, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme4gbcm49k5rw09m8xe', 'avery_l6140', 'office_a4', 'Avery Zweckform', 'L6140-20', 'Avery L6140-20 45,7×25,4 mm (40/A4)', 45.70, 25.40, 4, 10, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 21.50, 13.60, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmehvj9n3dqteqx4kaj0', 'avery_l4716', 'office_a4', 'Avery Zweckform', 'L4716-20', 'Avery L4716-20 Ø30 mm rund (48/A4)', 30.00, 30.00, 6, 8, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'round', 210.00, 297.00, 28.50, 15.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmez6hfxqpm6d4nt8p8j', 'avery_l6107', 'office_a4', 'Avery Zweckform', 'L6107-20', 'Avery L6107-20 99,1×42,3 mm (12/A4)', 99.10, 42.30, 2, 6, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 21.60, 5.90, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme83byfqw9pdt0tn083', 'avery_l7160', 'office_a4', 'Avery Zweckform', 'L7160', 'Avery L7160 63,5×38,1 mm (21/A4)', 63.50, 38.10, 3, 7, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 15.15, 9.75, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmer2hg9b5x8ha470q9r', 'avery_3652', 'office_a4', 'Avery Zweckform', '3652', 'Avery 3652 70×42,3 mm (21/A4)', 70.00, 42.30, 3, 7, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 0.45, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeyp9hcheaqmjaktmmg', 'brother_dk_11209', 'brother_ql', 'Brother', 'DK-11209', 'Brother DK-11209 62×29 mm', 62.00, 29.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 62.00, 29.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmez73eqdq64n86npx7n', 'brother_dk_22225', 'brother_ql', 'Brother', 'DK-22225', 'Brother DK-22225 38 mm Endlos', 38.00, NULL, 1, 1, true, 55, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 38.00, 38.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeqr2trhf8qd63pa9d0', 'brother_dk_22205', 'brother_ql', 'Brother', 'DK-22205', 'Brother DK-22205 62 mm Endlos', 62.00, NULL, 1, 1, true, 40, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 62.00, 62.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmem4sbvp3wq6dkrv3yr', 'brother_dk_11208', 'brother_ql', 'Brother', 'DK-11208', 'Brother DK-11208 38×90 mm', 38.00, 90.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 38.00, 90.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme9zhx75khpzf1kt421', 'brother_dk_11221', 'brother_ql', 'Brother', 'DK-11221', 'Brother DK-11221 23×23 mm', 23.00, 23.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 23.00, 23.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmenvhz2v3p48e5xj2dm', 'brother_dk_11219', 'brother_ql', 'Brother', 'DK-11219', 'Brother DK-11219 Ø12 mm rund', 12.00, 12.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'round', 12.00, 12.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeeft5m992xamx6pam1', 'iso_a4', 'office_a4', 'ISO', 'A4', 'ISO A4 210×297 mm', 210.00, 297.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 210.00, 297.00, 0.00, 0.00, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmek5gtz103j3j5jerde', 'iso_a5', 'office_a4', 'ISO', 'A5', 'ISO A5 148×210 mm', 148.00, 210.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 148.00, 210.00, 0.00, 0.00, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeztksye1xzd5bn6wzs', 'iso_a6', 'office_a4', 'ISO', 'A6', 'ISO A6 105×148 mm', 105.00, 148.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 105.00, 148.00, 0.00, 0.00, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeb0gyfks64pb8773rh', 'iso_a7', 'office_a4', 'ISO', 'A7', 'ISO A7 74×105 mm', 74.00, 105.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 74.00, 105.00, 0.00, 0.00, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme0bqvrpn7g7070yc0h', 'iso_a8', 'office_a4', 'ISO', 'A8', 'ISO A8 52×74 mm', 52.00, 74.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 52.00, 74.00, 0.00, 0.00, NULL, NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmehpegxhr73pka06656', 'tsc_40x30', 'tsc_desktop', 'TSC', '40x30', 'TSC 40×30 mm Thermo', 40.00, 30.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 40.00, 30.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmes74gwx3kk8grrgs1x', 'tsc_50x30', 'tsc_desktop', 'TSC', '50x30', 'TSC 50×30 mm Thermo', 50.00, 30.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 50.00, 30.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmecrwmzcrwqaz8r0nj1', 'tsc_58x40', 'tsc_desktop', 'TSC', '58x40', 'TSC 58×40 mm Thermo', 58.00, 40.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 58.00, 40.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmeq0gbkeqscd6xtky9q', 'tsc_70x50', 'tsc_desktop', 'TSC', '70x50', 'TSC 70×50 mm Thermo', 70.00, 50.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 70.00, 50.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pmev21hk2dzfs6fp4cyn', 'tsc_100x50', 'tsc_desktop', 'TSC', '100x50', 'TSC 100×50 mm Thermo', 100.00, 50.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 100.00, 50.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme3pszfdw8vjh6gd6n7', 'tsc_100x150', 'tsc_desktop', 'TSC', '100x150', 'TSC 100×150 mm Thermo', 100.00, 150.00, 1, 1, false, NULL, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 100.00, 150.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO print_media (id, catalog_key, family, brand, sku, name, width_mm, height_mm, cols, rows, is_continuous, default_cut_length_mm, status, scope, organisation_id, created_by_user_id, reviewed_by_user_id, reviewed_at, created_at, updated_at, global_requested, shape, sheet_width_mm, sheet_height_mm, margin_top_mm, margin_left_mm, gap_x_mm, gap_y_mm) VALUES ('pme5v85cvjc90gvbx2r1', 'tsc_104_cont', 'tsc_desktop', 'TSC', '104-cont', 'TSC 104 mm Endlos', 104.00, NULL, 1, 1, true, 50, 'published', 'global', NULL, NULL, NULL, NULL, '2026-10-26 12:02:47', '2026-10-26 12:02:47', false, 'rect', 104.00, 50.00, 0.00, 0.00, 0.00, 0.00)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO repair_template (id, template_key, name, material_class, structure_json, diagram_json, is_active, created_at, updated_at) VALUES ('wrtgjdkf1vnqdb5fzm1b', 'spatz', 'Spatz', 'tent', '{"sections":[{"key":"aussenzelt","label":"Aussenzelt","items":[{"key":"aussenzelt_oese","label":"Öse \/ Ring","diagram_marker":"ridge_green"},{"key":"aussenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"ridge_green"},{"key":"aussenzelt_naht","label":"Naht","diagram_marker":"ridge_green"},{"key":"aussenzelt_planenflick","label":"Planenflicken","diagram_marker":"ridge_green"},{"key":"aussenzelt_heringlasche","label":"Heringlasche","diagram_marker":"ridge_green"},{"key":"aussenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"ridge_green"},{"key":"aussenzelt_klett","label":"Klettband","diagram_marker":"ridge_green"}]},{"key":"innenzelt","label":"Innenzelt","items":[{"key":"innenzelt_oese","label":"Öse \/ Ring","diagram_marker":"inner_orange"},{"key":"innenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"inner_orange"},{"key":"innenzelt_naht","label":"Naht","diagram_marker":"inner_orange"},{"key":"innenzelt_planenflick","label":"Planenflicken","diagram_marker":"inner_orange"},{"key":"innenzelt_heringlasche","label":"Heringlasche","diagram_marker":"inner_orange"},{"key":"innenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"inner_orange"},{"key":"innenzelt_klett","label":"Klettband","diagram_marker":"inner_orange"}]},{"key":"vordach","label":"Vordach","items":[{"key":"vordach_oese","label":"Öse \/ Ring","diagram_marker":"awning_purple"},{"key":"vordach_reissverschluss","label":"Reissverschluss","diagram_marker":"awning_purple"},{"key":"vordach_naht","label":"Naht","diagram_marker":"awning_purple"},{"key":"vordach_planenflick","label":"Planenflicken","diagram_marker":"awning_purple"},{"key":"vordach_heringlasche","label":"Heringlasche","diagram_marker":"awning_purple"},{"key":"vordach_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"awning_purple"},{"key":"vordach_klett","label":"Klettband","diagram_marker":"awning_purple"}]},{"key":"apsis","label":"Apsis","items":[{"key":"apsis_oese","label":"Öse \/ Ring","diagram_marker":"apse_teal"},{"key":"apsis_reissverschluss","label":"Reissverschluss","diagram_marker":"apse_teal"},{"key":"apsis_naht","label":"Naht","diagram_marker":"apse_teal"},{"key":"apsis_planenflick","label":"Planenflicken","diagram_marker":"apse_teal"},{"key":"apsis_heringlasche","label":"Heringlasche","diagram_marker":"apse_teal"},{"key":"apsis_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"apse_teal"},{"key":"apsis_klett","label":"Klettband","diagram_marker":"apse_teal"}]},{"key":"sonderposten","label":"Sonderposten","items":[{"key":"sonderposten_gestaenge","label":"Gestänge \/ Gummiring"},{"key":"sonderposten_bodenplane","label":"Bodenplane"},{"key":"sonderposten_verstaerkung","label":"Verstärkungsband"},{"key":"sonderposten_sonstiges","label":"Sonstiges (Aufwand)"}]}],"whole_unit_option":true}', '{"viewBox":"0 0 400 260","markers":[{"id":"marker_aussenzelt","section_key":"aussenzelt","x":200,"y":105,"label":"AZ","color":"green"},{"id":"marker_innenzelt","section_key":"innenzelt","x":200,"y":175,"label":"IZ","color":"orange"},{"id":"marker_vordach","section_key":"vordach","x":200,"y":228,"label":"VD","color":"purple"},{"id":"marker_apsis","section_key":"apsis","x":200,"y":52,"label":"AP","color":"teal"},{"id":"marker_sonderposten","section_key":"sonderposten","x":72,"y":198,"label":"SP","color":"slate"}]}', true, '2026-10-26 12:02:44', '2026-10-26 12:02:44')
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO repair_template (id, template_key, name, material_class, structure_json, diagram_json, is_active, created_at, updated_at) VALUES ('wrtfe0w8mges9dernz55', 'phoenix', 'Phönix (Zelthangar)', 'tent', '{"sections":[{"key":"aussenzelt","label":"Aussenzelt","items":[{"key":"aussenzelt_oese","label":"Öse \/ Ring","diagram_marker":"ridge_green"},{"key":"aussenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"ridge_green"},{"key":"aussenzelt_naht","label":"Naht","diagram_marker":"ridge_green"},{"key":"aussenzelt_planenflick","label":"Planenflicken","diagram_marker":"ridge_green"},{"key":"aussenzelt_heringlasche","label":"Heringlasche","diagram_marker":"ridge_green"},{"key":"aussenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"ridge_green"},{"key":"aussenzelt_klett","label":"Klettband","diagram_marker":"ridge_green"}]},{"key":"innenzelt","label":"Innenzelt","items":[{"key":"innenzelt_oese","label":"Öse \/ Ring","diagram_marker":"inner_orange"},{"key":"innenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"inner_orange"},{"key":"innenzelt_naht","label":"Naht","diagram_marker":"inner_orange"},{"key":"innenzelt_planenflick","label":"Planenflicken","diagram_marker":"inner_orange"},{"key":"innenzelt_heringlasche","label":"Heringlasche","diagram_marker":"inner_orange"},{"key":"innenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"inner_orange"},{"key":"innenzelt_klett","label":"Klettband","diagram_marker":"inner_orange"}]},{"key":"vordach","label":"Vordach","items":[{"key":"vordach_oese","label":"Öse \/ Ring","diagram_marker":"awning_purple"},{"key":"vordach_reissverschluss","label":"Reissverschluss","diagram_marker":"awning_purple"},{"key":"vordach_naht","label":"Naht","diagram_marker":"awning_purple"},{"key":"vordach_planenflick","label":"Planenflicken","diagram_marker":"awning_purple"},{"key":"vordach_heringlasche","label":"Heringlasche","diagram_marker":"awning_purple"},{"key":"vordach_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"awning_purple"},{"key":"vordach_klett","label":"Klettband","diagram_marker":"awning_purple"}]},{"key":"sonderposten","label":"Sonderposten","items":[{"key":"sonderposten_gestaenge","label":"Gestänge \/ Gummiring"},{"key":"sonderposten_bodenplane","label":"Bodenplane"},{"key":"sonderposten_verstaerkung","label":"Verstärkungsband"},{"key":"sonderposten_sonstiges","label":"Sonstiges (Aufwand)"},{"key":"sonderposten_hochstelleinheit","label":"Hochstelleinheit"},{"key":"sonderposten_winkel","label":"Winkel-Element"}]}],"whole_unit_option":true}', '{"viewBox":"0 0 400 260","markers":[{"id":"marker_aussenzelt","section_key":"aussenzelt","x":200,"y":105,"label":"AZ","color":"green"},{"id":"marker_innenzelt","section_key":"innenzelt","x":200,"y":175,"label":"IZ","color":"orange"},{"id":"marker_vordach","section_key":"vordach","x":200,"y":228,"label":"VD","color":"purple"},{"id":"marker_sonderposten","section_key":"sonderposten","x":72,"y":198,"label":"SP","color":"slate"}]}', true, '2026-10-26 12:02:44', '2026-10-26 12:02:44')
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO repair_template (id, template_key, name, material_class, structure_json, diagram_json, is_active, created_at, updated_at) VALUES ('wrtdmg0k5hht2ewp42t5', 'hajk', 'hajk', 'tent', '{"sections":[{"key":"aussenzelt","label":"Aussenzelt","items":[{"key":"aussenzelt_oese","label":"Öse \/ Ring","diagram_marker":"ridge_green"},{"key":"aussenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"ridge_green"},{"key":"aussenzelt_naht","label":"Naht","diagram_marker":"ridge_green"},{"key":"aussenzelt_planenflick","label":"Planenflicken","diagram_marker":"ridge_green"},{"key":"aussenzelt_heringlasche","label":"Heringlasche","diagram_marker":"ridge_green"},{"key":"aussenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"ridge_green"},{"key":"aussenzelt_klett","label":"Klettband","diagram_marker":"ridge_green"}]},{"key":"innenzelt","label":"Innenzelt","items":[{"key":"innenzelt_oese","label":"Öse \/ Ring","diagram_marker":"inner_orange"},{"key":"innenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"inner_orange"},{"key":"innenzelt_naht","label":"Naht","diagram_marker":"inner_orange"},{"key":"innenzelt_planenflick","label":"Planenflicken","diagram_marker":"inner_orange"},{"key":"innenzelt_heringlasche","label":"Heringlasche","diagram_marker":"inner_orange"},{"key":"innenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"inner_orange"},{"key":"innenzelt_klett","label":"Klettband","diagram_marker":"inner_orange"}]},{"key":"vordach","label":"Vordach","items":[{"key":"vordach_oese","label":"Öse \/ Ring","diagram_marker":"awning_purple"},{"key":"vordach_reissverschluss","label":"Reissverschluss","diagram_marker":"awning_purple"},{"key":"vordach_naht","label":"Naht","diagram_marker":"awning_purple"},{"key":"vordach_planenflick","label":"Planenflicken","diagram_marker":"awning_purple"},{"key":"vordach_heringlasche","label":"Heringlasche","diagram_marker":"awning_purple"},{"key":"vordach_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"awning_purple"},{"key":"vordach_klett","label":"Klettband","diagram_marker":"awning_purple"}]},{"key":"sonderposten","label":"Sonderposten","items":[{"key":"sonderposten_gestaenge","label":"Gestänge \/ Gummiring"},{"key":"sonderposten_bodenplane","label":"Bodenplane"},{"key":"sonderposten_verstaerkung","label":"Verstärkungsband"},{"key":"sonderposten_sonstiges","label":"Sonstiges (Aufwand)"}]}],"whole_unit_option":true}', '{"viewBox":"0 0 400 260","markers":[{"id":"marker_aussenzelt","section_key":"aussenzelt","x":200,"y":105,"label":"AZ","color":"green"},{"id":"marker_innenzelt","section_key":"innenzelt","x":200,"y":175,"label":"IZ","color":"orange"},{"id":"marker_vordach","section_key":"vordach","x":200,"y":228,"label":"VD","color":"purple"},{"id":"marker_sonderposten","section_key":"sonderposten","x":72,"y":198,"label":"SP","color":"slate"}]}', true, '2026-10-26 12:02:44', '2026-10-26 12:02:44')
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO repair_template (id, template_key, name, material_class, structure_json, diagram_json, is_active, created_at, updated_at) VALUES ('wrt1pka5c869kexdyy3q', 'wico', 'Wico', 'tent', '{"sections":[{"key":"aussenzelt","label":"Aussenzelt","items":[{"key":"aussenzelt_oese","label":"Öse \/ Ring","diagram_marker":"ridge_green"},{"key":"aussenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"ridge_green"},{"key":"aussenzelt_naht","label":"Naht","diagram_marker":"ridge_green"},{"key":"aussenzelt_planenflick","label":"Planenflicken","diagram_marker":"ridge_green"},{"key":"aussenzelt_heringlasche","label":"Heringlasche","diagram_marker":"ridge_green"},{"key":"aussenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"ridge_green"},{"key":"aussenzelt_klett","label":"Klettband","diagram_marker":"ridge_green"}]},{"key":"innenzelt","label":"Innenzelt","items":[{"key":"innenzelt_oese","label":"Öse \/ Ring","diagram_marker":"inner_orange"},{"key":"innenzelt_reissverschluss","label":"Reissverschluss","diagram_marker":"inner_orange"},{"key":"innenzelt_naht","label":"Naht","diagram_marker":"inner_orange"},{"key":"innenzelt_planenflick","label":"Planenflicken","diagram_marker":"inner_orange"},{"key":"innenzelt_heringlasche","label":"Heringlasche","diagram_marker":"inner_orange"},{"key":"innenzelt_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"inner_orange"},{"key":"innenzelt_klett","label":"Klettband","diagram_marker":"inner_orange"}]},{"key":"vordach","label":"Vordach","items":[{"key":"vordach_oese","label":"Öse \/ Ring","diagram_marker":"awning_purple"},{"key":"vordach_reissverschluss","label":"Reissverschluss","diagram_marker":"awning_purple"},{"key":"vordach_naht","label":"Naht","diagram_marker":"awning_purple"},{"key":"vordach_planenflick","label":"Planenflicken","diagram_marker":"awning_purple"},{"key":"vordach_heringlasche","label":"Heringlasche","diagram_marker":"awning_purple"},{"key":"vordach_abspann","label":"Abspannöse \/ Schnur","diagram_marker":"awning_purple"},{"key":"vordach_klett","label":"Klettband","diagram_marker":"awning_purple"}]},{"key":"sonderposten","label":"Sonderposten","items":[{"key":"sonderposten_gestaenge","label":"Gestänge \/ Gummiring"},{"key":"sonderposten_bodenplane","label":"Bodenplane"},{"key":"sonderposten_verstaerkung","label":"Verstärkungsband"},{"key":"sonderposten_sonstiges","label":"Sonstiges (Aufwand)"}]}],"whole_unit_option":true}', '{"viewBox":"0 0 400 260","markers":[{"id":"marker_aussenzelt","section_key":"aussenzelt","x":200,"y":105,"label":"AZ","color":"green"},{"id":"marker_innenzelt","section_key":"innenzelt","x":200,"y":175,"label":"IZ","color":"orange"},{"id":"marker_vordach","section_key":"vordach","x":200,"y":228,"label":"VD","color":"purple"},{"id":"marker_sonderposten","section_key":"sonderposten","x":72,"y":198,"label":"SP","color":"slate"}]}', true, '2026-10-26 12:02:44', '2026-10-26 12:02:44')
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO site_page (slug, content, updated_at, updated_by_id) VALUES ('faq', '{"title":"Häufige Fragen","items":[{"q":"Was ist eMatChef in einem Satz?","aHtml":"<p>eMatChef ist deine zentrale Stelle für <strong>Material, Lager, Ausleihen und Aktivitäten<\/strong> (z. B. Events oder Einsätze): Du siehst, was wo liegt, was wohin gehört, und behältst den Überblick – ohne Tabellenchaos und ohne Zettelwirtschaft.<\/p>"},{"q":"Für wen lohnt sich das?","aHtml":"<p>Für Teams und Organisationen, die Material teilen oder vermieten: Abteilungen, Lagerverantwortliche, Ehrenamt – überall, wo <strong>Bestand, Bewegungen und Verantwortung<\/strong> klar sein sollen – auch wenn es um konkrete Termine und Einsätze geht.<\/p>"},{"q":"Was kann ich konkret damit machen?","aHtml":"<p>Unter anderem: Material und Mengen erfassen, Lagerorte zuordnen, Buchungen und Verschiebungen nachvollziehen, <strong>QR-Codes<\/strong> nutzen und – wo vorgesehen – <strong>öffentliche Infos<\/strong> bereitstellen (z. B. für Fundstücke oder Serienhinweise). Du kannst <strong>Aktivitäten<\/strong> anlegen (z. B. für ein Event), Material dazu <strong>zuordnen<\/strong> und beim Start <strong>ausbuchen<\/strong> sowie bei der Rückgabe wieder <strong>einbuchen<\/strong> – alles nachvollziehbar im System. Alles läuft <strong>rollenbasiert<\/strong>: Du siehst nur, was für deine Rolle vorgesehen ist.<\/p>"},{"q":"Wie hängen Aktivitäten, Events und Material zusammen?","aHtml":"<p>In eMatChef planst du <strong>Aktivitäten<\/strong> – das können Events, Auftritte, Lager oder andere Einsätze sein. Dazu ordnest du <strong>konkretes Material<\/strong> zu (was wird mitgenommen, in welcher Menge). Beim Herausgeben <strong>buchst du aus<\/strong>, bei der Rückgabe <strong>buchst du wieder ein<\/strong> – so bleibt der Bestand mit dem realen Einsatz verknüpft und du weißt jederzeit, was gerade wo ist.<\/p>"},{"q":"Muss ich etwas installieren?","aHtml":"<p>Nein. eMatChef läuft im <strong>Browser<\/strong> – einfach anmelden und loslegen.<\/p>"},{"q":"Wo melde ich mich an?","aHtml":"<p>Oben über <strong>Login<\/strong> gelangst du zur Anmeldung bei deiner eMatChef-Instanz. Zugangsdaten und Einladungen kommen von deiner Organisation.<\/p>"},{"q":"Was hat es mit den QR-Codes auf sich?","aHtml":"<p>QR verbindet physisches Material mit der digitalen Übersicht: Gescannt landet man auf den dafür vorgesehenen <strong>öffentlichen oder geschützten Seiten<\/strong> – je nachdem, wie eure Organisation es einrichtet. Praktisch, wenn etwas unterwegs ist oder gefunden wird.<\/p>"}],"locales":{"de":{"title":"Häufige Fragen","items":[{"q":"Was ist eMatChef in einem Satz?","aHtml":"<p>eMatChef ist deine zentrale Stelle für <strong>Material, Lager, Ausleihen und Aktivitäten<\/strong> (z. B. Events oder Einsätze): Du siehst, was wo liegt, was wohin gehört, und behältst den Überblick – ohne Tabellenchaos und ohne Zettelwirtschaft.<\/p>"},{"q":"Für wen lohnt sich das?","aHtml":"<p>Für Teams und Organisationen, die Material teilen oder vermieten: Abteilungen, Lagerverantwortliche, Ehrenamt – überall, wo <strong>Bestand, Bewegungen und Verantwortung<\/strong> klar sein sollen – auch wenn es um konkrete Termine und Einsätze geht.<\/p>"},{"q":"Was kann ich konkret damit machen?","aHtml":"<p>Unter anderem: Material und Mengen erfassen, Lagerorte zuordnen, Buchungen und Verschiebungen nachvollziehen, <strong>QR-Codes<\/strong> nutzen und – wo vorgesehen – <strong>öffentliche Infos<\/strong> bereitstellen (z. B. für Fundstücke oder Serienhinweise). Du kannst <strong>Aktivitäten<\/strong> anlegen (z. B. für ein Event), Material dazu <strong>zuordnen<\/strong> und beim Start <strong>ausbuchen<\/strong> sowie bei der Rückgabe wieder <strong>einbuchen<\/strong> – alles nachvollziehbar im System. Alles läuft <strong>rollenbasiert<\/strong>: Du siehst nur, was für deine Rolle vorgesehen ist.<\/p>"},{"q":"Wie hängen Aktivitäten, Events und Material zusammen?","aHtml":"<p>In eMatChef planst du <strong>Aktivitäten<\/strong> – das können Events, Auftritte, Lager oder andere Einsätze sein. Dazu ordnest du <strong>konkretes Material<\/strong> zu (was wird mitgenommen, in welcher Menge). Beim Herausgeben <strong>buchst du aus<\/strong>, bei der Rückgabe <strong>buchst du wieder ein<\/strong> – so bleibt der Bestand mit dem realen Einsatz verknüpft und du weißt jederzeit, was gerade wo ist.<\/p>"},{"q":"Muss ich etwas installieren?","aHtml":"<p>Nein. eMatChef läuft im <strong>Browser<\/strong> – einfach anmelden und loslegen.<\/p>"},{"q":"Wo melde ich mich an?","aHtml":"<p>Oben über <strong>Login<\/strong> gelangst du zur Anmeldung bei deiner eMatChef-Instanz. Zugangsdaten und Einladungen kommen von deiner Organisation.<\/p>"},{"q":"Was hat es mit den QR-Codes auf sich?","aHtml":"<p>QR verbindet physisches Material mit der digitalen Übersicht: Gescannt landet man auf den dafür vorgesehenen <strong>öffentlichen oder geschützten Seiten<\/strong> – je nachdem, wie eure Organisation es einrichtet. Praktisch, wenn etwas unterwegs ist oder gefunden wird.<\/p>"}]},"en":{"title":"Frequently asked questions","items":[{"q":"What is eMatChef in one sentence?","aHtml":"<p>eMatChef is your central place for inventory, storage, lending and activities.<\/p>"}]},"fr":{"title":"Questions fréquentes","items":[{"q":"Qu’est-ce que eMatChef en une phrase ?","aHtml":"<p>eMatChef est votre espace central pour le matériel, le stockage, les prêts et les activités.<\/p>"}]}}}', '2026-10-26 12:02:42', NULL)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO site_page (slug, content, updated_at, updated_by_id) VALUES ('landing', '{"kicker":"Erste Version online","heroTitle":"Material im Griff, Team im Blick","heroSubtitle":"Nach über fünf Jahren Entwicklung ist eMatChef live: Du als Materialwart behältst den Überblick — deine Mitleiter planen Lager und Samstage und buchen Material direkt.","primaryCta":"Jetzt anmelden","secondaryCta":"Häufige Fragen","secondaryCtaPath":"\/faq","introTitle":"Für Materialwart und Team","introParagraph1":"eMatChef ist die gemeinsame Stelle für Material und Anlässe in deiner Abteilung. Als Materialwart pflegst du Bestände, Lagerorte und Buchungen — und siehst jederzeit, was für welches Lager, welchen Samstag oder welches Event reserviert ist. Deine Mitleiter legen Aktivitäten an, tragen Material ein und reichen ein. Du prüfst, packst und behältst den Überblick bis zur Retour.","introParagraph2":"Alles läuft im Browser, ohne Installation. Rollen legen fest, wer was sehen und bearbeiten darf. QR-Codes am Material helfen beim Wiederfinden — wo eure Abteilung es einrichtet. Das ist Version 1: bewusst ein Start, der im Alltag funktionieren soll — mit eurem Feedback für die nächsten Schritte.","featuresTitle":"So arbeitet ihr mit eMatChef","features":{"title":"So arbeitet ihr mit eMatChef","items":[{"icon":"mdi-clipboard-check-outline","title":"Materialwart im Überblick","text":"Alle Aktivitäten und Buchungen der Abteilung auf einen Blick — packen, ausgeben, Retour: du weisst, was gerade wo ist."},{"icon":"mdi-account-group-outline","title":"Mitleiter planen selbst","text":"Lager, Samstage und Events anlegen, Material buchen und einreichen — ohne Listen-Chaos per Chat oder Zettel."},{"icon":"mdi-book-sync-outline","title":"Aktivitäten & Buchungen","text":"Vom Entwurf über Einreichen und Packen bis zur Retour: der Bestand bleibt mit dem echten Einsatz verbunden."},{"icon":"mdi-warehouse","title":"Alles an einem Ort","text":"Material, Mengen, Lagerorte und Bewegungen — strukturiert statt in verstreuten Tabellen."},{"icon":"mdi-qrcode-scan","title":"QR am Material","text":"Scan am Regal oder unterwegs: Infos, Seriennummer — und optional Kontakt zum Materialwart."},{"icon":"mdi-laptop","title":"Im Browser","text":"Keine App installieren: anmelden und mit deiner Abteilung in einer gemeinsamen Oberfläche arbeiten."}]},"intro":{"title":"Für Materialwart und Team","paragraph1":"eMatChef ist die gemeinsame Stelle für Material und Anlässe in deiner Abteilung. Als Materialwart pflegst du Bestände, Lagerorte und Buchungen — und siehst jederzeit, was für welches Lager, welchen Samstag oder welches Event reserviert ist. Deine Mitleiter legen Aktivitäten an, tragen Material ein und reichen ein. Du prüfst, packst und behältst den Überblick bis zur Retour.","paragraph2":"Alles läuft im Browser, ohne Installation. Rollen legen fest, wer was sehen und bearbeiten darf. QR-Codes am Material helfen beim Wiederfinden — wo eure Abteilung es einrichtet. Das ist Version 1: bewusst ein Start, der im Alltag funktionieren soll — mit eurem Feedback für die nächsten Schritte."},"ctaTitleSrOnly":"Loslegen","ctaText":"Bereit zum Ausprobieren? Melde dich an — oder lies zuerst die häufigen Fragen. Wir freuen uns über dein Feedback zur ersten Version.","cta":{"titleSrOnly":"Loslegen","text":"Bereit zum Ausprobieren? Melde dich an — oder lies zuerst die häufigen Fragen. Wir freuen uns über dein Feedback zur ersten Version."},"locales":{"de":{"kicker":"Erste Version online","heroTitle":"Material im Griff, Team im Blick","heroSubtitle":"Nach über fünf Jahren Entwicklung ist eMatChef live: Du als Materialwart behältst den Überblick — deine Mitleiter planen Lager und Samstage und buchen Material direkt.","primaryCta":"Jetzt anmelden","secondaryCta":"Häufige Fragen","secondaryCtaPath":"\/faq","introTitle":"Für Materialwart und Team","introParagraph1":"eMatChef ist die gemeinsame Stelle für Material und Anlässe in deiner Abteilung. Als Materialwart pflegst du Bestände, Lagerorte und Buchungen — und siehst jederzeit, was für welches Lager, welchen Samstag oder welches Event reserviert ist. Deine Mitleiter legen Aktivitäten an, tragen Material ein und reichen ein. Du prüfst, packst und behältst den Überblick bis zur Retour.","introParagraph2":"Alles läuft im Browser, ohne Installation. Rollen legen fest, wer was sehen und bearbeiten darf. QR-Codes am Material helfen beim Wiederfinden — wo eure Abteilung es einrichtet. Das ist Version 1: bewusst ein Start, der im Alltag funktionieren soll — mit eurem Feedback für die nächsten Schritte.","featuresTitle":"So arbeitet ihr mit eMatChef","features":{"title":"So arbeitet ihr mit eMatChef","items":[{"icon":"mdi-clipboard-check-outline","title":"Materialwart im Überblick","text":"Alle Aktivitäten und Buchungen der Abteilung auf einen Blick — packen, ausgeben, Retour: du weisst, was gerade wo ist."},{"icon":"mdi-account-group-outline","title":"Mitleiter planen selbst","text":"Lager, Samstage und Events anlegen, Material buchen und einreichen — ohne Listen-Chaos per Chat oder Zettel."},{"icon":"mdi-book-sync-outline","title":"Aktivitäten & Buchungen","text":"Vom Entwurf über Einreichen und Packen bis zur Retour: der Bestand bleibt mit dem echten Einsatz verbunden."},{"icon":"mdi-warehouse","title":"Alles an einem Ort","text":"Material, Mengen, Lagerorte und Bewegungen — strukturiert statt in verstreuten Tabellen."},{"icon":"mdi-qrcode-scan","title":"QR am Material","text":"Scan am Regal oder unterwegs: Infos, Seriennummer — und optional Kontakt zum Materialwart."},{"icon":"mdi-laptop","title":"Im Browser","text":"Keine App installieren: anmelden und mit deiner Abteilung in einer gemeinsamen Oberfläche arbeiten."}]},"intro":{"title":"Für Materialwart und Team","paragraph1":"eMatChef ist die gemeinsame Stelle für Material und Anlässe in deiner Abteilung. Als Materialwart pflegst du Bestände, Lagerorte und Buchungen — und siehst jederzeit, was für welches Lager, welchen Samstag oder welches Event reserviert ist. Deine Mitleiter legen Aktivitäten an, tragen Material ein und reichen ein. Du prüfst, packst und behältst den Überblick bis zur Retour.","paragraph2":"Alles läuft im Browser, ohne Installation. Rollen legen fest, wer was sehen und bearbeiten darf. QR-Codes am Material helfen beim Wiederfinden — wo eure Abteilung es einrichtet. Das ist Version 1: bewusst ein Start, der im Alltag funktionieren soll — mit eurem Feedback für die nächsten Schritte."},"ctaTitleSrOnly":"Loslegen","ctaText":"Bereit zum Ausprobieren? Melde dich an — oder lies zuerst die häufigen Fragen. Wir freuen uns über dein Feedback zur ersten Version.","cta":{"titleSrOnly":"Loslegen","text":"Bereit zum Ausprobieren? Melde dich an — oder lies zuerst die häufigen Fragen. Wir freuen uns über dein Feedback zur ersten Version."}},"en":{"kicker":"Inventory management","heroTitle":"Materials under control, team in view","heroSubtitle":"eMatChef helps with storage, lending and overview – for rentals and teams that plan ahead.","primaryCta":"Log in","secondaryCta":"FAQ","secondaryCtaPath":"\/faq","introTitle":"Organise digitally with ease","introParagraph1":"Looking for a clear digital solution for materials, storage and lending?","introParagraph2":"Runs in the browser with role-based access per organisation.","featuresTitle":"What eMatChef offers","features":{"title":"What eMatChef offers","items":[{"icon":"mdi-warehouse","title":"All in one place","text":"Materials, locations, quantities and movements."}]},"intro":{"title":"Organise digitally with ease","paragraph1":"Looking for a clear digital solution for materials, storage and lending?","paragraph2":"Runs in the browser with role-based access per organisation."},"ctaTitleSrOnly":"Get started","ctaText":"Ready? Log in and work with your department.","cta":{"titleSrOnly":"Get started","text":"Ready? Log in and work with your department."}},"fr":{"kicker":"Gestion du matériel","heroTitle":"Matériel sous contrôle, équipe en vue","heroSubtitle":"eMatChef aide pour le stockage, les prêts et la vue d’ensemble.","primaryCta":"Connexion","secondaryCta":"FAQ","secondaryCtaPath":"\/faq","introTitle":"Organiser simplement en numérique","introParagraph1":"Vous cherchez une solution claire pour le matériel et les prêts ?","introParagraph2":"Fonctionne dans le navigateur avec des droits par organisation.","featuresTitle":"Ce que eMatChef propose","features":{"title":"Ce que eMatChef propose","items":[{"icon":"mdi-warehouse","title":"Tout au même endroit","text":"Matériel, emplacements et mouvements."}]},"intro":{"title":"Organiser simplement en numérique","paragraph1":"Vous cherchez une solution claire pour le matériel et les prêts ?","paragraph2":"Fonctionne dans le navigateur avec des droits par organisation."},"ctaTitleSrOnly":"Commencer","ctaText":"Prêt ? Connectez-vous et travaillez avec votre département.","cta":{"titleSrOnly":"Commencer","text":"Prêt ? Connectez-vous et travaillez avec votre département."}}}}', '2026-10-26 12:02:43', NULL)
SQL);
        // Ergänzungen Task E1 (Grossanlass, Entscheid PO 2026-10-27): Konfiguration, Organisator am Wunsch, Rollenchef, Archivierung
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD archived_by_user_id VARCHAR(25) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD archived_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD archive_reason TEXT DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department ADD CONSTRAINT FK_CD1DE18AACEC367 FOREIGN KEY (archived_by_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_CD1DE18AACEC367 ON department (archived_by_user_id)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE membership ADD is_role_chief BOOLEAN DEFAULT false NOT NULL
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_membership_role_chief ON membership (department_id, role) WHERE (is_role_chief = true)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD procurement_approver_user_id VARCHAR(25) DEFAULT NULL
SQL);
        // Shop-Angaben am Anlass (Chat B): nach dem CREATE der Konfiguration
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD shop_name VARCHAR(120) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD shop_opens_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD shop_closes_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD workshop_place_id VARCHAR(25) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD material_logistics_separate BOOLEAN DEFAULT false NOT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_staffing_need ADD desk_shift BOOLEAN DEFAULT false NOT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD procurement_approval_limit NUMERIC(12, 2) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D4947C4BD9E53 FOREIGN KEY (procurement_approver_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_config ADD CONSTRAINT FK_552D49478E3768CC FOREIGN KEY (workshop_place_id) REFERENCES department_grossanlass_place (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_552D4947C4BD9E53 ON department_grossanlass_config (procurement_approver_user_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_552D49478E3768CC ON department_grossanlass_config (workshop_place_id)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD organizer_group_id VARCHAR(25) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD organizer_user_id VARCHAR(25) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F11CA592E4 FOREIGN KEY (organizer_group_id) REFERENCES "group" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_wish_line ADD CONSTRAINT FK_AE9A56F1EE5F645C FOREIGN KEY (organizer_user_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AE9A56F11CA592E4 ON activity_grossanlass_wish_line (organizer_group_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_AE9A56F1EE5F645C ON activity_grossanlass_wish_line (organizer_user_id)
SQL);
        // Ergänzung Karte (Entscheid PO 2026-10-26): Kartenobjekt mit Form, Verknüpfung zu Aufgaben, Plan-Einpassung; map_x/map_y entfallen
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_place_task (place_id VARCHAR(25) NOT NULL, task_id VARCHAR(25) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL, PRIMARY KEY(place_id, task_id))
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX IDX_8842FA63DA6A219 ON department_grossanlass_place_task (place_id)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_place_task_task ON department_grossanlass_place_task (task_id)
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place_task ADD CONSTRAINT FK_8842FA63DA6A219 FOREIGN KEY (place_id) REFERENCES department_grossanlass_place (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place_task ADD CONSTRAINT FK_8842FA638DB60186 FOREIGN KEY (task_id) REFERENCES department_grossanlass_task (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_map ADD corners JSON DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_map ADD control_points JSON DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place ADD shape VARCHAR(8) DEFAULT 'point' NOT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place DROP map_x
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place DROP map_y
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE department_grossanlass_place RENAME COLUMN polygon TO geometry
SQL);
        // Organisator an der Beschaffungsposition (A7): Ressort oder Bereich, optional eine Person
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD organizer_group_id VARCHAR(25) DEFAULT NULL
SQL);
        $this->addSql(<<<'SQL'
ALTER TABLE activity_grossanlass_procurement_line ADD organizer_user_id VARCHAR(25) DEFAULT NULL
SQL);
        // Abgelegte Fassungen der PDF-Berichte des Grossanlasses (Versionen)
        $this->addSql(<<<'SQL'
CREATE TABLE department_grossanlass_report_file (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, series VARCHAR(64) NOT NULL, kind VARCHAR(24) NOT NULL, scope VARCHAR(16) NOT NULL, group_id VARCHAR(25) DEFAULT NULL, version INT NOT NULL, filename VARCHAR(255) NOT NULL, original_filename VARCHAR(255) NOT NULL, bytes INT NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))
SQL);
        $this->addSql(<<<'SQL'
CREATE UNIQUE INDEX uniq_ga_report_version ON department_grossanlass_report_file (department_id, series, version)
SQL);
        $this->addSql(<<<'SQL'
CREATE INDEX idx_ga_report_dept ON department_grossanlass_report_file (department_id, series)
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Ausgangsschema; Rückbau nur über Neuaufbau der Datenbank.');
    }
}
