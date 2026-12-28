---
name: api-booking-resources
description: Rooms and devices over the Site API and MCP: the routes, a room's day, what a service needs, what a booking took, whose rights count, which checks and words the writes share with Settings, no delete
---

## Which routes are there?
- `GET /bookings/resources`, `GET /bookings/resources/{id}`, `GET /bookings/resources/{id}/day?day=`, `GET /bookings/services` (every bookable service with its `needs`), under `bookings:read`.
- `POST /bookings/resources`, `POST /bookings/resources/{id}` (PATCH too), `POST /bookings/services/{id}/needs` (replaces the list), under `bookings:write`, each with `dry_run`. No route deletes one: `enabled` false.
- All in `includes/api/resources/booking_rooms.php`, which `route_files.php` loads for these ids alone. `GET /bookings?resource_id=` lists the bookings that took one.

## What does a booking answer?
- `resources`: id, name and `customer_sees` of what it took, an empty list without. That list is the one thing a site without rooms sees new. A name with `customer_sees` false is for the staff; no public or storefront route answers a booking (`tests/api_booking_rooms_test.php` holds it), and the `booking.*` events carry no room.
- Create, move, status and cancel take and free rooms through the agenda's functions, with nothing added by the API; a room that is taken is 409 `slot_taken`, and the slots leave its times out (confirmed 1, 2026-12-26).

## Whose rights count?
- The writes are for an application whose owner may open Site Settings (roles 0 to 2); a staff member with the user role reads and is answered 403 on a write.
- `test_api_booking_rooms_writes_are_refused_without_the_right()` calls each write on the REST road and the MCP one: `bookings:read` alone is 403 `insufficient_scope`, an owner with the user role 403 `forbidden`, nothing written.
- In a room's day such a staff member sees of another's booking only when it is: `id`, `status`, `service_name` and `staff_name` are null.

## Which checks do the writes share?
- `pg_booking_resources_checked()`, `pg_booking_needs_checked()` and their saves (`includes/fn/booking_resource_settings.php`), the screen's own. The words of a refusal live in `pg_booking_resource_refusal_text()` and `pg_booking_need_refusal_text()`; the screen, the routes and the change cards read them there. An empty `needs` for a service no staff member takes is 422 (#22441).
- `days_out_of_use` is sent as days (`day`, `last_day`, `open_hours`) and laid out as the drawer's rows (`api_booking_room_day_rows()`); what is no day becomes a row the screen's check refuses, so a slip never closes a whole day.
- `position` counts from 1 and moves the others, as Move up and Move down do.

## Which hours are the open ones?
- `open_hours` of a day in `days_out_of_use`, read and written: the only hours of that day it can be booked in; empty is closed all day. The name was `hours` until #21932, before any release; an item that still sends `hours` is 422, as passed over it would close the whole day.
- `closed_hours` (writes only: `day`, `last_day`, `hours`) says what is closed; `api_booking_room_closed_out()` reckons what stays open. A day that kept hours keeps what is left of them, a day closed whole stays so, any other day keeps the rest of itself: a room has no weekly hours. Up to `24:00`; a stretch over midnight is two items.
- A room's day (`out_of_use`) gives closed times, and says so.
- Neither the API nor an assistant reads or writes a staff member's days off, or the hours of a queue's place, which are stored in the same shape.

## Why a route for a setting?
- `api-settings-no-endpoint.md` keeps settings off the API; the plan of rooms and devices (architect, 2026-12-24) names these two, which hold no secret and whose guard is the role.

Related: docs/memory/api/api-bookings.md, docs/memory/api/api-booking-move.md, docs/memory/commerce/booking-resources-model.md, docs/memory/commerce/booking-resources-taken.md, docs/memory/workspace/assistant-booking-rooms.md
