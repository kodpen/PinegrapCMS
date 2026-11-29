---
name: bug-hunt-areas-markets-price-lists
description: The bug hunt of markets and price lists (area 4 of 2026-11-29, MK1 to MK3): the express order's base note, the order preview's market, shipping costs converted twice; the issue opened; what read clean
---

## Which area was hunted?
- Area 4 of the night of 2026-11-29 (`bug-hunt-areas-9.md`), markets and price lists (MK1 to MK3): `includes/fn/markets.php`, `markets_site.php`, `market_cart.php`, `market_prices.php`, `order_currency.php`, `store_currencies.php`, `currency_rates.php`, `update_market.php`, `view_markets.php` and the cart pages `get_order_preview.php`, `get_express_order.php`, `get_shopping_cart.php`, `get_shipping_method.php`, `get_order_receipt.php`. `includes/fn/payments.php` was left to its own hunt.

## What did the hunt's PR (#12360) fix?
- The express order showed a market cart's total, kept in EUR, a second time as "* (120.00 TRY)" with the disclaimer that the base currency is charged: its four notes asked `VISITOR_CURRENCY_CODE != BASE_CURRENCY_CODE`; they now ask `pg_order_display_converts()` as the preview and receipt do (`commerce/order-currency-screens.md`).
- A country picked in the country list on the order preview changed nothing: the preview only drew the order in its old currency. It now runs inside `pg_market_cart_display_begin()`, so the cart follows the visitor's market as the cart page does.
- In a market cart, the express order's shipping method list (`get_shipping_methods` endpoint) and the designer Shipping method widget converted a method's cost, already in the cart's currency, again at the rate and rounded it by the market's rule (a 3.00 EUR cost printed as 0.99). Both now draw inside the cart's display (`commerce/market-cart.md`).

## Which issue was opened?
- #12365: a market's fixed prices (`market_prices`) are charged in its new currency after the market's currency is changed; the fix needs a decision (refuse, drop or convert).

## What was read clean?
- The conversions: a line by the market's rule, every other amount at the rate with `round()`, a base band compared back in base, the offer keys and the ladder, member prices, a typed donation kept as typed.
- `pg_market_cart_sync()`: once a request per order, no recursion through `update_order_item_prices()`, the kept state dropped after the row changes; a market whose currency lost its rate falls back to base on both the visitor and the cart.
- The seal at submit, `pg_order_charged_pair()`, `pg_order_base_amount()` and its SQL twin, `pg_order_money()`'s symbol cache, `pg_order_display_begin()` for a market in the base currency.
- The Markets screen's save, conflict check, delete refusal and move; the rate refresh, the rate history and its day lookup.

## What was left?
- A completed order kept in base, viewed on the receipt by a visitor who is now in a market, is converted and rounded by the market's rule line by line; seen only after a country change in another tab, so not fixed here.
- The rate refresh writes a rate for a store currency kept at 0 to hide it from the picker; whether 0 should keep it hidden is a product question, not reported.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/markets-overview.md, docs/memory/commerce/market-cart.md
