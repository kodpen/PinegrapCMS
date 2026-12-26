---
name: booking-resources-taken
description: How a booking takes the room and device its service needs: which doors take them, the order of the locks, what a move keeps, when the uses are deleted with their booking
module: booking_resources
---

## How does a booking take its room and device?
- In the lock that writes the booking: the hold, the confirm, the move and the staff's own booking pick one free resource of each need and write `booking_resource_uses` before the lock is let go.
- A service with no needs runs the queries it ran before.

Related: docs/memory/commerce/booking-resources-model.md, docs/memory/commerce/bookings-model.md
