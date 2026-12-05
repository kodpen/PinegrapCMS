---
name: workspace-flows-assist-box
description: Flow box "Complete with an assistant" (kind assist): settings, checks, outcomes, outputs, Job and Outputs tabs, its tables (step 11.0.302)
---

## What is the box?
- "Complete with an assistant" (kind `assist`, group and palette group "Assistant" after People) hands Pinegrap AI, Claude or a model assistant a job: an instruction, memory texts, one record or a list, by proposals a person decides. Code `includes/workspace/flow_assist_box.php` (prefix `ws_step_assist_`), tests `tests/workspace_flow_assist_box_test.php`.
- Its jobs: `workspace-flows-assist-jobs.md`; its work card: `workspace-flows-assist-card.md`; its job record in the run view: `workspace-flows-assist-record.md`.

## Is it offered?
- Yes: in the palette and Pinegrap AI's catalogue while `ws_assist_ready()` (the tables exist); not in Quick setup's groups (`ws_flow_quick_kinds_left_out()`: its Job tab is set on the canvas). No flow template uses it.

## Which settings? (`ws_step_assist_normalize()`, the only reader)
- `assistant` `ai`, `claude` (`workspace-flows-assist-claude.md`) or `model:<id>` ('' none), `mode` single|list, `instruction` (4,000, values), `memory` {kind none|general|selected|one|tag, ids (20 at most, one for one), tag}, `channel_id` (report), `source` (a source key), `filters` ({kind, days}), `resume` true, `per_run` 20 (1-50), `skip_same` true, `closes_in` 24 (1-720). The list: `workspace-flows-assist-list.md`.
- The Limits and approval tab's keys (changes_max, time, steps, tokens, overlap, hours, live, quiet_nothing): `workspace-flows-assist-limits.md`; the constants of the file are their defaults and bounds.

## What does it check?
- Pure (`_problems()`): assistant, instruction, the entries or tag its memory choice names, report channel. With rights (`_check()`): an assistant of `ws_step_assist_assistants()` not `off` (Pinegrap AI while `ws_ai_ready()`, model assistants allowed in a channel the person writes in, Claude while its connection is set up), each memory entry there and readable, the general memory theirs, a channel they post in; over a list, a source whose kind the assistant's application may not read (`ws_step_assist_source_refusal()`).
- Tier as `agent`; not a role-3 member kind; in `ws_flow_kinds_workspace()`; values held from non-editors.

## Arrows and values?
- Outcomes `changed` Made changes, `nothing` Nothing to do, `question` Has a question, `partial` Left unfinished, `rejected` Rejected, `failed` Failed (+ always).
- Outputs: summary, report, items, titles, count, proposed, rejected, looked, skipped, left, tokens, duration, questions, answer (the assistant's last answer; `text` is every box's own field), error, card (the work card's message). The wait key is `assist:<job id>`.

## How does the canvas show it?
- Meta "<assistant> · One job · Proposes" (a list: "· N records ·"). The side panel's tabs are Job, Permissions, Limits and approval, Outputs (`sideTabs(canTry, kind)`); the outline shows the parts one under the other.
- Job: Who should do it (select; Pinegrap AI's "used / limit tokens today" as its end text), Instruction (value field), Memory (`pg-seg` None/General/Chosen/One/Tag, chosen entries as quiet chips with ×, the add row of the leave rules). Report to and a list's Most records are on the Limits and approval tab. Outputs: `pg-code-chip` rows, the arrows as toned `pg-pill`s.

## Which tables hold it?
- `ws_assist_jobs` (one row a run of a box: step, node, card, actor, assistant, mode, status, outcome, `config`, `log`, `summary`, counts, tokens, cursor, times; states queued, running, waiting, done, stopped, failed) and `ws_assist_items` (one a record: position, record, status, hash, request, note, question, answer; `idx_record` finds a record's last look). `assist_job_id` on `ws_ai_requests` and `ws_ai_changes` (0 none). VARCHAR states, never ENUM.
- Step `upgrade_2026_11_0_ws_assist_jobs()`, 11.0.302; both tables in `get_tables()`. Written by the jobs (`workspace-flows-assist-jobs.md`).

Related: docs/memory/plans/flows-assist-box.md, docs/memory/workspace/workspace-flows-adding.md
