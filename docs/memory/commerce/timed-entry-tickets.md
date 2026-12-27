---
name: timed-entry-tickets
description: Timed entry for a museum, a tour or a venue, start here: kinds of ticket sharing an event's places, a moved date, the door's day, a closed day; which file holds what, TT1 to TT9 with PRs, left out
---

## What is it, and why?
- An event sells several kinds of ticket (adult, child, family, free) that share the places of each date. Before, an event had one product, so three kinds were three events, each counting its own 40 places; a sold date could not be moved, the door asked for every entry and kind apart, and a closed day was 25 times "Remove" (hunt `museum-hunt.md`, #20209).
- Owner (2026-12-25, agent channel poll 503): "Evet, tam plan", eight parts (`workflow/decisions-made-schema-112.md`). Poll 508: the columns `calendar_events.reservations_close_minutes` and `calendar_event_products.max_per_date` (`workflow/decisions-made-schema-113.md`).
- An event with one product stays as it is on every running site: no data step, no setting to turn on.

## Which file holds what?
- `event-ticket-kinds.md`: the table `calendar_event_products`, the one function that answers an event's kinds, "Ticket kinds" and "Bookings close" on Edit Event (TT1, #20779).
- `event-ticket-kinds-site.md`: the reserve form with a quantity a kind, the cart, the mails, the waiting list by kind (TT2, #21535). `event-ticket-only-by-date.md`: a ticket product is not sold without its date.
- `event-ticket-move.md`: "Move to another date" by staff (TT3, #21625).
- `event-check-in-day.md`: "Today, all entries" at the door with the day's count (TT4, #20929). `event-check-in-member.md`: a member found by number (TT7, #20837).
- `calendar-close-a-day.md`: "Close this day" (TT5, #20842). `calendar-close-day-proposed.md`: the closing proposed as a card (TT9c, #22131).
- `designer/calendar-day-with-times.md`: the site's "Day with times" layout (TT6, #20856).
- `counter-sale-event-date.md`: Create Order reserves a date for a kind (TT8a, #21882). `event-ticket-fewer-pieces.md`: an unpaid reservation made smaller (TT8b, #22010).
- `event-visitors-by-kind.md`: the report (TT9a, #22053). `event-ticket-changes-api.md`: what an application writes, and the events (TT9b, #22096).

## What does every part keep?
- The count stays one per date and a piece takes its kind's places. The door counts people, the report pieces; places given back and the waiting list count places.
- A date whose sale has closed reads "Closed", never "Full"; the closing binds the site, the storefront API and the waiting list, not staff.
- No lock is held across a payment: a kind's most per date is refused when the order is written (`workflow/decisions-made-product-357.md`).
- Hours in the site's time zone and the language's clock, the week's first day by the language; no country's rule anywhere.
- A field staff can set is one the API can read.
- Closing a day is no write of the API: an application reads it, hears the event and proposes it over MCP; a person with the event's right presses.

## What was left out?
- Seats and seat maps; a buyer moving their own date (staff only, a later yes); the door without a connection; a gift membership redeemed by a code (a membership question, put to the owner apart); a price that changes by day or hour; a shortest stay; a ticket handed on to a named guest; wallet passes.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/museum-hunt.md
