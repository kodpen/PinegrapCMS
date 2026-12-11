---
name: workspace-notification-places-drawing
description: The drawing of the Workspace list without its "Notifications" row (owner 2026-11-29): the sheet "places", boards N1 to N6; built (NP1 to NP6 landed), the rules in workspace-notice-places.md
---

## Where is the drawing?
- `workspace/workspace-notification-places-drawing/places.html` (removed once built; in git at `592ad1f18a`) on `ui/look-sheet/sheet.css` and the list parts of `workspace/workspace-interface-drawing/parts.css`, with `places-dark.jpg` and `places-light.jpg`. Its texts are Turkish, as the owner reads it.
- In the agent channel (2026-11-29): boards N1 to N4 as message 15994, the whole sheet as messages 16008 (dark) and 16009 (light). Messages 16006 and 16007 hold an earlier N6 without the group in My Tasks and are not the drawing.
- Boards N5 and N6 draw the owner's answer to poll 272 (message 15996), "Araç hücrelerinde de sayılsın".
- Built: every board is in the code (#12783 and #12828 followed). The rules now: `workspace-notice-places.md` (where a line counts) and `workspace-notice-places-reads.md` (what reads it); the code wins where a board differs.

## Which board shows what?
- N1 today's list: the main menu's Workspace row with 14, the "Notifications" row with 14 (marked as the part that leaves), and channel rows that count mentions only, so the list explains 3 of the 14.
- N2 the new list: no "Notifications" row; a channel's accent count is every notification of the reader in it; a row with none keeps its quiet unread count; the dock's My Tasks 2, My Notes 1 and Flows 1 in accent; the menu's 13 is the sum of the accent counts (9 on channels, 4 on cells). NP3, NP4.
- N3 a row out of sight: a folded group carries its channels' sum, "N channels you could join" the sum of the channels behind it, a discussion not in the list counts on its channel (since #12828 it gets its own row instead). NP1 (the placing), NP3 (the folds).
- N4 which notification stands where and what reads it: a channel's lines on the channel's row; a discussion's on its own row; a line with no channel about a task, a note, a flow, a table, a meeting or a plan on its tool's cell; an e-mail line and a scheduled message in the bell alone. NP1, NP2, NP4.
- N5 the tool cells: the dock's eight cells; the Tasks cell's three states (notifications in accent, the due count alone in the quiet look, both: the notifications' number and a name that says both); the table of which kind counts on which cell and what reads it. NP4.
- N6 the record's row: My Tasks with the group "With a notification · 2" over the due groups (an open task and a closed one a colleague completed), the unread dot on a row and on the same task in its due group; a Flows list with a dotted row. NP5.

## What does the sheet not draw?
- The bell: it does not change.
- The Unread filter and "Mark all as read": `workspace-menu-unread.md`.
- The Notes list (its own dot), Data and the two calendars (no mark): `workspace-my-tasks-noticed.md`.

Related: docs/memory/workspace/workspace-notice-places.md, docs/memory/workspace/workspace-menu-rows.md, docs/memory/workspace/workspace-menu-list.md
