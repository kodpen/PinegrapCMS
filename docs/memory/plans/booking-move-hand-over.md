---
name: booking-move-hand-over
description: Plan (owner 2026-12-23, poll 402): the shop moves one booking in time or hands it to another staff member on Edit Booking, number and deposit kept; API, MCP, assistants; steps BM1-BM3
priority: 6
---

## Why?
- Booking hunt #18938: a staff member left with 40 bookings ahead and nobody could take one over. The agenda and the API change no booking's staff member, day or time; only the customer moves their own (`commerce/booking-manage.md`). The shop cancelled and booked again, and a paid deposit stayed on the cancelled booking.
- Owner (2026-12-23, agent channel poll 402): `workflow/decisions-made-product-323.md`.

## What is decided?
- One booking at a time: another staff member who gives its service, another day or time, or both. It keeps its id, status, customer, notes, source, deposit order and paid mark.
- The customer gets the moved-booking mail and text (`booking_rescheduled`), ticked by default; calendars, reminders and the manage link follow the row, as after the customer's own move.
- No schema change: one UPDATE of `bookings`. A step that needs a column stops and asks.
- Free times are the agenda's, as "New booking" reads them (`pg_booking_agenda_free_slots()`), the booking's own range taken out of the busy ones; the visitor's lead time and horizon do not hold staff.
- Who: whoever may open the booking on Edit Booking. A member who sees only their own bookings moves them in time and hands none over.
- A member whose account is off, or who is switched off for bookings, is never a target; a booking of theirs moves only together with a hand-over.

## Which steps? (claim as `[plan:booking-move-hand-over] BM1 — …`)
One after another; red tests first, every rule a pure function.
- BM1 (M) `free` The rule and the screen: one function beside `pg_booking_manage_move()`, offered for a requested or confirmed booking that has not started. The screen: `booking-move-hand-over-look.md`.
  - The target passes `pg_booking_offered_staff()` and the start is still offered. Under the locks of both staff members (lower id first) the overlap check without the own row, then one UPDATE of staff, start, end, slot and link hash `WHERE` id, status, start and staff as read; "just taken" and "changed meanwhile" as today.
  - Then `pg_booking_changed($id, 'rescheduled')` unless the mail was unticked, and an audit line with the old and new staff and times. Corrects `ui/booking-agenda.md` ("No reschedule here") and `commerce/booking-disabled-staff.md`.
- BM2 (M) after BM1: the API and MCP. `POST /bookings/{id}/move` (`bookings.move`, the scope a status change asks, `dry_run`): `staff_id`, `start`, `notify`; it answers the booking; refusals with stable codes. The free-times call takes the booking's id, so its own time is not counted busy. Rows in `api_schema()` and the error catalogue, the MCP tool from them. Corrects `api/api-bookings.md`.
- BM3 (S) after BM2: Pinegrap AI and Claude propose the move as a change card (staff member, start, the mail's tick), applied by BM1's function with the approver's rights; the card says that the customer is mailed. It enters `workspace/changes.php` only when the architect says the file is free.

When the last has landed the architect deletes this file and its look file.

## What is not in the plan?
- Handing over all of a member's bookings in one action (the poll's second choice, not taken).
- A change of the service; a move of a cancelled, done or no-show booking or of a hold.
- A move by dragging on the Workspace calendar: refused as today (`workspace/workspace-bookings.md`).

Related: docs/memory/workflow/decisions-made-product-323.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/booking-agenda.md
