<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

/** Ein Schritt der Szenario-Zeitleiste: Zeitpunkt (Wandzeit), Aktion und Parameter. */
final class DemoTimelineStep
{
    public const AT_FORMAT = 'Y-m-d\TH:i:s';

    /** @param array<string, mixed> $params */
    public function __construct(
        public readonly string $id,
        public readonly \DateTimeImmutable $at,
        public readonly string $action,
        public readonly array $params = [],
        /** @var list<string> Seed-Schlüssel-Präfixe (ohne Szenario), die dieser Schritt anlegt; Grundlage des zeitbewussten verify */
        public readonly array $covers = [],
    ) {
    }

    /**
     * `at` ist eine feste Wandzeit; alternativ `after_origin` (ISO-8601-Dauer, z. B. `P2DT3H`) relativ zum Ausgangspunkt der
     * Szenario-Uhr, für Szenarien ohne festes Datum (Einrichtung). `after_origin` braucht `$origin`.
     *
     * @param array<string, mixed> $row
     */
    public static function fromArray(string $scenarioKey, array $row, ?\DateTimeInterface $origin = null): self
    {
        $id = (string) ($row['id'] ?? '');
        $at = false;
        if (isset($row['after_origin'])) {
            try {
                $interval = new \DateInterval((string) $row['after_origin']);
                $at = $origin !== null ? \DateTimeImmutable::createFromInterface($origin)->add($interval) : false;
            } catch (\Exception) {
                $at = false;
            }
        } else {
            $at = \DateTimeImmutable::createFromFormat('!' . self::AT_FORMAT, (string) ($row['at'] ?? ''));
        }
        if (!preg_match('/^[a-z0-9][a-z0-9_.\-]{0,120}$/', $id) || $at === false || (string) ($row['action'] ?? '') === '') {
            throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Schritt «%s» ungültig (id, at JJJJ-MM-TTThh:mm:ss oder after_origin P…, action).', $scenarioKey, $id));
        }

        return new self($id, $at, (string) $row['action'], \is_array($row['params'] ?? null) ? $row['params'] : [], array_values(array_map('strval', (array) ($row['covers'] ?? []))));
    }

    /** Ledger-Schlüssel des Schritts. */
    public function seedKey(string $scenarioKey): string
    {
        return $scenarioKey . ':step:' . $this->id;
    }
}
