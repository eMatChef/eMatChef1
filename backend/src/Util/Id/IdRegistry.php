<?php

declare(strict_types=1);

namespace App\Util\Id;

use App\Entity\AccountingAcquisitionFollowUp;
use App\Entity\AccountingBooking;
use App\Entity\AccountingBudgetLine;
use App\Entity\AccountingCostCenter;
use App\Entity\AccountingCostCenterRule;
use App\Entity\Activity;
use App\Entity\ActivityGrossanlassConfig;
use App\Entity\ActivityGrossanlassProcurementCategory;
use App\Entity\ActivityGrossanlassProcurementFinance;
use App\Entity\ActivityGrossanlassProcurementLine;
use App\Entity\ActivityGrossanlassProcurementLineWish;
use App\Entity\ActivityGrossanlassProcurementOrder;
use App\Entity\ActivityGrossanlassProcurementQuote;
use App\Entity\ActivityGrossanlassRound;
use App\Entity\ActivityGrossanlassRoundForm;
use App\Entity\ActivityGrossanlassRoundFormField;
use App\Entity\ActivityGrossanlassWishLine;
use App\Entity\ActivityGrossanlassWishResponse;
use App\Entity\ActivityGrossanlassWishResponseValue;
use App\Entity\ActivityHistory;
use App\Entity\ActivityIssueReport;
use App\Entity\ActivityItem;
use App\Entity\ActivityJsOrder;
use App\Entity\ActivityJsOrderItem;
use App\Entity\ActivityPackContainer;
use App\Entity\ActivityPackContainerItem;
use App\Entity\ActivityPackItem;
use App\Entity\ActivityPackSessionPresence;
use App\Entity\ActivityReplenishmentWish;
use App\Entity\ActivityReturnItem;
use App\Entity\ActivitySurplusReport;
use App\Entity\ActivityTransportTour;
use App\Entity\ActivityTransportTourItem;
use App\Entity\ActivityVehicle;
use App\Entity\Address;
use App\Entity\AdminJoinRequest;
use App\Entity\AdminJoinRequestEvent;
use App\Entity\AuditEvent;
use App\Entity\BatchStorageAllocation;
use App\Entity\Category;
use App\Entity\DemoSeedRecord;
use App\Entity\Department;
use App\Entity\DepartmentCalendarPeriod;
use App\Entity\DepartmentDisplayBlock;
use App\Entity\DepartmentDisplayDevice;
use App\Entity\DepartmentDisplayLayoutRevision;
use App\Entity\DepartmentDisplayScreen;
use App\Entity\DepartmentGrossanlassBudget;
use App\Entity\DepartmentGrossanlassBudgetArea;
use App\Entity\DepartmentGrossanlassChangeRequest;
use App\Entity\DepartmentGrossanlassChargeMovement;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassConfig;
use App\Entity\DepartmentGrossanlassCost;
use App\Entity\DepartmentGrossanlassDependency;
use App\Entity\DepartmentGrossanlassDispatchEvent;
use App\Entity\DepartmentGrossanlassEinsatz;
use App\Entity\DepartmentGrossanlassExternalChange;
use App\Entity\DepartmentGrossanlassExternalPayload;
use App\Entity\DepartmentGrossanlassExternalRecord;
use App\Entity\DepartmentGrossanlassExternalRun;
use App\Entity\DepartmentGrossanlassExternalSource;
use App\Entity\DepartmentGrossanlassGmailAccount;
use App\Entity\DepartmentGrossanlassGmailUnmatched;
use App\Entity\DepartmentGrossanlassGroupHelperNeed;
use App\Entity\DepartmentGrossanlassGroupShare;
use App\Entity\DepartmentGrossanlassGuestShare;
use App\Entity\DepartmentGrossanlassHelper;
use App\Entity\DepartmentGrossanlassApiKey;
use App\Entity\DepartmentGrossanlassClosureApproval;
use App\Entity\DepartmentGrossanlassHelperAccess;
use App\Entity\DepartmentGrossanlassHelperAvailability;
use App\Entity\DepartmentGrossanlassInquiry;
use App\Entity\DepartmentGrossanlassMailTemplate;
use App\Entity\DepartmentGrossanlassMap;
use App\Entity\DepartmentGrossanlassOrderArchiveLog;
use App\Entity\DepartmentGrossanlassOrderEvent;
use App\Entity\DepartmentGrossanlassPack;
use App\Entity\DepartmentGrossanlassPackLine;
use App\Entity\DepartmentGrossanlassParticipant;
use App\Entity\DepartmentGrossanlassOffer;
use App\Entity\DepartmentGrossanlassReportFile;
use App\Entity\HelpTextEdit;
use App\Entity\DepartmentGrossanlassOfferReservation;
use App\Entity\DepartmentGrossanlassPlace;
use App\Entity\DepartmentGrossanlassPlaceGroup;
use App\Entity\DepartmentGrossanlassPlaceTask;
use App\Entity\DepartmentGrossanlassSkill;
use App\Entity\DepartmentGrossanlassStaffingAssignment;
use App\Entity\DepartmentGrossanlassStaffingLog;
use App\Entity\DepartmentGrossanlassStaffingNeed;
use App\Entity\DepartmentGrossanlassTask;
use App\Entity\DepartmentGrossanlassTaskEvent;
use App\Entity\DepartmentGrossanlassTaskHelperNeed;
use App\Entity\DepartmentGrossanlassTaskStep;
use App\Entity\DepartmentGrossanlassTour;
use App\Entity\DepartmentGrossanlassTourEvent;
use App\Entity\DepartmentGrossanlassTourItem;
use App\Entity\DepartmentGrossanlassTourStop;
use App\Entity\DepartmentGrossanlassUnterlager;
use App\Entity\DepartmentGrossanlassUserCard;
use App\Entity\DepartmentGrossanlassVehicleNeed;
use App\Entity\DepartmentGrossanlassWorkshopCase;
use App\Entity\DepartmentPrintPreset;
use App\Entity\DepartmentPrintQueueJob;
use App\Entity\DepartmentPrintStation;
use App\Entity\PrintStationPrinter;
use App\Entity\DepartmentRepairTemplate;
use App\Entity\DepartmentSetting;
use App\Entity\DepartmentVehicle;
use App\Entity\DisplayPairingRequest;
use App\Entity\WarehouseDevice;
use App\Entity\WarehouseDevicePin;
use App\Entity\ExternalIdentity;
use App\Entity\ExternalStructureIdentity;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\InboxMessage;
use App\Entity\InventoryTask;
use App\Entity\InventoryTaskLine;
use App\Entity\JoinRequest;
use App\Entity\LabelItem;
use App\Entity\LabelOrder;
use App\Entity\LabelProduct;
use App\Entity\LogDepActivity;
use App\Entity\LogDepMaterial;
use App\Entity\LogDepWorkshop;
use App\Entity\LogSystemMail;
use App\Entity\MaterialBatch;
use App\Entity\MaterialCheck;
use App\Entity\MaterialComboComponent;
use App\Entity\MaterialComboOption;
use App\Entity\MaterialComboOptionDelta;
use App\Entity\MaterialComboOptionGroup;
use App\Entity\MaterialHistory;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\MaterialRelatedAccessory;
use App\Entity\MaterialTemplate;
use App\Entity\MaterialTemplateComponent;
use App\Entity\MaterialTemplateOption;
use App\Entity\MaterialTemplateOptionDelta;
use App\Entity\MaterialTemplateOptionGroup;
use App\Entity\MaterialTemplateRelatedAccessory;
use App\Entity\Membership;
use App\Entity\MfaChallenge;
use App\Entity\MiDataDepartmentOnboarding;
use App\Entity\MiDataMembershipCandidate;
use App\Entity\OAuthProviderSetting;
use App\Entity\OnboardingSandboxState;
use App\Entity\Organisation;
use App\Entity\PasskeyLoginChallenge;
use App\Entity\PrintDeviceModel;
use App\Entity\PrintLayout;
use App\Entity\PrintMedia;
use App\Entity\PrintTaskItem;
use App\Entity\Profile;
use App\Entity\PublicCode;
use App\Entity\PublicCodeBlock;
use App\Entity\PublicFoundItemMessage;
use App\Entity\RefreshToken;
use App\Entity\RepairTemplate;
use App\Entity\SecurityAlertEvent;
use App\Entity\SitePage;
use App\Entity\StorageRack;
use App\Entity\ShopCartItem;
use App\Entity\StorageSlot;
use App\Entity\SupplierApiKey;
use App\Entity\SupplierCatalogItem;
use App\Entity\SupplierCompany;
use App\Entity\SupplierDelivery;
use App\Entity\SupplierDeliveryLine;
use App\Entity\SupplierMaterialTemplate;
use App\Entity\SupplierMaterialTemplateComponent;
use App\Entity\SupplierMaterialTemplateOption;
use App\Entity\SupplierMaterialTemplateOptionDelta;
use App\Entity\SupplierMaterialTemplateOptionGroup;
use App\Entity\SupplierFavorite;
use App\Entity\SupplierMembership;
use App\Entity\SupplierOrder;
use App\Entity\SupplierRepairTemplate;
use App\Entity\TrustedDevice;
use App\Entity\User;
use App\Entity\UserDriveLicense;
use App\Entity\UserEmailAlias;
use App\Entity\UserRecoveryCode;
use App\Entity\UserSession;
use App\Entity\UserPasskey;
use App\Entity\UserTotp;
use App\Entity\RepairOrder;
use App\Entity\WorkshopTicket;
use App\Entity\WorkshopTicketHistory;

