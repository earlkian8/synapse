<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Support\Files\FormulaGuard;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payroll's files for a spreadsheet or a bank (ADR 0118), in the house style
 * of the report exports (ADR 0114): a frozen navy header row with filter
 * buttons, amounts stored as numbers so they sum, a totals row, and every text
 * cell written as text, so nothing anybody typed runs as a formula.
 *
 *  - the run's **register**, as Excel or CSV;
 *  - the run's **bank file**: one credit per person with an account;
 *  - a month's **remittances**: the SSS, PhilHealth and Pag-IBIG contribution
 *    lists and the BIR 1601-C figures, a sheet each, or one agency as CSV;
 *  - **daily time records** (ADR 0122): a summary sheet, then a sheet per
 *    person laid out like the printed DTR. Times are Excel times and
 *    durations Excel durations, so they sort, sum and reformat.
 */
class PayrollSpreadsheets
{
    private const INK = '0F2044';

    private const TEAL = '0ABFBF';

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const CSV = 'text/csv; charset=UTF-8';

    /** The remittance sheets: what each lists, column by column. */
    public const AGENCIES = [
        'sss' => ['title' => 'SSS', 'number' => 'SSS no.', 'columns' => ['credit' => 'Salary credit', 'employee_share' => 'Employee share', 'employer_share' => 'Employer share', 'ec' => 'EC', 'mpf' => 'of which MPF', 'total' => 'Total']],
        'philhealth' => ['title' => 'PhilHealth', 'number' => 'PhilHealth no.', 'columns' => ['basis' => 'Basic salary', 'employee_share' => 'Employee share', 'employer_share' => 'Employer share', 'total' => 'Total']],
        'pagibig' => ['title' => 'Pag-IBIG', 'number' => 'Pag-IBIG MID no.', 'columns' => ['basis' => 'Compensation', 'employee_share' => 'Employee share', 'employer_share' => 'Employer share', 'total' => 'Total']],
        'tax' => ['title' => 'BIR 1601-C', 'number' => 'TIN', 'columns' => ['gross' => 'Gross compensation', 'non_taxable' => 'Non-taxable', 'taxable' => 'Taxable', 'tax' => 'Tax withheld']],
    ];

    public function registerXlsx(PayrollRun $run): StreamedResponse
    {
        $book = $this->book("{$run->reference} register");
        $columns = PayrollRegister::columns($run);
        $this->sheet($book->getActiveSheet(), 'Register', $columns, PayrollRegister::rows($run), PayrollRegister::totals($run));

        return $this->xlsx($book, PayrollDocuments::filename($run, 'register', 'xlsx'));
    }

    public function registerCsv(PayrollRun $run): StreamedResponse
    {
        $columns = PayrollRegister::columns($run);

        return $this->csv(PayrollDocuments::filename($run, 'register', 'csv'), array_column($columns, 'label'), array_map(
            fn (array $row): array => array_map(fn (array $c): mixed => $row[$c['key']], $columns),
            PayrollRegister::rows($run),
        ));
    }

    /**
     * One credit per person with a bank account; those without one are paid
     * another way and left out (the run says who).
     */
    public function bankCsv(PayrollRun $run): StreamedResponse
    {
        $rows = collect(PayrollRegister::rows($run))
            ->filter(fn (array $row): bool => filled($row['bank_account_no']) && $row['net'] > 0)
            ->map(fn (array $row): array => [
                preg_replace('/\s+/', '', (string) $row['bank_account_no']),
                $row['name'],
                number_format($row['net'], 2, '.', ''),
                $row['employee_no'],
                $run->reference,
                $run->pay_date->toDateString(),
            ])
            ->values()
            ->all();

        return $this->csv(PayrollDocuments::filename($run, 'bank', 'csv'), ['Account number', 'Account name', 'Amount', 'Employee no.', 'Reference', 'Credit date'], $rows);
    }

