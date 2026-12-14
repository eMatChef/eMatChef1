<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Favoriten Verein ↔ Firma (supplier_favorite) und Firmen-Einstellung «nur Aufträge von Favoriten»';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE supplier_favorite (department_id VARCHAR(25) NOT NULL, supplier_company_id VARCHAR(25) NOT NULL, owner_side VARCHAR(20) NOT NULL, created_by VARCHAR(25) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(department_id, supplier_company_id, owner_side))');
        $this->addSql('CREATE INDEX IDX_E54CE658AE80F5DF ON supplier_favorite (department_id)');
        $this->addSql('CREATE INDEX IDX_E54CE658F66AD73F ON supplier_favorite (supplier_company_id)');
        $this->addSql('CREATE INDEX IDX_E54CE658DE12AB56 ON supplier_favorite (created_by)');
        $this->addSql("COMMENT ON COLUMN supplier_favorite.created_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql('ALTER TABLE supplier_favorite ADD CONSTRAINT FK_SUPPLIER_FAVORITE_DEPARTMENT FOREIGN KEY (department_id) REFERENCES department (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE supplier_favorite ADD CONSTRAINT FK_SUPPLIER_FAVORITE_COMPANY FOREIGN KEY (supplier_company_id) REFERENCES supplier_company (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE supplier_favorite ADD CONSTRAINT FK_SUPPLIER_FAVORITE_CREATED_BY FOREIGN KEY (created_by) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE supplier_company ADD only_favorite_orders BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE supplier_company DROP only_favorite_orders');
        $this->addSql('DROP TABLE supplier_favorite');
    }
}
