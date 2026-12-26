---
name: workspace-guest-earlier-lines
description: How a guest page reads past the newest 80 lines (#20440): the button "Earlier messages", the action earlier, how the lines held stay true, when the page lets them go
---

## How does a guest read further back?
- The page opens with the newest 80 lines (`ws_guest_messages()`). Over them stands "Earlier messages" while `ws_guest_has_earlier()` finds a line before the first one; each press reads 80 more (action `earlier`, `ws_guest_earlier()`), what is on the screen stays in its place.
- Nothing new opens to a guest: the dialog "Share with a link" says they read the earlier messages, and the clear floor, the kinds and the senders are the page's own (`ws_guest_rows_sql()`).

## How do the earlier lines stay true?
- A page that holds earlier lines sends `from` (its first line) and `signature` with every request. The state then carries `earlier`: the ids changed since that signature (edited, deleted, touched, a task card's task changed) and those of them still shown. `joinLines()` in `workspace_guest.js` replaces the first, drops the rest.
- `earlier` is null, and the page goes back to the newest lines alone, when the conversation was cleared after them, when lines between the two are missing (80 or more written since the last read) or when over 200 changed (`ws_guest_earlier_stays()`, `ws_guest_earlier_changed()`).

## What was wrong before?
- The 80 were all a guest could ever read, and nothing said so: in a channel used daily a poll or a plan was gone after some weeks, ten photos counting as ten lines.

Test: `tests/workspace_building_site_test.php`.

Related: docs/memory/workspace/workspace-file-groups-guest.md, docs/memory/workspace/workspace-guest-cleared-room.md, docs/memory/workspace/guest-page-content.md
