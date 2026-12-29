---
name: workspace-flows-assist-new-record-counts
description: How a new record counts toward "Most changes" and "Changes a day" of the assistant box: one change however many calls write it, in a run and a trial, and what the trial's rows say of it
---

## How many changes is a new record?
- One, however many fields or calls write it; a second new record is a second change and is refused past the limit.
- `ws_assist_change_key()` (`assist_jobs.php`) gives the key `ws_ai_propose_change()` keeps a proposal under, and `ws_assist_change_refusal()` looks it up: `<type>:create:new` for every kind a job proposes one of a turn (`record_new`, `product_new`, `page_new`, `form_new`), `task:create:<name>` and `task_note:create:<name>` for the two it proposes several of, `<type>:<action>:<id>` for a record there is.
- The run (`propose_change` in `ws_assist_tool_run()`) and the trial (`ws_assist_trial_propose()`) ask the same two functions. A new way of keying a proposal in `ws_ai_propose_change()` belongs in `ws_assist_change_key()` too.

## What went wrong before? (#23119)
- The limit looked a new record up by its id, 0 (`record_new:create:0`), and never found it, so its second field counted as a second change. With "Most changes" 1, or one change left of the site's "Changes a day", the job ended "Left unfinished" with nothing made. A task written in several calls had the same fault.

## What does a trial say of a new record?
- "It would propose 1 change." on the row of the record its turn was about (the item's `request_id`), else on a row titled by its kind, with "See the difference". Before, that row read "Up to date" and a job without a list had no row at all.
- `ws_assist_item()` writes an item for a new record too (`record_id` 0, no title). `ws_assist_trial_rows()` leaves such items out; before, a trial of one job listed "A record · Up to date: it would leave it." above the new records' rows (#23319).
- Two new records of one request keep a row each (`ws_assist_trial_keep()`, `$place`); the second once wrote over the first.
- Of a record that is changed, not made, the trial's row counts each field.

Related: docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/workspace-flows-assist-trial.md, docs/memory/workspace/workspace-flows-assist-trial-guard.md
