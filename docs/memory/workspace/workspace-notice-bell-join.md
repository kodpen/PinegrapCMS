---
name: workspace-notice-bell-join
description: The bell's line of a discussion the reader is not in but may join (staff): shown on the list row's condition, not marked read unseen, its click joins first
---

## Does the bell show a line of a discussion the reader is not in?
- Yes, when the main menu's Workspace list draws the discussion's own row for it: the reader is staff (role below 3), the discussion is open (not archived), its parent is a channel row they may read, and they are not in it.
- Architect (2026-12-19): the bell shows this line too and clicking it joins first, as the list's row does. Reason: the bell counts every line and a counted line has a place that explains it (`workspace-notice-places.md`).
- Before, `ws_inbox_row_visible()` asked only `ws_can_read_channel()`, so the bell hid the line and `ws_inbox_visible_rows()` marked it read when the bell opened: it vanished unseen while the list still counted it.

## Which condition do the list and the bell share?
- `ws_notice_thread_is_place()` (`includes/workspace/notice_places.php`, pure): open, has a parent, the reader in it or staff. `ws_notice_thread_rows()`, `ws_notice_thread_parents()` and the bell's `ws_notice_thread_join_line()` read it.
- `ws_notice_parent_is_row()` is a channel row as `ws_channels_for()` gives them: not archived, not a discussion, mailbox room, direct message or assistant talk, public or joined.
- `ws_notice_thread_joinable($viewer, $channel)` reads the parent and memberships, asks `ws_can_read_channel()` of the parent, then the pure check; `ws_inbox_row_visible()` passes a line it holds for.

## How does the click join?
- `ws_inbox_join_url()` (`notify.php`, used by `ws_bell_describe()` and `ws_push_pending()`) gives the parent's address with `&thread=<id>&join=1` (`ws_notice_thread_join_url()`).
- workspace.js reads `join` into `pendingThread`; when the list holds no row of the reader's for it (the bell read the line before the page opened, so its notice row is gone), it calls `threadGo()` with `can_join`: `ws_thread_join`, whose `ws_thread_can_join()` refuses anybody who may not join.
- Tests: `tests/workspace_bell_joinable_thread_test.php`.

Related: docs/memory/workspace/workspace-notice-places.md, docs/memory/workspace/workspace-notice-places-reads.md, docs/memory/ui/notifications-one-inbox.md
