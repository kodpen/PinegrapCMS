---
name: bug-hunt-areas-list-table-quick-edit
description: Bug hunt of the list table driver and the Pages list quick edit (area 60, 2026-12-04, PR #13305): the three faults fixed and what was read clean
module: list_table, list_table_edit
---

## Which area was hunted?
- Koordinatör Beta (2026-12-04), area 60: `includes/fn/list_table.php`, `list_table_edit.php`, `includes/panel/lists.php`, `assets/js/pg_list_table.js`, `pg_list_table_edit.js` and their tests. Earlier hunts had read only the driver's CSS and phone layout. PR #13305.

## What did it fix?
- Select all stamped the selection with the browser's clock, and the server keeps only rows created up to that moment (`created <= as_of`). On a computer whose clock ran behind the server's, a bulk action left out the newest rows the list showed. The list prints `data-pg-list-now`; the driver keeps `clockOffset()` and stamps the server's now.
- A cell edited again while its save was on its way waited for the save, but the answer put the saved value back into the field, so the newer value was never sent (a select stepped twice with the arrow keys came back to the first step). `quickSave()` keeps the newer value in the field and saves it next.
- A list printed whole sorted an open quick edit field by the cell's `textContent`: empty for an input, every option for a select, so a heading click on an editable column left the rows in place. `sortCellValue()` reads a cell as the search does (`searchText()`).

## What was read clean?
- Keyset paging (`pg_list_table_keyset_where()`): ties end on the id, NULL is lowest ascending and last descending, a NULL cursor value keeps only the IS NULL rows and further levels; cursor values are bound, never SQL.
- The cursor: base64url only, 4 KB at most, the sort key must match, values text or null, a cursor of another sort restarts the list; a tampered id only moves the start.
- Branch lists (Communication › Sends, Content review): numeric `sid`/`row_id` order the same way as `rid`/`item_id` inside a branch.
- The search: LIKE wildcards and the backslash escaped in the bound pattern; sort SQL comes from the column specs and the checked levels only.
- Pages quick edit: the page folder's edit right on every write, the destination folder's on a move, rename by the page screen's rules (`check_name_availability()` over pages, files, short links and the root), form name unique, type change by the page screen's rules, the same value writes nothing; the parse keeps a select to its offered options.
- The rows action's gate (each list's source answers null), the token, a later rows request winning over an earlier one, the "Show more" button hidden while a batch loads.

Related: docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/list-table-quick-edit.md, docs/memory/ui/list-table-driver-sort.md
