<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Symfony\Component\HttpFoundation\Response;

/** HTTP-Antwort für eine erzeugte PDF-Datei und sichere Dateinamen. */
class PdfResponseFactory
{
    /** Dateiname aus Teilen: nur `a-z A-Z 0-9 _ -`, alles andere wird zu `-`; leer ergibt den Ersatzwert. */
    public static function safeStem(string $part, string $fallback): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $part);

        return $safe === null || $safe === '' ? $fallback : $safe;
    }

    /** Entfernt Zeichen, die den Header `Content-Disposition` aufbrechen würden (Anführungszeichen, Zeilenumbrüche). */
    public static function headerSafeFilename(string $filename): string
    {
        return str_replace(['"', "\r", "\n"], '', $filename);
    }

    /** @param bool $noStore `Cache-Control: private, no-store` setzen (Standard) */
    public function create(string $binary, string $filename, PdfTarget $target = PdfTarget::Download, bool $noStore = true): Response
    {
        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $target->disposition() . '; filename="' . self::headerSafeFilename($filename) . '"',
        ];
        if ($noStore) {
            $headers['Cache-Control'] = 'private, no-store';
        }

        return new Response($binary, 200, $headers);
    }
}
