<?php

declare(strict_types=1);

namespace App\Tests\Service\Demo;

use App\Service\Demo\DemoStableCodes;
use App\Service\Public\PublicCodeFormat;
use PHPUnit\Framework\TestCase;

class DemoStableCodesTest extends TestCase
{
    public function testCodeIsReproducibleAndValid(): void
    {
        $code = DemoStableCodes::code('ga-demo', 'ga-demo:pack:1');

        self::assertSame($code, DemoStableCodes::code('ga-demo', 'ga-demo:pack:1'));
        self::assertTrue(PublicCodeFormat::isValid($code));
        self::assertNotSame($code, DemoStableCodes::code('ga-demo', 'ga-demo:pack:2'));
        self::assertNotSame($code, DemoStableCodes::code('other', 'ga-demo:pack:1'));
    }
}
