<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Schreibschutz eines vom Superadmin deaktivierten Departments (Entscheid PO, 2026-12-07): Schreibende Anfragen,
 * die das Department im Pfad, im Query-Parameter oder im JSON-Body (`department_id`) nennen, werden abgewiesen.
 * Globale Admins im Scope bleiben frei (Reaktivieren, Löschen). Abgeschlossene Grossanlässe regelt
 * GrossanlassArchiveGateSubscriber.
 */
final class DepartmentArchiveGateSubscriber implements EventSubscriberInterface
{
    private const PATH_PATTERN = '#^/api/departments/([^/]+)(?:/.*)?$#';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TokenStorageInterface $tokens,
        private readonly AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onRequest', 0]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || \in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $departmentId = self::departmentIdOf($request);
        if ($departmentId === null) {
            return;
        }
        $user = $this->tokens->getToken()?->getUser();
        if (!$user instanceof User) {
            return;
        }
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department instanceof Department || !$department->isArchived() || $department->isGrossanlass()) {
            return;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $department->getId())) {
            return;
        }
        $event->setResponse(new JsonResponse(['error' => 'Dieses Department ist deaktiviert und nur noch lesbar.', 'code' => 'department_archived'], 403));
    }

    public static function departmentIdOf(Request $request): ?string
    {
        if (preg_match(self::PATH_PATTERN, $request->getPathInfo(), $m)) {
            return $m[1];
        }
        $id = $request->query->get('department_id');
        if (\is_string($id) && $id !== '') {
            return $id;
        }
        $body = json_decode((string) $request->getContent(), true);
        $id = \is_array($body) ? ($body['department_id'] ?? $body['departmentId'] ?? null) : null;

        return \is_string($id) && $id !== '' ? $id : null;
    }
}
