---
name: starter-removal-uploads
description: The starter site removal deletes the uploads of the submissions, signatures and comments it removes, only those nothing else names, and their bell rows (issue #16784, PR #16832)
module: install_starter_leftovers
---

## What goes with the starter pages' submissions, signatures and comments?
- `pg_idt_remove_starter()` (`includes/install_starter_removal.php`) deletes the `form_data` and `forms` rows of the removed pages' forms and their `form_signatures` and `comments` rows by a page condition (the page is gone).
- Before those deletes it reads the file ids they name: `form_data.file_id` through `forms.page_id`, and the file column of every table in `pg_idt_page_upload_columns()` (`form_signatures.file_id`, `comments.file_id`).
- After the deletes it asks `pg_record_files_owned($ids)` with no leaving condition (the rows are gone) and deletes only what it gives back (`pg_record_files_delete()`): uploads (`attachment = 1`) nothing else names. A library picture or a file another record holds stays (`designer/record-file-ownership.md`).
- It asks after the deletes, not with a leaving condition before: the condition only covers `form_data`, and a signature's or comment's own row would still name its file.
- Then `pg_notification_delete_record_gone()` for `form_id` and `comment_id` takes the bell rows of the deleted submissions and comments with their read marks (`ui/bell-row-deleted-record.md`).

## Why? (PR #16832)
- Before, a submitted file, a signature image or a comment attachment of a site that ran with the starter pages stayed in the file manager and on disk, named by nothing; the bell kept "A custom form was submitted" and new comment rows opening gone records.

## What keeps it whole?
- `short_links` goes with its page but is not in `pg_idt_page_upload_columns()`: a short link only opens a file, the file is not its own.
- `tests/install_starter_removal_files_test.php` fails when a table going with its page (`pg_idt_page_row_columns()`) holds a file by id (`pg_record_file_id_uses()`) and is missing from the upload list.

Related: docs/memory/platform/starter-removal-hunt.md, docs/memory/designer/record-file-ownership.md
