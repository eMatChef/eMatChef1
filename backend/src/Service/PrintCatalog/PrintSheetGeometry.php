<?php

declare(strict_types=1);

namespace App\Service\PrintCatalog;

use App\Entity\PrintDeviceModel;
use App\Entity\PrintMedia;

/**
 * Bogen-Raster: Zellen in mm aus Medium-Geometrie.
 *
 * @phpstan-type SheetRect array{x: float, y: float, w: float, h: float, col: int, row: int, index: int}
 * @phpstan-type SheetSpec array{
 *     sheet_width_mm: float,
 *     sheet_height_mm: float,
 *     margin_top_mm: float,
 *     margin_left_mm: float,
 *     gap_x_mm: float,
 *     gap_y_mm: float,
 *     shape: string,
 *     cols: int,
 *     rows: int,
 *     label_width_mm: float,
 *     label_height_mm: float
 * }
 */
final class PrintSheetGeometry
{
    public const SHAPE_RECT = 'rect';
    public const SHAPE_ROUND = 'round';

    /**
     * @return SheetSpec
     */
    public static function specFromMedia(PrintMedia $media, ?float $cutLengthMm = null): array
    {
        $labelW = (float) $media->getWidthMm();
        $labelH = $media->isContinuous()
            ? (float) ($cutLengthMm ?? $media->getDefaultCutLengthMm() ?? 55)
            : (float) ($media->getHeightMm() ?? $labelW);
        $cols = max(1, $media->getCols());
        $rows = max(1, $media->getRows());
        $family = $media->getFamily();

        $sheetW = $media->getSheetWidthMm() !== null ? (float) $media->getSheetWidthMm() : null;
        $sheetH = $media->getSheetHeightMm() !== null ? (float) $media->getSheetHeightMm() : null;
        // Endlosrolle: Die Seite ist genau so lang wie der Schnitt, egal was im Katalog als Bogen steht.
        if ($sheetW === null || $sheetH === null || $media->isContinuous()) {
            if ($family === PrintDeviceModel::FAMILY_OFFICE_A4 && !$media->isContinuous()) {
                $sheetW = $sheetW ?? 210.0;
                $sheetH = $sheetH ?? 297.0;
            } else {
                $sheetW = $labelW;
                $sheetH = $labelH;
                $cols = 1;
                $rows = 1;
            }
        }

        $centered = self::centerGrid($sheetW, $sheetH, $labelW, $labelH, $cols, $rows);
        $marginTop = $media->getMarginTopMm() !== null ? (float) $media->getMarginTopMm() : $centered['margin_top_mm'];
        $marginLeft = $media->getMarginLeftMm() !== null ? (float) $media->getMarginLeftMm() : $centered['margin_left_mm'];
        $gapX = $media->getGapXMm() !== null ? (float) $media->getGapXMm() : 0.0;
        $gapY = $media->getGapYMm() !== null ? (float) $media->getGapYMm() : 0.0;
        $shape = $media->getShape() ?: ($labelW === $labelH && str_contains(strtolower($media->getName()), 'rund')
            ? self::SHAPE_ROUND
            : self::SHAPE_RECT);

        return [
            'sheet_width_mm' => $sheetW,
            'sheet_height_mm' => $sheetH,
            'margin_top_mm' => $marginTop,
            'margin_left_mm' => $marginLeft,
            'gap_x_mm' => $gapX,
            'gap_y_mm' => $gapY,
            'shape' => $shape,
            'cols' => $cols,
            'rows' => $rows,
            'label_width_mm' => $labelW,
            'label_height_mm' => $labelH,
        ];
    }

    /**
     * Eigene Masse gelten nur für eine einzelne Etikette, nicht für Klebebogen mit festem Raster.
     *
     * @param SheetSpec $spec
     * @return SheetSpec
     */
    public static function withCustomLabelSize(array $spec, ?float $widthMm, ?float $heightMm): array
    {
        if ($spec['cols'] * $spec['rows'] !== 1) {
            return $spec;
        }
        $labelW = $widthMm !== null && $widthMm > 0 ? $widthMm : $spec['label_width_mm'];
        $labelH = $heightMm !== null && $heightMm > 0 ? $heightMm : $spec['label_height_mm'];
        $spec['label_width_mm'] = $labelW;
        $spec['label_height_mm'] = $labelH;
        $spec['sheet_width_mm'] = $labelW;
        $spec['sheet_height_mm'] = $labelH;
        $spec['margin_top_mm'] = 0.0;
        $spec['margin_left_mm'] = 0.0;
        $spec['gap_x_mm'] = 0.0;
        $spec['gap_y_mm'] = 0.0;
        $spec['cols'] = 1;
        $spec['rows'] = 1;

        return $spec;
    }

