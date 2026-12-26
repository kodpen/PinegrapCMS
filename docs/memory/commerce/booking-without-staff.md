---
name: booking-without-staff
description: A bookable service nobody takes (own_hours): offered while its room or device is free, what refuses an overlap, the lane of its bookings, what each reader says in place of a staff member
module: bookings, booking_resource_take
---

## When does a service need no staff member?
- `booking_services.own_hours` says it: NULL is a service staff members take, a set value is one nobody takes, and holds its weekly hours in the shape of `booking_staff.hours`.
- Owner (2026-12-26, poll 581): "Evet, hizmet personelsiz olabilsin" (#20593). Before, two rooms offered by one staff member closed each other's time.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-resources-taken.md
