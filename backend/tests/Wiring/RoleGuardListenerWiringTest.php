<?php

declare(strict_types=1);

namespace App\Tests\Wiring;

use App\EventListener\MembershipRoleGuardSubscriber;
use App\EventListener\ProfileAdminRoleGuardSubscriber;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/** Der Rollen-Wächter ist im echten Event-Manager für Anlegen und Ändern registriert. */
final class RoleGuardListenerWiringTest extends TestCase
{
    public function testGuardsAreRegistered(): void
    {
        FreshKernel::run(function (Kernel $kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            foreach ([ProfileAdminRoleGuardSubscriber::class, MembershipRoleGuardSubscriber::class] as $guard) {
                foreach (['prePersist', 'preUpdate'] as $event) {
                    self::assertNotEmpty(
                        array_filter($em->getEventManager()->getListeners($event), static fn ($l) => $l instanceof $guard),
                        "$guard $event",
                    );
                }
            }
        });
    }
}
