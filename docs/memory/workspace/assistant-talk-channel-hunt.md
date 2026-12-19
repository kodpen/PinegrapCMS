---
name: assistant-talk-channel-hunt
description: Bug hunt of the "Remember" choice when Pinegrap AI or Claude is named in a channel: what was read, the fault fixed, what holds
---

## What was read?
- `includes/workspace/assistant_talk_channel.php` whole; its callers for reading: `ws_send` / `ws_edit` and `ws_talk_memory_*` in `includes/workspace/actions.php`, `ws_message_ask_assistants()` / `ws_message_ask_added()` (`messages.php`), `ws_ai_after_send()`, `ws_claude_after_send()`, `memoryAsk()` / `memoryCardNode()` / `drawTalkMemory()` in `workspace.js`, Claude's `/talk` route and Pinegrap AI's `read_talk` tool.

## What was fixed?
- Two presses of the card's Remember / Do not remember that reach the server together (a repeated call, a second tab, an API caller) could both find no request for the message and queue the held question twice: two answers. `ws_talk_held_ask()` now counts and queues under one lock a message and assistant (`ws_talk_held_lock_name()`, `GET_LOCK` 5 s, always released). Test: `tests/workspace_assistant_talk_channel_test.php`.

## What was checked and holds?
- Who: both actions take the person from the session only; a channel left or never joined is refused by `ws_action_channel()`; the held ask queues only the viewer's own, undeleted message of that channel that still names the assistant, while they may post there.
- An edited message: the name is read again at the press; an edit that adds a name asks as before, with no card. A deleted message or a name taken out asks nobody.
- Assistant switched off or not allowed in the channel, or the per-person limit: `ws_*_after_send()` refuses and writes its usual line in the channel. "May use assistants" lost: the press answers "You may not use the assistants." and the card stays.
- Two assistants in one line: two cards, each queues only its own. A discussion keeps its channel's choice; a discussion whose channel is gone holds nothing and reads no talk; a direct message keeps its own.
- Reading: the choice is read at each read, so "Do not remember" then "Remember" lets the next (and an open) request read; only the asker's own talk, only for a request asked by their own message.
- Channel info's group reads and writes only the viewer's rows; all words go through `lang()`.

## What is left open?
- In a discussion a held line still sets the followed assistant, so a next line without the name is answered before the held one is chosen; a later Remember then answers the held line too. Whether a held line should set the follow is a product question, passed to the architect with the hunt's report; this PR does not change it.
