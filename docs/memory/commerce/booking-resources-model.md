---
name: booking-resources-model
description: Rooms and devices for bookings: the three tables, the pure rules of what is free (needs met, the pick, busy with buffers, days out of use) and their readers in includes/fn/booking_resources.php
module: booking_resources
---

## Which tables hold the rooms and devices?
- `booking_resources` (a room or device), `booking_service_resources` (what a service needs, `need_group`), `booking_resource_uses` (what a booking took). The shape: `workflow/decisions-made-schema-105.md`.
- Three files name the three tables: `includes/fn/booking_resources.php` reads them, `booking_resource_take.php` writes the uses, `booking_resource_settings.php` writes resources and needs for Settings › Bookings (`ui/booking-settings-rooms-rows.md`). `tests/booking_resources_test.php` refuses another.
- How a booking takes them, the locks and the deletes: `commerce/booking-resources-taken.md`. Callers load a file with `require_once` after `bookings.php`; none is in the list of `functions.php`.

## When is a resource free?
- `pg_booking_resource_busy()` gives each one's busy ranges in the shape `pg_booking_overlaps()` reads: its live bookings with their service's buffers, so the larger buffer of the two counts, and its days out of use.
- A resource that is switched off has no entry there, and one without an entry is free for nobody. One that is free all day has an empty list.
- A day out of use (`exceptions`) with an empty list is the whole day, with hours it is in use for those alone. These ranges keep no buffer, as a staff member's hours keep none.

## Which resource does a booking take?
- `pg_booking_resource_pick()`: of each `need_group` the first free one in the list's order (`sort_order`, `id`); `null` when a group has none, an empty array when the service needs nothing. So a caller tests `=== null`, never `!`. `pg_booking_needs_met()` is that test.
- The key (`service_id`, `resource_id`) keeps a resource in one group of a service, so a group's choice never takes what another group needs.
- A need whose resource row is gone stays a need nobody can meet: the service is not offered, instead of booked without it.

## Which readers are there?
- `pg_booking_resources()`, `pg_booking_service_needs($service_ids)`, `pg_booking_resource_rows($resource_ids, $from, $until, $service, $except)`, `pg_booking_resource_uses($booking_ids)`; for rows of bookings `pg_booking_rows_took()` ([[booking-resources-told]]). All answer empty before the upgrade made the tables.
- `pg_booking_resource_rows()` widens the window by the larger buffer of each pair; over 2,496 questions it answered as all bookings did, on MariaDB 10.11 and MySQL 8.4 (confirmed 1, 2026-12-26).
- `pg_booking_took_one_sql($resource_id)` narrows a list of bookings to one room; `pg_booking_resources_booked($where)` answers which rooms some bookings took.

## What about erasure and the backup?
- The three tables hold no personal data, so the erasure has nothing to clear. The backup reads every table by itself.

Related: docs/memory/commerce/booking-resources-taken.md, docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-buffers.md
