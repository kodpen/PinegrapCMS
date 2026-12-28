---
name: personal-plan-month-end-cut
description: My calendar, "This and the following" on 28 February or 30 April of a plan on the 31st (#22494): why the later times go to the 28th, and why repeat_of cannot say the day
---

## What happens?
- A plan on 31 January, every month: 28 February, 31 March, 30 April. "This and the following" on 28 February, day unchanged, makes a new series that starts on 28 February and repeats on the 28th. Not fixed; it needs a place for the day of the month.
- `ws_personal_plan_save_time()` saves the rest as a new plan whose first day is the cut day, and `ws_personal_plan_repeat_day()` reads the day of the month from the first day alone. `pg_repeat_date()` already takes a kept day (`$day`). The yearly plan on 29 February cut in a common year is the same.

## Can the day be read through `repeat_of`? (tried on a sandbox, 2026-12-28)
- No. A cut series has `repeat_of` = 0; only "This one" writes it. A second cut names nothing either.
- Written on a cut series it would mean two things. A time changed with "This one" and later given its own Repeat keeps its `repeat_of`: monthly, first day 28 February, naming a series on the 31st, and it means the 28th. The two rows look the same.
- The first series does not stay: deleting it deletes every row that names it, the cut series too; its last time deleted alone removes it and sets `repeat_of` to 0; moved to the 15th, the 31st is gone. An account's erasure takes all its plans together, so it changes nothing.
- Series cut before a fix cannot be told from ones that begin on the 28th: no backfill.

## What would hold?
- A column for the day a monthly or yearly plan keeps, given to the new series when the cut left the day and the rule as they were.
- Without a column, tried only in outline: the new series starts on the last earlier time that had the full day (31 January) with the days before the cut in `ws_personal_plan_skips`. Its times come out right, and "After a number of times" counts right when opened on a time. Its stored first day is then before its first real time, which the API, the customer card and the calendars sent out were not walked for.

## Who else cuts a series?
- A shared plan is the owner's one row: the same cut, the same fault. The API's `mode` = following goes through the same function.
- Site calendar events have no such cut (one instance is removed alone).
- Repeating tasks are another function with a like fault, read in the code and not run: `ws_recurrence_save()` counts from the newest copy's day when the rule is changed, so a new end date given while the newest copy is on 28 February moves a rule on the 31st to the 28th.

Related: docs/memory/workspace/workspace-personal-plan-repeat.md, docs/memory/workspace/personal-plan-repeat-hunt.md
