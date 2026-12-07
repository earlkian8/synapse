<?php

namespace App\Http\Controllers\Report;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\DefaultReportLayoutRequest;
use App\Http\Requests\Report\ReportLayoutRequest;
use App\Models\ReportLayout;
use App\Support\Reports\Layouts\ReportLayouts;
use App\Support\Reports\Report;
use App\Support\Reports\ReportRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Saves, shares, removes and chooses the default report layouts (ADR 0114).
 *
 * Each action re-authorises the report itself, then the layout: it must be a
 * layout of that report, and changing or removing it takes being its keeper or,
 * for a shared one, `reports.share-layouts`. Back on the workspace the person
 * keeps their filters; saving switches to the saved layout.
 */
class ReportLayoutController extends Controller
{
    public function __construct(
        private readonly ReportRegistry $registry,
        private readonly ReportLayouts $layouts,
    ) {}

    public function store(ReportLayoutRequest $request, string $report): RedirectResponse
    {
        $instance = $this->registry->authorizedFor($request->user(), $report);

        $layout = $this->layouts->create(
            $request->user(),
            $instance,
            (string) $request->validated('name'),
            $request->boolean('shared'),
            (array) $request->validated('settings'),
            $request->boolean('make_default'),
        );

        return $this->backToWorkspace($instance, ['layout' => $layout->hashid], $layout->shared
            ? "Saved “{$layout->name}” and shared it with the company."
            : "Saved “{$layout->name}”.");
    }

    public function update(ReportLayoutRequest $request, string $report, ReportLayout $layout): RedirectResponse
    {
        $instance = $this->authorizeLayout($request, $report, $layout);

        $this->layouts->update($layout, $instance, $request->safe()->only(['name', 'shared', 'settings']));

        return $this->backToWorkspace($instance, ['layout' => $layout->hashid], "Saved “{$layout->name}”.");
    }

    public function destroy(Request $request, string $report, ReportLayout $layout): RedirectResponse
    {
        $instance = $this->authorizeLayout($request, $report, $layout);
        $name = $layout->name;

        $this->layouts->delete($layout, $instance);

        return $this->backToWorkspace($instance, ['layout' => null], "Removed “{$name}”.");
    }

    public function default(DefaultReportLayoutRequest $request, string $report): RedirectResponse
    {
        $instance = $this->registry->authorizedFor($request->user(), $report);
        $hashid = $request->validated('layout');

        $layout = filled($hashid) ? $this->layouts->find($request->user(), $instance, (string) $hashid) : null;

        abort_if(filled($hashid) && $layout === null, 404);

        $this->layouts->setDefault($request->user(), $instance, $layout);

        Inertia::flash('toast', ['type' => 'success', 'message' => $layout
            ? "{$instance->name()} now opens on “{$layout->name}”."
            : "{$instance->name()} now opens on the standard layout."]);

        return back();
    }

    /** The report, once the layout is one of its own and the user may change it. */
    private function authorizeLayout(Request $request, string $report, ReportLayout $layout): Report
    {
        $instance = $this->registry->authorizedFor($request->user(), $report);

        abort_unless($layout->report_key === $instance->key(), 404);
        abort_unless($layout->isEditableBy($request->user()), 403);

        return $instance;
    }

    /**
     * Back to the workspace on the same report and filters, with the layout
     * switched as given. A layout being tried out (`view`) is dropped: it was
     * just saved, or the layout it changed is gone.
     *
     * @param  array<string, string|null>  $patch
     */
    private function backToWorkspace(Report $report, array $patch, string $message): RedirectResponse
    {
        $previous = url()->previous();
        $query = [];

        if (strtok($previous, '?') === route('reports.index')) {
            parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        }

        unset($query['view']);

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('reports.index', array_filter(
            [...$query, 'report' => $report->key(), ...$patch],
            fn (mixed $value): bool => $value !== null && $value !== '',
        ));
    }
}
