---
name: customer-side-hunt
description: Bug hunt of the customer's side of a rental with a deposit, a repair estimate, a visit for a group and a pre-order (2026-12-28): what the customer reads after each change, fixed, read clean, left
---

## Which stories did the hunt walk?
- As the customer in Turkish on a phone (390): two bikes rented with a card deposit, one moved, one cancelled; a repair whose estimate is approved from the link, told ready and picked up at another price; a visit for six that became five and was moved by the shop; six bottles on pre-order beside one in stock, put off, withdrawn from before and after a part was sent.
- In English at 1440: the account, the order pages, the booking and estimate links after their stories, and the whole fourth story once more.

## What was fixed (PR #23093)?
- A withdrawal from goods not sent yet opened a return and asked the customer to send them back: [[withdrawal-panel]].
- A pre-order put off kept its old last day of withdrawal as soon as another part of the order was sent: [[preorder-ship-dates]].
- The receipt e-mail of a design never said a line was a pre-order: [[preorder-classic-pages]].

## What read clean?
- Rental: deposit paid, the move, the cancellation, the refund by card; My Account, the manage page and the mails agree with the panel.
- Repair: request, estimate link, approval, ready and pick-up messages, the invoice at the changed price.
- Visit: the return of one ticket, the money, the moved date in My Account, on the ticket and in the mail.
- Pre-order: the withdrawal page, its receipt, the day the money is due, the return of the two sent bottles, the refund of the four others and its mail.

## What was left?
- #23108: the "Order Shipped" e-mail of a part shipment says the whole order was shipped.
- #23109: the customer's order page does not show a withdrawal stated online.
- A customer is not written to when a pre-order's day is put off, and the order page keeps the day it was sold with, as decided; only the last day of withdrawal follows ([[preorder-ship-dates]]).
- An accepted estimate's page no longer shows its lines and total.

## What was not walked?
- The first three stories done from the start in English or at 1440; a visit paid by card and refunded to it (it was paid offline); an estimate refused; SMS.

Related: docs/memory/commerce/booking-manage.md, docs/memory/commerce/event-ticket-fewer-pieces.md, docs/memory/commerce/withdrawal-panel.md
