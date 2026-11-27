<?php

namespace App\Http\Controllers\Recruitment;

use App\Http\Controllers\Controller;
use App\Http\Requests\Recruitment\StoreInterviewRequest;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\RecruitmentPipelineStage;
use App\Support\ActivityLogger;
use App\Support\Recruitment\Interviewers;
use App\Support\Recruitment\InterviewScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class InterviewController extends Controller
{
    /**
     * Schedule an interview for an application. Advances the application to the
     * chosen stage (or the pipeline's next open stage, by default).
     */
    public function store(StoreInterviewRequest $request, JobApplication $application): RedirectResponse
    {
        $data = $request->validated();
        $targetStage = isset($data['stage_id']) ? RecruitmentPipelineStage::find($data['stage_id']) : null;

        InterviewScheduler::book(
            $application,
            Arr::except($data, ['stage_id', 'notify_candidate']),
            $targetStage,
            $request->boolean('notify_candidate', true),
        );

        ActivityLogger::log(
            event: 'created',
            description: "Scheduled an interview for {$application->applicant->full_name}",
            subject: $application->jobPosting,
            logName: 'recruitment',
            subjectLabel: $application->applicant->full_name,
        );

        $emailed = $application->candidateEmailed ? ' We emailed the candidate about their next stage.' : '';

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Interview scheduled.'.$emailed]);

        return back();
    }

    /**
     * Record an interview's outcome (and optionally its feedback) — HR for any
     * interview, an interviewer for their own (ADR 0091).
     */
    public function update(Request $request, Interview $interview): RedirectResponse
    {
        abort_unless(Interviewers::mayRecord($request->user(), $interview), 403);

        $validated = $request->validate([
            'result' => ['required', Rule::in(InterviewScheduler::RESULTS)],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        $interview->update($validated);

        $interview->loadMissing('application.applicant', 'application.jobPosting');

        ActivityLogger::log(
            event: 'updated',
            description: 'Recorded the interview with '.$interview->application->applicant->full_name.' as '.$interview->result,
            subject: $interview->application->jobPosting,
            logName: 'recruitment',
            subjectLabel: $interview->application->applicant->full_name,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Interview updated.']);

        return back();
    }

    /**
     * Remove a scheduled interview.
     */
    public function destroy(Interview $interview): RedirectResponse
    {
        $interview->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Interview removed.']);

        return back();
    }
}
