<?php

declare(strict_types=1);

namespace App\Tests\Service\PrintCatalog;

use App\Entity\PrintDeviceModel;
use App\Entity\PrintMedia;
use App\Service\PrintCatalog\PrintSheetGeometry;
use PHPUnit\Framework\TestCase;

class PrintSheetGeometryTest extends TestCase
{
    public function testAverySheetHasTenCells(): void
    {
        $media = new PrintMedia();
        $media->setFamily(PrintDeviceModel::FAMILY_OFFICE_A4);
        $media->setName('Avery 3425');
        $media->setWidthMm('105.00');
        $media->setHeightMm('57.00');
        $media->setCols(2);
        $media->setRows(5);
        $media->setSheetWidthMm('210.00');
        $media->setSheetHeightMm('297.00');
        $media->setMarginTopMm('6.00');
        $media->setMarginLeftMm('0.00');
        $media->setGapXMm('0.00');
        $media->setGapYMm('0.00');

        $spec = PrintSheetGeometry::specFromMedia($media);
        $cells = PrintSheetGeometry::cells($spec);
        $this->assertCount(10, $cells);
        $this->assertSame(0.0, $cells[0]['x']);
        $this->assertSame(6.0, $cells[0]['y']);
        $this->assertSame(105.0, $cells[1]['x']);
        $this->assertSame(6.0 + 4 * 57.0, $cells[9]['y']);
    }

    public function testBrotherContinuousUsesCutLengthAsHeight(): void
    {
        $media = new PrintMedia();
        $media->setFamily(PrintDeviceModel::FAMILY_BROTHER_QL);
        $media->setName('DK-22225');
        $media->setWidthMm('38.00');
        $media->setIsContinuous(true);
        $media->setDefaultCutLengthMm(55);
        $media->setCols(1);
        $media->setRows(1);

        $spec = PrintSheetGeometry::specFromMedia($media);
        $this->assertSame(38.0, $spec['sheet_width_mm']);
        $this->assertSame(55.0, $spec['label_height_mm']);
        $this->assertCount(1, PrintSheetGeometry::cells($spec));
    }

    public function testTscDieCutIsSingleCellAtLabelSize(): void
    {
        $media = new PrintMedia();
        $media->setFamily(PrintDeviceModel::FAMILY_TSC_DESKTOP);
        $media->setName('TSC 50×30');
        $media->setWidthMm('50.00');
        $media->setHeightMm('30.00');
        $media->setCols(1);
        $media->setRows(1);

        $spec = PrintSheetGeometry::specFromMedia($media);
        $this->assertSame(50.0, $spec['sheet_width_mm']);
        $this->assertSame(30.0, $spec['sheet_height_mm']);
        $this->assertCount(1, PrintSheetGeometry::cells($spec));
    }

    public function testContinuousPageFollowsCutLengthNotCatalogSheet(): void
    {
        $media = new PrintMedia();
        $media->setFamily(PrintDeviceModel::FAMILY_BROTHER_QL);
        $media->setName('DK-22205');
        $media->setWidthMm('62.00');
        $media->setIsContinuous(true);
        $media->setDefaultCutLengthMm(40);
        $media->setSheetWidthMm('62.00');
        $media->setSheetHeightMm('62.00');

        $spec = PrintSheetGeometry::specFromMedia($media, 80);
        $this->assertSame([62.0, 80.0, 80.0], [$spec['sheet_width_mm'], $spec['sheet_height_mm'], $spec['label_height_mm']]);
    }

    public function testStarterFieldsFitTheLabel(): void
    {
        foreach ([[62, 29, 3], [38, 90, 3], [62, 40, 3], [100, 150, 3], [30, 30, 3], [63.5, 38.1, 3], [12, 12, 1]] as [$w, $h, $count]) {
            $fields = PrintSheetGeometry::starterFields((float) $w, (float) $h);
            $this->assertCount($count, $fields, "{$w}×{$h}");
            foreach ($fields as $field) {
                $this->assertGreaterThanOrEqual(0, min($field['x'], $field['y']));
                $this->assertLessThanOrEqual(100.1, $field['x'] + $field['w'], "{$w}×{$h} {$field['id']}");
                $this->assertLessThanOrEqual(100.1, $field['y'] + $field['h'], "{$w}×{$h} {$field['id']}");
            }
            // QR ist quadratisch und nutzt die kleine Etikette aus
            $this->assertEqualsWithDelta($fields[0]['w'] * $w, $fields[0]['h'] * $h, 1.0);
        }
    }

    public function testCustomSizeReplacesSingleLabelOnly(): void
    {
        $media = new PrintMedia();
        $media->setName('TSC 50x30');
        $media->setWidthMm('50.00');
        $media->setHeightMm('30.00');
        $media->setCols(1);
        $media->setRows(1);
        $media->setFamily('tsc_desktop');

        $custom = PrintSheetGeometry::withCustomLabelSize(PrintSheetGeometry::specFromMedia($media), 62.0, 40.0);
        $this->assertSame([62.0, 40.0, 62.0, 40.0], [
            $custom['label_width_mm'],
            $custom['label_height_mm'],
            $custom['sheet_width_mm'],
            $custom['sheet_height_mm'],
        ]);

        $sheet = new PrintMedia();
        $sheet->setName('Bogen');
        $sheet->setWidthMm('70.00');
        $sheet->setHeightMm('37.00');
        $sheet->setCols(3);
        $sheet->setRows(8);
        $sheet->setFamily('office_a4');
        $sheet->setSheetWidthMm('210.00');
        $sheet->setSheetHeightMm('297.00');
        $unchanged = PrintSheetGeometry::withCustomLabelSize(PrintSheetGeometry::specFromMedia($sheet), 62.0, 40.0);
        $this->assertSame(70.0, $unchanged['label_width_mm']);
        $this->assertSame(3, $unchanged['cols']);
    }
}
