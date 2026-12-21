---
name: assistant-channel-tools
description: An assistant's actions in the request's channel (PP6, #17192): pin, react, its own messages, summary, topic; the asking-words gate, the rule, Claude's channel route, what stays out
---

## Why?
- #17192: asked to deal with the pinned message, Pinegrap AI said it had no tool for it, and Claude's key could not pin either: the pin routes take only the person's own session. Plan `pinegrap-ai-claude-parity` step PP6, "Both ways" (`workflow/decisions-made-product-272.md`).

## What can it do?
- Pinegrap AI's tools (`ws_ai_channel_tool_actions()`): `pin_message`, `unpin_message`, `react_message`, `post_message`, `edit_message`, `delete_message`, `set_channel_summary`, `set_channel_topic`.
- Claude: `POST /workspace/claude/requests/{id}/channel` (`action` pin, unpin, react, post, edit, delete, summary, topic), Claude's key only, not MCP. 422 on `action` for a refusal, 409 once closed. Its instructions (`claude.php`) name the route.
- Both go through `ws_ai_channel_act()`, so one rule binds both.

## When is it allowed?
- Only in the channel or discussion the request was asked in: never a talk, a task, a note, a flow's job or an MCP alias (`ws_ai_channel_of_request()`).
- Only when the asking message asks in so many words: a stem of `ws_ai_channel_stems()` at the start of a word (`ws_ai_channel_asked()`).
- The short English stems of `ws_ai_channel_whole_words()` (pin, unpin, like, post, send, edit, fix) ask only as a whole word or with an English ending (pinned, likes, fixes): as bare stems "pin" matched "Pinegrap", "post" the Turkish "posta", "edit" "editor" (bug hunt 2026-12-21). Pinegrap AI is offered only the tools whose words are there, and the rule asks again on each call.
- `ws_ai_channel_rule()` (pure) refuses with: not_asked, no_channel, talk, archived, thread (pin, unpin and topic in a discussion), cannot_post (the asker may not post there), cannot_manage (topic: the asker must own the channel), no_writer, not_found, not_pinnable, not_pinned (an unpin naming a message other than the pinned one), not_own (edit and delete: the assistant's own messages only), empty, command (text starting with /).

## Whose rights, whose name?
- A pin, the summary and the topic are done as the asker, through `ws_channel_pin_message()`, `ws_channel_set_summary()` and `ws_channel_update()`.
- The topic is set as one line: `ws_ai_channel_topic_text()` makes line breaks and runs of spaces one space and cuts at 255 characters, as Channel settings' one-line input keeps it.
- The pin's line names both: "Pinegrap AI pinned a message to the top of the channel, asked by @person." (`$by` of `ws_channel_pin_message()`).
- An emoji, a post, an edit and a delete are the assistant's own words: written through `ws_assistant_writer()` with the assistant's application id.

## What stays out?
- Polls: the owner keeps them from the assistants (`not_for` assistants in `ws_channel_tools()`, the register's `question` family).
- A scheduled message: posted later in the person's own name, so person-only for both; Pinegrap AI drafts a scheduled flow with `propose_scheduled_action` instead.
- A message in another channel: neither assistant (Claude's write hold, `ws_claude_write_hold_rule()`).
- A delete takes only the assistant's own message and only when the asking message asks for it: that request is the ask the leave card's "cannot be undone" rule wants (`assistant-job-leave.md`).

## Tests?
- `tests/workspace_ai_channel_tools_test.php`.
