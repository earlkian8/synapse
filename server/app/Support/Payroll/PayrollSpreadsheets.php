<?php

namespace App\Support\Payroll;

use App\Models\PayrollRun;
use App\Support\Files\FormulaGuard;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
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
 *    lists and the BIR 1601-C figures, a sheet each, or one agency as CSV.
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
