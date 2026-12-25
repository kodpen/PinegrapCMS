---
name: bookings-model
description: Appointment bookings model and slot engine: the three tables (11.0.157), hours JSON, slot rules (DST, buffers, lead, horizon, holidays), hold/confirm on the unique key, manage token
module: bookings
---

## What are the tables?
- Step `upgrade_2026_11_0_bookings()` (11.0.157), shape decided in #5032: `booking_services` (length, `buffer_before`/`buffer_after` minutes, `price` minor units, `capacity` 1), `booking_staff` (one row per panel user, `service_ids`/`hours`/`exceptions` JSON text), `bookings` (times unix UTC, `status` ENUM held/requested/confirmed/cancelled/no_show/done, `hold_until`, `manage_token` = sha256 of the link token).
- `slot_at` = copy of `start_at`, NULL on a cancelled row; UNIQUE `idx_staff_slot (staff_id, slot_at)` (NULLs never collide: a cancelled booking keeps its real time; #6135).
- A cancel writes `status = 'cancelled', slot_at = NULL`, a reschedule moves `start_at`, `end_at`, `slot_at`, each in one UPDATE (1062: "just taken"). `idx_start (start_at)` serves the agenda.
- Readers call `pg_booking_ready()` first. Retention: [[booking-retention]].
- Deposits (11.0.169): `booking_services.deposit`/`deposit_product_id`, `bookings.order_id`/`paid_at`; a paid deposit confirms the booking ([[booking-deposits]]).

## How are hours stored?
- `hours`: `{"1":[["09:00","13:00"],["14:00","18:00"]],…}`, ISO weekday 1 (Mon) to 7, wall-clock in the site zone, `"24:00"` ends the day. `exceptions`: `{"2026-12-24":[["09:00","12:00"]],"2026-12-25":[]}`; an empty list is a day off. `pg_booking_hours_clean()` / `pg_booking_exceptions_clean()` drop bad ranges and merge overlapping or touching ones.

## How does `pg_booking_slots()` pick slots?
- Pure; input comes in (`$busy`, `$now`, `$policy`: zone, lead_minutes, horizon_days, step_minutes, holidays). Returns unix starts.
- The day's exception wins over weekly hours; a holiday closes the day unless an exception sets hours for it (`pg_booking_ws_ranges()`).
- Walked in real time: a DST spring day offers an hour less, an autumn day an hour more; its repeated hour's times name the zone (`pg_booking_time_labels()`: 1:00 AM EDT, EST).
- 1,440 minutes are the whole day (`pg_booking_end_at()`), 23 or 25 hours on a clock change.
- The length must fit in the hours ([[booking-past-midnight]]); buffers only keep the slot apart from busy ranges (half-open), never shortening the hours.
- Busy from bookings: `pg_booking_busy_from_rows()` skips cancelled rows, no-shows (#20381: free at once) and holds past `hold_until`; the caller adds Workspace times. A yearly event counts in every later year (`pg_booking_ws_yearly()`) in the site's `pg_booking_busy_between()` and New booking's `pg_booking_agenda_ws_busy()`.
- `"24:00"` is the next date's midnight, read from that date: where spring skips midnight (Chile, Egypt) the day starts at 01:00; adding a day ran an hour late and offered a slot past the hours (#10799).

## How do the buffers of two bookings meet?
- The larger one counts, never the sum: [[booking-buffers]].

## How are hold and confirm written?
- `pg_booking_insert()` runs under `GET_LOCK` per staff member (name carries the database): deletes an expired hold on the same start, refuses a live booking overlapping the slot by the larger buffer of the two, then one INSERT writing `slot_at` = `start_at`; error 1062 on the unique key is `'taken'` ("just taken"), never `ON DUPLICATE KEY`.
- `pg_booking_hold()` writes a `held` row until now + hold minutes. `pg_booking_confirm()` with an id turns a live hold into requested/confirmed (`'expired'` when it ran out); without an id it books at once (staff-made). It stores the token hash and returns the raw token.
- Status moves: `pg_booking_can_move()`; cancelled, no_show, done are final; nothing goes back to `held`.

## How does the manage link work?
- `pg_booking_manage_token($id, $end_at, ENCRYPTION_KEY)` = HMAC, so a later mail draws the same link from the row; a moved booking (new `end_at`) gets a new link and its hash must be stored again. `pg_booking_manage_token_valid()` compares with `hash_equals()` and stops after `end_at`.
