---
name: api-booking-move
description: POST /bookings/{id}/move: a booking moved in time or handed to another staff member through the Site API and MCP; who may, the refusal codes, the free times of a booking, the event's previous_* fields
---

## Which route moves a booking?
- `POST /bookings/{id}/move` (id `bookings.move`, MCP tool `bookings_move`) under `bookings:write`: `start`, `staff_id` or both; what is left out stays. `notify` false keeps the customer's e-mail and text out, the event is still announced. It answers the booking as `GET /bookings/{id}` does.
- The move is the panel's: `pg_booking_move_targets()` and `pg_booking_move()` (`commerce/booking-move.md`). `api_bookings_move()` adds no rule of its own.
- `start` without an offset is read in the site's zone; a bare day is its 00:00, which is how a whole-day booking moves. The end is `pg_booking_end_at()`'s, also in the slots and in create's dry run: before, a whole day over a clock change was shown an hour short or long.

## Who may move what?
- The rights of the application's owner (`api_bookings_scope()`): a role-3 staff member moves their own bookings in time and hands none over; another's booking is 404.

## Which refusals are there?
- All in `api_error_catalogue()`, sent by `api_booking_move_fail()`:
  - `booking_state` 409: not requested or confirmed, already started, or its service is gone.
  - `booking_staff` 422 on `staff_id`: they take no bookings, do not give the service, or the caller may not hand it over (one answer for all three). Also a time-only move of a booking whose member takes no bookings any more.
  - `slot_taken` 409 on `start`: not free, a past or off-hours start included.
  - `booking_changed` 409: another change came between the read and the write.
  - `validation_failed` 422: neither field sent, or the booking already stands there.
  - `server_error` 500: the staff member's lock was not free within ten seconds.
- A repeat without an Idempotency-Key is "already stands there", so it mails nobody twice; with the key the first answer comes back.

## How are the free times of a booking read?
- `GET /bookings/slots?booking=<id>&day=`: `service` is then not needed (another one is 422), the booking's own time is not busy, its present start with its present member is left out, and only the members it may go to are listed. A service switched off for new bookings still gives times. 404 for a booking the caller may not read, 409 `booking_state` for one that can no longer move.
- The move accepts exactly these starts.

## What does the event say?
- `booking.rescheduled` carries `previous_start_at`, `previous_staff_id` and `previous_staff_name` beside the new values; the one that is the same did not change. Both movers hand the row they read to `pg_booking_changed()` (the customer's own move too).
- The Site Log line names the application's owner: `pg_booking_move()` takes the user name as its last argument, since nobody is signed in on the API. Before, the line named a user "ACTIVITY".

## What has Pinegrap AI?
- A change card, as Claude has beside this route: `propose_change:booking` with `staff_id`, `start_at`, `notify`; the free times through `read_module` `booking_times` (`workspace/assistant-booking-move.md`).

Tests: `tests/api_bookings_test.php`, `tests/booking_messages_test.php`, `tests/webhook_event_payloads_test.php`.

Related: docs/memory/workspace/assistant-booking-move.md, docs/memory/api/api-bookings.md, docs/memory/commerce/booking-move.md, docs/memory/commerce/booking-messages.md
