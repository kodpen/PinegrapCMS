---
name: order-exchange-press
description: The Exchange card on a return and "Make the exchange order": what is checked, what the return pays (orders.return_paid), what a cancel frees, how the ERP side is closed
module: return_exchange_press, return_exchange_card, order_return_paid
---

## Where is an exchange order made?
- The card "Exchange" on `view_return.php` (`return_exchange_card.php`), for a return that is approved or further, by staff who may use the return's screen and Create Order. No card: a marketplace's order, a return with no wish and no variant to offer, an order in another currency without a market.
- `pg_return_exchange_order_make()` holds the return's lock, so a double press or two staff make one order. It reads everything again (state, stock, refunds, prices); sums other than those shown stop it and show the new ones.
- A refund attempt of the first order that is asked or unclear (`order-refund-attempts.md`) refuses the press: that money may have gone out already.
- Why the goods came back (the reason and the buyer's words) goes into the new order's staff note, and each new line keeps its own `tax_reason`.
- Delivery is free unless Site Settings, E-Commerce says otherwise (`config_text` `return_exchange_delivery`): then as the checkout charges.

## What does the return pay?
- `orders.return_paid` (minor units, the order's currency), written once by `pg_order_return_paid_write()` and read by `pg_order_return_paid()` alone; no row in `order_refunds`. The return's own refund columns hold only money that went back.
- The rest to pay is `orders.gift_card_short`, inside the total. `pg_order_short_text()` tells an exchange's difference from a short gift card; no reader writes its own words.
- An exchange that costs less: `rest` of `pg_return_refund_plan()` is what the return's refund may still give back; more is refused.
- It never goes back through a payment provider: a return or a cancellation of the exchange order gives it back by hand.

## What does cancelling the exchange order do?
- The return is free: it can be refunded or exchanged again. The cancelled order keeps `return_paid` as its record, says so on View Order and in the site log. It can be restored until the return is spent another way (`pg_order_return_paid_spent()`).
- Goods of an exchange that came back and paid a third order hold the first return: cancelling the second order in between frees nothing while the third stands (`pg_order_return_paid_now_sql()` follows three exchanges), and View Order and the log say nothing of a free return. Before, the first return could be refunded in full beside the third order (PR 22439).
- A refund of the freed return adds to what went back of it before; rights, points and tickets are not taken again. When it did not go out after all, `pg_return_refund_undone()` puts the return back as the first refund left it (`details` key `freed`).

## What does the affiliate earn?
- The first order's affiliate and nobody else's. The first commission taken back: the full one on the new goods (100.00 for 110.00 at 10%: 11.00). The first one stands or was paid out: only the difference, never below 0 (two lines, one exchanged: 20.00 + 1.00; for something cheaper 20.00 + 0, as a refund in part takes nothing back).
- A returned set the buyer kept a part of (`order-returns-set-kept-amount.md`): the return pays less, and the kept share stays in the first commission (108.25, 30.00 kept: 78.25 paid, 3.77 earned). A set kept whole is not exchanged.
- The Commissions list, Edit Commission and the API (`exchange_for_order_number`) name the first order.
- A referral earns nothing on it and loses nothing.

## How are its papers closed in the ERP?
- The new invoice is issued in full with its own day's tax; a receipt is written only for money that comes in. Until the return invoice is issued the new invoice reads open by the return's part: the card links to that step.
- Then free the amount on the first invoice's receipt and allocate it to the new invoice; nothing does it by itself. The order's "Refund of the money" step does not ask for the exchanged part (`erp_order_exchange_owed_off()`).

Related: docs/memory/commerce/order-exchange-made.md, docs/memory/commerce/order-follow.md, docs/memory/commerce/order-returns-refund.md
