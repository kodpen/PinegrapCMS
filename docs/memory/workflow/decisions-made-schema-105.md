---
name: decisions-made-schema-105
description: Decisions made, schema part 105 (2026-12-24, polls 478 and 479), owner: bookings get rooms and devices, a course of visits and a longer visit as three plans; the three tables of rooms and devices
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-104.md`.
- The first plan: `plans/booking-resources.md`.

## Which of the three missing booking features become plans? (owner, 2026-12-24, agent channel poll 478, message 7528)
- Asked after the hunt "two months of a small practice" (PR #20054): a room or device two staff members share takes two bookings at one time; a course of visits paid once and used up one by one does not exist; one visit cannot be longer than its service.
- Owner (2026-12-24, poll 478): "Üçü de, sıra: oda, paket, uzatma". Three plans of the architect, in that order, each with its own schema question.

## How many rooms and devices may a service need? (owner, 2026-12-24, agent channel poll 479, message 7532)
- Owner (2026-12-24, poll 479): "Birden çok, \"şunlardan biri\" de olur". A service may need "one of Room 1 or Room 2, and the laser". Not chosen: "Randevu başına tek kaynak" (one table and two columns).
- A site that defines no room or device changes nothing.

## Which tables? (architect's shape, 2026-12-24)
- `booking_resources`: `id`, `name` VARCHAR(100), `enabled`, `customer_sees` TINYINT (named in messages to the customer, 1), `sort_order`, `exceptions` TEXT (JSON, days out of use, in the shape of `booking_staff.exceptions`), `created_at`, `updated_at`.
- `booking_service_resources`: `service_id`, `resource_id`, `need_group` TINYINT; primary key (`service_id`, `resource_id`), index on `resource_id`. Inside a group any one is enough; every group of a service is needed.
- `booking_resource_uses`: `booking_id`, `resource_id`; primary key on the pair, index on `resource_id`. What a booking took, kept after it ends or is cancelled.
- No column on `bookings`, `booking_services` or `booking_staff`. The booking tables are the open version's own, so the step follows `release/open-version-creates-last-shape.md`.

## Which rules go with it? (architect, 2026-12-24)
- A room or device is busy as a staff member is: by live bookings (a hold until it runs out), with the larger buffer of the two (`commerce/booking-buffers.md`); a cancelled booking frees it.
- The site picks the first free one of a group in the list's order; staff may change it to another free one of the same group. A visitor chooses none.
- A resource has no weekly hours and no count of its own: ten alike are ten rows.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/bookings-decisions.md, docs/memory/release/open-version-creates-last-shape.md
