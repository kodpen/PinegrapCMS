---
name: dashboard-first-paint-cost
description: What welcome.php's first paint costs, part by part, on a seeded sandbox (PR #17254): what was moved out, what is left with its figure, the products out_of_stock count without an index
---

## How was it measured?
- Sandbox (`tools/setup_sandbox.sh`), PHP 8.3 built-in server with opcache, MariaDB 10.11 on the same host. Seeded: 300,000 visitors, 200,000 log rows, 60,000 contacts, 100,000 form records, 100,000 orders with ship-tos and items, 20,000 products, 50,000 comments, 5,000 users.
- Xdebug profile per function on a second server (`-d xdebug.mode=profile`, trigger), MariaDB slow log at `long_query_time 0` for each query.

## What did the stale-cache paint cost, and what moved?
- New dashboard, before: 0.45 s, of it System Status build 0.42-0.49 s: CA store probe 265 ms (`system-status-ca-bundle.md`), write permission walk 87 ms, visitor table figures 67 ms. Now the probe runs only when due and the card comes after the page (`dashboard-v2-status-later.md`): 0.17 s.
- On a real site the build is the long tail: up to 5 s probe, up to 10 s walk budget (`pg_write_permission_time_budget()`), the GitHub tree fetch every 12 h and the hourly file hashing. These now run in the card's own request, with the session closed.

## What is left in the first paint?
- Brief (`pg_dashboard_brief()`, both dashboards): 110 ms with 100,000 orders. Its pending-to-ship count (`brief.php`, orders × ship_tos × order_items of 30 days) 38 ms with indexes used; the sales-map count by country 15 ms; `pg_settings_link()` 13 ms.
- Panel frame on every screen: `output_header()` 40-130 ms, of it the language map read (`pg_lang_cache_read()`) up to 100 ms cold and the menu counts.
- `pg_product_out_of_stock_menu_count()`: `COUNT(*) FROM products WHERE out_of_stock = '1' AND recycled = '0'` reads every product (20,027 rows, 7 ms), once a minute per session (kept in `$_SESSION['software']['menu_counts']`); `products.out_of_stock` has no index.
- Architect (2026-12-21): no index and no index step for it; one read per person per minute is enough (#17254).
- 64 `information_schema` column probes per paint until the schema cache file is read on web requests (PR #17239, `api/site-api-request-cost.md`).
- SQL in total: 141 queries, 0.10 s of the 0.17-0.19 s warm paint.
