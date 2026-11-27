# Candidates are emailed as they move through the pipeline

Applicants now get an email when their application is received, moves to another
stage, is turned down or ends in a hire. HR can switch it off for a stage, a posting
or a single move, and can rewrite any stage's email in its own words (ADR 0109).

## Highlights

- **Four emails, picked by what the stage means:** received, moved on, selected, not
  moving forward. Each comes from the company (its name as sender, replies to its
  contact address). The rejection reason is never sent.
- **Every path is covered:** board menu, card *Advance*, candidate modal, interview
  booking, hire, the careers page, *Add candidate* and the assistant.
- **Three off switches:** per stage (Company Setup → Recruitment Pipelines), per
  posting (*Email candidates as they move*), and per move (a checkbox wherever a
  candidate is moved, hired, rejected or added).
- **A stage's own words,** with `{first_name}`, `{job_title}`, `{company}` and `{stage}`.
  The standard text shows as the placeholder.
- **No emails for corrections:** a step back between in-progress stages sends nothing.
- **Safe to leave on:** sent only after the move commits. A mail outage never undoes the
  move. Every sent email is in the activity log.

## Backend

- Migration `2026_11_27_000000_add_candidate_emails`:
  `recruitment_pipeline_stages.notify_applicant` / `applicant_message`,
  `job_postings.notify_applicants`. A pipeline's second and later lost stages start
  quiet.
- `App\Support\Recruitment\CandidateEmails` decides, words and sends.
  `App\Notifications\CandidateStageNotification` is the mail itself.
- `JobApplication`: an `updated` hook on stage changes, a per-move `notifyCandidate`
  flag (`withCandidateNotice()`), and `moveTo()` / `rejectWith()` take
  `$notifyCandidate`. `ApplicantHirer::hire()` and `InterviewScheduler::book()` take it
  too.
- `notify_candidate` on the stage, reject, hire, interview and add-candidate endpoints.
  When a candidate was emailed, the toasts say so.
- `RecruitmentPipeline::syncStages()` keeps a stage's email settings when the caller
  doesn't send them. A new later lost stage starts quiet.
- Assistant: `notify_candidate` on `add_application`, `move_application`,
  `advance_application`, `reject_application`, `hire_applicant` and
  `schedule_interview`. Results report "Emailed …". Placing a new candidate straight
  at a later stage sends one email, about that stage.
- `RecruitmentSeeder`: the Operations pipeline's *Trial Shift* has its own text, and
  *Withdrew* stays quiet.

## Frontend

- Pipeline editor: each stage gets an *Emails the candidate* switch and *Write your own*
  (a message editor with placeholder chips and a counter). Pipeline cards mark stages
  that stay quiet or have their own text.
- Posting form: *Email candidates as they move*.
- Pipeline screen: *Move to…* marks the stages that send an email and has an *Email the
  candidate* switch. *Advance* shows an envelope when it will email. Hire and Reject
  confirmations offer *Email the candidate*. The candidate modal has a per-candidate
  switch that also covers interview booking. *Add candidate* has a checkbox.
- Activity log: a `notified` event style.

## Notes

- Tests: `tests/Feature/Recruitment/CandidateEmailsTest.php` (25 tests).
- The email uses the app's shared mail layout, so its header and footer still say
  SYNAPSE. The sender name and sign-off are the company's.
- Interview invitations with time and place are still not emailed to candidates.
