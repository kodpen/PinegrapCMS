---
name: bug-hunt-areas-workspace-my-calendar
description: The bug hunt in My calendar (area 8 of the night of 2026-11-29, #PR_NUM): the two drawer faults fixed, what was read clean in the screen, the week and the plans, what is left
---

## Which area was it?
- My calendar and a person's own plans: `includes/workspace/my_calendar.php`, `includes/workspace/personal_plans.php`, `assets/js/workspace_my_calendar.js`, `assets/js/workspace_my_calendar_week.js` (named in `bug-hunt-areas-9.md`). No hunt had read them before.

## What was fixed?
- /remind without a time opened the New plan drawer with keys in place of words: "plan_customer", "plan_customer_help" under the customer field, "roadmap", "step_add" and the rest of the roadmap. `ws_command_run_remind()` sent only `ws_personal_plan_js_strings()`. Now `ws_personal_plan_drawer_js_strings()` (personal_plans.php) gives the drawer's, the roadmap's and the customer field's texts, and both /remind and Add to my calendar send it.
- A plan whose reminder lead is not in the drawer's list (the API takes any minutes, say 30) opened with "No reminder", and a Save that changed only the title turned its reminder off. The drawer now adds the lead as its own choice ("30 minutes before", string `plan_remind_minutes`).
- Tests: `test_workspace_personal_plan_drawer_gets_all_its_texts`, `test_workspace_personal_plan_drawer_keeps_a_lead_off_the_list` in `tests/workspace_personal_plans_test.php`.

## What was read and found clean?
- Range and labels: month in whole weeks, week Monday to Sunday, list 30 days; days counted at noon, so a clock change shifts none; the short phone labels across a year end.
- Tasks: the wide read, then `ws_my_calendar_task_days()` as the Work Calendar lays them; coming copies of repeating tasks only for the reader; `can_move` only with a due day and the edit right.
- Week: events sorted before `hours` is built, so the indexes match; the middle of a long event goes to the strip; overlap groups and columns; the line of now; New plan from hour 23 ends at 23:59; the phone's one day keeps the day's `hours`.
- Plans: every read through `ws_personal_plan_can_see()`; save, move and delete refuse a plan the reader may only see; a series moved, changed or deleted by "This one" / "This and the following"; Undo moves the saved plan back; the reminder run claims once, passes a leaver by and arms the next time.
- Drawer: a shared plan is read-only with no reminder or Who can see; the repeat question only for a series; Delete sends the time's day.

## What is left?
- The week block's tooltip names the drawn start, not the event's: an event 23:50-24:00 is drawn (and titled) from 23:30, as the shortest block is 30 minutes. Not changed: the chip's own text is right.
- Next or Previous pressed twice before the answer comes moves one step, as both presses read the same range.
