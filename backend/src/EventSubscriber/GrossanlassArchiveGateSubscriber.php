<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Grossanlass\GrossanlassAccessRoles;
use App\Service\Grossanlass\GrossanlassAccessService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Serverseitiger Schreibschutz eines archivierten Grossanlasses (Entscheid PO, 2026-10-27): Nach dem Abschluss ist nur noch
 * Lesen möglich, und zwar für die Leitung und Personen mit der Rolle `ga-archiveviewer`. Globale Admins im Scope des
 * Departments und Nicht-Mitglieder bleiben unberührt (die Endpunkte prüfen selbst).
 */
final class GrossanlassArchiveGateSubscriber implements EventSubscriberInterface
{
    private const PATTERN = '#^/api/departments/([^/]+)/grossanlass(?:/.*)?$#';
    private const READERS = ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv', 'archiveviewer'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenStorageInterface $tokens,
        private readonly GrossanlassAccessService $access,
        private readonly AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 0]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !preg_match(self::PATTERN, $event->getRequest()->getPathInfo(), $m)) {
            return;
        }
        $user = $this->tokens->getToken()?->getUser();
        if (!$user instanceof User) {
            return;
        }
        $department = $this->entityManager->getRepository(Department::class)->find($m[1]);
        if (!$department instanceof Department || !$department->isGrossanlass() || !$department->isArchived()) {
            return;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $department->getId())) {
            return;
        }
        $role = $this->access->membershipRole($user, $department);
        if ($role === null) {
            return;
        }
        if (!\in_array($event->getRequest()->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $event->setResponse(new JsonResponse(['error' => 'Der Anlass ist abgeschlossen und nur noch lesbar.', 'code' => 'grossanlass_archived'], 403));

            return;
        }
        if (!GrossanlassAccessRoles::isOneOf($role, self::READERS)) {
            $event->setResponse(new JsonResponse(['error' => 'Der Anlass ist abgeschlossen. Lesen dürfen die Leitung und Archiv-Leser.', 'code' => 'grossanlass_archived_no_access'], 403));
        }
    }
}
