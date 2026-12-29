---
name: list-view-export-printed
description: Export this view to Excel on a list printed whole: the session ticket, the second GET heard in pg_list_table_printed(), the 20,000-id limit, refusals, the screens test
module: list_view_export
---

## Which lists have the button?
- Every list printed whole (`pg_list_table_printed()`) with a list name of the form `[a-z][a-z0-9_]*`, on a PHP with `ZipArchive` (`pg_list_table_exports()`); server lists as before (`list-view-export-action.md`). Same button, names and live-region texts.
- Disabled while a file is made, and when no row is shown or picked (`exportEmpty()`: a search that hides every row disables it).

## What does the browser send?
- `exportView()` in `assets/js/pg_list_table.js` posts JSON to `list_table_export_ticket`: `list`, `columns` (the shown keys in their shown order), `ids` and `title`.
- `ids` (`exportIds()`): the selected rows in the order on screen, a row the search hid included (it stays selected); none selected, the rows the search shows (`order()`). The browser's sort and search are in that order.
- With the ticket it loads the address it is on plus `pg_list_view_export=<ticket>` (`exportAddress()`, the hash dropped) into a hidden frame; the `pg_download` cookie ends the wait as on a server list, a JSON refusal in the frame goes to the foot's status line.

## What does the ticket hold?
- `pg_panel_list_table_export_ticket()` (`includes/panel/lists.php`, any_role + token, `write => false`) reads nothing: `pg_list_view_export_ticket_request()` checks the form, and `$_SESSION['software']['list_view_export']` gets one entry (`pg_list_view_export_ticket_make()`): a random ticket, the list, columns, ids, title, valid 120 s. A new ticket replaces the old one.
- More than 20,000 ids (`pg_list_view_export_max_ids()`): 413 with the row-limit text, no ticket. No ids: 400.

## What does the second GET do?
- The screen runs again by a GET, so its POST handling does not run; it reads its records with its own gate and rights. `pg_list_table_printed()` loads the module only when the address has `pg_list_view_export` and calls `pg_list_view_export_printed()`.
- The ticket must be the session's (`hash_equals`), of this list and fresh (`pg_list_view_export_ticket_valid()`); it is then deleted (used once). Another list's ticket is left alone, so on a page with several lists only the named one is written; an old one is dropped and the screen prints as usual. Headers already sent: no export, the screen prints.
- The rows of the ticket's ids are kept in its order (`pg_list_view_export_rows_by_ids()`), written by `pg_list_view_export_write()`, sent by `pg_list_view_export_send()` (Site Log line, `<list>-<YYYY-MM-DD>.xlsx`), and the request ends.
- An id the screen no longer prints (deleted, or out of the user's rights): 409 "The list has changed since it was shown. Reload the page and export again.", never a short file. A failed write: 500 as on a server list (`pg_list_view_export_refuse()`).

- All Duplicate Contacts is not built by `pg_list_table_printed()`: `view_contacts.php` calls `pg_list_view_export_printed()` itself. Without that the button failed at every size (#22988).

## Which screens may print first?
- None may send output before the list is built: `tests/list_view_export_screens_test.php` finds every screen that calls `pg_list_table_printed()` itself or through a module's function, and fails on an `echo`, `print`, closing PHP tag or HTML before that call.
- Not counted: an echo in a function, in a block that ends with `exit`/`die` after it (a CSV export, a JSON answer), or in an if-chain branch beside the one building the list (All Orders' exports). At VX3 no screen needed a change; the test's exception list is empty.

Related: docs/memory/ui/list-view-export-action.md, docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-table-printed.md, docs/memory/ui/list-view-excel-export.md
