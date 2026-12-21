<?php

declare(strict_types=1);

namespace App\Service\Mail;

use Symfony\Component\Mime\Email;

/**
 * Log-Art und Bezug (User, Department, Organisation) für {@see AppMailer} / log_system_mail.
 * Diese internen Header werden nicht mitversendet; die Mail-ID ({@see self::MAIL_ID_HEADER}) schon.
 */
final class MailLogKind
{
    public const HEADER = 'X-EmatChef-Mail-Kind';

    public const MAIL_ID_HEADER = 'X-eMatChef-Mail-ID';

    /** Interne Header für den Bezug: Spalte in log_system_mail => Header. */
    public const CONTEXT_HEADERS = [
        'target_user_id' => 'X-EmatChef-Mail-User',
        'department_id' => 'X-EmatChef-Mail-Department',
        'organisation_id' => 'X-EmatChef-Mail-Organisation',
    ];

    public const DEFAULT = 'mail.outbound';

    public static function stamp(Email $email, string $kind): Email
    {
        $email->getHeaders()->addTextHeader(self::HEADER, $kind);

        return $email;
    }

    /** Bezug für das Mail-Protokoll; leere Werte werden übergangen. */
    public static function context(Email $email, ?string $targetUserId = null, ?string $departmentId = null, ?string $organisationId = null): Email
    {
        $values = ['target_user_id' => $targetUserId, 'department_id' => $departmentId, 'organisation_id' => $organisationId];
        foreach (self::CONTEXT_HEADERS as $column => $header) {
            $value = trim((string) $values[$column]);
            if ($value !== '') {
                $email->getHeaders()->remove($header);
                $email->getHeaders()->addTextHeader($header, $value);
            }
        }

        return $email;
    }

    /** @return array<string, ?string> Spalte => Wert */
    public static function readContext(Email $email): array
    {
        $out = [];
        foreach (self::CONTEXT_HEADERS as $column => $header) {
            $value = trim((string) $email->getHeaders()->get($header)?->getBodyAsString());
            $out[$column] = $value !== '' ? $value : null;
        }

        return $out;
    }

    public static function readMailId(Email $email): ?string
    {
        $value = trim((string) $email->getHeaders()->get(self::MAIL_ID_HEADER)?->getBodyAsString());

        return $value !== '' ? $value : null;
    }

    public static function read(Email $email): string
    {
        $header = $email->getHeaders()->get(self::HEADER);
        if ($header === null) {
            return self::DEFAULT;
        }
        $kind = trim($header->getBodyAsString());
        if ($kind === '') {
            return self::DEFAULT;
        }

        return $kind;
    }

    public static function firstAddress(Email $email, string $method): string
    {
        $addresses = $email->{'get' . ucfirst($method)}();
        if ($addresses === []) {
            return '';
        }
        $first = $addresses[0];

        return $first->getAddress();
    }
}
