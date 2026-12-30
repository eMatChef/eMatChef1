<?php

declare(strict_types=1);

namespace App\Service\Activity;

use App\Doctrine\Transactional;
use App\Entity\Activity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Vergibt die laufende Nummer einer Aktivität, eindeutig pro Department (Index `uniq_activity_department_no`).
 * Das Department ist von der Vergabe bis zum Ende der Transaktion gesperrt; der Flush gehört deshalb in dieselbe Transaktion.
 */
class ActivityNumberService
{
    use Transactional;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** Nummer vergeben und die neue Aktivität speichern. */
    public function persist(Activity $activity): void
    {
        $this->transactional(function () use ($activity): void {
            $this->assign($activity);
            $this->entityManager->persist($activity);
            $this->entityManager->flush();
        });
    }

    /**
     * Nur innerhalb einer Transaktion, die auch den Flush enthält.
     *
     * @param int|null $preferred feste Nummer (Demo-Daten), falls sie noch frei ist
     */
    public function assign(Activity $activity, ?int $preferred = null): void
    {
        $connection = $this->entityManager->getConnection();
        if (!$connection->isTransactionActive()) {
            throw new \LogicException('Die Aktivitätsnummer wird nur innerhalb einer Transaktion vergeben');
        }
        $departmentId = $activity->getDepartmentId();
        $connection->executeStatement('SELECT pg_advisory_xact_lock(hashtext(?))', ['activity-no:' . $departmentId]);

        $activities = $this->entityManager->getRepository(Activity::class);
        if ($preferred !== null && $activities->count(['departmentId' => $departmentId, 'no' => $preferred]) === 0) {
            $activity->setNo($preferred);

            return;
        }
        $last = (int) $this->entityManager->createQuery('SELECT MAX(a.no) FROM ' . Activity::class . ' a WHERE a.departmentId = :department')
            ->setParameter('department', $departmentId)
            ->getSingleScalarResult();
        $activity->setNo($last + 1);
    }
}
