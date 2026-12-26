---
name: booking-resources-model
description: Rooms and devices for bookings: the three tables, and the pure rules of what is free (needs met, the pick, busy with buffers, days out of use) in includes/fn/booking_resources.php
---

## Which tables hold the rooms and devices?
- `booking_resources` (a room or device), `booking_service_resources` (what a service needs, `need_group`), `booking_resource_uses` (what a booking took). The shape: `workflow/decisions-made-schema-105.md`.
- No other file reads the three tables: they are read through `includes/fn/booking_resources.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-buffers.md
