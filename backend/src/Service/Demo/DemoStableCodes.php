<?php

declare(strict_types=1);

namespace App\Service\Demo;

use App\Service\Public\PublicCodeFormat;

/**
 * Stabile öffentliche Codes (QR) für Seed-Datensätze. Der Code ergibt sich aus Szenario und Seed-Schlüssel und nicht aus einem
 * Zufallswert; wird ein Seed-Datensatz nach dem Löschen oder einem Reset neu angelegt, trägt er denselben QR-Code wie zuvor.
 * Format wie alle QR-Codes: 18 Zeichen mit Prüfzeichen (PublicCodeFormat). Zufallscodes anderer Daten werden nie übernommen.
 */
final class DemoStableCodes
{
    private const SALT = 'ematchef-demo-qr-v2';

    public static function code(string $scenarioKey, string $seedKey): string
    {
        return PublicCodeFormat::fromSeed(self::SALT . '|' . $scenarioKey . '|' . $seedKey);
    }
}
