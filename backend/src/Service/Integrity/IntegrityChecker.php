<?php

declare(strict_types=1);

namespace App\Service\Integrity;

use App\Service\Admin\AdminCapabilityRegistry;
use App\Service\MembershipRoleCatalog;
use App\Service\Public\PublicCodeFormat;
use App\Util\Id\IdRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Nur lesende Prüfung des Datenbestands nach dem Neuaufbau (knowledge/06_development/02, Task 10).
 */
final class IntegrityChecker
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<string> Verstösse, leer wenn der Bestand stimmt */
    public function check(): array
    {
        $conn = $this->em->getConnection();

        return [...$this->roles($conn), ...$this->adminRoles($conn), ...$this->ids(), ...$this->publicCodes($conn), ...$this->gaCodeColumns($conn), ...$this->stock($conn)];
    }

    /** @return list<string> */
    private function roles(Connection $conn): array
    {
        $rows = $conn->fetchAllAssociative(
            "SELECT m.user_id || '/' || m.department_id AS id, m.role, d.is_grossanlass FROM membership m JOIN department d ON d.id = m.department_id",
        );
        $out = [];
        foreach ($rows as $r) {
            if (!in_array($r['role'], MembershipRoleCatalog::rolesFor((bool) $r['is_grossanlass']), true)) {
                $out[] = sprintf('Membership %s (Benutzer/Department): Rolle «%s» passt nicht zum Department-Typ (%s).', $r['id'], $r['role'], $r['is_grossanlass'] ? 'GA' : 'normal');
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function adminRoles(Connection $conn): array
    {
        $out = [];
        foreach ($conn->fetchAllAssociative('SELECT id, roles FROM profile') as $r) {
            $admin = array_intersect(json_decode((string) $r['roles'], true) ?: [], AdminCapabilityRegistry::ADMIN_PROFILE_ROLES);
            if (count($admin) > 1) {
                $out[] = sprintf('Profil %s: mehrere Adminrollen (%s).', $r['id'], implode(', ', $admin));
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function ids(): array
    {
        $conn = $this->em->getConnection();
        $out = [];
        foreach (IdRegistry::all() as $class => [$prefix, $yearRule]) {
            $meta = $this->em->getClassMetadata($class);
            $idColumn = trim($meta->getSingleIdentifierColumnName(), '`"');
            $table = trim($meta->getTableName(), '`"');
            $pattern = $yearRule === IdRegistry::NONE
                ? sprintf('^%s[0-9a-hjkmnp-tv-z]{17}$', $prefix)
                : sprintf('^%s[0-9]{4}[0-9a-hjkmnp-tv-z]{13}$', $prefix);
            $bad = (int) $conn->fetchOne(
                sprintf('SELECT COUNT(*) FROM "%s" WHERE "%s" !~ :p', $table, $idColumn),
                ['p' => $pattern],
            );
            if ($bad > 0) {
                $out[] = sprintf('%s: %d ID(s) passen nicht zum Register (%s).', $table, $bad, $prefix);
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function publicCodes(Connection $conn): array
    {
        $out = [];
        foreach ($conn->fetchFirstColumn('SELECT public_code FROM public_code') as $code) {
            if (!PublicCodeFormat::isValid((string) $code)) {
                $out[] = sprintf('public_code: «%s» hat kein gültiges Prüfzeichen.', $code);
            }
        }

        return $out;
    }

    /** @return list<string> Menge der Charge (Zwischenspeicher) gegen die Summe ihrer Buchungen */
    private function stock(Connection $conn): array
    {
        $rows = $conn->fetchAllAssociative(
            'SELECT b.id, b.qty, COALESCE(SUM(v.qty), 0) AS booked FROM material_batch b LEFT JOIN material_movement v ON v.material_batch_id = b.id
             GROUP BY b.id, b.qty HAVING b.qty <> COALESCE(SUM(v.qty), 0) ORDER BY b.id',
        );

        return array_map(static fn (array $r): string => sprintf('Charge %s: Menge %d, Buchungen ergeben %d.', $r['id'], $r['qty'], $r['booked']), $rows);
    }

    /** @return list<string> GA-Tabellen dürfen keine eigenen QR-Code-Spalten haben; die zentrale Tabelle ist `public_code`. */
    private function gaCodeColumns(Connection $conn): array
    {
        $rows = $conn->fetchFirstColumn(
            "SELECT table_name || '.' || column_name FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name LIKE '%grossanlass%' AND column_name ~ '(qr|public)_?code'",
        );

        return array_map(static fn (string $c): string => sprintf('GA-Tabelle mit eigener Code-Spalte: %s.', $c), $rows);
    }
}
