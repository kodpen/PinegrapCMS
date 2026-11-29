---
name: frame-file-unread-count
description: The Communication row's unread e-mail count reads only includes/workspace/frame.php (PL2c): the seventeen functions that moved there, what a panel page saved, what still loads the module
module: messages_area
---

## Why did the unread count move? (PL2c)
- `pg_messages_mail_unread()` (`includes/fn/messages_area.php`), the number on the Communication row, is counted on every panel page, not kept a minute. Until PL2c it loaded the whole Workspace module (`bootstrap.php`, about 250 files) for everybody who sees a mailbox. It now requires `frame.php` alone; `frame-file.md` says what that file is.

## What moved into `frame.php`?
- The call closure of `ws_mail_unread_count()`, word for word, each old home requiring `frame.php`.
- From `mail_reads.php`: `ws_mail_reads_ready()`, `ws_mail_unread_sql()`, `ws_mail_read_floor()`, `ws_mail_read_mark()`, `ws_mail_unread_count()`.
- From `mail_list.php`: `ws_mail_list_channels()`, `ws_mail_list_where()`. The second is the Incoming e-mail list's filter, one function for the list and the count; its old place says in a comment line where it went.
- From `mail_remind.php`: `ws_mail_remind_ready()`, `ws_mail_remind_read()`, `ws_mail_remind_hidden_sql()`, `ws_mail_remind_woken_sql()`, `WS_MAIL_REMIND_LATER`. From `mail_drafts.php`: `ws_mail_drafts_ready()`, `ws_mail_drafts_excluded_sql()`, `WS_MAIL_DRAFT_STATE`.
- From `mail_status.php`: `ws_mail_plain_box_ids()`, `ws_mail_box_is_support()`. From `mail_send.php`: `ws_mail_send_ready()`. From `commands.php`: `ws_search_like_sql()`.
- A function the closure gains later moves too; `tests/panel_frame_workspace_test.php` fails on a call `frame.php` cannot answer alone.

## Who else reads it from `frame.php`?
- The `mail` case of the dashboard's card gate (`pg_dashboard_v2_gate()`, `includes/dashboard/v2/cards.php`) asks `ws_mail_reads_ready()` there. The card itself (`pg_dashboard_v2_card_mail()`) still loads the module for its list.

## What did a page save? (sandbox, PHP 8.3, two mailboxes)
- `view_orders.php` as the administrator, Workspace on: 739 files, 248 of `includes/workspace/`, about 190 ms and 21 MB before; 489 files, 2 of them, about 55 ms and 4 MB after. The Workspace off: 739 to 489 as well. The count was 2 both times.
- The count alone from the CLI: 252 files and about 230 ms (35 ms with a warm opcode file cache) before; 2 files and about 10 ms after.
- The administrator and a member reading one of the two boxes got the same count before and after (2 and 4), equal to the list's unread rows; read, snoozed and draft-only conversations were left out.
- The dashboard (`welcome.php`), Incoming e-mail and the Workspace's screens still load the module for their own content.
