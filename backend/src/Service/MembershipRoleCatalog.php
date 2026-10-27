<?php

namespace App\Service;

use App\Entity\Department;
use App\Exception\InvalidMembershipRoleException;

/**
 * Erlaubte membership.role-Werte und Vergabe-Rang (streng niedriger = vergeben).
 * Pfadi und Grossanlass teilen nicht dieselbe Liste (kein L1–L3 im GA; CMW/Komm/Spon/LW/CLW nur dort).
 */
final class MembershipRoleCatalog
{
    /** @var list<string> */
    public const PFADI = ['mw', 'dc', 'l1', 'l2', 'l3', 'u'];

    /** @var list<string> */
    public const GROSSANLASS = ['mw', 'cmw', 'dc', 'bl', 'hv', 'subhv', 'komm', 'spon', 'lw', 'clw', 'u', 'h'];

    /** @var list<string> */
    public const ALL = ['mw', 'cmw', 'dc', 'bl', 'hv', 'subhv', 'komm', 'spon', 'lw', 'clw', 'l1', 'l2', 'l3', 'u', 'h'];

    /** @var array<string, int> */
    private const PFADI_RANK = [
        'mw' => 0,
        'dc' => 1,
        'l1' => 2,
        'l2' => 3,
        'l3' => 4,
        'u' => 5,
    ];

    /** @var array<string, int> komm ≈ spon */
    private const GROSSANLASS_RANK = [
        'mw' => 0,
        'cmw' => 1,
        'dc' => 2,
        'bl' => 3,
        'hv' => 4,
        'subhv' => 4,
        'komm' => 4,
        'spon' => 4,
        'lw' => 4,
        'clw' => 4,
        'u' => 5,
        'h' => 6,
    ];

    /**
     * @return list<string>
     */
    public static function allowedFor(?Department $department): array
    {
        if ($department instanceof Department && $department->isGrossanlass()) {
            return self::GROSSANLASS;
        }

        return self::PFADI;
    }

    public static function isAllowed(?Department $department, string $role): bool
    {
        return in_array($role, self::allowedFor($department), true);
    }

    /** @deprecated alte Kürzel; Task 6 stellt die Aufrufer auf {@see self::canAssign()} um und entfernt sie. */
    public static function canAssignLegacy(string $actorRole, string $targetRole, bool $grossanlass): bool
    {
        $ranks = $grossanlass ? self::GROSSANLASS_RANK : self::PFADI_RANK;
        if (!isset($ranks[$actorRole], $ranks[$targetRole])) {
            return false;
        }

        if ($grossanlass && in_array($actorRole, ['mw', 'cmw', 'dc'], true)) {
            if ($targetRole === 'mw') {
                return false;
            }

            return in_array($targetRole, ['cmw', 'dc', 'bl', 'hv', 'subhv', 'komm', 'spon', 'lw', 'clw', 'u', 'h'], true);
        }

        if ($grossanlass && $actorRole === 'bl') {
            return false;
        }

        return $ranks[$targetRole] > $ranks[$actorRole];
    }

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
