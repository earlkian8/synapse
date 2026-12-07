<?php

namespace App\Support\Reports\Exports;

use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\OrganizationClock;
use App\Support\Reports\Layouts\LayoutSettings;
use App\Support\Reports\Report;
use App\Support\Reports\ReportParameters;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads a report run as a file — PDF, Excel or CSV — laid out as the run's
 * layout says (ADR 0114).
 *
 * The run is taken once ({@see ReportExport}): totals and charts from every row,
 * the table from the layout's arrangement of them, so the three formats always
 * carry the same figures as the screen. Every download is recorded in the
 * activity log with its format, row count, columns and filters — a report file
 * leaves the system, and who took which columns out is worth knowing.
 */
class ReportExporter
{
    public function __construct(
        private readonly ReportParameters $parameters,
        private readonly CsvReportWriter $csv,
        private readonly ExcelReportWriter $excel,
        private readonly PdfReportWriter $pdf,
    ) {}

    /**
     * @param  array<string, mixed>  $params  Resolved through {@see ReportParameters::resolve()}.
     */
    public function download(ExportFormat $format, Report $report, array $params, LayoutSettings $layout, User $user): Response
    {
        $export = $this->prepare($report, $params, $layout, $user);

        abort_if(
            $format === ExportFormat::Pdf && $export->rows->count() > PdfReportWriter::ROW_LIMIT,
            422,
            'A PDF holds at most '.number_format(PdfReportWriter::ROW_LIMIT).' rows. Narrow the filters, or download Excel or CSV.',
        );

        ActivityLogger::log(
            event: 'exported',
            description: "Exported {$report->name()} as {$format->label()} (".number_format($export->rows->count()).' '.Str::plural('row', $export->rows->count()).')',
            properties: [
                'report' => $report->key(),
                'format' => $format->value,
                'rows' => $export->rows->count(),
                'columns' => array_column($export->columns, 'key'),
                'filters' => $params,
            ],
            logName: 'reports',
            subjectLabel: $export->title,
        );

        $filename = $this->filename($export->title, $format);

        return match ($format) {
            ExportFormat::Csv => $this->csv->download($export, $filename),
            ExportFormat::Excel => $this->excel->download($export, $filename),
            ExportFormat::Pdf => $this->pdf->download($export, $filename),
        };
    }

    /**
     * Take the run a file is written from.
     *
     * @param  array<string, mixed>  $params
     */
    public function prepare(Report $report, array $params, LayoutSettings $layout, User $user): ReportExport
    {
        $rows = $report->rows($params);

        return new ReportExport(
            report: $report,
            layout: $layout,
            title: $layout->title($report),
            columns: $layout->columns($report),
            rows: $layout->arrange($report, $rows),
            summary: $report->summary($rows, $params),
            charts: $report->charts($rows, $params),
            filters: $this->parameters->describe($report, $params),
            generatedAt: OrganizationClock::local(now()),
            generatedBy: $user->full_name,
        );
    }

    /** "q4-sales-roster-2026-12-07-1505.pdf" — the title, then when, on the company's clock. */
    private function filename(string $title, ExportFormat $format): string
    {
        $slug = Str::slug($title) ?: 'report';

        return Str::limit($slug, 80, '').'-'.OrganizationClock::local(now())->format('Y-m-d-Hi').'.'.$format->value;
    }
}
