---
name: channel-archived-offers
description: What an archived Workspace channel offers on screen: no "New task" in its head, its menu or on its Board tab, and no strip about guests; the one rule in workspace.js they all read (#18905)
---

## What does an archived channel offer?
- It is read, not written in: "New task" is drawn neither in the channel's head, nor in its menu in the sidebar, nor on its Board tab, and the strip "This channel is shared outside the team" is not drawn, as an archived channel is closed to its guests.
- The same holds wherever the reader may not write in the channel: the server refuses the task there with "You cannot post in that channel."
- Brought back, the channel offers all of it again.

## Where is it decided?
- By what the server answers about the channel: `can_post` (`ws_can_post_channel()`), and `archived` for a channel of the sidebar's list, which carries no `can_post`. One function of `assets/js/workspace.js` reads them; the buttons and the strip ask it.

## Why?
- The buttons read neither, so the form opened and its save was refused; the strip said that guests read everything written, though nobody outside did (#18905).

Related: docs/memory/workspace/channel-pin-archive-hunt.md, docs/memory/workspace/workspace-channel-board-tab.md
