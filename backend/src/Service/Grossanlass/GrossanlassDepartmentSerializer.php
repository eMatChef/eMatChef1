<?php

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassConfig;

final class GrossanlassDepartmentSerializer
{
    /**
     * @return array<string, mixed>
     */
    public static function serializeDepartmentForMembership(Department $department): array
    {
        $data = [
            'id' => $department->getId(),
            'name' => $department->getName(),
            'organisation_id' => $department->getOrganisationId(),
            'parent_id' => $department->getParentId(),
            'is_grossanlass' => $department->isGrossanlass(),
        ];

        if ($department->isGrossanlass()) {
            $config = $department->getGrossanlassConfig();
            if ($config instanceof DepartmentGrossanlassConfig) {
                $data['grossanlass_config'] = self::serializeConfig($config);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeConfig(DepartmentGrossanlassConfig $config): array
    {
        return [
            'status' => $config->getStatus(),
            'struktur_modus' => $config->getStrukturModus(),
            'planned_event_start' => $config->getPlannedEventStart()->format(\DateTimeInterface::ATOM),
            'planned_event_end' => $config->getPlannedEventEnd()?->format(\DateTimeInterface::ATOM),
            'main_activity_id' => $config->getMainActivityId(),
            'location_text' => $config->getLocationText(),
            'venue_address_id' => $config->getVenueAddressId(),
            'notes' => $config->getNotes(),
            'published_at' => $config->getPublishedAt()?->format(\DateTimeInterface::ATOM),
            'setup_released' => $config->isSetupReleased(),
            'setup_released_at' => $config->getSetupReleasedAt()?->format(\DateTimeInterface::ATOM),
            'guest_activity_type' => $config->getGuestActivityType(),
            'has_guest_departments' => $config->hasGuestDepartments(),
            'invite_group_ids' => $config->getInviteGroupIds(),
            'logistics_group_id' => $config->getLogisticsGroupId(),
            'staffing_mw_allowed' => $config->isStaffingMwAllowed(),
            'staffing_ok_allowed' => $config->isStaffingOkAllowed(),
            'material_logistics_separate' => $config->isMaterialLogisticsSeparate(),
            'procurement_approval_limit' => $config->getProcurementApprovalLimit(),
            'procurement_approver_user_id' => $config->getProcurementApproverUserId(),
            'workshop_place_id' => $config->getWorkshopPlaceId(),
            'shop_name' => $config->getShopName(),
            'shop_opens_at' => $config->getShopOpensAt()?->format(\DateTimeInterface::ATOM),
            'shop_closes_at' => $config->getShopClosesAt()?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function serializeCreateResponse(Department $department, DepartmentGrossanlassConfig $config): array
    {
        return [
            'id' => $department->getId(),
            'name' => $department->getName(),
            'organisation_id' => $department->getOrganisationId(),
            'parent_id' => $department->getParentId(),
            'is_grossanlass' => true,
            'grossanlass_config' => self::serializeConfig($config),
        ];
    }
}
