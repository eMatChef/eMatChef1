<?php

declare(strict_types=1);

namespace App\Tests\Wiring;

use App\EventListener\IdGeneratorSubscriber;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Der Listener, der neuen Entities ihre ID gibt, ist im echten Event-Manager registriert
 * (ein stilles Nicht-Registrieren würde erst beim Speichern auffallen).
 */
final class IdGeneratorListenerWiringTest extends TestCase
{
    public function testPrePersistListenerIsRegistered(): void
    {
        FreshKernel::run(function (Kernel $kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $listeners = $em->getEventManager()->getListeners('prePersist');

            self::assertContainsOnlyInstancesOf(IdGeneratorSubscriber::class, array_filter($listeners, static fn ($l) => $l instanceof IdGeneratorSubscriber));
            self::assertNotEmpty(array_filter($listeners, static fn ($l) => $l instanceof IdGeneratorSubscriber));
        });
    }
}
