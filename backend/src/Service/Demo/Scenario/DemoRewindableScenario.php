<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario;

/**
 * Szenario, dessen Zeitleisten-Inhalt für einen Rückwärtssprung geleert und bis zum Zielzeitpunkt neu aufgebaut werden kann
 * (Reset «leer bis T»). Läuft im Runner unter Lock und Transaktion; der Aufrufer prüft die Bestätigung des Benutzers.
 */
interface DemoRewindableScenario
{
    public function rewindTo(SeedContext $context, \DateTimeInterface $target): void;
}
