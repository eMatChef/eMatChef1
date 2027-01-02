<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

/**
 * Reine Rollen-Matrix für Grossanlass (ohne DB). membership.role (`ga-*`) → Checks §4.
 */
final class GrossanlassAccessRoles
{
    /**
     * `ga-mw` → `mw`: Kurzform ohne Bereichspräfix für die Regeln unten. Kürzel anderer Bereiche (`dep-*`) bleiben
     * unverändert und treffen keine GA-Regel. Mehrfaches Aufrufen ändert nichts.
     */
    public static function normalize(string $role): string
    {
        $value = strtolower(trim($role));

        return str_starts_with($value, 'ga-') ? substr($value, 3) : $value;
    }

    /**
     * @param list<string> $allowed
     */
    public static function isOneOf(string $role, array $allowed): bool
    {
        return in_array(self::normalize($role), $allowed, true);
    }

    /** Ersteinrichtung bearbeiten (Stammdaten, Ressorts, Mitglieder): MW, Co-MW und OK-Leitung. */
    public static function canSetup(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'dc']);
    }

    /** Ersteinrichtung freigeben: MW und OK-Leitung, nicht der Co-MW. */
    public static function canReleaseSetup(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'dc']);
    }

    /**
     * Helferpool: Zuteilungen und Ausnahmen (Override) verwalten.
     * GA-HV/GA-SUBHV immer; GA-MW und GA-OK (Rolle `dc`, OK-Leitung) standardmässig, je per GA-Einstellung abschaltbar.
     */
    public static function canManageStaffing(string $role, bool $mwAllowed = true, bool $okAllowed = true): bool
    {
        $role = self::normalize($role);

        return match ($role) {
            'hv', 'subhv' => true,
            'mw' => $mwAllowed,
            'dc' => $okAllowed,
            default => false,
        };
    }

    /** Personalbedarf und Deckung lesen (ohne Helfernamen): GA-HV/GA-SUBHV, die GA-Leitung und die Logistik (Schichten). */
    public static function canSeeStaffingOverview(string $role): bool
    {
        return self::isOneOf($role, ['hv', 'subhv', 'mw', 'cmw', 'dc', 'lw', 'clw']);
    }

    public static function canWorkMailbox(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'komm', 'spon']);
    }

    /** Überblick über alle Firmenkontakte (lesen): Postfach-Rollen und die OK-Leitung. */
    public static function canSeeCompanyContacts(string $role): bool
    {
        return self::canWorkMailbox($role) || self::isOneOf($role, ['dc']);
    }

    public static function canTakeInquiry(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw']);
    }

    public static function canCreateMailDrafts(string $role): bool
    {
        return self::isOneOf($role, ['mw']);
    }

    public static function canSendMail(string $role): bool
    {
        return self::isOneOf($role, ['mw']);
    }

    /** Jede Person im Anlass darf ihr eigenes Postfach freiwillig verbinden. */
    public static function canConnectGmail(string $role): bool
    {
        return self::normalize($role) !== '';
    }

    /**
     * Einsatz freigeben. Sind Material und Logistik getrennte Ressorts, gibt Fahrzeug-Einsätze nur die Logistik
     * (`lw`/`clw`) und Material-Einsätze nur der Materialwart (`mw`/`cmw`) frei; bei einem gemeinsamen Ressort alle vier.
     */
    public static function canApproveEinsatz(string $role, bool $vehicle = false, bool $separate = false): bool
    {
        $logistics = ['lw', 'clw'];
        $material = ['mw', 'cmw'];

        return self::isOneOf($role, !$separate ? [...$logistics, ...$material] : ($vehicle ? $logistics : $material));
    }

    /** Einsatz ohne Freigabe einreichen: wer ihn selbst freigeben dürfte, sowie die OK-Leitung. */
    public static function submitsEinsatzDirectly(string $role, bool $vehicle = false, bool $separate = false): bool
    {
        return self::normalize($role) === 'dc' || self::canApproveEinsatz($role, $vehicle, $separate);
    }

    /**
     * Fahrt freigeben: Logistik (`lw`/`clw`). Führen Material und Logistik ein Ressort, geben auch `mw`/`cmw` frei
     * (Stammdaten: `material_logistics_separate`).
     */
    public static function canReleaseTrip(string $role, bool $logisticsSeparate = false): bool
    {
        return self::isOneOf($role, $logisticsSeparate ? ['lw', 'clw'] : ['lw', 'clw', 'mw', 'cmw']);
    }

    public static function canManageProcurement(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw']);
    }

    public static function canSeeAnlassOverview(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'dc', 'lw', 'clw']);
    }

    /** Materialübersicht, Planung und Material: Anlass-Überblick sowie die Bereichsleitung. */
    public static function canSeeMaterialUebersicht(string $role): bool
    {
        return self::canSeeAnlassOverview($role) || self::isBereichsleitung($role);
    }

    /** Ressorts/Bauprojekte und Mitglieder anlassweit — nicht Planung/Postfach. */
    public static function canManageStruktur(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'dc']);
    }

    /** Standard-Mailtexte lesen: Postfach oder OK-Überblick. */
    public static function canSeeMailSettings(string $role): bool
    {
        return self::canWorkMailbox($role) || self::isOneOf($role, ['mw', 'cmw', 'dc']);
    }

    public static function canOperateAusgabe(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw']);
    }

    /** Benutzerkarten bearbeiten und drucken (Ausweis prüfen zusätzlich `canSeeDriveDetails`); zusätzlich, wer gerade Schicht im Materialbüro hat (siehe `GrossanlassAccessService`). */
    public static function canVerifyDriveCard(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'lw', 'clw', 'dc', 'hv', 'subhv']);
    }

    /** Angaben zum Führerausweis anderer Personen sehen und prüfen (Klassen, Nachweis): MW, CMW, Logistik und OK-Leitung (Entscheid PO, 2027-01-02). */
    public static function canSeeDriveDetails(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'lw', 'clw', 'dc']);
    }

    /** Eine Schicht im Materialbüro festlegen (Personalbedarf als Schicht markieren). */
    public static function canManageDeskShift(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'lw', 'clw']);
    }

    /** Abschluss und Archivierung ansehen (Prüfliste, Berichte). Freigeben regelt `GrossanlassClosureService::approvalRole`. */
    public static function canSeeClosure(string $role): bool
    {
        return self::isOneOf($role, ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv']);
    }

    /** Mitglied, Benutzer und Helfer ohne Leitungsrolle: sehen «Meine Einsätze». */
    public static function isHelper(string $role): bool
    {
        return self::isOneOf($role, ['u', 'b', 'h']);
    }

    /** Bereichsleitung: Systemrolle `bl`, nicht der Leader-Stern. */
    public static function isBereichsleitung(string $role): bool
    {
        return self::normalize($role) === 'bl';
    }

}
