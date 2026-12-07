<?php

namespace App\Support\Reports\Exports;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A report run as an Excel workbook (ADR 0114).
 *
 * The first sheet is the table, ready to work with: the layout's headings in a
 * frozen header row with filter buttons, numbers stored as numbers and dates as
 * dates (so they sum and sort), columns sized to what they hold, and set to
 * print on the layout's paper with the header repeated on every page. Every
 * text cell is written as text, so nothing anybody typed runs as a formula.
 *
 * The second, unless the layout turned it off, says what the table is: the
 * report, its filters, who made it and when, its totals and its chart figures.
 */
class ExcelReportWriter
{
    /** Navy ink and the brand teal, as on the printed documents. */
    private const INK = '0F2044';

    private const TEAL = '0ABFBF';

    /** Sheet names Excel will not take. */
    private const SHEET_NAME_FORBIDDEN = ['\\', '/', '?', '*', ':', '[', ']'];

    /** How many rows are measured to size a column. */
    private const MEASURED_ROWS = 500;

    private const PAPERS = [
        'a4' => PageSetup::PAPERSIZE_A4,
        'letter' => PageSetup::PAPERSIZE_LETTER,
        'legal' => PageSetup::PAPERSIZE_LEGAL,
    ];

    public function download(ReportExport $export, string $filename): StreamedResponse
    {
        $workbook = $this->workbook($export);

        return response()->streamDownload(function () use ($workbook): void {
            (new Xlsx($workbook))->save('php://output');
            $workbook->disconnectWorksheets();
        }, $filename, ['Content-Type' => ExportFormat::Excel->mime()]);
    }

