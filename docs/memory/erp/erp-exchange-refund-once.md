---
name: erp-exchange-refund-once
description: Which order offers the money of a cancelled exchange in "Refund of the money": the first order what the return paid, the exchange order only what its buyer paid beside it (#23285, PR 23309)
module: order_return_paid
---

## Which order gives the money of a cancelled exchange back?
- What the return paid is owed back on the first order alone; its receipt stands there. The exchange order offers only what its buyer paid beside the return, or nothing: its card then says that the first order gives the money back.
- The first order offers it once the return is refunded on the return's screen (the card's steps need a cancelled order or a refund). Until then neither order offers it.
- With a cancelled invoice and no receipt tied to the order, the account's credit stands in for the money. On an exchange order that credit is the first order's: both offered the same 454.54 (#23285). `erp_order_exchange_guess_off()` takes off the guess's cap what a return paid, a difference never paid and what the order's own returns paid other orders with; an invoice in another currency loses the same share of its home total.

## And money a till paid out on the exchange order all the same?
- What went out there beyond the money its buyer paid is no longer owed on the first order (`erp_order_exchange_given()`), so staff who followed the exchange order's card before the fix are not asked for it twice.

## What was walked? (2026-12-29)
- Cheaper, dearer and equal; card, bank transfer and on account recorded by hand, gift card, store credit, half gift card; the first order refunded before the exchange was cancelled, a payment on the exchange order in whole and in part, its goods exchanged once more. Following every card gave back what was paid, never more.
- Not from an exchange: an order paid partly by gift card offers no payment money while its invoice is still worth more than the money that came in.

Related: docs/memory/erp/erp-order-cancel-and-refund.md, docs/memory/commerce/order-exchange-press.md
