---
name: list-import-products
description: Import Products cut off goes on from the row reached: one transaction a row with its mark, no stock written twice, what Continue refuses, what Give Up still pays, the kept columns
module: product_import_run
---

## What is the same as for the other lists?
- Continue, Begin Again, Give Up, the kept files, the log and the sweep: `list-import-goes-on.md`.

## How is a row known to be written?
- A row that writes does it in one transaction: product, stock, shelves, market prices, form values, price history, audit line, and its mark, a `config_text` row `list_run_<token>` that names the line and holds what the row adds to the result. After a cut the row is there whole or not at all, so a new product is never looked for by its code.
- Between `pg_product_run_write()` and `pg_product_run_commit()` nothing may leave the row (`continue`) or begin a transaction of its own (`pg_stock_change()` takes `transaction => false`).
- The rows a sale changes are locked in the sale's order: locations, `product_stock`, then `products`.
- A transaction the database gave up has lost the mark it began with: the import stops and can be continued.

## When do waiting orders get their goods?
- After the commit, by the stock the mark holds as "before". Asked twice it gives nothing twice: a line waits only for what it lacks.

## What is kept of the result?
- Every `$rows_` list of `import_products.php` by its name, and the lists and counts named beside them. A new list needs the name `$rows_…` and a place above the loop; it only grows at its end.

- What was read before the first row and is compared at the end (the prices subscriptions renew at) stands in the run's head (`price_renewed`).

## What is owed after the last row?
- The bundles and the marketplace queue (`pg_product_run_pay()`). Give Up, Begin Again and the sweep after 7 days pay them too. The price history is written with each row, so none is lost. After a cut the bundles' history and queue are looked after apart, as a cut inside `pg_bundle_refresh()` leaves a bundle that is no longer an old one; only its audit line can be missing then.

## What of settings changed before Continue?
- Refused: another date order, writing of numbers, shop currency, or currency of a market the file prices.
- The columns stay what they were read as: units, custom fields, the decimal comma of the file, a location or market renamed since. One deleted since has its column left out for the rest and named in the result.
- The first time's Update Existing Products stays in force; Begin Again takes the one ticked now.

## How was it tried?
- Each database send and file write of an import with stock locations, a market, a bundle and a waiting order was made the last one (`strace -e inject=…:signal=KILL:when=N`, 337 places), then continued and compared with an uncut run (2026-12-25).
- 2,000 products with three stock locations: a new file and an update take what they took before; a file that changes nothing about 1 ms a row more.

Tests: `tests/product_import_run_test.php`, `tests/helpers/product_import_run.php`.

Related: docs/memory/core/list-import-goes-on.md, docs/memory/core/list-import-key-codes-and-forms.md, docs/memory/commerce/product-import-row-refusals.md
