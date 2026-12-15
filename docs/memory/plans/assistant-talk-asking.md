---
name: assistant-talk-asking
description: Plan assistant-talk, step AT2 in detail: a line sent into a talk asks its assistant with no name written, the answer comes back as a line, the place each line carries and the words a place shows
priority: 6
---

## How does a line ask?
- A line sent into a talk asks the talk's assistant, with no name written: the road a discussion that follows an agent uses (`ws_message_ask_assistants()`, `$follows`). A name of another assistant written in the line asks nobody else: the line says who it goes to.
- `ws_ai_channel_allowed()` and `ws_claude_channel_allowed()` say yes for a talk of their own assistant, whatever the channel switches (`ai_access`) say, and no for the other's.
- The request row is an ordinary `ws_ai_requests` row with the talk's `channel_id` and the line's `message_id`; `ws_ai_deliver()` writes the answer as the talk's next line. Cards (`ws_ai_changes`) hang on that request as in a channel.
- A request while one of the talk runs is queued behind it; the person's waiting-request limit and the assistant's daily tokens refuse with their own sentences, drawn as a quiet line under the person's words.

## What place does a line carry?
- Each line sent from a screen carries where it was asked, in the column AT1 adds: a short tag the server builds, never the browser (`panel:<screen file>`, `studio:<page id>`, `canvas:<file id>`, `workspace`, `dashboard`), and with it the record's tag (`pg_panel_ask_subject()`). Only a screen the server knows and a record the asker may open are kept.
- A list's filter line (`pg_panel_ask_view()`) is not part of the place: the browser sends it as free text, so it stays in the line's own words, as before.
- `ws_talk_place_label($tag)` gives the words a place line shows ("Orders", "Studio · Home page"), read with the viewer's rights: a record they may no longer open shows its kind only.
- An answer carries its question's place.

## What must not be skipped?
- Search first: every caller of `ws_message_ask_assistants()`, `ws_ai_channel_allowed()`, `ws_claude_channel_allowed()` and `ws_ai_deliver()`.
- `tests/workspace_assistant_talk_asking_test.php`: a line asks one assistant; another name in it asks nobody else; the place never taken from the browser; a place label for a record the viewer may not open; each refusal's sentence.
- `workspace/assistant-talk-asking.md` is written.

## Done when?
- The tests pass, and a talk asked from a test page is answered by both assistants on a sandbox (the PR says how it was tried).
