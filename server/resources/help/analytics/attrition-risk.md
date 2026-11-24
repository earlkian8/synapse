**Analytics & AI** → **Attrition Risk** estimates how likely each active employee is to resign, and shows what drives each estimate — so a conversation about how someone is doing can happen before a resignation, not after.

> [!IMPORTANT]
> A risk score is a reason to check in with someone supportively. It is never grounds for discipline, dismissal or holding someone back, and it isn't something to tell the person.

## Running an assessment

Choose **Run assessment**. SYNAPSE scores every active employee and keeps the result as a snapshot you can come back to. Past assessments stay in the history selector; delete one you no longer need.

If the prediction service is unavailable, you'll see a message to try again shortly. Nothing is recorded, and earlier assessments stay visible.

## Reading the page

Everyone is in one of three groups. Each tile says how many people are in it and what to do:

| Group         | What to do             | What it means                                                    |
| ------------- | ---------------------- | ---------------------------------------------------------------- |
| **High risk** | Talk to them this week | Their records look a lot like the records of people who resigned |
| **At watch**  | Check in when you can  | Some signs, but not strong ones                                  |
| **Stable**    | Nothing to do now      | Their records look like the records of people who stayed         |

Choose a tile to see only that group, and choose it again to see everyone. Under the tiles, people are listed group by group with one sentence each. Start at the top of a group: it lists the most pressing first. **Find someone…** searches by name.

A sentence that begins **Worth asking about** is something on their record that the score does not count, but that is worth a question.

For the whole workforce, choose **Full report**. It opens the **Attrition Risk** report, which you can filter, print and export.

## One person

Click someone to open their result. It has three tabs, and the first is enough by itself.

### Summary

- **The answer** — what to do, in a sentence, and where they stand on the scale from Stable to High risk.
- **Why** — what makes leaving more likely and what makes staying more likely, biggest first. Each says whether its effect is big, medium or small. Some add how often people like this left, as people out of ten.
- **Also worth asking about** — clear signs on their record that are not part of the score.
- **What to do** — a one-on-one talk with questions you could ask, then a step for each reason worth acting on.
- **What could help** — whether a promotion, regular employment or a raise would lower the risk. It is a guide, not a promise, and some changes make little difference.
- **Their other results** — their promotion readiness and performance forecast.

> [!IMPORTANT]
> **"This looks odd."** The system reads facts together, so one can count in a way that looks wrong by itself: someone never late can have that counted as a risk. When that happens, the page says so. Don't act on that reason alone.

### Their record

Signs of how they may be feeling, their results at every earlier check, attendance by month, appraisals, leave, training and awards. You only see the parts your role lets you open elsewhere.

### How we got this

For anyone who wants to check it: the score as a sum. It starts from a typical employee's score, adds or takes away points for each thing on the record, and ends at theirs. Below are every piece of information it looked at, which signs count in the score, and where it learned from.

> [!NOTE]
> **Explain this score.** At the end of the **Summary** tab, you can ask AI to explain the result another way: why, how the rest of the record you can see fits with it, what to confirm before acting, and what to do. It never sees their name, their pay or what kind of leave they took. It is saved, so the next look is instant, and **Write again** refreshes it. AI can make mistakes, so check important details before acting.

## What it looks at

Eight things, taken from your records: employment type, time with the company, salary, whether and how long ago they were last promoted, and, over the last three months, absences, late arrivals and overtime hours. Nothing about who the person is (age, gender and the like) is ever used.

Absences and late arrivals are read together, so they make one reason rather than two. Overtime is on record but the score doesn't use it: in the survey the system learned from, people left about as often whatever their overtime.

Anything not on record never counts as a reason. **How we got this** shows how much was on record.

## Signs of how they may be feeling

This page never reads what one person answered in a check-in, only their team's result. Beyond that, it can only see work records that may hint at a feeling. Each sign is **no**, **slight**, **clear** or **strong**:

| Sign                                  | Read from                                       | Its research name       | In the score?                       |
| ------------------------------------- | ----------------------------------------------- | ----------------------- | ----------------------------------- |
| **Pulling away from work**            | Absences and late arrivals, last 3 months       | Withdrawal              | Yes                                 |
| **Feeling stuck in their role**       | Whether and how long ago they were promoted     | Career stagnation       | Yes, through the promotion record   |
| **Too much work**                     | Overtime, last 3 months                         | Workload strain         | No, it didn't help predict who left |
| **Working hard for little in return** | Overtime against pay and time since a promotion | Effort–reward imbalance | No, it didn't help predict who left |
| **Low mood in their team**            | The team's latest check-in result               | Team mood               | Only in a model of your own         |
| **Not being recognised**              | Time since an award or kudos                    | Recognition gap         | Only in a model of your own         |
| **Not getting enough rest**           | Leave taken in the last 12 months               | Rest                    | Only in a model of your own         |

A sign hints at a feeling. It doesn't prove one: there are many ordinary reasons to be late, absent or short of leave. Ask.

## How much to trust it

A score of 70 is **not** a 70% chance of leaving. It means the person's record closely matches people who left. Under 33 is Stable, 33 to under 66 is At watch, and 66 or more is High risk.

Until your company has enough records of its own, the system has learned from a survey of workers at other employers. It does better than chance, but modestly. Use it to decide who to talk to first, never as a prediction about a particular person. How your company moves to a model trained on its own records is explained in [Training a model on your own records](/help/analytics/model-graduation).
