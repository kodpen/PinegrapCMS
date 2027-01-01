---
name: assist-stopped-job-closes
description: The proposals of a flow's assistant job whose run was cancelled, or whose flow was deleted, close when their decision time ends, always with Close; who runs the closing
---

## Do the proposals of a stopped job wait without end?
- Architect (2027-01-01): no. The decision time closes them, and always with Close, whatever the box says: somebody stopped the run on purpose, so nothing is applied by itself after that.
- Until then the card's buttons work as before, and the card says how long is left. An approval that can no longer be completed, because a decider was disabled or deleted, ends this way too.
- Symptom it fixed (#24085, PR #24106): the proposals, the line in the bell and both counts stayed for good.

## Who runs the closing?
- `workspace_recurring_job.php` (every five minutes in the general job's list): `ws_assist_stopped_close()` in `assist_deciders_hold.php`, 50 jobs a run, with the Workspace off too while flows are on. The box's hourly look cannot: it ends with the run.
- It closes each job at `stopped` with something pending, no trial, through `ws_assist_decide_close()`. The settling after it reads the lines in the bell and empties the two lists.
- A site that does not run that job closes none.

## When is the time of a job stopped before it began to wait?
- `decide_until` is 0 there: the box's `closes_in` hours after the stop (`ws_assist_stopped_until()`). Jobs stopped before the update close by the same rule at the first run.

## What of changes already approved, held by "Apply none", when the run is stopped?
- Nothing writes them: the row says "Approved, but not applied: the run was stopped" and closes with the time. Who had not approved yet can still press where one yes is enough.
- A stopped job takes no answer, so a press does not wait for its question or for a request still at work. What that request brings after a refusal is set aside.

Related: docs/memory/workspace/workspace-flows-assist-stop.md, docs/memory/workspace/assist-apply-none-whole-job.md
