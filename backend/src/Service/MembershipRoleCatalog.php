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
        'ga-bl', 'ga-hv', 'ga-subhv', 'ga-u', 'ga-b', 'ga-h',
    ];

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
     * Rolle aus einer API-Eingabe: eine Kurzform ohne Präfix (`mw`) wird mit dem Präfix des Department-Typs ergänzt,
     * eine qualifizierte Rolle bleibt unverändert. Gespeichert wird immer die qualifizierte Rolle.
     */
    public static function qualify(?Department $department, string $role): string
    {
        $role = strtolower(trim($role));
        if ($role === '' || str_starts_with($role, 'dep-') || str_starts_with($role, 'ga-')) {
            return $role;
        }

        return ($department instanceof Department && $department->isGrossanlass() ? 'ga-' : 'dep-') . $role;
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
     * @param int $otherHolders Anzahl weiterer Inhaber derselben Rolle im Grossanlass
     */
    public static function canRemoveHolder(string $role, int $otherHolders, bool $actorIsAdmin): bool
    {
        return $actorIsAdmin || $otherHolders > 0 || !in_array($role, self::LOCKOUT_PROTECTED, true);
    }
}
