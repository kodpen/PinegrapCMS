---
name: counter-sale-base-currency
description: The counter cart (add_order.php) is in the store's base currency, never the operator's market (pg_market_cart_follows()); a line takes the product's price now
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

## Which price does a cart line carry?
- The product's base price now, not the price of the moment it was scanned: `local_sale_lines()` runs `local_sale_reprice()` first, so the screen, its total and the completion read the price `POST /orders` and the site's cart (`update_order_item_prices()`) charge.
- The screen sends the total it shows (`shown_total`); when a price or tax rate moved since, `pg_local_order_check()` refuses once, redraws the cart with the new total, and the next press completes. `POST /orders` sends none.
- A donation with a price takes it, one without keeps its amount (`supporter-gives-hunt.md`); a line an offer wrote or changed (`added_by_offer`, `offer_id`) keeps its price; a completed order is not touched.
- Before PR #14254 a cart left open charged the old price after the product screen, a feed or a price rule changed it, while the product search showed the new one.

Test: `tests/local_sale_currency_test.php`; the reprice: `tests/local_sale_cart_test.php`. Related: docs/memory/commerce/market-cart.md, docs/memory/commerce/counter-sale-cart-session.md
