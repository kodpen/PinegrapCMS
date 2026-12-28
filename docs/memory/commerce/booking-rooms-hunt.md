---
name: booking-rooms-hunt
description: Bug hunt of bookings that need a room or a device, or no staff member (2026-12-28): what it fixed, what read clean, what was left
module: booking_resources, booking_resource_take
---

## What was the area?
- Rooms and devices of a booking, services nobody takes, several rooms at once and a service's own place: the visitor's widget, the manage page, "Move or hand over", the agenda, Settings › Bookings, the API and the assistant.

## What did it fix? (PR #22441)
- A customer moved their booking while staff handed it over: the customer's write named the booking's status and start, not its staff member, so it landed on the new member at an hour nobody had asked for, over a booking of theirs. `pg_booking_manage_move()` names `staff_id` too and answers `changed` ("The booking was changed meanwhile").
- `POST /bookings/services/{id}/needs` and the assistant's needs card took the last room off a service nobody takes; it then left the booking widget without a word. Both refuse it as Settings does (`api_booking_needs_prepare()`, `pg_booking_needs_missing()`).
- Settings › Bookings closed a room for a week, or switched it off, over the bookings in it without a word. The save now names the room and the number (`pg_booking_resources_left_warnings()`); the bookings stand.

## What read clean?
- Nine visitors at once for the last two rooms: two holds; nine for three cabins without staff: three (server with 12 workers, three rounds each; confirmed 1, 2026-12-28).
- 15 random walks of 160 steps through the functions (book, hand over, customer's move, cancel, confirm, another room) on common days, on both days the clock changes, and while rooms and "No staff member takes this service" were switched: no room and no staff member held twice, buffers of two services kept, each need met once; every offered time could be booked.
- The widget for a service without staff: hold, another hold, confirm, confirm sent again, release, a hold that ran out.
- The agenda (day, week, list), the booking and New booking at 390 px in German: nothing runs over the edge; a closed room is marked on its bookings.
- By reading: a late paid deposit, New booking, the API's and the assistant's rooms.

## What was left?
- A room closed over the API or by the assistant's card says nothing of its bookings; the agenda marks them.
- The arrivals of a walk-in queue know a booking by the staff member of the place, so one without staff is not matched there.
- The names "All rooms and devices", "No staff member" and "… is out of use at this time" have no German yet.
- Not walked: a deposit through a gateway, a sent mail or text, the API over HTTP with a key, the assistant with a model.

Related: docs/memory/commerce/booking-resources-taken.md, docs/memory/commerce/booking-without-staff.md
