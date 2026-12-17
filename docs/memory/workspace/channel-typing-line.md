---
name: channel-typing-line
description: The typing line above the writing box of a channel, a discussion and a direct message (#15927): the mark sent with ws_sync, the data/temp/ws_typing_<channel> stamp, its 8 s life, who gets none
---

## What does the reader see?
- One quiet line over the writing box's top edge (`.ws-typing-line`, small second text colour): "{name} is typing…", "{name} and {name} are typing…", from three people "Several people are typing…". It stands over the pane's foot (absolute), so the messages never move; a long name ends in an ellipsis.
- The writer never sees their own mark. The discussion panel has its own line; the channel behind it shows only the channel's writers.

## How does a browser say it is writing?
- No request of its own: `ws_sync` carries `typing` (workspace.js `typingMark()`): 1 while the box changed in the last 4 s, 0 once after that, nothing otherwise. A message being changed (edit, scheduled message) is not writing.
- Sending clears the mark at once on the server (`ws_send` calls `ws_typing_mark(..., false)`); an emptied or sent box sends 0 with the next look.

## Where are the marks kept?
- `data/temp/ws_typing_<channel id>`, JSON `user id => [time, name]`, written under `flock` (`ws_typing_mark()`). Without the file a read costs one `is_file()` and no query; the name is kept in the stamp so a read runs none either.
- A mark older than `WS_TYPING_LIFE` (8 s) is not shown and is swept on the next write; a stamp unchanged for 8 s is deleted by the next read; a stamp with no live mark is deleted. At most `WS_TYPING_MAX_MARKS` (20) marks.
- Where `data/temp` cannot be written no mark is kept and the line is not shown.

## Who gets no line?
- A talk with an assistant and a mailbox's room (`ws_typing_channel_has_line()`); the guest's page (it has no `ws_sync`). Agents and assistants write no mark: their work shows in their own waiting line.
- A reader who may not post in the channel writes no mark but still sees the line.

## What tests it?
- `tests/workspace_typing_test.php`: reading a stamp's text, ageing, writing and stopping, the bound, the order and the reader left out, the conversations with a line.

Related: docs/memory/workspace/calls-signalling.md
