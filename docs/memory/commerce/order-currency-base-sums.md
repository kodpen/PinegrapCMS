---
name: order-currency-base-sums
description: Which sums over orders stay in the base currency (orders list, reports, dashboard, API, Mailchimp) and how each converts a market order's amounts
module: order_currency
---

## How is a sum over orders kept in base?
- Each order's amount goes through `pg_order_base_sql($expr, $alias)` in SQL or `pg_order_base_amount()` in PHP: the amount as is for the base currency, rounded at the order's `charged_rate` for another, 0 where the rate is not known.
- An order's total in a sum is `pg_order_revenue_base_sql()`, never `orders.total` itself: [[order-exchange-revenue]].
- One order's own screens print its own currency: `order-currency-screens.md`.

## Which sums read it?
- The orders list's filter total, strip, sparkline, change figures and its Online / To refund cards read `pg_order_base_sql()`; a row's amount cell prints its own currency (`pg_order_list_amount_html(..., $row)`), on All Orders for Contact too.
- Also in base since #15001: the VAT report's uninvoiced orders tax, the API's `GET /reports/sales`, the dashboard's revenue goal and refunds owed, the Workspace scheduled check `sales_today`, Mailchimp's customer total spent; Mailchimp gets an order's own `currency_code`.
- Dashboard To ship value: base (`pg_dashboard_ops_shipping_summary()`).
- Dashboard Best Sellers revenue (old Ecommerce widget 3, new Ecommerce Summary card): `pg_dashboard_best_sellers()` sums each line as `pg_order_base_sql('(oi.price * oi.quantity)', 'o')`, 0 where the rate is unknown (#17116); before, a €50,00 line added ₺50,00. Pinned by tests/dashboard_best_sellers_currency_test.php.
- Recovered carts revenue (Visitors section, dashboard card `recovery`, `GET /reports/cart-recovery`): `pg_cart_recovery_touch_read()` converts each recovered total, less its refund, with `pg_order_base_amount()` (PR #15694); before, a €50,00 order added 50,00 of the base.
- The Order Report adds orders up, so `pg_order_report_order()` converts each order's figures with `pg_order_base_amount()` (0 when the rate is not known) and prints the base symbol.

## Which line amounts are no revenue?
- A recurring line that starts after the order's day: wrap a sum of `price * quantity` over placed orders in `pg_order_line_charged_sql()` before `pg_order_base_sql()`; the order's own total leaves the line out.
