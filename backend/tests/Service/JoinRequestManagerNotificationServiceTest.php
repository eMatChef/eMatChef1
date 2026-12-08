<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\AdminJoinRequest;
use App\Entity\Profile;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Admin\AdminCapabilityDepartmentScope;
use App\Service\JoinRequestManagerNotificationService;
use App\Service\MembershipNotificationEmailResolver;
use App\Service\UserEmailAliasService;
use App\Service\VerificationEmailService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class JoinRequestManagerNotificationServiceTest extends TestCase
{
    public function testRequestWithoutOrganisationOnlyReachesTheSuperadmins(): void
    {
        $superAdmin = $this->user('sa', ['ROLE_USER', 'ROLE_SUPERADMIN'], null, 'sa@example.ch');
        $orgChef = $this->user('oc', ['ROLE_USER', 'ROLE_ORGANISATIONSCHEF'], [
            'support_requests' => ['assign' => true],
            'scope' => ['organisation_ids' => ['org_1'], 'department_root_ids' => []],
        ], 'oc@example.ch');

        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn([$superAdmin, $orgChef]);
        $queryBuilder = $this->createMock(QueryBuilder::class);
        foreach (['innerJoin', 'addSelect', 'where', 'setParameter'] as $method) {
            $queryBuilder->method($method)->willReturnSelf();
        }
        $queryBuilder->method('getQuery')->willReturn($query);
        $users = $this->createMock(EntityRepository::class);
        $users->method('createQueryBuilder')->willReturn($queryBuilder);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($users);

        $mail = $this->createMock(VerificationEmailService::class);
        $mail->expects(self::once())->method('sendAdminJoinRequestManagerNotification')
            ->with('sa@example.ch');

        $service = new JoinRequestManagerNotificationService(
            $entityManager,
            $mail,
            new AdminCapabilityChecker($entityManager, new AdminCapabilityDepartmentScope($entityManager)),
            new MembershipNotificationEmailResolver($this->createMock(UserEmailAliasService::class)),
            $this->createMock(LoggerInterface::class),
            'https://app.example.ch',
        );

        $service->notifyAdminJoinRequestCreated(
            (new AdminJoinRequest())->setUser($this->user('member', ['ROLE_USER'], null, 'm@example.ch'))
                ->setRequestedDepartmentName('Pfadi Schneckenberg'),
        );
    }

    /**
     * @param list<string>              $roles
     * @param array<string, mixed>|null $capabilities
     */
    private function user(string $id, array $roles, ?array $capabilities, string $email): User
    {
        $profile = (new Profile())->setId('p_' . $id)->setEmail($email)->setRoles($roles)->setAdminCapabilities($capabilities);

        return (new User())->setId($id)->setProfileId('p_' . $id)->setProfile($profile)->setState('active');
    }
}
