---
name: record-delete-hunt
description: Bug hunt of what goes with a deleted record (includes/fn/record_files.php, includes/fn/notification_records.php, 2026-12-19): faults fixed, what read clean, what was left
module: record_files, notification_records
---

## Which area and files?
- `includes/fn/record_files.php` (which uploads a deleted record, field or erasure may delete) and `includes/fn/notification_records.php` (the bell rows that go with a record), with their callers read only. First code hunt of the two files.

## What was fixed?
- A short link to a record's upload: `short_links.file_id` (a VARCHAR holding a files.id) was not asked, so deleting the record deleted the file the short link opens. It is a use now; the id list is quoted, so the VARCHAR is compared as the string it holds.
- A Workspace mail draft keeps its chosen files as a comma list in `ws_mail_items.draft_files`, named by no message until the mail is sent. A record's upload attached to a draft went with the record. `pg_record_file_id_list_uses()` lists such columns; they are matched by `pg_record_file_id_list_regexp()` (whole items only, 1 never matches 12).
- Booking retention: a failed batch returned before the bell rows of the bookings earlier batches removed were deleted. It now ends the loop (`break`) and the bell rows still go; the state file is still not written.

## What read clean?
- A failed query: `db_values()`/`db_value()`/`db_items()` stop the request (`output_error()`), so "nothing names it" never comes from a failed read; `pg_record_files_delete()` unlinks only after its DELETE succeeded.
- The revision pattern `%{"file_id":n}%`: digits only, the brace keeps 1 from 12; `pg_record_revisions_delete_where()` reads files only from rows it deletes and keeps any file another revision row names.
- Large id lists: chunks of 500 (files, bell rows) and 200 (revisions); an empty list returns before any IN.
- `form_data` columns are NOT NULL, so `NOT (<leaving>)` never drops a row to NULL.
- Bell rows: every kind binds by action and column (`order_return`'s `form_id` is the return, `goal_reached`'s the span); every writer of the ten kinds stores the record's id where the kind reads it. Pages and products in the Recycle Bin keep their rows (`page`, `products.recycled`), so the orphan steps never take a binned record's rows. Every `DELETE FROM` of the record tables in the callers is followed by its bell delete, but the starter removal's (#16784).

## What was left?
- A page, a style or rich text that links an upload by `/files/<name>`: ownership is by id (`record-file-ownership.md`); a record's upload linked by name goes with the record.
- The starter removal (`pg_idt_remove_starter()`) deletes the submissions (`form_data`, `forms`), signatures and comments of its pages by a condition, without their uploads (orphan files) and without their bell rows. Both in issue #16784: the file was held by another hunt's PR; the bell fix is `pg_notification_delete_record_gone()` for `form_id` and `comment_id` after the `$by_page` loop.
- Comment attachments (`edit_comment.php`, the comments API, `comment_own.php`, page deletes) ask only other comments before deleting the file, not `pg_record_file_id_uses()`.
- `privacy_request` bell rows name the request only in the title; no record kind covers them.

Related: docs/memory/designer/record-file-ownership.md, docs/memory/ui/bell-row-deleted-record.md, docs/memory/ui/bell-row-deleted-record-paths.md
