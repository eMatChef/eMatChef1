<?php

declare(strict_types=1);

namespace App\Service\Activity;

use App\Doctrine\Transactional;
use App\Entity\Activity;
use App\Entity\ActivityPackContainer;
use App\Entity\ActivityPackContainerItem;
use App\Entity\ActivityPackItem;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Sperre für alle Änderungen an der Packliste einer Aktivität: Mengen werden erst nach der Sperre gelesen, damit zwei
 * Personen nicht dieselbe Restmenge buchen. Reihenfolge: Aktivität, Pack-Positionen nach ID, Kistenzeilen nach ID, danach
 * bei Bedarf Chargen (knowledge/02_core/07_Material-Bestand-und-Chargen.md, «Sperren»).
 */
class ActivityPackLocks
{
    use Transactional;

    /** @var list<callable(): mixed> */
    private array $afterCommit = [];

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Führt `$fn` in einer Transaktion mit gesperrter, frisch gelesener Packliste aus.
     * Ungespeicherte Änderungen an Aktivität und Packliste gehen dabei verloren; `$fn` flusht selbst.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function locked(Activity $activity, callable $fn): mixed
    {
        $this->afterCommit = [];
        $result = $this->transactional(function () use ($activity, $fn): mixed {
            $this->entityManager->refresh($activity, LockMode::PESSIMISTIC_WRITE);
            $this->lockRows('SELECT p FROM ' . ActivityPackItem::class . ' p WHERE p.activityId = :id ORDER BY p.id', $activity);
            $this->lockRows(
                'SELECT i FROM ' . ActivityPackContainerItem::class . ' i WHERE i.packContainerId IN (SELECT c.id FROM '
                . ActivityPackContainer::class . ' c WHERE c.activityId = :id) ORDER BY i.id',
                $activity,
            );

            return $fn();
        });
        $callbacks = $this->afterCommit;
        $this->afterCommit = [];
        foreach ($callbacks as $callback) {
            $callback();
        }

        return $result;
    }

    /** Folgearbeiten (Buchhaltung, Benachrichtigung), die erst nach dem Speichern und ohne Sperre laufen. */
    public function afterCommit(callable $callback): void
    {
        $this->afterCommit[] = $callback;
    }

    private function lockRows(string $dql, Activity $activity): void
    {
        $this->entityManager->createQuery($dql)
            ->setParameter('id', $activity->getId())
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }
}
