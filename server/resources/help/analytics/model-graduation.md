Every prediction in **Analytics & AI** starts from a **general model** — one that learned from other workplaces' data, because a new company has no history of its own yet. As your company records appraisals, promotions and departures, each prediction can **graduate** to its own model, trained on your records.

## Where these results come from

At the foot of **Attrition Risk**, **Performance Forecast** and **Promotion Readiness**, **Where these results come from** says:

- whose model is in use: **Using the general model** or **Using your own model**;
- while the general model is in use, what is still needed for one of your own, for example "86 more promotions".

It moves to the top of the page only when a model is waiting for your decision. Its button opens the full picture. This is called **model graduation**.

## The four tabs

1. **Overview** — the next step, where this page is on the path (_General model_ → _Collecting your records_ → _Your own model_), and how it works in four short points.
2. **What's needed** — a checklist of what there is so far (for example "14 of 100 needed") and what is still needed. Open one to see what you can do about it, when you might have it at your recent pace, why it needs that many, and exactly what counts.
3. **Your model** — the model in use, a model waiting for your decision (whether it passed its check or not), or a check that kept no model and why. The check is said in a sentence or two, with its figures under **See the numbers**. **Explain this result** asks AI to say what each part of the check showed and what switching, or keeping the current model, would mean. Only the check's figures are sent, never anyone's record.
4. **Information used** — every piece of information a result draws on or could, with how many of your active employees have it on record.

## What each prediction needs

| Prediction               | Its own model learns                                             | Requirements                                                                                                                                                                                                |
| ------------------------ | ---------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Promotion readiness**  | Whether a promotion followed each completed appraisal            | 100 promotions that followed an appraisal · 50 of them with two appraisals before · 100 appraisals not followed by a promotion · 80% of appraisal pairs on an unchanged form · the prediction service ready |
| **Performance forecast** | How each completed appraisal compared with the person's next one | 235 such comparisons · 2 review cycles with one before them to compare · 80% on an unchanged form · the prediction service ready                                                                            |
| **Attrition risk**       | Whether people resigned within a year of a risk score            | 100 resignations within a year of a score · 100 scores followed by a year of staying · 90% of departures with their type recorded · the prediction service ready                                            |

The numbers aren't arbitrary: they are the amounts of evidence needed to check a model of each kind reliably.

> [!TIP]
> The best thing you can do for attrition risk is to run every departure through [Offboarding](/help/offboarding/offboarding-an-employee), so its type is recorded — and to run assessments regularly, since each one is stored as history.

## Training and switching

Once everything needed is done, **Train on our records** (for people who can run the prediction) builds a model from your company's records and tests it against the general model and against simply guessing, again and again on your own people. It **passes** if it does better in at least 90 of every 100 tests.

- **If it passes**, it waits for you: nothing changes until someone chooses **Switch to this model** — or **Keep the general model**.
- **If it doesn't pass**, it is still kept, and the choice is still yours. The findings say why it fell short. Choose **Keep the general model**, or **Use this model anyway** — you'll be asked to tick that you understand it was not clearly better for your people. Its results can look just as sure while being wrong more often, so read why first.
- **If no model could be built at all** from your records, nothing is kept, and the findings say why.

You can **Switch back** to the general model at any time. Every choice asks you to confirm, and each is recorded in the activity logs — including when a model was used despite not passing its check.
