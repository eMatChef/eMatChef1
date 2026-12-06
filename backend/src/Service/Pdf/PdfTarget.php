<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/** Ziel einer erzeugten PDF-Datei. Die Erzeugung ist für alle Ziele gleich. */
enum PdfTarget: string
{
    /** Im Browser anzeigen (`inline`). */
    case View = 'view';
    /** Als Datei herunterladen (`attachment`). */
    case Download = 'download';
    /** Zum Drucken öffnen: wie die Ansicht (`inline`), der Aufrufer löst den Druckdialog bzw. den Druckauftrag aus. */
    case Print = 'print';

    public function disposition(): string
    {
        return $this === self::Download ? 'attachment' : 'inline';
    }
}
