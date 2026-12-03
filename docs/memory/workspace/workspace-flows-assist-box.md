---
name: workspace-flows-assist-box
description: Flow box "Complete with an assistant" (kind assist): settings, checks, outcomes, outputs, Job and Outputs tabs, the WS_ASSIST_READY gate, its tables (step 11.0.302)
---

## What is the box?
- "Complete with an assistant" (kind `assist`, group and palette group "Assistant" after People) hands Pinegrap AI or a model assistant a job: an instruction, memory texts, one record or a list, by proposals a person decides. Code `includes/workspace/flow_assist_box.php` (prefix `ws_step_assist_`), tests `tests/workspace_flow_assist_box_test.php`. Its jobs: `workspace-flows-assist-jobs.md`; the work card comes later.

## Is it offered?
- Only while `WS_ASSIST_READY` is true (false; `defined() || define()`, so a sandbox's config.php may define it true). False: in `ws_flow_kinds_not_offered()`, `steps.assist` of `ws_flow_js_config()` is false (the palette hides it), the graph check names "cannot be published yet" (`ws_step_assist_not_ready()`) and a run that meets it fails with that sentence.

## Which settings? (`ws_step_assist_normalize()`, the only reader)
- `assistant` `ai` or `model:<id>` ('' none), `mode` single|list, `instruction` (4,000, values), `memory` {kind none|general|selected|one|tag, ids (20 at most, one for one), tag}, `channel_id` (report), `source` (a source key), `filters` ({kind, days}), `resume` true, `per_run` 20 (1-50), `skip_same` true, `closes_in` 24 (1-720). The list: `workspace-flows-assist-list.md`.
- Limits are the constants of the file (`WS_ASSIST_*`, `plans/flows-assist-box-limits.md`).

## What does it check?
- Pure (`_problems()`): assistant, instruction, the entries or tag its memory choice names, report channel. With rights (`_check()`): an assistant of `ws_step_assist_assistants()` (Pinegrap AI while `ws_ai_ready()`, model assistants allowed in a channel the person writes in), each memory entry there and readable, the general memory theirs, a channel they post in.
- Tier as `agent`; not a role-3 member kind; in `ws_flow_kinds_workspace()`; values held from non-editors.

## Arrows and values?
- Outcomes `changed` Made changes, `nothing` Nothing to do, `question` Has a question, `partial` Left unfinished, `rejected` Rejected, `failed` Failed (+ always).
- Outputs: summary, report, items, titles, count, proposed, rejected, looked, skipped, left, tokens, duration, questions, answer (the assistant's last answer; `text` is every box's own field), error, card. The wait key is `assist:<job id>`.

## How does the canvas show it?
- Meta "<assistant> · One job · Proposes" (a list: "· N records ·"). The side panel's Settings tab is named Job and an Outputs tab follows it (`sideTabs(canTry, kind)`); the outline shows both parts one under the other.
- Job: Who should do it (select; Pinegrap AI's "used / limit tokens today" as its end text), Instruction (value field), Memory (`pg-seg` None/General/Chosen/One/Tag, chosen entries as quiet chips with ×, the add row of the leave rules), Report to (the flow's channel at first). Outputs: `pg-code-chip` rows, the arrows as toned `pg-pill`s.

## Which tables hold it?
- `ws_assist_jobs` (one row a run of a box: step, node, card, actor, assistant, mode, status, outcome, `config`, `log`, `summary`, counts, tokens, cursor, times; states queued, running, waiting, done, stopped, failed) and `ws_assist_items` (one a record: position, record, status, hash, request, note, question, answer; `idx_record` finds a record's last look). `assist_job_id` on `ws_ai_requests` and `ws_ai_changes` (0 none). VARCHAR states, never ENUM.
- Step `upgrade_2026_11_0_ws_assist_jobs()`, 11.0.302; both tables in `get_tables()`. Written by the jobs (`workspace-flows-assist-jobs.md`).

Related: docs/memory/plans/flows-assist-box.md, docs/memory/workspace/workspace-flows-adding.md