    /**
     * @param  array<string, mixed>  $data  From {@see Remittances::forMonth()}.
     */
    public function remittancesXlsx(CarbonImmutable $month, array $data): StreamedResponse
    {
        $book = $this->book('Remittances '.$month->format('F Y'));
        $first = true;

        foreach (self::AGENCIES as $key => $agency) {
            $sheet = $first ? $book->getActiveSheet() : $book->createSheet();
            $first = false;
            [$columns, $rows] = $this->agencyTable($key, $data[$key]['rows']);
            $this->sheet($sheet, $agency['title'], $columns, $rows, $data[$key]['totals']);
        }

        $book->setActiveSheetIndex(0);

        return $this->xlsx($book, 'remittances-'.$month->format('Y-m').'.xlsx');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function remittanceCsv(CarbonImmutable $month, array $data, string $agency): StreamedResponse
    {
        [$columns, $rows] = $this->agencyTable($agency, $data[$agency]['rows']);

        return $this->csv("{$agency}-".$month->format('Y-m').'.csv', array_column($columns, 'label'), array_map(
            fn (array $row): array => array_map(fn (array $c): mixed => $row[$c['key']], $columns),
            $rows,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{key: string, label: string, money: bool}>, 1: list<array<string, mixed>>}
     */
    private function agencyTable(string $agency, array $rows): array
    {
        $spec = self::AGENCIES[$agency];
        $columns = [
            ['key' => 'name', 'label' => 'Name', 'money' => false],
            ['key' => 'employee_no', 'label' => 'Employee no.', 'money' => false],
            ['key' => 'number', 'label' => $spec['number'], 'money' => false],
            ...array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'money' => true], array_keys($spec['columns']), $spec['columns']),
        ];

        return [$columns, $rows];
    }

    /**
     * Daily time records: who, in one summary sheet, then each person's days.
     *
     * @param  list<array<string, mixed>>  $cards  From {@see TimeRecords::for()}.
     */
    public function timeRecordsXlsx(array $cards, string $from, string $to, string $filename): StreamedResponse
    {
        $period = TimeRecords::periodLabel($from, $to);
        $book = $this->book("Daily time records, {$period}");

        $this->timeRecordSummary($book->getActiveSheet(), $cards, $period);

        $used = ['summary' => true];

        foreach ($cards as $card) {
            $this->timeRecordSheet($book->createSheet(), $card, $period, $this->sheetTitle($card['employee'], $used));
        }

        $book->setActiveSheetIndex(count($cards) === 1 ? 1 : 0);

        return $this->xlsx($book, $filename);
    }

    /**
     * @param  list<array<string, mixed>>  $cards
     */
    private function timeRecordSummary(Worksheet $sheet, array $cards, string $period): void
    {
        $sheet->setTitle('Summary');
        $headers = ['Name', 'Employee no.', 'Department', 'Position', 'Days present', 'Absences', 'Days on leave', 'Times late', 'Late', 'Undertime', 'Overtime', 'Overtime approved', 'Worked', 'Days without a clock-out'];
        $durations = [9, 10, 11, 12, 13];

        $sheet->setCellValueExplicit('A1', "Daily time records, {$period}", DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        foreach ($headers as $i => $label) {
            $sheet->setCellValueExplicit([$i + 1, 3], $label, DataType::TYPE_STRING);
        }

        $line = 4;
        foreach ($cards as $card) {
            $e = $card['employee'];
            $t = $card['totals'];
            $values = [
                $e['name'], $e['employee_no'], $e['department'], $e['position'],
                $t['days_present'], $t['absences'], $t['leave_days'], $t['late_days'],
                $t['late_minutes'], $t['undertime_minutes'], $t['overtime_minutes'], $t['approved_overtime_minutes'], $t['worked_minutes'],
                $t['incomplete_days'],
            ];

            foreach ($values as $i => $value) {
                if ($i < 4) {
                    $sheet->setCellValueExplicit([$i + 1, $line], (string) $value, DataType::TYPE_STRING);
                } elseif (in_array($i + 1, $durations, true)) {
                    $sheet->setCellValueExplicit([$i + 1, $line], ((int) $value) / 1440, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit([$i + 1, $line], (int) $value, DataType::TYPE_NUMERIC);
                }
            }

            $line++;
        }

        $last = Coordinate::stringFromColumnIndex(count($headers));
        $this->headerStyle($sheet, "A3:{$last}3");

        foreach ($durations as $column) {
            $letter = Coordinate::stringFromColumnIndex($column);
            $sheet->getStyle("{$letter}4:{$letter}".max(4, $line - 1))->getNumberFormat()->setFormatCode('[h]:mm');
        }

        foreach (range(1, count($headers)) as $column) {
            $letter = Coordinate::stringFromColumnIndex($column);
            $sheet->getColumnDimension($letter)->setWidth($column === 1 ? 30 : ($column <= 4 ? 20 : 12));
            if ($column > 4) {
                $sheet->getStyle("{$letter}3:{$letter}".max(4, $line - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        $sheet->getStyle("A3:{$last}3")->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(3)->setRowHeight(30);
        $sheet->freezePane('B4');
        $sheet->setAutoFilter("A3:{$last}".max(3, $line - 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(3, 3);
    }

    /**
     * One person's DTR, laid out like the printed one: who and when on top,
     * a row a day, the totals, then the certification and the two signatures.
     *
     * @param  array<string, mixed>  $card
     */
    private function timeRecordSheet(Worksheet $sheet, array $card, string $period, string $title): void
    {
        $sheet->setTitle($title);
        $e = $card['employee'];
        $text = fn (string $cell, ?string $value) => $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);

        $text('A1', 'Daily Time Record');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $text('A2', $period);
        $sheet->getStyle('A2')->getFont()->setBold(true);

        foreach ([
            [3, 'Name', $e['name'], 'Employee no.', $e['employee_no']],
            [4, 'Department', $e['department'], 'Position', $e['position']],
            [5, 'Regular hours', $card['schedule'] ?? 'No shift set', 'Clock', $card['timezone'] ?? 'The company’s'],
        ] as [$row, $l1, $v1, $l2, $v2]) {
            $text("A{$row}", $l1);
            $text("C{$row}", $v1 ?? '—');
            $text("H{$row}", $l2);
            $text("J{$row}", $v2 ?? '—');
            $sheet->getStyle("A{$row}")->getFont()->getColor()->setRGB('6B7A95');
            $sheet->getStyle("H{$row}")->getFont()->getColor()->setRGB('6B7A95');
        }
        $sheet->getStyle('C3')->getFont()->setBold(true);

        // The two header rows: the groups, then the columns.
        $text('C7', 'Morning');
        $text('E7', 'Afternoon');
        $text('G7', 'Hours and minutes');
        $sheet->mergeCells('C7:D7');
        $sheet->mergeCells('E7:F7');
        $sheet->mergeCells('G7:K7');
        foreach (['Date', 'Day', 'Arrival', 'Departure', 'Arrival', 'Departure', 'Worked', 'Late', 'Undertime', 'Overtime', 'Overtime approved', 'Status', 'Remarks'] as $i => $label) {
            $sheet->setCellValueExplicit([$i + 1, 8], $label, DataType::TYPE_STRING);
        }
        $this->headerStyle($sheet, 'A7:M8');
        $sheet->getStyle('A7:M8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $sheet->getRowDimension(8)->setRowHeight(28);

        $line = 9;
        foreach ($card['days'] as $day) {
            $sheet->setCellValueExplicit("A{$line}", ExcelDate::PHPToExcel(CarbonImmutable::parse($day['date'])), DataType::TYPE_NUMERIC);
            $text("B{$line}", $day['weekday']);

            $offsets = [];
            foreach (['am_in' => 'C', 'am_out' => 'D', 'pm_in' => 'E', 'pm_out' => 'F'] as $slot => $column) {
                $time = $day['times'][$slot];

                if ($time !== null) {
                    $sheet->setCellValueExplicit("{$column}{$line}", ((($time['minute'] % 1440) + 1440) % 1440) / 1440, DataType::TYPE_NUMERIC);

                    if ($time['day_offset'] !== 0) {
                        $offsets[] = TimeRecords::twelveHour($time['minute']).($time['day_offset'] > 0 ? ' is the next day' : ' is the day before');
                    }
                }
            }

            foreach (['worked_minutes' => 'G', 'late_minutes' => 'H', 'undertime_minutes' => 'I', 'overtime_minutes' => 'J', 'approved_overtime_minutes' => 'K'] as $key => $column) {
                if ($day[$key] > 0) {
                    $sheet->setCellValueExplicit("{$column}{$line}", $day[$key] / 1440, DataType::TYPE_NUMERIC);
                }
            }

            $text("L{$line}", $day['is_future'] ? 'Not yet' : (TimeRecords::STATUS_LABELS[$day['status']] ?? ''));
            $text("M{$line}", implode('; ', array_filter([$day['remarks'], ...$offsets])));

            if (in_array($day['status'], ['day_off', 'holiday'], true)) {
                $sheet->getStyle("A{$line}:M{$line}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4F6FA']],
                    'font' => ['color' => ['rgb' => '6B7A95']],
                ]);
            } elseif ($day['status'] === 'absent') {
                $sheet->getStyle("L{$line}:M{$line}")->getFont()->setBold(true)->getColor()->setRGB('8A2432');
            }

            $line++;
        }

        $first = 9;
        $lastDay = $line - 1;
        $t = $card['totals'];

        $text("A{$line}", 'Total');
        foreach (['worked_minutes' => 'G', 'late_minutes' => 'H', 'undertime_minutes' => 'I', 'overtime_minutes' => 'J', 'approved_overtime_minutes' => 'K'] as $key => $column) {
            $sheet->setCellValueExplicit("{$column}{$line}", $t[$key] / 1440, DataType::TYPE_NUMERIC);
        }
        $sheet->getStyle("A{$line}:M{$line}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::INK]]],
        ]);

        $sheet->getStyle("A{$first}:A{$lastDay}")->getNumberFormat()->setFormatCode('mmm d');
        $sheet->getStyle("C{$first}:F{$lastDay}")->getNumberFormat()->setFormatCode('h:mm AM/PM');
        $sheet->getStyle("G{$first}:K{$line}")->getNumberFormat()->setFormatCode('[h]:mm');
        $sheet->getStyle("A{$first}:K{$line}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("B{$first}:B{$lastDay}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("A7:M{$line}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('C9D1E0');

        // The counts, the certification and the signatures, as on paper.
        $line += 2;
        $text("A{$line}", sprintf(
            '%d %s present, %d %s, %d %s on leave, late %d %s.',
            $t['days_present'], $t['days_present'] === 1 ? 'day' : 'days',
            $t['absences'], $t['absences'] === 1 ? 'absence' : 'absences',
            $t['leave_days'], $t['leave_days'] === 1 ? 'day' : 'days',
            $t['late_days'], $t['late_days'] === 1 ? 'time' : 'times',
        ));
        $line += 2;
        $text("A{$line}", 'I certify on my honor that the above is a true and correct report of the hours of work performed, a record of which was made daily at the time of arrival and departure from the office.');
        $sheet->mergeCells("A{$line}:M{$line}");
        $sheet->getStyle("A{$line}")->getAlignment()->setWrapText(true);
        $sheet->getRowDimension($line)->setRowHeight(28);
        $line += 3;
        $text("A{$line}", (string) $e['name']);
        $text("H{$line}", '');
        $sheet->getStyle("A{$line}:E{$line}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("H{$line}:M{$line}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        $text('A'.($line + 1), "Employee's signature");
        $text('H'.($line + 1), 'Verified as to the prescribed office hours');

        foreach (['A' => 10, 'B' => 6, 'C' => 11, 'D' => 11, 'E' => 11, 'F' => 11, 'G' => 9, 'H' => 9, 'I' => 10, 'J' => 9, 'K' => 10, 'L' => 12, 'M' => 44] as $letter => $width) {
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
        $sheet->getStyle("M{$first}:M{$lastDay}")->getAlignment()->setWrapText(true);
        $sheet->freezePane('C9');
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(7, 8);
    }

    /**
     * A sheet's name for a person: their name, cut to Excel's 31 characters
     * without the characters it refuses, and made unique.
     *
     * @param  array<string, mixed>  $employee
     * @param  array<string, bool>  $used
     */
    private function sheetTitle(array $employee, array &$used): string
    {
        $name = str_replace(['[', ']', ':', '*', '?', '/', '\\', "'"], ' ', (string) $employee['name']);
        $base = trim((string) preg_replace('/\s+/', ' ', $name)) ?: (string) ($employee['employee_no'] ?: 'Person');
        $base = mb_substr($base, 0, 31);
        $title = $base;

        for ($n = 2; isset($used[mb_strtolower($title)]); $n++) {
            $title = mb_substr($base, 0, 31 - strlen(" ({$n})"))." ({$n})";
        }

        $used[mb_strtolower($title)] = true;

        return $title;
    }

    private function headerStyle(Worksheet $sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::INK]],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::TEAL]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    private function book(string $title): Spreadsheet
    {
        $book = new Spreadsheet;
        $by = auth()->user()?->full_name ?? config('app.name');
        $book->getProperties()->setTitle($title)->setCreator((string) $by)->setLastModifiedBy((string) $by);

        return $book;
    }

    /**
     * One table: the header, the rows, and the totals of the money columns.
     *
     * @param  list<array{key: string, label: string, money: bool}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, float>  $totals
     */
    private function sheet(Worksheet $sheet, string $title, array $columns, array $rows, array $totals): void
    {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $last = Coordinate::stringFromColumnIndex(max(1, count($columns)));
        $widths = [];

        foreach ($columns as $i => $column) {
            $sheet->setCellValueExplicit([$i + 1, 1], $column['label'], DataType::TYPE_STRING);
            $widths[$i] = mb_strlen($column['label']);
        }

        $line = 2;
        foreach ($rows as $row) {
            foreach ($columns as $i => $column) {
                $value = $row[$column['key']] ?? null;

                if ($column['money']) {
                    $sheet->setCellValueExplicit([$i + 1, $line], (float) $value, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit([$i + 1, $line], (string) $value, DataType::TYPE_STRING);
                }

                $widths[$i] = max($widths[$i], mb_strlen($column['money'] ? number_format((float) $value, 2) : (string) $value));
            }
            $line++;
        }

        foreach ($columns as $i => $column) {
            if ($column['money']) {
                $sheet->setCellValueExplicit([$i + 1, $line], (float) ($totals[$column['key']] ?? 0), DataType::TYPE_NUMERIC);
            } elseif ($i === 0) {
                $sheet->setCellValueExplicit([1, $line], 'Total', DataType::TYPE_STRING);
            }
        }

        $sheet->getStyle("A1:{$last}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::INK]],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::TEAL]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("A{$line}:{$last}{$line}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::INK]]],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(20);

        foreach ($columns as $i => $column) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($letter)->setWidth(min(48, max(9, $widths[$i] + 3)));

            if ($column['money']) {
                $sheet->getStyle("{$letter}2:{$letter}{$line}")->getNumberFormat()->setFormatCode('#,##0.00');
                $sheet->getStyle("{$letter}1:{$letter}{$line}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
        }

        $sheet->freezePane('C2');
        $sheet->setAutoFilter("A1:{$last}".max(1, $line - 1));
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, 1);
    }

    private function xlsx(Spreadsheet $book, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($book): void {
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store, private']);
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<mixed>>  $rows
     */
    private function csv(string $filename, array $header, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\u{FEFF}");
            fputcsv($handle, array_map(fn (string $h): string => FormulaGuard::text($h), $header), escape: '');

            foreach ($rows as $row) {
                fputcsv($handle, array_map(fn (mixed $v): string => is_int($v) || is_float($v) ? (string) $v : FormulaGuard::text((string) $v), $row), escape: '');
            }

            fclose($handle);
        }, $filename, ['Content-Type' => self::CSV, 'Cache-Control' => 'no-store, private']);
    }
}
