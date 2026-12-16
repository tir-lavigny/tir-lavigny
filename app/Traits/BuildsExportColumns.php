<?php

namespace App\Traits;

trait BuildsExportColumns
{
    /**
     * Bounds for a best-fit column width, in Excel character units.
     */
    public const MIN_WIDTH = 8.0;

    public const MAX_WIDTH = 60.0;

    public const WIDTH_PADDING = 2.0;

    /**
     * Keep the usable extra columns, with trimmed headers and numeric widths.
     *
     * @param  array<int|string, mixed>  $extraColumns
     * @return array<int, array{header: string, width: float|null}>
     */
    public function normalizeExtraColumns(array $extraColumns): array
    {
        $normalized = [];

        foreach ($extraColumns as $extraColumn) {
            if (! is_array($extraColumn)) {
                continue;
            }

            $header = $extraColumn['header'] ?? '';

            if (! is_string($header) || trim($header) === '') {
                continue;
            }

            $width = $extraColumn['width'] ?? null;

            $normalized[] = [
                'header' => trim($header),
                'width' => is_numeric($width) ? (float) $width : null,
            ];
        }

        return $normalized;
    }

    /**
     * Turn the longest text length of each column into widths keyed by 1-based
     * Excel column index. Extra columns come last and may set their own width.
     *
     * @param  array<int, int>  $lengths
     * @param  array<int, array{header: string, width?: float|int|string|null}>  $extraColumns
     * @return array<int, float>
     */
    protected function fitColumnWidths(array $lengths, array $extraColumns): array
    {
        $widths = [];

        foreach ($lengths as $index => $length) {
            $widths[$index + 1] = min(self::MAX_WIDTH, max(self::MIN_WIDTH, $length + self::WIDTH_PADDING));
        }

        $firstExtraColumn = count($lengths) - count($extraColumns) + 1;

        foreach (array_values($extraColumns) as $index => $extraColumn) {
            $width = $extraColumn['width'] ?? null;

            if ($width === null || $width === '') {
                continue;
            }

            $widths[$firstExtraColumn + $index] = (float) $width;
        }

        return $widths;
    }
}
