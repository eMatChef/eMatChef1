<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\LogSystemSecurity;
use App\Service\Auth\SecurityNotificationService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;

/**
 * Sicherheitsmails erst nach dem erfolgreichen Speichern der Audit-Ereignisse versenden (keine Mail für eine
 * Änderung, die nicht gespeichert wurde). Welche Aktionen eine Mail auslösen, bestimmt {@see SecurityNotificationService}.
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postFlush)]
final class SecurityNotificationListener
{
    /** @var list<LogSystemSecurity> */
    private array $pending = [];

    public function __construct(
        private readonly SecurityNotificationService $notifications,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof LogSystemSecurity && isset(SecurityNotificationService::ACTION_EVENTS[$entity->getAction()])) {
            $this->pending[] = $entity;
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $events = $this->pending;
        $this->pending = [];
        foreach ($events as $event) {
            try {
                $this->notifications->notifyForAuditEvent($event);
            } catch (\Throwable $e) {
                // Sicherheitsmails blockieren die gespeicherte Aktion nie.
                $this->logger->warning('Sicherheitsmail fehlgeschlagen', ['action' => $event->getAction(), 'error' => $e->getMessage()]);
            }
        }
    }
}
