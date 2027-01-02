---
name: assist-job-cut-approve-all
description: A change of a flow's assistant job that was cut while it was being applied is left out of Approve all and the Studio's Apply all, says so on its row, and is approved on its own; when that mark ends
---

## What does "Approve all" do with a change that was cut while it was being written?
- It leaves it out: part of it may already stand on the site, so a person looks first. The rule is on the server, in `ws_assist_decide_all()`; the card's own ids (`listed`) do not decide it. Approve and Dismiss on its row stay open, and "Dismiss all" takes it.
- Before (PR #24410 alone): the row looked like any other waiting one and "Approve all" applied it unseen.

## Which other road approves many at once?
- The Studio's "Apply all" over a request's page designs (`pg_design_ai_set_apply()`): a cut design answers `cut` with its sentence and stays pending.
- None in the API or MCP: `workspace.changes.apply` takes one change. The assistant talk's "Apply all" holds no change of a job.

## Where is the mark read from?
- From the job's log, `ws_assist_cut_ids()` in `assist_jobs.php`: the line `not_applied`, why `cut`, with the change's id (a page design's is negative). The `cut` list in the request's `ai_state` goes with the finish, so it cannot be read later. No column and no state of its own.
- `ws_assist_log_decides()` keeps that line when a long log is shortened. The line is written before the change goes back to `pending`, so no moment shows it waiting without its mark.

- A page design has no "being applied" state: between the cut and the next look of the general job (about a minute) nothing marks it, and the Studio's "Apply all" would take it in that time. This stays so until after the release. The Studio draws "Apply all" only for a request about the whole design, never for a job's, so today only a direct call meets this.

## When does the mark end?
- With the first person's approval after it (`approved`, or a `not_applied` that waits for another press): from then on it is as an uncut change, also for the job that writes it once the others said yes and for the end of the decision time. A refused one is closed.
- Undecided, it is never applied by the job or by the end of the decision time.

## What does the card say?
- The row of the change, a page design's too, carries the log's own sentence (`ws_assist_cut_says()`). The question of "Approve all" and its answer say how many were left out; the button's figure does not count them.

## Tests
- `tests/workspace_assist_cut_approve_test.php`.

Related: docs/memory/workspace/assist-job-answer-cut.md, docs/memory/workspace/workspace-flows-assist-card-rows.md
