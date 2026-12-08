---
name: bug-hunt-areas-list-export-core
description: Bug hunt of "Export this view to Excel" core (2026-12-08): request, scope, ticket, columns, cell text, row limit, file; a picture first column and glued badges fixed
module: list_view_export
---

## Which area and files?
- The core of "Export this view to Excel": `includes/fn/list_view_export.php` and the export actions in `includes/panel/lists.php` (`list_table_export`, `list_table_export_ticket`). Tests: `tests/list_view_export_test.php`, `tests/list_view_export_action_test.php`.
- Read: the request from the form, the selection or the search as scope, the 1,000-row walk, the row and id limits and their refusals, the ticket of a list printed whole, the columns chosen and skipped, cell text taken out of HTML, the file name, send and delete.

## What was fixed?
- A list whose first column is a picture (Contacts' Image, Duplicate Products' Image) wrote it as the file's first column, empty on every row: the first column was put in front whatever its kind. Now an `image` or `actions` first column is never put in front (`ui/list-view-export-core.md`).
- Badges drawn side by side were glued into one word: a variant set's attributes "RedBlue", an offer's flow "Cart over 100→ Free shipping", WAF signs. An element closed straight before the next opens now reads as a space; `<sup>`/`<sub>` stay on their word.

## What read clean?
- The request: a condition selection brings its own parameters and search, picked ids ignore the search box; a bad selection or parameters is 400.
- The scope joins the selection to the list's own WHERE (rights first); the first batch's count is checked against 100,000 before anything is written; a restarted cursor, a failed batch, the view growing past the limit or a written count unlike the read count deletes the file and refuses.
- The ticket: one per session, 120 s, used once, `hash_equals`, another list's ticket left alone; an id the screen no longer prints is 409, never a short file.
- The file name, the sheet name (cut and cleaned by `pg_xlsx_write_book()`), the Site Log line, the temporary file deleted after sending.

## What was left, and why?
- A hidden element holding another element of its own tag (`<span hidden><span>a</span>b</span>`) leaks its tail text: no list cell draws one today.
- A date before 1899-12-30 gets a wrong serial in `pg_xlsx_date_serial()` (an absolute day count): outside this area, and Excel shows no date before 1900.
