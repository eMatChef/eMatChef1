<?php

declare(strict_types=1);

namespace App\Service\Pdf;

/** Dem Benutzer fehlt das Recht für einen Bericht im Department. */
final class PdfAccessDeniedException extends \RuntimeException
{
}
