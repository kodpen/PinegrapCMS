---
name: booking-without-staff
description: A bookable service nobody takes (own_hours): offered while its room or device is free, what refuses an overlap, the lane of its bookings, what each reader says in place of a staff member
module: bookings, booking_resource_take
---

## When does a service need no staff member?
- `booking_services.own_hours` says it (`pg_booking_unstaffed()`): NULL is a service staff members take, a set value is one nobody takes, and holds its weekly hours in the shape of `booking_staff.hours`.
- Owner (2026-12-26, poll 581): "Evet, hizmet personelsiz olabilsin" (#20593). Before, two rooms offered by one staff member closed each other's time.
- The switch is "No staff member takes this service" in the service's drawer, Settings › Bookings. The save refuses it without a room or device under Needs, and refuses to take the last need off; so do the API's needs route and the assistant's card (#22441).
- Switched either way, bookings already made keep what they have. A staff member's own drawer and their meeting link do not list such a service.

## Which times are offered?
- `pg_booking_service_staff($service, $staff)` is the one answer to "who takes it": for such a service one stand-in row with id 0, no name and the service's hours, which the slot engine reads as any other. A caller of `pg_booking_staff_for()` never sees that row: the widget's confirm did, and turned every such booking away as run out. A test refuses a second caller.
- What closes its day: its own hours, the site's holidays (a holiday of one person or department does not), a room's "Days out of use".

## What refuses an overlap?
- `pg_booking_resource_claim()`: a lock on every room or device the service may take, then their live bookings with the larger buffer. The staff member's overlap check and lock are left out.
- `idx_staff_slot (staff_id, lane, slot_at)` is a second net for one start only: `staff_id` is 0 and `bookings.lane` the id of the first resource taken. With a staff member `lane` is 0 and no statement names it, so a site whose files are newer than its tables works on.
- Every writer of `slot_at` writes `lane` in the same UPDATE (`pg_booking_resource_write()`); a run-out hold is cleared by lane.
- Two at once for the last desk gave one booking, six at once for the last two of forty gave two (sandbox, MariaDB 10.11; confirmed 1, 2026-12-26).

## What do the readers say?
- Panel, API and Workspace name it "No staff member" (`pg_booking_agenda_takers()`, `pg_booking_agenda_staff_label()`), with `staff_id` 0.
- The agenda's Staff filter has "No staff member" (`?staff=-1`, `PG_BOOKING_AGENDA_UNSTAFFED`) once such a service or booking exists, for a viewer who sees everybody's.
- The customer's mails, texts, manage page and calendar file leave the line or "with …" out.
- The bell and the notice mail go to those who manage bookings. A viewer who reaches only their own bookings does not see it.

## What is `staff_id` on the API for such a service?
- Create: 0 or left out; a real id is refused, and so is 0 or none for a service staff take (`api_booking_create_staff()`, `pg_booking_agenda_check()`).
- Move: `staff_id` alone never takes a booking from a staff member to none or back (422, `api_booking_move_crosses()`); with `start` it does.

## What does it cost?
- A site without such a service asks no query more on any booking screen; forty desks ask as many as one (widget 83, month 30, agenda 42, move 58; confirmed 1, 2026-12-26).

Test: `tests/booking_without_staff_test.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-resources-taken.md
