---
name: bell-row-deleted-record-paths
description: Which delete paths call pg_notification_delete_for_record() or pg_notification_delete_record_gone() for each bell row kind, and which kinds have no path
module: notification_records
---

## Which paths call it?
- Submitted form: `pg_submitted_form_delete()` (Edit Submitted Form, Submitted Forms' bulk delete and Delete All, the API, Record rows, the assistant), the import's undo `pg_import_unwrite_record()`. The starter site's removal (`pg_idt_remove_starter()`) deletes its pages' submissions and comments by a condition and then runs `pg_notification_delete_record_gone()` for `form_id` and `comment_id`. Deleting a form or its page does not delete its submissions ("[PAGE DELETED]"), so their rows stay.
- Order: `delete_order()` (View Order, the Orders list, the order history page); `pg_local_order_discard()`. A return is deleted only with its order, whose `order_id` its row carries.
- Comment: `edit_comment.php`, `pg_comment_delete()` (the Comments list's Delete Selected), the comments API, `comment_own.php`, `product_questions.php` (an answer and a question's answers), `pg_comment_delete_page_notifications()` (a page's permanent delete), `pg_comment_delete_record_thread()` (a submission's thread), `activitypub_moderation.php`, the import's undo, `assist_upkeep.php` (a removed reply).
- Site chat: `pg_chat_delete()`, by `pg_chat_bell_mark()` in `send_to`.
- Product: `pg_pb_delete_product()` (every product delete).
- Booking: `pg_booking_retention_run()` (cancelled bookings past their days; a failed batch ends the pass, and the rows of the bookings already removed still go). Held bookings deleted by `pg_booking_release_session_hold()` and `pg_booking_clear_expired_hold()` never carry a row: only confirmed bookings are synced to a calendar.
- Bundle: `pg_page_bundle_delete_locked()`. Launch line: `pg_launch_summary_line_remove()`.
- Page (`content_change`): `pg_comment_delete_page_notifications()` (a page's permanent delete), the starter-site removal. A page undone by a template write in the same call never had a row.
- Prototype comment and verdict: `pg_proto_comment_delete()`, `pg_proto_comments_delete_link()`, `pg_proto_comments_delete_design()`, `pg_proto_verdicts_delete_link()`, `pg_proto_verdicts_delete_design()`.

## Which bell rows have no delete path, and why?
- `content_applied`, `content_dismissed`, `content_stale`: `reference_id` is an editor's `design_proposals` row (agent `editor`), which no path deletes (a channel's delete keeps them).
- `goal_reached`: `reference_id` is 0; `form_id` is the span and `product_id` the target, no record.
- `workspace`: an inbox line, kept on purpose (`bell-delete-reads-inbox.md`).

Related: docs/memory/ui/bell-row-deleted-record.md
