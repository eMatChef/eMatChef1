<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\Activity;
use App\Entity\ActivityIssueReport;
use App\Entity\ActivityItem;
use App\Entity\ActivityPackItem;
use App\Entity\Address;
use App\Entity\Category;
use App\Entity\Group;
use App\Entity\MaterialItem;
use App\Entity\Membership;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Prüft IDs aus Formularen: Ein verknüpftes Objekt muss zum Department gehören. Unbekannte IDs behandelt der Aufrufer wie
 * bisher; bereits gespeicherte Verknüpfungen (`$current`) bleiben beim erneuten Speichern erlaubt.
 */
final class DepartmentReferenceGuard
{
    public const ADDRESS = 'address';
    /** Lieferant: Adresse des Departments oder globale Adresse */
    public const SUPPLIER = 'supplier';
    public const CATEGORY = 'category';
    public const GROUP = 'group';
    public const MEMBER = 'member';
    public const ACTIVITY = 'activity';
    public const ISSUE_REPORT = 'issue_report';

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param list<string>               $departmentIds erlaubte Departments (bei Aktivitäten Gastgeber und angenommene Gäste)
     * @param array<string, mixed>       $data          Anfrage
     * @param array<string, string>      $fields        Feldname => Art (Konstanten dieser Klasse)
     * @param array<string, string|null> $current       bereits gespeicherte IDs je Feld
     */
    public function denyForeign(array $departmentIds, array $data, array $fields, array $current = []): ?JsonResponse
    {
        foreach ($fields as $field => $kind) {
            $id = $data[$field] ?? null;
            if (!\is_scalar($id) || (string) $id === '' || (string) $id === ($current[$field] ?? null)) {
                continue;
            }
            if (!$this->belongs($kind, (string) $id, $departmentIds)) {
                return self::denied($field);
            }
        }

        return null;
    }

    /**
     * Material in einer Aktivität: vom Gastgeber oder einem angenommenen Gast, J+S-Material, oder schon in der Aktivität.
     *
     * @param iterable<mixed> $materialIds
     */
    public function denyForeignMaterial(Activity $activity, iterable $materialIds): ?JsonResponse
    {
        $departmentIds = self::activityDepartmentIds($activity);
        foreach ($materialIds as $id) {
            if (!\is_scalar($id) || (string) $id === '') {
                continue;
            }
            $material = $this->entityManager->getRepository(MaterialItem::class)->find((string) $id);
            if (!$material instanceof MaterialItem || $material->getIsJsMaterial() || \in_array($material->getDepartmentId(), $departmentIds, true)) {
                continue;
            }
            $line = ['activityId' => $activity->getId(), 'materialItemId' => (string) $id];
            if ($this->entityManager->getRepository(ActivityItem::class)->count($line) === 0
                && $this->entityManager->getRepository(ActivityPackItem::class)->count($line) === 0) {
                return self::denied('material_item_id');
            }
        }

        return null;
    }

    /** @return list<string> Gastgeber und Gast-Departments mit angenommener Einladung */
    public static function activityDepartmentIds(Activity $activity): array
    {
        $ids = [$activity->getDepartmentId()];
        foreach ($activity->getInvitedDepartments() ?? [] as $invite) {
            if (\is_array($invite) && ($invite['status'] ?? '') === 'accepted') {
                $ids[] = trim((string) ($invite['id'] ?? $invite['department_id'] ?? ''));
            }
        }

        return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
    }

    /** @param list<string> $departmentIds */
    private function belongs(string $kind, string $id, array $departmentIds): bool
    {
        if ($kind === self::MEMBER) {
            return $this->entityManager->getRepository(Membership::class)->count(['userId' => $id, 'departmentId' => $departmentIds]) > 0;
        }
        $entity = $this->entityManager->getRepository(match ($kind) {
            self::ADDRESS, self::SUPPLIER => Address::class,
            self::CATEGORY => Category::class,
            self::GROUP => Group::class,
            self::ACTIVITY => Activity::class,
            self::ISSUE_REPORT => ActivityIssueReport::class,
            default => throw new \LogicException("Unbekannte Art: $kind"),
        })->find($id);

        return match (true) {
            $entity === null => true,
            $entity instanceof Address && $entity->getScope() !== Address::SCOPE_DEPARTMENT => $kind === self::SUPPLIER && $entity->getScope() === Address::SCOPE_GLOBAL,
            $entity instanceof ActivityIssueReport => array_intersect(self::activityDepartmentIds($entity->getActivity()), $departmentIds) !== [],
            $entity instanceof Activity => array_intersect(self::activityDepartmentIds($entity), $departmentIds) !== [],
            default => \in_array($entity->getDepartmentId(), $departmentIds, true),
        };
    }

    private static function denied(string $field): JsonResponse
    {
        return new JsonResponse(['error' => 'Die Auswahl gehört nicht zu diesem Department.', 'field' => $field], 400);
    }
}
