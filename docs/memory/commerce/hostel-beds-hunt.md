---
name: hostel-beds-hunt
description: Bug hunt of a hostel that sells beds by the night (2026-12-28, #23043), from the booking to the till: how a bed is a dated ticket, what was fixed, read clean and left
---

## How does a hostel sell beds here?
- A night is a date of a daily repeating event with a limited number of places and separate reservations, 15:00 to 11:00 the next day. A bed, the whole room (takes 4 places) and the town's tax (takes none, "only together with another ticket", collected on behalf) are its ticket kinds. A week-end price is a second event for Friday and Saturday. A stay is one order line a night.

## What was fixed?
- "Fewer pieces" was refused on every order of a shop that charges no tax: [[event-ticket-fewer-pieces]].
- The job that cancels unpaid bank transfers also cancelled an order whose guest had been let in with their ticket, voided the tickets and mailed the guest: [[offline-payment-hunt]].

## What read clean? (all run on a sandbox with the ERP)
- Four nights over New Year; a group of fourteen over a shared room, a whole room and the private room in one order; two buyers at once on the last room; the night the clock changes, on the ticket page and in the .ics file.
- A visitor in the site's second language with prices shown in euro: event page, cart, order, receipt, ticket mail.
- A deposit by card and the rest in cash; a firm's invoice after "Fewer pieces", with the new amount and the date on each line, paid by transfer in two parts; the town's tax as a line of its own.
- A night moved: places, tickets and the waiting "door code" mails follow. A night given back: ticket void, bed free, its mails held back at sending. One night more, sold at the counter with breakfast and a towel: the guest gets that night's mails too.
- The evening person with the calendar right alone, on a phone: Ticket check-in, the list of the day, Visitors by kind.
- Visitors by kind of a month against the orders; the till and the bank against the invoices.

## What read clean in the code only?
- Until when a customer may cancel ([[customer-cancel-nothing-given]]): from the first night's hour, or the first ticket used, no more. A guest's changed address moves the waiting mails (`core/email-address-moved.md`).

## What is left?
- #23055: on an oversold date a cancelled order's place goes on sale again, while another standing order holds a ticket without a place. Needs a decision.
- Missing, not faults: a least number of nights, a stay as one booking, a list of who leaves today, moving to a room sold as another product, dropping a whole night of an unpaid order whose guest is already in, an invoice for some guests of an order (they book in their own order).
- Not walked: the review request as sent, a proforma from a quote, a card payment through a real provider, an offer over the holidays.

Related: docs/memory/commerce/event-ticket-kinds.md, docs/memory/commerce/dog-boarding-hunt.md, docs/memory/commerce/theatre-season-hunt.md
