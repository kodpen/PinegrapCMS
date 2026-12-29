---
name: counter-sale-base-currency
description: The counter cart (add_order.php) is in the store's base currency, never the operator's market (pg_market_cart_follows()); a line takes the product's price now, or the picked customer's agreed price
module: market_cart, local_order
---

## Which currency is a counter sale rung up in?
- The store's base currency at the product's own price or the customer's agreed one, the way `POST /orders` writes it (`pg_local_order_open()`).
- `local_sale_mark_cart()` sets a new counter cart to `type = 'local'` and `currency_code = BASE_CURRENCY_CODE` right after `initialize_order()`, before `add_order_item()` prices its first line.
- `pg_market_cart_sync()` asks `pg_market_cart_follows($row)` first: only an incomplete order that is not `local` follows the visitor's market.

## What went wrong before?
- The counter cart followed the operator's own market (country picked on the site, or the geo country) through the sync inside `add_order_item()`: its lines were converted and rounded into the market's currency, the order took that `charged_currency`, while the till wrote the figures under the base currency's symbol and charged them as such.
- A market in the base currency rounded the till's prices by its rule, unlike the search list. `orders.currency_code` also took the operator's picked site currency.
- Fixed in the counter sale bug hunt (PR #12615).

## Whose agreed price does a line take?
- The picked customer's ERP account's, whether or not the store shows agreed prices (`erp_storefront_account_prices` is not asked): `local_sale_price_account()` names the account, `local_sale_line_price()` (pure, `includes/fn/local_order.php`) gives the lower of the list and the agreed price.
- Not for a walk-in sale, a supplier-only or inactive account (`local_sale_account_buys()`), a donation, a gift card, or a line an offer wrote or changed.
- Create Order says "Agreed prices of {account} apply." under the customer and strikes the list price through on those lines. Picking or removing the customer prices the cart again at that answer (PR #18739; before, the counter charged the list price).
- `POST /orders` takes the same prices for the `contact_id` or `account_id` it is sent: `api_local_sale_price_account()` finds the account before the lines are written, `api_local_sale_priced_rows()` asks `local_sale_line_price()`. No customer: the list price. The dry run's total and the answer carry the price written.
- Both hand the account to `pg_local_order_complete()` as `price_account_id`: it prices the lines again, and without the account would put the list price back.

## Which price does a cart line carry?
- With no agreed price, the product's base price now, not the price of the moment it was scanned: `local_sale_lines()` runs `local_sale_reprice()` first, so the screen, its total and the completion read the price `POST /orders` and the site's cart (`update_order_item_prices()`) charge.
- The screen sends the total it shows (`shown_total`); when a price or tax rate moved since, `pg_local_order_check()` refuses once, redraws the cart with the new total, and the next press completes. `POST /orders` sends none.
- A donation with a price takes it, one without keeps its amount (`supporter-gives-hunt.md`); a line an offer wrote or changed (`added_by_offer`, `offer_id`) keeps its price; a completed order is not touched.
- Before PR #14254 a cart left open charged the old price after the product screen, a feed or a price rule changed it, while the product search showed the new one.

Test: `tests/local_sale_currency_test.php`; the reprice: `tests/local_sale_cart_test.php`; the agreed price: `tests/local_sale_agreed_price_test.php`, `tests/api_orders_create_test.php`. Related: docs/memory/commerce/market-cart.md, docs/memory/commerce/counter-sale-cart-session.md

## Which tills does Create Order offer?
- Only those kept in the base currency (`local_sale_till_refusal()`); a `till_id` of another is refused before the sale is claimed (`POST /orders`: 422). Before PR #23160 the sale completed, its money in no till.
