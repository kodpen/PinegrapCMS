---
name: bug-hunt-areas-walk-in-desk-report
description: Bug hunt of the walk-in queue desk at work and the queue's report, 2026-12-06: one fault fixed (Call next at a desk closed meanwhile), what was left and why, what read clean
module: walk_in_queue_desk
---

## What was the area?
- `includes/fn/walk_in_queue_desk.php` (open a desk, Call next, Call again, Not here, Send to another service, Finish, Pause, Close desk, who reaches which place) and `includes/fn/walk_in_queue_report.php` (waits, handling, medians, slowest tenth, left and not here per desk, staff and service, Desks needed). Callers read: `queue_desk.php`, `queue_report.php`, the API's Call next and Finish. Earlier hunts: `bug-hunt-areas-walk-in-queue.md`, `bug-hunt-areas-walk-in-tickets.md`.

## What did it fix?
- Close desk in one tab while Call next ran in another, or while the API called (it reads the desk as open, then calls), called a person to the desk after it closed: the number stayed called at a closed desk, which Remove then took. Call next now reads the desk again inside its lock (`pg_waiting_desk_may_call()`: open, still the same user), and Pause, Resume and Close desk change the desk under the same lock (`pg_waiting_desk_locked()`).

## What was left, and why?
- Send to another service keeps `joined_at` and clears `called_at`, so the report counts the time at the first desk (its handling included) as wait, and the first desk and staff member get no line for that person. One row holds one call; keeping both needs a schema change, so it stays as it is.
- Call again moves `called_at`, so the report's wait runs to the last call and handling from it. The same one-call row; not changed.
- A manager closing a desk a staff member left open: still the open decision question of `bug-hunt-areas-walk-in-queue.md`.

## What read clean?
- Scope: roles 0-2 every place, role 3 only places whose `settings.staff` names them, others none; the staff list clean ids.
- The buttons rule, Call next's 5 tries on the conditional UPDATE, Not here's move back once (standing at the move) then `no_show`, Finish once with `queue.served`, the transfer's next count retried on a clash, every move only while still called to that desk.
- Report: the period in the site's zone (noon, so a clock change cannot skip a day), the wait start (booking at its time within grace), handling of served numbers, nearest-rank 90th percentile, the median, Erlang B recursion and C, the fewest desks capped at 99, hours from first to last, Excel cells typed, text never a formula.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/walk-in-queue-desk.md, docs/memory/commerce/walk-in-queue-report.md
