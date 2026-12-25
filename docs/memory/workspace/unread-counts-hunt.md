---
name: unread-counts-hunt
description: Bug hunt of the Workspace's unread counts against what opening them shows (2026-12-17): messages deleted for oneself, a direct message with a deleted person; what read clean, what was left
---

## What was fixed?
- A message deleted for oneself ("Delete for me", `ws_message_hides`) is left out of every view, yet every unread count still counted it. After Mark as unread, or a delete for oneself through the API before reading, the channel's, the discussion's and the direct message's row, the Workspace row in the main menu and the channel's "N new" catch-up line kept a number that opening never cleared.
- Every count of a person's unread messages now appends `ws_unread_hidden_sql($user_id, $alias)` (`includes/workspace/access.php`) beside `ws_file_group_counted_sql()`: `ws_channels_for()`, `ws_directs_for()`, `ws_direct_unread_count()`, `ws_threads_unread()`, `ws_thread_present()` and `ws_channel_new_since()`. A new count of unread messages appends it too.
- A direct message whose other person's account was deleted leaves the list: `ws_channels_user_deleted()` takes the gone person's membership away, and `ws_directs_for()` reads the other member and their account. `ws_direct_unread_count()` (the Workspace row) still counted its unread lines. It now keeps only talks the list draws (`ws_direct_listed_sql()`).
- Tests: `tests/workspace_unread_hidden_test.php`.

## What read clean?
- Channel rows: unread leaves out one's own, deleted, system lines and a file group's tail; mentions are unread `mention` inbox lines, which deleting the message deletes (`ws_inbox_delete()`), an edit that drops the @tag removes, and a delete for oneself reads.
- Clearing a channel (`ws_channel_clear()`) moves every member's read mark past the old version, so nothing under the floor counts.
- Leaving, being removed or a channel made private: `ws_inbox_reach_lost()` reads the lines the person can no longer open; archived channels and their discussions leave the list and `ws_notice_count()` alike.
- Notices: `ws_notice_apply()` places every line on a drawn row or cell, or adds a row for a discussion it names; `ws_notice_count()` counts the same channels for a page without the list. The bell's badge runs the same ladder as its list (`pg_notification_visible()`, `pg_notification_ws_line_open()`).
- Another tab or device: `ws_sync` returns channels, discussions, directs, notices and `tasks_due` each time; the bell's answer carries `pg_notification_menu_count()`.
- A guest's page draws no unread count. The browser tab's "(N)" title is the site Chat's count (`pgChatUnread()`), not the Workspace's.

## What was left?
- The Incoming e-mail count and list were not read again: `frame-file-unread-count.md` and `mail-screen-pane.md` hold them.
- More than 200 direct messages (`WS_DIRECTS_MAX`): the list stops at 200 while the row counts all; no person that size was met.

Related: docs/memory/workspace/direct-messages-unread-count.md, docs/memory/workspace/workspace-menu-unread.md, docs/memory/workspace/notifications-hunt.md
