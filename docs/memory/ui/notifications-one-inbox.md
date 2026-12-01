---
name: notifications-one-inbox
description: The bell as the one inbox (#3817): filters in bell-filters.md, a flow's runs folded, pgBellOpen(), the bell's count and the menu's Workspace count
---

## Which filters does the bell have, and what does it keep?
- The selector All / Unread / Asked of me, the module chips, the search and the kept choice: `bell-filters.md`.

## How are a flow's runs folded?
- `ws_bell_fold_key()` (`includes/workspace/notify.php`): `flow:<flow id>:ended` or `:failed`, so a failed run never hides among good ones; a line whose run is not known (no `action_id` on its notice, or the run gone) reads like every other such line and folds with them under `flow:0:ended`; every other kind stands alone.
- `pg_notification_fold()` (`includes/notifications.php`) puts the older runs right after the newest, which carries `fold_count`; each older one carries `fold_head`, is drawn shut (`pg-bell-shut`) and opens with "Show N more" (`bell-row.md`). An opened fold stays open across the 20 s poll (`pgBellOpenFolds`). `tests/notification_bell_fold_test.php`.

## How is a fold drawn in the drawer?
- A flow's runs (`ws_bell_fold_key()`) fold under the newest: its title carries the count `.pg-count` beside it, and `.pg-gather-toggle` "Show N more" / "Hide" opens and closes the runs.
- Each older run stays a `li` of its own (`pg_bell_run()`: read, unread and Delete work as before), drawn as one `.pg-gather-line` under the head's text: the time in bold, what it says, the dot; quick actions on hover or focus.
- The toggle stays above the open lines (the sheet draws "Hide" under them).

## What does a workspace row keep from the old Workspace inbox?
- Its icon before the title (`--workspace-color`), "Join" for a meeting about to start (a new tab, http(s) only), the address it opens (`ws_bell_describe()`), read in either place read in both (`ws_bell_sync_read()`, `pg_notification_mark_read()`); deleted in the bell, read in the inbox (`bell-delete-reads-inbox.md`, #12521).

## What reads a Workspace line?
- Opening its channel or discussion, member or not: `ws_channel_notices_read()` (`channels.php`, called by `ws_channel_mark_read()`) reads the reader's lines of that `channel_id` with `message_id` 0 or up to the message shown, any kind, reminders too (#12562); the bell follows (`tests/workspace_channel_read_test.php`). So a writer names a message of the same channel.
- A line with no channel: its record opened (a task, a note, a flow) or, for a line that names none, its tool's screen opened (`ws_notice_tool_read()`, `workspace/workspace-notice-places.md`). An acknowledgement reads its own.

## What opens it on Workspace?
- `window.pgBellOpen('workspace')` opens the drawer on Team for this opening (`'ask'` or `'unread'` choose the selector instead) (`pgUI.drawer.show()`, `notifications-menu.md`); the kept choice comes back on close. Its caller: `workspace.php?view=home&inbox=1`; a page without the bell opens the workspace's drawer. The Workspace list has no row for it.

## Where is the Workspace's count?
- The bell and its Team chip count every unread line (`ws_inbox_unread_count()`).
- The main menu's Workspace row counts only the lines the list places (`ws_notice_count()` in `output_menu()`; `notices` of `ws_side_payload()`): the sum of the accent counts on the list's rows and tools dock cells. `paintRowBadge()` sets the list's sum; the channel screen's follows `BOOT.notices`.
- After a read or a delete the bell's answer carries `notices` (`pg_notification_notice_count()`); `PGWsSide.notices()` paints the row and asks the list again where it is drawn.
- Owner (2026-11-29, `workflow/decisions-made-workspace-53.md`): the list's "Notifications" row (2026-11-28) was the old Inbox back; the count stands on the place a notification is in.

## Why?
- Owner (2026-10-31, `workflow/decisions-made-workspace-5.md`): since 4.83 every Workspace inbox row was also a bell row, so one item showed in two lists with two counts. `ws_inbox` stays the store for the API, sync and push; the panel is now a 30rem drawer (`notifications-menu.md`).
