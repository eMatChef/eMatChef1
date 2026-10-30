<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/** Erzeugte PDF-Datei mit Dateiname, bereit für {@see PdfResponseFactory} oder einen Mail-Anhang. */
final class PdfResult
{
    public function __construct(
        public readonly string $binary,
        public readonly string $filename,
    ) {
    }

    /** @return array{filename: string, mime: string, content: string} Form der Mail-Anhänge der Anfragen */
    public function asAttachment(): array
    {
        return ['filename' => $this->filename, 'mime' => 'application/pdf', 'content' => $this->binary];
    }
}
