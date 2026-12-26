<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Rollenchef (A3): Bisher hat kein Schreibweg `membership.is_role_chief` gesetzt. Ab jetzt setzt
 * `MembershipRoleChiefSubscriber` das Feld für die erste Person in `ga-mw`, `ga-dc` und `ga-lw`. Für bestehende
 * Grossanlässe wird das Feld nur dort nachgetragen, wo die Rolle genau einen Inhaber hat; bei mehreren Inhabern ist
 * nicht bekannt, wer der erste war, das entscheidet ein Admin.
 */
final class Version20261218080000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rollenchef für ga-mw, ga-dc und ga-lw nachtragen, wo die Rolle genau einen Inhaber hat';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "UPDATE membership m SET is_role_chief = true
             WHERE m.role IN ('ga-mw', 'ga-dc', 'ga-lw')
               AND NOT EXISTS (SELECT 1 FROM membership c WHERE c.department_id = m.department_id AND c.role = m.role AND c.is_role_chief = true)
               AND (SELECT COUNT(*) FROM membership o WHERE o.department_id = m.department_id AND o.role = m.role) = 1"
        );
    }

    public function down(Schema $schema): void
    {
        // Nicht umkehrbar: vorher gab es keinen Rollenchef, danach lässt sich der nachgetragene nicht vom neu gesetzten unterscheiden.
    }
}
