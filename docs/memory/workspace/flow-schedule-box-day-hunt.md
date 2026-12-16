---
name: flow-schedule-box-day-hunt
description: Bug hunt of the Workspace (round 7): a new At a time box on the flow canvas and a strip note take today's day on the person's own clock, not in UTC; what read clean
---

## What day does a new "At a time" box start on?
- Today on the person's own clock (`localDay(new Date())` in workspace_flow.js), at 09:00, repeat none. The strip note's `day` uses the same helper.
- Before: the box took `new Date().toISOString().slice(0, 10)`, the UTC day. In Turkey (UTC+3) a box dropped between 00:00 and 03:00 started on yesterday, so a one-off flow saved without touching the date was already past: `ws_scheduled_rule_input()` accepts a past one-off date and `ws_scheduled_next_run()` gives it no run. West of Greenwich the evening gave tomorrow.
- tests/workspace_flow_date_fields_test.php keeps `toISOString()` out of workspace_flow.js and both defaults on `localDay()`.

## What read clean in this round?
- calc.php's evaluator and functions (ROUNDUP/ROUNDDOWN, MOD sign, MEDIAN, PMT), `ws_wtable_cell_check()` and the list checks, `ws_scheduled_next_run()` (daily, weekly with every, monthly 31st, yearly 29 February), `ws_scheduled_hours_hold()`, `ws_scheduled_compare()`, the /task, /remind and /schedule date words, the notes page cursor (`ws_notes_page_rows()`), the customer card's table rows.
- /remind with a time already gone today stays today's: decided, and its live line warns (`workspace-command-remind-recap.md`).

## What was left?
- The board's conflict count (`conflictRange()` in workspace.js) adds 13 days to local noon and reads the day in UTC; it is off only at UTC+13 and +14.
