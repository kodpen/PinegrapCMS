---
name: driving-range-hunt
description: Bug hunt of a golf driving range's season (2026-12-28, #23154): bays, members' prices, lessons, lent clubs, a company evening, the month; two faults fixed, what was left
---

## Which season was walked?
- On a sandbox with the ERP: four alike bays as rooms, one of them closed; a service for guests, a cheaper one for members and a lesson with a pro sharing the bays; guests and a member booking on the site and over the API; a leave of the pro; clubs lent for a held deposit; a company evening on one quote; a lesson with a deposit paid on arrival, its order cancelled and paid back; the accountant pack.

## What was fixed?
- The accountant pack read a customer who owed 75 and had left a deposit of 100 as a credit of 25: the debt was in no line of it (`erp/erp-held-deposit-beside-balance.md`).
- The Workspace said "you owe" of the same customer in the `#` list, on the record chip and on the channel's customer card (same file).

## What read clean?
- Bays: full, closed, moved, cancelled; a bay closed over a booking warns the staff. A lesson and a let bay never get the same bay.
- A lesson is not moved onto the pro's leave; handed to the other pro, it keeps its bay.
- A member's service is refused to a guest. After the membership's end new bookings are refused, those held still move and cancel by their own link (decided).
- Quote, deposit, invoice draft, a smaller final count, the issued invoice: the rest owed is right; till, cash and VAT sheets agree with it.
- Lesson deposit: request, Payment Received confirms the booking, the invoice and the till's receipt follow, the cancelled order cancels the booking and frees the bay, the recorded refund leaves the till. Until the credit note the customer owes the invoice; the order screen names that step.

## What is no fault but not there?
- A card counted down by visits, a course of six lessons as one sale, a gift card on a booking's deposit, a member's price inside one service, a longer booking. The nearest: a gift card product for the ball card, a second service for the member's price, single bookings for the course.

## What was left?
- Not tried: a ball card sold, used and refunded, a card payment, mails and SMS, the same money questions over MCP. The gift card's own hunts: `gift-cards-hunt.md`.
- With automatic receipts off a paid deposit's invoice stays open until a receipt is written: the setting (`erp/erp-auto-receipts.md`).

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/bicycle-shop-hunt.md, docs/memory/designer/sports-club-season-hunt.md, docs/memory/commerce/tennis-club-year-hunt.md
