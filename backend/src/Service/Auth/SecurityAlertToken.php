<?php

declare(strict_types=1);

namespace App\Service\Auth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Signierter Link «Das war ich nicht» in Sicherheitsmails: Mail-ID + User + Ablauf (7 Tage), HMAC mit kernel.secret.
 * Format: <mailId>.<userId>.<exp>.<hmac>; IDs enthalten keine Punkte.
 */
final class SecurityAlertToken
{
    public const TTL_SECONDS = 7 * 86400;

    public function __construct(
        #[Autowire('%kernel.secret%')]
        private readonly string $appSecret,
    ) {}

    public function issue(string $mailId, string $userId, ?int $now = null): string
    {
        $exp = ($now ?? time()) + self::TTL_SECONDS;

        return $mailId . '.' . $userId . '.' . $exp . '.' . $this->sign($mailId, $userId, $exp);
    }

    /** @return array{mail_id: string, user_id: string}|null null bei falscher Signatur, falschem Format oder abgelaufen */
    public function verify(string $token, ?int $now = null): ?array
    {
        $parts = explode('.', trim($token));
        if (\count($parts) !== 4 || !ctype_digit($parts[2])) {
            return null;
        }
        [$mailId, $userId, $exp, $sig] = $parts;
        if ($mailId === '' || $userId === '' || !hash_equals($this->sign($mailId, $userId, (int) $exp), $sig)) {
            return null;
        }
        if ((int) $exp < ($now ?? time())) {
            return null;
        }

        return ['mail_id' => $mailId, 'user_id' => $userId];
    }

    private function sign(string $mailId, string $userId, int $exp): string
    {
        return hash_hmac('sha256', 'security-alert|' . $mailId . '|' . $userId . '|' . $exp, $this->appSecret);
    }
}
