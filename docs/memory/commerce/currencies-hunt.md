---
name: currencies-hunt
description: Bug hunt of store currencies and exchange rates (2026-12-12, #15136): the quick edit rate read 1000× too high, the donation box rewritten on each cart update; what read clean, what was left
module: market_cart
---

## What did the hunt of 2026-12-12 fix?
- The All Currencies quick edit has no input mask: a rate typed `0,025` on a panel writing `0.025` (or `0.025` on a Turkish one) was stored as 25. `pg_currency_form_exchange_rate()` now reads it through `pg_currency_form_rate_decimal()` (`includes/forms/currency_form.php`): one mark with no digit, a leading 0, or four digits or more before it is a decimal. Test: `tests/currency_form_test.php`.
- A donation in the cart while the visitor sees another currency than the base: the box shows the stored base amount converted and rounded to cents, and every cart update divided that rounded figure back. A 10.00 TRY donation shown as 0.29 USD (rate 0.02857) became 10.15 TRY.
- Now `pg_cart_typed_base_minor()` (`includes/fn/market_cart.php`, pure) keeps the stored amount when the posted figure is the one shown; `shopping_cart.php`, `express_order.php` and `cart_action.php` pass the line's price. Test: `tests/cart_donation_currency_test.php`.

## What was left?
- #15144: `pg_parse_amount()` itself reads `0,025` and `1234.567` as thousands groups for every box without a mask; `includes/fn/ecommerce.php` was held by open PRs. Once fixed there, `pg_currency_form_rate_decimal()` can go.
- A currency kept hidden with rate 0 (possible only from before the screens refused 0) gets a real rate at the next Update Exchange Rates and shows in the pickers again. Not changed: no screen writes 0 now.
- The storefront script's `software.prepare_price()` (`frontend.src.js`) still writes `-$0.00` for a negative amount that rounds to zero; the PHP twin was fixed earlier. No caller passes a negative amount today (shipping and total).
- The catalog price filter converts the typed whole-number range with `floor()` / `ceil()` on a float; a product at the edge can fall either side by a cent of base. Not changed.

## What read clean?
- Add and Edit Currency: code, base lock, market refusals, the rebase on a new base, the five-decimal rate box and its error limits; the list's quick edit of every column.
- Update Exchange Rates: the shared refresh (`pg_store_currency_rates_refresh()`), its storable rate, failed codes, the notice only when a rate was written, the Site Log line, the history row's feed day; the scheduled job's entry; `POST /store/currencies/rates`.
- The visitor's currency: `pg_visitor_currency_row()` and `pg_visitor_currency_choice()`, `update_currency.php`, the classic, cart and widget pickers (rate 0 left out, none with markets on), a deleted currency in the session.
- Prices in a foreign currency: `prepare_price_for_output()`, `pg_visitor_amount()`, the base-currency total and disclaimer on Express Order and Order Preview, the script's shipping and total update, typed donations on the cart, express order, order form and product page.
- The store currencies API: create, update with kept columns, delete refusals, `offered`, the symbol as text.
