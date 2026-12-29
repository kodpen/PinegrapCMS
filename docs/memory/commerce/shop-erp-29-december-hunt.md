---
name: shop-erp-29-december-hunt
description: Hunt (2026-12-29) over the pairs of shop, booking and ERP changes that landed or waited in a merge train on 29 December: which pairs were walked, what was fixed, what read clean
---

## What does this hunt cover?
- Changes of 28 December, 20:00 UTC, to 29 December, in pairs that share a record, a sum, a mail or a function, walked on one sandbox with the open merge trains merged in (#23271). The walk before it: #23147.

## What was fixed?
- A withdrawal of goods not sent, on an order paid offline or on account: the statement's screen, and an open return's, sent staff to "refund on the order's screen", which has no refund for such a payment. The statement now says to give the money back by hand; the return leaves the sentence out (`pg_payment_refund_on_order_screen()`).
- Record a Return counted withdrawn pieces under "Already in a return" with no return to be found; "Already withdrawn" stands under the number.

## What was found and left?
- #23285: a cancelled exchange order offered the refund the first order offers in full; mended, `docs/memory/erp/erp-exchange-refund-once.md`.
- #23286: a cancelled counter sale whose refund is recorded still says "give the money back by hand".
- #23287: the invoice of a paid order on account takes the credit limit again until its receipt is written (decision).
- An order paid without a payment service has no refund by lines, on the screen or in the API: goods withdrawn before they left are given back by hand and only the statement's note says so.

## Which pairs read clean?
- A restored order's event places, the cover of an oversold order, and an order with fewer pieces.
- Restore past the pre-order limit, and units given back that go to waiting orders.
- A counter sale with a deposit, its last part as a receipt, the Paid mark and the account's credit; a counter sale of 0.00.
- A cancelled exchange, the return's figures, the part paid with a gift card, Net Total and the payout recorded; the cap on a gift card's refund with an unpaid exchange order.
- The shipping mail's "Still to come" with withdrawn, given back and put-off pre-order lines.
- A booking's deposit with the balance on arrival, paid, invoiced, the booking and then the order cancelled and refunded.
- A held deposit in the account, the accounts list, aging, the dashboard, the reconciliation letter, the statement and the accountant pack.
- The review request while a pre-order waits; a booking's name and zone in My Account.
- The counter and the API with pre-orders and required products; an exchange onto a pre-order product.
- Read in code only: erasure with withdrawals, bookings and the answers an exchange copies.

Related: docs/memory/commerce/order-exchange-hunt.md, docs/memory/commerce/withdrawal-panel.md
