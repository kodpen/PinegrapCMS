---
name: workspace-flows-wait-date
description: A flow box that waits keeps a sentence naming the date and time in the site's form, never Today or Tomorrow (#17815): which boxes, why, what may still say Today, what is left
---

## What does a waiting box say?
- "Waits until 24.12.2026 09:00.", "Waited until 24.12.2026 09:00." (Wait box, `ws_flow_delay_run()`, `ws_flow_delay_recheck()`), "… Tries again at 24.12.2026 09:00 (try 2 of 3)." (`ws_flow_retry_wait()`), "leaves on timeout at 24.12.2026 09:00" (task box, `ws_flow_step_task()`), all in `includes/workspace/flow_runs.php`, by `pg_short_time_text()` (`ui/short-dates-site-order.md`). Sending hours: `ws_flow_hours_moment()`.

## Why not ws_scheduled_moment()?
- It says Today, Tomorrow, Yesterday. The sentence is written once, into the box's `result`, and read later: the run view, the API's run answer (`result`), the webhook `workspace.flow.run.waiting`.
- Symptom (#17815): a box waiting for tomorrow 09:00 said "Tomorrow" on the day itself, and "Waited until Today 09:00." stayed in the finished run.
- Rule: a text that is stored or sent (a row, a message, a mail, a webhook, the Site Log) names the date. `ws_scheduled_moment()`, `ws_time_label()` and `ws_task_due_label()` are for a text drawn when it is read: a Try's answer, a list's next run, a command's live line, an inbox line (`ws_inbox_describe()` runs at each read).

## What about runs from before?
- A sentence already stored stays as it was written.

## What still stores a relative day?
- `ws_step_row_wait()` (`steps.php`): a table box that waits, "looks again at …".
- The start-another-action step's "… starts at …" (`scheduled.php`), kept in the run of the action.
- The Site Log line "moved workspace task … from their calendar" (`calendar_sync.php`, `ws_task_due_label()`).

Test: `tests/workspace_flow_wait_date_test.php` runs the four on a clock moved over midnight.
