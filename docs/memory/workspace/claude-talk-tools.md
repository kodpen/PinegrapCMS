---
name: claude-talk-tools
description: Claude's halves of the talk tools (PP18): POST …/document (write_document), POST …/work (the work list), the report link button, the brief's line, the register's talk family
---

## What did only Pinegrap AI have?
- In a person's talk: a document card (`write_document`), the work list under an answer (a row per tool call) and a report's link button (a `read_report` row). Claude's answers had none of them (`plans/pinegrap-ai-claude-parity-steps-5.md`, PP18).

## Which routes does Claude have now?
- `includes/workspace/api_claude_talk.php`, rows in `ws_claude_api_routes()`; Claude's key and the asker's own session (`ws_api_claude_session_routes()`), not MCP, `dry_run`, only for an open request of a talk (`ws_api_claude_talk_request()`, 409 otherwise); `document` serves a channel's and a task's request too (`assistant-channel-made-cards.md`, `assistant-task-made-cards.md`).
- `POST /workspace/claude/requests/{id}/document` (title ≤ 120, text ≤ 20,000): `ws_talk_document_write()`, the same work file, plus the "Wrote a document" row.
- `POST /workspace/claude/requests/{id}/work` (steps, ≤ 10 a call): each `{kind, ok, report, page_id, from, to}` becomes the row of a Pinegrap AI tool (`ws_claude_talk_work_kinds()`: read → read_record, search → search_records, report → read_report, proposal → propose_change), so the rows read alike.
- `POST …/{id}/questions`, for the talk alone and Claude's key alone: `claude-job-questions.md`.
- `POST /workspace/claude/requests/{id}/voice`: a voice message the person asked for (`workspace-voice-own-talk.md`).

## When does a report step give a link button?
- Only when done and its key is one `ws_claude_talk_reports()` gives: offered to Pinegrap AI for the request (`ws_report_ai_offered()`), opened by the asker's own scopes (`ws_report_ai_scopes()`), with a screen in `ws_talk_report_screens()`. Otherwise the row stays, with no button.
- Screen links and tagged records get their buttons from the answer's words, as before; no step needed.

## Who draws them?
- `ws_talk_extras()` reads every request's work file by `reply_message_id`, Claude's too: the same cards, rows and buttons for either assistant. No script or screen changed.

## What does Claude's brief say?
- The talk's told parts (`ws_talk_told_parts()`, Claude only) add `ws_claude_talk_tools_told()`; the routine's instructions (`ws_claude_routine_text()`) name both routes beside the picture route.

## Where is it in the register?
- `ai_parity.php` family `talk`: the talk, card, document and work routes; tools read_talk, read_card, write_document, ask_person. The register's test takes a tool of a group of `ws_ai_tool_groups()` as given too.

## Tests?
- `tests/claude_talk_tools_test.php`, `tests/workspace_ai_parity_test.php`.
