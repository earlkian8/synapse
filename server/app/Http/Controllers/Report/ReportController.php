<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\ExportReportRequest;
use App\Support\Reports\Exports\PdfReportWriter;
use App\Support\Reports\Exports\ReportExporter;
use App\Support\Reports\Layouts\ReportLayouts;
use App\Support\Reports\MlSignals;
use App\Support\Reports\Report;
use App\Support\Reports\ReportInsights;
use App\Support\Reports\ReportParameters;
use App\Support\Reports\ReportRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/**
 * Drives the Reports analytics workspace: one page that lists every report the user
 * may run and renders the selected one inline — its decision-making charts, ML
 * signals, totals and table. The same report+filters resolution backs three surfaces
 * so they can never drift: the inline view, the file exports, and the on-demand LLM
 * insights (which re-run server-side, never trusting the client's numbers).
 *
 * The view and the exports also share the run's **layout** (ADR 0114) — its
 * columns, headings and sort, read from the same `layout` / `view` query — so a
 * downloaded PDF, workbook or CSV is the table that was on screen.
 */
class ReportController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly MlSignals $signals,
        private readonly ReportInsights $insights,
        private readonly ReportParameters $parameters,
        private readonly ReportLayouts $layouts,
    ) {}

    /** The workspace: the report catalogue plus the active report rendered inline. */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $available = $this->registry->forUser($user);

        $list = $available
            ->map(fn (Report $report): array => [
                'key' => $report->key(),
                'name' => $report->name(),
                'description' => $report->description(),
                'group' => $report->group(),
            ])
            ->values();

        if ($available->isEmpty()) {
            return Inertia::render('reports/index', ['reports' => [], 'active' => null]);
        }

        // The chosen report (?report=) when accessible, else the first one.
        $requested = $request->query('report');
        $report = ($requested ? $available->first(fn (Report $r): bool => $r->key() === $requested) : null)
            ?? $available->first();

        return Inertia::render('reports/index', [
            'reports' => $list,
            'active' => $this->run($request, $report),
        ]);
    }

    /** Generate (on demand) the LLM decision-support narrative for a report run. */
    public function insights(Request $request, string $report): JsonResponse
    {
        $instance = $this->resolve($request, $report);
        $params = $this->normalize($request, $instance);

        $rows = $instance->rows($params);

        return response()->json([
            'insights' => $this->insights->generate(
                $instance,
                $rows,
                $instance->summary($rows, $params),
                $instance->charts($rows, $params),
                $this->signals->forGroup($instance->group()),
                $params,
            ),
        ]);
    }

    /** Download the full (unpaginated) result set as a PDF, Excel or CSV file, as laid out. */
    public function export(ExportReportRequest $request, string $report, ReportExporter $exporter): FileResponse
    {
        $instance = $this->resolve($request, $report);
        $params = $this->normalize($request, $instance);
        $layout = $this->layouts->resolve($request->user(), $instance, $request->query())['settings'];

        return $exporter->download($request->exportFormat(), $instance, $params, $layout, $request->user());
    }

    /**
     * Run a report for the current request and assemble its full inline payload —
     * charts and signals over the whole set, a paginated slice for the table.
     *
     * @return array<string, mixed>
     */
    private function run(Request $request, Report $report): array
    {
        $params = $this->normalize($request, $report);
        $resolved = $this->layouts->resolve($request->user(), $report, $request->query());
        $layout = $resolved['settings'];

        // Totals and charts from every row; the table as the layout arranges them.
        $rows = $report->rows($params);
        $summary = $report->summary($rows, $params);
        $charts = $report->charts($rows, $params);
        $signals = $this->signals->forGroup($report->group());
        $arranged = $layout->arrange($report, $rows);

        $perPage = $this->perPage($request);
        $total = $arranged->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);

        $slice = $arranged->forPage($page, $perPage)->values();
        $from = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
        $to = $total === 0 ? 0 : $from + $slice->count() - 1;

        return [
            'key' => $report->key(),
            'name' => $report->name(),
            'description' => $report->description(),
            'group' => $report->group(),
            'filters' => $report->filters(),
            'columns' => $layout->columns($report),
            'available_columns' => $report->columns(),
            ...$this->layouts->present($request->user(), $report, $resolved),
            'pdf_row_limit' => PdfReportWriter::ROW_LIMIT,
            'applied' => $params,
            'rows' => $slice,
            'summary' => $summary,
            'charts' => $charts,
            'signals' => $signals,
            'ai_enabled' => $this->insights->enabled(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'from' => $from,
                'to' => $to,
                'total' => $total,
            ],
        ];
    }

    /** Resolve a report by slug, enforcing existence and the report's own permission. */
    private function resolve(Request $request, string $key): Report
    {
        return $this->registry->authorizedFor($request->user(), $key);
    }

    private function perPage(Request $request): int
    {
        $perPage = (int) $request->query('per_page', 25);

        return in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25;
    }

    /**
     * Turn the raw query string into the report's declared, validated filter params.
     *
     * @return array<string, mixed>
     */
    private function normalize(Request $request, Report $report): array
    {
        // A stale or hand-edited URL still opens: what cannot be used falls back
        // to the filter's default. The assistant, which must not, reads the
        // problems this ignores.
        [$params] = $this->parameters->resolve($report, $request->query());

        return $params;
    }
}
