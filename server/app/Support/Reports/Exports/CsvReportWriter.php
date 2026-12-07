<?php

namespace App\Support\Reports\Exports;

use App\Support\Files\FormulaGuard;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A report run as CSV (ADR 0114): a header of the layout's headings, then one
 * line per row, separated as the layout chose — comma, semicolon or tab — and
 * with a UTF-8 byte-order mark unless it was turned off, so Excel reads
 * "Peñaflor" as written. Text a spreadsheet would run as a formula is kept as
 * text ({@see FormulaGuard}).
 */
class CsvReportWriter
{
    public function download(ReportExport $export, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($export): void {
            $handle = fopen('php://output', 'w');
            $delimiter = $export->layout->delimiter();

            if ($export->layout->csv['bom']) {
                fwrite($handle, "\u{FEFF}");
            }

            fputcsv($handle, array_map(
                fn (array $column): string => FormulaGuard::text((string) $column['label']),
                $export->columns,
            ), $delimiter, escape: '');

            foreach ($export->rows as $row) {
                fputcsv($handle, array_map(
                    fn (mixed $value): string => is_int($value) || is_float($value) ? (string) $value : FormulaGuard::text((string) $value),
                    array_values($row),
                ), $delimiter, escape: '');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => ExportFormat::Csv->mime()]);
    }
}
