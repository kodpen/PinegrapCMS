---
name: erp-stock-count-scan-stock
description: A stock count line keeps the store's stock at its last scan (scan_stock), so applying the count keeps sales and purchases made while it was open (#13161)
---

## What does a line keep? (`includes/erp/stock_counts.php`, step 11.0.66)
- `erp_stock_count_items.scan_stock` (INT NULL) is the store's stock at the line's last scan (`erp_stock_count_add()`) or changed hand correction (`erp_stock_count_save()`). An unchanged figure, posted for every line with the apply, keeps the stock of its last scan.
- NULL, not 0, on lines stored before 2026.11.0: a stock of 0 at the scan differs from none kept.

## What does applying set?
- `erp_stock_count_target()`: counted + (stock now - `scan_stock`), read under the apply's row lock so a sale booked during the apply waits and is kept too. A result below zero is 0: `inventory_quantity` is unsigned and a sale stops at 0 the same way.
- A line with `scan_stock` NULL sets the counted figure, as before. `system_before` keeps its meaning: the stock just before the apply.
- The API's dry run (`POST /erp/stock-counts/{id}/apply`) counts changes by the same rule in SQL.

## What does the screen show?
- On an open count, under the Stock figure of a line whose stock moved: "12 counted, 2 went out after the scan, stock becomes 10" (or "came in"), from `erp_stock_count_line_note()`. A line with none kept says applying sets the counted figure; the Apply the count confirmation gives how many such lines there are.
- The Difference column is what the apply changes (open) or changed (applied): target - stock.

## Why?
- Owner (2026-12-05): movements made while a count is open are kept, with a new nullable column (decision record PR #13564; not chosen: reusing `system_before`, or a warning only).
- Symptom (#13161): a count opened in the morning set the evening stock back to the morning's shelf: pieces sold during the day went back on sale and could be oversold; pieces received from a purchase invoice were lost.
- Pinned by `tests/erp_stock_count_scan_stock_test.php`.
