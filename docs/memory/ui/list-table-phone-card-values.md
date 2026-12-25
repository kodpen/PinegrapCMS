---
name: list-table-phone-card-values
description: The phone card below 768 px: a .text-nowrap cell wraps instead of being cut; the card's "Details" moves focus into the sheet, Escape closes it, focus comes back to the button
module: list_table
---

## Why did long names end in "…" on a phone card?
- Many lists print the name cell with `align-middle text-nowrap` (All Styles, Pages, Products and the other `pg_list_cell()` lists). `.text-nowrap` is an unlayered utility, so it beat the card's `white-space: normal` in `@layer custom`: "emailer-inline_order_shipped(custom)" showed as "emailer-inline_order_sh…" though the card shows a value whole (`list-table-phone.md`).
- Now the phone block of `backend.src.css` has `td.text-nowrap { white-space: normal !important; }`, as `.text-end` is beaten there. From 768 px the list keeps one line. Pinned by `tests/list_table_phone_label_test.php` (bug hunt, #13122).
- `.pg-cell-truncate` (the account name on ERP Invoices and Accountant) wraps there too: its 15rem on one line were wider than the value column, so the name ran past the card without an ellipsis (found with #17670).

## Where does focus go when a card's "Details" opens the sheet?
- Into the sheet, on its Close button: before, focus stayed on the card's button under the sheet, and a keyboard or screen reader user went on through the covered list.
- Close or Escape (inside the sheet, below 1024 px) closes it and gives focus back to the card's "Details" while that button is still on the page, else to the bar's Details switch: the pure `detailsReturn(trigger, switch)` in `assets/js/pg_list_table.js`, Node test `test_list_table_js_details_return`. Close from the bar's own switch still returns to the switch.

## How is an empty cell found and left out?
- The pure `cellEmpty()` and `cellShows()` (the details panel's test too) in `assets/js/pg_list_table.js`; `markEmpty()` runs on printed and loaded rows, `Driver.markCell()` after quick edit opens, closes or saves a cell (`pg_list_table_edit.js`). CSS hides `td[data-pg-empty]` in the phone block only. Node test `test_list_table_js_cell_empty_mark`.

## How does a card say what stands in a column it leaves out?
- `pg_list_cell_phone_line($html)` (`includes/fn/list_table.php`) wraps the words in `md:d-none` for a second line in another cell. ERP Invoices prints the Due Date's term ("3 days overdue", "Due today", "due in 5 days") under the status, from the same variable, only while money is owed (architect, 2026-12-24).
- The wide table, the search and the file do not move: the row already holds the words, and `pg_list_view_export_text()` drops a `d-none` element. The browser's sort reads a cell's text, so that cell names its `data-pg-sort-value`. A phone's details sheet shows the words under both headings.
- The Customer and Products cells of Orders carry `pg-orders-clip pg-cell-truncate`: 180 px on one line in the table, whole on the card.

Related: docs/memory/ui/list-table-phone.md, docs/memory/ui/list-table-details-narrow.md
