---
name: dashboard-v2-walk-work
description: Logic walk of the new dashboard's team and work cards (2026-11-29, PR #12537): what was walked, the three faults fixed (tick refresh, Flows today count, Waiting avatars), the two questions asked
---

## What was walked?
- The team and work cards (Team Pulse, My Tasks, Waiting on Me, My Week, Calendars, Incoming e-mail, Flows, My notes, Goals, Pinned, Assistant) on a sandbox with seeded tasks, approvals, read requests, mentions, events, calendar events, notes, mail and flow runs; Workspace on and off; administrator and a role-3 member; 1,440 and 390 px (`workflow/logic-walk.md`).
- Seen clean: Waiting on Me empties after approve, read receipt and opening the mention; Incoming e-mail's "N unread" drops after opening a row; notes and pins added on the card show at once and after reload; with the Workspace off the Workspace cards leave the grid, Incoming e-mail and Flows stay; nothing wider than 390 px.

## What does a tick on My Tasks change now?
- The "Today N/M done" line moves at once, both ways (`pgDash.mytasksToday()`, figures from `pg_dashboard_v2_mytasks_today()` sent as `today`, rows carry `today`).
- The cards counting the same tasks are asked again: `pgDash.mytasksCounting` = My Week, Goals, Team Pulse, Next up.
- Symptom: a ticked task stayed listed as due on My Week, Goals' "Tasks done" and the day's line kept the old figure until a reload. The greeting's "Open tasks" tile is drawn on the server and still moves only on reload (the head walk's area).
- Test: `tests/dashboard_v2_mytasks_tick_test.php`.

## What does the Flows card's "Today" count?
- Only the runs started today that the person may open (`ws_flow_run_access()`, the rule of the card's rows), through `pg_dashboard_v2_flow_today()`.
- Symptom: a member who reaches none of a live flow's runs read "Today 2 · 1 failed" with no run under it. Test: `tests/dashboard_v2_flows_test.php`.

## How is a person drawn on Waiting on Me?
- Every row from the person's profile (`ws_people()`): `ws_approvals_waiting()` and `ws_acks_waiting()` carry `asker_id`, `pg_dashboard_v2_waiting_asker()` draws it as a mention's sender is.
- Symptom: the same person was "A" on approval and read-request rows and "AY" on the mention row. Test: `tests/dashboard_v2_waiting_person_test.php`.

## What was asked of the architect?
- My Week counts an open task due earlier this week (a dot on its day) but lists only what is still to come, so with nothing ahead it says "Nothing on your calendar this week" beside the dot: list late tasks, drop them from the dots, or reword.
- My Tasks reads "Today 0/0 done" when nothing is due today: hide the line or say something else.

Related: docs/memory/ui/dashboard-v2-overview.md, docs/memory/workflow/logic-walk.md
