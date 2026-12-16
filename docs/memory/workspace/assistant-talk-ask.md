---
name: assistant-talk-ask
description: Asking in a person's talk with an assistant: the talk's own assistant asked with no name, refusals, the answer as the next line through its person, one question at a time, the place tag and its words
---

## How does a line in a talk ask?
- `ws_message_ask_assistants()` hands a talk's line to `ws_talk_ask()` (`includes/workspace/assistant_talk_ask.php`) before any assistant is asked by name: it asks the talk's assistant (`ws_channels.assistant`) as a followed assistant, `ws_claude_after_send()` / `ws_ai_after_send()` with `$followed`, so no name need be written.
- A name of another assistant, an MCP alias or a registry agent written in the line asks nobody else (`ws_talk_ask_plan()` reads no words). An edit asks nobody (`ws_message_ask_added()`).
- `ws_ai_channel_allowed()` and `ws_claude_channel_allowed()` say yes for a talk of their own assistant whatever `ai_access` / `claude_access` say, and no for the other's.
- The request is an ordinary `ws_ai_requests` row with the talk's `channel_id` and the line's `message_id`; cards (`ws_ai_changes`) hang on it as in a channel.

## What refuses a line, and how is it said?
- Said by `ws_talk_ask_refusal()` as a system line under the person's words: the person's waiting requests at the limit (`WS_AI_PER_PERSON`, `WS_CLAUDE_PER_PERSON`, a channel's sentences), and for Pinegrap AI the licence's tokens for the day used up (`pg_ai_quota_view()`). Claude spends no licence tokens.
- An assistant not set up says its setup hint, as in a channel.

## How does the answer come back?
- As the talk's next line: not a reply (`parent_id` 0), with no `<@user:N>` mention, carrying its question's place (`ws_talk_answer_send()`), from `ws_ai_deliver()`, `ws_ai_finish_fail()`, Claude's `/answer` and `/fail`.
- Written through the talk's person, never the owner of the assistant's application (`ws_assistant_writer()` → `ws_talk_answer_writer()`). Claude's key passes the talk's gate only for that one write: `ws_talk_answering()` opens `ws_talk_answer_reach()` for the talk around the check and the send (`access.php`); every read by a key stays refused.
- No mention means no inbox line, bell or push for an answer. The bell once while the asking panel is closed needs the panel's open state and is not built yet.

## Are two questions of a talk answered at once?
- No. Pinegrap AI answers one request at a time site-wide. Claude's list and dispatch leave out a talk's request while an earlier one of the same talk is queued, sent or running (`ws_talk_queue_free_sql()`), and its claim answers 409 held (`ws_talk_request_waits()`).
- A talk's request is always the routine's, never the asker's own Claude session (`ws_talk_request_ids()` in `ws_claude_request_holders()`): a session writes as the asker.

## What place does a line carry?
- `ws_messages.asked_place`, a tag the server builds (`ws_talk_place_for()` from `ws_send`'s `place`, `place_screen`, `place_kind`, `place_id`): `panel[:<screen file>][ <#kind:id>]`, `studio[:<page id>]`, `canvas[:<file id>]`, `workspace`, `dashboard`. At most 100 characters.
- A screen is kept only when the server knows it (`ws_talk_place_screens()`: the panel search's screens, `pg_assistant_panel_kinds()`, `_view_screens()`); a record only of a kind a panel screen names, and only when the asker may open it. A tag sent whole is no place; `ws_message_send()` keeps only a tag `ws_talk_place_parse()` reads.
- A list screen's filter line stays in the line's words, as the drawer sends it: it is the browser's text and does not fit the column.

## What words does a place show?
- `ws_talk_place_label($tag, $viewer)`: "Orders" for a panel screen, "Order · <label>" for a record the viewer may open, its kind alone when they may not, "Studio · <page>", "Artifact Canvas · <file>", "Workspace", "Dashboard"; "Panel" for a screen with no name.
- No screen draws it yet.

## Where is it tested?
- `tests/workspace_assistant_talk_asking_test.php`. Not tried on a database or a sandbox: the request rows, the answer through Claude's routine and the queue.
