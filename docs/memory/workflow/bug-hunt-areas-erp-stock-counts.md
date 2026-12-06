---
name: bug-hunt-areas-erp-stock-counts
description: Bug hunt of ERP stock counts (2026-12-04): untracked and bundle lines on apply, products a location kept above the count, the API refusal codes; issue #13161
---

## Which area and files?
- `erp-stock-counts`: Stock counts list (`erp_stock_counts.php`), one count (`erp_stock_count.php`), Stock and cost (`erp_stock.php`), `includes/erp/stock_counts.php`, `stock_levels.php`, `stock.php`, `api_stock.php`. Stock Planning was hunted before (`bug-hunt-areas-stock-planning.md`) and was not read again.
- Hunted in the PR `[iş] Bug hunt — erp-stock-counts`.

## What was fixed?
- A product scanned and then switched to untracked (or made a bundle) before the apply had its stock set by the apply; counted 0 marked it out of stock, which delisted it from the marketplaces. Apply leaves such lines alone and the screen says why (`erp/erp-stock-count.md`).
- With stock locations a count below the stock left the pieces held at other locations, and the screen said the stock was set to the count. The apply now warns with each such product, counted / stock now.
- The count API answered a bundle and a sum past the limit as 409 `stock_count_not_open`; they are 422 on the item now, and the dry run's change count leaves untracked lines out.

## Which issue was opened?
- #13161: sales and purchases made while a count is open are undone when it is applied (needs the stock at the scan stored: schema and behaviour decision).

## What read clean?
- The read-only gate (`validate_erp_access()` refuses every POST), the open-status checks of scan, save, apply and cancel, the apply's row lock and one transaction (a count is not applied twice), whole-piece and limit checks, variants (each variant is its own product row and line), the period lock (a count posts no ledger row), empty states of both screens.
- A count announces no `inventory.changed` and mails no back-in-stock notice: decided (`commerce/back-in-stock-notices.md`).

## What was not run?
- No database: the apply is pinned by pure functions and source checks in `tests/erp_stock_count_apply_test.php`.
