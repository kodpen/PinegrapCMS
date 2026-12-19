---
name: booking-agenda-start-rules
description: Booking agenda and API: No-show and Done only from the booking's start; a booking past its end is cancelled without a message to the customer (owner 2026-12-19)
module: booking_agenda
---

## Which moves wait for the start?
- Owner (2026-12-19): No-show and Done can be marked only from the booking's start; a booking past its end can still be cancelled (a record correction) but the customer gets no cancellation mail or text.
- One check: `pg_booking_agenda_move_wait()` (reason "No-show and Done can be marked once the booking has started."), read by `pg_booking_agenda_moves_now()`, so the edit screen, `PUT /bookings/{id}/status` and the MCP tools built on it refuse alike (API: 409 `booking_state` with that reason). booking.completed is therefore never announced before the start.
- The screen draws the waiting moves as disabled options of Status (`pg_booking_agenda_moves_waiting()`) with the reason as the field's help.
- `pg_booking_cancel_tells_customer()`: true until `end_at`. `pg_booking_agenda_move_announce()` (screen and API) announces booking.cancelled always and passes `$tell = false` to `pg_booking_changed()` after the end. The notice then says "It had already ended, so the customer was sent no message."; the cancel reason's help says so beforehand.
- Times are unix UTC instants compared with `time()`: the site's or the server's zone and a clock change play no part. Tests: `tests/booking_agenda_test.php` (`test_booking_agenda_finish_moves_*`, `test_booking_agenda_cancel_tells_customer_until_end`).

## Where else does a booking get cancelled?
- The customer's manage page cancels only inside the policy window, before the start; erasure (`privacy.php`) and lapsed holds cancel without messages. None of them goes through this rule.

Related: docs/memory/ui/booking-agenda.md, docs/memory/ui/booking-agenda-hunt.md
