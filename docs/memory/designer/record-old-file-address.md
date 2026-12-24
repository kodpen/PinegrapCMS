---
name: record-old-file-address
description: A replaced upload's old address leads to the file the record's field has now: form_old_file, who is sent on, the plain 404, kept names, when the rows go (#19358)
module: record_old_file
---

## What does the address of a replaced picture answer?
- Owner (2026-12-24, #19358): it sends the visitor on to the new picture while the record is on the site; the old file itself is gone at once. Before, a newsletter that went out in the morning and every feed reader showed an empty frame from the minute the photo was replaced.
- A 302 to the file's name of today, the query string (a picture's width) kept. `private, max-age=300` when a visitor who is not signed in may open it, else `private, no-store`: no shared cache keeps it, the picture may be replaced again.
- Whether this visitor may open the new file is asked first (`pg_record_old_file_opens()`), never wider than `get_file.php`, which asks again at the new address. A member's file only a classic page shows is refused here.
- Architect (2026-12-24): nobody may tell from the answer that a file once had the name. A refusal, a record gone or incomplete and a field left without a file get the site's own Page Not Found, as an unknown name does: same status, headers and body. An unknown name with an extension asks the same questions of the newest kept name, so the time tells nothing. A file put into the field later is found again.
- Decided in one place, `pg_record_old_file_send()`, called by `pg_short_link_not_found()` where a page is about to answer 404: a live file, page or short link of the name wins, a pattern link comes after it. `get_file.php` could not decide it: once it is loaded, the site's 404 page cannot be drawn.

## And a picture replaced in the Preview, whose file the History still holds?
- The file is there, but the record no longer shows it, so `get_file.php` refused it: a visitor of the old address met the sign-in page until the History let it go. Where it refuses such an upload it now asks `pg_record_file_replaced_by()` first and sends the visitor on (302, `private, no-store`) when everyone may open the field's file of today (`pg_record_file_anonymous_access()`). Every other case answers as before; staff still open the old file.

## Where are the names kept?
- `form_old_file` (`includes/fn/record_old_file.php`): the record, the FIELD and the name. The lookup reads the file the field has now, so three replacements all lead to the newest. At most 20 names a field, no backfill.
- Not as short links (`workflow/decisions-made-schema-52.md`): rows the site owner did not make would fill that screen, and `short_links.file_id` counts as a use of the file.
- No folder column: a file's address is its name alone and is unique over the site (`check_name_availability()` counts `files.name` without the folder, and the router looks a file up by name). A name has one row, of the field that had it last, and a new upload passes over a kept name (`get_unique_name()`).

## Which doors write and delete the rows?
- Written: `pg_submitted_form_set_upload()` (Edit Submitted Form, the site's edit form, the API), `pg_submitted_form_forget_replaced()` (an application's correction link), and `pg_record_old_file_replaced()` for the Preview's picture change and a restore. Only when another file takes the place: a file taken away keeps no name, also not when the History lets it go.
- Deleted: with the record, with the field, in an erasure, by the import undo, and when a new record gets an old id (`pg_record_revisions_forget()`).

Tests: `tests/record_old_file_test.php`, `tests/privacy_erase_test.php`.

Related: docs/memory/designer/record-file-ownership.md, docs/memory/platform/record-rename-address.md
