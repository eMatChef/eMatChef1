<?php

namespace App\Service;

use App\Entity\Department;
use App\Exception\InvalidMembershipRoleException;

/**
 * Erlaubte membership.role-Werte je Bereich (`dep-*` im normalen Department, `ga-*` im Grossanlass) und Vergaberegeln.
 */
final class MembershipRoleCatalog
{
    /** Zielkatalog (Entscheid PO, 2026-10-25): Präfix `dep-` bzw. `ga-`. */
    public const DEPARTMENT_ROLES = ['dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3', 'dep-u'];

    public const GA_ROLES = [
        'ga-mw', 'ga-cmw', 'ga-dc', 'ga-komm', 'ga-spon', 'ga-lw', 'ga-clw',
        'ga-bl', 'ga-hv', 'ga-subhv', 'ga-u', 'ga-b', 'ga-h', 'ga-archiveviewer',
    ];

    /** Leserolle für den abgeschlossenen Anlass; ohne Schreibrechte. */
    public const ARCHIVE_VIEWER = 'ga-archiveviewer';

    /** Rollen, deren letzter Inhaber im GA nicht durch GA-Rollen entfernt oder herabgestuft werden darf. */
    private const LOCKOUT_PROTECTED = ['ga-mw', 'ga-dc'];

    /** Rang der Department-Rollen: nur Rollen mit höherem Rang werden vergeben. */
    private const DEPARTMENT_ASSIGN_RANK = [
        'dep-mw' => 0, 'dep-dc' => 1, 'dep-l1' => 2, 'dep-l2' => 3, 'dep-l3' => 4, 'dep-u' => 5,
    ];

    /**
     * @return list<string>
     */
    public static function rolesFor(bool $grossanlass): array
    {
        return $grossanlass ? self::GA_ROLES : self::DEPARTMENT_ROLES;
    }

    public static function defaultRole(Department $department): string
    {
        return $department->isGrossanlass() ? 'ga-u' : 'dep-u';
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::DEPARTMENT_ROLES, ...self::GA_ROLES];
    }

    /**
     * Rolle aus einer API-Eingabe (Entscheid PO, 2026-10-27: nur qualifizierte Codes, keine Kurzform): bereinigt nur
     * Leerraum und Schreibweise; ob die Rolle zum Department-Typ passt, prüft {@see isAllowed()}.
     */
    public static function normalizeInput(string $role): string
    {
        return strtolower(trim($role));
    }

    public static function isAllowed(?Department $department, string $role): bool
    {
        return in_array($role, self::rolesFor($department instanceof Department && $department->isGrossanlass()), true);
    }

    public static function assertAllowed(Department $department, string $role): void
    {
        if (!in_array($role, self::rolesFor($department->isGrossanlass()), true)) {
            throw new InvalidMembershipRoleException(sprintf('Rolle "%s" ist in diesem Department-Typ nicht erlaubt.', $role));
        }
    }

    /**
     * Admin im Scope und Superadmin dürfen immer vergeben und sind hier nicht abgebildet.
     * `ga-bl` darf nur im eigenen Ressort-Zweig vergeben; den Zweig prüft der Aufrufer.
     */
    public static function canAssign(string $actorRole, string $targetRole, bool $grossanlass): bool
    {
        $roles = self::rolesFor($grossanlass);
        if (!in_array($actorRole, $roles, true) || !in_array($targetRole, $roles, true)) {
            return false;
        }
        if (!$grossanlass) {
            return self::DEPARTMENT_ASSIGN_RANK[$targetRole] > self::DEPARTMENT_ASSIGN_RANK[$actorRole];
        }

        // Archiv-Leser (nur lesen, Entscheid PO, 2026-10-27) vergeben ga-mw bis ga-bl sowie ga-hv und ga-subhv.
        if ($targetRole === self::ARCHIVE_VIEWER) {
            return in_array($actorRole, ['ga-mw', 'ga-cmw', 'ga-dc', 'ga-komm', 'ga-spon', 'ga-lw', 'ga-clw', 'ga-bl', 'ga-hv', 'ga-subhv'], true);
        }

        return match ($actorRole) {
            'ga-mw', 'ga-dc' => true,
            'ga-cmw' => !in_array($targetRole, ['ga-mw', 'ga-dc'], true),
            'ga-bl' => in_array($targetRole, ['ga-u', 'ga-b'], true),
            'ga-hv', 'ga-subhv' => $targetRole === 'ga-h',
            default => false,
        };
    }

    /**
     * Aussperrschutz: Der letzte `ga-mw` und der letzte `ga-dc` bleiben für GA-Rollen unantastbar.
     *
     * Der Rollenchef (Funktion je GA-Rolle, Entscheid PO, 2026-10-27) ist ebenfalls geschützt: Zuerst wird ein anderer Rollenchef.
     *
     * @param int $otherHolders Anzahl weiterer Inhaber derselben Rolle im Grossanlass
     */
    public static function canRemoveHolder(string $role, int $otherHolders, bool $actorIsAdmin, bool $isRoleChief = false): bool
    {
        if ($isRoleChief) {
            return $actorIsAdmin;
        }

        return $actorIsAdmin || $otherHolders > 0 || !in_array($role, self::LOCKOUT_PROTECTED, true);
    }
}
