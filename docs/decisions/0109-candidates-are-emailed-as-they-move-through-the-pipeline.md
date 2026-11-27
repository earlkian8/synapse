# 0109 — Candidates are emailed as they move through the pipeline

- **Status:** Accepted
- **Date:** 2026-11-27
- **Related:** [0029 — Configurable recruitment pipelines](./0029-configurable-recruitment-pipelines.md)
  (stages are data, read by `kind` and `position`);
  [0006 — Recruitment ATS and the hire bridge](./0006-recruitment-ats-and-hire-bridge.md);
  module doc: [Recruitment](../modules/recruitment.md#candidate-emails).

## Context

A candidate who applied heard nothing until somebody wrote to them by hand. Stage
moves, rejections and hires were recorded, and HR got in-app notices, but the person
the move was about was never told. Every ATS is expected to send these emails, and
leaving them to memory meant most candidates were never told they had been turned down.

Two things shaped the design:

- **Moves happen in many places.** The board's menu, the card's *Advance*, the
  candidate modal's stepper and recommendation, booking an interview (which moves the
  candidate forward), the hire bridge, the public careers page, and nine assistant
  tools. An email wired into one controller would miss the rest.
- **HR must be able to keep quiet.** A company may not want an email at some stages
  (an internal "Supervisor sign-off"), on some postings (a confidential search), or
  for one move (fixing a misclick, a candidate already called). Without a way to turn
  it off, nobody would trust it on.

## Decision

**Every stage change can email the candidate, and HR can switch it off at three
levels.**

- **One decision point:** `App\Support\Recruitment\CandidateEmails` decides whether to
  send, writes the words and sends the email. `JobApplication`'s `updated` hook calls it
  for every change of `recruitment_pipeline_stage_id`, so every path is covered,
  including future ones. A *new* application is announced explicitly by the three
  places that take one in (careers page, recruiter's *Add candidate*, assistant). This
  way, factories and the demo seeder never send mail.
- **Four emails, chosen by what the stage means, not its name:** the first open stage
  on a new application sends *received*; another open stage sends *moved on*; `won`
  sends *selected*; `lost` sends *not moving forward*.
- **Three switches, all on by default:**
  1. **Stage:** `recruitment_pipeline_stages.notify_applicant`, set per stage in
     Company Setup → Recruitment Pipelines.
  2. **Posting:** `job_postings.notify_applicants`, in the posting form.
  3. **Move:** a `notify_candidate` flag on every move endpoint and assistant tool, as a
     checkbox in the UI (the *Move to…* submenu, the Hire/Reject confirmations, the
     candidate modal's switch, *Add candidate*).

  The email also needs an address on the application. **A step back** between
  in-progress stages is not emailed, because it is a correction. Reinstating a rejected
  candidate is emailed.
- **The stage can speak in its own words.** `applicant_message` (up to 2,000
  characters) replaces the standard text, with `{first_name}`, `{job_title}`,
  `{company}` and `{stage}` filled in. The editor shows the standard text as the
  placeholder, so HR always sees what will be sent.
- **The rejection reason is never sent.** It is HR's note for colleagues. The reject
  field now says so.
- **The email comes from the company.** The sender's display name is the
  organisation's, and replies go to its contact email when one is set. The address
  itself stays the platform's `MAIL_FROM`, so SPF/DKIM still pass.
- **Delivery cannot break a move.** Sending waits for the surrounding transaction to
  commit, so a hire that rolls back tells nobody. It runs inline, like every other
  mail in the app (no queue worker). A mail failure is `report()`ed and swallowed:
  the move stands, and the toast just doesn't say "emailed". A successful send is
  logged (`event: notified`), so the record shows the candidate was told.
- **A later lost stage starts quiet.** The standard rejection text is wrong for
  "Withdrawn". The migration switches off every lost stage after a pipeline's first
  one, and a new later lost stage created without a setting starts off.

## Consequences

- Candidates hear about every real step without anyone remembering to write.
- Moves take a little longer when an email is sent (one SMTP round trip), which is the
  trade-off the app already made for notifications.
- A candidate's name, typed on the public careers page, ends up in an email the company
  sends. Markdown in it is escaped, so it cannot turn the company's email into a
  carrier for somebody else's link.
- Interview invitations (time, place, join link) are still not emailed to the
  candidate. Booking only sends the stage email. That would be a separate feature.
