<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\EventListener\IdGeneratorSubscriber;
use App\Service\Clock\BusinessClock;
use App\Util\Id\EntityIdFactory;
use App\Util\Id\IdYearResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Unit-Tests mit gemocktem EntityManager haben keinen Doctrine-Listener: Wer `persist` nachbildet,
 * ruft hier den echten ID-Listener auf, damit neue Entities wie im Betrieb ihre ID bekommen.
 */
final class IdAssigningPersist
{
    public static function assign(object $entity, ?EntityManagerInterface $em = null): void
    {
        $stubs = new class ('stub') extends TestCase {
            public function em(): EntityManagerInterface
            {
                return $this->createStub(EntityManagerInterface::class);
            }

            public function kernel(): KernelInterface
            {
                $kernel = $this->createStub(KernelInterface::class);
                $kernel->method('getEnvironment')->willReturn('test');

                return $kernel;
            }
        };
        $em ??= $stubs->em();
        $listener = new IdGeneratorSubscriber(new EntityIdFactory(new IdYearResolver(new BusinessClock($em, $stubs->kernel()), $em)));
        $listener->prePersist(new PrePersistEventArgs($entity, $em));
    }
}
