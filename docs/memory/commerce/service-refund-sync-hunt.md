---
name: service-refund-sync-hunt
description: Bug hunt (2026-12-28) of refunds through a payment service, the accounting sync, event dates on returns and the deposit's till, against local stand-ins: what was fixed, read clean, left
---

## What was the area?
- What the walk of the late December shop and ERP changes (#23061) left untried: refunds a payment service makes, refuses or answers late; the accounting sync with lines paid on the customer's behalf; the dates of events on returns; the till of a booking's deposit.

## What was fixed (#23113)?
- A refund the service had not confirmed, or that came back, read "Money refunded" to the buyer and on View Return; after "Send It Again" the return named the wrong refund: `refund-came-back.md`.
- After an exchange order was cancelled the first order still named it (`order-follow-named.md`), View Return said no money was owed, and the return's first refund left it owed again: `order-exchange-press.md`.
- The buyer's order did not name the date of a returned event ticket: `order-returns-without-delivery.md`.
- A deposit taken in cash on arrival was told to go back "by bank transfer", and a counter sale's on the payment service's screen: `booking-deposit-given-back.md`.
- Delivery Notes left partly noted advance orders older than 90 days out of its order list: `erp/erp-waybill-in-parts.md`.

## What read clean?
- Refunds through Stripe and PayPal stand-ins: accepted, refused, lost answer, pending, failed later, asked again.
- The sync to Xero with accounting on and off and to QuickBooks with it off: lines paid on the customer's behalf, refunds, lost answers, a second run books nothing twice.
- Tickets, places and mails of a return for one of two dates.
- A deposit by card, in cash on arrival and by transfer, its rest at the counter split over two tills: each receipt once, in the right till; the booking cancelled with the deposit kept (the order stays, the till unchanged) and given back (out of the same till). A till's Cash Book for the day tells it all; there is no closing of the day.

## What is left?
- Accounting on: a refund's payout never reaches Xero or QuickBooks: #23141.
- The overdue sums of My Account and of the menu count read invoices only, not the open lines of an opening balance, which the aging report counts (read in code, not tried).
- A deposit whose receipt a person made in a bank account gets no automatic payout: staff record it from the order's document card, as designed.
- View Return's badge says "Money refunded" for a refund that came back or a freed return.
- Not walked: an exchange through the sync, a QuickBooks payment with accounting on, the real services.
