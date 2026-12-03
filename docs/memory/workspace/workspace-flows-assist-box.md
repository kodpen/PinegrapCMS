---
name: workspace-flows-assist-box
description: The flow box "Complete with an assistant" (kind assist): schema (step 11.0.302), the box's settings, checks, outcomes, outputs, Job and Outputs tabs (#13109); not offered until WS_ASSIST_READY
---

## What is the box?
- "Complete with an assistant" (kind `assist`, `flow_assist_box.php`) hands Pinegrap AI or a model assistant a job: one record or a list to look at and complete by proposals a person decides. The job engine and work card come in later steps.

## Is it offered?
- Not while `WS_ASSIST_READY` is false (defined false in the module; a sandbox sets it true in `data/config.php`): `ws_flow_kinds_not_offered()` lists `assist`, Pinegrap AI's catalogue leaves it out, the canvas gets `steps.assist` false and its palette holds it out.
- `ws_step_assist_check()` refuses it at its end while `ws_step_assist_runs()` is false, so a flow holding it is never published and no run meets it ("cannot run yet; keep the flow as a draft").

## Which settings does it keep? (`ws_step_assist_normalize()`)
- `assistant` `ai` or `model:<id>` ('' none); `mode` `single`/`list`; `instruction` (4,000, takes values); `memory` {`kind` none/general/selected/one/tag, `ids` (20 for selected, 1 for one), `tag`}; `channel_id` (the work card's, the flow's home at first); `source` (`form:12`, `page`), `filters` [{key review_due/not_looked/changed, days}], `resume`, `per_run` (1-50, 20), `skip_same`, `closes_in` (1-720, 24). The list settings are kept whatever the mode.
- Memory kinds: general hands over the general memory's live entries, tag the entries with the tag in the general memory and the report channel's.

## What does the check name?
- Pure (`ws_step_assist_problems()`): no assistant, no instruction, no report channel, selected/one with no entry, tag with no tag.
- With the owner's rights (`ws_step_assist_reach_problem()`): an assistant not in `ws_step_assist_assistants()`, a channel they cannot post in, a memory entry gone, expired or out of reach.

## Who may be chosen?
- `ws_step_assist_assistants($viewer)`: Pinegrap AI while `ws_ai_ready()`, with today's quota as "12,400 / 50,000 tokens today"; each active model assistant allowed in a channel the person may post in, with its month's tokens when it has a limit. No Claude, app or MCP agent yet.
- Memory offered: live entries of the general memory (who keeps it) and of channels the person reads, 300 at most (`ws_step_assist_memory_offered()`).

## Outcomes and outputs?
- Arrows: `changed` Made changes, `nothing` Nothing to do, `question` Has a question, `partial` Left unfinished, `rejected`, `failed`, and always.
- Outputs (`ws_step_assist_outputs()`): summary, report, items, titles, count, proposed, rejected, looked, skipped, left, tokens, duration, questions, `answer` (the plan's `text`: a step's own `text` would fill it on failure), error, card. `ws_step_assist_answers($job, $items)` maps a finished job to them (50 items, 16 KB). Held from non-editors.
- Tier 1 like `agent` while it only proposes; not a role-3 kind; needs the Workspace.

## How is it drawn?
- Palette group "Assistant" (`assist`) in Steps after People, no rail button; violet as People, face washed violet; icon a sparkle with a tick.
- Side panel tabs Job (the settings tab renamed), Outputs, Connections, Try. Job: Who should do it (counter beside), Instruction, Memory segmented choice with entry chips and "Add an entry", Report to. Outputs: each output's key and label, the arrows with a toned dot.

## Which tables hold its jobs?
- `ws_assist_jobs` and `ws_assist_items`, `assist_job_id` on `ws_ai_requests` and `ws_ai_changes` (`upgrade_2026_11_0_ws_assist_jobs()`, 11.0.302); nothing writes them yet. Columns: `docs/memory/plans/flows-assist-box-engine.md`.

Related: docs/memory/plans/flows-assist-box.md, tests/workspace_flow_assist_box_test.php
