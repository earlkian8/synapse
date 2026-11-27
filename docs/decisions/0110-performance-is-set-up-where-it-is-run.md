# 0110 — Performance is set up where it is run, with a guided setup

- **Status:** Accepted
- **Date:** 2026-11-27
- **Related:** [0028 — Appraisal frameworks and tenant rating models](./0028-appraisal-frameworks-and-tenant-rating-models.md)
  (the four concepts); [0055 — The framework in the assistant](./0055-assistant-locations-leave-and-award-types-and-performance-framework.md)
  (`PerformanceFrameworkWorkflow`); module doc: [Performance](../modules/performance.md#guided-setup).

## Context

To appraise anybody, HR needs four things: a rating scale, criteria, a framework that
puts them together, and an open review cycle. All four lived on Company Setup →
Performance framework. The work itself lives on Workforce → Performance Management.
A first-time setup meant going back and forth between them: the empty cycle said
"Set up a framework", that link left the page, and HR then had to find the way back
to launch.

The setup screen also showed the four parts as plain tabs with Frameworks first, the
part that depends on the other three. Nothing said which parts were done. The
ready-made frameworks, scales and criteria existed, but only inside the one-time
company setup wizard. Once that wizard was finished, they could not be reached again.

## Decision

**One guided setup, opened from both places, built on the existing editors.**

- **`SetupGuideModal`** (`features/kpi-config/components/guided-setup/`) has a rail
  with five steps: *Rating scales → Criteria → Frameworks → Review cycles → Start
  reviewing*. Each step shows **what the company has**, **what it can take
  ready-made** in a click, and **its own** in the full editor. The editor is shown
  inside the panel instead of as a second dialog. The rail shows which steps are done,
  and steps can be taken in any order. The guide opens on the first unfinished step
  and stays on the step HR is working in.
- **Opened from Performance Management** (a *Setup* button, a banner while a framework
  or an open cycle is missing, and the empty-cycle action) and from **Company Setup**
  (*Guided setup*, and *Add ready-made* on each part). The last step launches the cycle
  in place on Performance Management, or links there from Company Setup.
- **The editors are shared, not copied.** The scale, criterion, framework and cycle
  modals now export their forms (`RatingScaleForm`, `CriterionForm`, `FrameworkForm`,
  `PeriodForm`). The guide hosts the same forms, so both places validate and save the
  same way.
- **The starter library is shared.** `App\Support\Performance\PerformanceLibrary` is
  the one reading of the ready-made scales (`RatingScales::library()`), criteria and
  frameworks (`SetupBlueprints`). It marks what the company already has by name. The
  company setup wizard now reads its blueprints from it too. Three endpoints take from
  it, each going through `PerformanceFrameworkWorkflow` (and so logged):
  `POST /setup/kpi/library/{scales,criteria,frameworks}` (`setup.kpi.manage`). They
  answer `back()`, so the calling page reloads in place. Inertia v3 keeps the page's
  state on a POST, so the guide stays open on its step.
- **Performance Management loads the setup only when it is needed.** Its `setup` prop
  is `Inertia::optional()`, the same data as `PerformanceFrameworkScreen`. It is fetched
  when the guide opens and again after each change (a save redirects to a full page,
  which leaves optional props out). `useSetupGuide` keeps showing the last copy in the
  meantime. The `setup` prop is null without `setup.kpi.view`. `can.viewSetup` and
  `can.manageSetup` decide what the page offers.
- **The Company Setup screen is laid out as steps.** The four parts are shown in
  dependency order, as a bar of steps that also works as the tabs. Each step shows
  whether it is ready and what question it answers. Scales are drawn
  (`ScalePreview`), framework sections are one proportional bar, and a draft cycle has
  *Open it*.
- **Cycles are suggested.** The current quarter, half-year and year come already dated
  and open on save.

## Consequences

- HR can set up, launch and run appraisals without leaving Performance Management.
- A company can take ready-made scales, criteria and frameworks at any time, not only
  during first-time setup.
- Opening the guide costs one partial reload, and each change in the guide costs a
  second one.
- Read-only users (`setup.kpi.view` without `.manage`) see the guide without the
  ready-made choices or editors.