/**
 * Präfix-Register aller Entities mit eigener ID (knowledge/02_core/03_ID-Generator.md).
 * Präfix: 3 Kleinbuchstaben, erstes Zeichen = Bereich (o m a w f g p s x).
 */
final class IdRegistry
{
    public const NONE = 'none';
    public const CREATED = 'created';
    public const BOOKING = 'booking';
    public const EVENT = 'event';
    public const ACTIVITY = 'activity';

    /** @var array<class-string, array{0: string, 1: string}> Entity => [Präfix, Jahresregel] */
    private const REGISTRY = [
        Activity::class => ['act', self::ACTIVITY],
        ActivityHistory::class => ['ahi', self::CREATED],
        ActivityItem::class => ['aip', self::ACTIVITY],
        ActivityIssueReport::class => ['air', self::CREATED],
        ActivityJsOrderItem::class => ['aji', self::ACTIVITY],
        ActivityJsOrder::class => ['ajo', self::ACTIVITY],
        ActivityPackContainerItem::class => ['apb', self::ACTIVITY],
        ActivityPackContainer::class => ['apc', self::ACTIVITY],
        ActivityPackItem::class => ['api', self::ACTIVITY],
        ActivityPackSessionPresence::class => ['aps', self::CREATED],
        ActivityReturnItem::class => ['ari', self::ACTIVITY],
        ActivityReplenishmentWish::class => ['arw', self::ACTIVITY],
        ActivitySurplusReport::class => ['asr', self::CREATED],
        ActivityTransportTourItem::class => ['ati', self::ACTIVITY],
        ActivityTransportTour::class => ['att', self::ACTIVITY],
        ActivityVehicle::class => ['ave', self::ACTIVITY],
        AccountingAcquisitionFollowUp::class => ['faf', self::CREATED],
        AccountingBooking::class => ['fbk', self::BOOKING],
        AccountingBudgetLine::class => ['fbl', self::BOOKING],
        AccountingCostCenter::class => ['fcc', self::NONE],
        AccountingCostCenterRule::class => ['fcr', self::NONE],
        DepartmentGrossanlassBudget::class => ['gbu', self::EVENT],
        DepartmentGrossanlassCommitment::class => ['gch', self::EVENT],
        DepartmentGrossanlassCost::class => ['gco', self::EVENT],
        DepartmentGrossanlassChangeRequest::class => ['gcr', self::EVENT],
        DepartmentGrossanlassDispatchEvent::class => ['gde', self::CREATED],
        DepartmentGrossanlassDependency::class => ['gdy', self::NONE],
        DepartmentGrossanlassEinsatz::class => ['gei', self::EVENT],
        ActivityGrossanlassRoundFormField::class => ['gff', self::NONE],
        DepartmentGrossanlassGroupShare::class => ['ggs', self::NONE],
        DepartmentGrossanlassApiKey::class => ['gky', self::NONE],
        DepartmentGrossanlassClosureApproval::class => ['gcp', self::NONE],
        DepartmentGrossanlassHelperAccess::class => ['gax', self::NONE],
        DepartmentGrossanlassHelperAvailability::class => ['gha', self::NONE],
        DepartmentGrossanlassHelper::class => ['ghe', self::NONE],
        DepartmentGrossanlassInquiry::class => ['gin', self::EVENT],
        DepartmentGrossanlassMap::class => ['gmp', self::NONE],
        DepartmentGrossanlassGmailUnmatched::class => ['gmu', self::CREATED],
        DepartmentGrossanlassChargeMovement::class => ['gmv', self::EVENT],
        DepartmentGrossanlassOrderEvent::class => ['goe', self::CREATED],
        DepartmentGrossanlassOrderArchiveLog::class => ['gol', self::CREATED],
        DepartmentGrossanlassParticipant::class => ['gpa', self::NONE],
        ActivityGrossanlassProcurementCategory::class => ['gpc', self::NONE],
        DepartmentGrossanlassPackLine::class => ['gpi', self::EVENT],
        DepartmentGrossanlassPack::class => ['gpk', self::EVENT],
        DepartmentGrossanlassOffer::class => ['gof', self::NONE],
        DepartmentGrossanlassReportFile::class => ['grv', self::NONE],
        HelpTextEdit::class => ['sht', self::NONE],
        DepartmentGrossanlassOfferReservation::class => ['gor', self::NONE],
        DepartmentGrossanlassPlace::class => ['gpl', self::NONE],
        ActivityGrossanlassProcurementLine::class => ['gpn', self::EVENT],
        ActivityGrossanlassProcurementOrder::class => ['gpo', self::EVENT],
        ActivityGrossanlassProcurementQuote::class => ['gqu', self::EVENT],
        ActivityGrossanlassRound::class => ['grd', self::NONE],
        ActivityGrossanlassRoundForm::class => ['grf', self::NONE],
        DepartmentGrossanlassStaffingAssignment::class => ['gsa', self::NONE],
        DepartmentGrossanlassUnterlager::class => ['gsc', self::NONE],
        DepartmentGrossanlassGuestShare::class => ['gsh', self::EVENT],
        DepartmentGrossanlassSkill::class => ['gsk', self::NONE],
        DepartmentGrossanlassStaffingLog::class => ['gsl', self::CREATED],
        DepartmentGrossanlassStaffingNeed::class => ['gsn', self::NONE],
        DepartmentGrossanlassTourStop::class => ['gst', self::EVENT],
        DepartmentGrossanlassTaskEvent::class => ['gte', self::CREATED],
        DepartmentGrossanlassTourItem::class => ['gti', self::EVENT],
        DepartmentGrossanlassTask::class => ['gtk', self::NONE],
        DepartmentGrossanlassTour::class => ['gto', self::EVENT],
        DepartmentGrossanlassTaskStep::class => ['gtp', self::NONE],
        DepartmentGrossanlassTourEvent::class => ['gtv', self::CREATED],
        DepartmentGrossanlassVehicleNeed::class => ['gvn', self::EVENT],
        DepartmentGrossanlassWorkshopCase::class => ['gwc', self::EVENT],
        ActivityGrossanlassWishLine::class => ['gwl', self::NONE],
        ActivityGrossanlassWishResponse::class => ['gwr', self::NONE],
        ActivityGrossanlassWishResponseValue::class => ['gwv', self::NONE],
        DepartmentGrossanlassExternalChange::class => ['gxc', self::CREATED],
        DepartmentGrossanlassExternalRecord::class => ['gxe', self::NONE],
        DepartmentGrossanlassExternalPayload::class => ['gxp', self::CREATED],
        DepartmentGrossanlassExternalRun::class => ['gxr', self::CREATED],
        DepartmentGrossanlassExternalSource::class => ['gxs', self::NONE],
        BatchStorageAllocation::class => ['mal', self::CREATED],
        MaterialBatch::class => ['mba', self::CREATED],
        Category::class => ['mca', self::NONE],
        MaterialComboComponent::class => ['mcc', self::NONE],
        MaterialComboOptionDelta::class => ['mcd', self::NONE],
        MaterialComboOptionGroup::class => ['mcg', self::NONE],
        MaterialCheck::class => ['mck', self::CREATED],
        MaterialComboOption::class => ['mco', self::NONE],
        MaterialHistory::class => ['mhi', self::CREATED],
        InventoryTaskLine::class => ['mil', self::NONE],
        InventoryTask::class => ['min', self::CREATED],
        LogDepActivity::class => ['alg', self::CREATED],
        LogDepMaterial::class => ['mlg', self::CREATED],
        LogDepWorkshop::class => ['wlg', self::CREATED],
        MaterialItem::class => ['mit', self::NONE],
        MaterialMovement::class => ['mmv', self::CREATED],
        MaterialRelatedAccessory::class => ['mra', self::NONE],
        StorageRack::class => ['mrk', self::NONE],
        StorageSlot::class => ['msl', self::NONE],
        MaterialTemplateRelatedAccessory::class => ['mta', self::NONE],
        MaterialTemplateComponent::class => ['mtc', self::NONE],
        MaterialTemplateOptionDelta::class => ['mtd', self::NONE],
        MaterialTemplateOptionGroup::class => ['mtg', self::NONE],
        MaterialTemplateOption::class => ['mto', self::NONE],
        MaterialTemplate::class => ['mtp', self::NONE],
        DepartmentVehicle::class => ['mve', self::NONE],
        Address::class => ['oad', self::NONE],
        AdminJoinRequestEvent::class => ['oae', self::CREATED],
        AdminJoinRequest::class => ['oaj', self::CREATED],
        DepartmentCalendarPeriod::class => ['ocp', self::NONE],
        Department::class => ['odp', self::NONE],
        UserEmailAlias::class => ['oea', self::NONE],
        ExternalIdentity::class => ['oei', self::NONE],
        ExternalStructureIdentity::class => ['oes', self::NONE],
        Group::class => ['ogr', self::NONE],
        JoinRequest::class => ['ojr', self::CREATED],
        MiDataMembershipCandidate::class => ['omc', self::NONE],
        MiDataDepartmentOnboarding::class => ['omo', self::NONE],
        Profile::class => ['opr', self::NONE],
        Organisation::class => ['org', self::NONE],
        DepartmentSetting::class => ['ost', self::NONE],
        User::class => ['ous', self::NONE],
        DepartmentDisplayBlock::class => ['pdb', self::NONE],
        DepartmentDisplayDevice::class => ['pdd', self::NONE],
        PrintDeviceModel::class => ['pdm', self::NONE],
        DepartmentDisplayLayoutRevision::class => ['pdr', self::CREATED],
        DepartmentDisplayScreen::class => ['pds', self::NONE],
        PublicFoundItemMessage::class => ['pfm', self::CREATED],
        LabelItem::class => ['pli', self::CREATED],
        LabelOrder::class => ['plo', self::CREATED],
        LabelProduct::class => ['plp', self::NONE],
        ShopCartItem::class => ['psc', self::CREATED],
        PrintLayout::class => ['ply', self::NONE],
        PrintMedia::class => ['pme', self::NONE],
        PublicCode::class => ['ppc', self::NONE],
        PublicCodeBlock::class => ['pcb', self::NONE],
        DisplayPairingRequest::class => ['ppq', self::NONE],
        DepartmentPrintPreset::class => ['ppr', self::NONE],
        DepartmentPrintQueueJob::class => ['pqj', self::CREATED],
        DepartmentPrintStation::class => ['pst', self::NONE],
        PrintStationPrinter::class => ['psp', self::NONE],
        WarehouseDevice::class => ['pwd', self::NONE],
        WarehouseDevicePin::class => ['pwp', self::NONE],
        PrintTaskItem::class => ['ppt', self::CREATED],
        AuditEvent::class => ['sae', self::CREATED],
        DemoSeedRecord::class => ['sds', self::NONE],
        InboxMessage::class => ['sim', self::CREATED],
        MfaChallenge::class => ['smc', self::NONE],
        LogSystemMail::class => ['sml', self::NONE],
        OnboardingSandboxState::class => ['sob', self::NONE],
        UserPasskey::class => ['spk', self::NONE],
        PasskeyLoginChallenge::class => ['spl', self::NONE],
        UserRecoveryCode::class => ['src', self::NONE],
        SecurityAlertEvent::class => ['sse', self::CREATED],
        TrustedDevice::class => ['std', self::NONE],
        UserTotp::class => ['sto', self::NONE],
        DepartmentRepairTemplate::class => ['wdr', self::NONE],
        WorkshopTicketHistory::class => ['whi', self::CREATED],
        RepairOrder::class => ['wro', self::CREATED],
        RepairTemplate::class => ['wrt', self::NONE],
        WorkshopTicket::class => ['wtk', self::CREATED],
        SupplierApiKey::class => ['xak', self::NONE],
        SupplierCatalogItem::class => ['xci', self::NONE],
        SupplierCompany::class => ['xco', self::NONE],
        SupplierDeliveryLine::class => ['xdi', self::CREATED],
        SupplierDelivery::class => ['xdl', self::CREATED],
        SupplierOrder::class => ['xor', self::CREATED],
        SupplierMaterialTemplateComponent::class => ['xmc', self::NONE],
        SupplierMaterialTemplateOptionDelta::class => ['xmd', self::NONE],
        SupplierMaterialTemplateOptionGroup::class => ['xmg', self::NONE],
        SupplierMaterialTemplateOption::class => ['xmo', self::NONE],
        SupplierMaterialTemplate::class => ['xmt', self::NONE],
        SupplierRepairTemplate::class => ['xrt', self::NONE],
    ];

