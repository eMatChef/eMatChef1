<?php

declare(strict_types=1);

namespace App\Tests\Service\Auth;

use App\Service\Auth\SecurityAlertToken;
use PHPUnit\Framework\TestCase;

class SecurityAlertTokenTest extends TestCase
{
    public function testRoundTripTamperAndExpiry(): void
    {
        $tokens = new SecurityAlertToken('secret');
        $token = $tokens->issue('sml0000000000000000a', 'ous0000000000000000b', 1000);

        self::assertSame(['mail_id' => 'sml0000000000000000a', 'user_id' => 'ous0000000000000000b'], $tokens->verify($token, 1000));
        self::assertNull($tokens->verify(str_replace('ous0000000000000000b', 'ous0000000000000000c', $token), 1000), 'anderer User');
        self::assertNull((new SecurityAlertToken('other'))->verify($token, 1000), 'anderes Secret');
        self::assertNull($tokens->verify($token, 1000 + SecurityAlertToken::TTL_SECONDS + 1), 'abgelaufen');
        self::assertNull($tokens->verify('kaputt', 1000));
    }
}
