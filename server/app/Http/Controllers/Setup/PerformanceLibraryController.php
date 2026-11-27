<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\PerformanceLibraryRequest;
use App\Support\Setup\PerformanceFrameworkException;
use App\Support\Setup\PerformanceFrameworkWorkflow;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * The performance starter library (ADR 0110): take ready-made rating scales,
 * criteria or a whole appraisal framework instead of writing them. Used by the
 * guided setup on Performance Management and on Company Setup, so it answers
 * `back()` to whichever page asked.
 *
 * Thin controller: every write is {@see PerformanceFrameworkWorkflow}, logged
 * like any other change to the framework.
 */
class PerformanceLibraryController extends Controller
{
    public function __construct(private readonly PerformanceFrameworkWorkflow $workflow) {}

    public function scales(PerformanceLibraryRequest $request): RedirectResponse
    {
        $added = count($this->workflow->installScales($request->validated('names')));

        return $added === 0
            ? $this->respond('You already have those rating scales.', 'info')
            : $this->respond($added === 1 ? 'Rating scale added.' : "{$added} rating scales added.");
    }

    public function criteria(PerformanceLibraryRequest $request): RedirectResponse
    {
        $added = count($this->workflow->installCriteria($request->validated('keys')));

        return $added === 0
            ? $this->respond('You already have those criteria.', 'info')
            : $this->respond($added === 1 ? 'Criterion added.' : "{$added} criteria added.");
    }

    public function framework(PerformanceLibraryRequest $request): RedirectResponse
    {
        try {
            $template = $this->workflow->installFramework($request->validated('blueprint'), $request->validated('name'));
        } catch (PerformanceFrameworkException $e) {
            return $this->respond($e->getMessage(), 'warning');
        }

        return $this->respond("\"{$template->name}\" is ready to review against.");
    }

    private function respond(string $message, string $type = 'success'): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return back();
    }
}
