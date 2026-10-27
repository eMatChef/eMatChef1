<?php

namespace App\Util;

/**
 * IDs nach dem Präfix-Register (knowledge/02_core/03_ID-Generator.md): 20 Zeichen,
 * Präfix (3) + Zufall (17) bzw. Präfix (3) + Jahr (4) + Zufall (13).
 * Entities bekommen ihre ID beim Speichern vom IdGeneratorSubscriber.
 */
class IdGenerator
{
    /** Crockford-Base32 klein (ohne i, l, o, u). */
    private const ID_ALPHABET = '0123456789abcdefghjkmnpqrstvwxyz';

    /**
     * ID einer Entity; das Jahr liefert {@see \App\Util\Id\IdYearResolver}, wenn die Jahresregel eines verlangt.
     */
    public static function forEntity(object $entity, ?int $year = null): string
    {
        $class = $entity::class;
        $prefix = Id\IdRegistry::prefixFor($class);
        if (Id\IdRegistry::yearRuleFor($class) === Id\IdRegistry::NONE) {
            return $prefix . self::randomId(17);
        }
        if ($year === null || $year < 1000 || $year > 9999) {
            throw new \InvalidArgumentException(sprintf('ID für %s braucht ein vierstelliges Jahr.', $class));
        }

        return $prefix . $year . self::randomId(13);
    }

    /** Prüft das Muster, nicht eine feste Länge: Präfix (3 Buchstaben) + 17 Zeichen aus dem ID-Alphabet. */
    public static function isValid(string $id): bool
    {
        return preg_match('/^[a-z]{3}[0-9a-hjkmnp-tv-z]{17}$/', $id) === 1;
    }

    /** ID einer Entity, die noch nicht gespeichert ist (die ID entsteht erst beim Persistieren): null statt Fehler. */
    public static function idOrNull(object $entity): ?string
    {
        try {
            $id = $entity->getId();
        } catch (\Error) {
            return null;
        }

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** Technische Kennung ohne Entity (z. B. Dateinamen): 12 Hex-Zeichen. */
    public static function generate(): string
    {
        return bin2hex(random_bytes(6));
    }

    private static function randomId(int $length): string
    {
        $id = '';
        // 256 ist durch 32 teilbar: & 31 ist gleichverteilt.
        foreach (str_split(random_bytes($length)) as $byte) {
            $id .= self::ID_ALPHABET[ord($byte) & 31];
        }

        return $id;
    }
}
