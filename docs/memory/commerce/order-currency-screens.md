---
name: order-currency-screens
description: How an order's screens, e-mails, list, report and API print the currency the order is kept in, and which sums stay in base
module: order_currency
---

## How does a panel screen print one order?
- View Order (with its refund, cancel and payment-plan texts and the refund form's symbol) and print_order.php take `pg_order_money_symbol($row)`: symbol and escaped suffix for `pg_format_money()`. Gift card balances stay base. The Currency row shows the charged currency even without multi-currency.
- The refund log line names `pg_order_amount_currency()`. Stripe, PayPal Checkout, PayTR and iyzico refund in the order's currency (`market-payment-methods.md`); a driver without `order_currency` is not offered to such an order, so it never refunds one.

## How does the site print an order?
- The receipt and plain-text receipt (their `get_*_content()` bodies) and the HTML receipt e-mail (`order_completion.php`) run inside `pg_order_display_begin($order_id)` / `pg_order_display_end($before)`; the order preview runs inside `pg_market_cart_display_begin()`, which first moves the cart to the visitor's market (`market-cart.md`, #12360).
- While an order in another currency than the base is drawn, `prepare_price_for_output()`, `pg_visitor_amount()` and `pg_visitor_money()` use rate 1 and its symbol plus ` CODE` (`pg_visitor_currency_parts()`), and `pg_order_display_converts()` is false, so the "(base total) *" note and its disclaimer are left out.
- The receipt, the preview and, since #12360, the express order's four totals ask `pg_order_display_converts()`; before, the express order asked `VISITOR_CURRENCY_CODE != BASE_CURRENCY_CODE` and named a EUR cart's total as a base amount.
- The express order widget's "Amount charged" row (`has_foreign_currency`) and `_eo_currency_disclaimer()` (also the order preview widget's note) ask it too since #12844.
- An order in base keeps the visitor's display currency, as before; one with `market_id` in the base currency prints as it is (rate 1, base symbol), never rounded again by the market (`market-cart.md`).
- The order view widget, order_invoice_print.php, the account order history and the Workspace (`ws_order_money_out()`) call `pg_order_money()` for such an order.
- The classic My Account (`get_my_account.php`) prints its order totals with `pg_order_total_html()`; before, a EUR order's 50,00 read ₺50,00.
- The order SMS (Order received, Order shipped, Order delivered) fills `^^total^^` through `pg_sms_order_fields()` with `pg_order_money_parts()`; before, a EUR order's text named its total with the base symbol.
- The cancellation e-mail (`_send_order_cancellation_email()`) names the total with `pg_order_money()` (PR #12964).

## What stays in base?
- Sums over orders: the orders list's filter total, strip, sparkline, change figures and its Online / To refund cards read `pg_order_base_sql()`; a row's amount cell prints its own currency (`pg_order_list_amount_html(..., $row)`), on All Orders for Contact too.
- Also in base since #15001: the VAT report's uninvoiced orders tax, the API's `GET /reports/sales`, the dashboard's revenue goal and refunds owed, the Workspace scheduled check `sales_today`, Mailchimp's customer total spent; Mailchimp gets an order's own `currency_code`.
- Dashboard To ship value: base (`pg_dashboard_ops_shipping_summary()`).
- Recovered carts revenue (Visitors section, dashboard card `recovery`, `GET /reports/cart-recovery`): `pg_cart_recovery_touch_read()` converts each recovered total, less its refund, with `pg_order_base_amount()` (PR #15694); before, a €50,00 order added 50,00 of the base.
- The Order Report adds orders up, so `pg_order_report_order()` converts each order's figures with `pg_order_base_amount()` (0 when the rate is not known) and prints the base symbol.

## What does the API give?
- An order carries `currency`: `pg_order_amount_currency()`, the charged currency, else the base one. `api_order_select()` reads `charged_currency` when the site has it.
- Pinned by tests/order_currency_test.php and tests/api_order_present_test.php.
