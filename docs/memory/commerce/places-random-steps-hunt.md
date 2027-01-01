---
name: places-random-steps-hunt
description: Event places and booking times under random steps, held against an own count after each step (#24275): how the script is built again, what was fixed, what read clean, what was left
module: reservation_spots, event_ticket_kinds, booking_agenda, booking_deposits
---

## What did it fix? (#24275)
- An event made smaller than what it had sold put a place on sale with each cancel, though more tickets lived than it had places: `event-places-resized.md`. The same where "Limit Reservations" was off for a while: sales and cancels of that time were not in the count.
- "Limit Reservations" switched off opened a full date and told nobody on its waiting list.
- A live order that was deleted took its tickets along and kept its places for ever (`order-delete.md`).
- Two events with several ticket kinds saved at the same moment: a deadlock left one of them without kinds and calendars (`event-ticket-kinds.md`).
- A deposit paid after its hold ran out was booked over its neighbour when the service had been made shorter meanwhile, and staff could confirm such a request over a booking that overlaps it with another start (`booking-deposit-late-payment.md`).
- None is in 2026.4.10 but the limit switched off and on: there sales of that time are missing from the count too. The count of a running site is set right by typing Remaining Spots.

## How is the script built again?
- PHP on a sandbox, the built-in server with `PHP_CLI_SERVER_WORKERS=12`; `mt_srand(seed)`; forms posted by cURL with the values read from the page, the API with an application of all scopes and the header `X-Forwarded-Proto: https`.
- The count keeps what was asked and answered, never the product's figure. Events: places left = max(0, places − pieces that live × places of a piece). Bookings: free = hours, minus living bookings with the larger buffer, minus calendar entries, minus rooms.
- Events: a single date, ten dates with own places, both with kinds of 1, 4 and 0 places, a free one, one of two places, a most per date, a series that shares its places.
- After a step: every date's stored places, every line's living tickets and pieces, who was told from the waiting list. Every fourth step one date's page, Edit Event, the door's count, the API's tickets and reservations.
- Written by hand: staff members, services, hours, leave, calendar entries, a booking brought forward to now, the paid mark of a deposit's order; the sending limit's rows (`waf_rate`) are emptied.

## What read clean?
- Events, after the fixes: about 3,100 steps in 16 seeds; site (one and two dates), counter with other goods, fewer pieces, cancel (three doors), restore, delete, return, refund by lines, move, check-in and undo, size, limit, a date called off and back, copy, waiting list; four buyers at once; buy, cancel, restore and move on one date at once. The API sells no ticket without its date (422).
- Bookings, after the fixes: about 1,000 steps in 9 seeds; panel, API and widget, customer's link, move and hand over, done early, no-show, late deposit, service, hours, leave, staff off, room off, calendar entry; four at once for one hour. Offered and bookable were the same set.

## What is no fault?
- A child's ticket of 0 places may be moved by staff to a full date.
- A request without its slot closes its staff member's time in the offers until staff end it (`tests/booking_done_frees_time_test.php`).
- A cancel and a restore at the same moment may tell the waiting list of a place that is taken again a moment later.

## What was left?
- Not tried: a card on the Workspace (the same write functions), the Assistant's answer, a guest's name, a visitor on a page with the booking widget (the walk asked as staff), a payment service, a clock change, MySQL. Neither orders nor bookings have a bin; bookings have no series.

Related: docs/memory/commerce/event-places-resized.md, docs/memory/commerce/event-tickets-model.md, docs/memory/commerce/bookings-model.md, docs/memory/commerce/stock-holds.md
