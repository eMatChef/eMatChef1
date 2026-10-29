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
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromArray(string $scenarioKey, array $row): self
    {
        $id = (string) ($row['id'] ?? '');
        $at = \DateTimeImmutable::createFromFormat('!' . self::AT_FORMAT, (string) ($row['at'] ?? ''));
        if (!preg_match('/^[a-z0-9][a-z0-9_.\-]{0,120}$/', $id) || $at === false || (string) ($row['action'] ?? '') === '') {
            throw new DemoScenarioException(sprintf('Zeitleiste «%s»: Schritt «%s» ungültig (id, at JJJJ-MM-TTThh:mm:ss, action).', $scenarioKey, $id));
        }

        return new self($id, $at, (string) $row['action'], \is_array($row['params'] ?? null) ? $row['params'] : []);
    }

    /** Ledger-Schlüssel des Schritts. */
    public function seedKey(string $scenarioKey): string
    {
        return $scenarioKey . ':step:' . $this->id;
    }
}
