---
name: climbing-hall-hunt
description: Bug hunt of an indoor climbing hall's two winter weeks (2026-12-29): passes, cards, a gift, the waiver, a course moved by a week, rented shoes, a party, a closed day and the evening's till together
module: event_checkins_moved
---

## What was followed?
- One story on a sandbox with the ERP and the Workspace, screens at 1440 and 390 px: day passes and cards of ten entries, a gift card, the waiver, a course of six evenings, rented shoes, a child's party, a closed day, the evening's counter, and the same over the API, MCP and two flows.

## What was fixed?
- A course moved by a week kept the door's entries by date number, so a guest let in on 21 December read "Already checked in" on the 28th: [[event-tickets-series-moved]].

## What read clean?
- The course: an evening removed with its notice, a place given back offered to the waiting list, a second group bought online. A flow or a campaign waiting for the event follows the move; a reminder whose moment has passed is not sent to one who joins late (read, not walked).
- "Close this day" for two events at once: one mail a buyer, with every event of theirs in it. The ticket page, the site's calendar, the event's own page, the API and MCP leave the date out.
- The door: ten entries of one order are ten tickets, let in one by one from a phone by whoever comes, "2 of 10 checked in" on each.
- A gift card is refused at the counter with the reason. Bought online with an offline payment it is made and mailed when the payment is recorded; spent on a day pass the rest stays on it.
- The waiver: one submission a child, with signature and file; found by the child's name with the Submitted Forms search box, and an old one by its year. The erasure takes the answers, signatures and files, and keeps orders and invoices without the name.
- The party: room and trainer taken together, the deposit by card, more children on the day, the rest half cash and half card. Tills, invoice and account agree.
- Shoes by size: pairs given in turn, a third booking refused, a broken pair switched off and named on the booking that holds it.
- The counter: the account's agreed discount on every line, a split payment, a partial return whose refund carries its share of the tax and the discount, the tills and the ERP entries.
- Flows: a channel hears of the party with the booking's own day; the mail to one who reserved is not sent once the date is closed.

## What was left?
- Moving a course by a week brings its removed dates back, a day closed for the whole hall among them ([[api-calendar-event-move]]); close the day again after the move.
- `customer.email` of a reservation in the API is the order's billing address, so it is empty for a counter sale though the notice goes to the contact ([[order-mails-contact-address]]).
- No counted card, no price by group size and no pause of a season ticket exist: missing features, no faults. "Two entries left" cannot start a flow.
- Pausing a membership, a failed payment and the family rate were not walked again: [[memberships-hunt]], [[membership-one-year-hunt]], [[sports-studio-two-months-hunt]].

## Tests?
- `tests/event_checkins_moved_test.php`.

Related: [[event-tickets-series]], [[event-changed-after-sale-hunt]], [[dance-school-hunt]]
