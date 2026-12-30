<?php

declare(strict_types=1);

namespace App\Service\Public;

use App\Entity\Department;
use App\Entity\LabelOrder;
use App\Entity\LogDepMaterial;
use App\Entity\MaterialBatch;
use App\Entity\PublicCode;
use App\Entity\PublicCodeBlock;
use App\Entity\User;
use App\Service\Log\LogService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Etiketten auf Vorrat (knowledge/02_core/02_Public-Codes-und-QR.md): Codes in Blöcken reservieren, freigeben und einer
 * Charge zuordnen. Rechte prüft der Aufrufer; Department, Freigabe und Zustand des Codes prüft dieser Service.
 */
final class PublicCodeBlockService
{
    public const MAX_QUANTITY = 1000;
    /** Etiketten je PDF: bleibt unter 128 MB und dauert wenige Sekunden. */
    public const PRINT_BATCH = 250;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicCodeService $publicCodes,
        private readonly LogService $logs,
    ) {
    }

    public function reserve(string $departmentId, string $label, int $quantity, User $actor): PublicCodeBlock
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new NotFoundHttpException('Department nicht gefunden');
        }
        if ($department->isGrossanlass() || $department->isArchived()) {
            throw new BadRequestHttpException('Codes auf Vorrat gibt es nur für aktive, normale Departments');
        }
        $label = trim($label);
        if ($label === '' || mb_strlen($label) > 120) {
            throw new BadRequestHttpException('Bezeichnung fehlt oder ist länger als 120 Zeichen');
        }
        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new BadRequestHttpException(sprintf('Anzahl muss zwischen 1 und %d liegen', self::MAX_QUANTITY));
        }

        // Eindeutigkeit gegenüber bestehenden Codes sichert der Unique-Index; ein Treffer verwirft den ganzen Block.
        $codes = [];
        while (count($codes) < $quantity) {
            $codes[PublicCodeFormat::generate()] = true;
        }
        $block = new PublicCodeBlock($departmentId, $label, $quantity, $actor->getId());
        $this->entityManager->persist($block);
        foreach (array_keys($codes) as $code) {
            $this->entityManager->persist(PublicCode::reserve($block, (string) $code));
        }
        $this->log($block, 'code_block.reserved', ['label' => $label, 'quantity' => $quantity], $actor);
        $this->entityManager->flush();

        return $block;
    }

    /** Wiederholte Freigabe ändert nichts. */
    public function release(string $blockId, User $actor): PublicCodeBlock
    {
        $block = $this->entityManager->find(PublicCodeBlock::class, $blockId);
        if (!$block instanceof PublicCodeBlock) {
            throw new NotFoundHttpException('Code-Block nicht gefunden');
        }
        if ($block->getReleasedAt() === null) {
            if ($this->entityManager->getRepository(LabelOrder::class)->findOneBy(['block' => $block, 'status' => LabelOrder::STATUS_ACCEPTED]) !== null) {
                throw new ConflictHttpException('Diese Codes gehören zu einer Bestellung. Sie werden mit «Versendet» im Etikettenservice frei.');
            }
            $block->release();
            $this->log($block, 'code_block.released', [], $actor);
            $this->entityManager->flush();
        }

        return $block;
    }

    /**
     * Druckt die nächsten noch nicht gedruckten Codes des Blocks (höchstens PRINT_BATCH); mit `$reprint` beginnt der Druck bewusst
     * mit allen freien Codes von vorn. Als gedruckt gelten sie erst, wenn `$render` das PDF geliefert hat. Die Sperre auf dem Block verhindert, dass zwei Klicks dieselben Codes drucken.
     *
     * @param array<string, int> $blocks Block-ID => Etiketten je Code; mehrere Blöcke kommen nacheinander ins selbe PDF
     * @param \Closure(list<string>): string $render erhält jeden Code so oft, wie er gedruckt wird, Kopien hintereinander
     */
    public function print(array $blocks, bool $reprint, User $actor, \Closure $render): string
    {
        return $this->entityManager->getConnection()->transactional(function () use ($blocks, $reprint, $actor, $render): string {
            // Immer in derselben Reihenfolge sperren, sonst blockieren sich zwei Sammeldrucke.
            $locked = array_map(strval(...), array_keys($blocks));
            sort($locked);
            array_walk($locked, fn (string $id) => $this->lockBlock($id));
            $entries = [];
            $labels = [];
            foreach ($blocks as $blockId => $copies) {
                $block = $this->lockBlock((string) $blockId);
                if ($reprint) {
                    $this->entityManager->createQuery('UPDATE ' . PublicCode::class . ' c SET c.printedAt = NULL WHERE c.block = :block AND c.status = :status')
                        ->execute(['block' => $block, 'status' => PublicCode::STATUS_RESERVED]);
                }
                // Ein Satz Kopien wird nie auf zwei PDF verteilt.
                $limit = intdiv(self::PRINT_BATCH - \count($labels), $copies);
                $next = $limit < 1 ? [] : $this->entityManager->getRepository(PublicCode::class)->findBy(
                    ['block' => $block, 'status' => PublicCode::STATUS_RESERVED, 'printedAt' => null],
                    ['publicCode' => 'ASC'],
                    $limit,
                );
                if ($next !== []) {
                    $this->log($block, $reprint ? 'code_block.reprinted' : 'code_block.printed', ['quantity' => \count($next)], $actor);
                    $entries = [...$entries, ...$next];
                    foreach ($next as $entry) {
                        array_push($labels, ...array_fill(0, $copies, $entry->getPublicCode()));
                    }
                }
            }
            if ($entries === []) {
                throw new ConflictHttpException($reprint ? 'Dieser Block hat keine freien Codes mehr' : 'Alle freien Codes sind schon gedruckt');
            }
            $pdf = $render($labels);
            foreach ($entries as $entry) {
                $entry->markPrinted();
            }
            $this->entityManager->flush();

            return $pdf;
        });
    }

    /** Fehldruck aussortieren: Der Code wird gesperrt, derselbe Block erhält einen neuen, noch nicht gedruckten Code. */
    public function replaceMisprint(string $blockId, string $input, User $actor): PublicCode
    {
        $code = PublicCodeFormat::normalize($input);

        return $this->entityManager->getConnection()->transactional(function () use ($blockId, $code, $actor): PublicCode {
            $block = $this->lockBlock($blockId);
            $entry = $code !== null ? $this->publicCodes->findEntryByCode($code) : null;
            if ($entry !== null) {
                $this->entityManager->refresh($entry, LockMode::PESSIMISTIC_WRITE);
            }
            if ($entry === null || $entry->getBlock() !== $block) {
                throw new NotFoundHttpException('Dieser Code gehört nicht zu diesem Block');
            }
            if ($entry->getStatus() !== PublicCode::STATUS_RESERVED) {
                throw new ConflictHttpException('Dieser Code ist bereits vergeben oder gesperrt');
            }
            $entry->revokeReserved();
            $replacement = PublicCode::reserve($block, PublicCodeFormat::generate());
            $this->entityManager->persist($replacement);
            $this->log($block, 'code_block.misprint', ['public_code' => ['old' => $entry->getPublicCode(), 'new' => $replacement->getPublicCode()]], $actor);
            $this->entityManager->flush();

            return $replacement;
        });
    }

    public function countUnprinted(string $blockId): int
    {
        return $this->entityManager->getRepository(PublicCode::class)->count(['block' => $blockId, 'status' => PublicCode::STATUS_RESERVED, 'printedAt' => null]);
    }

    private function lockBlock(string $blockId): PublicCodeBlock
    {
        return $this->entityManager->find(PublicCodeBlock::class, $blockId, LockMode::PESSIMISTIC_WRITE)
            ?? throw new NotFoundHttpException('Code-Block nicht gefunden');
    }

    /**
     * Ordnet einen reservierten Code einer Charge zu. Zeilensperren auf Charge und Code: Bei gleichzeitigen Versuchen
     * gewinnt einer, der andere erhält 409. Hat die Charge schon einen Code, nur mit `$replaceExisting`; der alte leitet dann weiter.
     */
    public function assignToBatch(string $input, MaterialBatch $batch, User $actor, bool $replaceExisting = false): PublicCode
    {
        $code = PublicCodeFormat::normalize($input);

        return $this->entityManager->getConnection()->transactional(function () use ($code, $batch, $actor, $replaceExisting): PublicCode {
            $this->entityManager->lock($batch, LockMode::PESSIMISTIC_WRITE);
            $entry = $code !== null ? $this->publicCodes->findEntryByCode($code) : null;
            if ($entry !== null) {
                $this->entityManager->refresh($entry, LockMode::PESSIMISTIC_WRITE);
            }
            $material = $batch->getMaterialItem();
            // Fremde und unbekannte Codes gleich beantworten: kein Hinweis auf die Existenz.
            if ($entry === null || $entry->getDepartmentId() !== $material->getDepartmentId()) {
                throw new NotFoundHttpException('Dieser Code gehört nicht zum Vorrat dieses Departments');
            }
            if ($entry->getStatus() !== PublicCode::STATUS_RESERVED) {
                throw new ConflictHttpException('Dieser Code ist bereits vergeben oder gesperrt');
            }
            if ($entry->getBlock()?->getReleasedAt() === null) {
                throw new ConflictHttpException('Dieser Code ist noch nicht freigegeben');
            }
            if ($material->getDeletedAt() !== null || !PublicCodeService::batchCanHaveCode($batch)) {
                throw new BadRequestHttpException('Diese Charge kann keinen Code erhalten (gelöscht oder ohne Seriennummer)');
            }

            if ($material->getIsFood()) {
                throw new BadRequestHttpException('Lebensmittel nutzen den Barcode der Packung, kein Etikett');
            }

            $previous = $this->entityManager->getRepository(PublicCode::class)->findOneBy([
                'entityType' => PublicCodeService::ENTITY_BATCH,
                'entityId' => $batch->getId(),
                'status' => PublicCode::STATUS_ACTIVE,
            ]);
            if ($previous !== null) {
                if (!$replaceExisting) {
                    throw new ConflictHttpException('Diese Charge hat schon einen Code');
                }
                $previous->setStatus(PublicCode::STATUS_INACTIVE);
                $previous->setRedirectToCode($entry->getPublicCode());
                // Zuerst speichern: je Charge darf nur ein Code aktiv sein (Unique-Index).
                $this->entityManager->flush();
            }
            $entry->assignTo(PublicCodeService::ENTITY_BATCH, (string) $batch->getId(), $actor->getId());
            $this->logs->material(
                $material,
                'batch.qr_assigned',
                ['public_code' => ['old' => $previous?->getPublicCode(), 'new' => $entry->getPublicCode()]],
                [['type' => 'batch', 'id' => (string) $batch->getId()]],
                actor: $actor,
            );
            $this->entityManager->flush();

            return $entry;
        });
    }

    /**
     * Blöcke mit Mengen aus dem Register, neueste zuerst; ohne Department und `$ids` alle.
     *
     * @param list<string>|null $ids
     * @return list<array<string, mixed>>
     */
    public function list(?string $departmentId = null, ?array $ids = null): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('b.id, b.departmentId AS department_id, d.name AS department_name, b.label, b.quantity, b.createdAt AS created_at, b.releasedAt AS released_at')
            ->addSelect('SUM(CASE WHEN c.status = :reserved THEN 1 ELSE 0 END) AS free')
            ->addSelect('SUM(CASE WHEN c.status = :reserved AND c.printedAt IS NULL THEN 1 ELSE 0 END) AS unprinted')
            ->addSelect('SUM(CASE WHEN c.status = :active THEN 1 ELSE 0 END) AS assigned')
            ->addSelect('SUM(CASE WHEN c.status NOT IN (:usable) THEN 1 ELSE 0 END) AS blocked')
            ->from(PublicCodeBlock::class, 'b')
            ->leftJoin(Department::class, 'd', 'WITH', 'd.id = b.departmentId')
            ->leftJoin(PublicCode::class, 'c', 'WITH', 'c.block = b')
            ->groupBy('b.id, d.name')
            ->orderBy('b.createdAt', 'DESC')
            ->addOrderBy('b.id')
            ->setParameter('reserved', PublicCode::STATUS_RESERVED)
            ->setParameter('active', PublicCode::STATUS_ACTIVE)
            ->setParameter('usable', [PublicCode::STATUS_RESERVED, PublicCode::STATUS_ACTIVE]);
        if ($departmentId !== null) {
            $qb->where('b.departmentId = :department')->setParameter('department', $departmentId);
        }
        if ($ids !== null) {
            $qb->andWhere('b.id IN (:ids)')->setParameter('ids', $ids);
        }

        return array_map(static fn (array $row): array => [
            'created_at' => $row['created_at']->format(\DateTimeInterface::ATOM),
            'released_at' => $row['released_at']?->format(\DateTimeInterface::ATOM),
            'free' => (int) $row['free'],
            'unprinted' => (int) $row['unprinted'],
            'assigned' => (int) $row['assigned'],
            'blocked' => (int) $row['blocked'],
        ] + $row, $qb->getQuery()->getArrayResult());
    }

    /** @param array<string, mixed> $changes */
    private function log(PublicCodeBlock $block, string $action, array $changes, User $actor): void
    {
        if ($block->getId() === null) {
            throw new \LogicException('Der Block braucht vor dem Protokoll eine ID.');
        }
        $this->logs->complete(new LogDepMaterial($action, 'public_code_block', $block->getId(), [], $changes, null), $block->getDepartmentId(), $actor);
    }
}
