<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Department;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Ein Bericht, den der zentrale Dienst erzeugt (Abschlussbericht, Zwischenstand, einzelner Auftrag …). Jeder Bericht nennt das
 * Recht, das zum Erzeugen nötig ist; der Dienst prüft es vor {@see build()}.
 */
#[AutoconfigureTag(self::TAG)]
interface PdfReport
{
    public const TAG = 'app.pdf_report';

    /** Schlüssel des Berichts, eindeutig (zum Beispiel `closure.short`). */
    public function key(): string;

    /** Recht aus {@see \App\Security\Permission\DepartmentPermission}, das zum Erzeugen nötig ist. */
    public function permission(): string;

    /** @param array<string, mixed> $params */
    public function build(Department $department, array $params): PdfDocument;

    /** Dateiname inklusive `.pdf`. @param array<string, mixed> $params */
    public function filename(Department $department, array $params): string;
}
