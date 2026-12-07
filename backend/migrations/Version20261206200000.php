<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261206200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MiData-Beitritt nach Rolle: Admin-Anfrage mit Nachweis, MiData-bestätigte Join-Anfragen, Vormerkungen';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE midata_department_onboarding ADD structure_snapshot JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE admin_join_request ADD midata_onboarding_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE admin_join_request ADD CONSTRAINT FK_90734612964A189A FOREIGN KEY (midata_onboarding_id) REFERENCES midata_department_onboarding (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_90734612964A189A ON admin_join_request (midata_onboarding_id)');
        $this->addSql('ALTER TABLE join_request ADD midata_verified BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE midata_membership_candidate ADD reserved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE midata_membership_candidate DROP reserved_at');
        $this->addSql('ALTER TABLE join_request DROP midata_verified');
        $this->addSql('ALTER TABLE admin_join_request DROP CONSTRAINT FK_90734612964A189A');
        $this->addSql('DROP INDEX IDX_90734612964A189A');
        $this->addSql('ALTER TABLE admin_join_request DROP midata_onboarding_id');
        $this->addSql('ALTER TABLE midata_department_onboarding DROP structure_snapshot');
    }
}
