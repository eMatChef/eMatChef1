<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\ExternalStructureIdentity;
use App\Entity\Organisation;
use App\Repository\ExternalStructureIdentityRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Which eMatChef organisation the MiData Bund (PBS) belongs to, set by the superadmin together with the MiData login.
 * Without it, no Abteilung can be set up from MiData.
 */
class MiDataBundOrganisationMapping
{
    /** shortcut: the PBS Bund has group ID 1 in every MiData instance; make it configurable if another Bund appears. */
    public const BUND_GROUP_ID = '1';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ExternalStructureIdentityRepository $structureIdentities,
    ) {}

    public function organisation(): ?Organisation
    {
        return $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', self::BUND_GROUP_ID)?->getOrganisation();
    }

    /**
     * @throws \InvalidArgumentException when the organisation is unknown, already linked to another MiData group, or the
     *                                   Bund already has Abteilungen under another organisation
     */
    public function assign(string $organisationId): void
    {
        $organisation = $this->entityManager->getRepository(Organisation::class)->find($organisationId);
        if (!$organisation instanceof Organisation) {
            throw new \InvalidArgumentException('Die gewählte Organisation existiert nicht.');
        }
        $mapping = $this->structureIdentities->findOneByProviderAndExternalGroupId('midata', self::BUND_GROUP_ID);
        if ($mapping?->getOrganisation() === $organisation) {
            return;
        }
        foreach ($this->structureIdentities->findByOrganisation($organisation) as $other) {
            if ($other->getProvider() === 'midata' && $other !== $mapping) {
                throw new \InvalidArgumentException('Die Organisation ist bereits einer anderen MiData-Gruppe zugeordnet.');
            }
        }

        if ($mapping === null) {
            $mapping = (new ExternalStructureIdentity())
                ->setProvider('midata')
                ->setExternalGroupId(self::BUND_GROUP_ID)
                ->setExternalType('Group::Bund')
                ->setExternalName('Pfadibewegung Schweiz')
                ->setOrganisation($organisation);
            $this->entityManager->persist($mapping);
        } elseif ($this->structureIdentities->countDepartmentMappings('midata') > 0) {
            // Moving the Bund would split already created Abteilungen across organisations.
            throw new \InvalidArgumentException('Aus MiData wurden bereits Abteilungen eingerichtet; die Organisation kann nicht mehr gewechselt werden.');
        } else {
            $mapping->setOrganisation($organisation);
        }
        $this->entityManager->flush();
    }
}
