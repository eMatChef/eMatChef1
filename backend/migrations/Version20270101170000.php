<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Entity\PublicCode;
use App\Service\Public\PublicCodeFormat;
use App\Util\IdGenerator;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Bestehende Chargen des Grossanlasses erhalten ihren öffentlichen QR-Code; neue bekommen ihn beim Anlegen (knowledge/02_core/02_Public-Codes-und-QR.md). */
final class Version20270101170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'public_code für bestehende GA-Chargen';
    }

    public function up(Schema $schema): void
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT c.material_batch_id, c.department_id FROM department_grossanlass_commitment c
             WHERE c.material_batch_id IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM public_code p WHERE p.entity_type = 'batch' AND p.entity_id = c.material_batch_id AND p.status = 'active')",
        );
        $this->write(sprintf('%d GA-Chargen ohne QR-Code.', count($rows)));
        foreach ($rows as $row) {
            $this->addSql(
                "INSERT INTO public_code (id, entity_type, entity_id, department_id, public_code, is_public, status, version, created_at, scan_count, label_origin) VALUES (?, 'batch', ?, ?, ?, true, 'active', 1, now(), 0, 'none')",
                [IdGenerator::forEntity(new PublicCode()), $row['material_batch_id'], $row['department_id'], PublicCodeFormat::generate()],
            );
        }
    }

    /** Codes bleiben: gedruckte Etiketten werden nie gelöscht. */
    public function down(Schema $schema): void
    {
    }
}
