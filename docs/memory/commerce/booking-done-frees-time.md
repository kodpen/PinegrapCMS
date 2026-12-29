---
name: booking-done-frees-time
description: A booking marked Done before its end frees its room, device and staff member when "Free the remaining time" is on, as it is on a first opening; kept as slot_at NULL on the done row (#22991)
module: bookings, booking_agenda
---

## What happens when Done is set before the booking's end?
- Owner (2026-12-28, poll 635, `docs/memory/workflow/decisions-made-product-461.md`): asked each time. Edit Booking shows the switch "Free the remaining time" while Done is the chosen status and the end is still ahead, ticked; after a refused save it is as it was left (hidden field `free_rest_shown`).
- Ticked: the room or device and the staff member's time are free from that moment, for New booking, the booking page, the meeting link, a move and the select "Room or device". Not ticked, all stays taken until the end, as before.
- The booked times, the price, the order and the invoice stay as they were.
- The symptom before: a bike brought back at 20:10 of a booking until 22:00 was offered to nobody until 22:00; the way round was No-show or Cancelled, wrong in the customer's record.

## Where is it kept without a column?
- `slot_at` = NULL on a `done` row, in the same UPDATE as the status (`pg_booking_agenda_status_sets()`). NULL already means "holds no slot" on a cancelled row, and the unique key lets NULLs stand together, so another booking may even take the same start.
- `pg_booking_time_freed($row)` is the one question; `pg_booking_slot_holder()` answers `freed` for such a row, so `pg_booking_busy_from_rows()` leaves it out. A new query that feeds either must select `bookings.slot_at`: without it the row counts as taken.
- The moment itself is not in the row: the audit trail line of the change has it (field `time_freed`). A column for it needs the owner's yes.
- No start in the past is ever offered, so the part already used needs no range of its own.
- The buffer after the booking goes with it, as a no-show's does.

## Can it be taken back?
- No: Done is final. The switch is not offered again on a booking already Done.

## What does the API do?
- `POST /bookings/{id}/status` takes `free_rest` (false by default: as before). With another status it is 422 on `free_rest`; once the booking has ended it frees nothing (`time_freed` false). A Booking carries `time_freed`.

## And Done through the assistant?
- It neither asks nor frees: `ai_agenda_kinds.php` calls `pg_booking_agenda_status_write()` without `$free_rest`, so the time stays taken until the end.

Test: `tests/booking_done_frees_time_test.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/ui/booking-agenda.md, docs/memory/commerce/booking-resources-taken.md
