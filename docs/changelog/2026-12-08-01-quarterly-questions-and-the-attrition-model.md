# Attrition risk reads how people say the job feels, asked once a quarter in the check-in

The attrition model used to read only what the record shows: employment type, pay,
promotions and attendance. It was trained on about 200 survey answers. Now, once a
quarter, the check-in asks eight more questions about how the job feels. The model is
retrained on a survey of 1,190 workers that asked the same questions, and it reads
those answers with tenure and training. The answers are not confidential, and people
are told so before the first one. Every question can be skipped
(ADR 0115).

## Highlights

- **The quarterly questions** (My check-in, and the phone):
  - Once a quarter, after the monthly six, a page explains them: what they are for,
    and that unlike the monthly answers they go into how HR reads the person's risk
    of leaving. **Answer them** or **Not this quarter**.
  - The eight questions: job security, work–life balance, mental exhaustion, physical
    strain, commitment, whether they get the promotion they deserve, the work
    environment, and whether training helped. Each has **Skip this one**.
  - Their steps are drawn open after an eye in the progress bar, and the footer says
    *Not confidential* while they are on screen. The read-back lists them with
    *Change*.
  - They can be changed with the same month's check-in, and not after.
  - A card beside the check-in shows this quarter's answers, or that they were put
    off. *Who sees your check-in* gains a row saying they are different.
- **Check-in results:** a **Quarterly questions** switch beside *Monthly check-ins*
  (HR Managers). It is on by default, and turning it on or off is logged.
- **Attrition risk** reads the answers:
  - **Why** gives them in the person's words ("They say they are sometimes mentally
    or emotionally exhausted").
  - **What to do** suggests a step for each, such as *Look at what is wearing them
    down* or *Talk about training that would help them grow* (with a link to
    Training).
  - **What could help** offers more training, and each answer at its best ("If their
    job felt secure").
  - **Their record** splits into *In their own words* and *What their record
    suggests*.
  - **How we got this** lists the ten things the score reads.
- **Someone who hasn't answered** in six months is scored on tenure and training
  alone. They read *At watch*, never Stable or High, and the breakdown says why and
  that the questions are optional.
- **Risk groups** now cut at 38 and 62 (they were 33 and 66). Earlier assessments keep
  their own cuts and wording.

## The model

- A random forest held to the direction of every input. A less favourable answer can
  never lower a score, so every reason points the way its evidence does.
- ROC-AUC 0.70 in cross-validation (the old model: 0.68 nested), permutation p = 0.01.
  Fitted without a sector, it still ranks that sector's people at 0.58 to 0.83.
- It no longer reads pay, employment type or the employer. Training counts only where
  the company tracks training.
- A fairness check is published with it: among people who stayed, women and people in
  their twenties were flagged High more often than men and older people. A score is
  for deciding whom to talk to, nothing more.

## Privacy

- The monthly answers are exactly as confidential as before.
- The quarterly answers reach only the person's own page and their attrition-risk
  breakdown, for people who can see attrition risk. They are never exported, and
  answering is not activity-logged.

## Upgrade notes

- Run `php artisan migrate`. It adds `check_in_pulses` and
  `organizations.check_in_pulse_enabled`.
- `model/`: put the Saudi survey workbook in `data/raw/saudi-attrition/`,
  `pip install -r requirements.txt` (adds `openpyxl`), and run
  `notebooks/01_attrition_model.ipynb` once. Then restart the service.
- Run a new assessment after people have answered.
