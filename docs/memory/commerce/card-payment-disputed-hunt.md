---
name: card-payment-disputed-hunt
description: Bug hunt of a card payment the buyer's bank takes back (2026-12-25): finding the order, the proof, a won, lost and partial case, how each is recorded today; what was fixed, read clean, left
---

## Which story was walked?
- Six delivered card orders of one buyer (an offer and shipping; store credit; a subscription; a commission; reward points; a digital product with an ordered gift card), paid through Stripe's signed messages with a stand-in for Stripe's API that refuses to refund a charged-back payment.

## How is a case recorded today?
- Lost: Cancel Order (the stock switch is off for a sent order), then "Mark refund as processed" with the dispute's number. The automatic receipt leaves its till once, commission, points, issued gift card and subscription go back; the documents card then cancels the invoice or issues a return. The bank's fee is an expense by hand.
- Won after a cancel: Restore Order gives commission, points and gift card back; the subscription is not started again and the screen says so. Once marked as processed it is refused (owner's rule, `order-restore.md`).
- Open: Pause on the subscription's page, Resume later.
- A part: a return with "Record a refund made another way"; the till is then named by hand. It has to say that the goods came back (#20553), and does not take a line without delivery (#20508).

## What was fixed?
- Ctrl+K and the Workspace did not find an order by its payment's number.
- The alert named the row id, said nothing of what to do, and was held back by another alert of the order that day (`payment-dispute-alert.md`).
- After a refused refund the screen told staff to refund at the provider and kept the reason in the Site Log.
- No paper and no visible line said on which day a parcel arrived; only the planned Delivery Date was printed.
- The address and browser a contract was accepted from were a tooltip; staff's copy prints them now, the buyer's does not.
- The cancel box did not say that the buyer reads the reason.

## What read clean?
- A refused refund leaves order and return as they were. The ERP card, the till and the account agree after an invoice cancel and after a return invoice; Profit and loss takes the returned sale off.
- The accountant's pack (cancelled invoice, return, the receipt and the money out), the till's balance, the customer's value.
- My Account's order page and the mails: cancelled, refunded, partly refunded with the net total.
- Order, contract, pre-information and View Order on A4: nothing cut.

## What was left?
- #20633: My Account of the starter content does not list cancelled orders.
- Not walked: an event ticket or a key code, the bank statement's line (`erp/erp-card-money-hunt.md`), a real Stripe account.

Related: docs/memory/commerce/payment-dispute-alert.md, docs/memory/erp/erp-auto-receipt-taken-back.md
