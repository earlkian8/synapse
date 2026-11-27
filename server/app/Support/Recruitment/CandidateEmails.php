<?php

namespace App\Support\Recruitment;

use App\Models\JobApplication;
use App\Models\Organization;
use App\Models\RecruitmentPipelineStage;
use App\Notifications\CandidateStageNotification;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Emails a candidate as their application moves through its pipeline
 * (ADR 0109): received, moved on, hired, turned down. The one place that decides
 * whether a move is worth an email, words it and sends it, so the board, the
 * candidate modal, interview booking, the hire bridge, the careers page and the
 * assistant all tell candidates the same things.
 *
 * A move emails the candidate only when every switch says so:
 *
 * - the candidate has an email address;
 * - the posting's `notify_applicants` is on;
 * - the stage they reached has `notify_applicant` on;
 * - whoever moved them didn't turn it off for this move (`notifyCandidate`);
 * - it is news: a step *back* between in-progress stages is a correction, not
 *   something to tell a candidate, and staying put is no move at all.
 *
 * The stage's own `applicant_message` replaces the standard wording, with the
 * {@see PLACEHOLDERS} filled in. Rejection reasons are never sent: they are
 * HR's notes on the record, written for colleagues.
 *
 * Delivery waits for the surrounding transaction to commit (a rolled-back hire
 * tells nobody anything) and a mail failure is reported, never thrown: the move
 * has happened, and an SMTP outage must not turn it into an error page.
 */
class CandidateEmails
{
    /** The moments a candidate hears about, by what the stage reached means. */
    public const RECEIVED = 'received';

    public const PROGRESS = 'progress';

    public const HIRED = 'hired';

    public const REJECTED = 'rejected';

    /** What HR may write in a stage's message, replaced as the email is sent. */
    public const PLACEHOLDERS = ['{first_name}', '{job_title}', '{company}', '{stage}'];

    /** The longest stage message HR may write. */
    public const MESSAGE_MAX = 2000;

    /**
     * The standard wording for each moment, used when the stage has none of its
     * own. Polite and final where it must be, and never a reason.
     *
     * @var array<string, string>
     */
    public const DEFAULT_MESSAGES = [
        self::RECEIVED => "Thank you for applying for the {job_title} role at {company}. We've received your application, and our team will review it carefully. We'll email you as it moves along.",
        self::PROGRESS => 'Good news: your application for {job_title} has moved on to the {stage} stage. Our team will be in touch about what happens next.',
        self::HIRED => "Congratulations! We're delighted to let you know you've been selected for the {job_title} role at {company}. Our team will contact you shortly about your next steps.",
        self::REJECTED => "Thank you for your interest in the {job_title} role and for the time you gave us. After careful consideration, we've decided not to move forward with your application. We wish you every success, and we'd be glad to see you apply for future openings.",
    ];

    private static bool $paused = false;

    /**
     * Run something that moves applications without emailing anybody — the
     * demo seeders, an import.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutSending(callable $callback): mixed
    {
        $was = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $was;
        }
    }

    /**
     * Email the candidate that their application reached its current stage,
     * when every switch says so. `$from` is the stage they left, or null for a
     * brand-new application.
     *
     * @return bool whether an email is on its way (now, or once the transaction commits)
     */
    public static function stageReached(JobApplication $application, ?RecruitmentPipelineStage $from = null, bool $notify = true): bool
    {
        $application->loadMissing(['applicant', 'jobPosting', 'pipelineStage']);

        if (self::skipReason($application, $application->pipelineStage, $from, $notify) !== null) {
            return false;
        }

        $applicant = $application->applicant;
        $stage = $application->pipelineStage;
        $moment = self::momentFor($stage, $from === null);
        $organization = Organization::query()->find($application->organization_id);

        $notification = self::compose($application, $stage, $moment, $organization);
        $address = [$applicant->email => $applicant->full_name];

        DB::afterCommit(function () use ($application, $notification, $address, $moment, $stage): void {
            try {
                Notification::route('mail', $address)->notifyNow($notification);
            } catch (Throwable $e) {
                report($e);

                return;
            }

            $application->candidateEmailed = true;

            ActivityLogger::log(
                event: 'notified',
                description: "Emailed {$application->applicant->full_name}: ".self::describe($moment, $stage),
                subject: $application->jobPosting,
                properties: ['email' => $moment, 'stage' => $stage->name],
                logName: 'recruitment',
                subjectLabel: $application->applicant->full_name,
            );
        });

        return true;
    }

