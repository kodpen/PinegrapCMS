---
name: price-history-hunt
description: Price history bug hunts (2026-12-11, 2026-12-18): legacy pages print the reference, rows of another currency, the recorder after a failed chunk, the supplier source; what read clean, what was left
---

## What did the first hunt fix (2026-12-11)?
- Legacy Catalog Detail (`get_catalog_detail.php`) and Search Results (`get_search_results.php`) print the price before the discount under an offer's price, as the Catalog page does (product-reference-price-storefront.md). The starter `includes/templates/catalog_detail.php` does not print it: the layout converter has no token for the line. Tests: `tests/price_reference_pages_test.php`.

## What did the second hunt fix (2026-12-18)?
- After a change of the base currency the reference price read the old currency's rows as prices of the new one: USD to TRY showed "Lowest price of the last 30 days: ₺100" beside a ₺2,700 offer.
- Now `pg_price_history_window_sql()` reads `currency`; `pg_price_history_reference()` and `pg_price_history_reference_window_end()` take the base currency and leave rows of another out (`pg_price_history_row_other_currency()`; a row without a currency counts as the base's).
- A window whose start row is in another currency, or whose oldest row left is younger than it with older rows in another, gives "Current price", as before the `initial` row.
- `pg_price_history_record()` returned at the first failed statement, so a bulk flush (import, mass edit, supplier feed) lost the rows of every later chunk. A failure now costs its own chunk.
- The `GET /products/{id}/price-history` description lists `supplier` (a supplier feed's price rule, explained in its details).
- A row of the old base of the shop's last move (`base-currency-move-job.md`) arrives there already at the move's rate; only rows of any other currency are left out.
- Tests: `tests/price_history_test.php` (other currency, window end, window query, recorder), `tests/api_price_history_test.php` (every source named).

## What was left?
- Order form pages and the cross-sell and related cards show an offer's price without the reference: issue #15099.
- `pg_sales_watch_price_history_sql()` takes the row before its 30 days by `MAX(id)`, not by time, and mixes currencies after a base currency changed without the move (with it, rows are read at the move's rate): the numbers are the same (products.price is not converted), so the usual price is unchanged until the merchant reprices, then moves within 30 days.
- A sum bundle refreshed after a component's import, API or supplier price writes its row as `panel` (`pg_bundle_refresh()` takes no source).
- A marketplace account whose price rules are removed keeps its last channel row; no reader of the reference or the shield reads that channel.

## What read clean?
- Every writer of `products.price` records its change: product screen, list quick edit, Catalog Manager quick price and bulk edit, Edit Selected, CSV and store-platform imports, supplier feeds, API create, update and batch, Workspace, duplicates, bundle refresh, product create (variant rules included). Deletes forget the history.
- Marketplace channel rows (`mp_pricing_history_record()`, sources `rule`, `panel`, `repricer`), the offer pass (guest view, rounding, marker, idle, lock, resume), the retention trim (kept rows, chunks, deletes), the window query and page-since read, the API list (cursor both ways, since, channel check), the sales watch's `offer` exclusion.
- The `(int)` casts of offer prices on the product page are on whole numbers (`get_discounted_product_prices()` rounds with `pg_percent_off()`).

## What could not be verified?
- No database or sandbox run: the currency change and a failed chunk were checked with unit tests only.
