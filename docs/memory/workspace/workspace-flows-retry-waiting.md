---
name: workspace-flows-retry-waiting
description: How a flow's waiting box (assistant job, agent, Pinegrap AI, Write a post) tries again after a failure, when a try is not repeated, late answers, the shared token budget
---

## Which way out does a waiting box have on a failure?
- `ws_flow_step_fail($step, $from, $text, $data, $refusal)` in `includes/workspace/flow_retry.php`, required where a box fails (not in the Workspace's bootstrap). It asks `ws_flow_retry_wait(…, 'waiting')`, else settles on failed. The tries are counted by the claim (`attempt`) alone.
- Its callers: `ws_assist_step_settle()`, `ws_assist_recheck()` (the job is gone), `ws_assist_job_start()`, `ws_step_agent_failed()`, `ws_step_agent_ask()`, `ws_step_ai_recheck()` (the hours are over), `ws_step_post_box_call()`.
- Before (#21519) these settled on failed at once, on try 1, whatever the box was set to.

## When is a try not repeated?
- Only where the first is known to have changed nothing. The box then leaves on failed and its sentence says why (`ws_flow_again_sentence()`):
- changed: the job has a row in `ws_ai_changes`, whatever its state, or changed a live page (`config.live_edits`); a post that was saved as a draft and could not be published.
- unknown: Claude, an app agent or an MCP agent had taken the work up (`claimed_at`): calls without the job token are not seen by the job. For "Ask an agent" also a model assistant whose request cost tokens. The job or the request row is gone.
- person: the request was cancelled by a decision. `ws_agent_request_cancel()` keeps `answered_at` then; a request nobody took up in time is cancelled with `answered_at` 0 and may be asked again.
- budget: the job's token budget is used up.
- Stop on the card, "Stop all" and a limit end a job as "Left unfinished", a cancelled run skips its boxes: none of them comes here.
- What a job drew does not stand in the way: the next job takes the list along (`workspace-flows-assist-made.md`).

## What of a late answer?
- `ws_flow_step_settle()` from waiting holds to the `wait_key` and the `attempt` the row was read with (`ws_flow_step_same_wait()`). The key alone is not enough: Pinegrap AI's is `ai:<step id>` on every try.
- An open request of "Ask an agent" nobody took up is withdrawn before the box waits, so the agent does not do both tries.
- As the next job starts, the job before is asked again (`ws_flow_again_job()`): a proposal stored in the moment it failed stops the second try.

## What do the tries share?
- The token budget: the next job gets what the failed one left (`ws_flow_again_budget()`). The site's day and share count every job anyway.
- A list whose every record failed takes the same records again (`list_after` in the job's config), by hand too; its cursor stands behind them.
- By hand ("Try again") none of the reasons above is asked and the budget is whole: the owner decides.

## What does the run show?
- `data.earlier` of the step's result, kept through each wait: "Earlier tries: …", for who may change the flow. One job record for each job, the latest first ("Try 2").

## Which boxes do not try again?
- Task and Wait have no such setting. "Ask for approval": rejected, expired or withdrawn is an answer, not a failure; so is it for the approval an MCP or change box waits on. "Start a flow" waits for nothing, a webhook box is answered while it runs, and a table box waiting for its owner counts no try.

## Tests?
- `tests/workspace_flow_waiting_box_retry_test.php` (one row in memory). Tried on a sandbox: six processes settling one box at once wrote one try and one second job, three times over (confirmed 1, 2026-12-26).

Related: docs/memory/workspace/workspace-flows-retry-skip.md, docs/memory/workspace/workspace-flows-assist-jobs.md
