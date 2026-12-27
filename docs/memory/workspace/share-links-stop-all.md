---
name: share-links-stop-all
description: Stop all takes back every open share link of an agent channel at once, for its manager alone; the lists' cut (five in the head's menu, ten in Channel info), what tells an open window
---

## Who takes back every link of a channel at once?
- Whoever manages the channel (`ws_can_manage_channel()`), and nobody else: not a member, not the maker of some of the links, not a guest. `ws_share_links_stop_all()` asks it itself, whatever the screen drew.
- A person's act: the panel action `ws_share_links_stop_all` (channel_id) has no route and no MCP tool. An application still takes back only its own links, one at a time (`share-links-api.md`).

## Where is it?
- "Stop all" at the right of the heading "Shared by link · n" in Channel info's Sharing, and the last entry of the head's Sharing menu.
- It asks once: "Stop sharing n links? The addresses stop working at once." When a link of the channel's board is open it adds that the board's link is among them: that is the one link of the list that shows the channel itself and not an item of it.
- A guest's link never stands in this list (it is under "This channel") and is not ended by it.

## What trace does it leave?
- Each link: `revoked_at` and its own Site Log line, as "Stop sharing" leaves, and its message is touched so its mark goes.
- The conversation: one line for all, "<who> stopped sharing n links"; with one link open the usual line with the item's name.
- A link that is not in the list because its item is gone just now, but whose end has not passed, is taken back too: it could open again. It is not counted in the line.

## How many links does a list show?
- The head's menu the five newest, then "Show all n", which opens Channel info at its Sharing. Channel info ten, then "Show all n" in place; it stays open until the panel is closed. The heading counts all of them (`sharingCut()` in workspace.js).

## How does another open window learn of it?
- `ws_channel_detail()` and `ws_sync` carry `share_links_stamp` (`ws_share_links_stamp()`: how many are open and the newest id). `ws_sync` sends it with a new or changed message and every half minute; a stamp that moved reads the channel's links again (`readSharing()`), so a link made, taken back or ended elsewhere shows without a reload.
- `ws_sync` brings at most 50 changed messages a look: when the list becomes empty the screen takes the marks off the messages itself (`dropShareMarks()`).
- An open Board tab whose own link came or went is read again (`PGWsChannelBoard.shareLook()`), so its "⋯" menu says the same.

Tests: `tests/workspace_share_links_stop_all_test.php`.
