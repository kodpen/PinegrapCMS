---
name: workspace-flows-assist-second
description: The assistant box's second assistants (fallback, second): keys, checks, the review request, verdicts kept, a row set aside never applied without a person, a job it did itself
---

## Where is it?
- `includes/workspace/assist_second.php` (loaded after `assist_agents.php`), the canvas part `assets/js/workspace_flow_assist_second.js` (`window.PGWsFlowAssistSecond`, in `workspace_flow.min.js` after the outside sources' file); tests `tests/workspace_assist_second_test.php`.

## Which keys does the box keep?
- `fallback` {assistant, after}: another assistant value than the box's own ('' none, the default), `after` minutes 15 (5-120; the select offers 5, 10, 15, 30, 60, 120). `second` {assistant}: '' ("None") by default, never the box's own assistant.
- Both are checked as the box's assistant is in `ws_step_assist_check()` (`ws_assist_second_refusal()`): offered and not dimmed, allowed in the report channel, sent records by the site's `outside`.
- The Job tab draws "If it does not answer" and "Second pair of eyes · Limits tab" under "Who should do it"; the Limits tab draws the same `second` as the first field of Decisions, "Second pair of eyes (an assistant looks first)".

## When does a job pass to the second assistant?
- `workspace-flows-assist-fallback.md`.

## How does the second pair of eyes look?
- After an answer of the job that left proposals pending (`ws_assist_answered()`), `ws_assist_second_ask()` writes one review request: `agent` the second, `note_text` `[second pair of eyes] #12 #13` (the mark tells it apart, `ws_assist_second_is()`), no schema change.
- Until it answered nothing of that answer is applied at once; the job does not wait for decisions.
- Hand-over (`ws_assist_second_handover_text()`): the instruction and its values, each record as the actor reads it and each proposal as data blocks, one line a proposal "#<n> suitable" / "#<n> not suitable: <reason>". Pinegrap AI and model assistants get `answer`, `fail`, `search_records`, `read_record` only; Claude and the agents get it from their brief route without a job token; an MCP agent's json changes are dropped.
- The answer (`ws_assist_second_verdicts()`) is kept in `config.second_seen` {id: {ok, reason}} and a `second` log line each. Suitable: applied at once where the gate says apply. Not named clearly, not suitable, or a review that failed or ran out of time: set aside with its reason.
- Its tokens count in the job's budget.

## What does a row set aside do?
- The card row adds "Second pair of eyes: suitable" or "not suitable · \"<reason>\"" ("looking" meanwhile); a row set aside keeps only "See the difference" and the pill "Kept aside" (Turkish "Ayrıldı"; "Set aside" was taken by a button). It is decided in the difference drawer.
- Never applied at once, by "When the time ends: Apply" (`ws_assist_second_close_filter()` in `ws_assist_decide_close()`) or by Approve all.

## What if the fallback is the second pair of eyes itself?
- Both may name the same assistant (the save is not refused); with no hand-over the second reviews as usual.
- Once the job passed to it (`config.passed.to` = the raw `second` = the job's assistant, not refused), `ws_assist_second_did_job()`: no review, `ws_assist_apply_at_once()` and `ws_assist_second_may_apply()` refuse, so neither at once nor "When the time ends: Apply". Not "Kept aside": one by one and Approve all apply them.
- The card's line adds "<name> is also the second pair of eyes and did the job itself; a person decides…"
- Why: the job's settings, normalised against the new assistant, dropped `second`, so its proposals were applied unreviewed (#14442, PR #14507). A different fallback is unchanged: the second still reviews.

## What could not be tried?
- No live Claude routine or MCP agent did a review (stub assistants only).

Related: docs/memory/workspace/workspace-flows-assist-fallback.md, docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/workspace-flows-assist-agents.md, docs/memory/workspace/workspace-flows-assist-claude.md
