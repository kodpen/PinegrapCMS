---
name: visitor-currency-zero-rate
description: init.php uses a visitor's chosen currency only while its exchange rate is above zero (pg_visitor_currency_row()); a 0 rate falls back to the base currency
module: currency_rates
---

## When is the visitor's chosen currency used?
- `init.php` reads the `currencies` row of `$_SESSION['ecommerce']['currency_id']` through `pg_visitor_currency_row()` (`includes/fn/currency_rates.php`). No row, or an `exchange_rate` that is not above zero, gives an empty array and the `VISITOR_CURRENCY_*` constants take the base currency.
- The pickers list only `exchange_rate != '0'`, and a session can keep an id whose rate was set to 0 later (the old way to hide a currency).

## What does the external API say?
- `GET /store/currencies` lists every currency; `offered` is false for one with no rate above zero (the base is always offered), so a client does not show prices times 0 (PR #13613).

## What does update_currency.php keep?
- Only a pick through `pg_visitor_currency_choice($row, pg_currency_choice_shown())`: the site shows the picker (multi-currency on, no market) and the currency has a rate above zero. Then the session's id, `visitors.currency_code` and the incomplete cart order's `currency_code`; otherwise nothing, and the earlier choice stays.
- Before (PR #12920) any posted id was stored and its code written on the cart's order, also with markets on or for a 0 rate, so `orders.currency_code` named a currency the visitor was never shown.

## What was the symptom?
- With a 0 rate every price showed as 0.00 in that currency, and the donation paths of `shopping_cart.php`, `express_order.php` and `order_form.php` divide the typed amount by `VISITOR_CURRENCY_EXCHANGE_RATE`: `@` does not stop `DivisionByZeroError`, so the page died on PHP 8.

## Tested?
- `tests/visitor_currency_rate_test.php` (the helpers, their use in `init.php` and `update_currency.php`).
