---
name: town-cinema-hunt
description: Bug hunt of a town cinema's week (#22781): a school that came with fewer, two showings of one film, a showing cancelled, after midnight; fixed, clean, left
module: event_ticket_fewer, return_tickets, event_visitors
---

## What was the area?
- One hall of 120 places, five films shown for a week and prolonged, three ticket kinds, walked by script and on the screens of a sandbox from the programme to the week's figures. Each showing hour of a film is its own event.

## What was fixed?
- A school books 80 on account and comes with 74: "Fewer pieces" sent staff to a return in the ERP, which corrects the invoice alone and left 80 valid tickets and no free place. The sentence names the ways that void tickets (`event-ticket-fewer-pieces.md`).
- The ERP's return screen said nothing of the order's valid tickets; it now counts them and links to "Record a Return" (`erp-return-screen.md`).
- "Visitors by kind" showed two showings of one film as two equal rows in the event picker and the CSV; they carry their hour (`event-visitors-by-kind.md`).

## What was tried and is clean?
- The till sells mixed kinds with popcorn on one date; the order's return gives back the tickets' places and hands the same lines to the ERP; a return then a cancel frees each place once.
- A showing removed, its guests moved to another date and then paid back: places follow, tickets void.
- A series prolonged from 14 to 21 dates: the new dates take 120 places, no more, and can be moved to.
- A showing at 23:15 that ends after midnight: till, site pages, check-in dates and "Close this day" keep it on the day it begins, also just after midnight.
- Waiting list of a full Saturday: told after a move, a return and a cancel of the order.
- Figures over a month's end: each ticket in the month of its showing.

## What was only read?
- The buy form, the tickets page and calendar file, the copy of an event, reminders that follow a moved event, "Bookings close".

## What is known and stays?
- A film deleted with tickets sold leaves "Visitors by kind": its dates are gone with it. Unpublish it instead.
- There is no ticket for ten visits, no figures of money per showing and no distributor's share: missing features.
- A return made through the API or in the ERP on an order's invoice voids no ticket.

## What was left?
- The event choice of a feedback survey also shows events by name alone (#22801).
- Not walked: the trailer on the film's page, the newsletter, gift card and membership price (`theatre-season-hunt.md`, `public-swimming-pool-hunt.md`, `museum-hunt.md` walked them), a scan at a real door.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/event-tickets-returns.md, docs/memory/workflow/bug-hunt.md
