---
name: workspace-list-branches
description: Plan (owner 2026-12-18): the Workspace list untangled: followed discussions as a branch under their channel, one "Chats" section, a one-line empty group, "Channels +"; steps WL1-WL3
priority: 6
---

## What is it for?
- Owner (2026-12-18, poll of agent channel message 3411): `workflow/decisions-made-workspace-80.md`. His words on the list (message 3406): "zamanla özellikler eklendikçe workspace yan paneli yığıldı da yığıldı", "özellikle tartışmalar birbirine giriyor".
- The drawing: `workspace/workspace-list-branches-drawing/` (`workspace/workspace-list-branches-drawing.md`). The same in words: `plans/workspace-list-branches-screens.md` (WL1) and `plans/workspace-list-branches-chats.md` (WL2). Where they differ the drawing wins.
- Measured on his own list: the headings go from 5 to 2 and the same content from 1267 to 1090 px.

## What holds for every step?
- The list is `assets/js/workspace_side.js` drawing `ws_side_payload()`, its rules in `backend.src.css` on `.ws-menu-side` (`workspace/workspace-menu-list.md`, `-rows.md`, `-unread.md`, `-row-touch.md` first). The script rides in a bundle: edited in the source, never built in a PR.
- No new column, rail or tab (owner 2026-10-28). The head, the search, All / Unread and "Mark all as read", Today, pinning, groups and dragging, row menus, "N channels you can join", the foot's "New channel", the tools dock and its More card (owner 2026-11-22) stay as they are.
- No schema and no new query: a discussion's row of `ws_threads_for()` carries its channel's id. Who sees what does not change.
- The new rules are in the drawing's `board.css` under "The Workspace list's new rules"; a step moves the rules of its part into `backend.src.css` beside the list's. Each value is a token of the look.
- A count's meaning stays: the accent pill is a mention, the quiet pill unread. What is not shown is carried by the row above it: a shut branch by its channel, a shut group by the group, a shut section by its heading.
- Texts through `t()` and `lang()`, Turkish by `tools/tr_add.php` in the drawing's words.
- A step opens its boards first and ticks their numbers in its "Screen check": both themes, 1440 px and a touch screen at 390 px, All and Unread, the compact density, a person who manages groups and one who does not.

## The steps (claim as `[plan:workspace-list-branches] WL1 — …`)
A `free` line that names a condition is given out once it holds. One file and one screen: the steps go one after the other.

- WL1 (L) `free`: the discussion branch, its fold, Unread, the keys, the touch screen; the "My discussions" section goes. Lines 2, 3, 8 to 14, 17, 18 and 20 to 25. Tests, red first: a branch's order and its cut, a shut branch's sum, what Unread keeps, the keys' order.
- WL2 (M) `free` after WL1: "Chats", "Site visitors" only with a conversation, the one-line empty group, "Channels +". Lines 1, 4 to 7, 15, 16, 19 and 26. Tests, red first: the Unread count with assistants, the fold keys.
- WL3 (S) after WL2: close-out. The list's memory files corrected (`workspace-menu-list.md`, `-rows.md`, `-unread.md`, `-row-touch.md`, `direct-messages-site-visitors.md`, `assistant-talk-workspace-screen.md`), the drawing's folder deleted and its commit named in `workspace/workspace-list-branches-drawing.md`, this plan's three files deleted. No `[NEW]` line: nothing is added to what the list does.

Related: docs/memory/plans/workspace-list-branches-screens.md, docs/memory/plans/workspace-list-branches-chats.md, docs/memory/workspace/workspace-list-branches-drawing.md, docs/memory/workflow/decisions-made-workspace-80.md
