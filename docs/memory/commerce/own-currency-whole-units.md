---
name: own-currency-whole-units
description: A shop whose own currency has no decimals (JPY, KRW, ISK, CLP, VND) rounds prices, tax, discounts and totals to whole units in a cart that is in no market, or in a market of that currency (#19727)
module: market_cart, markets_site, market_prices, product_feeds, legal_documents
---

## Which smallest unit does a cart in no market count in?
- The one of the shop's own currency: 100 stored hundredths in a yen shop, 1 in a dollar, euro or lira shop, whose figures do not change. `pg_market_cart_step()` and `pg_market_cart_state_for()` (`includes/fn/market_cart.php`) ask `pg_currency_minor_step()` for it.
- A market in the shop's own currency counts the same.
- In a yen shop the functions given no market's state work with `pg_market_cart_own_state()`: rate 1, market 0, step 100. In any other shop it is null and an amount stays as it is.
- An order in no market that names a currency (`orders.charged_currency`: a marketplace's, or the shop's former one) counts in that currency (`pg_market_cart_codes()`).

## What does a product typed as 19.99 cost in a yen shop?
- ¥20 on the page, in the cart and in the product feed. A price stored with a fraction before stays as it is, and the API still stores what it is sent; it is rounded where it is shown or charged: `pg_market_own_minor()` (`includes/fn/market_prices.php`), `pg_market_visitor_step()`, the feed's `step`.
- `pg_visitor_price()` is left as it was: it prints stored orders too, and those are shown with the figures they were charged.
- A group card's range in the catalog listing prints the same whole units (`pg_catalog_own_prices()`). A bundle summed from its parts (¥19 + ¥49 less 10%) is still stored as 61.20 and shown and sold at ¥61. Symptom: the card said "¥19 - ¥61.20" (#20986).

## Can 19.99 still be typed on the panel?
- No: `typed-whole-amounts.md`. The product import rounds it to 20 and names the row.

## Which other pages follow?
- The contract and pre-information texts take the order's tax with the same unit (`pg_legal_documents_for_order()` passes `step`).
- The ERP invoice of a discounted order: `erp_order_lines()` (`includes/erp/order_bridge.php`) takes the lines' tax and discount in whole units when that meets the order's tax; in hundredths the invoice was 45 hundredths off the order and refused. An order charged in hundredths before keeps its figures.

## What went wrong before?
- Both answered 1 for such a cart. A yen shop with 10% tax on 1,999 charged a tax of 199.90 and a total of 2,198.90: PayPal refused the order, and Stripe charged 2,199, another figure than `orders.total` (issue #19727).

## Are stored orders rewritten?
- No. An open cart is worked again by its own passes.

## Tests?
- `tests/currency_step_test.php`: the own currency's cases run in a PHP process of their own, because `BASE_CURRENCY_CODE` is a constant; USD, EUR and TRY are held to fixed figures.

Related: docs/memory/commerce/market-currency-whole-units.md
