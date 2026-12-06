<?php

declare(strict_types=1);

namespace App\Tests\Service\Public;

use App\Service\Public\PublicCodeFormat;
use PHPUnit\Framework\TestCase;

class PublicCodeFormatTest extends TestCase
{
    /**
     * Gemeinsame Testvektoren; identisch in frontend/src/utils/publicCodeFormat.spec.ts.
     * [Eingabe, normalize(), isValid(normalize()), faultyBlock(normalize())]
     */
    private const VECTORS = [
        ['7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
        ['7k2q9x4de-8m3p6r1td', '7K2Q9X4DE8M3P6R1TD', true, null],
        [' 7K2Q9X4DE 8M3P6R1TD ', '7K2Q9X4DE8M3P6R1TD', true, null],
        ['https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
        // US-Layout auf CH-Tastatur: «:» → «é», «/» → «-»
        ['httpsé--qr.ematchef.ch-7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
        ['https://qr.ematchef.ch/7K2Q9X4DE8M3P6R1TD/', '7K2Q9X4DE8M3P6R1TD', true, null],
        ['XQ7K2Q9X4DE8M3P6R1TD', '7K2Q9X4DE8M3P6R1TD', true, null],
        ['7K2Q9X4DF-8M3P6R1TD', '7K2Q9X4DF8M3P6R1TD', false, 1],
        ['7K2Q9X4DE8M3P6R1TE', '7K2Q9X4DE8M3P6R1TE', false, 2],
        ['7K2Q9X4DE8M3P6R1T', null, false, null],
        ['7K2Q9X4DE8M3P6R1TI', null, false, null],
        ['', null, false, null],
    ];

    public function testSharedVectors(): void
    {
        foreach (self::VECTORS as [$input, $normalized, $valid, $faulty]) {
            $code = PublicCodeFormat::normalize($input);
            self::assertSame($normalized, $code, $input);
            self::assertSame($valid, $code !== null && PublicCodeFormat::isValid($code), $input);
            self::assertSame($faulty, $code !== null ? PublicCodeFormat::faultyBlock($code) : null, $input);
        }
    }

    public function testGeneratedCodesAreValidAndUseAlphabet(): void
    {
        for ($i = 0; $i < 1000; ++$i) {
            $code = PublicCodeFormat::generate();
            self::assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-X]{18}$/', $code);
            self::assertTrue(PublicCodeFormat::isValid($code), $code);
            self::assertNull(PublicCodeFormat::faultyBlock($code));
        }
    }

    public function testEverySingleErrorAndAdjacentTranspositionIsDetected(): void
    {
        $alphabet = str_split(PublicCodeFormat::ALPHABET);
        for ($n = 0; $n < 200; ++$n) {
            $code = PublicCodeFormat::generate();
            for ($pos = 0; $pos < 18; ++$pos) {
                foreach ($alphabet as $char) {
                    if ($char === $code[$pos]) {
                        continue;
                    }
                    $wrong = substr_replace($code, $char, $pos, 1);
                    self::assertFalse(PublicCodeFormat::isValid($wrong), $wrong);
                    self::assertSame(intdiv($pos, 9) + 1, PublicCodeFormat::faultyBlock($wrong), $wrong);
                }
                if ($pos < 17 && $code[$pos] !== $code[$pos + 1]) {
                    $swapped = $code;
                    [$swapped[$pos], $swapped[$pos + 1]] = [$code[$pos + 1], $code[$pos]];
                    self::assertFalse(PublicCodeFormat::isValid($swapped), $swapped);
                }
            }
        }
    }

    public function testSingleErrorCandidatesContainOriginal(): void
    {
        $code = PublicCodeFormat::generate();
        $wrong = substr_replace($code, $code[3] === '0' ? '1' : '0', 3, 1);

        $candidates = PublicCodeFormat::singleErrorCandidates($wrong);

        self::assertContains($code, $candidates);
        self::assertLessThanOrEqual(9, count($candidates));
        foreach ($candidates as $candidate) {
            self::assertTrue(PublicCodeFormat::isValid($candidate));
        }
        self::assertSame([], PublicCodeFormat::singleErrorCandidates($code));
    }

    public function testFormatForPrint(): void
    {
        self::assertSame('7K2Q9X4DE-8M3P6R1TD', PublicCodeFormat::formatForPrint('7K2Q9X4DE8M3P6R1TD'));
    }

    public function testFromSeedIsDeterministicValidAndSpread(): void
    {
        $seen = [];
        for ($i = 0; $i < 2000; ++$i) {
            $code = PublicCodeFormat::fromSeed('demo|seed-' . $i);
            self::assertTrue(PublicCodeFormat::isValid($code), $code);
            self::assertSame($code, PublicCodeFormat::fromSeed('demo|seed-' . $i));
            $seen[$code] = true;
        }
        self::assertCount(2000, $seen);
    }
}
