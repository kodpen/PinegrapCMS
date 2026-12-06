---
name: bug-hunt-areas-order-shipping-reports
description: The order and shipping reports bug hunt (2026-12-01): a market cart counted in its own currency fixed, what read clean on the three screens and their helpers, what was left
module: order_report
---

## Which area was hunted?
- `view_order_reports.php`, `view_order_report.php`, `view_shipping_report.php` and what they call: `includes/fn/order_report.php`, `report_view.php`, `ready_reports.php`, `pg_shipping_report_period()`, `pg_order_base_amount()`, the order list's ship-date links (`view_orders.php`). Earlier hunts and PRs had read the filters, group keys, cart figures and period rule (`commerce/order-report-screen.md`, `order-report-filters.md`, `shipping-report.md`, `ui/order-report-totals.md`).

## What did the hunt fix?
- A cart of a market priced in another currency was summed into the base-currency report as it was: a 100,00 CHF cart read ₺100,00. `pg_market_cart_sync()` prices a market cart's lines, recipients' shipping and discount in `orders.charged_currency`; `pg_order_report_order()` now brings each cart figure to base with `pg_order_base_amount()`, as it did for placed orders. Seen only when a report keeps carts (the default filters leave them out). Test: `tests/order_report_totals_test.php`.

## What was read clean?
- The date changer's steps and stored range (site time zone, checked dates only), the order-date filter window, the ready reports' range and `&days=`, the sort by orders or total, the percent columns and detail rows' cells against the header in every summarize-by depth.
- Shipping report: statuses, before/period/after sums, the figures and line, the 93-day cut.
- Screens on a sandbox (orders moved to 2026): All Order Reports, Sales over time, Sales by payment method, the shipping report, at 1440 and 390 px, light and dark: no overflow beyond the table's own scroll, no script error.

## What was left?
- The report has no refunded or returned column: `orders.total` is what was charged. Adding one is a product question, not a fault.
- The shipping report's heading links bound "Before" at 2000 and "After"/"Total" at 2030: fixed by #13909 (`bug-hunt-areas-advanced-filters.md`).
