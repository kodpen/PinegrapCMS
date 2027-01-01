---
name: erp-stock-supplier-own-units
description: A product that follows a supplier feed and has the shop's own goods at other stock locations: which units the stock value, package, dead stock and dashboards count; its average cost
module: stock_supplier_held
---

## Which units of a followed product are the supplier's? (#24330)
- Architect (2027-01-01, #24294): those at the default stock location, where the feed's figure is written. The units at every other location are the shop's own goods, at one turned off or closed to sale too. A closed location is never the default (`stock-locations-closed.md`).
- 8 at the default location by the feed and 3 at another: worth 3. None elsewhere, or a product with no `product_stock` row: worth nothing. Without locations, or with one, the whole count is the supplier's. The feed taken off: all 11.
- Before, the whole count was left out, so the stock value was too low by the shop's own goods.

## Who answers?
- `includes/fn/stock_supplier_held.php` alone. `pg_stock_supplier_held()` gives each followed product its own units for sale, one query for 500 products; `pg_stock_supplier_attach()` puts `supplier_held` and `own_quantity` on rows; `pg_stock_own_units_sql()` is the same inside a query. The units at closed locations come from `stock_closed_report.php`, all of them the shop's.
- Asked by Stock and cost (list, total, Excel), the accountant's package, the Stock Value of both dashboards (at the selling price), dead stock (Stock Planning, `GET /erp/stock-plan`), the average cost, and the short picks of Profit and loss: one at another location is a loss of the shop's.
- A stock count's difference has no value for a followed product: it is written to the default location, the supplier's units.

## What do the screens say?
- Stock and cost: the product's whole count, under it "At the supplier: 8", or "At the supplier" when none of it is for sale as the shop's. The line over the list, "Left out of the stock value: the units of 2 product(s) that are at the supplier", opens the products that follow a feed.
- The accountant's package: the shop's own units on the sheet "Stock value", the supplier's on "At the supplier"; a product with both is on both.

## What is the average cost taken over?
- Architect (2027-01-01): the larger of two figures: bought less sold by the documents (`erp_stock_unsold_units()`), and the units at the locations other than the default. The feed's count never enters. The feed does not write the other locations, so their count can be relied on; this completes the ruling of 2026-12-25.
- The larger, not the sum: goods bought by a document and put at another location are in both.
- 3 at 330 elsewhere, entered without a document, and one bought at 400: 347.50. Before, 400. Averages already stored are not rewritten.
- Known limit: with documented goods at the default location and undocumented ones elsewhere, the units on hand are counted too few and the new purchase weighs a little too much. At which location documented goods lie is not known.

Tests: `tests/erp_stock_supplier_own_units_test.php`, `tests/erp_purchase_undone_test.php`.

Related: docs/memory/commerce/supplier-feed-stock-location.md, docs/memory/commerce/supplier-ships-direct-hunt.md, docs/memory/erp/erp-stock-feed-taken-back-cost.md
