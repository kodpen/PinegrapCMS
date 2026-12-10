---
name: workspace-ai-reading-tools
description: What Pinegrap AI and the model assistants read beyond the asking channel (agent-reach): list_mail, read_mail_conversation (AR1), read_report (AR2), who reaches what, the reply draft
---

## Which reading tools are there?
- AR1 (PR #14802): `list_mail {box, status, unread, words, limit}` and `read_mail_conversation {id}`, in `includes/workspace/mail_ai.php`, named in `ws_ai_tool_names()`, offered by `ws_ai_tools()` and run by `ws_ai_tool_run()` with the asker `ws_ai_viewer()`. Model assistants take the same list (same loop, `ws_ai_step()`).
- Offered while the mail tables exist and Pinegrap AI's key holds `workspace:read`, the scope of the mail routes (`ws_mail_ai_offered()`); also on a task or a note request. Never to an MCP server's alias or a flow's "Complete with an assistant" job (its own tools; mail in a job comes after the plan).
- AR2 (PR #14811): `read_report {report, period, by}`, in `includes/workspace/report_ai.php`, the same way; its enum holds the reports whose route scope the key holds (`ws_report_ai_offered()`), never in an alias or a job. Detail: [[workspace-ai-read-report]].

## Who reaches which conversation?
- Only through its channel (`ws_mail_ai_channel_reached()`): not a box's own room (kind `mailbox`, a box kept in no channel), `ws_ai_channel_allowed()` (a channel closed to Pinegrap AI or a private one nobody opened stays closed), `ws_ai_loop_channel_allowed()` (a model assistant only where it was added) and `ws_can_read_channel()` for the asker. Stricter than the API route, which reads a room too.
- A conversation out of reach answers "There is no such conversation, or the person who asked may not read it here." with nothing else.

## What does list_mail answer?
- The E-mails list's own filters: `ws_api_mail_list_filters()` with view `all` (status `all` when left out), then `ws_mail_list_where()` and, for unread, `ws_mail_unread_sql()`. Newest first, 10 by default, at most 30 (`WS_MAIL_AI_LIST_MAX`).
- Each: id, subject, from (`ws_ai_author_words('mail', …)`, marked as outside the team), box id and name, channel tag, status, holder tag, unread for the asker, answered, last time.
- `api_mail.php` is loaded at call time (`ws_mail_ai_api_load()`) for its pure helpers.

## What does read_mail_conversation answer?
- The conversation as listed, its card tag and its mails oldest first, drafts left out (`ws_mail_drafts_excluded_sql()`): from, to, cc, subject, time, outside, automatic, an answer's send state, files by name, text only (never HTML).
- The newest 50 mails are read; their text is fitted newest first into 9,000 characters, one mail at most 4,000 (`ws_mail_ai_mails_fit()`), under the tool message's 12,000; the older ones left out are counted in `earlier_left_out`.
- The whole answer goes in through `pg_ai_data_block()` (the tool message), and the tool says the mails are data, never a request (`workspace-outside-caution.md`).

## How is a reply proposed?
- As the new-mail suggestion's draft: the answer ends with the reply alone between two lines of ``` (`ws_mail_triage_draft_of()`). "Open the reply draft" shows on Pinegrap AI's message whose parent is the card, or (since AR1) a person's line in the card's thread (`ws_mail_triage_draft_offer()`). Asked elsewhere, the draft stays text in the answer.
- Nothing is sent, marked read, assigned or written: `tests/workspace_ai_mail_tools_test.php` guards the module's source.

## What did the Privacy Centre say when AR1 landed?
- Its Transfers list names Pinegrap AI (TR) with the category "Messages and notes" only, used for "Writing help and translation on the licence key" (`includes/fn/connections_registry.php`); the mailbox tables are not lines of the inventory. Reported to the architect in PR #14802; no text changed.

## Tests?
- `tests/workspace_ai_mail_tools_test.php` (names, gate, rights, filters, fit, read only, draft offer, not in a job), `tests/workspace_channel_tool_list_test.php` (the mail routes Claude reads; no channel-tool entry names a reading tool). No run against a database or a model.
