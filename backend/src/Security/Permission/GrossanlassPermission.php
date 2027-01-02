<?php

declare(strict_types=1);

namespace App\Security\Permission;

use App\Service\Grossanlass\GrossanlassAccessRoles;

/**
 * Berechtigungsschlüssel `ga.*` für die statischen Grossanlass-Regeln. Wer sie hat, entscheidet allein
 * {@see GrossanlassAccessRoles} (keine zweite Rollenliste). Kontextabhängige Teile (Ressort-Zweig, can_procure,
 * GA-Einstellungen wie staffing_mw_allowed oder material_logistics_separate) bildet der Schlüssel nicht ab: es gelten die
 * Default-Parameter. Die Schlüssel steuern Anzeige und Menü; die Prüfung je Anfrage bleibt in `GrossanlassAccessService`.
 */
final class GrossanlassPermission
{
    public const SETUP_MANAGE = 'ga.setup.manage';
    public const SETUP_RELEASE = 'ga.setup.release';
    public const STAFFING_MANAGE = 'ga.staffing.manage';
    public const STAFFING_VIEW = 'ga.staffing.view';
    public const MAILBOX_WORK = 'ga.mailbox.work';
    public const COMPANY_CONTACTS_VIEW = 'ga.company_contacts.view';
    public const INQUIRY_TAKE = 'ga.inquiry.take';
    public const MAIL_DRAFT = 'ga.mail.draft';
    public const MAIL_SEND = 'ga.mail.send';
    public const GMAIL_CONNECT = 'ga.gmail.connect';
    public const EINSATZ_APPROVE = 'ga.einsatz.approve';
    public const PROCUREMENT_MANAGE = 'ga.procurement.manage';
    public const OVERVIEW_VIEW = 'ga.overview.view';
    public const MATERIAL_VIEW = 'ga.material.view';
    public const STRUKTUR_MANAGE = 'ga.struktur.manage';
    public const MAIL_SETTINGS_VIEW = 'ga.mail_settings.view';
    public const AUSGABE_OPERATE = 'ga.ausgabe.operate';
    public const DRIVE_CARD_VERIFY = 'ga.drive_card.verify';
    public const DRIVE_DETAILS_VIEW = 'ga.drive_details.view';
    public const DESK_SHIFT_MANAGE = 'ga.desk_shift.manage';
    public const TRIP_RELEASE = 'ga.trip.release';
    public const CLOSURE_VIEW = 'ga.closure.view';
    public const OWN_ASSIGNMENTS_VIEW = 'ga.own_assignments.view';
    /**
     * Kontextabhängig, nicht aus der Rolle: mindestens eine Ressort-Mitgliedschaft mit `can_procure` im GA (Beschaffung im
     * eigenen Zweig, `GrossanlassAccessService::resolveProcurementGroupScope`). Vergibt `DepartmentPermissionChecker`.
     */
    public const PROCUREMENT_DELEGATE = 'ga.procurement.delegate';

    /**
     * @return array<string, \Closure(string): bool>
     */
    private static function rules(): array
    {
        return [
            self::SETUP_MANAGE => GrossanlassAccessRoles::canSetup(...),
            self::SETUP_RELEASE => GrossanlassAccessRoles::canReleaseSetup(...),
            self::STAFFING_MANAGE => GrossanlassAccessRoles::canManageStaffing(...),
            self::STAFFING_VIEW => GrossanlassAccessRoles::canSeeStaffingOverview(...),
            self::MAILBOX_WORK => GrossanlassAccessRoles::canWorkMailbox(...),
            self::COMPANY_CONTACTS_VIEW => GrossanlassAccessRoles::canSeeCompanyContacts(...),
            self::INQUIRY_TAKE => GrossanlassAccessRoles::canTakeInquiry(...),
            self::MAIL_DRAFT => GrossanlassAccessRoles::canCreateMailDrafts(...),
            self::MAIL_SEND => GrossanlassAccessRoles::canSendMail(...),
            self::GMAIL_CONNECT => GrossanlassAccessRoles::canConnectGmail(...),
            self::EINSATZ_APPROVE => GrossanlassAccessRoles::canApproveEinsatz(...),
            self::PROCUREMENT_MANAGE => GrossanlassAccessRoles::canManageProcurement(...),
            self::OVERVIEW_VIEW => GrossanlassAccessRoles::canSeeAnlassOverview(...),
            self::MATERIAL_VIEW => GrossanlassAccessRoles::canSeeMaterialUebersicht(...),
            self::STRUKTUR_MANAGE => GrossanlassAccessRoles::canManageStruktur(...),
            self::MAIL_SETTINGS_VIEW => GrossanlassAccessRoles::canSeeMailSettings(...),
            self::AUSGABE_OPERATE => GrossanlassAccessRoles::canOperateAusgabe(...),
            self::DRIVE_CARD_VERIFY => GrossanlassAccessRoles::canVerifyDriveCard(...),
            self::DRIVE_DETAILS_VIEW => GrossanlassAccessRoles::canSeeDriveDetails(...),
            self::DESK_SHIFT_MANAGE => GrossanlassAccessRoles::canManageDeskShift(...),
            self::TRIP_RELEASE => GrossanlassAccessRoles::canReleaseTrip(...),
            self::CLOSURE_VIEW => GrossanlassAccessRoles::canSeeClosure(...),
            self::OWN_ASSIGNMENTS_VIEW => GrossanlassAccessRoles::isHelper(...),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::rules());
    }

    /**
     * Schlüssel, die eine GA-Mitgliedsrolle (`ga-mw` oder Kurzform) nach den Default-Regeln hat.
     *
     * @return list<string>
     */
    public static function grantedFor(string $role): array
    {
        return array_keys(array_filter(self::rules(), static fn (\Closure $rule): bool => $rule($role)));
    }
}
