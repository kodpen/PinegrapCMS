---
name: booking-resources-taken
description: How a booking takes the room and device its service needs: the doors, the order of the locks, what a move or a live hold keeps, a paid late hold, when the uses are deleted with their booking
module: booking_resources, booking_resource_take
---

## How does a booking take its room and device?
- `includes/fn/booking_resource_take.php`: `pg_booking_resource_claim()` locks and picks, the caller writes the booking, `pg_booking_resource_settle()` writes or undoes the uses and gives the locks back. All inside the staff member's lock; a service nobody takes has none, and the claim alone refuses its overlap ([[booking-without-staff]]).
- The doors call no part of it: it sits in `pg_booking_insert()`, `pg_booking_confirm()`, `pg_booking_manage_move()`, `pg_booking_move_write()`, `pg_booking_agenda_status_write()`, `pg_booking_pay_keep_hold()`, `pg_booking_deposit_mark_paid()`. A new writer of `start_at`, `slot_at` or a live status goes through one of them.
- None free is the answer `taken`, in the words of a taken start; staff are refused too, as an overlap of the staff member is.

## In which order are the locks taken?
- Staff members first (lowest id first), then every resource the service may take and the booking has, lowest id first. One order means no deadlock: two people for the last room, a reschedule against a hold, two services with reversed groups and two clears of a run-out hold each gave one booking in 30 of 30 rounds, on MariaDB and MySQL 8.0; without the resource locks up to 30 of 30 double-booked (confirmed 1, 2026-12-26).

## Which times are offered?
- `pg_booking_service_at($service, $from, $until, $now, $except)` adds `needs` and `needs_busy` to the service; `pg_booking_slots()` stays pure and reads them. Every caller of the engine passes its service through it.

## What does a service without needs cost?
- No query more: `needs_resources` comes with the service's own row (`pg_booking_service_needs_sql()`; a service read without it is looked up), and the UPDATE of an existing booking carries `AND NOT` "this row takes resources" (`pg_booking_row_write()`). Only a refused UPDATE asks one more query.
- An error number read after a status write is `pg_booking_agenda_write_errno()`, never `mysqli_errno()`: giving locks back resets that one.

## What does a booking keep?
- Staff choose another one on Edit Booking: `pg_booking_resource_own_write()`'s `$chosen` (need group => id), checked by `pg_booking_resource_chosen()` inside the locks; the other needs stay (`ui/booking-agenda-rooms.md`). Under way, it is checked against the rest of the time and the booking keeps its lane: the new one's, with a start in the past, may be a finished booking's (1062).
- A move keeps each resource free at the new time and takes another of the group for the others. Needs taken off the service go with the next move, new ones are taken by it.
- A live hold is confirmed with what it has, also a room switched off since.
- A deposit paid after the hold ran out takes the same room again, else another of the group; none free is `lost`: a request without slot and without uses. Staff confirming it later takes a room again or is refused (1062). A live request made before its service needed a room is confirmed as it is.

## When are the uses deleted?
- With their booking: a run-out hold and a released one in one statement (`pg_booking_delete_sql()`), the retention pass after its batches (`pg_booking_resource_uses_gone()`). A cancelled or no-show booking, or a done one that freed its rest ([[booking-done-frees-time]]), is free by its state and keeps its uses as the record.
- `tests/booking_resource_take_test.php` refuses another file that deletes `bookings`.
- A person's export names what customers are told (`customer_sees`) in `resources`.

Related: docs/memory/commerce/booking-resources-model.md, docs/memory/commerce/bookings-model.md
