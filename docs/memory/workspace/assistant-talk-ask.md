---
name: assistant-talk-ask
description: ws_messages.asked_place holds either the place a talk was asked from or the word unattended. Asking in a talk with an assistant: no name needed, refusals, the answer, the queue of a talk
---

## How does a line in a talk ask?
- `ws_message_ask_assistants()` hands a talk's line to `ws_talk_ask()` (`includes/workspace/assistant_talk_ask.php`) first: it asks the talk's assistant (`ws_channels.assistant`) as a followed one (`ws_claude_after_send()` / `ws_ai_after_send()` with `$followed`); no name is needed.
- A name of another assistant, an MCP alias or a registry agent written in the line asks nobody else (`ws_talk_ask_plan()` reads no words). An edit asks nobody (`ws_message_ask_added()`).
- `ws_ai_channel_allowed()`, `ws_claude_channel_allowed()` and `ws_model_channel_allowed()` say yes for a talk of their own assistant whatever its channel switches say, and no for another's.
- The request is an ordinary `ws_ai_requests` row with the talk's `channel_id` and the line's `message_id`; cards (`ws_ai_changes`) hang on it as in a channel.

## What refuses a line, and how is it said?
- A system line under the words (`ws_talk_ask_refusal()`): waiting requests at the limit (`WS_AI_PER_PERSON`, `WS_CLAUDE_PER_PERSON`, a channel's sentences), and for Pinegrap AI the licence's tokens for the day used up (`pg_ai_quota_view()`). Claude spends no licence tokens.
- An assistant not set up says its setup hint, as in a channel.

## How does the answer come back?
- As the talk's next line: not a reply (`parent_id` 0), with no `<@user:N>` mention, carrying its question's place (`ws_talk_answer_send()`), from `ws_ai_deliver()`, `ws_ai_finish_fail()`, Claude's `/answer` and `/fail`.
- Written through the talk's person, never the application's owner (`ws_assistant_writer()` → `ws_talk_answer_writer()`). Claude's key passes the gate only for that write: `ws_talk_answering()` opens `ws_talk_answer_reach()` around the check and send (`access.php`); a key's reads stay refused.
- No mention, so no inbox line; one bell line rings only while no Assistant is open (panel column, or Studio's Assistant tab in sight; `ui/assistant-panel-talk.md`).
- Architect (2026-12-19): the Studio's tab counts as open too, same stamp and time (#16917).

## Are two questions of a talk answered at once?
- No. A line written while Pinegrap AI or a model assistant works joins its request (`assistant-talk-line-while-working.md`). Of the requests that stay, the queued pick (`ws_ai_kick()`) leaves out a talk's request while an earlier one of it is open (`ws_talk_queue_free_sql()`); (`assistant-talk-ask-hunt.md`). Claude's list and dispatch do the same, and its claim answers 409 held (`ws_talk_request_waits()`).
- A talk's request is always the routine's, never the asker's own Claude session (`ws_talk_request_ids()` in `ws_claude_request_holders()`): a session writes as the asker.

## What place does a line carry?
- `ws_messages.asked_place` (`unattended`: `flow-message-brake.md`), a tag the server builds (`ws_talk_place_for()` from `ws_send`'s `place`, `place_screen`, `place_kind`, `place_id`): `panel[:<screen file>][ <#kind:id>]`, `studio[:<page id>]`, `canvas[:<file id>]`, `workspace`, `dashboard`. At most 100 characters.
- A screen is kept only when the server knows it (`ws_talk_place_screens()`); a record only of a kind a panel screen names, and only when the asker may open it. A tag sent whole is no place; `ws_message_send()` keeps only a tag `ws_talk_place_parse()` reads.
- A list's filter line stays in the words.

## What words does a place show?
- `ws_talk_place_label($tag, $viewer)`: "Orders" for a screen, "Order · <label>" for a record the viewer may open, its kind alone when they may not, "Studio · <page>", "Artifact Canvas · <file>", "Workspace", "Dashboard"; "Panel" for a screen with no name.
- Drawn as the talk's place line (`ui/assistant-panel.md`).

## Where is it tested?
- `tests/workspace_assistant_talk_asking_test.php`, `..._ask_hunt_test.php`, `tests/assistant_panel_test.php`; no database run.
