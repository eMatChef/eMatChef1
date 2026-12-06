<?php

namespace App\Service\Grossanlass;

use App\Entity\Activity;
use App\Entity\ActivityGrossanlassConfig;
use App\Entity\Department;
use App\Entity\DepartmentCalendarPeriod;
use App\Entity\DepartmentGrossanlassConfig;
use App\Entity\Membership;
use App\Entity\Organisation;
use App\Entity\User;
use App\Repository\DepartmentRepository;
use App\Service\Accounting\AccountingCostCenterBootstrapService;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\AuditLogger;
use App\Service\InboxMessageService;
use App\Service\OrganisationUserPickerFilter;
use App\Service\Public\PublicCodeService;
use App\Service\VerificationEmailService;
use App\Service\Workshop\WorkshopSparePartsCategoryBootstrapService;
use Doctrine\ORM\EntityManagerInterface;

class GrossanlassDepartmentCreateService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DepartmentRepository $departmentRepository,
        private AccountingCostCenterBootstrapService $accountingCostCenterBootstrap,
        private WorkshopSparePartsCategoryBootstrapService $workshopSparePartsCategoryBootstrap,
        private GrossanlassProcurementCategoryBootstrapService $procurementCategoryBootstrap,
        private PublicCodeService $publicCodeService,
        private VerificationEmailService $verificationEmailService,
        private InboxMessageService $inboxMessageService,
        private AuditLogger $auditLogger,
        private AdminCapabilityChecker $adminCapabilityChecker,
    ) {}

    /**
     * @param array<string, mixed> $data
     *
     * @return array{department: Department, config: DepartmentGrossanlassConfig, chief_mw_user: ?User}
     */
    public function create(User $currentUser, array $data): array
    {
        if (!isset($data['name'], $data['organisation_id'], $data['planned_event_start'])
            || trim((string) ($data['planned_event_end'] ?? '')) === ''
        ) {
            throw new \InvalidArgumentException('Name, organisation_id, planned_event_start und planned_event_end sind erforderlich');
        }
        $firstRole = (string) ($data['first_role'] ?? 'ga-mw');
        if (!\in_array($firstRole, ['ga-mw', 'ga-dc'], true)) {
            throw new \InvalidArgumentException('Erste Person: nur ga-mw oder ga-dc');
        }
        if (empty($data['chief_mw_user_id'])) {
            throw new \InvalidArgumentException('Eine erste Person (Materialchef oder OK-Leitung) ist erforderlich');
        }

        if (!$this->adminCapabilityChecker->hasGlobalAdminRole($currentUser)) {
            throw new \RuntimeException('Zugriff verweigert');
        }

        $organisation = $this->entityManager->getRepository(Organisation::class)->find($data['organisation_id']);
        if (!$organisation) {
            throw new \InvalidArgumentException('Organisation nicht gefunden');
        }
        if (!OrganisationUserPickerFilter::isVisibleForUserPickers($organisation)) {
            throw new \InvalidArgumentException('Organisation nicht verfuegbar');
        }
        // Organisationsebene braucht eine Organisations-Zuweisung; unter einem Parent genügt dessen Verwaltungsbereich.
        if (empty($data['parent_id']) && !$this->adminCapabilityChecker->canAdministerOrganisation($currentUser, $organisation->getId())) {
            throw new \RuntimeException('Zugriff verweigert');
        }

        $parent = null;
        if (!empty($data['parent_id'])) {
            $parent = $this->departmentRepository->find($data['parent_id']);
            if (!$parent) {
                throw new \InvalidArgumentException('Parent Department nicht gefunden');
            }
            if (!$this->adminCapabilityChecker->canAccessDepartment($currentUser, $parent->getId())) {
                throw new \RuntimeException('Zugriff verweigert');
            }
            if ($parent->getOrganisationId() !== $organisation->getId()) {
                throw new \InvalidArgumentException('Parent Department muss zur gleichen Organisation gehören');
            }
        }

        $plannedStart = $this->parseDate((string) $data['planned_event_start'], false);
        $plannedEnd = $this->parseDate((string) $data['planned_event_end'], true);

        if ($plannedEnd < $plannedStart) {
            throw new \InvalidArgumentException('Anlassdatum bis muss am oder nach Anlassdatum von liegen');
        }

        $departmentName = trim((string) $data['name']);
        if ($departmentName === '') {
            throw new \InvalidArgumentException('Name ist erforderlich');
        }
        $conflict = $this->departmentRepository->findConflictingByOrganisationAndName(
            $organisation->getId(),
            $departmentName,
        );
        if ($conflict instanceof Department) {
            throw new \InvalidArgumentException(
                'Ein Department mit diesem oder einem sehr ähnlichen Namen existiert bereits: «' . $conflict->getName() . '»',
                409,
            );
        }

        $chiefMwUser = null;
        if (!empty($data['chief_mw_user_id'])) {
            $chiefMwUser = $this->entityManager->getRepository(User::class)->find($data['chief_mw_user_id']);
            if (!$chiefMwUser) {
                throw new \InvalidArgumentException('Chief-MW User nicht gefunden');
            }
            if ($chiefMwUser->hasSuperAdminProfile()) {
                throw new \InvalidArgumentException('Superadmin-Konten sind keiner Abteilung zuordenbar');
            }
        }

        return $this->entityManager->wrapInTransaction(function () use (
            $currentUser,
            $organisation,
            $parent,
            $plannedStart,
            $plannedEnd,
            $chiefMwUser,
            $departmentName,
            $firstRole,
        ) {
            $department = new Department();
            $department->setName($departmentName);
            $department->setOrganisation($organisation);
            $department->setIsGrossanlass(true);
            if ($parent) {
                $department->setParent($parent);
            }
            $this->entityManager->persist($department);

            $config = new DepartmentGrossanlassConfig();
            $config->setDepartment($department);
            $config->setStatus(DepartmentGrossanlassConfig::STATUS_DRAFT);
            $config->setStrukturModus(DepartmentGrossanlassConfig::STRUKTUR_OFFEN);
            $config->setPlannedEventStart($plannedStart);
            $config->setPlannedEventEnd($plannedEnd);
            $this->entityManager->persist($config);
            $department->setGrossanlassConfig($config);

            $this->seedEventCalendarPeriod($department, $plannedStart, $plannedEnd, $currentUser->getId());

            $activity = new Activity();
            $activity->setDepartment($department);
            $activity->setName($department->getName());
            $activity->setType('grossanlass');
            $activity->setStatus(Activity::STATUS_DRAFT);
            $activity->setUsageStart($plannedStart);
            $activity->setUsageEnd($plannedEnd);
            $activity->setCreatedByUser($currentUser);
            $activity->setResponsibleUser($currentUser);
            $activity->setNo(1);
            $this->entityManager->persist($activity);

            $activityConfig = new ActivityGrossanlassConfig();
            $activityConfig->setActivity($activity);
            $activityConfig->setGrossanlassRole(ActivityGrossanlassConfig::ROLE_ANLASS);
            $this->entityManager->persist($activityConfig);

            $config->setMainActivity($activity);

            $this->entityManager->flush();

            $this->accountingCostCenterBootstrap->ensureDefaultCostCenters($this->entityManager, $department);
            $this->workshopSparePartsCategoryBootstrap->ensure($department);
            $this->procurementCategoryBootstrap->ensureForDepartment($department);
            $this->publicCodeService->ensureActivityPublicCode($activity, $currentUser->getId());

            if ($chiefMwUser) {
                $membership = new Membership();
                $membership->setUser($chiefMwUser);
                $membership->setDepartment($department);
                $membership->setRole($firstRole);
                $membership->setIsPrimary(true);

                $this->auditLogger->log(
                    'membership',
                    AuditLogger::buildMembershipEntityId($chiefMwUser->getId(), $department->getId()),
                    'membership_created',
                    $currentUser,
                    $chiefMwUser,
                    $department,
                    [
                        'role' => ['old' => null, 'new' => $firstRole],
                        'is_primary' => ['old' => null, 'new' => true],
                    ]
                );

                $this->entityManager->persist($membership);
                $this->entityManager->flush();
                $this->inboxMessageService->pruneDepartmentInvitesForExistingMember($chiefMwUser, $department);
            }

            $this->entityManager->flush();

            return [
                'department' => $department,
                'config' => $config,
                'chief_mw_user' => $chiefMwUser,
            ];
        });
    }

    public function notifyChiefMw(User $adder, Department $department, DepartmentGrossanlassConfig $config, User $chiefMw, string $role = 'ga-mw'): void
    {
        $profile = $chiefMw->getProfile();
        if ($profile && filter_var($profile->getEmail(), FILTER_VALIDATE_EMAIL)) {
            $adderName = trim((string) ($adder->getProfile()?->getDisplayName() ?? ''));
            if ($adderName === '') {
                $adderName = 'Ein Teammitglied';
            }
            try {
                $this->verificationEmailService->sendDepartmentMemberAddedEmail(
                    $profile->getEmail(),
                    $profile->getDisplayName(),
                    $adderName,
                    $department->getName(),
                    $role === 'ga-dc' ? 'OK-Leitung' : 'Materialchef',
                    $department->getId(),
                    true,
                    $profile->getLanguage()
                );
            } catch (\Throwable) {
            }
        }

        $this->inboxMessageService->notifyGrossanlassMwAssigned(
            $chiefMw,
            $department,
            $config,
            $adder->getId(),
            $role,
        );
    }

    private function seedEventCalendarPeriod(
        Department $department,
        \DateTime $plannedStart,
        \DateTime $plannedEnd,
        string $createdByUserId,
    ): void {
        $period = new DepartmentCalendarPeriod();
        $period->setDepartmentId($department->getId());
        $period->setLabel(DepartmentCalendarPeriod::LABEL_GROSSANLASS);
        $period->setName($department->getName());
        $period->setStartDate((clone $plannedStart)->setTime(0, 0, 0));
        $period->setEndDate((clone $plannedEnd)->setTime(0, 0, 0));
        $period->setCreatedByUserId($createdByUserId);
        $this->entityManager->persist($period);
    }

    private function parseDate(string $value, bool $endOfDay): \DateTime
    {
        $value = trim($value);
        $formats = ['Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s', 'Y-m-d'];
        foreach ($formats as $format) {
            $dt = \DateTime::createFromFormat($format, $value);
            if ($dt instanceof \DateTime) {
                if ($format === 'Y-m-d') {
                    $dt->setTime($endOfDay ? 23 : 0, $endOfDay ? 59 : 0, $endOfDay ? 59 : 0);
                }

                return $dt;
            }
        }

        try {
            $dt = new \DateTime($value);
            if (strlen($value) === 10) {
                $dt->setTime($endOfDay ? 23 : 0, $endOfDay ? 59 : 0, $endOfDay ? 59 : 0);
            }

            return $dt;
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('Ungültiges Datum: ' . $value, 0, $e);
        }
    }
}
