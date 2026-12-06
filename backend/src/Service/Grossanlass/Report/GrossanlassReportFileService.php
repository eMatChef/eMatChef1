<?php

declare(strict_types=1);

namespace App\Service\Grossanlass\Report;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassReportFile;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassAccessService;
use App\Service\Media\MediaStorageService;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfResult;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Legt jeden erzeugten PDF-Bericht des Grossanlasses mit Version im Dateispeicher ab (Entscheid PO 2026-10-30). Die letzte Version einer
 * Serie erscheint im Dokumentenbaum «Berichte › Abschluss | Zwischenstand | Aufträge». Alte Versionen bleiben bis zur Archivierung des
 * Anlasses; löschen dürfen nur die Freigabestellen (mw, dc, Rollenchef lw) und nur vor der Archivierung.
 */
class GrossanlassReportFileService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MediaStorageService $storage,
        private readonly GrossanlassAccessService $access,
    ) {
    }

    /** @param ?string $groupId bei `order` der Auftrag */
    public function save(Department $department, User $user, string $kind, string $scope, ?string $groupId, PdfResult $result): DepartmentGrossanlassReportFile
    {
        $series = $groupId !== null ? 'auftrag-' . $groupId : $scope . '-' . str_replace('.', '-', $kind);
        $repo = $this->entityManager->getRepository(DepartmentGrossanlassReportFile::class);
        $version = 1 + (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COALESCE(MAX(version), 0) FROM department_grossanlass_report_file WHERE department_id = ? AND series = ?',
            [$department->getId(), $series],
        );
        $stem = PdfResponseFactory::safeStem(pathinfo($result->filename, PATHINFO_FILENAME), 'bericht');
        // Der Zufallsteil verhindert Kollisionen mit verwaisten Dateien (Datenbank zurückgerollt, Datei geblieben).
        $filename = sprintf('v%d-%s-%s.pdf', $version, $stem, bin2hex(random_bytes(3)));
        $this->storage->storeGenerated(MediaStorageService::CONTEXT_GROSSANLASS_REPORT, $series, $department->getId(), $filename, $result->binary);
        $row = new DepartmentGrossanlassReportFile($department->getId(), $series, $kind, $scope, $groupId, $version, $filename, $result->filename, strlen($result->binary), $user->getId());
        $this->entityManager->persist($row);
        $this->entityManager->flush();
        unset($repo);

        return $row;
    }

    /**
     * Alle abgelegten Versionen, neueste zuerst. Abschluss und Zwischenstand sehen die Freigabestellen, Einzelaufträge die Anlassübersicht.
     *
     * @return list<array<string, mixed>>
     */
    public function list(Department $department, User $user, ?string $groupId = null): array
    {
        $this->access->assertGrossanlassDepartment($department);
        $approver = $this->access->canApproveClosure($user, $department);
        $overview = $this->access->canSeeAnlassOverview($user, $department);
        if (!$approver && !$overview) {
            throw new \RuntimeException('Keine Berechtigung für die Berichte');
        }
        $criteria = ['departmentId' => $department->getId()];
        if ($groupId !== null) {
            $criteria['groupId'] = $groupId;
        }
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassReportFile::class)->findBy($criteria, ['createdAt' => 'DESC', 'version' => 'DESC']) as $row) {
            if ($row->getGroupId() === null && !$approver) {
                continue;
            }
            $out[] = $this->serialize($row);
        }

        return $out;
    }

    public function find(Department $department, User $user, string $id): DepartmentGrossanlassReportFile
    {
        $row = $this->entityManager->find(DepartmentGrossanlassReportFile::class, $id);
        if (!$row instanceof DepartmentGrossanlassReportFile || $row->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Bericht nicht gefunden');
        }
        $allowed = $row->getGroupId() !== null ? $this->access->canSeeAnlassOverview($user, $department) : $this->access->canApproveClosure($user, $department);
        if (!$allowed && !$this->access->canApproveClosure($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für diesen Bericht');
        }

        return $row;
    }

    public function path(DepartmentGrossanlassReportFile $row): string
    {
        return $this->storage->resolveContextDir(MediaStorageService::CONTEXT_GROSSANLASS_REPORT, $row->getDepartmentId(), $row->getSeries()) . '/' . $row->getFilename();
    }

    /** Löschen: nur Freigabestellen, nie nach der Archivierung (dann bleibt alles erhalten). */
    public function delete(Department $department, User $user, string $id): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canApproveClosure($user, $department)) {
            throw new \RuntimeException('Berichte löschen dürfen ga-mw, ga-dc und der Rollenchef von ga-lw');
        }
        if ($department->isArchived()) {
            throw new \InvalidArgumentException('Nach der Archivierung bleiben alle Berichte erhalten');
        }
        $row = $this->find($department, $user, $id);
        $path = $this->path($row);
        $this->entityManager->remove($row);
        $this->entityManager->flush();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /** @return array<string, mixed> */
    public function serialize(DepartmentGrossanlassReportFile $row): array
    {
        return [
            'id' => $row->getId(),
            'kind' => $row->getKind(),
            'scope' => $row->getScope(),
            'group_id' => $row->getGroupId(),
            'series' => $row->getSeries(),
            'version' => $row->getVersion(),
            'filename' => $row->getOriginalFilename(),
            'bytes' => $row->getBytes(),
            'created_at' => $row->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'created_by_user_id' => $row->getCreatedByUserId(),
        ];
    }
}
