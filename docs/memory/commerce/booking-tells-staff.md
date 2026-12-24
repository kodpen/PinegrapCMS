---
name: booking-tells-staff
description: Who is told in the bell and on their devices when a customer books, moves or cancels a booking: the booking's staff member, else whoever manages bookings; what is told to nobody
module: booking_messages
---

## Who hears that a customer made, moved or cancelled a booking?
- The booking's own staff member, by a bell row with a device notification; whoever manages bookings (roles 0-2) when that member has no account or a disabled one.
- Only what the customer did: a colleague, the panel, the API or a flow tells nobody by this road, and nobody hears of what they did themselves.

Related: docs/memory/commerce/booking-messages.md, docs/memory/ui/notification-links.md
