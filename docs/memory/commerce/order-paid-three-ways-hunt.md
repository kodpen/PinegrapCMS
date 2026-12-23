---
name: order-paid-three-ways-hunt
description: Bug hunt of an order paid by gift card, store credit and transfer, in USD and EUR, returned, cancelled, restored; a return's refund moves modified_at, GET /orders names refunded_amount
module: returns, store_credit_refunds
---

## What was fixed (PR #18438)?
- An outside system that polls `GET /orders?modified_since=` never heard of a return's refund: `pg_return_refund()` and the store credit refund of a cancelled order (`pg_credit_refund_cancelled_order_locked()`) changed `orders.refunded_amount` without `pg_order_touch_sql()`. Both set it now.
- The Order object had `refund_status` but no figure. `refunded_amount` is added: payment money given back, in minor units, null where the column is missing. What went back of a gift card part is not in it (`gift-card-part-owed.md`), so a refund of that part alone moves nothing on the order.
- On an order still waiting for its payment only the part already paid can be refunded: `pg_return_refund_plan()` gives the figure to the return screen and the API; a payment recorded later opens it by itself.
- Tests: `tests/return_refund_waiting_payment_test.php`, `tests/order_touch_test.php`, `tests/api_order_present_test.php`.

## What read clean?
- Both walks, offer, shipping, tax and earned points included: the three sources add up to the order total; a return gives payment money first and the gift card part after it; a cancellation gives only what is still owed; the card balances agree.
- Stock, the affiliate commission (ineligible, restored, ineligible again), the ERP invoice, its return document and the ledger bases, the Order Report, the API sales report, the refund e-mails, the Gift Cards and Commissions screens.
- An offer keeps no count of its uses, so nothing comes back there.

## What was left as an issue?
- #18430: the receipt, its e-mail and the classic order page print the product's price of today in the Price column.
- #18431: the classic order page of My Account shows an order of another currency with the base symbol.
- #18432: the same page says nothing of a cancellation or a refund.
- #18433: the Cancel Order box, its notice and the e-mail on the gift card part.
- #18435: reward points when an order is cancelled, restored and cancelled again.
- #18436 (landed, `erp/erp-return-store-credit.md`): the ERP account after a return given back as store credit.

## What is known and left?
- Profit and Loss can be 0.02 off after a full return in a second currency: each line is rounded to the base currency on its own (`includes/erp/profit.php`). Cents only; the VAT report spreads its remainder.
