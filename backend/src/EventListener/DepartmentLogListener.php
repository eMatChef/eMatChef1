<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Address;
use App\Entity\AdminJoinRequestEvent;
use App\Entity\Department;
use App\Entity\DepartmentCalendarPeriod;
use App\Entity\DepartmentSetting;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\JoinRequest;
use App\Entity\LogDepMember;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Service\Log\LogService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Schreibt den Verlauf des Departments (`log_dep_member`) für Gruppen, Lagerorte, Adressen, Kalender, Einstellungen und
 * Beitrittsanfragen, egal welcher Schreibweg sie ändert. Nur in einer HTTP-Anfrage: Seeds und Befehle sind keine Handlung einer Person.
 * Mitgliedschaften (Rolle, Ein- und Austritt) schreibt der {@see \App\Service\AuditLogger}.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class DepartmentLogListener
{
    /** Protokollierte Felder je Entity: Eigenschaft => Schlüssel in den Änderungen. */
    private const FIELDS = [
        Group::class => ['name' => 'name', 'parentId' => 'parent_group_id', 'grossanlassKind' => 'grossanlass_kind', 'windowStart' => 'window_start', 'windowEnd' => 'window_end', 'buildStatus' => 'build_status', 'description' => 'description', 'archivedAt' => 'archived_at', 'archiveReason' => 'archive_reason'],
        GroupMembership::class => ['role' => 'role', 'canProcure' => 'can_procure'],
        StorageRack::class => ['name' => 'name', 'storageAddressId' => 'location_address_id', 'isActive' => 'is_active'],
        StorageSlot::class => ['name' => 'name', 'rackId' => 'rack_id', 'isActive' => 'is_active'],
        Address::class => ['type' => 'address_type', 'name' => 'name', 'company' => 'company', 'addressLine2' => 'address_line2', 'street' => 'street', 'streetNumber' => 'street_number', 'postalCode' => 'postal_code', 'city' => 'city', 'canton' => 'canton', 'country' => 'country', 'isPrimary' => 'is_primary', 'contactFirstName' => 'contact', 'contactLastName' => 'contact', 'email' => 'email', 'phone' => 'phone', 'mobile' => 'mobile', 'additionalInfo' => 'additional_info', 'deletedAt' => 'deleted_at'],
        DepartmentCalendarPeriod::class => ['label' => 'period_label', 'name' => 'name', 'startDate' => 'start_date', 'endDate' => 'end_date', 'startTime' => 'start_time', 'endTime' => 'end_time'],
        Department::class => ['name' => 'name', 'parentId' => 'parent_department_id', 'billingAddressId' => 'billing_address_id'],
        DepartmentSetting::class => ['settingValue' => 'value'],
        JoinRequest::class => ['status' => 'request_status'],
        AdminJoinRequestEvent::class => [],
    ];

    /** Kontaktdaten: nur dass sie geändert wurden, nie der Wert. */
    private const ADDRESS_HIDDEN = ['contact', 'email', 'phone', 'mobile', 'additional_info'];

    /** Ablagen für Nachrichten, offene Einladungen und Rundgänge, keine Einstellungen des Departments. */
    private const SETTINGS_IGNORED = '/notifications|pending_invites|^(inbox|demo|onboarding)[._]/';

    /** Einstellungen, deren (kurzer) Wert im Verlauf steht; bei allen anderen nur «geändert», z. B. beim Beitrittscode. */
    private const SETTINGS_WITH_VALUE = '/^(activity|material|general|rental|calendar|workshop|accounting|roles|js)\.[^\n]*$/';

    public function __construct(
        private readonly LogService $logs,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->requestStack->getMainRequest() === null) {
            return;
        }
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $entries = [];
        foreach ([
            'created' => $uow->getScheduledEntityInsertions(),
            'updated' => $uow->getScheduledEntityUpdates(),
            'deleted' => $uow->getScheduledEntityDeletions(),
        ] as $event => $entities) {
            foreach ($entities as $entity) {
                $class = $em->getClassMetadata($entity::class)->getName();
                if (!isset(self::FIELDS[$class])) {
                    continue;
                }
                $changes = $this->changes($em, $entity, $class, $event);
                $entry = $changes === [] && $class !== AdminJoinRequestEvent::class ? null : $this->entry($entity, $event, $changes);
                if ($entry !== null) {
                    $entries[] = $entry;
                }
            }
        }
        $meta = $em->getClassMetadata(LogDepMember::class);
        foreach ($entries as $entry) {
            $uow->computeChangeSet($meta, $entry);
        }
    }

    /**
     * Änderungen der protokollierten Felder; beim Anlegen und Löschen alle gesetzten.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function changes(EntityManagerInterface $em, object $entity, string $class, string $event): array
    {
        $meta = $em->getClassMetadata($class);
        $set = $em->getUnitOfWork()->getEntityChangeSet($entity);
        $changes = [];
        foreach (self::FIELDS[$class] as $field => $key) {
            if ($event === 'updated' && !isset($set[$field])) {
                continue;
            }
            $type = (string) $meta->getTypeOfField($field);
            [$old, $new] = match ($event) {
                'created' => [null, $meta->getFieldValue($entity, $field)],
                'deleted' => [$meta->getFieldValue($entity, $field), null],
                default => $set[$field],
            };
            $old = self::scalar($old, $type);
            $new = self::scalar($new, $type);
            if ($old !== $new) {
                $changes[$key] = ['old' => $old, 'new' => $new];
            }
        }

        return $changes;
    }

    /** @param array<string, array{old: mixed, new: mixed}> $changes */
    private function entry(object $entity, string $event, array $changes): ?LogDepMember
    {
        if ($entity instanceof Group) {
            return $this->logs->member('group.' . $event, 'group', (string) $entity->getId(), $entity->getDepartment(), $changes);
        }
        if ($entity instanceof GroupMembership) {
            $action = ['created' => 'group.member_added', 'updated' => 'group.member_changed', 'deleted' => 'group.member_removed'][$event];

            return $this->logs->member($action, 'group', $entity->getGroupId(), $entity->getGroup()->getDepartment(), ['user_id' => $entity->getUserId()] + $changes, targetUserId: $entity->getUserId());
        }
        if ($entity instanceof StorageRack) {
            return $this->logs->member('rack.' . $event, 'rack', (string) $entity->getId(), $entity->getDepartment(), $changes, [self::ref('address', $entity->getStorageAddressId())]);
        }
        if ($entity instanceof StorageSlot) {
            $rack = $entity->getRack();

            return $this->logs->member('slot.' . $event, 'slot', (string) $entity->getId(), $rack->getDepartment(), $changes, [self::ref('rack', $rack->getId()), self::ref('address', $rack->getStorageAddressId())]);
        }
        if ($entity instanceof Address) {
            return $this->address($entity, $event, $changes);
        }
        if ($entity instanceof DepartmentCalendarPeriod) {
            return $this->logs->member('calendar.' . $event, 'calendar_period', $entity->getId(), $entity->getDepartmentId(), $changes);
        }
        if ($entity instanceof Department) {
            return $event === 'deleted' ? null : $this->logs->member('department.' . $event, 'department', (string) $entity->getId(), $entity, $changes);
        }
        if ($entity instanceof DepartmentSetting) {
            $key = $entity->getSettingKey();
            if (preg_match(self::SETTINGS_IGNORED, $key) === 1) {
                return null;
            }
            $value = $changes['value'];
            $readable = preg_match(self::SETTINGS_WITH_VALUE, $key) === 1
                && array_filter($value, static fn (mixed $v): bool => $v !== null && preg_match('/^[^\[{][^\n]{0,99}$|^$/u', (string) $v) !== 1) === [];

            return $this->logs->member('department.setting_changed', 'department', $entity->getDepartmentId(), $entity->getDepartment(), [$key => $readable ? $value : ['updated' => true]]);
        }
        if ($entity instanceof JoinRequest) {
            return $event === 'deleted' ? null : $this->logs->member('join_request.' . ($event === 'created' ? 'created' : $entity->getStatus()), 'join_request', (string) $entity->getId(), $entity->getDepartment() ?? $entity->getDepartmentId(), $changes, targetUserId: $entity->getUserId(), note: $event === 'created' ? $entity->getMessage() : null);
        }
        if ($entity instanceof AdminJoinRequestEvent && $event === 'created') {
            $request = $entity->getAdminJoinRequest();

            return $this->logs->member('admin_join_request.' . $entity->getAction(), 'admin_join_request', (string) $request->getId(), $request->getAssignedDepartment(), $entity->getPayload() ?? [], targetUserId: $request->getUserId(), actor: $entity->getUser());
        }

        return null;
    }

    /** @param array<string, array{old: mixed, new: mixed}> $changes */
    private function address(Address $address, string $event, array $changes): ?LogDepMember
    {
        if ($address->getDepartmentId() === null || $address->isOnboardingSandbox()) {
            return null;
        }
        if (isset($changes['deleted_at']) && $event === 'updated') {
            $event = $address->isDeleted() ? 'deleted' : 'restored';
        }
        unset($changes['deleted_at']);
        foreach (array_keys($changes) as $key) {
            // Private Adresse einer Person: gar keine Werte
            if (\in_array($key, self::ADDRESS_HIDDEN, true) || ($address->getType() === 'user' && $key !== 'address_type')) {
                $changes[$key] = ['updated' => true];
            }
        }

        return $this->logs->member('address.' . $event, 'address', (string) $address->getId(), $address->getDepartmentId(), $changes);
    }

    /** @return array{type: string, id: string} */
    private static function ref(string $type, ?string $id): array
    {
        return ['type' => $type, 'id' => (string) $id];
    }

    private static function scalar(mixed $value, string $type): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(match ($type) {
                'date' => 'Y-m-d',
                'time' => 'H:i',
                default => \DATE_ATOM,
            });
        }

        return $value === '' ? null : $value;
    }
}
