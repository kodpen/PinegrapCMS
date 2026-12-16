---
name: erp-stock-count
description: ERP stock count (4.100): scanning and corrections, applying it to products in one transaction, why it writes no stock move and carries no cost, what is kept, the event and the marketplace hook.
---

## How is a count taken? (`includes/erp/stock_counts.php`, 2026.4.4 step 4.100)
- A document of its own (`erp_stock_counts`, `erp_stock_count_items`; screens `erp_stock_counts.php`, `erp_stock_count.php`): each barcode or stock code read adds one, or the typed quantity, to that product's count (`erp_stock_count_scan()` → `erp_product_by_barcode()` → `erp_stock_count_add()`).
- Only stock-tracked products that are not bundles and not in the catalogue's Recycle Bin, in whole pieces: `erp_stock_count_product_refusal()` names the product and why, for the scan and the API.
- Before (ERP bug hunt, 2026-12-16) a binned product's barcode put it on the count and the apply set its stock, while every other ERP product door leaves the bin out. Pinned by `tests/erp_stock_count_binned_test.php`. Counts are corrected by hand (`erp_stock_count_save()`; an empty box takes the product off). Statuses: open (counting), applied, cancelled; only an open count changes.

## What does applying do?
- `erp_stock_count_apply()` sets `products.inventory_quantity` and `out_of_stock` for every product on the count, in one transaction, to `erp_stock_count_target()`: counted + (stock now - `scan_stock`), at least 0 (`erp-stock-count-scan-stock.md`). `system_before` is the stock just before the apply. Products not counted are left.
- It writes no `erp_stock_moves` row: a shelf correction is not a purchase or a sale and carries no cost, so the average cost does not move.
- Unlike the document flows, which change counts only after the commit (erp-stock-moves-and-cost.md), it writes `products` inside its transaction: on a `products` table still MyISAM (over the conversion limit) a failed apply keeps the rows it already set, the count stays open, and a second apply reads them as `system_before`.
- A line whose product stopped tracking stock or became a bundle while the count was open is left alone (`erp_stock_count_line_skip()`): before, apply set an untracked product's stock and, at 0, marked it out of stock, which took it off the marketplaces. The screen marks such a line ("Stock not tracked" or "A bundle: its products are counted") with no difference, and warns how many were left after the apply.
- With stock locations a decrease takes only what the default location holds (`commerce/stock-locations-total-writers.md`), so a product can end above its count. Apply returns those products (`above`) and the screen warns with `erp_stock_count_above_notice()`: counted / stock now, and to correct the other locations.
- After the commit: `pg_marketplace_product_changed()` for each product whose stock changed, and the `erp.stock_count.applied` event (`line_count`, `changed`).

## How is the quantity beside a scan read?
- `erp_stock_count_scan_quantity()` (`erp_stock_count.php` → `erp_stock_count_scan()`): an empty box is one piece, otherwise the counted list's rule, `/^\d{1,7}$/`. Anything else (`1.200`, `2,5`, `abc`) is refused on the code field with "A count is a whole number of pieces." and nothing is counted.
- Before, the box was cast with `(int)`: `1.200` with "Set the count to this quantity" set the count to 1, `abc` set it to 0 and `2,5` added 2. Pinned by `tests/erp_stock_count_quantity_test.php` (#3643).

## How does the API answer a refused item?
- `POST /erp/stock-counts/{id}/items` refuses an untracked product, a bundle or a binned one in its checks before writing (422 on `product_id`/`code`, as the screen's sentence). An add the count refuses (the reads' sum past the limit) is a 422 on `items[n].quantity`; 409 `stock_count_not_open` stays for a count closed meanwhile. Before, both were 409 `stock_count_not_open`. Pinned by `tests/erp_stock_count_apply_test.php`.
- The apply's dry run counts as changes only lines whose product tracks stock.
