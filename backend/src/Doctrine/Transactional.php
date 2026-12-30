<?php

declare(strict_types=1);

namespace App\Doctrine;

use Symfony\Component\HttpFoundation\Response;

/**
 * Transaktion für fachliche Sperren (Reihenfolge: knowledge/02_core/07_Material-Bestand-und-Chargen.md, «Sperren»).
 * Die Klasse braucht eine Eigenschaft `$entityManager`.
 */
trait Transactional
{
    /**
     * Wie `wrapInTransaction`, schliesst aber bei einem fachlichen Konflikt den EntityManager nicht.
     * Eine Fehlerantwort (ab 400) wird zurückgerollt, wenn der Aufrufer die Transaktion mit `setRollbackOnly()` verworfen hat.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function transactional(callable $fn): mixed
    {
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $result = $fn();
            if ($result instanceof Response && $result->getStatusCode() >= 400 && $connection->isRollbackOnly()) {
                $connection->rollBack();
            } else {
                $connection->commit();
            }

            return $result;
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }
}
