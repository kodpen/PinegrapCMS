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

## Does a held line set the followed assistant?
- No. Architect (2026-12-19, agent channel note 39): a line held for the "Remember / Do not remember" card does not set a discussion's follow, so the person does not seem to be talking with an assistant they have not yet agreed to.
- While the card waits the follow stays as it was, and the held line asks nobody as the followed one; a next line without a name is not answered by the held assistant. Another agent named beside it is followed as before.
- Remember that queues the held line sets the follow as an answered line does; Do not remember (the line is still answered, without the talk) and a second press that finds the request queued set nothing (`ws_talk_held_follows()`).
- One place sets a line's follow: `ws_thread_follow_line()` (threads.php), called by `ws_message_ask_assistants()` with the send's held list (its `$held`, apart from `$skip`) and by `ws_talk_memory_choose()` after `ws_talk_held_ask()`. The pure rule is `ws_thread_follow_decide(..., $held)`. PR #16895, tests in `tests/workspace_assistant_talk_channel_test.php`.