    public function workbook(ReportExport $export): Spreadsheet
    {
        $workbook = new Spreadsheet;
        $workbook->getProperties()
            ->setTitle($export->title)
            ->setSubject($export->report->name())
            ->setDescription($export->report->description())
            ->setCreator($export->generatedBy)
            ->setLastModifiedBy($export->generatedBy);

        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle($this->sheetName($export->title));
        $this->table($sheet, $export);

        if ($export->layout->excel['about_sheet']) {
            $this->about($workbook->createSheet(), $export);
        }

        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    private function table(Worksheet $sheet, ReportExport $export): void
    {
        $columns = $export->columns;
        $last = Coordinate::stringFromColumnIndex(max(1, count($columns)));
        $widths = [];

        foreach ($columns as $index => $column) {
            $sheet->setCellValueExplicit([$index + 1, 1], (string) $column['label'], DataType::TYPE_STRING);
            $widths[$index] = mb_strlen((string) $column['label']);
        }

        $line = 2;
        $fractions = [];

        foreach ($export->rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $this->cell($sheet, $index + 1, $line, $value, (string) ($columns[$index]['type'] ?? 'text'));

                if (is_float($value) && floor($value) !== $value) {
                    $fractions[$index] = true;
                }

                if ($line <= self::MEASURED_ROWS + 1) {
                    $widths[$index] = max($widths[$index], mb_strlen((string) $value));
                }
            }

            $line++;
        }

        $sheet->getStyle("A1:{$last}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::INK]],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::TEAL]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(20);

        foreach ($columns as $index => $column) {
            $letter = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->getColumnDimension($letter)->setWidth(min(60, max(8, $widths[$index] + 3)));

            if ($line <= 2) {
                continue;
            }

            $body = $sheet->getStyle("{$letter}2:{$letter}".($line - 1));

            // Formatted a column at a time: a style per cell is slow on a long run.
            match ($column['type'] ?? 'text') {
                'number' => $body->getNumberFormat()->setFormatCode(isset($fractions[$index]) ? '#,##0.0#' : '#,##0'),
                'date' => $body->getNumberFormat()->setFormatCode('yyyy-mm-dd'),
                default => null,
            };

            if (($column['align'] ?? 'left') === 'right') {
                $sheet->getStyle("{$letter}1:{$letter}".($line - 1))
                    ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$last}".max(1, $line - 1));

        $setup = $sheet->getPageSetup();
        $setup->setPaperSize(self::PAPERS[$export->layout->pdf['paper']]);
        $setup->setOrientation($export->layout->orientation() === 'landscape'
            ? PageSetup::ORIENTATION_LANDSCAPE
            : PageSetup::ORIENTATION_PORTRAIT);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        $setup->setRowsToRepeatAtTopByStartAndEnd(1, 1);
        $sheet->getHeaderFooter()->setOddFooter('&L'.$this->footerText($export->title).'&RPage &P of &N');
    }

    /**
     * One value, stored as what it is: a number as a number, a YYYY-MM-DD date
     * as a date, a blank or a dash as an empty cell, anything else as text.
     */
    private function cell(Worksheet $sheet, int $column, int $line, mixed $value, string $type): void
    {
        if ($value === null || $value === '' || $value === '—') {
            return;
        }

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValueExplicit([$column, $line], $value, DataType::TYPE_NUMERIC);

            return;
        }

        $text = (string) $value;

        if ($type === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            $serial = Date::stringToExcel($text);

            if ($serial !== false) {
                $sheet->setCellValueExplicit([$column, $line], $serial, DataType::TYPE_NUMERIC);

                return;
            }
        }

        $sheet->setCellValueExplicit([$column, $line], $text, DataType::TYPE_STRING);
    }

    /** What the table is: the report, its filters, who made it, its totals and chart figures. */
    private function about(Worksheet $sheet, ReportExport $export): void
    {
        $sheet->setTitle('About');
        $line = 1;

        $put = function (string $label, string $value = '', bool $heading = false) use ($sheet, &$line): void {
            $sheet->setCellValueExplicit([1, $line], $label, DataType::TYPE_STRING);

            if ($value !== '') {
                $sheet->setCellValueExplicit([2, $line], $value, DataType::TYPE_STRING);
            }

            if ($heading) {
                $sheet->getStyle([1, $line])->getFont()->setBold(true)->getColor()->setRGB(self::INK);
            }

            $line++;
        };

        $sheet->setCellValueExplicit('A1', $export->title, DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB(self::INK);
        $line = 2;
        $put($export->report->description());
        $line++;

        $put('Report', $export->report->name());
        $put('Generated', $export->generatedAt->format('M j, Y g:i A'));
        $put('Generated by', $export->generatedBy);
        $put('Rows', number_format($export->rows->count()));

        if ($export->filters !== []) {
            $line++;
            $put('Filters', heading: true);

            foreach ($export->filters as $filter) {
                $put($filter['label'], $filter['value']);
            }
        }

        if ($export->summary !== []) {
            $line++;
            $put('Totals', heading: true);

            foreach ($export->summary as $stat) {
                $put($stat['label'], (string) $stat['value']);
            }
        }

        foreach ($export->charts as $chart) {
            $points = $chart['type'] === 'donut' ? ($chart['segments'] ?? []) : ($chart['bars'] ?? []);

            if ($points === []) {
                continue;
            }

            $line++;
            $put((string) $chart['title'], heading: true);

            foreach ($points as $point) {
                $sheet->setCellValueExplicit([1, $line], (string) $point['label'], DataType::TYPE_STRING);
                $sheet->setCellValueExplicit([2, $line], $point['value'], DataType::TYPE_NUMERIC);
                $sheet->getStyle([2, $line])->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $line++;
            }
        }

        $sheet->getColumnDimension('A')->setWidth(30);
        $sheet->getColumnDimension('B')->setWidth(48);
    }

    /** A sheet name Excel takes: no reserved characters, at most 31 long, never "About". */
    private function sheetName(string $title): string
    {
        $name = trim(mb_substr(str_replace(self::SHEET_NAME_FORBIDDEN, ' ', $title), 0, 31), " '");

        return $name === '' || mb_strtolower($name) === 'about' ? 'Report' : $name;
    }

    /** Header/footer text: `&` starts a code there, so it is doubled. */
    private function footerText(string $text): string
    {
        return str_replace('&', '&&', mb_substr($text, 0, 80));
    }
}
