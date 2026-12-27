---
name: public-swimming-pool-hunt
description: Bug hunt of a public swimming pool's year: day tickets by age, hour slots, a card of ten entries, a season ticket, lessons, a closed day, the gate; fixed, read clean, left
module: event_tickets_page, event_check_in
---

## Which ways does Pinegrap offer a town's swimming pool, and what was fixed there?
- A year of a pool with a web shop, a till and a gate, followed on a sandbox with the Museum template (PR #20652). Day tickets, slots and lessons are products with tickets; the season ticket is a product with membership days.
- A lesson's form asks for the child, a parent and the doctor: the ticket and the door list named whichever came first. The child's name wins (`event-ticket-guest-name.md`).
- A buyer from Hungary read "Anna Kovács" on the ticket and at the door, "Kovács Anna" on the receipt: `pg_person_name()` was called without `billing_country`, which the query did not read.
- The same on Returns, View Return, the return mail, Record a Return, the refund and recent order cards, order cards of the Workspace, delivery problems, customer names from orders, and the tickets of the API. A test reads that each of these queries selects the country.

## What was read clean?
- The door: the same ticket twice (says when), another event's ticket, an unknown code, a series ticket at each date, a brother's ticket at the other group. A screenshot is the same code, so it opens once.
- 911 tickets of one product: the list opens in about 0.4 s, a check takes 0.35 s (one door, on a sandbox).
- A till sale of a family and a child gives two tickets; a gift card pays part of a course and the rest is owed.
- A closed Tuesday: Remove this date counts the places, mails each buyer once with the ticket link, the ticket says "Not on the calendar", the door refuses, the calendar file leaves the date out.
- A full lesson: the waiting visitor is mailed once when an order is cancelled; the cancelled tickets are void.
- A season ticket bought as a guest and paid later: days count from the payment.
- The ticket page for a screen reader: language, headings, a name on each QR code, one button reached by keyboard.

## What does the software not hold (no fault)?
- A card of ten entries counted down on one ticket: ten tickets of a product stand in for it. Ticket kinds sharing the same places, moving a place to another date, one closed day over all events, a membership card read at the door, a check without a network, visitors by kind or by hour, opening hours as data. Kinds, a moved date, a closed day, a member's number at the door and visitors by kind were built since: `timed-entry-tickets.md`.

## What was left?
- A paid online ticket given back in part: #20508.
- The member number of a guest who pays later: the payment mail of #20581 names it.
- The contact's own name on View Order (header and Customer card) is written given name first: the screen reads no country of the contact.
- Not followed: the party's deposit, the school's invoice, the shift exchange (other hunts read them), the council's report, a pause of a season ticket.

Related: docs/memory/commerce/event-ticket-guest-name.md, docs/memory/commerce/address-in-country-order.md
