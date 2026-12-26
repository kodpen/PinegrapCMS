---
name: order-currency-screens
description: How an order's screens, e-mails, list and API print the currency the order is kept in
module: order_currency
---

## How does a panel screen print one order?
- View Order (with its refund, cancel and payment-plan texts and the refund form's symbol) and print_order.php take `pg_order_money_symbol($row)`: symbol and escaped suffix for `pg_format_money()`. Gift card balances stay base. The Currency row shows the charged currency even without multi-currency.
- The refund log line names `pg_order_amount_currency()`. Stripe, PayPal Checkout, PayTR and iyzico refund in the order's currency (`market-payment-methods.md`); a driver without `order_currency` is not offered to such an order, so it never refunds one.

## How does the site print an order?
- The receipt and plain-text receipt (their `get_*_content()` bodies) and the HTML receipt e-mail (`order_completion.php`) run inside `pg_order_display_begin($order_id)` / `pg_order_display_end($before)`; the order preview runs inside `pg_market_cart_display_begin()`, which moves the cart to the visitor's market (`market-cart.md`, #12360).
- While an order in another currency than the base is drawn, `prepare_price_for_output()`, `pg_visitor_amount()` and `pg_visitor_money()` use rate 1 and its symbol plus ` CODE` (`pg_visitor_currency_parts()`), and `pg_order_display_converts()` is false, so the "(base total) *" note and its disclaimer are left out.
- The receipt, the preview and the express order's four totals ask `pg_order_display_converts()` (#12360).
- The express order widget's "Amount charged" row (`has_foreign_currency`) and `_eo_currency_disclaimer()` (also the order preview widget's note) ask it too.
- One rule says whether the classic receipt, its e-mails and My Account's View Order print an order as it is kept: `pg_order_prints_as_kept()` (#18483): another currency than the base, a market's order, or any order while the visitor is in a market. Else (an order in base, no market) it is shown in the currency the visitor picked; one with `market_id` in the base currency prints as it is (rate 1, base symbol), never rounded again by the market (`market-cart.md`).
- The buyer's printed summary (`order_invoice_print.php`) is a paper: always `pg_order_money()`, never the picked currency at today's rate (#20732).
- The order view widget prints as that summary does: `order-view-prints-as-kept.md` (#20755).
- The account order history and the Workspace (`ws_order_money_out()`) call `pg_order_money()` for another currency, else print the base.
- The classic My Account (`get_my_account.php`) prints its order totals with `pg_order_total_html()`.
- The order SMS (Order received, Order shipped, Order delivered) fills `^^total^^` through `pg_sms_order_fields()` with `pg_order_money_parts()`.
- The cancellation e-mail (`_send_order_cancellation_email()`) uses `pg_order_money()`.
- My Account's View Order (`get_view_order_screen_content.php`, both layouts) runs inside the order display too (#18483).
- The price struck through beside a line an offer lowered is `products.price`, a base figure: `pg_order_line_price_output()` leaves it out on an order in another currency.

## What does the personal data export print?
- `_pg_privacy_export_order_currency()` (`includes/fn/privacy_export.php`): the charged currency, else `currency_code` on an older marketplace order, else the base. The PDF summary's Orders table names the total with it; in the JSON file each order carries it as `currency`, the unit of its lines, returns and refunds too.
- A currency without decimals prints none (2,516 JPY), unless the stored amount has a fraction. Before (#18342), a 2,516.00 TRY market order read 2,516.00 USD.

## What stays in base?
- Sums over orders are kept in base: `order-currency-base-sums.md` lists each one.

## What does the API give?
- An order carries `currency`: `pg_order_amount_currency()`, the charged currency, else the base one. `api_order_select()` reads `charged_currency` when the site has it.
- Pinned by tests/order_currency_test.php and tests/api_order_present_test.php.
