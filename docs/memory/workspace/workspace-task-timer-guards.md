---
name: workspace-task-timer-guards
description: The task timer (PR #11413, #19143): Stop stops only its own task's timer, one running timer per person, a forgotten timer is asked about or kept not billable, the drawer total, one repeat series
---

## What does the drawer's Stop stop?
- Only a timer running on the drawer's task: the panel action `ws_task_time_stop` passes `task_id` to `ws_task_time_stop()`, which refuses with "Your timer runs on another task now." when it runs elsewhere (`ws_task_time_stops_here()`).
- `/timer stop` (`/süre dur`) names no task and stops it wherever it runs.
- **Why:** a tab drawn before the timer moved to another task stopped that one with a "saved" toast (hunt 28).
- The drawer's Stop shows for whoever's timer runs on the task, even once they may no longer write time there (taken off it while it ran): `timer_offer` from `ws_task_time_timer_offer()`; Start only for one who may log (#15338).

## Can a person have two running timers?
- No. `ws_task_time_start()` stops one running elsewhere first, and after its insert stops and keeps any other running row of the person (`ws_task_time_extra_running()`): two tabs starting at the same moment both read none and both inserted.

## What happens to a timer somebody forgot (#19143)?
- Architect (2026-12-24): a timer that ran longer than the person's working day (`ws_capacity()`; 12 hours where there is none) never reaches an invoice without a word.
- Stop in the task drawer asks "It ran for 20 days. How long did you work?" with a suggestion, writes the answer, or throws the entry away.
- Where nobody can be asked (a start on another task, a deleted task, the API and MCP, `/timer stop`, a page drawn before the question existed) the entry is kept with the time it counted, not billable, and the person is told with a link to correct it. Correcting its time makes it billable again.
- Entries written before stay as they are.

## What total does the task drawer show?
- The task's whole time, `ws_task_time_totals()`, as the task card and the lists count it; the list itself still stops at 200 rows. Before, the total summed only those 200.

## Can one task get two repeat series?
- No. `ws_recurrence_save()` ties a new series with `ws_recurrence_attach_where()`: only while the task still holds the series it was read with. A save that loses the race deletes its series and answers unchanged.

Related: docs/memory/workspace/workspace-api-task-time.md, docs/memory/workspace/workspace-command-plan-items.md
