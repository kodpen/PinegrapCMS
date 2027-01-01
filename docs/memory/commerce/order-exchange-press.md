---
name: order-exchange-press
description: The Exchange card on a return and "Make the exchange order": what is checked, what the return pays (orders.return_paid), what a cancel frees, how the ERP side is closed
module: return_exchange_press, return_exchange_card, order_return_paid
---

## Where is an exchange order made?
- The card "Exchange" on `view_return.php` (`return_exchange_card.php`), for a return that is approved or further, by staff who may use the return's screen and Create Order. No card: a marketplace's order, a counter sale, a return with no wish and no variant to offer, an order in another currency without a market.
- `pg_return_exchange_order_make()` holds the return's lock: two presses make one order. It reads everything again (state, stock, refunds, prices); sums that moved stop it and show anew.
- A refund attempt of the first order that is asked or unclear (`order-refund-attempts.md`) refuses the press.
- Why the goods came back (the reason and the buyer's words) goes into the new order's staff note, and each new line keeps its own `tax_reason`.
- Delivery is free unless Site Settings, E-Commerce says otherwise (`config_text` `return_exchange_delivery`).

## What does the return pay?
- `orders.return_paid` (minor units, the order's currency), written once by `pg_order_return_paid_write()` and read by `pg_order_return_paid()` alone; no row in `order_refunds`. The return's own refund columns hold only money that went back.
- The rest to pay is `orders.gift_card_short`, inside the total. `pg_order_short_text()` tells an exchange's difference from a short gift card; no reader writes its own words. It is asked for until the goods are all back (`order-rest-goods-back.md`).
- An exchange that costs less: `rest` of `pg_return_refund_plan()` is what the return's refund may still give back; more is refused.
- It never goes back through a payment provider: a return or a cancellation of the exchange order gives it back by hand.
- Goods that cost nothing (an order sent again) pay 0 and still settle the return.

## What does cancelling the exchange order do?
- The return can be refunded or exchanged again. The cancelled order keeps `return_paid` as its record, says so on View Order. It can be restored until the return is spent another way (`pg_order_return_paid_spent()`). Kept parts: [[order-returns-december-hunt]].
- A refund of the freed return, the first one too, clears its `exchange_order_id`; left, the money read as owed again (#23113).
- Goods of an exchange that came back and paid a third order hold the first return: cancelling the second order frees nothing while the third stands (`pg_order_return_paid_now_sql()`).
- A refund of the freed return adds to what went back of it before; rights, points and tickets are not taken again. When it did not go out after all, `pg_return_refund_undone()` puts the return back as the first refund left it (`details` key `freed`).

## What does the affiliate earn?
- The first order's affiliate and nobody else's. The first commission taken back: the full one on the new goods (100.00 for 110.00 at 10%: 11.00). The first one stands or was paid out: only the difference, never below 0 (two lines, one exchanged: 20.00 + 1.00; for something cheaper 20.00 + 0, as a refund in part takes nothing back).
- A returned set the buyer kept a part of (`order-returns-set-kept-amount.md`): the return pays less, and the kept share stays in the first commission (108.25, 30.00 kept: 78.25 paid, 3.77 earned).

## How are its papers closed in the ERP?
- The new invoice is issued in full with its own day's tax; a receipt is written only for money that comes in. Until the return invoice is issued the new invoice reads open by the return's part: the card links to that step, once (`pg_return_invoice_issued()`).
- Then free the amount on the first invoice's receipt and allocate it to the new invoice; nothing does it by itself. The order's "Refund of the money" step does not ask for the exchanged part (`erp_order_exchange_owed_off()`).

Related: docs/memory/commerce/order-exchange-made.md, docs/memory/commerce/order-follow.md, docs/memory/commerce/order-returns-refund.md
