---
name: bug-hunt-areas-workload-plan
description: Bug hunt of the Workspace workload plan (includes/workspace/schedule.php, 2026-12-05, #13637): four faults fixed, what read clean
---

## Which area was it?
- `includes/workspace/schedule.php`: the plan grid behind the Planning Board, a task's assignment check (the /task card, the task drawer's warning, subtasks and task-work items), the conflicts list and plan items. Tests: `tests/workspace_workload_plan_test.php`.

## What did it fix?
- A holiday inside a task's window made every assignment a hard "is away" stop, and subtasks and task-work items were refused with "Somebody on this task is away then". A holiday is now like a weekend: the work is spread past it, and only work that still lands on it is told, as "Not a working day" (`ws_assignment_day_verdict()`). Leave in the window stays a hard stop.
- The conflicts list showed "999%" for a meeting or visit on a leave or holiday day; it is now "away" (`ws_conflict_type()`).
- A task's share per day ignored leave and holidays outside the days in view, so the Planning Board showed a different load each week for the same task. Leave and holidays over the task's whole window are read now (`ws_plan_off_days()`, `ws_task_spread()`).
- "Somebody lighter" offered nobody when the viewer, a department lead, could not assign one person of the pool; now each person the viewer may assign is kept (`ws_assignment_pool()`).

## What read clean?
- `ws_days()` across DST, `ws_task_window()`, the yearly copies of `ws_events_between()` (29 February, year end), `ws_event_minutes_on()`, the site's default estimate for an unestimated task, `ws_plan_day_state()`, the plan item save check (rights, scope, times, customer of a visit), `ws_board()`'s range and person filter.
