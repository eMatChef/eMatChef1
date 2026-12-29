<?php

declare(strict_types=1);

namespace App\Service\Public;

/**
 * Ergebnis der zentralen QR-Auflösung ({@see QrResolver}).
 *
 * state: ok | invalid (Format oder Prüfzeichen) | unknown | reserved (noch nicht zugeordnet) | revoked («nicht mehr gültig») | inactive («nicht mehr aktiv»)
 * view (nur bei ok): external | internal | login_required
 */
final class QrResolution
{
    public const OK = 'ok';
    public const INVALID = 'invalid';
    public const UNKNOWN = 'unknown';
    /** Etikett auf Vorrat, noch keinem Material zugeordnet; `department` nur für Personen, die es zuordnen dürfen. */
    public const RESERVED = 'reserved';
    public const REVOKED = 'revoked';
    public const INACTIVE = 'inactive';

    public const VIEW_EXTERNAL = 'external';
    public const VIEW_INTERNAL = 'internal';
    public const VIEW_LOGIN_REQUIRED = 'login_required';

    /**
     * @param array<string, mixed>|null                     $data
     * @param array{id: string, name: string}|null          $department
     * @param list<array{code: string, type: string}>|null  $suggestions null = keine Vorschläge möglich (nicht angemeldet)
     */
    public function __construct(
        public readonly string $state,
        public readonly ?string $code = null,
        public readonly ?string $type = null,
        public readonly ?string $view = null,
        public readonly ?array $department = null,
        public readonly ?array $data = null,
        public readonly ?string $redirectedFrom = null,
        public readonly ?int $faultyBlock = null,
        public readonly ?array $suggestions = null,
    ) {
    }

    public function httpStatus(): int
    {
        return match ($this->state) {
            self::OK, self::RESERVED => 200,
            self::INVALID => 422,
            self::UNKNOWN => 404,
            default => 410,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $out = ['state' => $this->state];
        if ($this->code !== null) {
            $out['code'] = $this->code;
        }
        $message = match ($this->state) {
            self::INVALID => 'Dieser Code ist nicht lesbar oder enthält einen Tippfehler.',
            self::UNKNOWN => 'Dieser Code ist nicht bekannt.',
            self::RESERVED => 'Dieses Etikett ist noch keinem Material zugeordnet.',
            self::REVOKED => 'Dieser Code ist nicht mehr gültig.',
            self::INACTIVE => 'Dieser Code ist nicht mehr aktiv.',
            default => null,
        };
        if ($message !== null) {
            $out['message'] = $message;
        }
        if ($this->type !== null) {
            $out['type'] = $this->type;
        }
        if ($this->view !== null) {
            $out['view'] = $this->view;
        }
        if ($this->department !== null) {
            $out['department'] = $this->department;
        }
        if ($this->data !== null) {
            $out['data'] = $this->data;
        }
        if ($this->redirectedFrom !== null) {
            $out['redirected_from'] = $this->redirectedFrom;
        }
        if ($this->faultyBlock !== null) {
            $out['faulty_block'] = $this->faultyBlock;
        }
        if ($this->suggestions !== null) {
            $out['suggestions'] = $this->suggestions;
        }

        return $out;
    }
}
