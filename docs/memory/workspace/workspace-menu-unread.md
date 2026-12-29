---
name: workspace-menu-unread
description: The Workspace list's All / Unread filter (#11141): which rows Unread keeps, ws-side-filter, Mark all as read (ws_read_all), "Everything is read", the keys Alt+Up/Down and Alt+Shift+Up/Down
---

## What does the filter draw?
- `.ws-side-filter`, the look's `pg-seg` across the list under the search field: "All" and "Unread", the chosen one `aria-pressed="true"`. Unread carries `.pg-seg-count`, the number of rows holding something new (not of messages), assistants included (`sideUnreadCount()`, `workspace-menu-chats.md`).
- The choice is the person's on every page: localStorage `ws-side-filter`, `unread` or `all` (`readFilter()` / `writeFilter()` in `assets/js/workspace_side.js`).

## Which rows does Unread keep?
- `sideUnread(item, isThread)`: any row with `notices` above zero (joined or not, muted or not, a discussion too); else a joined, not muted channel or a discussion with `unread` above zero. The open channel and the open discussion stay listed even when read.
- Today stays. Pinned, groups and the other joined channels keep only such rows. A group is drawn only when something under it is listed (`groupListed()`), and its fold is set aside (the toggle is disabled). The join row and the empty group's line go; a channel not joined shows while it is open or holds a notice, in place.
- Section folds (Channels) are kept as the person set them; a branch has no fold with Unread (`workspace-menu-branch.md`).
- Nothing unread: one line "Everything is read" (`.ws-side-all-read`, `role="status"`) under the Channels heading.

## What does Mark all as read do?
- The button, its confirm and `ws_read_all()`: `workspace-menu-read-all.md`.

## How do the keys move?
- One `keydown` listener in workspace_side.js: Alt+Up / Alt+Down the row before / after the open one; with Shift the next holding something new (`sideStep()`, `tests/workspace_side_unread_test.php`). Nothing past the first or last row; with nothing open they start from the top.
- `keysBusy()` leaves the keys to the page: an open dialog or drawer, the Flows editor, the Page Design Studio (`#sd-canvas-iframe`; there they move the selected element, #23468), a code editor, a select or date field, a writing box with a selection. Another screen that gives Alt and an arrow a meaning is added there.
- The rows walked are those the last draw listed (`state.order`): each channel in drawn order (closed groups skipped; one not joined only with a notice), then its branch (a shut one passed), then the people of "Chats" while it is open; assistants are not walked. With Unread, only what is listed.
- On the channel screen in place (`hooks.openChannel`, `hooks.openThread`), elsewhere by the row's address. Before the data has come the key asks `ws_side`, then steps.
- Not taken while `pgUI.anyOpen('dialog'|'drawer')` or the Flows editor (`.wsf-app` shown), from a select or a date/time/number field, or while a writing box holds a selection; Ctrl or Cmd leave it to the page.

## Why?
- Owner (2026-11-22, `workflow/decisions-made-workspace-48.md`): unread was told by bold text and a grey count alone; nothing listed only what is new or read it all at once.

Related: docs/memory/workspace/workspace-menu-read-all.md, docs/memory/workspace/workspace-menu-rows.md, docs/memory/workspace/workspace-menu-tools.md, docs/memory/workspace/workspace-menu-list.md
