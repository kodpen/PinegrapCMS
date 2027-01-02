---
name: assist-job-answer-cut
description: An outside assistant's answer to a flow's job is written in one transaction and finished by steps that may run again; what a cut process leaves and who finishes it (#24306)
---

## What happens when the process that carries an assistant's answer to a flow's job ends half way?
- The close of the request, the change cards and page designs, the job's sentence and a mark are one transaction (`ws_assist_finish_write()` in `includes/workspace/assist_finish.php`). Ended before the commit: the request is open, nothing of the answer stands, the same answer can be sent again.
- After the commit `ws_assist_finish_run()` logs, makes items, applies and moves the job on through `ws_assist_answered()`; it can be run again and takes the mark off last.
- Before: the request was closed first. A cut after that lost the changes, the job stood at "running" and the same answer got 409 `closed`.

## Who finishes a cut answer?
- The general job's tick (`ws_assist_finishes_run()`): marked requests up to three days old, three tries, only when `ws_answer_lock()` is free. After the third the job settles with what stands.
- The same answer sent again: 409 `closed` with the work card's `reply_message_id`, and the finish is run. Closed by nothing yet and not writable: 503 `service_unavailable`.
- While a mark stands the settle, the advance and the hourly look leave the job alone (`ws_assist_finishes_where()`).

## What is in the mark?
- `assist_finish` in the request's `ai_state`: `logged` (the last change that had its line), `tries`, `text`, `at` (the change being applied), `cut` (those turned back). A page design has a negative number there: it has no `applying` state of its own.

## What happens to a change that was being applied?
- It is never applied a second time: it goes from `applying` back to `pending` by a conditional update, after the line `not_applied`, why `cut`, and waits for a person, past the decision time too. "Approve all" leaves it out ([[assist-job-cut-approve-all]]). The job then waits and the next step does not run.
- The sweep that fails old `applying` rows may come first; one it made `failed` stays so. Applied but its `decided` line lost: the line is written.

## Why is nothing done twice?
- A line is written only where the log has none since the answer; an item is found or made; tokens are values, not sums; the second pair of eyes and the keeper's second check are asked only where no such request stands; the next record and the next step come only from the call that turned the item or the job.

## What is not repaired?
- A change cut inside its own write is not looked into: a person compares it on the card. The webhooks and notices of a save are not sent again.
- A reply's answer under the card can be posted twice when the process ends between that message and the request's update: a post rings, so the two are not one transaction (accepted).

## What may not be added to the transaction?
- A `START TRANSACTION` (it commits the open one), a ring, a webhook, an outside call, or applying a change.

## Tests
- `tests/workspace_assist_finish_test.php` cuts at every write in an in-memory database. On a sandbox (2027-01-02) the process was killed at each write of the answer's route, over HTTP.

Related: docs/memory/workspace/agent-answer-with-close.md, docs/memory/workspace/workspace-flows-assist-claude-end.md
