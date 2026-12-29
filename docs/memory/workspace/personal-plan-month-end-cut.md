---
name: personal-plan-month-end-cut
description: My calendar, "This and the following" on 28 February of a plan on the 31st (#22494): the later times keep the 31st in ws_personal_plans.repeat_day; who writes and reads it, when it is lost
---

## What happens?
- A plan on 31 January, every month: 28 February, 31 March, 30 April. "This and the following" on 28 February with the day and the rule left as they were makes a new series that starts on 28 February and goes on with 31 March, 30 April, 31 May. The same for a yearly plan on 29 February cut in a common year. Before (#22494) the later times went to the 28th.
- "After a number of times" and "On a day" end at the same time as before the cut.

## Where is the day kept?
- `ws_personal_plans.repeat_day` (step 11.0.460), 0 = the day of the first time says it. It is above 0 only while the first time stands on a short month's last day and the series' day is later.
- Read by one function, `ws_personal_plan_kept_day()` (pure, `personal_plan_repeat.php`): 0 for a daily or weekly rule, and for a first time that is not its month's last day. `ws_personal_plan_time()` asks it, and every list of times is made of that: the month, week and list, Today, reminders, the API's `times`, the events written to Google and Outlook (one event a time, no RRULE).
- The API answers it as `repeat_day`, read only: `start` and the rule alone no longer tell the later days.

## Who writes it?
- `ws_personal_plan_save()` alone, from `ws_personal_plan_repeat_clean()`; a `repeat_day` in a request is not read. `ws_personal_plan_kept_day_after()` keeps the day when the first day, the frequency and the step are the same; a new title, hour, length or end changes nothing.
- A cut hands the series as it stands on that time (`ws_personal_plan_from_time()`), so a series cut twice keeps the day.
- Another first day, frequency or step, or no repeat: 0, the plan starts fresh.
- Undo of a move on My calendar brings the day back: the move's answer carries it (`undo.repeat_day`).
- Before the update has run the column is not there: `ws_personal_plan_repeat_day_ready()`, and the cut is as it was.

## Why not read the day through `repeat_of`? (tried on a sandbox, 2026-12-28)
- A cut series has `repeat_of` = 0; only "This one" writes it, and there a monthly plan on 28 February means the 28th. The first series may also be deleted or moved.

## What about series cut before?
- They stay on the 28th: they cannot be told from plans that begin on it. Setting the first day to the 31st of a month brings the day back.

## Who else cuts a series?
- A shared plan is the owner's one row; the API's `mode` = following goes through the same function.
- Site calendar events have no such cut. Repeating tasks keep their day in `anchor_date` (`task-repeat-kept-day.md`).

Tests: `tests/workspace_personal_plan_kept_day_test.php`.

Related: docs/memory/workspace/workspace-personal-plan-repeat.md, docs/memory/workspace/personal-plan-repeat-hunt.md
