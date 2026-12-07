<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Entity\AdminJoinRequest;
use App\Entity\AdminJoinRequestEvent;
use App\Entity\Department;
use App\Entity\ExternalIdentity;
use App\Entity\ExternalStructureIdentity;
use App\Entity\MiDataDepartmentOnboarding;
use App\Entity\MiDataMembershipCandidate;
use App\Entity\Membership;
use App\Entity\Organisation;
use App\Entity\User;
use App\Repository\ExternalIdentityRepository;
use App\Repository\ExternalStructureIdentityRepository;
use App\Repository\MiDataDepartmentOnboardingRepository;
use App\Repository\MiDataMembershipCandidateRepository;
use App\Service\Auth\DepartmentJoinFlowService;
use App\Service\Auth\DepartmentJoinOutcome;
use App\Service\Auth\DepartmentJoinOutcomeStatus;
use App\Service\Auth\HitobitoApiException;
use App\Service\Auth\HitobitoGroupLookup;
use App\Service\Auth\MiDataDepartmentMembershipVerifier;
use App\Service\Auth\MiDataDepartmentVerificationResult;
use App\Service\Auth\MiDataDepartmentVerificationStatus;
use App\Service\Auth\HitobitoGroup;
use App\Service\Auth\HitobitoOAuthSession;
use App\Service\Auth\HitobitoRole;
use App\Service\Auth\MiDataDepartmentOnboardingOutcomeStatus;
use App\Service\Auth\MiDataDepartmentOnboardingService;
use App\Service\Auth\MiDataDepartmentProvisioningResult;
use App\Service\Auth\MiDataDepartmentStructureProvisioner;
use App\Service\Auth\MiDataMaterialwartVerification;
use App\Service\Auth\MiDataMaterialwartVerificationStatus;
use App\Service\Auth\MiDataMaterialwartVerifier;
use App\Service\Auth\MiDataOAuthUserInfo;
use App\Service\Auth\MiDataStructureConflictException;
use App\Service\Auth\MiDataSupportedRoleCatalog;
use App\Service\JoinRequestNotifier;
use App\Service\Support\UnassignedUserSupportQueue;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class MiDataDepartmentOnboardingServiceTest extends TestCase
{
    private User $user;
    private EntityManagerInterface&MockObject $entityManager;
    private MiDataDepartmentOnboardingRepository&MockObject $onboardings;
    private MiDataMembershipCandidateRepository&MockObject $candidateRepository;
    private ExternalIdentityRepository&MockObject $externalIdentities;
    private ExternalStructureIdentityRepository&MockObject $structureIdentities;
    private MiDataMaterialwartVerifier&MockObject $verifier;
    private MiDataDepartmentStructureProvisioner&MockObject $provisioner;
    private UnassignedUserSupportQueue&MockObject $supportQueue;
    private DepartmentJoinFlowService&MockObject $joinFlow;
    private MiDataDepartmentMembershipVerifier&MockObject $membershipVerifier;
    private HitobitoGroupLookup&MockObject $groupLookup;
    private JoinRequestNotifier&MockObject $notifier;
    /** @var array<string, MiDataMembershipCandidate> keyed by ID */
    private array $candidates = [];
    /** @var array<string, string> external group ID => internal department ID */
    private array $mappedDepartments = [];
    /** @var list<string> department IDs the user belongs to */
    private array $memberOf = [];
    /** @var list<object> */
    private array $persisted = [];
    /** @var list<object> */
    private array $removed = [];
    private int $roleLoads = 0;
    private int $existingMemberships = 0;
    /** @var list<string> */
    private array $verifiedGroups = [];

    protected function setUp(): void
    {
        $this->user = (new User())->setId('user00000001');
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $memberships = $this->createMock(EntityRepository::class);
        $memberships->method('findOneBy')->willReturnCallback(fn (array $criteria): ?Membership => in_array(
            $criteria['departmentId'] ?? null,
            $this->memberOf,
            true,
        ) ? new Membership() : null);
        $memberships->method('count')->willReturnCallback(fn (): int => $this->existingMemberships);
        $generic = $this->createMock(EntityRepository::class);
        $generic->method('findOneBy')->willReturn(null);
        $generic->method('findBy')->willReturn([]);
        $this->entityManager->method('getRepository')->willReturnCallback(
            static fn (string $class): EntityRepository => $class === Membership::class ? $memberships : $generic,
        );
        $this->entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            \App\Tests\Support\IdAssigningPersist::assign($entity);
            $this->persisted[] = $entity;
            if ($entity instanceof MiDataMembershipCandidate) {
                $this->candidates[(string) $entity->getId()] = $entity;
            }
        });
        $this->entityManager->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
            if ($entity instanceof MiDataMembershipCandidate) {
                unset($this->candidates[(string) $entity->getId()]);
            }
        });

        $this->onboardings = $this->createMock(MiDataDepartmentOnboardingRepository::class);
        $this->candidateRepository = $this->createMock(MiDataMembershipCandidateRepository::class);
        $this->candidateRepository->method('findAllForUser')->willReturnCallback(fn (User $user): array => array_values(array_filter(
            $this->candidates,
            static fn (MiDataMembershipCandidate $candidate): bool => $candidate->getUserId() === $user->getId(),
        )));
        $this->candidateRepository->method('findOpenForUser')->willReturnCallback(fn (User $user, \DateTimeInterface $now): array => array_values(array_filter(
            $this->candidates,
            static fn (MiDataMembershipCandidate $candidate): bool => $candidate->getUserId() === $user->getId() && !$candidate->isExpired($now),
        )));
        $this->candidateRepository->method('find')->willReturnCallback(fn (string $id): ?MiDataMembershipCandidate => $this->candidates[$id] ?? null);

        $this->externalIdentities = $this->createMock(ExternalIdentityRepository::class);
        $this->structureIdentities = $this->createMock(ExternalStructureIdentityRepository::class);
        $this->structureIdentities->method('findOneByProviderAndExternalGroupId')->willReturnCallback(
            function (string $provider, string $groupId): ?ExternalStructureIdentity {
                if (!isset($this->mappedDepartments[$groupId])) {
                    return null;
                }

                return (new ExternalStructureIdentity())->setProvider('midata')->setExternalGroupId($groupId)
                    ->setDepartment((new Department())->setId($this->mappedDepartments[$groupId]));
            },
        );

        $this->verifier = $this->createMock(MiDataMaterialwartVerifier::class);
        $this->verifier->method('loadRoles')->willReturnCallback(function (): array {
            $this->roleLoads++;

            return [new HitobitoRole('1131', '51', MiDataMaterialwartVerifier::MATERIALWART_ROLE_CLASS, null, null)];
        });
        $this->provisioner = $this->createMock(MiDataDepartmentStructureProvisioner::class);
        $this->supportQueue = $this->createMock(UnassignedUserSupportQueue::class);
        $this->joinFlow = $this->createMock(DepartmentJoinFlowService::class);
        $this->membershipVerifier = $this->createMock(MiDataDepartmentMembershipVerifier::class);
        $this->groupLookup = $this->createMock(HitobitoGroupLookup::class);
        $this->notifier = $this->createMock(JoinRequestNotifier::class);
    }

    public function testOneMaterialwartAbteilungReceivesOneScopedOffer(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();
        $this->entityManager->expects(self::once())->method('flush');

        $offered = $this->service()->offerFromOAuthCallback(
            $this->user,
            $this->session(roles: [$this->userInfoRole('51', 'Group::Abteilung::StufenleitungPta'), $this->userInfoRole('51')]),
        );

        self::assertSame(1, $offered);
        $offers = $this->offers();
        self::assertCount(1, $offers);
        $offer = $offers[0];
        self::assertSame('user00000001', $offer->getUserId());
        self::assertSame('1131', $offer->getExternalPersonId());
        self::assertSame('51', $offer->getExternalDepartmentGroupId());
        self::assertSame('Group::Abteilung::Materialwart', $offer->getExternalRoleClass());
        self::assertSame('Abteilung 51', $offer->getDepartmentName());
        self::assertSame('Corps Musegg', $offer->getRegionName());
        self::assertSame('Pfadi Luzern', $offer->getKantonalverbandName());
        self::assertFalse($offer->isExpired(new \DateTime('+23 hours')));
        self::assertTrue($offer->isExpired(new \DateTime('+25 hours')));
    }

    public function testUnassignedUserWithOneVerifiedMaterialwartIsAssignedDirectly(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->givenVerifierConfirmsEveryGroup();
        $this->provisioner->expects(self::once())->method('provision')
            ->willReturnCallback(fn (): MiDataDepartmentProvisioningResult => new MiDataDepartmentProvisioningResult(
                (new Department())->setId('dep000000051'),
                true,
                ['51'],
                true,
            ));

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')]));
    }

    public function testSeveralEquallyRankedAbteilungenAreNotAssignedAutomatically(): void
    {
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->givenVerifierConfirmsEveryGroup();
        $this->provisioner->expects(self::never())->method('provision');

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(2)));
    }

    public function testUserWithAnExistingMembershipIsNeverAssignedAutomatically(): void
    {
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->givenVerifierConfirmsEveryGroup();
        $this->existingMemberships = 1;
        $this->provisioner->expects(self::never())->method('provision');

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')]));
    }

    public function testSeveralAbteilungenGetOneOfferEachWithASingleRolesLoad(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('62', null, 'Pfadi Beta'),
            $this->userInfoRole('61', null, 'Pfadi Alpha'),
            $this->userInfoRole('61', null, 'Pfadi Alpha'),
        ]));

        self::assertSame(2, $offered);
        self::assertSame(['61', '62'], $this->sortedOfferGroups());
        self::assertSame(1, $this->roleLoads, '/api/roles is paginated once per callback');
        self::assertSame(['62', '61'], $this->verifiedGroups);
    }

    public function testUpToTenAbteilungenAreVerifiedDirectly(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(10)));

        self::assertSame(10, $offered);
        self::assertCount(10, $this->verifiedGroups);
        self::assertSame(1, $this->roleLoads);
        self::assertFalse($this->service()->isSearchRequired($this->user));
    }

    public function testMoreThanTenAbteilungenSwitchToSearchModeWithoutVerification(): void
    {
        $this->givenMappedBund();
        $this->verifier->expects(self::never())->method('verify');

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(11)));

        self::assertSame(0, $offered);
        self::assertSame([], $this->offers());
        self::assertSame(0, $this->roleLoads);
        self::assertCount(11, $this->candidates);
        self::assertTrue($this->service()->isSearchRequired($this->user));
    }

    public function testThirtyEightCandidatesCauseNoHierarchyVerification(): void
    {
        $this->verifier->expects(self::never())->method('verify');
        $this->verifier->expects(self::never())->method('loadRoles');

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(38)));

        self::assertCount(38, $this->candidates);
    }

    public function testCandidatesStoreOnlyMinimalData(): void
    {
        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(11)));

        $candidate = array_values($this->candidates)[0];
        self::assertSame('user00000001', $candidate->getUserId());
        self::assertSame('midata', $candidate->getProvider());
        self::assertSame(MiDataMaterialwartVerifier::MATERIALWART_ROLE_CLASS, $candidate->getExternalRoleClass());
        $properties = array_map(
            static fn (\ReflectionProperty $property): string => $property->getName(),
            (new \ReflectionClass(MiDataMembershipCandidate::class))->getProperties(),
        );
        self::assertSame(
            ['id', 'userId', 'user', 'provider', 'externalGroupId', 'externalRoleClass', 'displayName', 'expiresAt', 'reservedAt', 'createdAt', 'updatedAt'],
            $properties,
            'no tokens, payloads, e-mail or unverified hierarchy',
        );
    }

    public function testRepeatedLoginRefreshesCandidatesAndDropsVanishedOnes(): void
    {
        $service = $this->service();
        $service->offerFromOAuthCallback($this->user, $this->session(roles: $this->materialwartRoles(12)));
        $foreign = (new MiDataMembershipCandidate())->setId('foreigncand1')->setUser((new User())->setId('user00000002'))
            ->setExternalGroupId('100')->setDisplayName('Fremd')->setExpiresAt(new \DateTime('+1 hour'));
        $this->candidates['foreigncand1'] = $foreign;
        $ids = array_keys($this->candidates);

        $service->offerFromOAuthCallback($this->user, $this->session(roles: array_slice($this->materialwartRoles(12), 1)));

        self::assertCount(12, $this->candidates, '11 own + 1 foreign');
        self::assertArrayHasKey('foreigncand1', $this->candidates);
        self::assertNotContains($foreign, $this->removed);
        self::assertSame(array_slice($ids, 1), array_keys($this->candidates), 'existing candidates are updated, not recreated');
    }

    public function testExistingMembershipOfTheMappedDepartmentSkipsTheOffer(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();
        $this->mappedDepartments = ['61' => 'dept0000000a'];
        $this->memberOf = ['dept0000000a'];

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('61', null, 'Pfadi Alpha'),
            $this->userInfoRole('62', null, 'Pfadi Beta'),
        ]));

        self::assertSame(1, $offered, 'membership in A does not block B');
        self::assertSame(['62'], $this->sortedOfferGroups());
        self::assertSame(['62'], $this->verifiedGroups);
    }

    public function testListLeavesOutOffersOfDepartmentsTheUserAlreadyBelongsTo(): void
    {
        $this->mappedDepartments = ['61' => 'dept0000000a'];
        $this->memberOf = ['dept0000000a'];
        $this->onboardings->method('findOpenForUser')->willReturn([
            $this->offer('offer0000061', '61'),
            $this->offer('offer0000062', '62'),
        ]);

        $ids = array_map(static fn (MiDataDepartmentOnboarding $offer): ?string => $offer->getId(), $this->service()->listOpenOffers($this->user));

        self::assertSame(['offer0000062'], $ids);
    }

    public function testUnmappedBundCreatesNoOfferAndNoStructure(): void
    {
        $this->givenVerifierConfirmsEveryGroup();
        $this->provisioner->method('findMappedBundOrganisation')
            ->willThrowException(new MiDataStructureConflictException('bund_not_mapped', '1'));
        $this->provisioner->expects(self::never())->method('provision');

        self::assertSame(0, $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')])));
        self::assertSame([], $this->offers());
    }

    public function testNormalAndStufenleitungUsersReceiveNoOffer(): void
    {
        $this->verifier->expects(self::never())->method('verify');
        $this->verifier->expects(self::never())->method('loadRoles');

        self::assertSame(0, $this->service()->offerFromOAuthCallback($this->user, $this->session()));
        self::assertSame(0, $this->service()->offerFromOAuthCallback(
            $this->user,
            $this->session(roles: [$this->userInfoRole('51', 'Group::Abteilung::StufenleitungPta')]),
        ));
        self::assertSame([], $this->offers());
    }

    public function testUnavailableRolesCreateNoOffer(): void
    {
        $verifier = $this->createMock(MiDataMaterialwartVerifier::class);
        $verifier->method('loadRoles')->willThrowException(new HitobitoApiException('transport_error', 'down'));
        $verifier->expects(self::never())->method('verify');
        $this->verifier = $verifier;

        self::assertSame(0, $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')])));
    }

    public function testCandidateSearchIsCaseAndAccentInsensitiveAndLimitedToOwnCandidates(): void
    {
        $this->candidate('cand00000001', 'Pfadi Zürich Nord');
        $this->candidate('cand00000002', 'Pfadi Zug');
        $this->candidate('cand00000003', 'Schneckenberg');
        $this->candidate('cand00000004', 'Pfadi Zürich Süd', (new User())->setId('user00000002'));
        $this->candidate('cand00000005', 'Pfadi Zürich Alt', expiresAt: new \DateTime('-1 minute'));

        $names = array_map(
            static fn (MiDataMembershipCandidate $candidate): string => $candidate->getDisplayName(),
            $this->service()->searchCandidates($this->user, 'zurich'),
        );

        self::assertSame(['Pfadi Zürich Nord'], $names);
        self::assertSame([], $this->service()->searchCandidates($this->user, '  '));
    }

    public function testCandidateSearchReturnsAtMostTenHits(): void
    {
        foreach (range(1, 14) as $index) {
            $this->candidate(sprintf('cand%08d', $index), sprintf('Pfadi %02d', $index));
        }

        self::assertCount(10, $this->service()->searchCandidates($this->user, 'pfadi'));
    }

    public function testSelectedCandidateIsVerifiedFreshlyAndSetUpDirectly(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $candidate = $this->candidate('cand00000051', 'Schneckenberg', groupId: '51');
        $department = (new Department())->setId('dep000000051');
        $verification = $this->confirmed('51');
        $this->verifier->expects(self::once())->method('verify')
            ->with(self::anything(), '1131', '51')
            ->willReturn($verification);
        $this->provisioner->expects(self::once())->method('provision')
            ->willReturnCallback(function (User $user, MiDataMaterialwartVerification $given, ?MiDataDepartmentOnboarding $offer) use ($verification, $department): MiDataDepartmentProvisioningResult {
                self::assertSame($verification, $given);
                self::assertSame('51', $offer?->getExternalDepartmentGroupId());

                return new MiDataDepartmentProvisioningResult($department, true, ['51'], true);
            });

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, (string) $candidate->getId(), $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $outcome->status);
        self::assertCount(1, $this->offers(), 'the verified selection becomes a real offer');
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function unusableCandidateIds(): iterable
    {
        yield 'foreign candidate' => ['cand0foreign'];
        yield 'manipulated id' => ['manipulated1'];
    }

    #[DataProvider('unusableCandidateIds')]
    public function testForeignManipulatedOrUnsupportedCandidatesCreateNothing(string $candidateId): void
    {
        $this->givenIdentity('1131');
        $this->candidate('cand0foreign', 'Fremd', (new User())->setId('user00000002'));
        $this->candidate('cand0badrole', 'Rolle', roleClass: 'Group::Abteilung::AbteilungsleitungStv');
        $this->verifier->expects(self::never())->method('verify');
        $this->provisioner->expects(self::never())->method('provision');

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, $candidateId, $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::DENIED, $outcome->status);
        self::assertSame('candidate_not_found', $outcome->reason);
        self::assertSame([], $this->offers());
    }

    public function testExpiredCandidateIsRejected(): void
    {
        $this->candidate('cand0expired', 'Alt', expiresAt: new \DateTime('-1 second'));
        $this->verifier->expects(self::never())->method('verify');

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, 'cand0expired', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::EXPIRED, $outcome->status);
    }

    /**
     * @return iterable<string, array{0: MiDataMaterialwartVerificationStatus, 1: MiDataDepartmentOnboardingOutcomeStatus}>
     */
    public static function failedCandidateVerifications(): iterable
    {
        yield 'role removed, inactive or wrong group type' => [MiDataMaterialwartVerificationStatus::NOT_CONFIRMED, MiDataDepartmentOnboardingOutcomeStatus::DENIED];
        yield 'unexpected structure' => [MiDataMaterialwartVerificationStatus::UNSUPPORTED_STRUCTURE, MiDataDepartmentOnboardingOutcomeStatus::UNSUPPORTED_STRUCTURE];
        yield 'MiData unavailable' => [MiDataMaterialwartVerificationStatus::UNAVAILABLE, MiDataDepartmentOnboardingOutcomeStatus::UNAVAILABLE];
    }

    #[DataProvider('failedCandidateVerifications')]
    public function testCandidateWhoseFreshVerificationFailsCreatesNoOffer(
        MiDataMaterialwartVerificationStatus $verificationStatus,
        MiDataDepartmentOnboardingOutcomeStatus $expected,
    ): void {
        $this->givenIdentity('1131');
        $this->candidate('cand00000051', 'Schneckenberg', groupId: '51');
        $this->verifier->method('verify')->willReturn(new MiDataMaterialwartVerification($verificationStatus));
        $this->provisioner->expects(self::never())->method('provision');

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, 'cand00000051', $this->session());

        self::assertSame($expected, $outcome->status);
        self::assertSame([], $this->offers());
    }

    public function testCandidateWithUnmappedBundBecomesAnAdminRequest(): void
    {
        $this->givenIdentity('1131');
        $this->candidate('cand00000051', 'Schneckenberg', groupId: '51');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('findMappedBundOrganisation')
            ->willThrowException(new MiDataStructureConflictException('bund_not_mapped', '1'));
        $this->provisioner->expects(self::never())->method('provision');
        $this->notifier->expects(self::once())->method('notifyAdminJoinRequestCreated');

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, 'cand00000051', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::ADMIN_REQUESTED, $outcome->status);
        $request = $this->adminRequests()[0] ?? null;
        self::assertNotNull($request);
        self::assertNull($request->getRequestedOrganisationId());
        self::assertStringContainsString('bund_not_mapped', (string) $request->getMessage());
    }

    public function testCandidateOfAnotherMiDataPersonIsDenied(): void
    {
        $this->givenIdentity('2222');
        $this->candidate('cand00000051', 'Schneckenberg', groupId: '51');
        $this->verifier->expects(self::never())->method('verify');

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, 'cand00000051', $this->session());

        self::assertSame('identity_mismatch', $outcome->reason);
    }

    public function testRepeatedLoginRefreshesTheExistingOffer(): void
    {
        $existing = $this->offer();
        $existing->setCompletedAt(new \DateTime('-1 day'));
        $existing->setExpiresAt(new \DateTime('-1 hour'));
        $this->givenMappedBund();
        $this->onboardings->method('findOneForUserAndExternalGroup')->willReturn($existing);
        $this->givenVerifierConfirmsEveryGroup();

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')]));

        self::assertSame([], $this->offers());
        self::assertNull($existing->getCompletedAt());
        self::assertFalse($existing->isExpired(new \DateTime()));
    }

    public function testCompletionCreatesTheStructureForTheStoredExternalGroup(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $offer = $this->offer();
        $this->givenOffer($offer);
        $this->givenIdentity('1131');
        $department = (new Department())->setId('dep000000051');
        $verification = $this->confirmed('51');
        $this->verifier->expects(self::once())->method('verify')
            ->with(self::anything(), '1131', '51')
            ->willReturn($verification);
        $this->provisioner->expects(self::once())->method('provision')
            ->with($this->user, $verification, $offer)
            ->willReturn(new MiDataDepartmentProvisioningResult($department, true, ['49', '50', '51'], true));

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $outcome->status);
        self::assertSame($department, $outcome->department);
    }

    public function testCompletionForAnExistingAbteilungJoinsOrKeepsTheMembership(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $department = (new Department())->setId('dep000000051');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')->willReturnOnConsecutiveCalls(
            new MiDataDepartmentProvisioningResult($department, false, [], true),
            new MiDataDepartmentProvisioningResult($department, false, [], false),
        );

        $service = $this->service();
        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::JOINED, $service->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->status);
        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::ALREADY_MEMBER, $service->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->status);
    }

    public function testSuccessfulCompletionClosesTheLegacyAutomaticSupportRequest(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $department = (new Department())->setId('dep000000051');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')->willReturn(new MiDataDepartmentProvisioningResult($department, true, ['51'], true));
        $this->supportQueue->expects(self::once())->method('resolveForAssignedUser')
            ->with($this->user, $department, 'midata_onboarding')->willReturn(1);

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->status);
    }

    public function testFailingSupportCleanupDoesNotFailTheOnboarding(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $department = (new Department())->setId('dep000000051');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')->willReturn(new MiDataDepartmentProvisioningResult($department, false, [], true));
        $this->supportQueue->method('resolveForAssignedUser')->willThrowException(new \RuntimeException('db down'));

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::JOINED, $outcome->status);
    }

    public function testDeniedCompletionDoesNotTouchSupportRequests(): void
    {
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $this->verifier->method('verify')->willReturn(new MiDataMaterialwartVerification(MiDataMaterialwartVerificationStatus::NOT_CONFIRMED));
        $this->supportQueue->expects(self::never())->method('resolveForAssignedUser');
        $this->provisioner->expects(self::never())->method('provision');

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame('role_not_confirmed', $outcome->reason);
    }

    public function testOfferOfAnotherUserOrUnknownIdIsDenied(): void
    {
        $this->onboardings->method('find')->willReturnCallback(fn (string $id): ?MiDataDepartmentOnboarding => $id === 'offer0000001'
            ? $this->offer(user: (new User())->setId('user00000002'))
            : null);
        $this->verifier->expects(self::never())->method('verify');

        self::assertSame('offer_not_found', $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->reason);
        self::assertSame('offer_not_found', $this->service()->completeFromOAuthCallback($this->user, 'manipulated1', $this->session())->reason);
    }

    public function testExpiredOfferIsRejected(): void
    {
        $offer = $this->offer();
        $offer->setExpiresAt(new \DateTime('-1 second'));
        $this->givenOffer($offer);
        $this->verifier->expects(self::never())->method('verify');

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::EXPIRED, $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->status);
    }

    public function testMiDataSessionOfAnotherPersonIsDenied(): void
    {
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $this->verifier->expects(self::never())->method('verify');

        self::assertSame('identity_mismatch', $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session('2222'))->reason);
    }

    public function testConflictsAreReported(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')->willReturnOnConsecutiveCalls(
            self::throwException(new MiDataStructureConflictException('department_mapping_hierarchy', '51')),
            self::throwException(new UniqueConstraintViolationException($this->createMock(DriverException::class), null)),
        );
        $service = $this->service();

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::ADMIN_REQUESTED, $service->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->status);
        self::assertSame('concurrent_change', $service->completeFromOAuthCallback($this->user, 'offer0000001', $this->session())->reason);
    }

    public function testSameAbteilungWithMaterialwartAndAbteilungsleitungYieldsOneMwCandidate(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();
        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('1641', MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG, 'Schneckenberg'),
            $this->userInfoRole('1641', MiDataSupportedRoleCatalog::MATERIALWART, 'Schneckenberg'),
            $this->userInfoRole('1642', 'Group::Abteilung::AbteilungsleitungStv', 'Stellvertretung'),
            ...$this->dcRoles(10),
        ]));

        $byGroup = [];
        foreach ($this->candidates as $candidate) {
            $byGroup[$candidate->getExternalGroupId()] = $candidate->getExternalRoleClass();
        }
        self::assertSame(MiDataSupportedRoleCatalog::MATERIALWART, $byGroup['1641']);
        self::assertSame(MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG_STV, $byGroup['1642']);
        self::assertSame('dep-dc', MiDataSupportedRoleCatalog::membershipRole($byGroup['1642']), 'Stellvertretung becomes dc');
        self::assertCount(12, $byGroup);
    }

    public function testManyDcRolesUseSearchModeButMwIsStillVerifiedDirectly(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('1641', MiDataSupportedRoleCatalog::MATERIALWART, 'Schneckenberg'),
            ...$this->dcRoles(38),
        ]));

        self::assertSame(1, $offered);
        self::assertSame(['1641'], $this->verifiedGroups, 'no dc hierarchy is verified at login');
        self::assertSame(1, $this->roleLoads);
        self::assertCount(39, $this->candidates);
        self::assertTrue($this->service()->isSearchRequired($this->user));
    }

    public function testUpToTenMixedAbteilungenAreAllVerified(): void
    {
        $this->givenMappedBund();
        $this->givenVerifierConfirmsEveryGroup();

        $offered = $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('1641', MiDataSupportedRoleCatalog::MATERIALWART, 'Schneckenberg'),
            ...$this->dcRoles(9),
        ]));

        self::assertSame(10, $offered);
        self::assertSame(1, $this->roleLoads);
    }

    public function testRoleNameDoesNotMakeAnUnsupportedRoleACandidate(): void
    {
        $role = new HitobitoRole('1131', '51', 'Group::Abteilung::Coach', null, null, groupName: 'Pfadi', roleName: 'Abteilungsleiter*in', roleClass: 'Group::Abteilung::Coach');
        $this->verifier->expects(self::never())->method('loadRoles');

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$role]));

        self::assertCount(1, $this->candidates);
        $candidate = array_values($this->candidates)[0];
        self::assertSame('Group::Abteilung::Coach', $candidate->getExternalRoleClass(), 'only an ordinary member, never mw/dc');
        self::assertSame([], $this->offers());
    }

    public function testSelectedDcCandidateRequiresThatRoleFreshlyAndSetsUpDc(): void
    {
        $this->mappedDepartments['52'] = 'dep000000052';
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->candidate('cand00000052', 'Pfadi Dc', groupId: '52', roleClass: MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG);
        $verification = $this->confirmed('52', MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG);
        $this->verifier->expects(self::once())->method('verify')
            ->with(self::anything(), '1131', '52', null, null, MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG)
            ->willReturn($verification);
        $this->provisioner->expects(self::once())->method('provision')
            ->with($this->user, $verification, self::anything())
            ->willReturn(new MiDataDepartmentProvisioningResult((new Department())->setId('dep000000052'), true, ['52'], true));

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, 'cand00000052', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $outcome->status);
        self::assertSame(MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG, $this->offers()[0]->getExternalRoleClass());
    }

    public function testOffersAreListedMwFirstThenByName(): void
    {
        $this->onboardings->method('findOpenForUser')->willReturn([
            $this->offer('offerdc000a1', '61')->setDepartmentName('Alpha')->setExternalRoleClass(MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG),
            $this->offer('offermw000z1', '62')->setDepartmentName('Zeta'),
            $this->offer('offermw000b1', '63')->setDepartmentName('Beta'),
        ]);

        $ids = array_map(static fn (MiDataDepartmentOnboarding $offer): ?string => $offer->getId(), $this->service()->listOpenOffers($this->user));

        self::assertSame(['offermw000b1', 'offermw000z1', 'offerdc000a1'], $ids);
    }

    public function testSearchNormalizationHandlesCaseAndAccents(): void
    {
        self::assertSame('zurich', MiDataDepartmentOnboardingService::normalizeForSearch('  ZÜRICH '));
        self::assertSame('geneve', MiDataDepartmentOnboardingService::normalizeForSearch('Genève'));
    }

    public function testConflictDuringAutomaticAssignmentSendsNoAdminRequest(): void
    {
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->givenVerifierConfirmsEveryGroup();
        $this->provisioner->expects(self::once())->method('provision')
            ->willThrowException(new MiDataStructureConflictException('department_name_conflict', '51'));
        $this->notifier->expects(self::never())->method('notifyAdminJoinRequestCreated');

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51')]));

        self::assertSame([], $this->adminRequests(), 'the user can still ask the admins from the offer');
    }

    public function testMissingAbteilungIsSetUpFromMiDataAndTheOrganisationAdminsAreInformed(): void
    {
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $this->givenOffer($this->offer());
        $department = (new Department())->setId('dep000000051');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->expects(self::once())->method('provision')
            ->willReturn(new MiDataDepartmentProvisioningResult($department, true, ['50', '51'], true));
        $this->notifier->expects(self::once())->method('notifyMiDataDepartmentCreated')->with($this->user, $department);
        $this->notifier->expects(self::never())->method('notifyAdminJoinRequestCreated');

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $outcome->status);
        self::assertSame([], $this->adminRequests());
    }

    public function testStructureConflictBecomesAnAdminRequestWithEvidence(): void
    {
        $this->givenMappedBund();
        $this->givenIdentity('1131');
        $offer = $this->offer();
        $this->givenOffer($offer);
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')
            ->willThrowException(new MiDataStructureConflictException('department_name_conflict', '51'));
        $this->notifier->expects(self::once())->method('notifyAdminJoinRequestCreated');

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::ADMIN_REQUESTED, $outcome->status);
        $requests = $this->adminRequests();
        self::assertCount(1, $requests);
        $request = $requests[0];
        self::assertSame('Abteilung 51', $request->getRequestedDepartmentName());
        self::assertSame('org000000001', $request->getRequestedOrganisationId());
        self::assertSame('Pfadi Luzern › Corps Musegg', $request->getRequestedAffiliation());
        self::assertSame('Corps Musegg', $request->getRequestedParentDepartmentName());
        self::assertStringContainsString('MiData-Nachweis: Materialwart der Abteilung «Abteilung 51»', (string) $request->getMessage());
        self::assertStringContainsString('department_name_conflict', (string) $request->getMessage());
        self::assertSame($offer, $request->getMidataOnboarding());
        self::assertNotNull($offer->getCompletedAt(), 'hidden from the offers while the admin decides');
        self::assertSame('51', $offer->getStructureSnapshot()['department']['id'] ?? null);
    }

    public function testAdminApprovalCreatesTheStructureFromTheEvidenceAndReleasesReservations(): void
    {
        $offer = $this->offer();
        $offer->setStructureSnapshot($this->snapshotOf($this->confirmed('51')));
        $request = (new AdminJoinRequest())->setUser($this->user)->setMidataOnboarding($offer);
        $department = (new Department())->setId('dep000000051');
        $this->verifier->expects(self::never())->method('verify');
        $this->provisioner->expects(self::once())->method('provision')
            ->willReturnCallback(function (User $user, MiDataMaterialwartVerification $verification, ?MiDataDepartmentOnboarding $given) use ($offer, $department): MiDataDepartmentProvisioningResult {
                self::assertSame($this->user, $user);
                self::assertSame($offer, $given);
                self::assertTrue($verification->isConfirmed());
                self::assertSame('51', $verification->department?->id);
                self::assertSame(['50'], array_map(static fn (HitobitoGroup $group): string => $group->id, $verification->regions));
                self::assertSame('49', $verification->kantonalverband?->id);
                self::assertSame(MiDataSupportedRoleCatalog::MATERIALWART, $verification->role?->type);

                return new MiDataDepartmentProvisioningResult($department, true, ['51'], true);
            });
        $reservedUser = (new User())->setId('user00000003');
        $reservation = (new MiDataMembershipCandidate())->setId('reserved0001')->setUser($reservedUser)->setExternalGroupId('51')
            ->setReservedAt(new \DateTime());
        $this->candidateRepository->method('findReservedForExternalGroup')->with('midata', '51')->willReturn([$reservation]);
        $this->joinFlow->expects(self::once())->method('createMiDataVerifiedRequest')->with($reservedUser, $department);

        $outcome = $this->service()->approveAdminRequest($request);

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::CREATED, $outcome->status);
        self::assertSame($department, $outcome->department);
        self::assertContains($reservation, $this->removed);
    }

    public function testAdminApprovalWithoutEvidenceIsDenied(): void
    {
        $request = (new AdminJoinRequest())->setUser($this->user)->setMidataOnboarding($this->offer());
        $this->provisioner->expects(self::never())->method('provision');

        self::assertSame('evidence_missing', $this->service()->approveAdminRequest($request)->reason);
    }

    public function testMaterialwartJoiningAnExistingAbteilungNotifiesItsManagers(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenOffer($this->offer());
        $this->givenIdentity('1131');
        $department = (new Department())->setId('dep000000051');
        $this->verifier->method('verify')->willReturn($this->confirmed('51'));
        $this->provisioner->method('provision')->willReturn(new MiDataDepartmentProvisioningResult($department, false, [], true));
        $this->notifier->expects(self::once())->method('notifyMiDataManagerJoined')->with($this->user, $department);

        $outcome = $this->service()->completeFromOAuthCallback($this->user, 'offer0000001', $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::JOINED, $outcome->status);
    }

    public function testOrdinaryMemberOfAnExistingAbteilungAsksItsManagers(): void
    {
        $this->mappedDepartments['51'] = 'dep000000051';
        $this->givenIdentity('1131');
        $candidate = $this->candidate('cand00000051', 'Pfadi 51', groupId: '51', roleClass: 'Group::Pfadi::Mitleitung');
        $this->verifier->expects(self::never())->method('verify');
        $this->provisioner->expects(self::never())->method('provision');
        $this->joinFlow->expects(self::once())->method('submitForDepartment')
            ->willReturnCallback(fn (User $user, Department $department): DepartmentJoinOutcome => new DepartmentJoinOutcome(
                DepartmentJoinOutcomeStatus::REQUEST_CREATED,
                $department,
            ));

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, (string) $candidate->getId(), $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::REQUEST_SENT, $outcome->status);
        self::assertSame('dep000000051', $outcome->department?->getId());
    }

    public function testOrdinaryMemberOfAMissingAbteilungIsReservedAfterVerification(): void
    {
        $this->givenIdentity('1131');
        $candidate = $this->candidate('cand00000051', 'Pfadi 51', groupId: '51', roleClass: 'Group::Pfadi::Mitleitung');
        $this->membershipVerifier->expects(self::once())->method('verifyExternalGroup')->with('1131', '51')
            ->willReturn(new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::CONFIRMED));
        $this->joinFlow->expects(self::never())->method('submitForDepartment');

        $service = $this->service();
        $outcome = $service->completeCandidateFromOAuthCallback($this->user, (string) $candidate->getId(), $this->session());

        self::assertSame(MiDataDepartmentOnboardingOutcomeStatus::RESERVED, $outcome->status);
        self::assertNotNull($candidate->getReservedAt());
        self::assertFalse($candidate->isExpired(new \DateTime('+6 months')));
        self::assertSame([$candidate], $service->listReservations($this->user));
        self::assertSame([], $service->listDirectCandidates($this->user), 'a reservation is not offered again');

        $service->offerFromOAuthCallback($this->user, $this->session(roles: [$this->userInfoRole('51', 'Group::Abteilung::Coach', 'Pfadi 51')]));
        self::assertSame($candidate, $this->candidates['cand00000051'] ?? null, 'a later login keeps the reservation');
        self::assertNotNull($candidate->getReservedAt());
    }

    public function testReservationAsksTheOrganisationChainTakenFromMiData(): void
    {
        $this->mappedDepartments['49'] = 'dep000000049';
        $this->givenIdentity('1131');
        $candidate = $this->candidate('cand00000051', 'Pfadi 51', groupId: '51', roleClass: 'Group::Pfadi::Mitleitung');
        $this->membershipVerifier->method('verifyExternalGroup')
            ->willReturn(new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::CONFIRMED));
        $this->groupLookup->method('getGroup')->willReturnCallback(static fn (string $provider, string $token, string $groupId): ?HitobitoGroup => match ($groupId) {
            '51' => new HitobitoGroup('51', '50', 'Group::Abteilung', 'Pfadi Schneckenberg', '51'),
            '50' => new HitobitoGroup('50', '49', 'Group::Region', 'Corps Musegg', '50'),
            '49' => new HitobitoGroup('49', '1', 'Group::Kantonalverband', 'Pfadi Luzern', '49'),
            '1' => new HitobitoGroup('1', null, 'Group::Bund', 'PBS', '1'),
            default => null,
        });
        $this->notifier->expects(self::once())->method('notifyAdminJoinRequestCreated');

        $this->service()->completeCandidateFromOAuthCallback($this->user, (string) $candidate->getId(), $this->session());

        $requests = $this->adminRequests();
        self::assertCount(1, $requests);
        self::assertSame('Pfadi Schneckenberg', $requests[0]->getRequestedDepartmentName());
        self::assertSame('Corps Musegg › Pfadi Luzern', $requests[0]->getRequestedAffiliation());
        self::assertSame('dep000000049', $requests[0]->getRequestedParentDepartmentId(), 'nearest Department of the chain in eMatChef');
        self::assertSame('pending', $requests[0]->getStatus());
    }

    public function testSettingUpTheAbteilungClosesTheMembersRequest(): void
    {
        $offer = $this->offer();
        $offer->setStructureSnapshot($this->snapshotOf($this->confirmed('51')));
        $department = (new Department())->setId('dep000000051');
        $this->provisioner->method('provision')->willReturn(new MiDataDepartmentProvisioningResult($department, true, ['51'], true));
        $member = (new User())->setId('user00000003');
        $reservation = (new MiDataMembershipCandidate())->setId('reserved0001')->setUser($member)->setExternalGroupId('51')
            ->setReservedAt(new \DateTime());
        $this->candidateRepository->method('findReservedForExternalGroup')->willReturn([$reservation]);
        $memberRequest = (new AdminJoinRequest())->setId('adminreq0001')->setUser($member)->setStatus('pending');
        $otherRequest = (new AdminJoinRequest())->setId('adminreq0002')->setUser($member)->setStatus('pending');
        $events = $this->createMock(EntityRepository::class);
        $events->method('findBy')->willReturn([
            (new AdminJoinRequestEvent())->setAdminJoinRequest($memberRequest)->setUser($member)->setAction('created')
                ->setPayload(['source' => 'midata_member', 'external_group_id' => '51']),
            (new AdminJoinRequestEvent())->setAdminJoinRequest($otherRequest)->setUser($member)->setAction('created')
                ->setPayload(['source' => 'midata_member', 'external_group_id' => '52']),
        ]);
        $memberships = $this->entityManager->getRepository(Membership::class);
        $generic = $this->entityManager->getRepository(AdminJoinRequest::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager->method('getRepository')->willReturnCallback(
            static fn (string $class): EntityRepository => match ($class) {
                Membership::class => $memberships,
                AdminJoinRequestEvent::class => $events,
                default => $generic,
            },
        );

        $this->service()->approveAdminRequest((new AdminJoinRequest())->setUser($this->user)->setMidataOnboarding($offer));

        self::assertSame('assigned', $memberRequest->getStatus());
        self::assertSame($department, $memberRequest->getAssignedDepartment());
        self::assertSame('pending', $otherRequest->getStatus(), 'only the request for this Abteilung');
    }

    public function testUnconfirmedOrdinaryMembershipIsNotReserved(): void
    {
        $this->givenIdentity('1131');
        $candidate = $this->candidate('cand00000051', 'Pfadi 51', groupId: '51', roleClass: 'Group::Pfadi::Mitleitung');
        $this->membershipVerifier->method('verifyExternalGroup')
            ->willReturn(new MiDataDepartmentVerificationResult(MiDataDepartmentVerificationStatus::NOT_CONFIRMED));

        $outcome = $this->service()->completeCandidateFromOAuthCallback($this->user, (string) $candidate->getId(), $this->session());

        self::assertSame('membership_not_confirmed', $outcome->reason);
        self::assertNull($candidate->getReservedAt());
    }

    public function testRoleInAStufeNominatesItsAbteilungAsMemberCandidate(): void
    {
        $this->groupLookup->method('getGroup')->willReturnCallback(static fn (string $provider, string $token, string $groupId): ?HitobitoGroup => match ($groupId) {
            '77' => new HitobitoGroup('77', '51', 'Group::Pfadi', 'Trupp Falken', '51'),
            '51' => new HitobitoGroup('51', '50', 'Group::Abteilung', 'Pfadi Schneckenberg', '51'),
            '50' => new HitobitoGroup('50', '49', 'Group::Region', 'Corps Musegg', '50'),
            default => null,
        });

        $this->service()->offerFromOAuthCallback($this->user, $this->session(roles: [
            $this->userInfoRole('77', 'Group::Pfadi::Einheitsleitung', 'Trupp Falken'),
            $this->userInfoRole('50', 'Group::Region::Mitarbeiter', 'Corps Musegg'),
        ]));

        self::assertCount(1, $this->candidates, 'a role in a Region is no Abteilung membership');
        $candidate = array_values($this->candidates)[0];
        self::assertSame('51', $candidate->getExternalGroupId());
        self::assertSame('Pfadi Schneckenberg', $candidate->getDisplayName());
    }

    public function testCandidatesCanBeLimitedToExistingAbteilungen(): void
    {
        $this->mappedDepartments['0051'] = 'dep000000051';
        $this->candidate('cand00000051', 'Pfadi Bern');
        $this->candidate('cand00000052', 'Pfadi Biel');

        $service = $this->service();
        self::assertCount(2, $service->searchCandidates($this->user, 'pfadi'));
        $existing = $service->searchCandidates($this->user, 'pfadi', true);
        self::assertSame(['cand00000051'], array_map(static fn (MiDataMembershipCandidate $candidate): ?string => $candidate->getId(), $existing));
        self::assertCount(2, $service->listDirectCandidates($this->user));
    }

    /**
     * @return list<AdminJoinRequest>
     */
    private function adminRequests(): array
    {
        return array_values(array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof AdminJoinRequest));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotOf(MiDataMaterialwartVerification $verification): array
    {
        $method = new \ReflectionMethod(MiDataDepartmentOnboardingService::class, 'snapshot');

        return $method->invoke(null, $verification);
    }

    private function service(): MiDataDepartmentOnboardingService
    {
        return new MiDataDepartmentOnboardingService(
            $this->entityManager,
            $this->onboardings,
            $this->candidateRepository,
            $this->externalIdentities,
            $this->structureIdentities,
            $this->verifier,
            $this->provisioner,
            $this->supportQueue,
            $this->createMock(LoggerInterface::class),
            $this->joinFlow,
            $this->membershipVerifier,
            $this->groupLookup,
            $this->notifier,
        );
    }

    /**
     * @return list<MiDataDepartmentOnboarding>
     */
    private function offers(): array
    {
        return array_values(array_filter($this->persisted, static fn (object $entity): bool => $entity instanceof MiDataDepartmentOnboarding));
    }

    /**
     * @return list<string>
     */
    private function sortedOfferGroups(): array
    {
        $groups = array_map(static fn (MiDataDepartmentOnboarding $offer): string => $offer->getExternalDepartmentGroupId(), $this->offers());
        sort($groups);

        return $groups;
    }

    private function givenVerifierConfirmsEveryGroup(): void
    {
        $this->verifier->method('verify')->willReturnCallback(
            function (HitobitoOAuthSession $session, string $personId, string $groupId, ?\DateTimeImmutable $today = null, ?array $roles = null): MiDataMaterialwartVerification {
                self::assertNotNull($roles, 'preloaded roles are reused');
                $this->verifiedGroups[] = $groupId;

                return $this->confirmed($groupId);
            },
        );
    }

    private function givenOffer(MiDataDepartmentOnboarding $offer): void
    {
        $this->onboardings->method('find')->with('offer0000001')->willReturn($offer);
    }

    private function givenIdentity(string $externalUserId): void
    {
        // Mehrere MiData-Konten pro User möglich: gesucht wird genau die Identität mit der Subject-ID der Sitzung.
        $identity = (new ExternalIdentity())->setUser($this->user)->setProvider('midata')->setExternalUserId($externalUserId);
        $this->externalIdentities->method('findOneBy')->willReturnCallback(
            static fn (array $criteria): ?ExternalIdentity => ($criteria['provider'] ?? null) === 'midata' && ($criteria['externalUserId'] ?? null) === $externalUserId ? $identity : null,
        );
    }

    private function givenMappedBund(): void
    {
        $this->provisioner->method('findMappedBundOrganisation')->willReturn((new Organisation())->setId('org000000001'));
    }

    private function candidate(
        string $id,
        string $name,
        ?User $user = null,
        string $groupId = '0',
        string $roleClass = MiDataMaterialwartVerifier::MATERIALWART_ROLE_CLASS,
        ?\DateTime $expiresAt = null,
    ): MiDataMembershipCandidate {
        $candidate = (new MiDataMembershipCandidate())
            ->setId($id)
            ->setUser($user ?? $this->user)
            ->setExternalGroupId($groupId === '0' ? substr($id, -4) : $groupId)
            ->setExternalRoleClass($roleClass)
            ->setDisplayName($name)
            ->setExpiresAt($expiresAt ?? new \DateTime('+1 hour'));

        return $this->candidates[$id] = $candidate;
    }

    private function offer(string $id = 'offer0000001', string $groupId = '51', ?User $user = null): MiDataDepartmentOnboarding
    {
        return (new MiDataDepartmentOnboarding())
            ->setId($id)
            ->setUser($user ?? $this->user)
            ->setExternalPersonId('1131')
            ->setExternalDepartmentGroupId($groupId)
            ->setExternalRoleClass(MiDataMaterialwartVerifier::MATERIALWART_ROLE_CLASS)
            ->setExpiresAt(new \DateTime('+1 hour'));
    }

    /**
     * @return list<HitobitoRole>
     */
    private function dcRoles(int $count): array
    {
        return array_map(
            fn (int $index): HitobitoRole => $this->userInfoRole((string) (200 + $index), MiDataSupportedRoleCatalog::ABTEILUNGSLEITUNG, sprintf('Dc %02d', $index)),
            range(1, $count),
        );
    }

    private function confirmed(string $groupId, string $roleClass = MiDataSupportedRoleCatalog::MATERIALWART): MiDataMaterialwartVerification
    {
        return new MiDataMaterialwartVerification(
            MiDataMaterialwartVerificationStatus::CONFIRMED,
            '1131',
            new HitobitoGroup($groupId, '50', 'Group::Abteilung', 'Abteilung ' . $groupId, $groupId),
            [new HitobitoGroup('50', '49', 'Group::Region', 'Corps Musegg', '50')],
            new HitobitoGroup('49', '1', 'Group::Kantonalverband', 'Pfadi Luzern', '49'),
            new HitobitoGroup('1', '1113', 'Group::Bund', 'Pfadibewegung Schweiz', '1'),
            new HitobitoRole('1131', $groupId, $roleClass, null, null),
        );
    }

    /**
     * @param list<HitobitoRole> $roles
     */
    private function session(string $subject = '1131', array $roles = []): HitobitoOAuthSession
    {
        return new HitobitoOAuthSession('midata', 'access-token', new MiDataOAuthUserInfo($subject, null, false, null, null, $roles));
    }

    /**
     * @return list<HitobitoRole>
     */
    private function materialwartRoles(int $count): array
    {
        return array_map(
            fn (int $index): HitobitoRole => $this->userInfoRole((string) (100 + $index), null, sprintf('Abteilung %02d', $index)),
            range(1, $count),
        );
    }

    private function userInfoRole(
        string $groupId,
        ?string $roleClass = null,
        string $groupName = 'Pfadi Zytturm',
    ): HitobitoRole {
        $roleClass ??= MiDataMaterialwartVerifier::MATERIALWART_ROLE_CLASS;

        return new HitobitoRole('1131', $groupId, $roleClass, null, null, groupName: $groupName, roleClass: $roleClass);
    }
}
