<?php

namespace App\Support\Reports\Exports;

use App\Support\Reports\Layouts\LayoutSettings;
use App\Support\Reports\Report;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One run of a report, ready to be written as a file (ADR 0114): its rows as the
 * layout presents them, and — from every row, before the layout cut them — its
 * totals and charts. Each writer reads this and nothing else, so a PDF, a
 * workbook and a CSV of the same run can never disagree.
 */
final readonly class ReportExport
{
    /**
     * @param  list<array<string, mixed>>  $columns  The layout's columns, under its headings.
     * @param  Collection<int, array<string, mixed>>  $rows  Sorted, and cut to those columns.
     * @param  list<array{label: string, value: string}>  $summary
     * @param  list<array<string, mixed>>  $charts
     * @param  list<array{label: string, value: string}>  $filters  The filters, in words.
     */
    public function __construct(
        public Report $report,
        public LayoutSettings $layout,
        public string $title,
        public array $columns,
        public Collection $rows,
        public array $summary,
        public array $charts,
        public array $filters,
        public CarbonImmutable $generatedAt,
        public string $generatedBy,
    ) {}

    /** "Generated Dec 7, 2026 3:05 PM by Jane Cruz" — the line every file carries. */
    public function provenance(): string
    {
        return 'Generated '.$this->generatedAt->format('M j, Y g:i A').' by '.$this->generatedBy;
    }
}
