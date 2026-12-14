---
name: assistant-talk-workspace
description: Plan assistant-talk, step AT8 in detail: the Workspace's group "Assistants" below the direct messages, the talk opened as a conversation with its own head, what the row is left out of
priority: 6
---

## Where is the talk in the Workspace?
- Sheet 3, board B (`assistant-talk-drawing.md`). In the Workspace's list, below "Direct messages", a group "Assistants": one row for each assistant the person may ask (Pinegrap AI, Claude), with its picture, name and an unread dot. Drawn where the direct messages' group is drawn (`workspace/direct-messages-screen.md`), from one read with it.
- A row opens the talk in the conversation's place. Head: the assistant's picture and name, a lock with "Only you see this", and "New conversation" in its menu; no members, no Channel info, no call, no pin, no thread.
- The body is the talk drawn by `pgAssistantTalk.mount()` (AT4): the same lines, place lines, folded rows, cards, Context row, writing box with the ring and the hint line. The Workspace's own composer, its commands list and its mention list are not drawn in a talk.
- The panel's top-bar button on the Workspace screen opens this row, and "Open in Workspace" of the docked panel lands here.
- The row is not a channel anywhere else: the channel list, `#` search, Today, the Board, the unread total of channels, Mark all as read and a channel's export leave it out (AT1's gates and test).
- The Workspace's search gives a talk's lines to its person only, under a heading "Assistants".

## What must not be skipped?
- Search first: where the direct messages' group is read and drawn (`workspace.js`, `ws_directs_for()`); the Assistants group rides that read.
- `tests/workspace_assistant_talk_screen_test.php`: the group's read gated to its person; the row left out of every channel list; the search's heading.
- `workspace/assistant-talk-workspace.md` is written.

## Screen check?
- Light and dark at 1440 and 390 px: the group with two rows; a talk open; the head's menu; a line asked in the panel read here; the search's heading.
