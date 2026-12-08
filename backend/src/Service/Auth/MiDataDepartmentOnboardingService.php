<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\AdminJoinRequest;
use App\Entity\AdminJoinRequestEvent;
use App\Entity\Department;
use App\Entity\MiDataDepartmentOnboarding;
use App\Entity\MiDataMembershipCandidate;
use App\Entity\Membership;
use App\Entity\User;
use App\Repository\ExternalIdentityRepository;
use App\Repository\ExternalStructureIdentityRepository;
use App\Repository\MiDataDepartmentOnboardingRepository;
use App\Repository\MiDataMembershipCandidateRepository;
use App\Service\JoinRequestNotifier;
use App\Service\Support\UnassignedUserSupportQueue;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Offers verified MiData Abteilungen (Materialwart → mw, Abteilungsleitung → dc) to set up or join, also when the user
 * already has memberships. A missing Abteilung is set up from MiData and the organisation admins are informed; only a
 * structure conflict becomes a request to the admins with the verified evidence.
 * Ordinary members become candidates too; they ask the department's mw/dc to join, or are reserved until the
 * Abteilung exists.
 *
 * The OAuth callback stores scoped offers (verified) and, for the search mode, unverified candidates taken from
 * userinfo, one per Abteilung with its best supported role. Setting up an Abteilung always happens in a later OAuth
 * callback with a fresh access token, so role and structure are verified again. /api/roles is loaded at most once
 * per callback.
 */
