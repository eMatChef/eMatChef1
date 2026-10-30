<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfTarget;
use Dompdf\Dompdf;
use Dompdf\Options;
use PHPUnit\Framework\TestCase;

final class PdfRendererTest extends TestCase
{
    /** Erzeugung wie vor der Zentralisierung: gleiche Optionen, gleiches Papier, gleicher Inhalt (Zeitstempel und ID ausgenommen). */
    public function testRenderingIsUnchangedComparedToTheFormerInlineDompdfCalls(): void
    {
        $html = '<html><body><h1>Äöü Etiketten</h1><p>Zeile</p></body></html>';
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $former = $this->normalise($dompdf->output());
        $now = $this->normalise((new PdfRenderer())->render(new PdfDocument($html)));

        self::assertStringStartsWith('%PDF', $now);
        self::assertSame($former, $now);
    }

    public function testPaperAndOrientationAreApplied(): void
    {
        $portrait = (new PdfRenderer())->render(new PdfDocument('<p>x</p>'));
        $landscape = (new PdfRenderer())->render(new PdfDocument('<p>x</p>', '', 'A4', 'landscape'));

        self::assertMatchesRegularExpression('#/MediaBox\s*\[0(\.0+)?\s+0(\.0+)?\s+595\.\d+\s+841\.\d+\]#', $portrait);
        self::assertMatchesRegularExpression('#/MediaBox\s*\[0(\.0+)?\s+0(\.0+)?\s+841\.\d+\s+595\.\d+\]#', $landscape);
    }

    public function testReportFrameProducesAPdfAndEscapesTheTitle(): void
    {
        $html = PdfPage::wrap('A & <B>', '<p>Inhalt</p>', 'Untertitel', new \DateTimeImmutable('2027-06-01 12:00'));

        self::assertStringContainsString('A &amp; &lt;B&gt;', $html);
        self::assertStringContainsString('Erstellt am 01.06.2027 12:00', $html);
        self::assertStringStartsWith('%PDF', (new PdfRenderer())->render(new PdfDocument($html)));
    }

    public function testResponseTargetsAndFilenames(): void
    {
        $factory = new PdfResponseFactory();

        $download = $factory->create('%PDF-x', 'a"b.pdf');
        self::assertSame('attachment; filename="ab.pdf"', $download->headers->get('Content-Disposition'));
        self::assertSame('application/pdf', $download->headers->get('Content-Type'));
        self::assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));

        $view = $factory->create('%PDF-x', 'x.pdf', PdfTarget::View, false);
        self::assertSame('inline; filename="x.pdf"', $view->headers->get('Content-Disposition'));
        self::assertStringNotContainsString('no-store', (string) $view->headers->get('Cache-Control'));
        self::assertSame('inline', PdfTarget::Print->disposition());

        self::assertSame('Abteilung-S-d-', PdfResponseFactory::safeStem('Abteilung Süd ', 'x'));
        self::assertSame('fallback', PdfResponseFactory::safeStem('', 'fallback'));
    }

    private function normalise(string $pdf): string
    {
        $pdf = (string) preg_replace('#/(CreationDate|ModDate)\s*\(D:[^)]*\)#', '', $pdf);
        $pdf = (string) preg_replace('#/ID\s*\[[^\]]*\]#', '', $pdf);
        $pdf = (string) preg_replace('#/Producer\s*\([^)]*\)#', '', $pdf);

        return $pdf;
    }
}