    /**
     * @param SheetSpec $spec
     * @return list<SheetRect>
     */
    public static function cells(array $spec): array
    {
        $out = [];
        $index = 0;
        for ($row = 0; $row < $spec['rows']; ++$row) {
            for ($col = 0; $col < $spec['cols']; ++$col) {
                $out[] = [
                    'x' => $spec['margin_left_mm'] + $col * ($spec['label_width_mm'] + $spec['gap_x_mm']),
                    'y' => $spec['margin_top_mm'] + $row * ($spec['label_height_mm'] + $spec['gap_y_mm']),
                    'w' => $spec['label_width_mm'],
                    'h' => $spec['label_height_mm'],
                    'col' => $col,
                    'row' => $row,
                    'index' => $index,
                ];
                ++$index;
            }
        }

        return $out;
    }

    /**
     * @return array{margin_top_mm: float, margin_left_mm: float}
     */
    public static function centerGrid(
        float $sheetW,
        float $sheetH,
        float $labelW,
        float $labelH,
        int $cols,
        int $rows,
    ): array {
        $gridW = $cols * $labelW;
        $gridH = $rows * $labelH;

        return [
            'margin_left_mm' => round(max(0.0, ($sheetW - $gridW) / 2), 2),
            'margin_top_mm' => round(max(0.0, ($sheetH - $gridH) / 2), 2),
        ];
    }

    /**
     * Felder für ein Startlayout: QR so gross wie sinnvoll, Text daneben (quer) oder darunter (hoch).
     * Unter 20 mm bleibt nur der QR-Code, Text wäre nicht lesbar.
     *
     * @return list<array{id: string, type: string, key: string, x: float, y: float, w: float, h: float}>
     */
    public static function starterFields(float $widthMm, float $heightMm): array
    {
        $field = static fn (string $id, string $type, string $key, float $x, float $y, float $w, float $h): array => [
            'id' => $id, 'type' => $type, 'key' => $key,
            'x' => round(100 * $x / $widthMm, 2), 'y' => round(100 * $y / $heightMm, 2),
            'w' => round(100 * $w / $widthMm, 2), 'h' => round(100 * $h / $heightMm, 2),
        ];
        $short = min($widthMm, $heightMm);
        $pad = $short * 0.06;
        if ($short < 20) {
            $qr = $short - 2 * $pad;

            return [$field('qr', 'qr', 'public_url', ($widthMm - $qr) / 2, ($heightMm - $qr) / 2, $qr, $qr)];
        }
        if ($widthMm >= $heightMm) {
            $qr = min($heightMm - 2 * $pad, $widthMm * 0.5 - $pad);
            $textX = 2 * $pad + $qr;
            $textW = $widthMm - $textX - $pad;

            return [
                $field('qr', 'qr', 'public_url', $pad, ($heightMm - $qr) / 2, $qr, $qr),
                $field('title', 'text', 'label', $textX, $heightMm * 0.15, $textW, $heightMm * 0.4),
                $field('code', 'text', 'public_code', $textX, $heightMm * 0.6, $textW, $heightMm * 0.25),
            ];
        }
        $qr = min($widthMm - 2 * $pad, $heightMm * 0.6, 60.0);
        $textY = 2 * $pad + $qr;
        $rest = $heightMm - $textY - $pad;

        return [
            $field('qr', 'qr', 'public_url', ($widthMm - $qr) / 2, $pad, $qr, $qr),
            $field('title', 'text', 'label', $pad, $textY, $widthMm - 2 * $pad, $rest * 0.6),
            $field('code', 'text', 'public_code', $pad, $textY + $rest * 0.6, $widthMm - 2 * $pad, $rest * 0.4),
        ];
    }

    public static function cellIndex(int $col, int $row, int $cols): int
    {
        return $row * $cols + $col;
    }
}
