<?php

namespace App\Service\Display;

use App\Entity\Activity;
use App\Entity\Address;
use App\Entity\Department;
use App\Entity\DepartmentDisplayDevice;
use App\Entity\DepartmentDisplayScreen;
use App\Entity\Group;
use App\Entity\WorkshopTicket;
use App\Service\ActivityAccessService;
use App\Service\Display\Layout\DisplayLayoutService;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Read-only Infoscreen-Daten (Abteilungsweite Sicht, ohne User-JWT).
 */
final class DepartmentDisplayDataService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PublicCodeService $publicCodeService,
        private ActivityAccessService $activityAccess,
        private DepartmentDisplayScreenService $displayScreenService,
        private DisplayLayoutService $layoutService,
        private DisplayClockPayload $clockPayload,
    ) {
    }

    /**
     * @param string $layoutSource `published` (Geräte, nur die aktive Revision) oder `draft` (nur authentifizierte Vorschau)
     *
     * @return array<string, mixed>
     */
    public function buildPayloadForScreen(
        DepartmentDisplayScreen $screen,
        ?DepartmentDisplayDevice $device = null,
        string $layoutSource = 'published',
        ?string $variantOverride = null,
    ): array {
        $departmentId = $screen->getDepartmentId();
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $departmentName = $department?->getName() ?? '';

        $layout = $this->layoutService->payload($screen, $device, $layoutSource, $variantOverride);
        // Department-Bausteine im Layout brauchen ihre Daten unabhängig von den Schaltern der klassischen Ansicht.
        $layoutJson = $layout !== null && ($layout['state'] ?? '') === 'ready' ? json_encode($layout['layout'] ?? []) : '';
        $showActivities = $screen->isShowActivities() || str_contains((string) $layoutJson, '"dep_activities"');
        $showWorkshop = $screen->isShowWorkshop() || str_contains((string) $layoutJson, '"dep_workshop"');
        $showStatistics = $screen->isShowStatistics() || str_contains((string) $layoutJson, '"dep_statistics"');
        $activityTypes = $this->displayScreenService->normalizeActivityTypes($screen->getActivityTypes());
        $activityStatuses = $this->displayScreenService->normalizeActivityStatuses($screen->getActivityStatuses());
        $workshopStatuses = $this->displayScreenService->normalizeWorkshopStatuses($screen->getWorkshopStatuses());

        return [
            // Grossanlass ist ein Department; Inhalte kommen künftig vom jeweiligen Scope-Provider.
            'scope' => $department?->isGrossanlass() ? 'grossanlass' : 'department',
            'layout' => $layout,
            'clock' => $this->clockPayload->for($department),
            'department_name' => $departmentName,
            'screen_name' => $screen->getName(),
            'subtitle_text' => $screen->getSubtitleText(),
            'show_activities' => $showActivities,
            'show_workshop' => $showWorkshop,
            'show_statistics' => $showStatistics,
            'activity_types' => $activityTypes,
            'activity_statuses' => $activityStatuses,
            'workshop_statuses' => $workshopStatuses,
            'activities' => $showActivities
                ? $this->loadActivities($departmentId, $activityTypes, $activityStatuses)
                : [],
            'workshop_tickets' => $showWorkshop
                ? $this->loadWorkshopTickets($departmentId, $workshopStatuses)
                : [],
            'statistics' => $showStatistics
                ? $this->buildStatistics($departmentId, $activityTypes, $activityStatuses, $workshopStatuses)
                : null,
        ];
    }

    /**
     * @param list<string> $allowedTypes
     * @param list<string> $allowedStatuses
     *
     * @return list<array<string, mixed>>
     */
    private function loadActivities(string $departmentId, array $allowedTypes, array $allowedStatuses): array
    {
        if ($allowedTypes === [] || $allowedStatuses === []) {
            return [];
        }

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(Activity::class, 'a')
            ->where('a.departmentId = :departmentId')
            ->andWhere('a.deletedAt IS NULL')
            ->andWhere('a.status IN (:statuses)')
            ->andWhere('a.type IN (:allowedTypes)')
            ->setParameter('departmentId', $departmentId)
            ->setParameter('statuses', $allowedStatuses)
            ->setParameter('allowedTypes', $allowedTypes)
            ->orderBy('a.usageStart', 'ASC');

        $own = $qb->getQuery()->getResult();

        $invitedTypes = array_values(array_intersect(['camp', 'event'], $allowedTypes));
        $invited = [];
        if ($invitedTypes !== []) {
            $invitedQb = $this->entityManager->createQueryBuilder();
            $invitedQb->select('a')
                ->from(Activity::class, 'a')
                ->where('a.departmentId != :departmentId')
                ->andWhere('a.deletedAt IS NULL')
                ->andWhere('a.type IN (:invitedTypes)')
                ->andWhere('a.status IN (:statuses)')
                ->setParameter('departmentId', $departmentId)
                ->setParameter('invitedTypes', $invitedTypes)
                ->setParameter('statuses', $allowedStatuses);

            foreach ($invitedQb->getQuery()->getResult() as $candidate) {
                if (!$candidate instanceof Activity) {
                    continue;
                }
                if (!$this->activityAccess->isDepartmentInviteAccepted($candidate, $departmentId)) {
                    continue;
                }
                $invited[] = $candidate;
            }
        }

        $merged = [];
        foreach (array_merge($own, $invited) as $activity) {
            if (!$activity instanceof Activity) {
                continue;
            }
            $merged[$activity->getId()] = $activity;
        }

        $departmentIds = array_values(array_unique(array_map(
            static fn (Activity $a) => $a->getDepartmentId(),
            $merged,
        )));
        $context = $this->preloadDepartmentContext($departmentIds);
        $context['venuesById'] = $this->preloadVenueAddresses($merged);

        $rows = [];
        foreach ($merged as $activity) {
            $rows[] = $this->serializeActivity($activity, $context);
        }

        return $rows;
    }

    /**
     * @param list<string> $departmentIds
     *
     * @return array{
     *   deptNames: array<string, string>,
     *   groupsByDept: array<string, array<string, array{id: string, name: string, parent_id: ?string}>>
     * }
     */
    private function preloadDepartmentContext(array $departmentIds): array
    {
        $deptNames = [];
        $groupsByDept = [];

        foreach ($departmentIds as $deptId) {
            $department = $this->entityManager->getRepository(Department::class)->find($deptId);
            $deptNames[$deptId] = $department?->getName() ?? '';

            $groups = $this->entityManager->getRepository(Group::class)->findBy(['departmentId' => $deptId]);
            $groupsByDept[$deptId] = [];
            foreach ($groups as $group) {
                if (!$group instanceof Group) {
                    continue;
                }
                $groupsByDept[$deptId][$group->getId()] = [
                    'id' => (string) $group->getId(),
                    'name' => $group->getName(),
                    'parent_id' => $group->getParentId(),
                ];
            }
        }

        return ['deptNames' => $deptNames, 'groupsByDept' => $groupsByDept];
    }

    /**
     * @param array<string, Activity> $activities
     *
     * @return array<string, Address>
     */
    private function preloadVenueAddresses(array $activities): array
    {
        $venueIds = [];
        foreach ($activities as $activity) {
            $venueId = $activity->getVenueAddressId();
            if ($venueId !== null && $venueId !== '') {
                $venueIds[] = $venueId;
            }
        }

        if ($venueIds === []) {
            return [];
        }

        $venuesById = [];
        foreach ($this->entityManager->getRepository(Address::class)->findBy(['id' => array_values(array_unique($venueIds))]) as $address) {
            if (!$address instanceof Address) {
                continue;
            }
            $venuesById[(string) $address->getId()] = $address;
        }

        return $venuesById;
    }

    private function formatVenueLabel(?Address $address): ?string
    {
        if ($address === null) {
            return null;
        }

        $nameParts = array_values(array_filter([
            trim((string) ($address->getName() ?? '')),
            trim((string) ($address->getCompany() ?? '')),
        ], static fn (string $part) => $part !== ''));
        $head = implode(' · ', $nameParts);
        $city = trim($address->getCityLine());
        if ($head !== '' && $city !== '') {
            return $head . ', ' . $city;
        }
        if ($head !== '') {
            return $head;
        }
        if ($city !== '') {
            return $city;
        }

        $full = trim($address->getFullAddress());

        return $full !== '' ? $full : null;
    }

    private function resolveVenueLabel(Activity $activity, array $context): ?string
    {
        $venueId = $activity->getVenueAddressId();
        if ($venueId === null || $venueId === '') {
            return null;
        }

        $venuesById = $context['venuesById'] ?? [];
        $venue = $venuesById[$venueId] ?? $activity->getVenueAddress();

        return $this->formatVenueLabel($venue instanceof Address ? $venue : null);
    }

    /**
     * @param array{
     *   deptNames: array<string, string>,
     *   groupsByDept: array<string, array<string, array{id: string, name: string, parent_id: ?string}>>,
     *   venuesById?: array<string, Address>
     * } $context
     *
     * @return list<array{label: string, level: int}>
     */
    private function buildGroupPathLines(
        Activity $activity,
        array $context,
    ): array {
        if ($activity->getType() === 'external') {
            return [];
        }

        $deptId = $activity->getDepartmentId();
        $departmentName = trim($context['deptNames'][$deptId] ?? '');
        $lines = [['label' => $departmentName !== '' ? $departmentName : '–', 'level' => 0]];

        $groupId = $activity->getGroupId();
        if ($groupId === null || $groupId === '') {
            return $lines;
        }

        $groupsById = $context['groupsByDept'][$deptId] ?? [];
        $chain = [];
        $current = $groupId;
        $seen = [];
        while ($current !== null && $current !== '' && !isset($seen[$current])) {
            $seen[$current] = true;
            if (!isset($groupsById[$current])) {
                break;
            }
            $chain[] = $groupsById[$current];
            $current = $groupsById[$current]['parent_id'];
        }

        if ($chain === []) {
            $group = $activity->getGroup();
            $fallback = trim((string) ($group?->getName() ?? ''));
            if ($fallback !== '') {
                $lines[] = ['label' => $fallback, 'level' => 1];
            }

            return $lines;
        }

        foreach (array_reverse($chain) as $index => $group) {
            $name = trim((string) ($group['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $lines[] = ['label' => $name, 'level' => $index + 1];
        }

        return $lines;
    }

    /**
     * @param list<string> $allowedStatuses
     *
     * @return list<array<string, mixed>>
     */
    private function loadWorkshopTickets(string $departmentId, array $allowedPhases): array
    {
        if ($allowedPhases === []) {
            return [];
        }

        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('t')
            ->from(WorkshopTicket::class, 't')
            ->where('t.departmentId = :departmentId')
            ->setParameter('departmentId', $departmentId)
            ->orderBy('t.createdAt', 'DESC');

        $phaseSet = array_values(array_filter(
            $allowedPhases,
            static fn (string $p) => $p !== 'triage',
        ));
        $includeTriage = \in_array('triage', $allowedPhases, true);

        if ($includeTriage && $phaseSet !== []) {
            $qb->andWhere(
                '(t.strategy = :triageStrategy AND (t.phase IS NULL OR t.phase NOT IN (:terminalPhases))) OR t.phase IN (:phases)',
            )
                ->setParameter('triageStrategy', WorkshopTicket::STRATEGY_TRIAGE)
                ->setParameter('terminalPhases', [WorkshopTicket::PHASE_COMPLETED, WorkshopTicket::PHASE_CANCELLED])
                ->setParameter('phases', $phaseSet);
        } elseif ($includeTriage) {
            $qb->andWhere(
                't.strategy = :triageStrategy AND (t.phase IS NULL OR t.phase NOT IN (:terminalPhases))',
            )
                ->setParameter('triageStrategy', WorkshopTicket::STRATEGY_TRIAGE)
                ->setParameter('terminalPhases', [WorkshopTicket::PHASE_COMPLETED, WorkshopTicket::PHASE_CANCELLED]);
        } else {
            $qb->andWhere('t.phase IN (:phases)')
                ->setParameter('phases', $phaseSet);
        }

        $rows = [];
        foreach ($qb->getQuery()->getResult() as $ticket) {
            if (!$ticket instanceof WorkshopTicket) {
                continue;
            }
            $displayPhase = $ticket->getDisplayPhase();
            if (!\in_array($displayPhase, $allowedPhases, true)) {
                continue;
            }
            $rows[] = $this->serializeWorkshopTicket($ticket);
        }

        return $rows;
    }

    /**
     * Zähler für Statistik-Leiste (ohne Datumsfilter der Anzeige-Liste).
     *
     * @param list<string> $activityTypes
     * @param list<string> $activityStatuses
     * @param list<string> $workshopStatuses
     *
     * @return array{activities_by_status: array<string, int>, workshop_by_phase: array<string, int>}
     */
    private function buildStatistics(
        string $departmentId,
        array $activityTypes,
        array $activityStatuses,
        array $workshopStatuses,
    ): array {
        $activitiesByStatus = [];
        foreach ($activityStatuses as $status) {
            $activitiesByStatus[$status] = 0;
        }

        if ($activityTypes !== [] && $activityStatuses !== []) {
            foreach ($this->loadActivities($departmentId, $activityTypes, $activityStatuses) as $row) {
                $status = (string) ($row['status'] ?? '');
                if (\array_key_exists($status, $activitiesByStatus)) {
                    ++$activitiesByStatus[$status];
                }
            }
        }

        $workshopByPhase = [];
        foreach ($workshopStatuses as $phase) {
            $workshopByPhase[$phase] = 0;
        }

        if ($workshopStatuses !== []) {
            foreach ($this->loadWorkshopTickets($departmentId, $workshopStatuses) as $row) {
                $phase = (string) ($row['display_phase'] ?? '');
                if (\array_key_exists($phase, $workshopByPhase)) {
                    ++$workshopByPhase[$phase];
                }
            }
        }

        return [
            'activities_by_status' => $activitiesByStatus,
            'workshop_by_phase' => $workshopByPhase,
        ];
    }

    /**
     * @param array{
     *   deptNames: array<string, string>,
     *   groupsByDept: array<string, array<string, array{id: string, name: string, parent_id: ?string}>>,
     *   venuesById?: array<string, Address>
     * } $context
     *
     * @return array<string, mixed>
     */
    private function serializeActivity(Activity $activity, array $context): array
    {
        $activityPublicEntry = $this->publicCodeService->getActiveActivityPublicCode((string) $activity->getId());
        $activityPublicCode = $activityPublicEntry?->getPublicCode();

        return [
            'id' => $activity->getId(),
            'name' => $activity->getName(),
            'type' => $activity->getType(),
            'status' => $activity->getStatus(),
            'group_id' => $activity->getGroupId(),
            'group_path' => $this->buildGroupPathLines($activity, $context),
            'venue_address_id' => $activity->getVenueAddressId(),
            'venue_label' => $this->resolveVenueLabel($activity, $context),
            'usage_start' => $activity->getUsageStart()?->format('c'),
            'usage_end' => $activity->getUsageEnd()?->format('c'),
            'planning_start' => $activity->getPlanningStart()?->format('c'),
            'planning_end' => $activity->getPlanningEnd()?->format('c'),
            'public_code' => $activityPublicCode,
            'public_url' => $activityPublicCode
                ? $this->publicCodeService->buildQrUrl($activityPublicCode)
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeWorkshopTicket(WorkshopTicket $ticket): array
    {
        $material = $ticket->getMaterialItem();
        $workshopPublicEntry = $this->publicCodeService->getActiveWorkshopPublicCode((string) $ticket->getId());
        $workshopPublicCode = $workshopPublicEntry?->getPublicCode();

        return [
            'id' => $ticket->getId(),
            'title' => $ticket->getTitle(),
            'priority' => $ticket->getPriority(),
            'priority_label' => $ticket->getPriorityLabel(),
            'display_phase' => $ticket->getDisplayPhase(),
            'phase' => $ticket->getPhase(),
            'phase_label' => $ticket->getPhaseLabel() ?? ($ticket->getDisplayPhase() === 'triage' ? 'Triage' : null),
            'strategy' => $ticket->getStrategy(),
            'status' => $ticket->getStatus(),
            'status_label' => $ticket->getStatusLabel(),
            'created_at' => $ticket->getCreatedAt()->format('c'),
            'material_item' => [
                'id' => $material->getId(),
                'name' => $material->getName(),
            ],
            'public_code' => $workshopPublicCode,
            'public_url' => $workshopPublicCode
                ? $this->publicCodeService->buildQrUrl($workshopPublicCode)
                : null,
        ];
    }
}
