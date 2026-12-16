---
name: stock-locations-hunt
description: Bug hunt of stock per location (2026-12-11): location names unique for the stock:<name> import, the transfer notice's SKU escaped, bundles out of the stock columns; what read clean and what was left
---

## What was fixed?
- Two locations could share a name (case and spaces aside). The export then wrote two `stock:Shop` columns and the import matched both to one location: a file brought back wrote one location's figure into the other's. `pg_stock_locations_save_plan()` now refuses a name changed onto another location's, and a New location named as one there is (`name_taken`, "Another stock location has this name. Give each location its own name.").
- Names stored twice before the rule are left alone, so the card (and the rest of the Ecommerce settings, which stop on its errors) still saves; renaming one fixes the export.
- The Transfer dialog's "{n} units of {SKU} were moved." notice is HTML and printed the SKU raw; it is escaped now (an imported SKU can carry markup).
- A bundle exported its `product_stock` rows (seeded with the first location, never kept up) as its `stock:<location>` cells, and an import wrote its rows and moves although the import recomputes every bundle at its end. Now its cells are empty (`pg_stock_export_cells()` with `bundle`) and `pg_stock_import_write()` leaves a bundle alone.
- A `stock:<name>` import heading typed in Turkish capitals (`stock:KADIKÖY` for Kadıköy, `stock:İZMİR DEPO` for İzmir Depo) was left in the unknown headings and its figures not written: `mb_strtolower()` folds I to i and İ to i plus a dot. The import and the save plan's same-name check now fold with `pg_list_search_fold()` (commerce bug hunt, 2026-12-16), so the check still guards what the import tells apart.

## What read clean?
- The writer (`pg_stock_change()`, `pg_stock_set()`, the plan, the guarded statements, the no-locations path), the transfer and its check, the history's filters and condition, the API's levels, `location` parameter and transfer, the barcode screens' location, the order's location at checkout and completion, the sale take and its retry, `pg_stock_total_write()` and its callers, the tracking sync on the product screen and import.

## What was left?
- An API `set` on an untracked product at a non-default location switches tracking on, and the writer seeds the stale total at the default first, so the new total is that plus the figure set. The product screen does the same when tracking is switched on; changing it is a behaviour question.
- The API and the scans accept a turned-off location; only the transfer refuses one as its target.
- The product screen's "Stock history" link filters by SKU; a catalogue holding a duplicate SKU from before the uniqueness check opens the first product's history.

Related: docs/memory/commerce/stock-locations-moves.md, docs/memory/commerce/stock-locations-screens.md
