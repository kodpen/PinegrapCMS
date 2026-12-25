---
name: channel-archived-offers
description: What a Workspace channel offers a reader who may not write in it (archived): no "New task", no strip about guests; mayWriteIn() in workspace.js decides (#18905)
---

## What does an archived channel offer?
- It is read, not written in: "New task" is drawn neither in the channel's head, nor on its Board or Tasks tab, nor in a channel's menu in the sidebar. The server refuses that task with "You cannot post in that channel."
- The "Shared outside" chip is not drawn: an archived channel is closed to its guests. The head's "Sharing" still names whom it was shared with, as the shares stand and open again with the channel.
- "Join" and "Add a column" stay: the server takes them on an archived channel. "Automations" stays too: it opens the rules read-only and says so.
- Brought back, the channel offers all of it again.

## Where is it decided?
- `mayWriteIn(channel)` in `assets/js/workspace.js`, also in the kit for `workspace_board_channel.js`: the server's `can_post` (`ws_can_post_channel()`) on an opened channel; a row of the sidebar's list carries none and is read by `archived`, its kind and `joined`. A new button that adds something to a channel asks it too.
- `openShares(channel)` gives the guests who read now; `barFacts()` hands them to the channel bar's chip.

## Why?
- The buttons read neither, so the form opened and its save was refused; the strip said that guests read everything written, though nobody outside did (#18905).
- Tests: `tests/workspace_channel_offers_test.php`.

Related: docs/memory/workspace/channel-pin-archive-hunt.md, docs/memory/workspace/workspace-channel-board-tab.md
