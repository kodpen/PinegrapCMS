---
name: table-empty-row
description: The sentence of an empty table that scrolls sideways on a phone: pg_table_empty_row() keeps it in the middle of the visible part and wraps it; which ERP lists use it, which still write their own row
---

## How does an empty table say so?
- `pg_table_empty_row($columns, $html)` (`includes/fn/output.php`, beside `pg_empty_state()`) returns the row: `data-pg-sort-fixed`, one cell over all columns, the sentence in a box as wide as the visible part of the table, not as the table.
- Before it each list wrote `<td colspan="…" class="text-center fg-secondary py-7">`: centred over all columns, the sentence was cut at a phone's edge or stood outside it (#21072).

## How does the box know the visible width?
- `.pg-table-empty` (`backend.src.css`): the element holding the table is a size container, the box is `100cqi` wide and sticks to the start edge, so it also stays put when the headings are scrolled sideways.
- The table's own parent must be the element that scrolls (`.table-responsive`, `.pg-report-frame-body`).
