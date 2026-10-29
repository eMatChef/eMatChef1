<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

use App\Entity\Department;
use App\Service\Demo\Organisation\ManagedSeedApplier;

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
        $result = $this->organisationSeeder->sync($this, $context, [$this->key() . ':clock']);
        $origin = $this->catalogOrigin();
        $seedKey = $this->key() . ':clock';
        if ($context->isDryRun() || $result->status !== SeedResult::OK || $origin === null) {
            return $result;
        }
        $department = $context->department() ?? $this->identity->findDepartment($this->key());
        if ($department === null) {
            return $result;
        }
        $context = $context->withDepartment($department);
        if ($context->findRecord($seedKey) === null) {
            $this->clock->travelTo($department, $origin);
            $context->record($seedKey, $department, (string) $department->getId(), ManagedSeedApplier::hash(['origin' => $origin->format('Y-m-d H:i:s')]), $this->catalog->version());
        }

        return $result;
    }

    protected function catalogOrigin(): ?\DateTimeImmutable
    {
        $scenario = $this->catalog->scenario($this->key());
        $raw = $scenario['clockOrigin'] ?? $scenario['grossanlass']['clockOrigin'] ?? null;

        return \is_string($raw) ? (\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $raw, new \DateTimeZone('UTC')) ?: null) : null;
    }

    abstract public function clockOrigin(Department $department): ?\DateTimeInterface;
}
