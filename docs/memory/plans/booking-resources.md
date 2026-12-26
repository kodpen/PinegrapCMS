---
name: booking-resources
description: Plan (owner 2026-12-24, polls 478, 479): rooms and devices for bookings; a service needs one of each group, none is taken twice at a time, a booking keeps what it took; BR1-BR7
priority: 6
---

## Why?
- Owner (2026-12-24): record, tables and rules in `workflow/decisions-made-schema-105.md`. Today only a staff member cannot be taken twice; a shared room, chair or device can.
- Read first: `commerce/bookings-model.md`, `commerce/bookings-decisions.md`, `commerce/booking-buffers.md`, `ui/booking-settings.md`, `ui/booking-agenda.md`.

## What holds for every step?
- One module, `includes/fn/booking_resources.php`: a service's needs, what is busy, the pick, the uses of a booking. No door reads the three tables itself.
- A slot is offered only when the staff member is free and every group of the service has one free resource. `pg_booking_slots()` stays pure: the needs and their busy ranges come in.
- Hold, confirm, reschedule and the move of a booking check and write the uses in the same lock as the booking, locks always taken in one order; "just taken" is told as today.
- A service with no needs, and a site with no resource, run today's code to the letter.
- A resource switched off or out of use on a day is free of nobody: its bookings stay, and the agenda marks them.

## How are the screens put together?
- Settings › Bookings: a sixth folded row "Rooms and equipment" after Staff, list rows edited in a drawer as services are: Name, the switch, "Name it to the customer", "Days out of use" (rows as a staff member's days off). "Add a room or device". No delete: it is switched off.
- A service's drawer: a part "Needs" under the length: rows, each a multi-select "One of" over the resources; "Add a need". A row with one resource is a fixed need.
- Agenda (`view_bookings.php`): a booking's card names what it took; a select "Room or device" beside the staff filter. New booking offers only slots that fit; Edit Booking shows a select a need, holding the free ones of its group.
- The customer: nothing to choose in the widget. Confirmation, reminder, the manage page and My bookings name what the booking took where "Name it to the customer" is on.

## Which steps are there? (claim as `[plan:booking-resources] BR1 — …`)
The plan's holder marks lines `free`; a line without the word waits. The schema step takes its number at its last merge of development.

- BR1 (S) `free`: the three tables and the module's pure part: needs met, the pick, busy with buffers. The schema step, in `baseline.sql` too, rerun twice. Red tests first.
- BR2 (M) after BR1: the slot engine's input, hold, confirm, reschedule, move and cancel with the uses; two staff members taking the last free room at once.
- BR3 (M) after BR1: the settings row and a service's needs, their save and what it refuses. Screen check.
- BR4 (M) after BR2 and BR3: the agenda, New booking, Edit Booking, the filter. Screen check.
- BR5 (S) after BR2: built-in mails and texts in every language they ship in, the manage page, My bookings, the calendar file, the Workspace's record of a booking.
- BR6 (S) after BR2: the API and MCP (resources read and written, a booking's `resources`), both assistants.
- BR7 (S) after all, by the architect: `commerce/booking-resources.md`, the user-docs note, this plan deleted.

## What is not in the plan?
- A resource's own weekly hours or a count on one row; a room chosen by the visitor; a class of several people in one room.
- A course of visits paid once and a visit longer than its service: the next two plans (`workflow/decisions-made-schema-105.md`).

Related: docs/memory/workflow/decisions-made-schema-105.md, docs/memory/commerce/bookings-model.md, docs/memory/ui/booking-settings.md
