<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Entity\ExternalStructureIdentity;
use App\Entity\Organisation;
use App\Repository\ExternalStructureIdentityRepository;
use App\Service\Auth\MiDataBundOrganisationMapping;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

final class MiDataBundOrganisationMappingTest extends TestCase
{
    public function testCreatesTheBundMapping(): void
    {
        $pbs = (new Organisation())->setId('org-pbs');
        $entityManager = $this->entityManager($pbs);
        $entityManager->expects(self::once())->method('persist')->with(self::callback(
            static fn (ExternalStructureIdentity $m): bool => $m->getProvider() === 'midata'
                && $m->getExternalGroupId() === '1'
                && $m->getOrganisation() === $pbs,
        ));
        $entityManager->expects(self::once())->method('flush');

        (new MiDataBundOrganisationMapping($entityManager, $this->createMock(ExternalStructureIdentityRepository::class)))->assign('org-pbs');
    }

    public function testRefusesToMoveTheBundOnceAbteilungenExist(): void
    {
        $existing = (new ExternalStructureIdentity())->setProvider('midata')->setExternalGroupId('1')
            ->setOrganisation((new Organisation())->setId('org-pbs'));
        $repository = $this->createMock(ExternalStructureIdentityRepository::class);
        $repository->method('findOneByProviderAndExternalGroupId')->willReturn($existing);
        $repository->method('findByOrganisation')->willReturn([]);
        $repository->method('countDepartmentMappings')->willReturn(3);
        $entityManager = $this->entityManager((new Organisation())->setId('org-other'));
        $entityManager->expects(self::never())->method('flush');

        $this->expectException(\InvalidArgumentException::class);
        (new MiDataBundOrganisationMapping($entityManager, $repository))->assign('org-other');
    }

    public function testRejectsAnUnknownOrganisation(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new MiDataBundOrganisationMapping($this->entityManager(null), $this->createMock(ExternalStructureIdentityRepository::class)))->assign('nope');
    }

    private function entityManager(?Organisation $found): EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject
    {
        $organisations = $this->createMock(EntityRepository::class);
        $organisations->method('find')->willReturn($found);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($organisations);

        return $entityManager;
    }
}
