---
name: own-currency-whole-units
description: A shop whose own currency has no decimals (JPY, KRW, ISK, CLP, VND) rounds tax, discounts and totals to whole units in a cart that is in no market, or in a market of that currency (#19727)
module: market_cart
---

## Which smallest unit does a cart in no market count in?
- The one of the shop's own currency: 100 stored hundredths in a yen shop, 1 in a dollar, euro or lira shop, whose figures do not change. `pg_market_cart_step()` and `pg_market_cart_state_for()` (`includes/fn/market_cart.php`) ask `pg_currency_minor_step()` for it.
- A market in the shop's own currency counts the same.

## What went wrong before?
- Both answered 1 for such a cart. A yen shop with 10% tax on 1,999 charged a tax of 199.90 and a total of 2,198.90: PayPal refused the order, and Stripe charged 2,199, another figure than `orders.total` (issue #19727).

Related: docs/memory/commerce/market-currency-whole-units.md
