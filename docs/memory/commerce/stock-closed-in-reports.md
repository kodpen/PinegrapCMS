---
name: stock-closed-in-reports
description: Units at a stock location closed to sale in the reports: counted apart in every figure of what the stock is worth, left out and named in what can be sold or ordered; every reader listed
module: stock_closed_report
---

## Do units at a closed location count in the stock's value?
- Owner (2026-12-24, poll 454): yes. They cannot be sold and are the shop's property all the same: a figure of worth counts them and shows "for sale" and "closed to sale" apart, with the sum.
- A figure of what can be sold or must be ordered leaves them out and says in one line how many lie closed (`pg_stock_closed_note()`).
- A site without a closed location sees the screens as before and reads no stock row (`pg_stock_closed_from_sql()` is '').

## Where are they read?
- `includes/fn/stock_closed_report.php`, loaded by its callers: `pg_stock_closed_units()` (per product), `pg_stock_closed_attach()` (`closed_quantity` on rows, one read), `pg_stock_closed_sum()` (pieces, and value at the price; the Recycle Bin left out).

## Which figures of worth are there?
- None counts the units a supplier feed writes, those at the default location; the closed ones are the shop's (`erp/erp-stock-supplier-own-units.md`).
- Stock and cost, its Excel, the accountant's pack (sheet Stock value and Summary): `erp_stock_worth()`, at the average cost, printed through `erp_stock_worth_whole()`. The extra columns are drawn only while something lies closed.
- Both dashboards' Stock Value: `pg_dashboard_stock_summary()`, at the selling price.
- The average cost itself is taken over the closed units too (`erp_stock_basis()`): without them a purchase moved the average as if they were gone, and their value with it. Opening costs counts them in "on hand".
- Dead stock value (Stock Planning, `dead_value`) is of the units for sale: it says what to sell off.

## Which figures leave them out?
- Stock Planning, Minimum stock, Low stock on Stock and cost, the Operations Desk on both dashboards, the products list's Running low and Out of stock views: each has the line.
- `GET /erp/stock-plan` and `GET /erp/stock/levels`: `closed_quantity` beside the stock. The low stock bell and the digest's "running out" say nothing of them.

## What does the stock history show?
- A location closed now is named "… (Closed to sale)", its old moves too: a move does not keep what the location was then (`pg_stock_move_location_names()`).

Tests: `tests/stock_closed_report_test.php` (one test finds every product of a price or cost with the stock).

Related: docs/memory/commerce/stock-locations-closed.md, docs/memory/commerce/returns-goods-report.md
