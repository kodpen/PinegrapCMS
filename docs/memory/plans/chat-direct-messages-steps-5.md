---
name: chat-direct-messages-steps-5
description: Plan chat-direct-messages, CD5: the team's old chat talks moved to direct messages by a rerunnable migration step: which talks, a line's mapping, read cursors, files, what the chat stops doing
---

## Where is the plan?
- `chat-direct-messages.md`; CD4: `-steps-4.md`; what the chat tables hold: `chat-direct-messages-census.md`.

## CD5: which talks move, and how?
- A migration step in the open version. It picks every `chat_conversations` row of channel `backend` whose two sides are both of the team now (`ws_rights_for_id()`), open or closed, oldest first.
- One transaction a conversation: the pair's direct message is found or made, the conversation's `chat_messages` are written into it in their order, then the conversation and its messages are deleted from the chat tables. A rerun finds only what has not moved.
- A line (pure `ws_direct_from_chat_line()`): a person's text as a plain message that no tag syntax reads, `created_at` kept; an attachment as the message's file (`file_id`, `file_name`), voice as the Workspace's voice line where it has one, else a file; a system line (a closing note) is not moved.
- Each side's `last_read_id` is the new id of the line it had read up to. The channel's last message fields follow.
- A direct message that already holds lines takes the old ones after a system line "Earlier talk, moved from the chat." No released site is in that state.
- Not moved: a talk one of whose sides is outside the team or gone; it stays the chat's.
- A moved file opens for the two people only: the step reads `get_file.php`'s two Workspace paths (the channel's folder, `ws_messages.file_id`), moves the file into the talk's folder if the gate needs it, and holds it with a test.

## CD5: what the chat stops doing
- `pg_chat_can_pair()` refuses two people of the team; the doors lead them to the direct message. The chat page's people are then, for a person of the team, the accounts outside it.
- Rerun twice on a dev database holding: an open talk, a closed one, a pair with two, an attachment, an unread line, a talk with an account outside the team (it must stay).
- Tests: the line's mapping, the cursor, the pick's rule. The PR body says under Changelog that the update moves the team's chat talks.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-6.md
