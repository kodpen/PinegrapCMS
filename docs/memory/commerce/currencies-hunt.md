---
name: currencies-hunt
description: Bug hunts of store currencies and exchange rates (2026-12-12 #15136, 2026-12-18): what each fixed, what read clean, what was left
module: market_cart, forms
---

## What did the hunt of 2026-12-12 fix?
- The All Currencies quick edit has no input mask: a rate typed `0,025` on a panel writing `0.025` (or `0.025` on a Turkish one) was stored as 25. Fixed for every box in `pg_parse_amount()` by #15144 (`parse-amount-thousands-group.md`). Test: `tests/currency_form_test.php`.
- A donation in the cart while the visitor sees another currency than the base: the box shows the stored base amount converted and rounded to cents, and every cart update divided that rounded figure back. A 10.00 TRY donation shown as 0.29 USD (rate 0.02857) became 10.15 TRY.
- Now `pg_cart_typed_base_minor()` (`includes/fn/market_cart.php`, pure) keeps the stored amount when the posted figure is the one shown; `shopping_cart.php`, `express_order.php` and `cart_action.php` pass the line's price. Test: `tests/cart_donation_currency_test.php`.

## What was left?
- A currency kept hidden with rate 0 (possible only from before the screens refused 0) gets a real rate at the next Update Exchange Rates and shows in the pickers again. Not changed: no screen writes 0 now.
- The storefront script's `software.prepare_price()` (`frontend.src.js`) still writes `-$0.00` for a negative amount that rounds to zero; the PHP twin was fixed earlier. No caller passes a negative amount today (shipping and total).

## Was the catalog price filter's cent at the edge fixed?
- Yes: `pg_catalog_price_filter_minor()` (`includes/fn/widgets_catalog.php`, pure) rounds the divided bound to six places before `floor()` / `ceil()`, so float noise (11 / 10 * 100 = 110.00000000000001) no longer lets "at most 1.10" show a 1.11 product. Test: `tests/catalog_price_filter_bound_test.php`.

## What read clean?
- Add and Edit Currency: code, base lock, market refusals, the rebase on a new base, the five-decimal rate box and its error limits; the list's quick edit of every column.
- Update Exchange Rates: the shared refresh (`pg_store_currency_rates_refresh()`), its storable rate, failed codes, the notice only when a rate was written, the Site Log line, the history row's feed day; the scheduled job's entry; `POST /store/currencies/rates`.
- The visitor's currency: `pg_visitor_currency_row()` and `pg_visitor_currency_choice()`, `update_currency.php`, the classic, cart and widget pickers (rate 0 left out, none with markets on), a deleted currency in the session.
- Prices in a foreign currency: `prepare_price_for_output()`, `pg_visitor_amount()`, the base-currency total and disclaimer on Express Order and Order Preview, the script's shipping and total update, typed donations on the cart, express order, order form and product page.
- The store currencies API: create, update with kept columns, delete refusals, `offered`, the symbol as text.

## What did the hunt of 2026-12-18 fix?
- An order's currency the store does not list (a marketplace order in USD, a currency deleted later) gave a PHP warning and " (USD)" on View Order, Print Order, the visitor screen and the order and visitor reports: `pg_currency_name_and_code()` (`currency-names-display.md`). Test: `tests/currency_name_and_code_test.php`.
- The dashboard's Exchange rates card printed a weak currency's base value as 0.0000; widget 16 with five fixed decimals. Test: `tests/dashboard_v2_shop_test.php`.
- Left as a `bug` issue (schema): `currencies.exchange_rate` DECIMAL(10,5) loses most of a rate on a store whose base is a weak currency (EUR on a VND store 0.0000363 is kept as 0.00004).
- Read clean: `includes/fn/order_currency.php` (charged pair, base sums, card rates, display, the fill), the market cart's rate and seal, the supplier feed, ERP profit and shipping label rate readers, the iyzico protected rate.