    /**
     * Entities ohne eigenes Präfix (zusammengesetzter Schlüssel, 1:1-Fremdschlüssel, Slug wie der OAuth-Anbieter, UUID).
     *
     * @var list<class-string>
     */
    public const EXCEPTIONS = [
        ActivityGrossanlassConfig::class,
        ActivityGrossanlassProcurementFinance::class,
        ActivityGrossanlassProcurementLineWish::class,
        DepartmentGrossanlassBudgetArea::class,
        DepartmentGrossanlassConfig::class,
        DepartmentGrossanlassGmailAccount::class,
        DepartmentGrossanlassGroupHelperNeed::class,
        DepartmentGrossanlassMailTemplate::class,
        DepartmentGrossanlassPlaceGroup::class,
        DepartmentGrossanlassPlaceTask::class,
        DepartmentGrossanlassTaskHelperNeed::class,
        DepartmentGrossanlassUserCard::class,
        GroupMembership::class,
        Membership::class,
        OAuthProviderSetting::class,
        RefreshToken::class,
        SitePage::class,
        SupplierFavorite::class,
        SupplierMembership::class,
        UserDriveLicense::class,
        UserSession::class,
    ];

    public static function prefixFor(string $entityClass): string
    {
        return self::entry($entityClass)[0];
    }

    public static function yearRuleFor(string $entityClass): string
    {
        return self::entry($entityClass)[1];
    }

    public static function has(string $entityClass): bool
    {
        return isset(self::REGISTRY[$entityClass]);
    }

    /** @return array<class-string, array{0: string, 1: string}> */
    public static function all(): array
    {
        return self::REGISTRY;
    }

    /** @return array{0: string, 1: string} */
    private static function entry(string $entityClass): array
    {
        return self::REGISTRY[$entityClass]
            ?? throw new \InvalidArgumentException(sprintf('Entity %s ist nicht im ID-Register.', $entityClass));
    }
}
