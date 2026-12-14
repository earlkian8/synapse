<?php

namespace App\Http\Controllers\CheckIns;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckIns\CheckInSettingsRequest;
use App\Support\ActivityLogger;
use App\Support\CheckIns\CheckInPeriod;
use App\Support\CheckIns\CheckInQuestions;
use App\Support\CheckIns\CheckInResults;
use App\Support\CheckIns\CheckInRhythm;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Team results (ADR 0102), `check-ins.view`: how the company and each department
 * felt over a window — a day, a week, a month or a quarter, never shorter than the
 * company's rhythm (ADR 0120) — and the trend before it; for groups of five people
 * or more only ({@see CheckInResults}). The settings — whether check-ins run, how
 * often, and whether they carry the quarterly questions (ADR 0115) — need
 * `check-ins.manage`.
 */
class CheckInResultsController extends Controller
{
    public function index(Request $request, CheckInResults $results): Response
    {
        $organization = app(Tenancy::class)->organization();
        $rhythm = CheckInPeriod::rhythm();
        $windows = CheckInRhythm::windowsFor($rhythm);
        $window = in_array($request->query('window'), $windows, true) ? (string) $request->query('window') : CheckInRhythm::defaultWindow($rhythm);
        $current = CheckInRhythm::startOf($window, CheckInPeriod::today());
        $period = CheckInPeriod::parse($request->query('period'), $window);
        $period = $period !== null && $period->lte($current) ? $period : $current;

        return Inertia::render('check-ins/results', [
            'results' => $results->period($period, $window),
            'trend' => $results->trend($current, $window),
            'window' => $window,
            'windows' => array_map(fn (string $w): array => ['value' => $w, 'label' => CheckInRhythm::unit($w)], $windows),
            'periods' => array_map(fn (CarbonImmutable $p): array => [
                'value' => $p->toDateString(),
                'label' => CheckInRhythm::label($window, $p),
            ], CheckInRhythm::recent($window, CheckInPeriod::today())),
            'questions' => CheckInQuestions::all($rhythm),
            'min_group' => CheckInResults::MIN_GROUP,
            'enabled' => (bool) $organization?->check_ins_enabled,
            'pulse_enabled' => (bool) $organization?->check_in_pulse_enabled,
            'rhythm' => $rhythm,
            'rhythms' => CheckInRhythm::options(),
            'can' => ['manage' => $request->user()->can('check-ins.manage')],
        ]);
    }

    public function settings(CheckInSettingsRequest $request): RedirectResponse
    {
        $organization = app(Tenancy::class)->organization();
        $organization->fill($request->validated());
        $changed = array_keys($organization->getDirty());
        $organization->save();

        if ($changed === []) {
            return back();
        }

        $names = ['check_ins_enabled' => 'check-ins', 'check_in_pulse_enabled' => 'the quarterly questions'];
        $toast = '';

        foreach ($changed as $column) {
            if ($column === 'check_in_rhythm') {
                $rhythm = CheckInRhythm::of($organization->check_in_rhythm);
                $description = 'Set check-ins to '.$this->often($rhythm);
                $toast = 'Check-ins are now '.$this->often($rhythm).'. '.($rhythm === CheckInRhythm::DAILY
                    ? 'Each person’s opens on their working days.'
                    : 'The check-in for '.CheckInPeriod::label().' is open.');
            } else {
                $description = 'Turned '.$names[$column].' '.($organization->{$column} ? 'on' : 'off');
                $toast = ucfirst($names[$column]).' turned '.($organization->{$column} ? 'on.' : 'off.');
            }

            ActivityLogger::log(
                event: 'updated',
                description: $description,
                subject: $organization,
                logName: 'check-ins',
                subjectLabel: $organization->name,
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $toast]);

        return back();
    }

    /** "daily", "weekly", "every two weeks", "monthly", "quarterly". */
    private function often(string $rhythm): string
    {
        return $rhythm === CheckInRhythm::FORTNIGHTLY ? 'every two weeks' : CheckInRhythm::adjective($rhythm);
    }
}
