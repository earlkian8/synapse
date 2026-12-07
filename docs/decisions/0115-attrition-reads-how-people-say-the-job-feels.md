# 0115 — The attrition model reads how people say the job feels, asked once a quarter in the check-in

- **Status:** Accepted
- **Date:** 2026-12-08
- **Supersedes:** the model (not the design) of
  [0043 — Attrition risk trained on the attrition surveys](./0043-attrition-risk-trained-on-the-attrition-surveys.md)
  and the input list of
  [0101 — The attrition model reads withdrawal](./0101-the-attrition-model-reads-withdrawal.md)
- **Related:** [0102 — Confidential mood check-ins, and what only your records hold](./0102-confidential-mood-check-ins-and-what-only-your-records-hold.md)
  (the check-in this extends; its monthly answers stay confidential);
  [0098 — The predictive screens say why](./0098-the-predictive-screens-say-why.md);
  [0099 — Each breakdown is a decision brief](./0099-each-breakdown-is-a-decision-brief.md);
  module docs: [Attrition Risk](../modules/attrition-risk.md),
  [Check-ins](../modules/check-ins.md#the-quarterly-questions).

## Context

The attrition model learned from about 200 answers to our own survey. It read
employment type, tenure, pay, the promotion history and attendance. Three problems:

- **The panel asked for emotional factors.** Ours were only inferred from the
  record: withdrawal from absences and lateness, career stagnation from the
  promotion history. Nothing came from the person.
- **Too little data.** With 199 responses and 55 resignations, the model reached
  ROC-AUC 0.68 in nested cross-validation, and the survey's two exports did not rank
  each other well.
- **Pay does not travel.** A model that reads pay in one currency, at one market's
  levels, can't score another company's people.

The Saudi Employee Attrition survey has 1,191 responses from seven sectors (1,190
after one duplicate; 514 left). It asked how the job *feels*: job security,
work–life balance, exhaustion, physical stress, commitment, whether promotion was
deserved, the work environment, and whether training helped. None of these is in an
ERP record. They have to be asked, and the ERP already asks how people feel every
month, in the check-in.

## Decision

**The attrition model reads two facts from the record and eight answers the person
gives once a quarter. The answers are asked in the monthly check-in, after a notice
that they are not confidential, and every one can be skipped.**

### The model

- **Inputs (10):** `tenure_years` and `trainings_3y` (training programmes completed
  in three years) from the record, plus the eight answers, coded as the survey coded
  them: `job_security`, `work_life_balance`, `exhaustion`, `physical_stress`,
  `commitment`, `deserved_promotion`, `environment_satisfaction`, `training_useful`.
  The survey's wording is kept, and `test_pulse_parity.py` keeps the server's
  questions word for word with the model's.
- **Not read:** pay (riyals, no signal, and it doesn't travel); sector, department
  and job title (they describe the employer, not the person); age, gender, marital
  status, degree and health (who a person is). Other job offers are not read either:
  that is close to the outcome itself, and not something people tell their employer.
  Five more answers added nothing once these eight were in (notebook §5).
- **A random forest held to the direction of every input** (`monotonic_cst`, from
  `features.DIRECTION`). A less favourable answer can never lower a score. An
  unconstrained forest scores 0.739, but it learns interactions such as "exhausted
  *and* insecure left slightly less often than sometimes exhausted *and* insecure".
  Explained to HR, those read as "often exhausted: lowers the risk". On 300 sampled
  people, 80% of the unconstrained model's explanations had at least one reason
  pointing against its own evidence. The constrained model has none. That costs 0.035
  ROC-AUC. We pay it, because every reason on screen is read and acted on.
- **How good it is:**
  - ROC-AUC **0.703** in 10× repeated grouped cross-validation. On splits no choice
    was made on, and in nested cross-validation, it is also 0.703.
  - Permutation test: p = 0.01.
  - Record only (tenure and training): 0.666, so the answers add 0.037.
  - Leave-one-sector-out: 0.58 to 0.83 by sector, with the weakest on the "other"
    group. A model fitted without a sector still ranks that sector's people. This is
    the evidence that it is not a Saudi-sector model.
- **Tiers at 0.38 / 0.62**, not 0.33 / 0.66. With every answer missing, the score
  falls between 0.41 and 0.60, so someone who hasn't answered always reads *At
  watch*, never *Stable* or *High*. Out of fold: Stable 217 people (9% left), At
  watch 797 (48%), High 176 (64%). The score stays relative, not a probability.
- **Reasons from 1 point**, not 2. On the smaller score range, 18% of people had no
  reason at 2 points.
- **Fairness, stated, not hidden** (notebook §11). Among people who stayed, 12.1% of
  women were flagged High against 5.3% of men; by age, 14.2% of 21–30-year-olds
  against 3.5% of 41–50-year-olds. Gender and age are not inputs. The gap comes
  from how these groups answered in this survey. The screens never act on a score
  alone.
- **Readings.** Six **emotional** readings come from the answers: strain
  (exhaustion, physical stress and work–life balance), job insecurity, weak
  commitment, passed over, workplace discomfort and stalled growth. The six
  **behavioural** readings come from the record and are unchanged. The general model
  reads every emotional reading through its answers. Each reading carries a `kind`
  and a `strength` on one 0–3 scale.
- **What could help** now offers more training, and each answer at its best for
  staying ("if their job felt secure"). Commitment is never offered. The direction
  constraint means a scenario can only lower a score or leave it.

### The quarterly questions

- **Asked with the check-in, not a new module.** Once a quarter, after the monthly
  six, a page says what the questions are for and who sees what. The person chooses
  *Answer them* or *Not this quarter*. Each question has *Skip this one*. Answers are
  stored in `check_in_pulses`, one row per employee per quarter, keyed by the
  quarter's first month. Nothing new is asked of anyone who chooses not to answer.
- **Not confidential, and said so first.** The notice (`CheckInPulseQuestions::NOTICE`)
  is shown before the first question, on the page and the phone: these go into the
  person's attrition-risk reading, and HR sees the answers that moved it. The
  footer on these pages shows an eye instead of the lock. The monthly answers stay
  exactly as confidential as [ADR 0102](./0102-confidential-mood-check-ins-and-what-only-your-records-hold.md)
  made them.
- **All skipped is "not this quarter"**, and it is stored as a row with every answer
  null. That way the check-in doesn't ask again until the next quarter.
- **Answers can be changed only with their own check-in.** `period` records the month
  they were given in. They can be changed while that month's check-in can, and never
  after.
- **The mapper reads the latest answers within 184 days.** A skipped or missing answer
  is not sent and is imputed to the typical value, so it can never become a reason.
  Confidence is the share of the ten inputs that were sent.
- **Training counts only where it is tracked.** `trainings_3y` is sent only if the
  organisation has at least one training programme. Otherwise "none" would be
  claimed for everyone.
- **HR can turn them off** separately from the monthly check-in
  (`organizations.check_in_pulse_enabled`, on by default). The change is
  activity-logged.
- **Like the monthly check-ins:**
  - answering is not activity-logged;
  - `check_in_pulses` is never in the data export (`DataExportCatalogue::EXCLUDED`);
  - the answers appear on no screen except the person's own and their risk
    breakdown.

### Earlier runs

Stored runs keep their meaning. A score whose features hold `employment_type` was read
by the earlier model. The page lists that model's eight inputs, keeps the 33 / 66
fallback when the run carries no tiers, and keeps its reasons' wording. The assistant
reads it against `EARLIER_INPUTS`. The AI digest keeps the wording "chance of leaving"
for `SVC@` model versions.

## Consequences

- The panel's emotional factors are the person's own words. The record still adds the
  behavioural signs, and an organisation's own model can still learn them
  (ADR 0102).
- The general model is less accurate in its own terms (0.70 against 0.74
  unconstrained), but every reason it gives can be acted on, and it is no longer
  fitted to one survey's 199 people.
- A person who doesn't answer reads *At watch* on tenure and training alone. The
  breakdown says so, and says that the questions are optional.
- Sharing how one feels with HR is a real cost to the person. The notice, the gate,
  per-question skips and "not this quarter" keep it a choice. HR is told to treat a
  score as a reason to talk, never as grounds for anything else.
- The disparity by gender and age is documented, not removed. Retraining on the
  organisation's own records (model graduation) is the remedy.
- Still to do: fill in the dataset's citation in `model/data/README.md`.
