<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Zusage des Grossanlasses verweist auf ihre Charge im gemeinsamen Materialmodell (knowledge/02_core/07_Material-Bestand-und-Chargen.md). */
final class Version20261228080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'department_grossanlass_commitment: material_batch_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE department_grossanlass_commitment ADD material_batch_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_ga_commitment_batch ON department_grossanlass_commitment (material_batch_id)');
        $this->addSql('ALTER TABLE department_grossanlass_commitment ADD CONSTRAINT fk_ga_commitment_batch FOREIGN KEY (material_batch_id) REFERENCES material_batch (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE department_grossanlass_commitment DROP CONSTRAINT fk_ga_commitment_batch');
        $this->addSql('DROP INDEX uniq_ga_commitment_batch');
        $this->addSql('ALTER TABLE department_grossanlass_commitment DROP material_batch_id');
    }
}
