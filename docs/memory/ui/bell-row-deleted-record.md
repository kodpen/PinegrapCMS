---
name: bell-row-deleted-record
description: A deleted record takes its bell rows and their read marks with it; a record in the Recycle Bin keeps them; orphans cleared by steps 11.0.334 and 11.0.335
module: notification_records
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3707): on every path where a record's row leaves the database, the bell rows that point at it (`notifications`) and their read marks (`notification_reads`) are deleted on the same path.
- A record moved to the Recycle Bin is not deleted: its bell rows stay, and go when the bin is emptied.
- It widens what a deleted page's comments already do (`pg_comment_delete_page_notifications()`, `designer/comments-reviews-hunt.md`) to every record kind a bell row points at.

## Why delete the row, and not keep it saying the record is gone?
- The bell is the list of what a person still has to look at. A row for a record that is gone is noise, raises the unread count and opens a screen with nothing behind it.
- A bell row's text can carry a person's data from the record, such as the name of who sent a form. Deleting the record removes that too.
- A "This record is gone" state would be drawn for every kind and still removed by hand.

## What was seen?
- 2026-12-18, the hunt of the unread form submissions (#16431): a deleted submission kept its "A custom form was submitted" bell row, which opened a record that was gone. Orders were reported to do the same.
- A comment's delete paths removed its rows by `comment_id` alone and left their read marks.

## How is it built?
- `pg_notification_delete_for_record($column, $ids)` (`includes/fn/notification_records.php`, `require_once` where used) finds the rows by column and action and hands them to `pg_notification_delete()`, which deletes the rows and every person's read marks; then `pg_form_unread_forget()`. The bell's own count is read on its next poll.
- A column names a record only with the row's action (`pg_notification_record_kinds()`, kind => column, table, key, actions): `form_id` + `form_submited` (submitted form), `order_id` + `new_order`/`oversold`/`order_return`/`access_waits`/`gift_cards_wait`/`subscription_no_card`/`erp_auto_invoice` (order), `comment_id` + `new_comment` (comment), `product_id` + `out_stock` (product). `form_id` is also an order_return's return and a goal's span, so a bare `WHERE form_id = …` is wrong.
- `reference_id` (INT) kinds: `booking` (`booking_refused`, `bookings`), `bundle` (`bundle_held`, `page_bundle`), `page` (`content_change`, `page.page_id`), `connection` (`connection_stopped`, `connect_accounts`), `prototype_comment`, `prototype_verdict` (their tables), `launch_line` (`launch_answer`, `launch_summary_lines`; its `form_id` is the line's file count, not a record).
- `pg_notification_delete_record_gone($kind)` deletes a kind's rows whose record is gone; used after deletes by a condition (a design's prototype comments, retention's bookings), where ids are not read first.

## Which paths call it, and which kinds have none?
- `ui/bell-row-deleted-record-paths.md`.

## What cleared the rows already left?
- Step 11.0.334 `upgrade_2026_11_0_bell_rows_record_gone()` (2026.11.0) runs `pg_notification_record_orphan_sql()` for the four column kinds: a row whose record no longer exists, then read marks of rows that no longer exist. A row with no record id is left. Data only; a second run finds nothing.
- Step 11.0.335 `upgrade_2026_11_0_bell_rows_reference_gone()` does the same for the six `reference_id` kinds. `tests/notification_records_test.php`.

Related: docs/memory/ui/bell-row-deleted-record-paths.md, docs/memory/ui/notifications-one-inbox.md, docs/memory/ui/notification-links.md, docs/memory/designer/comments-reviews-hunt.md
