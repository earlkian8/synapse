<?php

namespace App\Support\Reports\Exports;

use App\Support\Documents\DocumentRenderer;
use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * A report run as a printed register (ADR 0114), drawn with the documents'
 * renderer and styles ({@see DocumentRenderer}): the layout's title, and —
 * each as the layout chose — the company letterhead, what the filters cover,
 * the totals and charts, the table with or without row numbers, "Page 2 of 5"
 * on every page, and a prepared-by / noted-by block to sign.
 *
 * Paper and orientation are the layout's; an `auto` layout turns landscape
 * once its columns outgrow a portrait page.
 */
class PdfReportWriter
{
    /**
     * The most rows a PDF is drawn with: about fifty pages, and some ten
     * seconds to lay out. Past this a printout is the wrong tool; Excel and CSV
     * take any number.
     */
    public const ROW_LIMIT = 1000;

    /**
     * Rows per drawn table. The register is laid out as a run of fixed-width
     * tables that read as one: Dompdf's time grows much faster than a single
     * table's length: 2,000 rows in one table took close to a minute, in
     * tables of fifty under half that.
     */
    private const ROWS_PER_TABLE = 50;

    /** How many rows are measured to share out the column widths. */
    private const MEASURED_ROWS = 200;

    /** Donut slices, in the workspace's order (features/reports/components/report-charts.tsx). */
    private const PALETTE = ['#0ABFBF', '#6366F1', '#F59E0B', '#94A3B8', '#10B981', '#F43F5E', '#8B5CF6', '#0EA5E9'];

    public function __construct(private readonly DocumentRenderer $renderer) {}

    public function download(ReportExport $export, string $filename): Response
    {
        return response($this->render($export), 200, [
            'Content-Type' => ExportFormat::Pdf->mime(),
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $filename, Str::ascii($filename)),
        ]);
    }

    public function render(ReportExport $export): string
    {
        $pdf = $export->layout->pdf;
        $wantsCompany = $pdf['letterhead'] || $pdf['signature'];

        $html = view('documents.report', [
            'export' => $export,
            'pdf' => $pdf,
            'company' => $wantsCompany ? $this->renderer->letterhead() : null,
            'charts' => $pdf['charts'] ? $this->charts($export->charts) : [],
            'widths' => $this->widths($export),
            'chunks' => $export->rows->chunk(self::ROWS_PER_TABLE),
        ])->render();

        return $this->renderer->pdf(
            $html,
            (string) $pdf['paper'],
            $export->layout->orientation(),
            $pdf['page_numbers'] ? fn (Dompdf $dompdf) => $this->stampPages($dompdf, $export) : null,
        );
    }

    /**
     * The charts as the page draws them: each point with its share of the bar
     * track — of the largest bar, or of the whole for a donut, which prints as
     * a proportion bar with a percentage.
     *
     * @param  list<array<string, mixed>>  $charts
     * @return list<array{title: string, donut: bool, points: list<array{label: string, value: int|float, width: float, share: string, color: string}>}>
     */
    private function charts(array $charts): array
    {
        $drawn = [];

        foreach ($charts as $chart) {
            $donut = $chart['type'] === 'donut';
            $points = $donut ? ($chart['segments'] ?? []) : ($chart['bars'] ?? []);

            if ($points === []) {
                continue;
            }

            $values = array_map(fn (array $point): float => max(0.0, (float) $point['value']), $points);
            $scale = $donut ? array_sum($values) : max($values);

            $drawn[] = [
                'title' => (string) $chart['title'],
                'donut' => $donut,
                'points' => array_map(fn (array $point, int $index): array => [
                    'label' => (string) $point['label'],
                    'value' => $point['value'],
                    'width' => $scale > 0 ? round(max(0.0, (float) $point['value']) / $scale * 100, 2) : 0.0,
                    'share' => $scale > 0 ? round(max(0.0, (float) $point['value']) / $scale * 100).'%' : '0%',
                    'color' => $donut ? self::PALETTE[$index % count(self::PALETTE)] : self::PALETTE[0],
                ], $points, array_keys($points)),
            ];
        }

        return $drawn;
    }

    /**
     * Each column's share of the page width, from the longest of its heading
     * and its first rows — so the fixed-width tables of a register line up, and
     * a name column gets more room than a status.
     *
     * @return list<float> Percentages, in column order.
     */
    private function widths(ReportExport $export): array
    {
        $sample = $export->rows->take(self::MEASURED_ROWS);

        $weights = array_map(function (array $column) use ($sample): int {
            $longest = $sample->max(fn (array $row): int => mb_strlen((string) ($row[$column['key']] ?? ''))) ?? 0;

            return min(36, max(5, $longest, (int) ceil(mb_strlen((string) $column['label']) * 0.8)));
        }, $export->columns);

        $total = max(1, array_sum($weights));

        return array_map(fn (int $weight): float => round($weight / $total * 100, 2), $weights);
    }

    /** The footer every page carries: what it is on the left, "Page 2 of 5" on the right. */
    private function stampPages(Dompdf $dompdf, ReportExport $export): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = $metrics->getFont('DejaVu Sans');
        $ink = [0.42, 0.48, 0.58];
        $size = 7;
        $y = $canvas->get_height() - 30;
        $margin = 34;

        $canvas->page_text($margin, $y, Str::limit($export->title, 70).'  |  '.$export->provenance(), $font, $size, $ink);

        $widest = $metrics->getTextWidth('Page 000 of 000', $font, $size);
        $canvas->page_text($canvas->get_width() - $margin - $widest, $y, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, $size, $ink);
    }
}
