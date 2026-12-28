---
name: pinegrap-ai-workspace-writes-more
description: Pinegrap AI proposes a table row, a flow switched or run, a plan item, a memory entry, an e-mail answer (a send always asks); permissions; Claude's routes
---

## What can Pinegrap AI write here?
- Through `propose_change`, as kinds of `ws_change_types()` added by `ws_ai_wk_kinds()` (`includes/workspace/ai_ws_kinds.php`, loaded from `ai.php`), each only where its module is there. The person who asked applies it in their own name, with the module's own check (`ws_ai_wk_check()`).
- `table_row` create (table_id, cells) and update (cells): cells is a JSON object of column name => value, as read_record names them; a status by label or key. Written by `ws_wtable_row_create()` / `ws_wtable_row_update()` on the row's revision at apply time.
- `flow_state` update: `live` false pauses a live flow, true resumes a paused one (its owner only, `ws_flow_resume_check()`); `run` true starts a run of a live flow as the person who applies it (`ws_flow_run_start()`). One move a change (`ws_ai_wk_flow_refusal()`).
- `plan_item` create: kind, title, note, start_date, end_date, all_day, start_time, end_time, about the person who applies it (`ws_event_save()`). Its update and delete: `assistant-plan-writes.md`.
- `memory` create: channel_id, title, text, tags; checked and written by `ws_memory_check()` / `ws_memory_save()` as the person.
- `mail_reply` create: conversation_id, text, send. Without send it is a draft (`ws_mail_draft_insert()`, naming Pinegrap AI on the Drafts view); with send it goes now through `ws_mail_reply_send()`, to the customer alone. The card names the conversation, the mailbox, the address and who is not copied in; a newer e-mail or another address since the proposal refuses the send (`change_mail_card.php`, [[assistant-mail-hunt]]).
- `mail_state`: an e-mail conversation's status and holder, `pinegrap-ai-mail-state.md`.

## Which are ever applied without asking?
- A flow run (`run`) and a mail sent (`send`) are tier 3 fields of their kind: no leave applies them and no card undoes them (`ws_change_tier()`, `ws_talk_leave_may()`). Owner (2026-12-20, plan pinegrap-ai-claude-parity): what cannot be undone asks every time.
- The five kinds are classed `may` in `ws_talk_leave_kinds()`; a switch, a row, a plan item, a memory entry and a draft may go at once under a leave.

## How does a record become proposable?
- An update needs the id read first: read_flow marks each flow it gives as `flow_state:ID`, read_record and search_records each table row as `table_row:ID` (`ws_ai_seen_record()`). read_module marks each plan item it gives. A memory entry is only made, so nothing is read first; an answer is made too, but its conversation must have been listed or read (`ws_ai_mk_reply_guessed()`): a made-up number would write to another customer.

## Which permission does it ask?
- `ws_ai_wk_scopes()`: table_row, flow_state, memory and mail_reply workspace:read and workspace:write; plan_item tasks:read and tasks:write; a send workspace:mail_send on top. Without one, `ws_ai_wk_scope_refusal()` answers propose_change with the permission, the Pinegrap AI row of Site Settings > Assistants and agents and Claude's insufficient_scope hint.

## What does Claude use?
- Its routes: `workspace.table_rows.create` / `.update`, `workspace.flows.pause`, `workspace.plan_items.create`, `workspace.memory.create`, `workspace.mail_drafts.create` / `.send`, `workspace.mail_conversations.reply`. An application key may not resume or run a flow; Claude proposes those with `workspace.changes.propose`, which takes all five kinds.

## What is left out?
- Deleting a row, a memory entry or a draft: never proposed. Changing a memory entry: not proposed yet.

Related: docs/memory/plans/pinegrap-ai-claude-parity.md, assistant-job-leave.md, agent-risk-tiers.md, workspace-record-changes.md
