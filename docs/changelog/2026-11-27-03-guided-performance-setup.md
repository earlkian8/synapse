# Performance reviews set up in one guided window, without leaving the page

Setting up appraisals meant switching between Company Setup and Performance
Management, and starting from a blank editor. A guided setup now covers rating
scales → criteria → frameworks → review cycles → launch. It opens from either
page, offers ready-made choices in a click, and hosts the full editors in place.
The Company Setup screen is laid out as the same four steps (ADR 0110).

## Highlights

- **Setup on Performance Management:** a *Setup* button, a banner while a framework or
  an open cycle is missing, and empty-cycle actions that open the guide in place. The
  last step launches the cycle there.
- **Ready-made at any time:** rating scales (drawn as the evaluator sees them),
  criteria (tick several and add them together, each bringing its scale), and whole
  frameworks (see every question, then rename and add). Before this, they were only
  offered during first-time company setup.
- **Your own, in place:** the scale, criterion, framework and cycle editors open inside
  the guide instead of as a second dialog, and *Back* returns to the step.
- **Cycles in two clicks:** the current quarter, half-year and year come already dated
  and open when saved. A draft cycle has *Open it*.
- **Company Setup → Performance framework, redesigned:** the four parts appear in
  dependency order as a bar of steps that also works as the tabs. Each step shows
  whether it is ready. The screen opens on the first unfinished part. Scales are drawn,
  sections are one proportional bar, and each part has *Add ready-made*.

## Backend

- `App\Support\Performance\PerformanceLibrary`: one reading of the ready-made scales,
  criteria and frameworks, each marked `installed` by name. The company setup wizard
  now reads its blueprints from it.
- `POST /setup/kpi/library/scales | criteria | frameworks` (`setup.kpi.manage`):
  `PerformanceLibraryController`, `PerformanceLibraryRequest`, and
  `PerformanceFrameworkWorkflow::installScales()` / `installCriteria()` /
  `installFramework()`, which are logged. `SetupInstaller::scales()` / `criteria()`.
- `PerformanceFrameworkScreen` carries `library`.
- `/performance`: an optional `setup` prop (null without `setup.kpi.view`), and
  `can.viewSetup` / `can.manageSetup`.

## Frontend

- `features/kpi-config/components/guided-setup/`: `SetupGuideModal`, the four step
  panels, `LaunchStep`, `ScalePreview`, `SectionBar` and shared parts.
- `setup-steps.ts` (steps, progress, suggested cycles) and `use-setup-guide.ts`
  (loads the optional prop and keeps the last copy while it reloads).
- The editors export `RatingScaleForm`, `CriterionForm`, `FrameworkForm` and
  `PeriodForm` (with `initial` and `onCancel`).
- `KpiManager`: the step bar, `onGuide`, *Open it*, and drawn scales.
  `pages/setup/kpi.tsx` has *Guided setup*.
- `pages/performance/index.tsx`: Setup, the banner, guide-driven empty states, and a
  launch form that re-reads its options on each open.
- Modal size `3xl` (`max-w-6xl`).
- Help articles: *Performance framework* and *Performance appraisals*.

## Notes

- Tests: `tests/Feature/Performance/PerformanceSetupGuideTest.php` (11).
- The company setup wizard's performance step keeps its own flow, and its framework
  list now shows the same step bar.
