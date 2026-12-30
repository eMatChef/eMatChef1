<?php

declare(strict_types=1);

namespace App\Tests\Service\Print;

use App\Service\Log\LogService;
use App\Service\Pdf\PdfRenderer;
use App\Service\Print\BlankLabelPdfService;
use App\Service\Public\PublicCodeFormat;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class BlankLabelPdfServiceTest extends TestCase
{
    private function service(): BlankLabelPdfService
    {
        $em = self::createStub(EntityManagerInterface::class);

        return new BlankLabelPdfService(new PdfRenderer(), new PublicCodeService($em, 'https://app.ematchef.test', 'https://qr.ematchef.test', new LogService($em)));
    }

    public function testOnePagePerLabelInLabelSize(): void
    {
        $codes = array_map(PublicCodeFormat::fromSeed(...), ['a', 'b', 'c']);
        foreach (['50x25' => 50, '76x25' => 76] as $size => $width) {
            $pdf = $this->service()->render($codes, $size);

            self::assertSame(3, preg_match_all('#/Type /Page\b#', $pdf));
            self::assertSame(1, preg_match('#/MediaBox \[0\.000 0\.000 ([\d.]+) ([\d.]+)\]#', $pdf, $box));
            self::assertEqualsWithDelta([$width / 25.4 * 72, 25 / 25.4 * 72], [(float) $box[1], (float) $box[2]], 0.1);
        }
    }

    public function testLabelShowsTheCodeInTwoBlocks(): void
    {
        $code = PublicCodeFormat::fromSeed('a');
        [$first, $second] = explode('-', PublicCodeFormat::formatForPrint($code));

        self::assertStringContainsString($first . '-<br />' . $second, $this->service()->buildHtml([$code], '50x25'));
    }
}
