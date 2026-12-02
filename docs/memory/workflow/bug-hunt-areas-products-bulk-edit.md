---
name: bug-hunt-areas-products-bulk-edit
description: Bug hunt of products bulk editing (2026-12-02): Modify Selected (edit_products.php) and the Catalog Manager bulk edit; four faults fixed, what was read clean, the sandbox screen check
---

## What was the area?
- Products › Modify Selected (`edit_products.php`, dialog `includes/templates/edit_products.php`) and the Catalog Manager bulk edit (`pg_explorer_handle_products_bulk_edit()`, `includes/explorer/handle_products_bulk.php`; panel `openBulkProductsPanel()` in `view_folders.php`): price, stock set/increase/decrease, out-of-stock mark, status, tax rate, zones, groups, barcodes, the Recycle Bin, stock per location, the notice after the save.

## What did it fix?
- Catalog Manager: a negative quantity was taken. "Set to -5" stored 0 on every selected product; an increase or decrease by -5 wrote nothing and said "stock quantity changed". Now read by `pg_products_mass_quantity_value()` and refused, as Modify Selected refuses it.
- Catalog Manager: a tax rate outside 0..100 was held to the bound by `parse_tax_rate()` (150 stored 100). Now "Enter a tax rate between 0 and 100." (`pg_tax_rate_problem()`).
- Catalog Manager: a product whose only change was refused (price to zero or below or past the top, count past the top) was counted as updated and queued for the marketplaces; at a location a count found too large was counted twice. Now skipped before any write; a run that wrote nothing answers `error` (`pg_explorer_bulk_edit_status()`), so the panel stays open; "stock quantity changed" only when a count was written. Same rule as Modify Selected's #4215.
- Modify Selected: Assign Barcodes with every product already carrying one came back with no word; now "No barcode was assigned: a product that already has a barcode keeps it."

## What read clean?
- Modify Selected: binned products skipped, refused prices counted, relative stock write in the UPDATE, out-of-stock rule, location writes, price history only for moved prices, the amount read the panel's way.
- Catalog Manager: live products only, price refusal and rounding (`pg_percent_off()`, `round()`), group pickers limited to live groups, location select.

## The screen check
- `setup_sandbox.sh`, Turkish panel, Products list and Modify Selected at 1,440 and 390 px, light and dark: no page wider than the viewport, no script error. A refused decrease came back with only "1 ürünün fiyatı sıfıra ya da altına ineceği için değiştirilmedi."
- A test driver's `fill()` on the masked amount box sets "0,05" for 5000; typing gives "5.000,00". Use `pressSequentially()` on that box.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/products-bulk-change-stock-bin-price.md
