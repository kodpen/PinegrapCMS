---
name: base-currency-move-orders
description: What the base currency move writes on orders (old code and rate, third currencies rebased, new base 1), carts with a payment under way, refunds and readers while the job runs, what BC3 to BC5 find
module: base_move_orders
---

## What does an order get?
`charged_currency` and `charged_rate`; no total, line, refund or modification time (`pg_base_move_order_values()`, pure).

| Order | Gets |
|---|---|
| no charged currency, or the old base's code | the old code, the move's rate |
| a third currency | its rate times the move's; 0 (not known) when the column cannot keep it; a rate of 0 stays |
| the new base's code | keeps the code, rate 1 |
| marketplace order the older fill had not reached | its `currency_code`, its day's rate in the old base times the move's |

- The new base's code is never emptied: an empty code would read as an old order.
- One rate for all old orders, not each day's: architect (2026-12-23).

## Which orders count as old?
- Those with an id below the highest one when the move was opened, and `order_date` at or before that second. By id, as an imported marketplace order carries an older date; by date, as a cart made before may be ordered after.
- An order priced before the move and completed after it is left out here: it gets its code or rate at its completion (`base-currency-move-in-flight.md`, `base-currency-move-priced-before.md`).

## What happens to carts?
- An open cart keeps no code: it is priced again when read (`market_cart.php`). A donation and an offer's line are converted by the catalogue's part.
- A cart with a payment started (`transaction_id` but for a PayPal Express token, or an `iyzipay_3ds_state` row of the last day) gets the old code and rate, so the service's message finds the currency it was asked in. A message that comes before the job names that currency itself (`base-currency-move-in-flight.md`). If its visitor comes back instead, `pg_market_cart_sync()` empties the code and prices it again. A counter sale's cart is left out: nothing would empty it.
- A market's cart gets today's rate, as the checkout seals it.

## What is read while the job runs?
- The newest orders are written first. Until an order is reached, SQL sums (`pg_order_base_sql()`) count its old figure as the new base, as before; reports are right once the Site Log says the move is complete.
- A row that carries `id`, `status` and `order_date` is read as the job will leave it (`pg_order_in_move()` in `pg_order_amount_currency()`, `pg_order_base_amount()`, `pg_order_card_rate()`): a refund, View Order and the API answer in the old base. `pg_order_kept_in()` reads it so too (designed Order View, printed summary); My Account's two order histories ask it of their rows. A reader that selects `charged_currency` alone does not.
- The older marketplace fill (`order-charged-currency.md`) waits for the move.

## What does the next part find?
- Balances (BC3): a refund as store credit of an old order is worked out at the move's rate, so into the new base, from the first second; a card not converted yet is still in the old one. A card's use (`applied_gift_cards.amount`) is in its order's currency and needs nothing; `old_balance` and `new_balance` are base.
- ERP (BC4): an old order now names its currency, so an invoice made of it after the move is one in that currency at the move's rate (`erp_order_invoice_currency()`).
- Commissions, visitor and customer figures have no currency and are not touched (`base-currency-amounts-past-shop.md`).
- An order that iyzico charged in its protected currency does not say so; its card refund asks iyzico the payment's currency and is refused when it is not the order's (`payment-iyzico-refund-currency.md`).

## And a renewal after the move?
- It is kept in the first order's currency, now written on it, at the rate of its own day, never the move's rate (`subscriptions-market-currency.md`).

Tests: `tests/base_move_test.php`, `tests/subscriptions_renewal_test.php`.

Related: docs/memory/commerce/base-currency-move-job.md, docs/memory/commerce/order-charged-currency.md
