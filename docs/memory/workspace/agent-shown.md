---
name: agent-shown
description: How a registry agent shows (A4b2): the line under its waking message ("saw it · no answer needed", #8919), its tag and @ picker entry, kept off tasks, its own edits, two applications' lines kept apart
---

## Where is it?
- `includes/workspace/agent_shown.php` (loaded from ai.php), tests in `tests/workspace_agent_shown_test.php`.

## What does the message that woke it show?
- The line under a message names the agent: `ws_claude_request_state()` hands every row not Claude's (`ws_claude_request_is_claudes()`) to `ws_agent_request_state()`; an old `app:<id>` reads as `agent:<id>` (`ws_agent_request_line_value()`, #9594: it read "Claude could not do it").
- One line per agent the message woke, in the order they were asked, each the agent's newest request (#9188); an older `app:<id>` row and an `agent:<id>` one are one agent's line. The Activity list reads it so too (`ws_agent_request_state_value()`). `ws_agent_requests_by_message()` groups the rows (pure, tested here); `ws_claude_requests_map()` feeds it; the payload's `claude` is a list of states.
- `claudeStateNode()` (`workspace.js`) stacks one `claudeStateLine()` per state, each with its own Stop link. The poll, the AI and MCP kicks and the edit hold read `claudeWaiting()` over every state: an open request keeps the screen going though a later one on the message closed.

## What does a request closed without text show?
- Closed with `no_answer` (#8919, issue #8872, `workflow/decisions-made-workspace-19.md`): the line reads "@handle saw it · no answer needed" (Turkish "gördü · yanıt gerekmedi") with `bi-eye`, and the agent's 👀 stays on the asking message (added when it was never claimed). "answered", `bi-check2-circle` and ✅ only when the request left a reply.
- No column: `ws_agent_request_no_answer()` is `status = 'answered'` with no `reply_message_id` and no `note_reply` (`ws_agent_request_replied()`). The API's request object carries it as `no_answer` (boolean).

## When do two lines read as one author's group?
- `sameSender()` in `assets/js/workspace.js` (the `follow` rule, pure, `tests/workspace_message_follow_test.php`): same `sender_kind` and `sender.id`, and as every application, guest and outside mail sender has `id` 0, also the same `app_id`, `guest_id`, name (an OAuth client's proposal is drawn under the client's name) and, for a mail, address.
- Fixed (owner, 2026-11-11; #8812): the architect's line read as the continuation of the merging session's message.

## How is it tagged and picked?
- Its tag `<@app:N>` reads as `@handle` with its name (`ws_agent_tags()` into `ws_app_tag()`); a shared application reads as its key's agent: app agent first, then id order (`ws_agent_tags_of()`); the channel's @ picker offers the agents the channel allows first, as that tag (`ws_agent_picker_entries()` in `ws_channel_app_picker()`), so the pick wakes it under any rule.

## Is it an assistant a task goes to?
- `ws_assistants()` lists active app and model agents with an application (keys `agent:<id>`, `model:<id>`) for their name and picture, `delegate` false: the task drawer's list leaves them out (`ws_assistant_takes_tasks()`). `ws_task_delegate()` takes one for a task of a channel that allows it: [[agent-tasks]]. Its key counts as an assistant's (`ws_api_is_assistant()`), so it hands no task over.

## May it change its own messages?
- Own messages: `workspace.messages.update` and `.delete` take an active app agent's own key (no device, `ws_api_agent_own_app()`) for messages its application wrote (`ws_message_is_own()`, `$as_app` on `ws_message_edit*()` / `ws_message_delete*()`); the edit sets `edited_at`, so the edited mark shows. Any other application's key does the same for its own (`api/api-assistant-tool-routes.md`).

## What is not done?
- Seen live on dev (2026-11-10): the waiting line, the tag as `@mimar`, the @ list's entry. Typed `@mimar` wakes too, drawn as plain text. The marks its claim and answer leave on the message: `agent-key-trial.md`. An own-message edit with a real agent key: `agent-key-trial-2.md`.
