---
name: places-random-steps-hunt
description: Event places and booking times under random steps through every door, counted by an own count after each step: how the script is built, what was fixed, what read clean, what was left
module: reservation_spots, event_tickets, bookings, booking_resources
---

## Do the places left and the times taken stay right when every door is used in any order?
- The walk uses one event or one calendar through all its doors, in an order a fixed seed draws, and holds the product against a count of its own after every step.

Related: docs/memory/commerce/event-tickets-model.md, docs/memory/commerce/bookings-model.md
