<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\Profile;
use App\Entity\User;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Util\DemoAccounts;
use Doctrine\ORM\EntityManagerInterface;

/** Löst Demo-Konten (Schlüssel aus demo-accounts.json) zu Benutzern auf; Zeitleisten-Aktionen handeln als diese Konten. */
final class DemoActors
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function user(string $account): User
    {
        $profile = $this->entityManager->getRepository(Profile::class)->findOneBy(['email' => DemoAccounts::email($account)]);
        $user = $profile instanceof Profile ? $this->entityManager->getRepository(User::class)->findOneBy(['profileId' => $profile->getId()]) : null;

        return $user instanceof User ? $user : throw new DemoScenarioException(sprintf('Zeitleiste: Demo-Konto «%s» existiert nicht (Szenario zuerst synchronisieren).', $account));
    }
}
