---
name: table-empty-row
description: The sentence of an empty table that scrolls sideways on a phone: pg_table_empty_row() keeps it in the middle of the visible part and wraps it; which lists use it, which still write their own row
---

## How does an empty table say so?
- `pg_table_empty_row($columns, $html)` (`includes/fn/output.php`, beside `pg_empty_state()`) returns the row: `data-pg-sort-fixed`, one cell over all columns, the sentence in a box as wide as the visible part of the table, not as the table.
- Before it each list wrote `<td colspan="…" class="text-center fg-secondary py-7">`: centred over all columns, the sentence was cut at a phone's edge or stood outside it (#21072).

## How does the box know the visible width?
- `.pg-table-empty` (`backend.src.css`): the element holding the table is a size container, the box is `100cqi` wide and sticks to the start edge, so it also stays put when the headings are scrolled sideways.
- The table's own parent must be the element that scrolls (`.table-responsive`, `.pg-report-frame-body`).
- The audit log's phone rows are blocks with 8 px of padding; its empty row drops it, or the box would stick out.

## Which lists use it?
- ERP: Audit Log, Bank statements, a bank statement, Cheques and notes, Edit Invoice (its lines), Edit Till (its Cash Book, under the opening balance), Expenses, Profit, Profitability, Purchase orders, a receipt or payment (its invoices), Stock and cost, a stock count, VAT report (#21073).
- An application programme: the Applications and the Decisions tab (#21309); at 390 px the Decisions hint ran past the edge.
- Still with a row of their own, held by other PRs on 2026-12-26: `edit_erp_account.php` (#21513, #21606) (#21072); the Customers Report's rhythm list (#21047).
- Quotes, Repeating invoices and Stock counts draw `ws-empty` in place of the whole table (`erp/erp-quotes-hunt.md`). Short left-aligned rows (the ERP overview, Accounting export) are read whole and stay.

Test: `tests/table_empty_row_test.php`.
