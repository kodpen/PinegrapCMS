---
name: bell-row-deleted-record
description: A deleted record takes its bell rows and their read marks with it, on every path that deletes it; a record in the Recycle Bin keeps them; orphans cleared by one upgrade step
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
- A column names a record only with the row's action (`pg_notification_record_kinds()`): `form_id` + `form_submited` (submitted form), `order_id` + `new_order`/`oversold`/`order_return` (order), `comment_id` + `new_comment` (comment), `product_id` + `out_stock` (product). `form_id` is also an order_return's return and a goal's span, so a bare `WHERE form_id = …` is wrong.

## Which paths call it?
- Submitted form: `pg_submitted_form_delete()` (Edit Submitted Form, Submitted Forms' bulk delete and Delete All, the API, Record rows, the assistant), the import's undo `pg_import_unwrite_record()`. Deleting a form or its page does not delete its submissions ("[PAGE DELETED]"), so their rows stay.
- Order: `delete_order()` (View Order, the Orders list, the order history page); `pg_local_order_discard()`. A return is deleted only with its order, whose `order_id` its row carries.
- Comment: `edit_comment.php`, the comments API, `comment_own.php`, `product_questions.php` (an answer and a question's answers), `pg_comment_delete_page_notifications()` (a page's permanent delete), `pg_comment_delete_record_thread()` (a submission's thread), `activitypub_moderation.php`, the import's undo, `assist_upkeep.php` (a removed reply).
- Product: `pg_pb_delete_product()` (every product delete).

## What is not yet covered?
- `reference_id` rows (read with their action): `booking_refused` (bookings), `bundle_held`, `content_*`, `prototype_comment`, `prototype_verdict`, `launch_answer`, `goal_reached`, `workspace` (an inbox line, kept on purpose: `bell-delete-reads-inbox.md`). Not worked through yet; a step of their own.

## What cleared the rows already left?
- Step 11.0.334 `upgrade_2026_11_0_bell_rows_record_gone()` (2026.11.0) runs `pg_notification_record_orphan_sql()`: a row of the kinds above whose record no longer exists, then read marks of rows that no longer exist. A row with no record id is left. Data only; a second run finds nothing. `tests/notification_records_test.php`.

Related: docs/memory/ui/notifications-one-inbox.md, docs/memory/ui/notification-links.md, docs/memory/designer/comments-reviews-hunt.md
