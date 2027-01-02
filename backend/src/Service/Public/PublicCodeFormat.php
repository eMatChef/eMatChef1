<?php

declare(strict_types=1);

namespace App\Service\Public;

/**
 * Format der QR-Codes (knowledge/02_core/02_Public-Codes-und-QR.md):
 * 18 Zeichen = 2 Blöcke à 8 Zufallszeichen + 1 Prüfzeichen.
 * Prüfung je Block: Σ (Position 1–9 × Zeichenwert) ≡ 0 mod 31. Gewichte 1–9 sind
 * verschieden und teilerfremd zu 31, daher fällt jeder Einzelfehler und jede
 * Vertauschung benachbarter Zeichen auf. Ergibt sich Prüfwert 30 (kein Zeichen),
 * wird der Block neu gewürfelt.
 * Gleiche Logik im Frontend: frontend/src/utils/publicCodeFormat.ts.
 */
final class PublicCodeFormat
{
    /** Crockford-Base32 ohne I, L, O, U, zusätzlich ohne Y und Z. */
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWX';
    public const LENGTH = 18;

    private const BLOCK = 9;
    private const MODULUS = 31;
    /** Scanner-Vorspann (z. B. AIM-Kennung «]C1»): höchstens drei Zeichen. */
    private const BARE = '/^(.{0,3}?)([0-9A-HJKMNP-TV-X]{9})-?([0-9A-HJKMNP-TV-X]{9})$/i';
    /**
     * Adresse auf einem eMatChef-Host mit dem Code am Ende des Pfads, danach höchstens Abfrage oder Anker. Die Trennzeichen
     * sind offen, weil ein Scanner mit US-Layout auf einer CH-Tastatur «:» als «é», «/» als «-», «?» als «_» und «-» als «'» schreibt.
     */
    private const URL = '~^(?:.{0,3}?https?[^a-z0-9.]{1,8})?(?:[a-z0-9\'-]+\.)*(?:ematchef\.(?:ch|test)|localhost)(?:[^a-z0-9.]{1,2}\d{2,5})?'
        . '[/-](?:[a-z0-9/-]*[/-])?([0-9A-HJKMNP-TV-X]{9})-?([0-9A-HJKMNP-TV-X]{9})[/.-]?(?:[?#_*].*)?$~i';
    /** Inverses von 9 modulo 31 (9 × 7 = 63 ≡ 1). */
    private const INVERSE_LAST_WEIGHT = 7;

    public static function generate(): string
    {
        return self::generateBlock() . self::generateBlock();
    }

    /**
     * Reproduzierbarer Code aus einem Schlüssel (Demo- und Testdaten); nie für Produktivdaten.
     */
    public static function fromSeed(string $seed): string
    {
        for ($attempt = 0;; ++$attempt) {
            $bytes = hash('sha256', $seed . '|' . $attempt, true);
            $code = '';
            foreach ([0, 8] as $offset) {
                $data = '';
                for ($i = 0; $i < self::BLOCK - 1; ++$i) {
                    $data .= self::ALPHABET[ord($bytes[$offset + $i]) % 30];
                }
                $check = (self::MODULUS - self::blockSum($data)) * self::INVERSE_LAST_WEIGHT % self::MODULUS;
                if ($check === 30) {
                    continue 2;
                }
                $code .= $data . self::ALPHABET[$check];
            }

            return $code;
        }
    }

    /**
     * Erkennt nur den genauen Code (Gross-/Kleinschreibung und Leerzeichen egal, Bindestrich in der Mitte erlaubt), denselben
     * mit Scanner-Vorspann und eine Adresse auf einem eMatChef-Host. Fremde Barcodes und Adressen ergeben null.
     */
    public static function normalize(string $input): ?string
    {
        $clean = (string) preg_replace('/\s+/', '', $input);
        if (preg_match(self::BARE, $clean, $m) === 1) {
            $code = strtoupper($m[2] . $m[3]);

            // Mit Vorspann nur bei stimmenden Prüfzeichen: sonst gälte jeder Versandcode mit 19 bis 21 Zeichen als Tippfehler.
            return $m[1] === '' || (self::isValid($code) && !ctype_digit($code)) ? $code : null;
        }

        return preg_match(self::URL, $clean, $m) === 1 ? strtoupper($m[1] . $m[2]) : null;
    }

    /**
     * Sicher ein eMatChef-Code. Reine Ziffernfolgen zählen nicht dazu: 18 Ziffern sind ein Versandcode (SSCC), dessen
     * Ziffern zufällig zu den Prüfzeichen passen können; erzeugte Codes bestehen praktisch nie nur aus Ziffern.
     */
    public static function isOwnCode(string $input): bool
    {
        $code = self::normalize($input);

        return $code !== null && self::isValid($code) && !ctype_digit($code);
    }

    public static function isValid(string $code): bool
    {
        return preg_match('/^[0-9A-HJKMNP-TV-X]{18}$/', $code) === 1 && self::faultyBlock($code) === null;
    }

    /** 1 oder 2 für den ersten fehlerhaften Block, null wenn beide Blöcke stimmen. */
    public static function faultyBlock(string $code): ?int
    {
        foreach ([1, 2] as $block) {
            if (self::blockSum(substr($code, ($block - 1) * self::BLOCK, self::BLOCK)) !== 0) {
                return $block;
            }
        }

        return null;
    }

    public static function formatForPrint(string $code): string
    {
        return substr($code, 0, self::BLOCK) . '-' . substr($code, self::BLOCK);
    }

    /**
     * Gültige Codes, die sich in genau einem Zeichen unterscheiden (Grundlage für «Meinten Sie …?»).
     *
     * @return list<string>
     */
    public static function singleErrorCandidates(string $code): array
    {
        if (strlen($code) !== self::LENGTH || self::isValid($code)) {
            return [];
        }
        $candidates = [];
        for ($pos = 0; $pos < self::LENGTH; ++$pos) {
            foreach (str_split(self::ALPHABET) as $char) {
                $candidate = substr_replace($code, $char, $pos, 1);
                if ($char !== $code[$pos] && self::isValid($candidate)) {
                    $candidates[] = $candidate;
                }
            }
        }

        return $candidates;
    }

    private static function generateBlock(): string
    {
        do {
            $data = '';
            for ($i = 0; $i < self::BLOCK - 1; ++$i) {
                $data .= self::ALPHABET[random_int(0, 29)];
            }
            $check = (self::MODULUS - self::blockSum($data)) * self::INVERSE_LAST_WEIGHT % self::MODULUS;
        } while ($check === 30);

        return $data . self::ALPHABET[$check];
    }

    /** Gewichtete Summe modulo 31; ungültige Zeichen machen den Block ungültig. */
    private static function blockSum(string $block): int
    {
        $sum = 0;
        foreach (str_split($block) as $i => $char) {
            $value = strpos(self::ALPHABET, $char);
            if ($value === false) {
                return -1;
            }
            $sum += ($i + 1) * $value;
        }

        return $sum % self::MODULUS;
    }
}
