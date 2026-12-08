<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AdminJoinRequest;
use App\Entity\Department;
use App\Entity\JoinRequest;
use App\Entity\Membership;
use App\Entity\Organisation;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * E-Mail an MW/DC und Org-Admins bei offenen Join-/Support-Anfragen.
 */
final class JoinRequestManagerNotificationService implements JoinRequestNotifier
{

    public function __construct(
        private EntityManagerInterface $entityManager,
        private VerificationEmailService $verificationEmailService,
        private AdminCapabilityChecker $adminCapabilityChecker,
        private MembershipNotificationEmailResolver $notificationEmails,
        private LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')]
        private string $frontendUrl,
    ) {
    }

    public function notifyJoinRequestCreated(JoinRequest $joinRequest): void
    {
        $department = $joinRequest->getDepartment();
        if (!$department) {
            return;
        }

        $requesterProfile = $joinRequest->getUser()?->getProfile();
        $requesterName = $requesterProfile?->getDisplayName() ?? 'Unbekannt';
        $requesterEmail = $requesterProfile?->getEmail() ?? '';
        $reviewUrl = $this->buildDepartmentUsersSettingsUrl($department->getId());

        foreach ($this->collectDepartmentManagerRecipients($department) as $recipient) {
            try {
                $this->verificationEmailService->sendJoinRequestManagerNotification(
                    $recipient['email'],
                    $recipient['name'],
                    $requesterName,
                    $requesterEmail,
                    $department->getName(),
                    $department->getOrganisation()->getName(),
                    $joinRequest->getMessage(),
                    $reviewUrl,
                    $recipient['locale'] ?? null,
                );
            } catch (\Throwable $e) {
                $this->logger->warning('Join-Request-Benachrichtigung fehlgeschlagen', [
                    'recipient' => $recipient['email'],
                    'join_request_id' => $joinRequest->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function notifyMiDataManagerJoined(User $user, Department $department): void
    {
        $profile = $user->getProfile();
        $memberName = $profile?->getDisplayName() ?? 'Unbekannt';
        $memberEmail = $profile?->getEmail() ?? '';
        $reviewUrl = $this->buildDepartmentUsersSettingsUrl($department->getId());

        foreach ($this->collectDepartmentManagerRecipients($department) as $recipient) {
            if ($memberEmail !== '' && strcasecmp($recipient['email'], $memberEmail) === 0) {
                continue;
            }
            try {
                $this->verificationEmailService->sendJoinRequestManagerNotification(
                    $recipient['email'],
                    $recipient['name'],
                    $memberName,
                    $memberEmail,
                    $department->getName(),
                    $department->getOrganisation()->getName(),
                    null,
                    $reviewUrl,
                    $recipient['locale'] ?? null,
                    'join_request.midata_manager_joined',
                );
            } catch (\Throwable $e) {
                $this->logger->warning('MiData-Beitrittsbenachrichtigung fehlgeschlagen', [
                    'recipient' => $recipient['email'],
                    'department_id' => $department->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function notifyMiDataDepartmentCreated(User $user, Department $department): void
    {
        $profile = $user->getProfile();
        $organisation = $department->getOrganisation();
        $reviewUrl = rtrim($this->frontendUrl, '/') . '/admin-dashboard/verwaltung/departments';

        foreach ($this->collectSupportAdminRecipients($organisation->getId()) as $recipient) {
            try {
                $this->verificationEmailService->sendAdminJoinRequestManagerNotification(
                    $recipient['email'],
                    $recipient['name'],
                    $profile?->getDisplayName() ?? 'Unbekannt',
                    $profile?->getEmail() ?? '',
                    $department->getName(),
                    $organisation->getName(),
                    $department->getParent()?->getName(),
                    null,
                    $reviewUrl,
                    $recipient['locale'] ?? null,
                    'admin_join_request.midata_department_created',
                );
            } catch (\Throwable $e) {
                $this->logger->warning('Benachrichtigung über neue MiData-Abteilung fehlgeschlagen', [
                    'recipient' => $recipient['email'],
                    'department_id' => $department->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function notifyAdminJoinRequestCreated(AdminJoinRequest $adminRequest): void
    {
        $requesterProfile = $adminRequest->getUser()?->getProfile();
        $requesterName = $requesterProfile?->getDisplayName() ?? 'Unbekannt';
        $requesterEmail = $requesterProfile?->getEmail() ?? '';

        $orgName = 'Unbekannt';
        $orgId = $adminRequest->getRequestedOrganisationId();
        if ($orgId !== null && $orgId !== '') {
            $org = $this->entityManager->getRepository(Organisation::class)->find($orgId);
            if ($org) {
                $orgName = $org->getName();
            }
        }

        $reviewUrl = rtrim($this->frontendUrl, '/') . '/admin-dashboard/verwaltung/support-requests';
        $parentDept = null;
        $parentDeptName = null;
        $parentDeptId = $adminRequest->getRequestedParentDepartmentId();
        if ($parentDeptId !== null && $parentDeptId !== '') {
            $parentDept = $this->entityManager->getRepository(Department::class)->find($parentDeptId);
            $parentDeptName = $parentDept?->getName();
        }

        $recipients = $this->collectSupportAdminRecipients($orgId);
        // The whole chain above the requested Abteilung (Region, Kanton, …); the depth limit guards against cycles.
        for ($depth = 0; $parentDept instanceof Department && $depth < 8; $depth++, $parentDept = $parentDept->getParent()) {
            foreach ($this->collectDepartmentManagerRecipients($parentDept) as $email => $recipient) {
                $recipients[$email] = $recipient;
            }
        }

        foreach ($recipients as $recipient) {
            try {
                $this->verificationEmailService->sendAdminJoinRequestManagerNotification(
                    $recipient['email'],
                    $recipient['name'],
                    $requesterName,
                    $requesterEmail,
                    $adminRequest->getRequestedDepartmentName(),
                    $orgName,
                    $parentDeptName,
                    $adminRequest->getMessage(),
                    $reviewUrl,
                    $recipient['locale'] ?? null,
                );
            } catch (\Throwable $e) {
                $this->logger->warning('Admin-Join-Request-Benachrichtigung fehlgeschlagen', [
                    'recipient' => $recipient['email'],
                    'admin_join_request_id' => $adminRequest->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @return array<string, array{email: string, name: string, locale: ?string}>
     */
    private function collectDepartmentManagerRecipients(Department $department): array
    {
        $memberships = $this->entityManager->getRepository(Membership::class)->findBy([
            'departmentId' => $department->getId(),
        ]);

        $recipients = [];
        foreach ($memberships as $membership) {
            if (!DepartmentPermissionMatrix::allows($membership->getRole(), DepartmentPermission::JOIN_REQUESTS_MANAGE)) {
                continue;
            }
            $user = $membership->getUser();
            $profile = $user?->getProfile();
            $email = $this->notificationEmails->effectiveEmail($membership);
            if (!$profile || $email === '') {
                continue;
            }
            $recipients[$email] = [
                'email' => $email,
                'name' => $profile->getDisplayName(),
                'locale' => $profile->getLanguage(),
            ];
        }

        return $recipients;
    }

    /**
     * @return array<string, array{email: string, name: string, locale: ?string}>
     */
    private function collectSupportAdminRecipients(?string $organisationId): array
    {
        $users = $this->entityManager->getRepository(User::class)
            ->createQueryBuilder('u')
            ->innerJoin('u.profile', 'p')
            ->addSelect('p')
            ->where('u.state = :active')
            ->setParameter('active', 'active')
            ->getQuery()
            ->getResult();

        $recipients = [];
        foreach ($users as $user) {
            if (!$user instanceof User) {
                continue;
            }
            if (!$this->adminCapabilityChecker->can($user, 'support_requests.assign')) {
                continue;
            }
            // Without a known organisation (e.g. MiData Bund not mapped) only the superadmins are informed.
            if (($organisationId === null || $organisationId === '') && !$this->adminCapabilityChecker->isSuperAdmin($user)) {
                continue;
            }
            if (!$this->adminCapabilityChecker->canAccessOrganisation($user, $organisationId)) {
                continue;
            }
            $profile = $user->getProfile();
            if (!$profile || $profile->getEmail() === '') {
                continue;
            }
            $email = strtolower($profile->getEmail());
            $recipients[$email] = [
                'email' => $email,
                'name' => $profile->getDisplayName(),
                'locale' => $profile->getLanguage(),
            ];
        }

        return $recipients;
    }

    private function buildDepartmentUsersSettingsUrl(string $departmentId): string
    {
        return rtrim($this->frontendUrl, '/') . '/' . $departmentId . '/dep/settings/users';
    }
}
