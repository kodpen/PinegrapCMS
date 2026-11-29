---
name: bug-hunt-areas-screen-product-stock
description: The screen hunt of "All Out of Stock Products", "Running low" and the quick edit the dashboard's "Add stock" opens (2026-11-29, bug-hunt-areas-11): what was opened, found and read clean
---

## Which area was it?
- `screen-product-stock` of `bug-hunt-areas-11.md`: Products' "All Out of Stock Products" and "Running low" views and the quick edit the dashboard's "Add stock" opens (`?quick=1`), held against `ui/daily-work-drawing.md`, board B, and `ui/product-list-stock-views.md`.
- Held and not touched: `includes/dashboard/v2/cards/queue.php` and `assets/css/backend.src.css` (open PRs).

## What was found and fixed?
- The two stock views opened on the sort kept from All Products, not their own: `pg_product_list_view_switched()`.
- Out of stock's SEO and Impact headings did not sort, unlike every other view.
- The stock cell's amber ignored the low-stock line: a product "Running low" listed at 15 under a line of 20 was green. `pg_pb_stock_cell_tone()`.
- Details and symptoms: `ui/product-list-stock-views.md`.

## What was opened and read clean?
- On a sandbox, 1,440 and 390 px, light and dark, with `ECOMMERCE_LOW_STOCK_THRESHOLD` 5: both views with `?quick=1` (quick edit on), three out-of-stock rows with a 39-character product code and a long Turkish short description; both views empty ("No records found."); no line set (the `low_stock_products` link falls back to All Products, quick edit on). No overflow, no PHP warning in the HTML, no console error but the 422 of a refused edit.
- Quick edit of Inventory Quantity: -3, "abc" and "1.200" refused with the range message in the cell; 0 saves rose; 6 on an out-of-stock row saves and clears the out-of-stock flag.
- At 390 px the list scrolls inside its card (`.pg-list-table-scroll`) on every list, not only here.
- The dashboard's two "Add stock" rows link as memory says; on a new site the first-day dialog "What is this site for?" covers them until answered (area `screen-dashboard-first-day`).

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/product-list-stock-views.md
