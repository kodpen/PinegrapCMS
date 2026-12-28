---
name: get-file-no-folder
description: A picture in no folder (folder 0) broke for signed-in members where PHP shows warnings; db_value() of get_file.php answers null for no row (#19365)
---

## Why was a picture in no folder broken for a signed-in member?
- A form without an upload folder stores its files with folder 0. `check_edit_access()` asks that folder's parent; there is no row, and `db_value()` of `get_file.php` read `$row[0]` of null. Where `display_errors` is on, the warning went out ahead of the picture's bytes. Visitors and staff never reach the query, so they saw it.
- `db_value()` there answers null for no row, as the one in `includes/fn/core.php` does.

## Which other reads had the same pattern?
- A comment's file on a form item view page: the page's `form_item_view_pages` row or the submitted form may be gone. Without the row, or without the form on a page with no submitter security, the file opens as before; a lost form is else read as one nobody sent (staff still open it).

## Did who may see a file change?
- No. Tried on a sandbox with warnings shown, old against new, with the same HTTP status for a visitor, the member who sent it, another member and staff.

Tests: `tests/get_file_no_folder_test.php`.

Related: docs/memory/platform/get-file-user-once.md
