---
name: api-booking-move
description: POST /bookings/{id}/move: a booking moved in time or handed to another staff member through the Site API and MCP; who may, the refusal codes, the free times of a booking, the event
---

## Which route moves a booking?
- `POST /bookings/{id}/move` (`staff_id`, `start`, `notify`, `dry_run`) under `bookings:write`; it answers the booking as `GET /bookings/{id}` does. The move itself is `pg_booking_move()`, as on Edit Booking (`commerce/booking-move.md`).

Related: docs/memory/api/api-bookings.md, docs/memory/commerce/booking-move.md
