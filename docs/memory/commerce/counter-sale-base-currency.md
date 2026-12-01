---
name: counter-sale-base-currency
description: The counter sale's cart (add_order.php) is in the store's base currency, never the market or currency the operator's browser is in; pg_market_cart_follows() leaves a local order alone
module: market_cart
---

## Which currency is a counter sale rung up in?
- The store's base currency at the product's own price, the way `POST /orders` writes it (`pg_local_order_open()`).
- `local_sale_mark_cart()` sets a new counter cart to `type = 'local'` and `currency_code = BASE_CURRENCY_CODE` right after `initialize_order()`, before `add_order_item()` prices its first line.
- `pg_market_cart_sync()` asks `pg_market_cart_follows($row)` first: only an incomplete order that is not `local` follows the visitor's market.

## What went wrong before?
- The counter cart followed the operator's own market (country picked on the site, or the geo country) through the sync inside `add_order_item()`: its lines were converted and rounded into the market's currency, the order took that `charged_currency`, while the till wrote the figures under the base currency's symbol and charged them as such.
- A market in the base currency rounded the till's prices by its rule, unlike the search list. `orders.currency_code` also took the operator's picked site currency.
- Fixed in the counter sale bug hunt (PR #12615).

Test: `tests/local_sale_currency_test.php`. Related: docs/memory/commerce/market-cart.md, docs/memory/commerce/counter-sale-cart-session.md