    /**
     * Why reaching `$to` would *not* email this candidate, in words fit to show
     * a recruiter — or null when it would. The board, the candidate modal and the
     * assistant ask this before a move so they can say what will happen.
     */
    public static function skipReason(JobApplication $application, RecruitmentPipelineStage $to, ?RecruitmentPipelineStage $from = null, bool $notify = true): ?string
    {
        if (self::$paused) {
            return 'Candidate emails are paused.';
        }

        if (! $notify) {
            return 'You chose not to email the candidate.';
        }

        if (blank($application->applicant?->email)) {
            return 'There is no email address on file for this candidate.';
        }

        if (! ($application->jobPosting?->notify_applicants ?? true)) {
            return 'Candidate emails are off for this posting.';
        }

        if (! $to->notify_applicant) {
            return "The {$to->name} stage doesn't email candidates.";
        }

        if ($from !== null && $from->id === $to->id) {
            return 'The candidate is already at that stage.';
        }

        if ($from !== null && $from->kind === 'open' && $to->kind === 'open' && $to->position < $from->position) {
            return 'Moving a candidate back a stage is treated as a correction, so they are not emailed.';
        }

        return null;
    }

    /**
     * Which of the four emails reaching this stage sends.
     */
    public static function momentFor(RecruitmentPipelineStage $stage, bool $isNew = false): string
    {
        return match ($stage->kind) {
            'won' => self::HIRED,
            'lost' => self::REJECTED,
            default => $isNew ? self::RECEIVED : self::PROGRESS,
        };
    }

    /**
     * The words the candidate reads: the stage's own message, or the standard
     * one for the moment, with the placeholders filled in.
     */
    public static function message(?string $custom, string $moment, string $firstName, string $jobTitle, string $company, string $stage): string
    {
        $template = filled($custom) ? trim((string) $custom) : self::DEFAULT_MESSAGES[$moment];

        return strtr($template, [
            '{first_name}' => self::plain($firstName),
            '{job_title}' => $jobTitle,
            '{company}' => $company,
            '{stage}' => $stage,
        ]);
    }

    private static function compose(JobApplication $application, RecruitmentPipelineStage $stage, string $moment, ?Organization $organization): CandidateStageNotification
    {
        $posting = $application->jobPosting;
        $company = $organization?->name ?? config('app.name');
        $firstName = (string) ($application->applicant->first_name ?: 'there');

        $subject = match ($moment) {
            self::RECEIVED => "We received your application for {$posting->title}",
            self::HIRED => "Congratulations — {$posting->title} at {$company}",
            self::REJECTED => "An update on your application for {$posting->title}",
            default => "Your application for {$posting->title}: {$stage->name}",
        };

        return new CandidateStageNotification(
            subject: $subject,
            greeting: 'Hello '.self::plain(Str::limit($firstName, 60, '')).',',
            body: self::message($stage->applicant_message, $moment, $firstName, $posting->title, $company, $stage->name),
            company: $company,
            replyTo: $organization?->email,
            // Only an application confirmation links back, and only while the
            // role is still advertised.
            actionUrl: $moment === self::RECEIVED && $posting->status === 'open' && filled($organization?->slug)
                ? route('careers.show', ['organization' => $organization->slug, 'jobPosting' => $posting->hashid])
                : null,
        );
    }

    private static function describe(string $moment, RecruitmentPipelineStage $stage): string
    {
        return match ($moment) {
            self::RECEIVED => 'application received',
            self::HIRED => 'selected for the role',
            self::REJECTED => "not moving forward ({$stage->name})",
            default => "moved to {$stage->name}",
        };
    }

    /**
     * A candidate-supplied value (their name, typed on the public careers page)
     * goes into a Markdown email: escape what Markdown would read as a link or
     * formatting, so nobody can make the company's email carry their link.
     */
    private static function plain(string $value): string
    {
        return preg_replace('/([\\\\`*_{}\[\]()<>#+!|~])/', '\\\\$1', $value) ?? '';
    }
}
