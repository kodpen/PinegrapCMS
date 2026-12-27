---
name: erp-stock-count-scan-stock
description: A stock count line keeps the shelf at its last scan (scan_stock = stock + units of orders not sent yet), so an apply keeps later sales and sells no held unit twice (#13161, #19307)
---

## What does a line keep? (`includes/erp/stock_counts.php`, step 11.0.66)
- `erp_stock_count_items.scan_stock` (INT NULL) is the store's stock plus the units that orders waiting to be sent or for their payment hold (`pg_stock_count_held()`, `erp-stock-count-held-units.md`) at the line's last scan (`erp_stock_count_add()`) or changed hand correction (`erp_stock_count_save()`). An unchanged figure, posted for every line with the apply, keeps the stock of its last scan.
- NULL, not 0, on lines stored before 2026.11.0: a stock of 0 at the scan differs from none kept.
- Both functions load the reader's file themselves: no other door of the count does.

## What does applying set?
- `erp_stock_count_target()`: counted + (stock now - `scan_stock`), read under the apply's row lock so a sale booked during the apply waits and is kept too. A result below zero is 0: `inventory_quantity` is unsigned and a sale stops at 0 the same way.
- Example: 10 on the shelf, 3 of them held, stock 7: kept 10, counted 10, the apply leaves 7. An order after the scan is taken off once; a held order cancelled before the apply gives its units back; one sent moves nothing.
- A line with `scan_stock` NULL sets the counted figure, as before. `system_before` keeps its meaning: the stock just before the apply.
- The API's dry run (`POST /erp/stock-counts/{id}/apply`) counts changes by the same rule in SQL.

## What does the screen show?
- On an open count, under the name of a product whose stock moved: "12 counted, 2 went out after the scan, stock becomes 10" (or "came in"), from `erp_stock_count_line_note()`; held units are named as pieces "for orders waiting to be sent" and "for orders waiting for their payment".
- The Scan card says to count such pieces too, and an applied line whose stock is not its count says why (`erp_stock_count_applied_note()`). A line with none kept says applying sets the counted figure; the Apply the count confirmation gives how many such lines there are.
- The Difference column is what the apply changes (open) or changed (applied): target - stock.

## Why?
- Owner (2026-12-05): movements made while a count is open are kept, with a new nullable column (decision record PR #13564; not chosen: reusing `system_before`, or a warning only).
- Symptom (#13161): a count opened in the morning set the evening stock back to the morning's shelf: pieces sold during the day went back on sale and could be oversold; pieces received from a purchase invoice were lost.
- Symptom (#19307): pieces of paid, unsent orders stand on the shelf but left the stock at the sale; counting them made them sellable again. The short pick reads the same units for its location: `commerce/pick-pack-short-count.md`.
- Later the units of orders waiting for their payment and of orders without a shipping address joined them (`erp-stock-count-held-units.md`).
- Pinned by `tests/erp_stock_count_scan_stock_test.php`.
