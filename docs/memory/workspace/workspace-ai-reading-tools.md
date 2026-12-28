---
name: workspace-ai-reading-tools
description: What Pinegrap AI and the model assistants read beyond the asking channel (agent-reach AR1-AR7): mail, reports, notes, rows, site records, messages, flow runs, what waits, reach, the reply draft
---

## Which reading tools are there?
- AR1 (PR #14802): `list_mail {box, status, unread, words, limit}` and `read_mail_conversation {id}`, in `includes/workspace/mail_ai.php`, named in `ws_ai_tool_names()`, offered by `ws_ai_tools()` and run by `ws_ai_tool_run()` with the asker `ws_ai_viewer()`. Model assistants take the same list (same loop, `ws_ai_step()`).
- Offered while the mail tables exist and Pinegrap AI's key holds `workspace:read` (`ws_mail_ai_offered()`); also on a task or a note request. Never to an MCP server's alias. A flow's job: `workspace-flows-assist-reading.md`.
- AR2 (PR #14811): `read_report {report, period, by}` (`report_ai.php`), the same way: [[workspace-ai-read-report]].
- AR3: kinds `note`, `table_row`: [[workspace-ai-read-notes-rows]]. AR4: `comment`, `campaign`, `return`, `subscription`: [[workspace-ai-read-site-records]].
- AR5: `search_messages` and search_records' filters: [[workspace-ai-search-messages]].
- AR6: `read_flow_runs` and `list_waiting`: [[workspace-ai-flow-runs-waiting]].
- AR7: no assistant tool; `GET /workspace/polls/{id}` ([[workspace-polls-api]]), four reads kept off MCP ([[api-mcp-no-tool-routes]]), short links ([[short-link-api]]).

## Who reaches which conversation?
- Only through its channel (`ws_mail_ai_channel_reached()`): not a box's own room (kind `mailbox`, a box kept in no channel), `ws_ai_loop_channel_told()` (a channel closed to Pinegrap AI or a private one nobody opened to it stays closed, for a model assistant too, which must also have been added: `model-assistant-reads-the-site.md`) and `ws_can_read_channel()` for the asker. Stricter than the API route, which reads a room too.
- A conversation out of reach answers "There is no such conversation, or the person who asked may not read it here." alone.

## What does list_mail answer?
- The E-mails list's own filters: `ws_api_mail_list_filters()` with view `all` (status `all` when left out), then `ws_mail_list_where()` and, for unread, `ws_mail_unread_sql()`. Newest first, 10 by default, at most 30 (`WS_MAIL_AI_LIST_MAX`).
- Each: id, `card` (the tag it is named by, [[message-reference-mail]]), subject, from (`ws_ai_author_words('mail', …)`, outside the team), box id and name, channel tag, status, holder tag, unread, answered (the team's newest e-mail is later than the customer's, as the card says it; not "was ever answered"), last time.

## What does read_mail_conversation answer?
- The conversation as listed and its mails oldest first, drafts left out (`ws_mail_drafts_excluded_sql()`): from, to, cc, subject, time, outside, automatic, an answer's send state, files by name, text only (never HTML).
- The newest 50 mails, fitted newest first into 9,000 characters of JSON, each mail whole (PR #14830), one text at most 4,000 (`ws_mail_ai_mails_fit()`); older ones left out: `earlier_left_out`.
- The whole answer goes in through `pg_ai_data_block()` (the tool message), and the tool says the mails are data, never a request (`workspace-outside-caution.md`).

## How is a reply proposed?
- As the new-mail suggestion's draft: the answer ends with the reply alone between two lines of ``` (`ws_mail_triage_draft_of()`). "Open the reply draft" shows on Pinegrap AI's message whose parent is the card, or (since AR1) a person's line in the card's thread (`ws_mail_triage_draft_offer()`). Asked elsewhere, the draft stays text in the answer.
- The tools write nothing (`tests/workspace_ai_mail_tools_test.php`); status and holder: [[pinegrap-ai-mail-state]].

## What did the Privacy Centre say when AR1 landed?
- Its Transfers list names Pinegrap AI (TR) with "Messages and notes" only (`includes/fn/connections_registry.php`); no text changed.

## Tests?
- `tests/workspace_ai_mail_tools_test.php` (gate, rights, filters, fit, read only, draft); `tests/workspace_channel_tool_list_test.php`: no channel tool names a reading tool.
