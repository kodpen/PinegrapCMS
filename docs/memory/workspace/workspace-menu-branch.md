---
name: workspace-menu-branch
description: Workspace list: followed discussions as a branch under their channel, its fold "Hide discussions" / "Show discussions", "{n} more discussions", Unread, keys, touch; no "My discussions"
---

## What does the list draw for a followed discussion?
- `channelEntry()` in `assets/js/workspace_side.js`: a channel with discussions from `ws_threads_for()` (open, the person in them) becomes `div.ws-side-ch` (its colour as `--ws-ch`) holding the row, `button.ws-branch-toggle` beside the link and `div.ws-side-branch`. The "My discussions" section and its word `th_mine` are gone.
- A discussion's row (`branchLink()`, `a.ws-channel-link.ws-branch-link`): one line, the title only (whole in its tooltip), 26 px (30 on touch, 4 px under a channel's row in the compact density), the marks of a channel's row. Address `?channel=K&thread=T`, opened in place on the channel screen.
- Order: as `ws_threads_for()` sends them, the latest activity first; the open one does not move. Over five: the first four and `button.ws-branch-more` "{n} more discussions" (the hidden rows' notices), then "Show less"; the open one is never behind it (`sideBranch()`).
- Where: wherever the channel is drawn (pinned, group, the rest). A channel not joined that holds a followed discussion stands in place (`ws-side-followed`), not behind "N channels you could join"; a private channel absent from the list is brought in, not joined, from the discussion's `channel`.

## What does the fold do?
- 20 × 20 at the row's end (28 on touch, always shown, right of "⋯"); shown on pointing at the row, on focus and while shut. Named "Hide discussions" / "Show discussions", `aria-expanded`, `aria-controls` the branch. Tab reaches it after the row.
- Shut, kept in localStorage `ws-branches-closed`; the row carries its count and its discussions' (`sideBranchSum()`): accent with any notice, else quiet. A shut group's and the shut Channels heading's sums count discussions too.

## Unread and the keys?
- Unread lists a channel new itself, open, or holding a new or the open discussion (`sideBranchKeeps()`); its branch shows only those, with no fold and no "more".
- Alt+Up / Alt+Down walk a channel, then its discussions (`sideBranchOrder()`), passing a shut branch, then the people of "Chats". They start from the open row as `sideStepFrom()` names it (a person's talk is `d:<id>`); until #16275 a direct message open sent them to the list's top. Tests: `tests/workspace_side_branch_test.php`.

## What else?
- Dragging a channel moves its box: `makeSortable()` in `workspace.js` moves the part's child (`sideUnit`), not the link.
- Rules in `backend.src.css` after the touch rule of the rows (#16210). The drawing: `workspace-list-branches-drawing.md`.

Related: docs/memory/workspace/workspace-menu-list.md, docs/memory/workspace/workspace-menu-rows.md, docs/memory/workspace/workspace-menu-unread.md
