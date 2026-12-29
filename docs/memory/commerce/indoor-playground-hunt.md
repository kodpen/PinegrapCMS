---
name: indoor-playground-hunt
description: Bug hunt of an indoor playground's weekend (2026-12-28): entry by the hour with a limit, birthday parties with a room, a host, a deposit, extras and more children than booked; fixed, read clean, left
module: booking_agenda_notes
---

## Which story does the hunt walk?
- Entry by the hour with a limit on the children inside, and birthday parties: a room and a host for two hours, a price by the number of children, a cake and a photographer added, a deposit now and the rest on the day, twelve booked and fifteen come.

## What did it fix (PR #22979)?
- The day view of Bookings showed the time, name, service, host and room, but not the 12 children, the cake or the allergy: staff opened each booking. The day's cards now carry the notes (`pg_booking_agenda_notes_html()`, `PG_BOOKING_AGENDA_NOTES_SHOWN`); the week and the list do not.
- "Close this day" took the hourly entry off, said "The day is closed" and never named the parties of that day, whose parents came. The window and the result now count the day's bookings and link to them (`commerce/calendar-close-a-day.md`).

## What read clean on a sandbox?
- Two parents after one Saturday: the second sees only free times, the buffer kept.
- The deposit's order, its receipt and View Order name the booking and its present time. Confirming in Edit Booking warns when no message profile told the customer.
- A week on, by the parent or by "Move or hand over": page, e-mail, calendar file (same UID, higher SEQUENCE), the host's bell.
- A party sold as 12 places of the hourly date at the till: 12 of 40 taken, 29 refused with "28 left", an open cart's lines counted. Moved to another date, its places and tickets follow.
- The door list names the order and "ticket n / 12"; tickets are one a child.

## How does a party take places from the hourly entry?
- Only by selling its places on the event's date (a "party child" product as a kind of ticket of the same event). A booking and an event's places are not connected.

## What does the product not have, or was left?
- A price by the number of children, a waiting list for bookings, one "check in all" for a party; the rest to pay on the day is not on the booking.
- "New booking" in the panel asks no deposit and does not say so.
- The parent's page opens "Move to another time" at the current month, not the booking's: issue #23002.

Tests: `tests/indoor_playground_hunt_test.php`.

Related: docs/memory/ui/booking-agenda.md, docs/memory/commerce/calendar-close-a-day.md, docs/memory/commerce/booking-move.md
