<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Etiketten auf Vorrat: Code-Blöcke und Public Codes ohne Ziel (Status «reserved»), knowledge/02_core/02_Public-Codes-und-QR.md. Bestehende Codes bleiben unverändert. */
final class Version20261229210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'public_code_block und reservierte Public Codes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE public_code_block (id VARCHAR(25) NOT NULL, department_id VARCHAR(25) NOT NULL, label VARCHAR(120) NOT NULL, quantity INT NOT NULL, created_by_user_id VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, released_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX idx_public_code_block_department ON public_code_block (department_id)');
        $this->addSql('ALTER TABLE public_code ALTER entity_type DROP NOT NULL, ALTER entity_id DROP NOT NULL, ADD block_id VARCHAR(25) DEFAULT NULL, ADD reserved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD assigned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD assigned_by_user_id VARCHAR(25) DEFAULT NULL');
        $this->addSql('ALTER TABLE public_code ADD CONSTRAINT FK_C487249E9ED820C FOREIGN KEY (block_id) REFERENCES public_code_block (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX IDX_C487249E9ED820C ON public_code (block_id)');
        $this->addSql("ALTER TABLE public_code ADD CONSTRAINT chk_public_code_reserved_no_target CHECK (status <> 'reserved' OR (entity_type IS NULL AND entity_id IS NULL))");
        $this->addSql("ALTER TABLE public_code ADD CONSTRAINT chk_public_code_active_target CHECK (status <> 'active' OR (entity_type IS NOT NULL AND entity_id IS NOT NULL))");
    }

    /** Bricht ab (NOT NULL), solange Codes ohne Ziel bestehen: gedruckte Etiketten werden nie gelöscht. */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public_code ALTER entity_type SET NOT NULL, ALTER entity_id SET NOT NULL');
        $this->addSql('ALTER TABLE public_code DROP CONSTRAINT chk_public_code_reserved_no_target, DROP CONSTRAINT chk_public_code_active_target, DROP CONSTRAINT FK_C487249E9ED820C');
        $this->addSql('DROP INDEX IDX_C487249E9ED820C');
        $this->addSql('ALTER TABLE public_code DROP block_id, DROP reserved_at, DROP assigned_at, DROP assigned_by_user_id');
        $this->addSql('DROP TABLE public_code_block');
    }
}
