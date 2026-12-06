<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Demo\Organisation\ManagedSeedApplier;
use App\Service\Demo\Organisation\SyncReport;

/**
 * Fester Uhr-Ausgangspunkt aus dem Katalog (`clockOrigin` am Szenario oder unter `grossanlass`, Wandzeit) für Szenarien ohne
 * eigenen Prozess-Seed. Die Uhr wird genau einmal gesetzt (Ledger-Eintrag `<szenario>:clock`); ein späterer Sync stellt eine
 * vom Benutzer verstellte Uhr nie zurück.
 *
 * Erwartet in der Klasse: `$organisationSeeder`, `$identity`, `$catalog`, `$clock`.
 */
trait InitialisesCatalogClock
{
    public function sync(SeedContext $context): SeedResult
    {
        $result = $this->organisationSeeder->sync($this, $context, array_merge([$this->key() . ':clock'], $this->contentSeedKeys()));
        $origin = $this->catalogOrigin();
        $seedKey = $this->key() . ':clock';
        if ($context->isDryRun() || $result->status !== SeedResult::OK) {
            return $result;
        }
        $department = $context->department() ?? $this->identity->findDepartment($this->key());
        if ($department === null) {
            return $result;
        }
        $context = $context->withDepartment($department);
        if ($origin !== null && $context->findRecord($seedKey) === null) {
            $this->clock->travelTo($department, $origin);
            $context->record($seedKey, $department, (string) $department->getId(), ManagedSeedApplier::hash(['origin' => $origin->format('Y-m-d H:i:s')]), $this->catalog->version());
        }
        $report = new SyncReport();
        $this->syncContent($context, $report);
        if ($report->created + $report->recreated + $report->updated + $report->unchanged + $report->adopted === 0 && $report->notes() === []) {
            return $result;
        }

        return SeedResult::ok(
            $result->message . ' | Inhalt: ' . $report->summary(),
            $result->created + $report->created + $report->recreated,
            $result->existing + $report->unchanged + $report->updated + $report->adopted,
            array_merge($result->notes, $report->notes()),
        );
    }

    /** @return list<string> Seed-Schlüssel des Inhalts, den {@see syncContent()} anlegt (gegen «verwaist» im Katalog-Sync) */
    protected function contentSeedKeys(): array
    {
        return [];
    }

    /** Fester Inhalt des Szenarios über die Struktur hinaus (Beispiel-Aktivitäten); Standard: keiner. */
    protected function syncContent(SeedContext $context, SyncReport $report): void
    {
    }

    protected function catalogOrigin(): ?\DateTimeImmutable
    {
        $scenario = $this->catalog->scenario($this->key());
        $raw = $scenario['clockOrigin'] ?? $scenario['grossanlass']['clockOrigin'] ?? null;

        return \is_string($raw) ? (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $raw, new \DateTimeZone('UTC')) ?: null) : null;
    }

    abstract public function clockOrigin(Department $department): ?\DateTimeInterface;
}
