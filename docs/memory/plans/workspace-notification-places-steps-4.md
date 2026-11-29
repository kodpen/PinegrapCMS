---
name: workspace-notification-places-steps-4
description: Plan workspace-notification-places, NP3 and NP6: what NP3 removes and keeps, where it breaks, its tests and screen check, the memory it corrects; the close-out's files
---

## Where is the plan?
- `workspace-notification-places.md`; how NP3's list is put together: `workspace-notification-places-steps-3.md`.

## NP3: what is removed?
- The row's block in `draw()` (`ws-side-notify`, key `notify`), `paintNotifyCount()`, the `.ws-side-notify*` rules, the two words, `inbox` from `ws_side_payload()`, from the bootstrap and sync answers and from `workspace.js` (10414, 25683, 25701, 34990).
- Kept: `?view=home&inbox=1` and `window.pgBellOpen('workspace')`. A tour step that points at the row (`workspace_tour.js` 286) points at the panel's bell or is dropped where the tour already shows the bell.
- Each channel row's `mentions` stays in the data for its other readers; the list no longer reads it.

## NP3: where does it break, and which test?
- A count on a row the reader cannot see: every fold above carries it. Counts above 99 read "99+". A channel open in the page with a notice newer than the loaded messages keeps its count until read.
- The menu's badge on a page that is not a Workspace screen is `ws_notice_count()`; once the panel opens and the list comes, `paintRowBadge()` sets the list's sum. They are the same rule; the list wins where they differ.
- Red first: `tests/workspace_side_test.php` (no row, no `inbox` key, the words), `tests/workspace_side_unread_test.php` (`sideUnread()` and the step keys with a notice-only row), the fold sums as a pure function of the script.
- Screen check on a sandbox with the Workspace on, 1,440 and 390 px, light and dark: a mention, a question and an approval request seeded in a joined channel, in a folded group, in a channel not joined and in a discussion; each count goes when its place is opened and the menu's count with it.
- Memory in the same PR: `workspace/workspace-menu-list.md`, `workspace-menu-rows.md`, `workspace-menu-unread.md`, `ui/notifications-one-inbox.md` (the count's places, what opens the bell).

## NP6: what does the close-out do?
- After NP5 has landed. New `workspace/workspace-notice-places.md`: the rule, which line counts on which row or cell, the functions, what reads a line, what is not counted; named in the cluster's overview file.
- `workspace/workspace-notification-places-drawing.md` says the sheet is built. The decision stays in `workflow/decisions-made-workspace-53.md`.
- Deleted: this file, `workspace-notification-places.md` and the six other steps files.

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/workspace/workspace-menu-unread.md, docs/memory/ui/notifications-one-inbox.md
