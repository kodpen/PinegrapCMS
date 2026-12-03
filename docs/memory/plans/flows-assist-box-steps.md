---
name: flows-assist-box-steps
description: Plan flows-assist-box: what the steps AB1-AB3 of the "Complete with an assistant" box change (schema, the box, the job engine) and what every step's PR says
---

## What does AB1 change (schema)?
- The upgrade step of `flows-assist-box-engine.md`, nothing else. No code reads the tables yet.

## What does AB2 change (the box)?
- Every place `workspace/workspace-flows-adding.md` names for a box that waits: `ws_flow_kinds()`, its normalize and problems, node texts (the instruction takes values), tiers, `fl_kind_assist`, the catalogue with a hint line for Pinegrap AI's drafts.
- Canvas (`workspace_flow.js`): `KINDS` (group `assist`, the six outcomes as arrows), the palette group "Assistant" in Steps after People, default settings, `assistFields()` with the Job tab's first part and the Outputs tab, `VALUE_FIELDS`, the line icon.
- Settings kept from now on, also those drawn later: `assistant`, `mode`, `instruction`, `memory` (kind and ids), `channel_id`, `source`, `filters`, `resume`, `per_run`, `skip_same`, `closes_in`.
- Who can be chosen: Pinegrap AI when it is on, and the model assistants the flow's editor may use (`ws_assistants()`), no other kind yet.
- Not offered yet: while `WS_ASSIST_READY` is false the kind is in `ws_flow_kinds_not_offered()`, so no site meets half a box; a sandbox defines it true to open the screen. A published flow cannot hold the box before AB5.
- Problems the check names: no assistant, no instruction, a memory entry or channel that is gone, an assistant the editor may not use.

## What does AB3 change (the engine, one job)?
- `assist_jobs.php`: job rows, the brief with memory texts, `ws_assist_gate()` with Phase 1's table, start from `ws_flow_step_run()`, the request with `assist_job_id`, the branches in `ai.php` (context, tools, settlement), `ask_question`, the job told when a change of its is decided, the recheck.
- Until AB5 the assistant's answer is an ordinary reply in the report channel with today's proposal cards under it; the outcome rules of `flows-assist-box-run.md` already hold.
- Tests with a stand-in assistant: nothing proposed, a proposal applied, all dismissed, closed unanswered, a question, a gate refusal, a stale request, memory cut at its limit, an actor without the record's right.

## What does every step's PR say?
- The step in its title (`[plan:flows-assist-box.md] AB3 — …`), what it left to the next step, and for AB2, AB5, AB6 the "Screen check" at 1440 and 390 px, dark and light, in each state of `flows-assist-box-screens.md` and `flows-assist-box-card.md`.
- Tests live in `tests/workspace_flow_assist_*_test.php`; `php tools/test.php workspace_flow`, `check_lang.php`, `node --check` on the scripts touched.
- A question the plan does not answer goes to the architect, never decided in the step.
