<?php

declare(strict_types=1);

namespace App\Util\Id;

use App\Entity\Activity;
use App\Entity\Department;
use App\Entity\DepartmentDisplayScreen;
use App\Entity\DepartmentGrossanlassConfig;
use App\Entity\DepartmentGrossanlassTask;
use App\Entity\DepartmentGrossanlassTour;
use App\Entity\DepartmentGrossanlassTourItem;
use App\Entity\DepartmentGrossanlassTourStop;
use App\Entity\DepartmentGrossanlassOrderArchiveLog;
use App\Entity\DepartmentGrossanlassOrderEvent;
use App\Entity\DepartmentGrossanlassTaskEvent;
use App\Entity\ActivityPackSessionPresence;
use App\Entity\DepartmentDisplayLayoutRevision;
use App\Entity\Group;
use App\Service\Clock\BusinessClock;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Jahr für IDs mit Jahresregel ({@see IdRegistry}): Entstehung nach Geschäftszeit,
 * Buchungsjahr, Anlassjahr des Grossanlasses oder Jahr der Aktivität.
 */
final class IdYearResolver
{
    /** Getter, die das übergeordnete Objekt liefern. */
    private const PARENT_GETTERS = [
        'getActivity', 'getMaterialItem', 'getWorkshopTicket', 'getDelivery', 'getJsOrder',
        'getPackContainer', 'getTour', 'getPack', 'getProcurementLine', 'getDepartment',
    ];

    /** Übergeordnetes Objekt nur als ID vorhanden: Entity => [Getter, Klasse]. */
    private const PARENT_IDS = [
        DepartmentGrossanlassTourStop::class => ['getTourId', DepartmentGrossanlassTour::class],
        DepartmentGrossanlassTourItem::class => ['getTourId', DepartmentGrossanlassTour::class],
        DepartmentGrossanlassTaskEvent::class => ['getTaskId', DepartmentGrossanlassTask::class],
        DepartmentGrossanlassOrderEvent::class => ['getGroupId', Group::class],
        DepartmentGrossanlassOrderArchiveLog::class => ['getGroupId', Group::class],
        ActivityPackSessionPresence::class => ['getActivityId', Activity::class],
        DepartmentDisplayLayoutRevision::class => ['getScreenId', DepartmentDisplayScreen::class],
    ];

    private const MAX_DEPTH = 4;

    public function __construct(
        private BusinessClock $clock,
        private EntityManagerInterface $entityManager,
    ) {}

    public function yearFor(object $entity): int
    {
        return match (IdRegistry::yearRuleFor($entity::class)) {
            IdRegistry::CREATED => $this->createdYear($entity),
            IdRegistry::BOOKING => $this->bookingYear($entity),
            IdRegistry::EVENT => $this->eventYear($entity),
            IdRegistry::ACTIVITY => $this->activityYear($entity),
            default => throw new \LogicException(sprintf('%s hat keine Jahresregel.', $entity::class)),
        };
    }

    private function createdYear(object $entity): int
    {
        return (int) $this->clock->now($this->departmentId($entity))->format('Y');
    }

    private function bookingYear(object $entity): int
    {
        if (method_exists($entity, 'getBookedAt')) {
            return (int) $entity->getBookedAt()->format('Y');
        }
        if (method_exists($entity, 'getCalendarYear')) {
            return $entity->getCalendarYear();
        }

        throw new \LogicException(sprintf('Buchungsjahr für %s nicht bestimmbar.', $entity::class));
    }

    private function eventYear(object $entity): int
    {
        $departmentId = $this->departmentId($entity);
        $config = $departmentId !== null ? $this->entityManager->find(DepartmentGrossanlassConfig::class, $departmentId) : null;
        if (!$config instanceof DepartmentGrossanlassConfig) {
            throw new \LogicException(sprintf('Anlassjahr für %s nicht bestimmbar (kein Grossanlass).', $entity::class));
        }

        return (int) $config->getPlannedEventStart()->format('Y');
    }

    private function activityYear(object $entity): int
    {
        $activity = $this->find($entity, static fn (object $o): ?Activity => $o instanceof Activity ? $o : null);
        $date = $activity?->getUsageStart() ?? $activity?->getPlanningStart();

        return $date !== null ? (int) $date->format('Y') : $this->createdYear($activity ?? $entity);
    }

    private function departmentId(object $entity): ?string
    {
        return $this->find($entity, static function (object $o): ?string {
            if ($o instanceof Department) {
                return $o->getId();
            }
            foreach (['getDepartmentId', 'getHostDepartmentId'] as $getter) {
                $id = self::call($o, $getter);
                if (is_string($id) && $id !== '') {
                    return $id;
                }
            }

            return null;
        });
    }

    /**
     * Sucht im Objekt und seinen übergeordneten Objekten den ersten Treffer.
     *
     * @template T
     * @param callable(object): (T|null) $match
     * @return T|null
     */
    private function find(object $entity, callable $match, int $depth = 0): mixed
    {
        $hit = $match($entity);
        if ($hit !== null || $depth >= self::MAX_DEPTH) {
            return $hit;
        }
        foreach ($this->parents($entity) as $parent) {
            $hit = $this->find($parent, $match, $depth + 1);
            if ($hit !== null) {
                return $hit;
            }
        }

        return null;
    }

    /** @return iterable<object> */
    private function parents(object $entity): iterable
    {
        foreach (self::PARENT_GETTERS as $getter) {
            $parent = self::call($entity, $getter);
            if (is_object($parent)) {
                yield $parent;
            }
        }
        [$getter, $class] = self::PARENT_IDS[$entity::class] ?? [null, null];
        $id = $getter !== null ? self::call($entity, $getter) : null;
        if (is_string($id) && $id !== '') {
            $parent = $this->entityManager->find($class, $id);
            if ($parent !== null) {
                yield $parent;
            }
        }
    }

    private static function call(object $entity, string $getter): mixed
    {
        if (!method_exists($entity, $getter)) {
            return null;
        }
        try {
            return $entity->$getter();
        } catch (\Error) {
            // nicht initialisierte typisierte Eigenschaft bei neuen Entities
            return null;
        }
    }
}
