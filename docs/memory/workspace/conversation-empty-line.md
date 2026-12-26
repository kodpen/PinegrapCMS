---
name: conversation-empty-line
description: The line of a conversation nobody has written in ("Nobody has written yet"): one function of workspace.js decides when it stands, in a channel, a discussion and a direct message (#21085)
---

## When does the line of an empty conversation stand, and when does it go?
- It stands while no message is on the screen and none waits beyond the loaded page, and goes with the first one, whoever wrote it and whatever it is (PR #21161 for #21085).
- The last message deleted brings it back, live and after a reload alike. Before, a reload drew an empty pane: the server sends deleted messages too, and they were counted.
- The line "This message was deleted." (`trace`) is something on the screen: the empty line stays away.
- A system line fills a channel, but not a discussion: somebody who joined has not written.

## Who draws it?
- `drawEmptyLine()` in `workspace.js` alone, asked by `drawMessages()`, `sync()` and `removeMessageNode()`; `nothingWritten()` decides. The node carries `data-ws-nothing-written`. Never add or remove a `.ws-empty` of the conversation elsewhere.
- Its words: "Nobody has written yet. Start the discussion." in a discussion (`th_empty`), "This is the start of your direct messages with …" in a direct message (`dm_start`), "No messages yet. Say what the channel is for." in a channel (`no_messages`).
- The discussion panel is made from the channel screen (`makeThreadView()`), so it runs the same function. The record's Workspace drawer holds no conversation.

## What was seen before? (#21085)
- An empty discussion drew two lines, the channel's from `drawMessages()` and its own from `drawCenter()`. `sync()` removed the first `.ws-empty` it found, so "Nobody has written yet" stayed over the first message.

## Tests?
- `tests/workspace_empty_line_js_test.php` runs both functions in Node on a stand-in pane.

Related: docs/memory/workspace/workspace-empty-states.md, docs/memory/workspace/channel-screen-redraw-traps.md
