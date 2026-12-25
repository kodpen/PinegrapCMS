---
name: conversation-empty-line
description: The line of a conversation nobody has written in ("Nobody has written yet"): one function of workspace.js decides when it stands, in a channel, a discussion and a direct message (#21085)
---

## When does the line of an empty conversation stand, and when does it go?
- It stands while no message is on the screen, and goes with the first one, whoever wrote it and whatever it is (#21085).

Related: docs/memory/workspace/workspace-empty-states.md, docs/memory/workspace/channel-screen-redraw-traps.md
