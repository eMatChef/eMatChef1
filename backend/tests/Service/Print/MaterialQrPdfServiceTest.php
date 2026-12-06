<?php

declare(strict_types=1);

namespace App\Tests\Service\Print;

use App\Service\Print\MaterialQrExportRow;
use App\Service\Print\MaterialQrPdfService;
use App\Service\Public\PublicCodeFormat;
use Endroid\QrCode\ErrorCorrectionLevel;
use PHPUnit\Framework\TestCase;

final class MaterialQrPdfServiceTest extends TestCase
{
    private function row(string $type = 'Charge'): MaterialQrExportRow
    {
        $code = PublicCodeFormat::fromSeed('etikett');

        return new MaterialQrExportRow('Zelt 6x6', 'Charge 2', $code, 'https://qr.ematchef.test/' . $code, typeLabel: $type);
    }

    public function testLabelsPrintTheCodeInTwoBlocksAndTheTypeAsText(): void
    {
        $row = $this->row('Charge');
        $html = (new MaterialQrPdfService())->buildHtml([$row], 'Etiketten');

        self::assertStringContainsString(PublicCodeFormat::formatForPrint($row->publicCode), $html);
        self::assertMatchesRegularExpression('/[0-9A-HJKMNP-TV-X]{9}-[0-9A-HJKMNP-TV-X]{9}/', $html);
        self::assertStringContainsString('<div class="type">Charge</div>', $html);
        self::assertStringNotContainsString('>' . $row->publicCode . '<', $html, 'der Code steht nur im Druckbild mit Bindestrich');
    }

    public function testEachLabelCarriesExactlyOneQrCode(): void
    {
        $html = (new MaterialQrPdfService())->buildHtml([$this->row(), $this->row('Regal')], 'Etiketten');

        self::assertSame(2, substr_count($html, 'class="qr"'));
    }

    public function testQrUsesTheHighestErrorCorrectionLevel(): void
    {
        self::assertSame(ErrorCorrectionLevel::High, MaterialQrPdfService::ERROR_CORRECTION);
    }

    public function testRendersAPdf(): void
    {
        self::assertStringStartsWith('%PDF', (new MaterialQrPdfService())->renderPdf([$this->row()], 'Etiketten'));
    }
}
