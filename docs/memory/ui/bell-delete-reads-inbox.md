---
name: bell-delete-reads-inbox
description: Deleting a workspace bell row (one or all) marks its ws_inbox line read; the bell answers the Workspace count; step 11.0.293 repaired stuck lines (#12514)
---

## What does deleting a workspace bell row do to its inbox line?
- `pg_notification_delete()` (`includes/notifications.php`) takes one id or a list. For `workspace` rows it marks the `ws_inbox` line (`reference_id`) read for the person the row is addressed to (`target_user_id`), behind the same ladder as `pg_notification_mark_read()`; the line itself stays (API, sync and push store).
- `pg_notification_inbox_lines()` is the pure part: workspace rows with a person and a line, each line once, by person. `tests/notification_bell_delete_test.php`.

## Why?
- Symptom (#12514): 48 unread Workspace lines, "Delete All Notifications" emptied the bell, and the Workspace menu row, the list's "Notifications" row and the Team chip still said 48 with nothing left to read them by: deleting removed the bell row, the line kept `read_at = 0`, and `ws_inbox_unread_count()` counts every such line.

## Does Delete All Notifications cost queries per row?
- No: `pg_panel_remove_notifications()` collects the ids the caller sees and passes them at once; the delete reads the workspace rows, writes one `ws_inbox` update per person and one delete per table, in chunks of 500 ids.

## How do the counts follow without a reload?
- `edit_notifications` (read, unread, delete) and `remove_notifications` answer `notices` (`pg_notification_notice_count()`, null with the Workspace off) and `menu_notices` (`pg_notification_menu_count()`). `pg_bell_notice_count()` (`backend.src.js`) hands both to `PGWsSide.notices()` (`workspace_side.js`), which paints the menu row and asks a drawn list again (`workspace/workspace-notice-places-reads.md`). On the channel screen the next sync brings `BOOT.notices`.

## What repaired the lines already stuck?
- Step 11.0.293 `upgrade_2026_11_0_ws_inbox_bell_deleted()` (2026.11.0): every unread line with no `workspace` bell row naming it for its person is marked read, only where `notifications.target_user_id` exists. Data only, a second run changes nothing.

## Can a line still be counted and never listed?
- Yes: the count does not ask `ws_inbox_row_visible()`, so an unread line of a channel left or archived, a task no longer seen, a deleted message, a gone meeting, plan or note is counted while its bell row is hidden. Not fixed by #12521; it needs an issue of its own.
