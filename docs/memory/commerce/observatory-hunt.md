---
name: observatory-hunt
description: A public observatory walked as a bug hunt: viewing nights over midnight, a cloudy night called off, a school's class, a rented telescope, a voucher for a later night
---

## Which story was walked?
- A public observatory sells viewing nights from 22:30 to 01:30, calls one off for clouds, takes a school class on account, rents a telescope for a weekend with a deposit and sells vouchers for a night of choice (ERP on, 1440 and 390 px, #23344).

## What was fixed?
- A gift card product with plain text and an empty Body was sold and paid, but its mail never left: `gift-card-email-variables.md`.
- The pre-information form and the distance sales contract named the ticket, not the event or its night: `order-event-names-day.md`.
- A cancelled date put back told nobody on its waiting list about the places freed meanwhile: `event-tickets-waiting-list-requests.md`.

## What read clean?
- A night that ends the next day: event page before, during and after it, month, calendar file, cart, checkout, receipt, ticket mail and page; the door list at 00:08, the check-in after midnight, the list the next morning.
- Selling out and "Tell me when a place frees"; calling a date off with orders paid by gift card, in part by gift card, at the counter and on account: who is told, who has no address, the ticket pages, the move to another date, the cancel with its places; "takes place after all" by each order's state.
- A school's 28 and 2 on account: invoice, a part payment, three fewer, the credit note and the balance; 3 tickets void, 27 valid.
- A held deposit: a late day's invoice set against it, the rest paid back, balance zero.
- A voucher bought in December and used for a night in January.
- My Account's tickets (read only): every order with a ticket, whatever the hour.

## What was seen and left?
- A return with no money to give back reads "Money refunded" on View Order.
- 28 pupils and 2 teachers on two lines move as two moves, with two mails.
- No member price by contact group on an event ticket, and a membership that ends before the reserved night is not noticed: `museum-hunt.md`.
- A gift card cannot be sold at the counter; the message there says so.
- Not walked: "today" in the reports and the till's day after midnight, a member with a guest. Other hunts cover them.

Related: docs/memory/commerce/museum-hunt.md, docs/memory/commerce/town-cinema-hunt.md, docs/memory/commerce/rental-shop-hunt.md, docs/memory/workflow/bug-hunt.md