final class MiDataDepartmentOnboardingService
{
    public const OFFER_TTL_SECONDS = 86400;
    /** Up to this many relevant Abteilungen are verified at login; more switch to the search mode. */
    public const DIRECT_OFFER_LIMIT = 10;
    public const SEARCH_RESULT_LIMIT = 10;
    /** Group lookups per login to find the Abteilung of an ordinary member's role (sub-groups such as Stufen). */
    public const MEMBER_GROUP_LOOKUP_LIMIT = 20;
    public const RESERVATION_TTL = '+1 year';
    private const ABTEILUNG_GROUP_TYPE = 'Group::Abteilung';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MiDataDepartmentOnboardingRepository $onboardings,
        private readonly MiDataMembershipCandidateRepository $candidates,
        private readonly ExternalIdentityRepository $externalIdentities,
        private readonly ExternalStructureIdentityRepository $structureIdentities,
        private readonly MiDataMaterialwartVerifier $verifier,
        private readonly MiDataDepartmentStructureProvisioner $provisioner,
        private readonly UnassignedUserSupportQueue $supportQueue,
        private readonly LoggerInterface $logger,
        private readonly DepartmentJoinFlowService $joinFlow,
        private readonly MiDataDepartmentMembershipVerifier $membershipVerifier,
        private readonly HitobitoGroupLookup $groupLookup,
        private readonly JoinRequestNotifier $notifications,
    ) {}

    /**
     * @return int number of verified offers created or refreshed
     */
    public function offerFromOAuthCallback(User $user, HitobitoOAuthSession $session): int
    {
        if ($session->provider !== 'midata' || $session->userInfo->subject === '') {
            return 0;
        }

        // Userinfo only nominates candidates (one per Abteilung, best supported role); the verifier decides with the JSON:API.
        $personId = $session->userInfo->subject;
        $candidates = [];
        foreach ($session->userInfo->roles as $role) {
            if ($role->personId !== $personId || !MiDataSupportedRoleCatalog::isSupported($role->type)) {
                continue;
            }
            $current = $candidates[$role->groupId] ?? null;
            if ($current === null && $this->isMemberOfMappedDepartment($user, $role->groupId)) {
                continue;
            }
            if ($current === null || MiDataSupportedRoleCatalog::outranks($role->type, $current['role_class'])) {
                $candidates[$role->groupId] = ['role_class' => $role->type, 'name' => (string) $role->groupName];
            }
        }
        $this->refreshCandidates($user, $candidates + $this->nominateMemberCandidates($user, $session, $candidates));

        // Up to the limit every Abteilung is verified. Beyond it the search mode applies; only a manageable number
        // of top-priority (mw) Abteilungen is still verified directly, never the long tail of dc roles.
        $direct = array_keys($candidates);
        if (count($candidates) > self::DIRECT_OFFER_LIMIT) {
            $direct = array_keys(array_filter(
                $candidates,
                static fn (array $candidate): bool => MiDataSupportedRoleCatalog::membershipRole($candidate['role_class']) === 'dep-mw',
            ));
            if (count($direct) > self::DIRECT_OFFER_LIMIT) {
                $direct = [];
            }
        }

        $offered = 0;
        $verifiedOffers = [];
        $roles = null;
        if ($direct !== []) {
            try {
                $roles = $this->verifier->loadRoles($session, $personId);
            } catch (HitobitoApiException) {
                $this->logOfferSkipped($user, '*', 'roles_unavailable');
            }
        }
        foreach ($roles === null ? [] : $direct as $groupId) {
            $verification = $this->verifier->verify($session, $personId, (string) $groupId, null, $roles);
            $blocker = $this->verifiedOfferBlocker($verification);
            if ($blocker !== null) {
                $this->logOfferSkipped($user, (string) $groupId, $blocker);
                continue;
            }

            $verifiedOffers[] = [$this->upsertOffer($user, $verification), $verification];
            $offered++;
        }
        $this->entityManager->flush();
        $this->autoAssignUnassignedUser($user, $session, $verifiedOffers);

        return $offered;
    }

    /**
     * A user without any membership is assigned directly when exactly one verified offer has the best role priority
     * (one mw, or a single dc when no mw exists). Several equal offers stay a manual choice; the search mode and the
     * long tail of dc roles never reach this point because they are not verified at login.
     *
     * @param list<array{0: MiDataDepartmentOnboarding, 1: MiDataMaterialwartVerification}> $verifiedOffers
     */
    private function autoAssignUnassignedUser(User $user, HitobitoOAuthSession $session, array $verifiedOffers): void
    {
        if (
            $verifiedOffers === []
            || !$this->identityMatchesSession($user, $session, $session->userInfo->subject)
            || $this->entityManager->getRepository(Membership::class)->count(['userId' => $user->getId()]) > 0
        ) {
            return;
        }

        $best = min(array_map(
            static fn (array $offer): int => MiDataSupportedRoleCatalog::priority($offer[1]->role->type),
            $verifiedOffers,
        ));
        $top = array_values(array_filter(
            $verifiedOffers,
            static fn (array $offer): bool => MiDataSupportedRoleCatalog::priority($offer[1]->role->type) === $best,
        ));
        if (count($top) !== 1) {
            $this->logOfferSkipped($user, '*', 'auto_assign_ambiguous');

            return;
        }

        [$onboarding, $verification] = $top[0];
        // A conflict is only logged here; the user can still ask the admins from the offer.
        $outcome = $this->provisionVerifiedOffer($user, $onboarding, $verification, false);
        $this->logger->info('MiData auto-assignment finished', [
            'user_id' => $user->getId(),
            'status' => $outcome->status->value,
            'reason' => $outcome->reason,
        ]);
    }

    /**
     * Verified offers the user may still act on, mw before dc and then by name; departments the user already
     * belongs to are left out.
     *
     * @return list<MiDataDepartmentOnboarding>
     */
    public function listOpenOffers(User $user): array
    {
        $offers = array_values(array_filter(
            $this->onboardings->findOpenForUser($user, new \DateTime()),
            fn (MiDataDepartmentOnboarding $offer): bool => !$this->isMemberOfMappedDepartment(
                $user,
                $offer->getExternalDepartmentGroupId(),
            ),
        ));
        usort($offers, static fn (MiDataDepartmentOnboarding $a, MiDataDepartmentOnboarding $b): int => [
            MiDataSupportedRoleCatalog::priority($a->getExternalRoleClass()),
            self::normalizeForSearch($a->getDepartmentName()),
        ] <=> [
            MiDataSupportedRoleCatalog::priority($b->getExternalRoleClass()),
            self::normalizeForSearch($b->getDepartmentName()),
        ]);

        return $offers;
    }

    /**
     * Candidates shown directly when no search is needed: ordinary memberships and supported roles that were not
     * verified at login; verified offers are listed separately.
     *
     * @return list<MiDataMembershipCandidate>
     */
    public function listDirectCandidates(User $user): array
    {
        if ($this->isSearchRequired($user)) {
            return [];
        }
        $offered = array_map(
            static fn (MiDataDepartmentOnboarding $offer): string => $offer->getExternalDepartmentGroupId(),
            $this->listOpenOffers($user),
        );

        return self::sortCandidates(array_values(array_filter(
            $this->listOpenCandidates($user),
            static fn (MiDataMembershipCandidate $candidate): bool => !in_array($candidate->getExternalGroupId(), $offered, true),
        )));
    }

    /**
     * Abteilungen the user is reserved for until they exist in eMatChef.
     *
     * @return list<MiDataMembershipCandidate>
     */
    public function listReservations(User $user): array
    {
        return array_values(array_filter(
            $this->candidates->findAllForUser($user),
            static fn (MiDataMembershipCandidate $candidate): bool => $candidate->getReservedAt() !== null,
        ));
    }

    public function departmentExists(string $externalGroupId): bool
    {
        return $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', $externalGroupId)?->getDepartment()
            instanceof Department;
    }

    public function isSearchRequired(User $user): bool
    {
        return count($this->listOpenCandidates($user)) > self::DIRECT_OFFER_LIMIT;
    }

    /**
     * Searches only the user's own unverified candidates. A hit authorizes nothing.
     *
     * @return list<MiDataMembershipCandidate>
     */
    public function searchCandidates(User $user, string $query, bool $existingOnly = false): array
    {
        $needle = self::normalizeForSearch($query);
        if ($needle === '') {
            return [];
        }

        $hits = array_values(array_filter(
            $this->listOpenCandidates($user),
            fn (MiDataMembershipCandidate $candidate): bool => str_contains(
                self::normalizeForSearch($candidate->getDisplayName()),
                $needle,
            ) && (!$existingOnly || $this->departmentExists($candidate->getExternalGroupId())),
        ));

        return array_slice(self::sortCandidates($hits), 0, self::SEARCH_RESULT_LIMIT);
    }

    /**
     * mw before dc before ordinary members, then by name.
     *
     * @param list<MiDataMembershipCandidate> $candidates
     *
     * @return list<MiDataMembershipCandidate>
     */
    private static function sortCandidates(array $candidates): array
    {
        usort($candidates, static fn (MiDataMembershipCandidate $a, MiDataMembershipCandidate $b): int => [
            MiDataSupportedRoleCatalog::priority($a->getExternalRoleClass()),
            self::normalizeForSearch($a->getDisplayName()),
        ] <=> [
            MiDataSupportedRoleCatalog::priority($b->getExternalRoleClass()),
            self::normalizeForSearch($b->getDisplayName()),
        ]);

        return $candidates;
    }

    public function completeFromOAuthCallback(
        User $user,
        string $onboardingId,
        HitobitoOAuthSession $session,
    ): MiDataDepartmentOnboardingOutcome {
        $onboarding = $onboardingId !== '' ? $this->onboardings->find($onboardingId) : null;
        if (
            !$onboarding instanceof MiDataDepartmentOnboarding
            || $onboarding->getUserId() !== $user->getId()
            || $onboarding->getProvider() !== 'midata'
        ) {
            return $this->denied('offer_not_found');
        }
        if ($onboarding->isExpired(new \DateTime())) {
            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::EXPIRED);
        }
        if (!$this->identityMatchesSession($user, $session, $onboarding->getExternalPersonId())) {
            return $this->denied('identity_mismatch');
        }

        $verification = $this->verifier->verify(
            $session,
            $onboarding->getExternalPersonId(),
            $onboarding->getExternalDepartmentGroupId(),
        );
        $failure = $this->verificationFailure($verification);
        if ($failure !== null) {
            return $failure;
        }

        return $this->provisionVerifiedOffer($user, $onboarding, $verification);
    }

    /**
     * Search-mode selection: the candidate is only a reference; it becomes an offer after full verification
     * with the fresh token of this callback and is then set up directly.
     */
    public function completeCandidateFromOAuthCallback(
        User $user,
        string $candidateId,
        HitobitoOAuthSession $session,
    ): MiDataDepartmentOnboardingOutcome {
        $candidate = $candidateId !== '' ? $this->candidates->find($candidateId) : null;
        if (
            !$candidate instanceof MiDataMembershipCandidate
            || $candidate->getUserId() !== $user->getId()
            || $candidate->getProvider() !== 'midata'
        ) {
            return $this->denied('candidate_not_found');
        }
        if ($candidate->isExpired(new \DateTime())) {
            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::EXPIRED);
        }
        $personId = $session->userInfo->subject;
        if (!$this->identityMatchesSession($user, $session, $personId)) {
            return $this->denied('identity_mismatch');
        }
        if (!MiDataSupportedRoleCatalog::isSupported($candidate->getExternalRoleClass())) {
            return $this->completeMemberCandidate($user, $candidate, $session, $personId);
        }

        // The selected role must still be active; the verified (possibly higher) role then decides the membership.
        $verification = $this->verifier->verify(
            $session,
            $personId,
            $candidate->getExternalGroupId(),
            null,
            null,
            $candidate->getExternalRoleClass(),
        );
        $failure = $this->verificationFailure($verification);
        if ($failure !== null) {
            return $failure;
        }
        $blocker = $this->verifiedOfferBlocker($verification);
        $onboarding = $this->upsertOffer($user, $verification);
        $this->entityManager->flush();
        if ($blocker !== null) {
            return $this->requestAdminApproval($user, $onboarding, $verification, $blocker);
        }

        return $this->provisionVerifiedOffer($user, $onboarding, $verification);
    }

    /**
     * Joins an existing Abteilung (its managers are informed) or sets up a missing one from MiData (the organisation
     * admins are informed). A structure conflict becomes a request to the admins with the verified evidence.
     */
    private function provisionVerifiedOffer(
        User $user,
        MiDataDepartmentOnboarding $onboarding,
        MiDataMaterialwartVerification $verification,
        bool $requestAdminOnConflict = true,
    ): MiDataDepartmentOnboardingOutcome {
        $outcome = $this->provision($user, $onboarding, $verification);
        // A lost race is retried by the user; only a real structure conflict needs an admin.
        if (
            $outcome->status === MiDataDepartmentOnboardingOutcomeStatus::CONFLICT
            && $outcome->reason !== 'concurrent_change'
            && $requestAdminOnConflict
        ) {
            return $this->requestAdminApproval($user, $onboarding, $verification, (string) $outcome->reason);
        }
        $department = $outcome->department;
        if ($department === null) {
            return $outcome;
        }
        try {
            match ($outcome->status) {
                MiDataDepartmentOnboardingOutcomeStatus::CREATED => $this->notifications->notifyMiDataDepartmentCreated($user, $department),
                MiDataDepartmentOnboardingOutcomeStatus::JOINED => $this->notifications->notifyMiDataManagerJoined($user, $department),
                default => null,
            };
        } catch (\Throwable $exception) {
            $this->logger->warning('MiData onboarding could not send its notification', [
                'user_id' => $user->getId(),
                'exception' => $exception,
            ]);
        }

        return $outcome;
    }

    /**
     * Admin decision on a MiData request that hit a structure conflict: once the admin resolved it (e.g. mapped the
     * Bund), the structure is created from the evidence verified when the request was made, and members reserved for
     * this Abteilung are asked for automatically.
     */
    public function approveAdminRequest(AdminJoinRequest $request): MiDataDepartmentOnboardingOutcome
    {
        $onboarding = $request->getMidataOnboarding();
        $user = $request->getUser();
        $verification = $onboarding !== null ? self::verificationFromSnapshot($onboarding->getStructureSnapshot()) : null;
        if ($onboarding === null || !$user instanceof User || $verification === null || $onboarding->getUserId() !== $user->getId()) {
            return $this->denied('evidence_missing');
        }

        return $this->provision($user, $onboarding, $verification);
    }

    private function provision(
        User $user,
        MiDataDepartmentOnboarding $onboarding,
        MiDataMaterialwartVerification $verification,
    ): MiDataDepartmentOnboardingOutcome {
        try {
            $result = $this->provisioner->provision($user, $verification, $onboarding);
        } catch (MiDataStructureConflictException $exception) {
            $this->logger->warning('MiData department onboarding stopped by a structure conflict', [
                'user_id' => $user->getId(),
                'reason' => $exception->reason,
                'external_group_id' => $exception->externalGroupId,
            ]);

            return new MiDataDepartmentOnboardingOutcome(
                MiDataDepartmentOnboardingOutcomeStatus::CONFLICT,
                reason: $exception->reason,
            );
        } catch (UniqueConstraintViolationException) {
            $this->logger->warning('MiData department onboarding lost a concurrent structure change', [
                'user_id' => $user->getId(),
                'external_group_id' => $onboarding->getExternalDepartmentGroupId(),
            ]);

            return new MiDataDepartmentOnboardingOutcome(
                MiDataDepartmentOnboardingOutcomeStatus::CONFLICT,
                reason: 'concurrent_change',
            );
        }

        $status = match (true) {
            !$result->membershipCreated => MiDataDepartmentOnboardingOutcomeStatus::ALREADY_MEMBER,
            $result->departmentCreated => MiDataDepartmentOnboardingOutcomeStatus::CREATED,
            default => MiDataDepartmentOnboardingOutcomeStatus::JOINED,
        };
        // A legacy automatic "Unbekannte Abteilung" request is answered by the verified department.
        try {
            $this->supportQueue->resolveForAssignedUser($user, $result->department, 'midata_onboarding');
        } catch (\Throwable $exception) {
            $this->logger->warning('MiData onboarding could not close the automatic support request', [
                'user_id' => $user->getId(),
                'exception' => $exception,
            ]);
        }

        $this->logger->info('MiData department onboarding completed', [
            'user_id' => $user->getId(),
            'department_id' => $result->department->getId(),
            'status' => $status->value,
            'created_external_group_ids' => $result->createdExternalGroupIds,
        ]);

        $this->releaseReservations($result->department, $onboarding->getExternalDepartmentGroupId());

        return new MiDataDepartmentOnboardingOutcome($status, $result->department);
    }

    private function requestAdminApproval(
        User $user,
        MiDataDepartmentOnboarding $onboarding,
        MiDataMaterialwartVerification $verification,
        string $conflict,
    ): MiDataDepartmentOnboardingOutcome {
        $requests = $this->entityManager->getRepository(AdminJoinRequest::class);
        $pending = $onboarding->getId() !== null
            ? $requests->findOneBy(['midataOnboardingId' => $onboarding->getId(), 'status' => 'pending'])
            : null;
        $onboarding->setStructureSnapshot(self::snapshot($verification));
        // Hidden from the offers while the admin decides; approval provisions from the snapshot.
        $onboarding->setCompletedAt(new \DateTime());
        if ($pending instanceof AdminJoinRequest) {
            $this->entityManager->flush();

            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::ADMIN_REQUESTED);
        }

        $department = $verification->department;
        $kantonalverband = $verification->kantonalverband;
        $parents = array_reverse([$kantonalverband, ...$verification->regions]);
        $parentNames = array_map(static fn (HitobitoGroup $group): string => $group->name, array_reverse($parents));
        $roleLabel = MiDataSupportedRoleCatalog::membershipRole($verification->role->type) === 'dep-dc'
            ? 'Abteilungsleitung'
            : 'Materialwart';

        $request = new AdminJoinRequest();
        $request->setUser($user);
        $request->setRequestedDepartmentName(mb_substr($department->name, 0, 255));
        $request->setRequestedAffiliation(mb_substr(implode(' › ', $parentNames), 0, 255));
        try {
            $request->setRequestedOrganisationId((string) $this->provisioner->findMappedBundOrganisation($verification->bund)->getId());
        } catch (MiDataStructureConflictException) {
            $request->setRequestedOrganisationId(null);
        }
        foreach ($parents as $parent) {
            $mapped = $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', $parent->id)?->getDepartment();
            if ($mapped instanceof Department) {
                $request->setRequestedParentDepartment($mapped);
                break;
            }
        }
        $request->setRequestedParentDepartmentName(mb_substr($parents[0]->name, 0, 255));
        $request->setMessage(sprintf(
            'MiData-Nachweis: %s der Abteilung «%s» (%s), geprüft am %s. Automatische Einrichtung nicht möglich: %s.',
            $roleLabel,
            $department->name,
            implode(' › ', $parentNames),
            (new \DateTimeImmutable())->format('d.m.Y'),
            $conflict,
        ));
        $request->setMidataOnboarding($onboarding);
        $request->setStatus('pending');
        $this->entityManager->persist($request);

        $event = new AdminJoinRequestEvent();
        $event->setAdminJoinRequest($request);
        $event->setUser($user);
        $event->setAction('created');
        $event->setPayload(['source' => 'midata_onboarding', 'external_group_id' => $department->id, 'conflict' => $conflict]);
        $this->entityManager->persist($event);
        $this->entityManager->flush();

        try {
            $this->notifications->notifyAdminJoinRequestCreated($request);
        } catch (\Throwable $exception) {
            $this->logger->warning('MiData admin request notification failed', [
                'user_id' => $user->getId(),
                'exception' => $exception,
            ]);
        }

        return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::ADMIN_REQUESTED);
    }

    /**
     * Ordinary member: a join request confirmed by MiData for an existing Abteilung, otherwise a reservation.
     */
    private function completeMemberCandidate(
        User $user,
        MiDataMembershipCandidate $candidate,
        HitobitoOAuthSession $session,
        string $personId,
    ): MiDataDepartmentOnboardingOutcome {
        $department = $this->structureIdentities
            ->findOneByProviderAndExternalGroupId('midata', $candidate->getExternalGroupId())
            ?->getDepartment();
        if ($department instanceof Department) {
            $outcome = $this->joinFlow->submitForDepartment($user, $department, $session);

            return new MiDataDepartmentOnboardingOutcome(match ($outcome->status) {
                DepartmentJoinOutcomeStatus::MEMBERSHIP_CONFIRMED => MiDataDepartmentOnboardingOutcomeStatus::JOINED,
                DepartmentJoinOutcomeStatus::ALREADY_MEMBER => MiDataDepartmentOnboardingOutcomeStatus::ALREADY_MEMBER,
                DepartmentJoinOutcomeStatus::VERIFICATION_UNAVAILABLE => MiDataDepartmentOnboardingOutcomeStatus::UNAVAILABLE,
                DepartmentJoinOutcomeStatus::DEPARTMENT_NOT_FOUND => MiDataDepartmentOnboardingOutcomeStatus::DENIED,
                default => MiDataDepartmentOnboardingOutcomeStatus::REQUEST_SENT,
            }, $department);
        }

        $verification = $this->membershipVerifier->verifyExternalGroup($personId, $candidate->getExternalGroupId(), $session);
        if ($verification->status === MiDataDepartmentVerificationStatus::UNAVAILABLE) {
            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::UNAVAILABLE);
        }
        if ($verification->status !== MiDataDepartmentVerificationStatus::CONFIRMED) {
            return $this->denied('membership_not_confirmed');
        }

        $candidate->setReservedAt(new \DateTime());
        $candidate->setExpiresAt(new \DateTime(self::RESERVATION_TTL));
        $this->entityManager->flush();
        $this->requestMissingAbteilung($user, $candidate, $session);

        return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::RESERVED);
    }

    /**
     * Request to the organisation chain above a missing Abteilung (org admins and the managers of the Region/Kanton
     * departments above it), with the chain taken from MiData. Closed automatically once the Abteilung is set up.
     */
    private function requestMissingAbteilung(User $user, MiDataMembershipCandidate $candidate, HitobitoOAuthSession $session): void
    {
        $abteilungName = $candidate->getDisplayName();
        $parents = [];
        $organisation = null;
        try {
            $group = $this->groupLookup->getGroup('midata', $session->accessToken, $candidate->getExternalGroupId());
            $abteilungName = $group?->name ?? $abteilungName;
            // Abteilung › Region* › Kantonalverband › Bund; the depth limit guards against a malformed hierarchy.
            for ($depth = 0; $group?->parentId !== null && $depth < 8; $depth++) {
                $group = $this->groupLookup->getGroup('midata', $session->accessToken, $group->parentId);
                if ($group?->type === MiDataMaterialwartVerifier::BUND_GROUP_TYPE) {
                    $organisation = $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', $group->id)?->getOrganisation();
                    break;
                }
                if ($group !== null) {
                    $parents[] = $group;
                }
            }
        } catch (HitobitoApiException) {
            // The request still reaches the admins without the chain.
        }

        $request = new AdminJoinRequest();
        $request->setUser($user);
        $request->setRequestedDepartmentName(mb_substr($abteilungName, 0, 255));
        $request->setRequestedOrganisationId($organisation?->getId());
        $parentNames = array_map(static fn (HitobitoGroup $group): string => $group->name, $parents);
        if ($parentNames !== []) {
            $request->setRequestedAffiliation(mb_substr(implode(' › ', $parentNames), 0, 255));
            $request->setRequestedParentDepartmentName(mb_substr($parentNames[0], 0, 255));
        }
        foreach ($parents as $parent) {
            $mapped = $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', $parent->id)?->getDepartment();
            if ($mapped instanceof Department) {
                $request->setRequestedParentDepartment($mapped);
                break;
            }
        }
        $request->setMessage(sprintf(
            'MiData-Nachweis: Mitglied der Abteilung «%s»%s, geprüft am %s. Die Abteilung gibt es in eMatChef noch nicht; '
            . 'die Beitrittsanfrage geht automatisch an ihren Materialwart, sobald sie eingerichtet ist.',
            $abteilungName,
            $parentNames !== [] ? ' (' . implode(' › ', $parentNames) . ')' : '',
            (new \DateTimeImmutable())->format('d.m.Y'),
        ));
        $request->setStatus('pending');
        $this->entityManager->persist($request);

        $event = new AdminJoinRequestEvent();
        $event->setAdminJoinRequest($request);
        $event->setUser($user);
        $event->setAction('created');
        $event->setPayload(['source' => 'midata_member', 'external_group_id' => $candidate->getExternalGroupId()]);
        $this->entityManager->persist($event);
        $this->entityManager->flush();

        try {
            $this->notifications->notifyAdminJoinRequestCreated($request);
        } catch (\Throwable $exception) {
            $this->logger->warning('MiData member request notification failed', [
                'user_id' => $user->getId(),
                'exception' => $exception,
            ]);
        }
    }

    /**
     * Closes the open member request of {@see requestMissingAbteilung()} once the Abteilung exists.
     */
    private function closeMissingAbteilungRequests(User $user, Department $department, string $externalGroupId): void
    {
        $events = $this->entityManager->getRepository(AdminJoinRequestEvent::class)->findBy([
            'userId' => $user->getId(),
            'action' => 'created',
        ]);
        foreach ($events as $event) {
            $payload = $event->getPayload() ?? [];
            $request = $event->getAdminJoinRequest();
            if (
                ($payload['source'] ?? null) !== 'midata_member'
                || ($payload['external_group_id'] ?? null) !== $externalGroupId
                || $request->getStatus() !== 'pending'
            ) {
                continue;
            }
            $request->setAssignedDepartment($department);
            $request->setStatus('assigned');
            $closed = new AdminJoinRequestEvent();
            $closed->setAdminJoinRequest($request);
            $closed->setUser($user);
            $closed->setAction('assigned');
            $closed->setPayload([
                'source' => 'midata_member',
                'target_department_id' => $department->getId(),
                'target_department_name' => $department->getName(),
            ]);
            $this->entityManager->persist($closed);
        }
    }

    /**
     * Turns reservations for a newly available Abteilung into join requests confirmed by MiData.
     */
    private function releaseReservations(Department $department, string $externalGroupId): void
    {
        foreach ($this->candidates->findReservedForExternalGroup('midata', $externalGroupId) as $reservation) {
            try {
                $this->joinFlow->createMiDataVerifiedRequest($reservation->getUser(), $department);
                $this->closeMissingAbteilungRequests($reservation->getUser(), $department, $externalGroupId);
                $this->entityManager->remove($reservation);
                $this->entityManager->flush();
            } catch (\Throwable $exception) {
                $this->logger->warning('MiData reservation could not become a join request', [
                    'user_id' => $reservation->getUserId(),
                    'department_id' => $department->getId(),
                    'exception' => $exception,
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function snapshot(MiDataMaterialwartVerification $verification): array
    {
        $group = static fn (HitobitoGroup $group): array => [
            'id' => $group->id,
            'parent_id' => $group->parentId,
            'type' => $group->type,
            'name' => $group->name,
            'layer_group_id' => $group->layerGroupId,
        ];
        $role = $verification->role;

        return [
            'person_id' => $verification->externalPersonId,
            'role' => [
                'person_id' => $role->personId,
                'group_id' => $role->groupId,
                'type' => $role->type,
                'start_on' => $role->startOn?->format('Y-m-d'),
                'end_on' => $role->endOn?->format('Y-m-d'),
            ],
            'department' => $group($verification->department),
            'regions' => array_map($group, $verification->regions),
            'kantonalverband' => $group($verification->kantonalverband),
            'bund' => $group($verification->bund),
            'verified_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @param array<string, mixed>|null $snapshot
     */
    private static function verificationFromSnapshot(?array $snapshot): ?MiDataMaterialwartVerification
    {
        try {
            $group = static fn (array $data): HitobitoGroup => new HitobitoGroup(
                (string) $data['id'],
                isset($data['parent_id']) ? (string) $data['parent_id'] : null,
                (string) $data['type'],
                (string) $data['name'],
                isset($data['layer_group_id']) ? (string) $data['layer_group_id'] : null,
            );
            $date = static fn (mixed $value): ?\DateTimeImmutable => is_string($value) ? new \DateTimeImmutable($value) : null;
            $role = $snapshot['role'] ?? null;
            if (!is_array($snapshot) || !is_array($role) || !MiDataSupportedRoleCatalog::isSupported((string) ($role['type'] ?? ''))) {
                return null;
            }

            return new MiDataMaterialwartVerification(
                MiDataMaterialwartVerificationStatus::CONFIRMED,
                (string) $snapshot['person_id'],
                $group($snapshot['department']),
                array_map($group, $snapshot['regions'] ?? []),
                $group($snapshot['kantonalverband']),
                $group($snapshot['bund']),
                new HitobitoRole((string) $role['person_id'], (string) $role['group_id'], (string) $role['type'], $date($role['start_on'] ?? null), $date($role['end_on'] ?? null)),
            );
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ordinary (unsupported) roles of the person, mapped to their Abteilung. A role directly in an Abteilung names it;
     * a role in a sub-group (Stufe) is resolved via the group's layer. Abteilungen already nominated or joined are skipped.
     *
     * @param array<string, array{role_class: string, name: string}> $nominated
     *
     * @return array<string, array{role_class: string, name: string}>
     */
    private function nominateMemberCandidates(User $user, HitobitoOAuthSession $session, array $nominated): array
    {
        $personId = $session->userInfo->subject;
        $today = new \DateTimeImmutable('today');
        $members = [];
        $layers = [];
        foreach ($session->userInfo->roles as $role) {
            if (
                $role->personId !== $personId
                || MiDataSupportedRoleCatalog::isSupported($role->type)
                || !$role->isActiveOn($today)
            ) {
                continue;
            }
            if (str_starts_with($role->type, self::ABTEILUNG_GROUP_TYPE . '::')) {
                $groupId = $role->groupId;
                $name = (string) $role->groupName;
            } else {
                if (!array_key_exists($role->groupId, $layers)) {
                    if (count($layers) >= self::MEMBER_GROUP_LOOKUP_LIMIT) {
                        continue;
                    }
                    $layers[$role->groupId] = $this->findAbteilungLayer($session, $role->groupId);
                }
                $layer = $layers[$role->groupId];
                if ($layer === null) {
                    continue;
                }
                $groupId = $layer->id;
                $name = $layer->name;
            }
            if (
                isset($nominated[$groupId])
                || isset($members[$groupId])
                || $this->isMemberOfMappedDepartment($user, $groupId)
            ) {
                continue;
            }
            $members[$groupId] = ['role_class' => $role->type, 'name' => $name];
        }

        return $members;
    }

    private function findAbteilungLayer(HitobitoOAuthSession $session, string $groupId): ?HitobitoGroup
    {
        try {
            $group = $this->groupLookup->getGroup('midata', $session->accessToken, $groupId);
            $layerId = $group?->layerGroupId;
            if ($layerId === null || $layerId === $groupId) {
                return null;
            }
            $layer = $this->groupLookup->getGroup('midata', $session->accessToken, $layerId);

            return $layer?->type === self::ABTEILUNG_GROUP_TYPE ? $layer : null;
        } catch (HitobitoApiException) {
            return null;
        }
    }

    private function verificationFailure(MiDataMaterialwartVerification $verification): ?MiDataDepartmentOnboardingOutcome
    {
        if ($verification->status === MiDataMaterialwartVerificationStatus::UNAVAILABLE) {
            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::UNAVAILABLE);
        }
        if ($verification->status === MiDataMaterialwartVerificationStatus::UNSUPPORTED_STRUCTURE) {
            return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::UNSUPPORTED_STRUCTURE);
        }
        if (!$verification->isConfirmed()) {
            return $this->denied('role_not_confirmed');
        }

        return null;
    }

    /**
     * Why a verification must not become an offer: not confirmed or Bund not administratively mapped.
     */
    private function verifiedOfferBlocker(MiDataMaterialwartVerification $verification): ?string
    {
        if (!$verification->isConfirmed()) {
            return $verification->status->value;
        }
        try {
            $this->provisioner->findMappedBundOrganisation($verification->bund);
        } catch (MiDataStructureConflictException $exception) {
            return $exception->reason;
        }

        return null;
    }

    private function identityMatchesSession(User $user, HitobitoOAuthSession $session, string $expectedPersonId): bool
    {
        // Mehrere MiData-Konten pro User möglich: genau die Identität, mit der diese Sitzung authentifiziert wurde.
        $identity = $this->externalIdentities->findOneBy([
            'user' => $user,
            'provider' => 'midata',
            'externalUserId' => $session->userInfo->subject,
        ]);

        return $identity !== null
            && $expectedPersonId !== ''
            && hash_equals($identity->getExternalUserId(), $expectedPersonId)
            && hash_equals($expectedPersonId, $session->userInfo->subject);
    }

    private function isMemberOfMappedDepartment(User $user, string $externalGroupId): bool
    {
        $mapping = $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', $externalGroupId);
        $department = $mapping?->getDepartment();
        if (!$department instanceof Department) {
            return false;
        }

        return $this->entityManager->getRepository(Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $department->getId(),
        ]) instanceof Membership;
    }

    /**
     * Replaces the user's candidates with the current userinfo nomination; other users are never touched.
     *
     * @param array<string, array{role_class: string, name: string}> $candidatesByGroupId
     */
    private function refreshCandidates(User $user, array $candidatesByGroupId): void
    {
        $existingByGroupId = [];
        foreach ($this->candidates->findAllForUser($user) as $candidate) {
            if ($candidate->getReservedAt() !== null) {
                // A reservation stays until its Abteilung exists; it is not offered again meanwhile.
                unset($candidatesByGroupId[$candidate->getExternalGroupId()]);
                continue;
            }
            if (!array_key_exists($candidate->getExternalGroupId(), $candidatesByGroupId)) {
                $this->entityManager->remove($candidate);
                continue;
            }
            $existingByGroupId[$candidate->getExternalGroupId()] = $candidate;
        }

        $expiresAt = new \DateTime('+' . self::OFFER_TTL_SECONDS . ' seconds');
        foreach ($candidatesByGroupId as $groupId => $nominated) {
            $candidate = $existingByGroupId[(string) $groupId] ?? null;
            if (!$candidate instanceof MiDataMembershipCandidate) {
                $candidate = new MiDataMembershipCandidate();
                $candidate->setUser($user);
                $candidate->setProvider('midata');
                $candidate->setExternalGroupId((string) $groupId);
                $this->entityManager->persist($candidate);
            }
            $candidate->setExternalRoleClass($nominated['role_class']);
            $candidate->setDisplayName(mb_substr(trim($nominated['name']), 0, 255));
            $candidate->setExpiresAt($expiresAt);
        }
    }

    /**
     * @return list<MiDataMembershipCandidate>
     */
    private function listOpenCandidates(User $user): array
    {
        return array_values(array_filter(
            $this->candidates->findOpenForUser($user, new \DateTime()),
            fn (MiDataMembershipCandidate $candidate): bool => $candidate->getReservedAt() === null
                && !$this->isMemberOfMappedDepartment(
                $user,
                $candidate->getExternalGroupId(),
            ),
        ));
    }

    private function upsertOffer(User $user, MiDataMaterialwartVerification $verification): MiDataDepartmentOnboarding
    {
        $department = $verification->department;
        $onboarding = $this->onboardings->findOneForUserAndExternalGroup($user, $department->id);
        if (!$onboarding instanceof MiDataDepartmentOnboarding) {
            $onboarding = new MiDataDepartmentOnboarding();
            $onboarding->setUser($user);
            $onboarding->setProvider('midata');
            $onboarding->setExternalDepartmentGroupId($department->id);
            $this->entityManager->persist($onboarding);
        }

        $onboarding->setExternalPersonId((string) $verification->externalPersonId);
        $onboarding->setExternalRoleClass($verification->role->type);
        $onboarding->setDepartmentName(mb_substr($department->name, 0, 255));
        $regionNames = array_map(static fn (HitobitoGroup $region): string => $region->name, $verification->regions);
        $onboarding->setRegionName($regionNames !== [] ? mb_substr(implode(' › ', $regionNames), 0, 255) : null);
        $onboarding->setKantonalverbandName(mb_substr($verification->kantonalverband->name, 0, 255));
        $onboarding->setExpiresAt(new \DateTime('+' . self::OFFER_TTL_SECONDS . ' seconds'));
        $onboarding->setCompletedAt(null);

        return $onboarding;
    }

    /**
     * Case-insensitive, accent-tolerant form for searching display names ("Zurich" finds "Zürich").
     */
    public static function normalizeForSearch(string $value): string
    {
        return strtr(mb_strtolower(trim($value)), [
            'ä' => 'a', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a',
            'ö' => 'o', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ü' => 'u', 'ù' => 'u', 'ú' => 'u', 'û' => 'u',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
        ]);
    }

    private function logOfferSkipped(User $user, string $externalGroupId, string $reason): void
    {
        $this->logger->info('MiData department onboarding offer skipped', [
            'user_id' => $user->getId(),
            'external_group_id' => $externalGroupId,
            'reason' => $reason,
        ]);
    }

    private function denied(string $reason): MiDataDepartmentOnboardingOutcome
    {
        return new MiDataDepartmentOnboardingOutcome(MiDataDepartmentOnboardingOutcomeStatus::DENIED, reason: $reason);
    }
}
