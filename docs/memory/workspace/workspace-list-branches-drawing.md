---
name: workspace-list-branches-drawing
description: The drawing of the Workspace list with discussion branches and one "Chats" section (#16210, #16237), in git at 8b737850ed: its boards, what the redraw settled and kept, what was not drawn
---

## Where is it?
- Removed once both steps had landed (`workflow/drawing-leaves-repo.md`); in git at `8b737850ed`: `git show 8b737850ed:docs/memory/workspace/workspace-list-branches-drawing/list-branches-light.jpg > /tmp/x.jpg` (also `-dark.jpg`, the sheet `list-branches.html`, `board.css`). Labels and lists are Turkish.
- Seven boards, each a page of its own drawn with the product's stylesheets; the sample is the owner's own list of 2026-12-18. Owner: "Kanalının altında (pano 2)" (`workflow/decisions-made-workspace-80.md`).

## Which board shows what?
- 1: the list before, for the difference. 2: the new order. 3: the states (marks, the open discussion, "{n} more discussions", a shut branch, pointing, focus, a channel not joined, "Chats" shut, "Site visitors"). 4: Unread. 5: a touch screen. 6: the branch enlarged with its measures and the menu of "Channels +". 7: the way not chosen, discussions in a section of their own; nothing of it is built.
- Built: the branch, its fold, Unread, the keys and touch in #16210 (`workspace-menu-branch.md`); "Chats", "Site visitors" only with a talk, the empty group's line and "Channels +" in #16237 (`workspace-menu-chats.md`).

## What did the redraw settle?
- Measured on the owner's list: the headings went from 5 to 2 and the same content from 1267 to 1090 px.
- Kept as they were: no new column, rail or tab (owner 2026-10-28); the head, the search, All / Unread and "Mark all as read", Today, pinning, groups and dragging, row menus, "N channels you could join", the foot's "New channel", the tools dock and its More card (owner 2026-11-22).
- No schema and no new query: a discussion's row of `ws_threads_for()` carries its channel's id. Who sees what did not change.
- A count's meaning stays: the accent pill is a notification, the quiet pill unread. What is not shown is carried by the row above it: a shut branch by its channel, a shut group by the group, a shut section by its heading.
- No `[NEW]` changelog line: nothing was added to what the list does.

## What was not drawn?
- A branch in a subgroup and the compact density: the same branch, its row 4 px lower than a channel's row.
- "Show less", the list drawn while the Workspace is off, the Channels "+" for a person who does not manage groups: built from the words, as the two memory files above say.

Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/workspace-menu-branch.md, docs/memory/workspace/workspace-menu-chats.md, docs/memory/workflow/decisions-made-workspace-80.md
